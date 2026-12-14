import { cleanup, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelArusKas } from './ArusKas'
import { PanelDasbor, PanelSerapan } from './Laporan'
import { TombolEkspor } from './Ekspor'
import { formatRupiah } from './format'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })
const konteks = { tahun: '2027', sesi: { token: 'uji', pengguna: { id: 'u', nama: 'Uji', email: 'u@test' }, peran: 'MANAJER_KEUANGAN', unit: [] }, kedaluwarsa: vi.fn() }
const versi = { id: 'versi', kode: 'v0', status: 'disahkan' }
const KP = { id: 'a', code: 'KP', name: 'Kota Pinang', is_active: true }
const HO = { id: 'b', code: 'HO', name: 'Head Office', is_active: true }
const refs = { unit: [KP, HO], kebun: [{ id: 'k', code: 'KP', name: 'Kota Pinang', units: [KP] }, { id: 'h', code: 'HO', name: 'Head Office', units: [HO] }] }
const nominal = { anggaran: 125, realisasi: 160, selisih: 35 }
const tanpaData = { anggaran: 125, realisasi: null, selisih: null }
function sukses(data: object) { return Response.json({ success: true, data }) }
function tanggal() { return '2026-11-27T10:00:00Z' }

it('API-63/BR-HO-01: tabel biaya HO tidak memuat pendapatan dan realisasi kosong bukan nol', async () => {
  const request = vi.fn(async (path: string) => {
    if (path.endsWith('/referensi/unit')) return sukses(refs)
    const ho = path.includes('filter=ho')
    const baris = { kode: 'total_biaya', nama: 'Total biaya', bulan: [nominal, tanpaData], total: nominal, setahun: 1500 }
    return sukses({
      versi, bulan_sd: 2, anggaran_kosong: false,
      meta: { sumber_basi: [{ server: 'barumun-pdo', terakhir_sukses_pada: tanggal() }] },
      pendapatan_mekari_status: 'belum dipetakan',
      kartu: [{ kode: 'biaya', nama: 'Biaya', ...nominal, capaian: 128, status: 'melebihi' }],
      bagian: [...(ho ? [] : [{ kode: 'pendapatan', nama: 'PENDAPATAN', baris: [] }]), { kode: 'biaya', nama: 'BIAYA', baris: [baris] }],
    })
  })
  vi.stubGlobal('fetch', request)
  render(<PanelArusKas {...konteks}/>)
  expect(await screen.findByText('Pendapatan Mekari: belum dipetakan.')).toBeTruthy()
  await userEvent.click(await screen.findByRole('button', { name: 'Kebun Kota Pinang' }))
  await userEvent.selectOptions(screen.getByLabelText('Unit'), 'KP')
  expect(request.mock.calls.some(([url]) => url.includes('filter=unit%3AKP'))).toBe(true)
  await userEvent.click(await screen.findByRole('button', { name: 'Head Office' }))
  expect(await screen.findByRole('heading', { name: 'Biaya Head Office per bulan' })).toBeTruthy()
  expect(screen.queryByText('PENDAPATAN')).toBeNull()
  expect(screen.queryByText(/Pendapatan Mekari/)).toBeNull()
  expect(screen.getByText(/Data per/)).toBeTruthy()
  const row = screen.getByRole('rowheader', { name: 'Total biaya' }).closest('tr')!
  const sel = within(row).getAllByRole('cell')
  expect(sel[4].textContent).toBe('—')
  expect(sel[5].textContent).toBe('—')
  expect(sel[2].className).toContain('angka-buruk')
  expect(sel[2].textContent).toContain(formatRupiah(35))
  expect(request.mock.calls.some(([url]) => url.includes('filter=ho'))).toBe(true)
})

