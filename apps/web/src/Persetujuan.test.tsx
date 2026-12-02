import { cleanup, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelPersetujuan, type VersiRkap } from './Persetujuan'

const v0: VersiRkap = { id: 'v0-id', kode: 'v0', status: 'draf', tahun: 2027, diajukan_oleh: 'pengaju' }
const r1: VersiRkap = { id: 'r1-id', kode: 'R1', status: 'draf', tahun: 2027, induk_versi_id: v0.id }
const waktu = '2026-11-27T09:00:00+07:00'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

function panel(peran: string, awal: VersiRkap, { siap = true, sendiri = false, setuju = [], daftar = [awal] }: {
  siap?: boolean; sendiri?: boolean; setuju?: string[]; daftar?: VersiRkap[]
} = {}) {
  let versi = { ...awal }
  let aktif = [...setuju]
  const muatVersi = vi.fn()
  const request = vi.fn(async (jalur: string, opsi?: RequestInit) => {
    const base = '/api/v1/versi/' + awal.id
    const sukses = (data: object) => Response.json({ success: true, data })
    if (jalur === base + '/riwayat') return sukses({
      versi,
      peran_menyetujui: aktif,
      riwayat: aktif.map((peran, i) => ({ id: String(i), aksi: 'setuju', peran, pengguna_nama: 'Direktur Uji', alasan: null, pada: waktu })),
    })
    if (jalur === base + '/unit') return sukses({ unit: [{ id: 'kp', unit_kode: 'KP', jenis: 'kebun', status_siap: siap ? 'siap' : 'draf' }], total: { biaya: '100', pendapatan: '200' } })
    if (jalur === base + '/ajukan') {
      versi = { ...versi, status: 'diajukan' }
      return sukses({ versi })
    }
    if (jalur === base + '/setujui') {
      aktif.push(peran)
      versi = { ...versi, status: aktif.length === 2 ? 'disahkan' : 'disetujui_sebagian' }
      return sukses({ versi })
    }
    if (jalur === base + '/tolak' && JSON.parse(String(opsi?.body)).alasan === 'Perbaiki anggaran.') {
      aktif = []
      versi = { ...versi, status: 'dikembalikan' }
      return sukses({ versi })
    }
    if (jalur === base + '/revisi') return sukses({ versi: r1 })
    if (/^\/api\/v1\/versi\/v0-id\/banding\/r1-id\?tingkat=/.test(jalur)) return sukses({ baris: [{ kunci: 'kp-panen', unit_kode: 'KP', nama: 'Panen', nilai_lama: '100', nilai_baru: '150', selisih: '50', persen: '50' }] })
    throw new Error(`Endpoint tidak terduga: ${jalur}`)
  })
  vi.stubGlobal('fetch', request)
  render(<PanelPersetujuan sesi={{ peran, pengguna: { id: sendiri ? 'pengaju' : 'lain', nama: 'Penguji', email: 'uji@example.test' }, token: 'token-uji', unit: [] }} versi={awal.id}
    daftarVersi={daftar} tahun="2027" muatVersi={muatVersi} kedaluwarsa={vi.fn()} />)
  return { request, pengguna: userEvent.setup(), muatVersi }
}

it('API-50: manajer keuangan mengajukan versi saat unit siap', async () => {
  const { pengguna, request } = panel('MANAJER_KEUANGAN', v0)
  const tombol = await screen.findByRole('button', { name: 'Ajukan RKAP' })
  await waitFor(() => expect((tombol as HTMLButtonElement).disabled).toBe(false))
  await pengguna.click(tombol)
  expect(await screen.findByText('Diajukan')).toBeTruthy()
  expect(request).toHaveBeenCalledWith('/api/v1/versi/v0-id/ajukan', expect.objectContaining({ method: 'POST' }))
})

it('BR-APR-01/04: cegah pengajuan unit belum siap dan persetujuan sendiri', async () => {
  panel('MANAJER_KEUANGAN', v0, { siap: false })
  await screen.findByRole('link', { name: 'KP' })
  expect((screen.getByRole('button', { name: 'Ajukan RKAP' }) as HTMLButtonElement).disabled).toBe(true)
  cleanup()
  panel('DIREKTUR_KEUANGAN', { ...v0, status: 'diajukan' }, { sendiri: true })
  await screen.findByText('Diajukan')
  expect(screen.queryByRole('button', { name: 'Setujui' })).toBeNull()
})

it('API-51: Direktur Keuangan boleh menyetujui lebih dahulu', async () => {
  const { pengguna } = panel('DIREKTUR_KEUANGAN', { ...v0, status: 'diajukan' })
  const tombol = await screen.findByRole('button', { name: 'Setujui' })
  await pengguna.click(tombol)
  expect(await screen.findByText('Disetujui Sebagian')).toBeTruthy()
  expect(screen.getByText('Setuju')).toBeTruthy()
  expect(screen.queryByRole('button', { name: 'Setujui' })).toBeNull()
})

it('API-52: pengembalian meminta alasan dan menggugurkan persetujuan lama', async () => {
  const { pengguna } = panel('DIREKTUR_KEUANGAN', { ...v0, status: 'disetujui_sebagian' }, { setuju: ['DIREKTUR_OPERASIONAL'] })
  expect(await screen.findByText('Setuju')).toBeTruthy()
  await pengguna.click(screen.getByRole('button', { name: 'Kembalikan' }))
  await pengguna.type(screen.getByLabelText('Alasan (wajib)'), 'Perbaiki anggaran.')
  await pengguna.click(screen.getByRole('button', { name: 'Kembalikan ke Draf' }))
  expect(await screen.findByText('Dikembalikan')).toBeTruthy()
  expect(screen.queryByText('Setuju')).toBeNull()
})

it('API-54/55: versi baru dipilih setelah revisi dan perbandingan mengikuti tingkat', async () => {
  const berlaku = { ...v0, status: 'disahkan' }
  const { pengguna, request, muatVersi } = panel('MANAJER_KEUANGAN', berlaku, { daftar: [r1, berlaku] })
  await screen.findByRole('rowheader', { name: 'Panen' })
  await pengguna.selectOptions(screen.getByRole('combobox', { name: 'Tingkat' }), 'subkategori')
  await waitFor(() => expect(request).toHaveBeenCalledWith('/api/v1/versi/v0-id/banding/r1-id?tingkat=subkategori', expect.anything()))
  await pengguna.click(screen.getByRole('button', { name: 'Buat revisi' }))
  await pengguna.type(screen.getByLabelText('Alasan (wajib)'), 'Perbarui asumsi.')
  await pengguna.click(screen.getByRole('button', { name: 'Buat draf revisi' }))
  await waitFor(() => expect(muatVersi).toHaveBeenCalledWith(r1.id))
  expect(request).toHaveBeenCalledWith('/api/v1/versi/v0-id/revisi', expect.objectContaining({ method: 'POST', body: JSON.stringify({ alasan: 'Perbarui asumsi.' }) }))
})
