import { cleanup, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { PanelAnggaranTahunan } from './AnggaranTahunan'
import { PanelArusKas } from './ArusKas'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })
beforeEach(() => {
  // Fullscreen API tidak tersedia di jsdom; lapisan tetap tampil penuh jendela (SRS-04).
  Object.defineProperty(document, 'fullscreenElement', { value: null, configurable: true })
})

const konteks = { tahun: '2027', sesi: { token: 'uji', pengguna: { id: 'u', nama: 'Uji', email: 'u@test' }, peran: 'MANAJER_KEUANGAN', unit: [] }, kedaluwarsa: vi.fn() }
const KP = { id: 'a', code: 'KP', name: 'Kota Pinang', is_active: true }
const HO = { id: 'c', code: 'HO', name: 'Head Office', is_active: true }
const refs = { unit: [KP, HO], kebun: [{ id: 'k1', code: 'KP', name: 'Kota Pinang', units: [KP] }, { id: 'k3', code: 'HO', name: 'Head Office', units: [HO] }] }
const sukses = (data: object) => Response.json({ success: true, data })

const pos = (kode: string, nama: string, golongan: string, nilai: string, unit: object[]) => ({
  kode, nama, golongan, ukuran: 'rp', nilai, terisi: nilai !== '0',
  rp_ha: '60000', rp_kg: '600.00', persen_pendapatan: '30.00', unit,
})
const tahunan = {
  versi: { id: 'v', kode: 'v0', status: 'disahkan' }, filter: 'semua', tampilan: 'unit',
  pos: [
    pos('A1', 'Panen & potong buah', 'opex_kebun', '600000', [
      { unit: 'KP', terisi: true, nilai: '600000', rp_ha: '60000', rp_kg: '600.00' },
      { unit: 'HO', terisi: false, nilai: '0', rp_ha: null, rp_kg: null },
    ]),
  ],
  hasil: { pendapatan: '2000000', capex: '0' },
  unit: [
    { unit: 'KP', nama: 'KP', jenis: 'kebun', kebun_kode: 'KP', terisi: true, luas_tm: '10', kg: '1000' },
    { unit: 'HO', nama: 'HO', jenis: 'ho', kebun_kode: 'HO', terisi: false, luas_tm: '0', kg: '0' },
  ],
  asumsi: { harga_tbs: { KP: '2000' }, luas_tm: '10', luas_tbm: '5', produksi_kg: '1000' },
  kpi: { cop_kebun: '600.00', hpp_lapangan: '600.00', harga_jual: '2000.00', biaya_produksi_per_ha: '60000',
    ebitda_per_ha: '135000', laba_kotor_per_ha: null, capex: '0', capex_per_ha: '0',
    potongan_sortasi_persen: null, harga_bersih: null },
}
const rinci = { ...tahunan, rinci: { pos: 'A1', item: [{ pusat_biaya: 'Panen', kelompok: 'Biaya panen',
  nilai: '600000', unit: [{ unit: 'KP', nilai: '600000' }] }] } }

function setupAnggaran() {
  const calls = vi.fn(async (path: string) => {
    if (path.endsWith('/referensi/unit')) return sukses(refs)
    if (path.includes('rinci=')) return sukses(rinci)
    return sukses(tahunan)
  })
  vi.stubGlobal('fetch', calls)
  render(<PanelAnggaranTahunan {...konteks} />)
  return calls
}