it('API-60/64, FR-LAP-01: enam kartu OPEX/CAPEX berurutan dan filter konsolidasi diteruskan', async () => {
  const request = vi.fn(async (path: string) => path.includes('/laporan/dasbor')
    ? sukses({ versi: { ...versi, status: 'draf' }, label_versi: 'Draf — belum disahkan', unit: [], total: { kg: 1000, pendapatan: 3000, biaya: 2000, opex: 1800, capex: 200, cop_kebun: 18, hpp_lapangan: 20, hpp: 20, ebitda: 1200, belum_terpetakan: 0, profit_loss: 1200 } })
    : sukses({ versi, baris: [{ kode: 'biaya', nama: 'Pemeliharaan', total: 25, bulan: [25] }] }))
  vi.stubGlobal('fetch', request)
  const { container } = render(<PanelDasbor {...konteks}/>)
  await screen.findByText('Draf — belum disahkan')
  await screen.findByText('Laba (EBITDA)')
  expect(Array.from(container.querySelectorAll('.grid-kpi p'), h => h.textContent)).toEqual(['Produksi TBS', 'Pendapatan', 'Biaya operasional (OPEX)', 'COP kebun', 'Laba (EBITDA)', 'CAPEX'])
  await userEvent.selectOptions(screen.getByLabelText('Tingkat konsolidasi'), 'kategori')
  expect(await screen.findByRole('rowheader', { name: 'Pemeliharaan' })).toBeTruthy()
  expect(request.mock.calls.some(([url]) => url.endsWith('tingkat=kategori'))).toBe(true)
})

// S2-04, BR-STR-01 (K-40): keterangan kartu OPEX menyebut komponennya seperti mockup #/dasbor,
// bukan hanya daftar kode unit.
it('S2-04 BR-STR-01: keterangan kartu OPEX menyebut komponen A1–A6, ternak, dan HO beserta unit penyumbang', async () => {
  const request = vi.fn(async (path: string) => path.includes('/laporan/dasbor')
    ? sukses({ versi, unit: [
      { id: 'kp-id', unit_kode: 'KP', nama: 'Kota Pinang', kebun_kode: 'KP', jenis: 'kebun', status_siap: 'siap', kg: 2500, biaya: 2000 },
      { id: 'tr-id', unit_kode: 'KP-TERNAK', nama: 'Unit Usaha Ternak', kebun_kode: 'KP', jenis: 'ternak', status_siap: 'draf', kg: null, biaya: 500 },
      { id: 'ho-id', unit_kode: 'HO', nama: 'Head Office', kebun_kode: 'HO', jenis: 'ho', status_siap: 'belum', kg: null, biaya: 0 },
    ], total: { kg: 2500, pendapatan: 3000, biaya: 2500, opex: 2300, capex: 200, cop_kebun: 18, hpp_lapangan: 20, hpp: 20, ebitda: 700, belum_terpetakan: 0, profit_loss: 700 } })
    : sukses({ versi, baris: [] }))
  vi.stubGlobal('fetch', request)
  render(<PanelDasbor {...konteks}/>)
  const keterangan = await screen.findByText(/Biaya produksi kebun A1–A6 \+ ternak \(T\) \+ HO \(B1–B3\)/)
  // Unit penyumbang tetap disebut; unit tanpa biaya (HO) tidak.
  expect(keterangan.textContent).toContain('KP · KP-TERNAK')
  expect(keterangan.textContent).not.toContain('HO ·')
})

it('FR-LAP-01: dasbor memakai status, produksi, dan komposisi biaya dari API', async () => {
  const request = vi.fn(async (path: string) => {
    if (path.includes('/laporan/dasbor')) return sukses({ versi, unit: [
      { id: 'kp-id', unit_kode: 'KP', nama: 'Kota Pinang', kebun_kode: 'KP', jenis: 'kebun', status_siap: 'siap', kg: 2500, biaya: 2000 },
      { id: 'ho-id', unit_kode: 'HO', nama: 'Head Office', kebun_kode: 'HO', jenis: 'ho', status_siap: 'belum', kg: null, biaya: 0 },
    ], total: { kg: 2500, pendapatan: 3000, biaya: 2000, opex: 1800, capex: 200, cop_kebun: 18, hpp_lapangan: 20, hpp: 20, ebitda: 1200, belum_terpetakan: 0, profit_loss: 1200 } })
    if (path.includes('/versi/versi/unit/kp-id/pohon')) return sukses({ total: 2000, pusat_biaya: [{ kode: 'TM', nama: 'Pemeliharaan TM', total: 1000 }] })
    return sukses({ versi, baris: [] })
  })
  vi.stubGlobal('fetch', request)
  render(<PanelDasbor {...konteks}/>)
  expect(await screen.findByText('2,5 ton')).toBeTruthy()
  expect(screen.getByText(/1 dari 2 unit\/proyek/)).toBeTruthy()
  expect(screen.getByRole('link', { name: 'Kota Pinang' }).getAttribute('href')).toBe('#/unit/KP')
  expect(screen.getByRole('progressbar', { name: 'Biaya KP' })).toBeTruthy()
  expect(screen.queryByRole('progressbar', { name: 'Biaya HO' })).toBeNull()
  expect((await screen.findByRole('progressbar', { name: 'Pemeliharaan TM' })).getAttribute('value')).toBe('50')
})

