import { render, screen, cleanup } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PemetaanSubkategori } from './PemetaanSubkategori'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

const sesi = { token: 'uji', peran: 'MANAJER_KEUANGAN', pengguna: { id: 'a', nama: 'A', email: 'a@uji.id' }, unit: [] }
const layar = {
  versi: { id: 'v1', kode: 'v0', disahkan_pada: '2026-12-01T00:00:00Z' },
  unit: { id: 'u1', unit_ref: 'kp', unit_kode: 'KP' },
  belum_dianggarkan: [{ id: 'sub-bantuan', name: 'BIAYA UMUM › BANTUAN', category: { id: 'k1', name: 'BIAYA UMUM' } }],
  baris: [{
    id: '11111111-1111-4111-8111-111111111111', pusat_biaya: 'Biaya Umum', kelompok: '8. Iuran & sumbangan',
    uraian: 'Sumbangan masyarakat', subkategori_ref: 'sub-lain', subkategori_nama: 'BIAYA UMUM › LAIN-LAIN', kategori_nama: 'BIAYA UMUM',
    setahun: 18400000,
  }],
}
const dampak = {
  baris: { id: '11111111-1111-4111-8111-111111111111', uraian: 'Sumbangan masyarakat', setahun: 18400000 },
  asal: { subkategori_ref: 'sub-lain', subkategori_nama: 'BIAYA UMUM › LAIN-LAIN', setahun_sebelum: 42400000, setahun_sesudah: 24000000 },
  tujuan: { subkategori_ref: 'sub-bantuan', subkategori_nama: 'BIAYA UMUM › BANTUAN', setahun_sebelum: 0, setahun_sesudah: 18400000 },
}

// FR-PDO-06, BR-PGU-05, K-39
it('mengirim baris, sub-kategori tujuan, dan alasan — bukan angka pagu dari klien', async () => {
  const fetch = vi.fn(async (url: string) => Response.json({
    success: true,
    data: String(url).includes('/dampak') ? dampak : layar,
  }))
  vi.stubGlobal('fetch', fetch)
  render(<PemetaanSubkategori tahun="2027" kodeUnit="KP" sesi={sesi} kedaluwarsa={vi.fn()} />)

  await userEvent.selectOptions(await screen.findByLabelText('Kategori PDO'), 'k1')
  await screen.findByText('BIAYA UMUM › BANTUAN')
  await userEvent.click(screen.getByText('Sambungkan…'))
  await userEvent.click(screen.getByText('Pindahkan'))
  await screen.findByText('Dampak sebelum disimpan')

  // Alasan di bawah 10 karakter tidak boleh dapat disimpan (ERR-PMT-03 dicegah di layar).
  const alasan = screen.getByLabelText(/Alasan pemetaan ulang/)
  await userEvent.type(alasan, 'pendek')
  expect((screen.getByText('Simpan pemetaan') as HTMLButtonElement).disabled).toBe(true)

  await userEvent.type(alasan, ' sekali supaya cukup panjang')
  await userEvent.click(screen.getByText('Simpan pemetaan'))

  expect(fetch).toHaveBeenCalledWith(
    '/api/v1/pemetaan/baris/11111111-1111-4111-8111-111111111111',
    expect.objectContaining({
      method: 'PUT',
      body: JSON.stringify({ subkategori_ref: 'sub-bantuan', alasan: 'pendek sekali supaya cukup panjang' }),
    }),
  )
})

it('tidak memuat apa pun sebelum unit dipilih', () => {
  const fetch = vi.fn()
  vi.stubGlobal('fetch', fetch)
  render(<PemetaanSubkategori tahun="2027" sesi={sesi} kedaluwarsa={vi.fn()} />)
  expect(screen.getByText(/Pilih unit kebun lebih dulu/)).toBeTruthy()
  expect(fetch).not.toHaveBeenCalled()
})
