import { cleanup, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelNominalBulanan } from './NominalBulanan'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

const unit = { id: 'kp', unit_kode: 'KP', kebun_kode: 'KP', jenis: 'kebun', status_siap: 'draf' }
const konteks = { token: 'uji', kedaluwarsa: vi.fn(), versi: 'v1', unit, tahun: '2027', bolehUbah: true, peran: 'MANAJER_KEUANGAN' }
const grid = {
  unit_kode: 'KP', pusat_biaya: { kode: 'PDL', nama: 'Pendapatan lain-lain' }, pos_anggaran_kode: 'P2',
  item: [{ id: 'b1', uraian: 'Limbah batang', subkategori_ref: null, bulan: [0, 0, 7500000, ...Array(9).fill(0)], total: 7500000 }],
  total: 7500000,
}

function setup(jawaban: Record<string, unknown>, pusat = 'PDL') {
  const calls = vi.fn(async (jalur: string, init: RequestInit) => {
    const k = `${init.method || 'GET'} ${jalur.slice(7)}`
    if (!(k in jawaban)) throw new Error('Permintaan tak terduga: ' + k)
    return Response.json({ success: true, data: jawaban[k] })
  })
  vi.stubGlobal('fetch', calls)
  render(<PanelNominalBulanan {...konteks} pusat={pusat} />)
  return calls
}

// FR-RKP-15 (a), CALC-08: pendapatan lain-lain tanpa kolom sub-kategori PDO.
it('FR-RKP-15: grid pendapatan lain-lain memakai nominal per bulan tanpa sub-kategori PDO', async () => {
  setup({ 'GET /versi/v1/unit/kp/nominal/PDL': grid })
  expect(await screen.findByRole('heading', { name: 'Pendapatan lain-lain — KP' })).toBeTruthy()
  expect(screen.getByText(/Pos anggaran P2/)).toBeTruthy()
  expect(screen.queryByText('Sub-kategori PDO')).toBeNull()
  const baris = screen.getByRole('rowheader', { name: 'Limbah batang' }).closest('tr')!
  expect(within(baris).getByLabelText('Limbah batang Mar')).toHaveProperty('value', '7500000')
})

it('FR-RKP-15: sel yang berubah dikirim sebagai PUT nominal', async () => {
  const calls = setup({ 'GET /versi/v1/unit/kp/nominal/PDL': grid, 'PUT /versi/v1/unit/kp/nominal/PDL': grid })
  const user = userEvent.setup()
  const sel = await screen.findByLabelText('Limbah batang Jan')
  await user.clear(sel)
  await user.type(sel, '125')
  await user.click(screen.getByRole('button', { name: 'Simpan nominal' }))
  await waitFor(() => expect(calls).toHaveBeenCalledWith('/api/v1/versi/v1/unit/kp/nominal/PDL',
    expect.objectContaining({ method: 'PUT', body: JSON.stringify({ sel: [{ baris_id: 'b1', bulan: 1, nilai: 125 }] }) })))
})

// FR-RKP-15 (c): beban bunga & bank adalah biaya, jadi sub-kategori PDO wajib (SRS-33 syarat 3).
it('FR-RKP-15: beban bunga HO menampilkan kolom sub-kategori PDO', async () => {
  setup({
    'GET /versi/v1/unit/kp/nominal/HBB': { ...grid, pusat_biaya: { kode: 'HBB', nama: 'Head Office - beban bunga & bank' },
      pos_anggaran_kode: 'B3', item: [{ ...grid.item[0], uraian: 'Bunga pinjaman', subkategori_ref: 's1', subkategori_nama: 'BUNGA BANK' }] },
    'GET /referensi/subkategori': [{ id: 's1', name: 'BUNGA BANK' }],
  }, 'HBB')
  expect(await screen.findByText(/Pos anggaran B3/)).toBeTruthy()
  expect(screen.getAllByText('Sub-kategori PDO').length).toBeGreaterThan(0)
  expect(screen.getByText('BUNGA BANK')).toBeTruthy()
})

// Tanpa hak ubah, panel menjelaskan alasannya alih-alih hanya "Belum ada item".
it('FR-RKP-15: peran selain Manajer Keuangan diberi tahu siapa yang mengisi', async () => {
  vi.stubGlobal('fetch', vi.fn(async () => Response.json({ success: true, data: { ...grid, item: [], total: 0 } })))
  render(<PanelNominalBulanan {...konteks} peran="ADMIN" pusat="PDL" />)
  expect(await screen.findByText('Item pendapatan ini ditambah dan diisi oleh Manajer Keuangan.')).toBeTruthy()
  expect(screen.queryByRole('button', { name: '＋ Tambah item' })).toBeNull()
  cleanup()
  render(<PanelNominalBulanan {...konteks} bolehUbah={false} pusat="PDL" />)
  expect(await screen.findByText(/tidak berstatus draf atau dikembalikan/)).toBeTruthy()
})