// S2-03: kartu Produksi memakai satu aturan desimal — 1 desimal, tanpa desimal mulai 1.000 ton.
it('S2-03: tonase kartu dasbor seragam untuk unit kecil dan besar', async () => {
  const unit = (kode: string, kg: number) =>
    ({ id: `${kode}-id`, unit_kode: kode, nama: kode, kebun_kode: kode, jenis: 'kebun', status_siap: 'siap', kg, biaya: 1 })
  const request = vi.fn(async (path: string) => path.includes('/laporan/dasbor')
    ? sukses({ versi, unit: [unit('KP', 3_527_000), unit('BN', 638_950), unit('JM', 231_728)],
      total: { kg: 4_397_678, pendapatan: null, biaya: 3, opex: 3, capex: 0, cop_kebun: null, hpp_lapangan: null, hpp: null, ebitda: null, belum_terpetakan: 0, profit_loss: null } })
    : sukses({ versi, baris: [] }))
  vi.stubGlobal('fetch', request)
  render(<PanelDasbor {...konteks}/>)
  expect(await screen.findByText('4.398 ton')).toBeTruthy()
  expect(screen.getByText('KP 3.527 · BN 639,0 · JM 231,7 ton')).toBeTruthy()
})

// S2-01/S2-02: kolom Kelengkapan dan kartu "Belum dihitung" selama harga TBS belum ditetapkan.
it('S2-01/S2-02: dasbor menampilkan kelengkapan unit dan menahan pendapatan tanpa harga TBS', async () => {
  const request = vi.fn(async (path: string) => path.includes('/laporan/dasbor')
    ? sukses({ versi, kebun_tanpa_harga: ['BN', 'KP'], unit: [
      { id: 'kp-id', unit_kode: 'KP', nama: 'Kota Pinang', kebun_kode: 'KP', jenis: 'kebun', status_siap: 'draf', kg: 2500, biaya: 2000, kelengkapan: 60 },
      { id: 'bn-id', unit_kode: 'BN', nama: 'Binanga', kebun_kode: 'BN', jenis: 'kebun', status_siap: 'siap', kg: 1500, biaya: 1000, kelengkapan: 100 },
    ], total: { kg: 4000, pendapatan: null, biaya: 3000, opex: 2800, capex: 200, cop_kebun: null, hpp_lapangan: null, hpp: null, ebitda: null, belum_terpetakan: 0, profit_loss: null } })
    : sukses({ versi, baris: [] }))
  vi.stubGlobal('fetch', request)
  render(<PanelDasbor {...konteks}/>)
  // S2-02: angka yang bergantung pada harga TBS tidak ditampilkan sebagai Rp 0.
  expect(await screen.findByText('Harga TBS belum ditetapkan: BN, KP')).toBeTruthy()
  expect(screen.getAllByText('Belum dihitung')).toHaveLength(2)
  expect(screen.getByText('Menunggu harga TBS; tanpa harga, laba tidak dapat dihitung')).toBeTruthy()
  // S2-10: jalan pintas ke isian harga kebun yang belum punya harga (Manajer Keuangan).
  expect(screen.getByRole('link', { name: 'Tetapkan harga TBS BN' }).getAttribute('href')).toBe('#/kalender/BN')
  expect(screen.getByRole('link', { name: 'Tetapkan harga TBS KP' }).getAttribute('href')).toBe('#/kalender/KP')
  // S2-01: kemajuan pengisian per unit, unit siap 100%.
  expect(screen.getByRole('progressbar', { name: 'Kelengkapan KP' }).getAttribute('value')).toBe('60')
  expect(screen.getByRole('progressbar', { name: 'Kelengkapan BN' }).getAttribute('value')).toBe('100')
})

