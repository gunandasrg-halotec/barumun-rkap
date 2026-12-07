import { cleanup, render, screen } from '@testing-library/react'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelArusKas } from './ArusKas'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

const konteks = { tahun: '2027', sesi: { token: 'uji', pengguna: { id: 'u', nama: 'Uji', email: 'u@test' }, peran: 'MANAJER_KEUANGAN', unit: [] }, kedaluwarsa: vi.fn() }
const KP = { id: 'a', code: 'KP', name: 'Kota Pinang', is_active: true }
const refs = { unit: [KP], kebun: [{ id: 'k1', code: 'KP', name: 'Kota Pinang', units: [KP] }] }
const sukses = (data: object) => Response.json({ success: true, data })

// S2-03, SRS-30: baris Produksi TBS bersatuan ton memakai aturan desimal format.ts,
// bukan angka kg apa adanya.
it('S2-03: baris produksi arus kas ditampilkan dalam ton', async () => {
  const kosong = { anggaran: null, realisasi: null, selisih: null }
  const bulan1 = { anggaran: 638_950, realisasi: 231_728, selisih: -407_222 }
  vi.stubGlobal('fetch', vi.fn(async (path: string) => path.endsWith('/referensi/unit') ? sukses(refs) : sukses({
    versi: { id: 'v', kode: 'v0', status: 'disahkan' }, bulan_sd: 1, kartu: [],
    bagian: [{ kode: 'pendapatan', nama: 'Pendapatan', baris: [
      { kode: 'produksi', nama: 'Produksi TBS', satuan: 'ton', bulan: [bulan1, ...Array(11).fill(kosong)], total: bulan1, setahun: 3_527_000 },
    ] }],
  })))
  render(<PanelArusKas {...konteks} />)
  expect(await screen.findByRole('rowheader', { name: 'Produksi TBS (ton)' })).toBeTruthy()
  expect(screen.getAllByText('639,0').length).toBeGreaterThan(0)
  expect(screen.getAllByText('231,7').length).toBeGreaterThan(0)
  // Anggaran setahun ≥ 1.000 ton tampil tanpa desimal.
  expect(screen.getByText('3.527')).toBeTruthy()
})
