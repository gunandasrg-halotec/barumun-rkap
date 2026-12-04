import { cleanup, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelAnggaranTahunan } from './AnggaranTahunan'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

const konteks = { tahun: '2027', sesi: { token: 'uji', pengguna: { id: 'u', nama: 'Uji', email: 'u@test' }, peran: 'MANAJER_KEUANGAN', unit: [] }, kedaluwarsa: vi.fn() }
const KP = { id: 'a', code: 'KP', name: 'Kota Pinang', is_active: true }
const BN = { id: 'b', code: 'BN', name: 'Binanga', is_active: true }
const HO = { id: 'c', code: 'HO', name: 'Head Office', is_active: true }
const refs = { unit: [KP, BN, HO], kebun: [{ id: 'k1', code: 'KP', name: 'Kota Pinang', units: [KP] }, { id: 'k2', code: 'BN', name: 'Binanga', units: [BN] }, { id: 'k3', code: 'HO', name: 'Head Office', units: [HO] }] }

const pos = (kode: string, nama: string, golongan: string, nilai: string, extra: object = {}) => ({
  kode, nama, golongan, ukuran: 'rp', nilai, terisi: nilai !== '0',
  rp_ha: null, rp_kg: null, persen_pendapatan: null, ...extra,
})
const tahunan = {
  versi: { id: 'v', kode: 'v0', status: 'disahkan' }, filter: 'semua', tampilan: 'pos',
  pos: [
    pos('P1', 'Penjualan TBS', 'pendapatan', '2000000'),
    pos('A1', 'Panen & potong buah', 'opex_kebun', '600000', { rp_ha: '60000', rp_kg: '600.00', persen_pendapatan: '30.00' }),
    pos('A2', 'Pengangkutan TBS', 'opex_kebun', '0'),
    pos('B1', 'Gaji & tunjangan Head Office', 'opex_ho', '50000'),
    pos('C1', 'Pemeliharaan TBM', 'capex', '240000'),
  ],
  hasil: { pendapatan: '2000000', biaya_produksi_kebun: '600000', laba_kotor_kebun: '1400000',
    laba_ternak: null, ebitda: '1350000', laba_sebelum_penyusutan_pajak: '1350000', capex: '240000', opex: '650000' },
  unit: [{ unit: 'KP', nama: 'KP', jenis: 'kebun', kebun_kode: 'KP', terisi: true, luas_tm: '10', kg: '1000' }],
  asumsi: { harga_tbs: { KP: '2000' }, luas_tm: '10', luas_tbm: '5', produksi_kg: '1000' },
  kpi: { cop_kebun: '600.00', hpp_lapangan: '600.00', harga_jual: '2000.00', biaya_produksi_per_ha: '60000',
    ebitda_per_ha: '135000', laba_kotor_per_ha: null, capex: '240000', capex_per_ha: '24000',
    potongan_sortasi_persen: null, harga_bersih: null },
}
const rinci = {
  ...tahunan,
  rinci: { pos: 'A1', item: [{ pusat_biaya: 'Panen', kelompok: 'Biaya panen', nilai: '600000',
    unit: [{ unit: 'KP', nilai: '400000' }, { unit: 'BN', nilai: '200000' }] }] },
}

function setup(ekstra: Record<string, object> = {}) {
  const calls = vi.fn(async (path: string) => {
    if (path.endsWith('/referensi/unit')) return Response.json({ success: true, data: refs })
    for (const [kunci, data] of Object.entries(ekstra)) {
      if (path.includes(kunci)) return Response.json({ success: true, data })
    }
    return Response.json({ success: true, data: tahunan })
  })
  vi.stubGlobal('fetch', calls)
  render(<PanelAnggaranTahunan {...konteks} />)
  return calls
}