it('API-61: tampilkan angka kumulatif dan buka rincian pada unit terpilih', async () => {
  const request = vi.fn(async (path: string) => path.endsWith('/referensi/unit') ? sukses(refs) : sukses({
    versi, bulan_sd: 2, baris: [{ unit_kode: 'KP', subcategory_id: 'x', subcategory_name: 'Pemeliharaan',
      total: { anggaran_setahun: 1200, anggaran: 200, pengajuan: 205, realisasi: 160, serapan: 80 },
      bulan: [{ anggaran: 100, pengajuan: 95, realisasi: 80 }], status: 'melampaui_bulan' }],
  }))
  vi.stubGlobal('fetch', request)
  render(<PanelSerapan {...konteks}/>)
  expect(await screen.findByText('Melampaui pagu s.d. bulan')).toBeTruthy()
  expect(screen.getByText('80%')).toBeTruthy()
  await userEvent.click(screen.getByText('Pemeliharaan', { selector: 'summary' }))
  expect(within(screen.getByRole('region', { name: 'Rincian bulanan Pemeliharaan' })).getByText('Jan')).toBeTruthy()
  await userEvent.click(screen.getByRole('button', { name: 'HO' }))
  expect(request.mock.calls.some(([url]) => url.includes('unit=HO'))).toBe(true)
})

it('API-65: mengirim parameter ekspor dan unduhan privat memakai bearer', async () => {
  vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:uji'), revokeObjectURL: vi.fn() }))
  const request = vi.fn(async (path: string) => path.endsWith('/ekspor')
    ? sukses({ id: 'e', status: 'selesai', url_unduh: '/api/v1/ekspor/e/unduh?signature=uji' })
    : new Response('pdf'))
  vi.stubGlobal('fetch', request)
  render(<TombolEkspor laporan="arus-kas" parameter={{ tahun: 2027, filter: 'ho' }} token="uji" kedaluwarsa={konteks.kedaluwarsa}/>)
  await userEvent.selectOptions(screen.getByLabelText('Format ekspor'), 'pdf')
  await userEvent.click(screen.getByRole('button', { name: 'Ekspor' }))
  expect(request).toHaveBeenCalledWith('/api/v1/ekspor', expect.objectContaining({ method: 'POST', body: JSON.stringify({
    laporan: 'arus-kas', parameter: { tahun: 2027, filter: 'ho' }, format: 'pdf',
  }) }))
  await userEvent.click(await screen.findByRole('button', { name: 'Unduh' }))
  expect(request).toHaveBeenCalledWith('/api/v1/ekspor/e/unduh?signature=uji', expect.objectContaining({ headers: { Authorization: 'Bearer uji' } }))
})

// SRS-30, FR-LAP-07 (K-35): BIAYA dipisah OPEX dan CAPEX, masing-masing bersubtotal.
it('API-63: subtotal OPEX dan CAPEX ditebalkan dan mendahului total biaya', async () => {
  const baris = (kode: string, nama: string) => ({ kode, nama, bulan: [nominal], total: nominal, setahun: 1500 })
  vi.stubGlobal('fetch', vi.fn(async (path: string) => path.endsWith('/referensi/unit') ? sukses(refs) : sukses({
    versi, bulan_sd: 1, kartu: [],
    bagian: [{ kode: 'biaya', nama: 'BIAYA', baris: [
      baris('TM', 'Pemeliharaan TM'), baris('subtotal_opex', 'Subtotal Biaya operasional (OPEX)'),
      baris('TBM1', 'Pemeliharaan TBM I'), baris('subtotal_capex', 'Subtotal Investasi (CAPEX)'),
      baris('total_biaya', 'Total biaya'),
    ] }],
  })))
  render(<PanelArusKas {...konteks}/>)
  const opex = (await screen.findByRole('rowheader', { name: 'Subtotal Biaya operasional (OPEX)' })).closest('tr')!
  expect(opex.className).toContain('baris-total')
  const urut = Array.from(document.querySelectorAll('tbody th[scope="row"]'), h => h.textContent)
  expect(urut).toEqual(['Pemeliharaan TM', 'Subtotal Biaya operasional (OPEX)', 'Pemeliharaan TBM I',
    'Subtotal Investasi (CAPEX)', 'Total biaya'])
})