// S1-08: FR-LAP-08, SRS-04 — lapisan layar penuh dengan unit sebagai kolom.
it('FR-LAP-08: Presentasi membuka satu tabel dengan tiga kolom per unit dan kolom Total', async () => {
  setupAnggaran()
  await screen.findByRole('heading', { name: 'Anggaran per pos' })
  await userEvent.click(screen.getByRole('button', { name: '⛶ Presentasi' }))
  const lapisan = await screen.findByRole('dialog', { name: 'Anggaran per pos' })

  const kepala = within(lapisan).getAllByRole('row')[0]
  expect(Array.from(kepala.querySelectorAll('th'), t => t.textContent?.replace('belum diisi', '').trim()))
    .toEqual(['Pos anggaran', 'KP', 'HO', 'Total'])
  const subKepala = within(lapisan).getAllByRole('row')[1]
  // 3 kolom per unit × 2 unit + 4 kolom Total.
  expect(subKepala.querySelectorAll('th')).toHaveLength(2 * 3 + 4)
  expect(Array.from(subKepala.querySelectorAll('th'), t => t.textContent).slice(0, 3))
    .toEqual(['Rp jt', 'Rp rb/ha TM', 'Rp/kg TBS'])

  // Unit tanpa data tetap tampil dengan label "belum diisi" dan sel kosong.
  expect(within(kepala).getByText('belum diisi')).toBeTruthy()
  const barisPos = within(lapisan).getByRole('row', { name: /A1 Panen & potong buah/ })
  const sel = within(barisPos).getAllByRole('cell')
  expect(sel[0].textContent).toBe('0,6')
  expect(sel[3].textContent).toBe('—')
  expect(sel[9].textContent).toBe('30%')
})

it('FR-LAP-08: pos dapat dibuka/ditutup dan Esc menutup mode presentasi', async () => {
  setupAnggaran()
  await screen.findByRole('heading', { name: 'Anggaran per pos' })
  await userEvent.click(screen.getByRole('button', { name: '⛶ Presentasi' }))
  const lapisan = await screen.findByRole('dialog', { name: 'Anggaran per pos' })
  expect(document.body.classList.contains('presentasi-aktif')).toBe(true)

  await userEvent.click(within(lapisan).getByRole('button', { name: 'Buka semua' }))
  expect(await within(lapisan).findByText(/Biaya panen/)).toBeTruthy()
  await userEvent.click(within(lapisan).getByRole('button', { name: 'Tutup semua' }))
  expect(within(lapisan).queryByText(/Biaya panen/)).toBeNull()

  await userEvent.keyboard('{Escape}')
  expect(screen.queryByRole('dialog')).toBeNull()
  expect(document.body.classList.contains('presentasi-aktif')).toBe(false)
})

// S1-09: FR-LAP-07, SRS-30 — komponen layar penuh yang sama dipakai Ringkasan per bulan.
it('FR-LAP-07: Presentasi ringkasan per bulan memanggil ulang API-63 saat filter diubah', async () => {
  const nominal = { anggaran: 125, realisasi: 160, selisih: 35 }
  const calls = vi.fn(async (path: string) => path.endsWith('/referensi/unit') ? sukses(refs) : sukses({
    versi: { id: 'v', kode: 'v0', status: 'disahkan' }, bulan_sd: 2, kartu: [],
    bagian: [{ kode: 'biaya', nama: 'BIAYA', baris: [
      { kode: 'total_biaya', nama: 'Total biaya', bulan: [nominal, nominal], total: nominal, setahun: 1500 }] }],
  }))
  vi.stubGlobal('fetch', calls)
  render(<PanelArusKas {...konteks} />)
  await screen.findByRole('heading', { name: 'Ringkasan per bulan — format arus kas' })
  await userEvent.click(screen.getByRole('button', { name: '⛶ Presentasi' }))
  const lapisan = await screen.findByRole('dialog', { name: 'Ringkasan per bulan — format arus kas' })
  expect(within(lapisan).getByRole('rowheader', { name: 'Total biaya' })).toBeTruthy()

  // Filter dan Rinci per unit tetap dapat diubah di dalam mode presentasi (SRS-30).
  await userEvent.click(within(lapisan).getByLabelText('Rinci biaya per unit'))
  expect(calls.mock.calls.some(([url]) => String(url).includes('rinci_unit=1'))).toBe(true)
  await userEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Head Office' }))
  expect(calls.mock.calls.some(([url]) => String(url).includes('filter=ho'))).toBe(true)
  // Judul mengikuti filter Head Office (BR-HO-01).
  expect(await screen.findByRole('dialog', { name: 'Biaya Head Office per bulan' })).toBeTruthy()

  await userEvent.keyboard('{Escape}')
  expect(screen.queryByRole('dialog')).toBeNull()
})
