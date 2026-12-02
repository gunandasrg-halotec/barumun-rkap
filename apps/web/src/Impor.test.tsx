import { cleanup, fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelImpor } from './Impor'

afterEach(() => { cleanup(); vi.unstubAllGlobals(); vi.restoreAllMocks() })
const unit = { id: 'kp', unit_kode: 'KP', kebun_kode: 'Kota Pinang', jenis: 'kebun' }
const daftar = { versi: { id: 'v1', status: 'draf' }, unit: [unit] }
const daftarJalur = '/versi/v0/unit?tahun=2027'
const koleksi = '/versi/v1/unit/kp/impor'
const baris = {
  id: 'baris-1', lembar: 'Pemel TM', baris_excel: 17, data_mentah: { uraian: 'Bahan uji' },
  total_excel: '12000', total_hitung: '14500', selisih: '2500',
}
const blokir = { id: 'galat-1', impor_baris_id: baris.id, tingkat: 'galat', kode: 'ERR-IMP-14', pesan: 'Belum dipetakan' }
const peringatan = { id: 'peringatan-1', impor_baris_id: baris.id, tingkat: 'peringatan', kode: 'ERR-IMP-13', pesan: 'Selisih hasil hitung' }
const batch = {
  id: 'b1', unit_kode: 'KP', kebun_kode: 'Kota Pinang', nama_berkas: 'rk.xlsx', jenis_templat: 'excel_kebun_2027',
  status: 'divalidasi', baris: [baris], temuan: [blokir, peringatan], oleh: 'Pengguna Uji', pada: '2027-01-05T09:00:00Z',
  ringkasan: {
    jumlah_baris: 1,
    kelompok: [{ kode: '1', nama: 'Pemupukan', ...baris }],
    pusat_biaya: [{ kode: 'TM', nama: 'Pemeliharaan TM', ...baris }],
    penyeragaman_harga: [{ bahan: 'Urea', tarif_excel: 500000, tarif_kebun: 600000, tarif_hitung: 600000 }],
  },
}
function setup(jawaban: Record<string, unknown>, peran = 'MANAJER_KEBUN') {
  const panggilan = vi.fn(async (jalur: string, init: RequestInit) => {
    const k = `${init.method || 'GET'} ${jalur.slice(7)}`
    if (k === `GET ${daftarJalur}`) return Response.json({ success: true, data: daftar })
    if (!(k in jawaban)) throw new Error(`Permintaan tak terduga: ${k}`)
    const hasil = jawaban[k]
    if (typeof hasil === 'function') return hasil(init)
    return Response.json({ success: true, data: hasil })
  })
  vi.stubGlobal('fetch', panggilan)
  render(<PanelImpor tahun="2027" sesi={{ token: 'uji', unit: [], peran, pengguna: { id: 'u', nama: 'Uji', email: 'uji@example.test' } }} kedaluwarsa={vi.fn()} />)
  return panggilan
}
const pilihBerkas = async (user: ReturnType<typeof userEvent.setup>) => {
  await user.upload(await screen.findByLabelText('Berkas Excel'), new File(['uji'], 'rk.xlsx', { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }))
  fireEvent.submit(screen.getByRole('button', { name: 'Unggah berkas' }).closest('form')!)
}

it('API-41..44, JOB-01: multipart, pratinjau, koreksi, konfirmasi dan simpan', async () => {
  const panggilan = setup({
    [`POST ${koleksi}`]: { ...batch, status: 'diunggah' },
    'GET /impor/b1': batch,
    'GET /referensi/subkategori': [{ id: 's1', name: 'Tanaman Menghasilkan', category: { name: 'Pemeliharaan' } }],
    'POST /impor/b1/konfirmasi': (init: RequestInit) => {
      const data = JSON.parse(String(init.body))
      if (data.pemetaan) {
        expect(data.pemetaan).toEqual([{ impor_baris_id: 'baris-1', subkategori_ref: 's1' }])
        return Response.json({ success: true, data: { ...batch, temuan: [peringatan] } })
      }
      expect(data.temuan_ids).toEqual(['peringatan-1'])
      return Response.json({ success: true, data: { ...batch, temuan: [{ ...peringatan, dikonfirmasi_pada: '2027-01-05' }] } })
    },
    'POST /impor/b1/simpan': { ...batch, status: 'disimpan', temuan: [] },
  })
  const user = userEvent.setup()
  await pilihBerkas(user)
  expect(await screen.findByText('Pemupukan')).toBeTruthy()
  expect(screen.getByText('Urea')).toBeTruthy()
  const unggah = panggilan.mock.calls.find(([, init]) => init.method === 'POST')![1]
  expect(unggah.body).toBeInstanceOf(FormData)
  expect((unggah.body as FormData).get('jenis_templat')).toBe('excel_kebun_2027')
  expect((unggah.body as FormData).get('berkas')).toBeInstanceOf(File)
  expect(new Headers(unggah.headers).has('Content-Type')).toBe(false)
  const simpan = screen.getByRole('button', { name: 'Simpan ke RKAP KP' }) as HTMLButtonElement
  expect(simpan.disabled).toBe(true)
  await screen.findByRole('option', { name: /Tanaman Menghasilkan/ })
  await user.selectOptions(screen.getByLabelText('Sub-kategori PDO'), 's1')
  await user.click(screen.getByRole('button', { name: 'Terapkan pemetaan' }))
  expect(simpan.disabled).toBe(true)
  await user.click(screen.getByRole('button', { name: /Konfirmasi ERR-IMP-13/ }))
  expect(simpan.disabled).toBe(false)
  await user.click(simpan)
  expect(await screen.findByText('Impor disimpan ke RKAP KP.')).toBeTruthy()
})

it('FR-IMP-06/07: buka riwayat dan batalkan batch sebelum unggah ulang', async () => {
  setup({ [`GET ${koleksi}`]: [batch], 'GET /impor/b1': batch,
    'GET /referensi/subkategori': [], 'DELETE /impor/b1': { ...batch, status: 'dibatalkan' } })
  const user = userEvent.setup()
  await user.click(screen.getByRole('button', { name: 'Riwayat impor' }))
  const row = (await screen.findByRole('button', { name: 'rk.xlsx' })).closest('tr')!
  expect(within(row).getByText('Pengguna Uji')).toBeTruthy()
  await user.click(within(row).getByRole('button'))
  await user.click(await screen.findByRole('button', { name: 'Unggah ulang' }))
  await user.click(screen.getByRole('button', { name: 'Batalkan impor ini' }))
  expect(await screen.findByLabelText('Berkas Excel')).toBeTruthy()
})

it('API-40, SRS-06, IS-08: pembaca bisa mengunduh templat aktif tanpa bisa mengunggah', async () => {
  const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})
  const panggilan = setup({ 'GET /templat/tm': () => new Response('xlsx') }, 'DIREKTUR_KEUANGAN')
  const user = userEvent.setup()
  expect(await screen.findByText(/hanya tersedia bagi penyusun/)).toBeTruthy()
  expect(screen.queryByLabelText('Berkas Excel')).toBeNull()
  await user.click(screen.getByRole('button', { name: 'Templat' }))
  expect((screen.getByRole('button', { name: 'Unduh Head Office' }) as HTMLButtonElement).disabled).toBe(true)
  await user.click(screen.getByRole('button', { name: 'Unduh Pemeliharaan TM' }))
  expect(panggilan).toHaveBeenCalledWith('/api/v1/templat/tm', expect.objectContaining({ headers: { Authorization: 'Bearer uji' } }))
  expect(klik).toHaveBeenCalled()
})