// FR-LAP-08, SRS-37: urutan blok Asumsi dasar → Pendapatan → OPEX → EBITDA → CAPEX → KPI.
it('API-70: urutan blok pos dan baris hasil mengikuti BR-STR-01', async () => {
  setup()
  expect(await screen.findByRole('heading', { name: 'Asumsi dasar' })).toBeTruthy()
  const grup = Array.from(document.querySelectorAll('tbody .grup-anggaran th'), h => h.textContent)
  expect(grup).toEqual([
    'PENDAPATAN',
    'BIAYA OPERASIONAL (OPEX) — A. Biaya produksi kebun',
    'BIAYA OPERASIONAL (OPEX) — B. G&A Head Office',
    'BELANJA MODAL (CAPEX) — tidak masuk laba rugi',
  ])
  const hasil = Array.from(document.querySelectorAll('tbody .baris-total th'), h => h.textContent)
  expect(hasil).toEqual(['Total pendapatan', 'Total biaya produksi kebun', 'Laba kotor kebun (P1 + P2 − A)',
    'EBITDA', 'Laba sebelum penyusutan & pajak', 'Total CAPEX'])
  // Pos tanpa nilai diberi label "belum diisi" (SRS-37).
  expect(screen.getByRole('button', { name: /A2 Pengangkutan TBS/ }).textContent).toContain('belum diisi')
  // KPI BR-STR-02.
  expect(Array.from(document.querySelectorAll('.grid-kpi p'), h => h.textContent)).toEqual(
    ['COP kebun', 'HPP lapangan', 'Harga jual TBS', 'Biaya produksi / ha TM', 'EBITDA / ha TM', 'CAPEX'])
})

it('FR-LAP-08: membuka pos menampilkan item biaya dengan unit di bawahnya', async () => {
  setup({ 'rinci=A1': rinci })
  await screen.findByRole('button', { name: /A1 Panen & potong buah/ })
  await userEvent.click(screen.getByRole('button', { name: /A1 Panen & potong buah/ }))
  const item = await screen.findByText('Biaya panen')
  const barisItem = item.closest('tr')!
  expect(barisItem.textContent).toContain('Panen ›')
  // Unit menjadi baris di bawah item.
  const unit = Array.from(document.querySelectorAll('tbody tr'), tr => tr.textContent ?? '')
  expect(unit.some(t => t.startsWith('KP'))).toBe(true)
  expect(unit.some(t => t.startsWith('BN'))).toBe(true)
  // Tutup kembali.
  await userEvent.click(screen.getByRole('button', { name: /A1 Panen & potong buah/ }))
  expect(screen.queryByText('Biaya panen')).toBeNull()
})

it('SRS-37: opsi unit sebagai kolom dan tampilan 12 bulan memanggil API-70 dengan tampilan berbeda', async () => {
  const calls = setup()
  await screen.findByRole('heading', { name: 'Anggaran per pos' })
  await userEvent.click(screen.getByLabelText('Unit sebagai kolom'))
  expect(calls.mock.calls.some(([url]) => String(url).includes('tampilan=unit'))).toBe(true)
  await userEvent.click(screen.getByLabelText('Tampilkan 12 bulan'))
  expect(calls.mock.calls.some(([url]) => String(url).includes('tampilan=bulan'))).toBe(true)
  // Filter Head Office mematikan opsi unit sebagai kolom (SRS-37).
  await userEvent.click(screen.getByRole('button', { name: 'Head Office' }))
  expect(calls.mock.calls.some(([url]) => String(url).includes('filter=ho'))).toBe(true)
})

// S1-14: BR-STR-02, K-37 — KPI potongan sortasi & harga bersih.
it('BR-STR-02: KPI sortasi menampilkan anggaran dan realisasi "—" sampai X-02', async () => {
  setup({ 'filter=semua': { ...tahunan, kpi: { ...tahunan.kpi,
    potongan_sortasi_persen: { anggaran: '5.00', realisasi: null },
    harga_bersih: { anggaran: '1710.00', realisasi: null } } } })
  const kartu = (await screen.findByRole('heading', { name: 'KPI kebun penjual TBS' })).closest('section')!
  const sortasi = within(kartu).getByRole('rowheader', { name: 'Potongan sortasi' }).closest('tr')!
  expect(within(sortasi).getAllByRole('cell')[0].textContent).toBe('5%')
  expect(within(sortasi).getAllByRole('cell')[1].textContent).toBe('—')
  const harga = within(kartu).getByRole('rowheader', { name: 'Harga bersih' }).closest('tr')!
  expect(within(harga).getAllByRole('cell')[0].textContent).toContain('1.710')
  expect(within(harga).getAllByRole('cell')[1].textContent).toBe('—')
})

it('BR-STR-02: target belum ditetapkan ditulis "belum ditetapkan"', async () => {
  setup()
  const kartu = (await screen.findByRole('heading', { name: 'KPI kebun penjual TBS' })).closest('section')!
  expect(within(kartu).getByText('belum ditetapkan')).toBeTruthy()
})
