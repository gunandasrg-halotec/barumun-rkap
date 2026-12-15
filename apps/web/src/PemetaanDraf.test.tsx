import { render, screen, cleanup } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelPemetaan } from './PemetaanDraf'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

const sesi = (peran: string) => ({ token: 'uji', peran, pengguna: { id: 'a', nama: 'A', email: 'a@uji.id' }, unit: [] })
const layar = {
  versi: { id: 'v1', kode: 'v0', status: 'draf' }, kebun: 'KP', kebun_daftar: ['KP'],
  subkategori: [{ id: 'sub-1', name: 'PEMELIHARAAN TM', kategori_id: 'k1', kategori_nama: 'PEMBELIAN BAHAN/BARANG' },
    { id: 'sub-2', name: 'PEMELIHARAAN TM', kategori_id: 'k2', kategori_nama: 'PEMELIHARAAN/BHL' }],
  pusat_biaya: [{ pusat_biaya_kode: 'TM', pusat_biaya: 'Tanaman Menghasilkan', jumlah: 1, belum: 1,
    baris: [{ id: 'b1', unit_kode: 'KP', kelompok: 'Pupuk', uraian: 'Urea', subkategori_ref: null, subkategori_nama: null, kategori_nama: null }] }],
}

// FR-IMP-05: pemetaan massal per kebun dan pusat biaya pada versi draf.
it('memetakan baris terpilih per pusat biaya', async () => {
  const fetch = vi.fn(async () => Response.json({ success: true, data: layar }))
  vi.stubGlobal('fetch', fetch)
  render(<PanelPemetaan tahun="2027" sesi={sesi('STAFF_KEUANGAN')} kedaluwarsa={vi.fn()} />)
  await screen.findByText(/Tanaman Menghasilkan/)
  await userEvent.click(screen.getByLabelText('Pilih Urea'))
  expect(screen.queryByLabelText('Sub-kategori untuk TM')).toBeNull()
  await userEvent.selectOptions(screen.getByLabelText('Kategori PDO untuk TM'), 'k1')
  await userEvent.selectOptions(screen.getByLabelText('Sub-kategori untuk TM'), 'sub-1')
  await userEvent.click(screen.getByText('Terapkan ke 1 baris'))
  const put = (fetch.mock.calls as unknown as [string, RequestInit][]).find(([, o]) => o?.method === 'PUT')
  expect(JSON.parse(String(put?.[1].body))).toEqual({ baris: ['b1'], subkategori_ref: 'sub-1' })
})

it('menolak peran selain Manajer/Staff Keuangan', () => {
  render(<PanelPemetaan tahun="2027" sesi={sesi('MANAJER_KEBUN')} kedaluwarsa={vi.fn()} />)
  expect(screen.getByText(/hanya untuk Manajer Keuangan dan Staff Keuangan/)).toBeTruthy()
})

it('filter per pusat biaya menimpa filter global hanya untuk satu kelompok', async () => {
  const data = { ...layar, pusat_biaya: [{ ...layar.pusat_biaya[0], baris: [
    ...layar.pusat_biaya[0].baris,
    { id: 'b2', unit_kode: 'KP', kelompok: 'Pupuk', uraian: 'Dolomit', subkategori_ref: 'sub-1', subkategori_nama: 'PEMELIHARAAN TM', kategori_nama: 'PEMBELIAN BAHAN/BARANG' }] }] }
  vi.stubGlobal('fetch', vi.fn(async () => Response.json({ success: true, data })))
  render(<PanelPemetaan tahun="2027" sesi={sesi('STAFF_KEUANGAN')} kedaluwarsa={vi.fn()} />)
  await screen.findByText(/Tanaman Menghasilkan/)
  expect(screen.queryByText('Dolomit')).toBeNull()
  const filter = screen.getAllByLabelText(/Tampilkan hanya item yang belum dipetakan/)
  expect(filter).toHaveLength(2)
  await userEvent.click(filter[1])
  expect(screen.getByText('Dolomit')).toBeTruthy()
})