// S1-13: FR-LAP-02, SRS-31 — kolom dan kartu Ditransfer.
it('API-61: kolom Ditransfer, keterangan "belum", dan kartu ringkasan', async () => {
  vi.stubGlobal('fetch', vi.fn(async (path: string) => path.endsWith('/referensi/unit') ? sukses(refs) : sukses({
    versi, bulan_sd: 2,
    kartu: { nilai: 30000, pengajuan: 35000, persen_pengajuan: 85.71, belum_ditransfer: 5000, tersedia: true },
    baris: [{ unit_kode: 'KP', subcategory_id: 'x', subcategory_name: 'Pemeliharaan',
      total: { anggaran_setahun: 60000, anggaran: 10000, pengajuan: 35000, ditransfer: 30000,
        belum_ditransfer: 5000, realisasi: 25000, serapan: 250 },
      bulan: [{ anggaran: 5000, pengajuan: 35000, ditransfer: 30000, belum_ditransfer: 5000, realisasi: 25000 }],
      status: 'melampaui_bulan' }],
  })))
  render(<PanelSerapan {...konteks}/>)
  const tabel = await screen.findByRole('region', { name: 'Serapan per sub-kategori' })
  // Urutan kolom FR-LAP-02: Anggaran setahun, Pagu s.d., Pengajuan, Ditransfer, Realisasi, Serapan, Status.
  const luar = tabel.querySelector('table')!
  expect(Array.from(luar.querySelectorAll(':scope > thead th'), t => t.textContent)).toEqual(
    ['Sub-kategori PDO', 'Anggaran setahun', 'Pagu s.d. Des', 'Pengajuan', 'Ditransfer', 'Realisasi', 'Serapan', 'Status'])
  const baris = luar.querySelector(':scope > tbody > tr')!
  expect(Array.from(baris.querySelectorAll(':scope > td'))[3].textContent).toContain('belum')
  // Kartu ringkasan Ditransfer s.d. <bulan> dengan % dari pengajuan dan sisa.
  const kartu = screen.getByText('Ditransfer s.d. Des').closest('section')!
  expect(kartu.textContent).toContain('85,71% dari pengajuan')
  expect(kartu.textContent).toContain('belum')
})

it('API-61: sebelum X-01 rilis, Ditransfer tampil "—" dengan catatan sumber', async () => {
  vi.stubGlobal('fetch', vi.fn(async (path: string) => path.endsWith('/referensi/unit') ? sukses(refs) : sukses({
    versi, bulan_sd: 2,
    kartu: { nilai: null, pengajuan: 35000, persen_pengajuan: null, belum_ditransfer: null, tersedia: false },
    baris: [{ unit_kode: 'KP', subcategory_id: 'x', subcategory_name: 'Pemeliharaan',
      total: { anggaran_setahun: 60000, anggaran: 10000, pengajuan: 35000, ditransfer: null,
        belum_ditransfer: null, realisasi: 25000, serapan: 250 },
      bulan: [{ anggaran: 5000, pengajuan: 35000, ditransfer: null, realisasi: 25000 }], status: 'dalam' }],
  })))
  render(<PanelSerapan {...konteks}/>)
  const tabel = await screen.findByRole('region', { name: 'Serapan per sub-kategori' })
  const baris = tabel.querySelector('table')!.querySelector(':scope > tbody > tr')!
  expect(Array.from(baris.querySelectorAll(':scope > td'))[3].textContent).toBe('—')
  expect(screen.getByText(/belum dikirim aplikasi PDO/)).toBeTruthy()
  expect(screen.getByText('Ditransfer s.d. Des').closest('section')!.textContent).toContain('—')
})
