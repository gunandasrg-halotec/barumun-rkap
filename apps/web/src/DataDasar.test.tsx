import { cleanup, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelAreal } from './DataDasar'
import { PanelHarga, PanelKalender, PanelKegiatan } from './MasterData'

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

const unit = { id: 'unit-bn', code: 'BN', name: 'Binanga', is_active: true }
const kebun = { id: 'kebun-bn', code: 'BINANGA', name: 'Kebun Binanga', units: [unit] }
const sesi = (peran: string) => ({ peran, unit: [unit.id], token: 'uji', pengguna: { id: 'uji', nama: 'Uji', email: 'uji@example.test' } })
const konteks = (peran: string) => ({ sesi: sesi(peran), tahun: '2027', kedaluwarsa: vi.fn() })

function siapkanApi(hasil: Record<string, unknown>) {
  const calls = vi.fn(async (jalur: string, opsi: RequestInit) => {
    const kode = `${opsi.method ?? 'GET'} ${jalur.replace('/api/v1', '')}`
    const data = hasil[kode]
    if (data === undefined) throw new Error(`Permintaan tak terduga: ${kode}`)
    return Response.json({ success: true, data })
  })
  vi.stubGlobal('fetch', calls)
  return calls
}

const referensi = { unit: [unit], kebun: [kebun] }
const areal = {
  blok: [{
    id: 'blok-bn', kode_blok: 'BN-I', tahun_tanam: 2022, luas_ha: 12.4, pokok: 1600, status: 'TBM', aktif: true,
    komposisi: [{ tahun_tanam: 2022, fase: 'TBM3', luas_ha: 12.4, pokok: 1600 }],
  }],
  luas_non_tanaman: [],
}

it('API-10/11: fase dan luas non-tanaman disimpan, data dasar Panen tidak ikut dikirim', async () => {
  const calls = siapkanApi({
    'GET /referensi/unit': referensi, 'GET /tahun/2027/areal?unit=unit-bn': areal, 'PUT /tahun/2027/areal/unit-bn': null,
  })
  render(<PanelAreal {...konteks('MANAJER_KEBUN')} />)
  const pengguna = userEvent.setup()
  await pengguna.selectOptions(await screen.findByLabelText('Fase BN-I baris 1'), 'TM')
  await pengguna.type(screen.getByLabelText('Kantor (ha)'), '0.5')
  await pengguna.click(screen.getByRole('button', { name: 'Simpan areal' }))
  expect(calls).toHaveBeenCalledWith('/api/v1/tahun/2027/areal/unit-bn', expect.objectContaining({
    method: 'PUT', body: JSON.stringify({
      blok: [{ blok_ref: 'blok-bn', komposisi: [{ tahun_tanam: 2022, fase: 'TM', luas_ha: '12.4', pokok: 1600 }] }],
      luas_non_tanaman: [{ jenis: 'kantor', luas_ha: '0.5' }],
    }),
  }))
})

// ENT-15: satu blok dapat memuat beberapa tahun tanam, masing-masing dengan fase dan luasnya.
it('ENT-15: blok dipecah menjadi beberapa tahun tanam', async () => {
  const calls = siapkanApi({
    'GET /referensi/unit': referensi, 'GET /tahun/2027/areal?unit=unit-bn': areal, 'PUT /tahun/2027/areal/unit-bn': null,
  })
  render(<PanelAreal {...konteks('MANAJER_KEBUN')} />)
  const pengguna = userEvent.setup()
  await pengguna.click(await screen.findByRole('button', { name: '+ tahun tanam' }))
  await pengguna.clear(screen.getByLabelText('Luas BN-I baris 1'))
  await pengguna.type(screen.getByLabelText('Luas BN-I baris 1'), '10')
  await pengguna.type(screen.getByLabelText('Tahun tanam BN-I baris 2'), '2025')
  await pengguna.selectOptions(screen.getByLabelText('Fase BN-I baris 2'), 'TBM2')
  await pengguna.clear(screen.getByLabelText('Luas BN-I baris 2'))
  await pengguna.type(screen.getByLabelText('Luas BN-I baris 2'), '2.4')
  await pengguna.clear(screen.getByLabelText('Pokok BN-I baris 2'))
  await pengguna.type(screen.getByLabelText('Pokok BN-I baris 2'), '300')
  await pengguna.click(screen.getByRole('button', { name: 'Simpan areal' }))
  expect(calls).toHaveBeenCalledWith('/api/v1/tahun/2027/areal/unit-bn', expect.objectContaining({
    method: 'PUT', body: JSON.stringify({
      blok: [{ blok_ref: 'blok-bn', komposisi: [
        { tahun_tanam: 2022, fase: 'TBM3', luas_ha: '10', pokok: 1600 },
        { tahun_tanam: 2025, fase: 'TBM2', luas_ha: '2.4', pokok: 300 },
      ] }],
      luas_non_tanaman: [],
    }),
  }))
})

it('API-12: Admin menambah satuan dengan sinonim terpisah', async () => {
  const calls = siapkanApi({
    'GET /referensi/unit': { unit: [], kebun: [] }, 'GET /kegiatan': [], 'GET /bahan': [], 'GET /satuan': [],
    'GET /referensi/subkategori': [], 'POST /satuan': null,
  })
  render(<PanelKegiatan {...konteks('ADMIN')} />)
  const pengguna = userEvent.setup()
  const satuan = screen.getByRole('heading', { name: 'Satuan baku' }).closest('section')!
  await pengguna.click(within(satuan).getByRole('button', { name: 'Tambah' }))
  await pengguna.type(within(satuan).getByLabelText('Kode'), 'kg')
  await pengguna.type(within(satuan).getByLabelText('Nama'), 'Kilogram')
  await pengguna.type(within(satuan).getByLabelText('Sinonim, pisahkan dengan koma'), 'kgs, kilo')
  await pengguna.click(within(satuan).getByRole('button', { name: 'Simpan' }))
  expect(calls).toHaveBeenCalledWith('/api/v1/satuan', expect.objectContaining({
    method: 'POST', body: JSON.stringify({ kode: 'kg', nama: 'Kilogram', sinonim: ['kgs', 'kilo'] }),
  }))
})

it('API-13: pembaca memilih unit tarif Panen tanpa aksi ubah harga', async () => {
  siapkanApi({
    'GET /referensi/unit': referensi, 'GET /bahan': [], 'GET /satuan': [],
    'GET /tahun/2027/harga?kebun=BINANGA': { harga: [], riwayat: [], tarif_upah: [] },
    'GET /tahun/2027/harga?kebun=BINANGA&unit=unit-bn': { harga: [], riwayat: [], tarif_upah: [{ kode_pekerjaan: 'HK', nama: 'Upah HK', satuan: 'HK', tarif: '66000', berlaku_mulai: '2027-01-01' }] },
  })
  render(<PanelHarga {...konteks('KERANI')} />)
  await userEvent.setup().selectOptions(await screen.findByLabelText('Unit upah'), unit.id)
  expect(await screen.findByText('Upah HK')).toBeTruthy()
  expect(screen.queryByRole('button', { name: '+ Harga' })).toBeNull()
})

// S2-16, ENT-14: desimal API (`3148.000000`) tidak boleh tampil apa adanya di isian.
it('S2-16: isian asumsi tanpa nol di belakang koma dan nilai Rupiah terformat', async () => {
  siapkanApi({
    'GET /referensi/unit': referensi,
    'GET /tahun/2027/asumsi': [
      { id: 'a1', kunci: 'harga_tbs', kebun_kode: 'BINANGA', nilai: '3148.500000', satuan: 'Rp/kg' },
    ],
    'GET /tahun/2027/kalender': { hari_libur: [], bulan: [] },
    'GET /tahun/2027/kalender?unit=unit-bn': { hari_libur: [], bulan: [] },
  })
  render(<PanelKalender {...konteks('MANAJER_KEUANGAN')} />)
  const harga = await screen.findByLabelText('Harga TBS Kebun Binanga') as HTMLInputElement
  expect(harga.value).toBe('3148.5')
  expect(screen.getByText('Rp 3.149/kg')).toBeTruthy()
})

// S2-18, K-43: UMK, faktor upah mandor, dan kenaikan upah dihitung di kertas kerja Excel.
it('S2-18: isian UMK, faktor upah mandor, dan kenaikan upah tidak lagi ada', async () => {
  siapkanApi({
    'GET /referensi/unit': referensi, 'GET /tahun/2027/asumsi': [],
    'GET /tahun/2027/kalender': { hari_libur: [], bulan: [] },
    'GET /tahun/2027/kalender?unit=unit-bn': { hari_libur: [], bulan: [] },
  })
  render(<PanelKalender {...konteks('MANAJER_KEUANGAN')} />)
  expect(await screen.findByLabelText('Harga TBS Kebun Binanga')).toBeTruthy()
  for (const judul of ['UMK dasar (Rp)', 'Kenaikan upah (%)', 'Faktor upah mandor']) {
    expect(screen.queryByLabelText(judul)).toBeNull()
  }
  expect(screen.getByText(/tidak diisi di RKAP/)).toBeTruthy()
  expect(screen.getByText(/kertas kerja \(Excel\)/)).toBeTruthy()
})

// S2-10, FR-DAT-09: tabel harga TBS menunjukkan siapa dan kapan menetapkan; peran lain hanya membaca.
it('S2-10: jejak penetapan harga TBS tampil dan kebun yang dituju disorot', async () => {
  const data = {
    'GET /referensi/unit': referensi,
    'GET /tahun/2027/asumsi': [{ id: 'a1', kunci: 'harga_tbs', kebun_kode: 'BINANGA', nilai: '3000.000000', satuan: 'Rp/kg',
      ditetapkan_oleh: 'Rina Manajer', ditetapkan_pada: '2026-12-01T03:00:00Z' }],
    'GET /tahun/2027/kalender': { hari_libur: [], bulan: [] },
    'GET /tahun/2027/kalender?unit=unit-bn': { hari_libur: [], bulan: [] },
  }
  siapkanApi(data)
  const { unmount } = render(<PanelKalender {...konteks('MANAJER_KEUANGAN')} kodeKebun="BINANGA" />)
  const isian = await screen.findByLabelText('Harga TBS Kebun Binanga')
  expect(screen.getByText(/Rina Manajer/)).toBeTruthy()
  expect(screen.getByText(/1 Des 2026/)).toBeTruthy()
  // Jalan pintas membuka layar langsung pada isian kebun yang dituju.
  expect(document.activeElement).toBe(isian)
  expect(isian.closest('tr')?.className).toContain('baris-disorot')
  unmount()

  // Peran selain Manajer Keuangan: hanya angka dan keterangan penetapnya.
  siapkanApi(data)
  render(<PanelKalender {...konteks('KERANI')} />)
  expect(await screen.findByText('Ditetapkan Manajer Keuangan')).toBeTruthy()
  expect(screen.queryByLabelText('Harga TBS Kebun Binanga')).toBeNull()
})

// S2-15, ENT-14 (K-37): tabel harga TBS hanya untuk kebun yang punya unit penghasil TBS.
it('S2-15: harga TBS tidak ditawarkan untuk HO, unit ternak, dan proyek tanam ulang', async () => {
  const ho = { id: 'unit-ho', code: 'HO', name: 'Head Office', is_active: true }
  const ternak = { id: 'unit-kpt', code: 'KP-Ternak', name: 'Unit Usaha Ternak', is_active: true }
  const kp = { id: 'unit-kp', code: 'KP', name: 'Kota Pinang', is_active: true }
  const rpl = { id: 'unit-ssr', code: 'SS-RPL', name: 'Sosa - Replanting', is_active: true }
  siapkanApi({
    'GET /referensi/unit': { unit: [kp, ternak, ho, rpl], kebun: [
      { id: 'kebun-kp', code: 'KP', name: 'Kebun Kota Pinang', units: [kp, ternak] },
      { id: 'kebun-ho', code: 'HO', name: 'Head Office', units: [ho] },
      { id: 'kebun-ss', code: 'SS', name: 'Kebun Sosa', units: [rpl] },
    ] },
    'GET /tahun/2027/asumsi': [], 'GET /tahun/2027/kalender': { hari_libur: [], bulan: [] },
    'GET /tahun/2027/kalender?unit=unit-kp': { hari_libur: [], bulan: [] },
  })
  render(<PanelKalender {...konteks('MANAJER_KEUANGAN')} />)
  // Kebun KP tetap tampil: KP-Ternak diabaikan, bukan kebunnya.
  expect(await screen.findByLabelText('Harga TBS Kebun Kota Pinang')).toBeTruthy()
  const tabel = screen.getByRole('region', { name: 'Asumsi harga TBS' })
  expect(within(tabel).getAllByRole('rowheader').map(h => h.textContent)).toEqual(['Kebun Kota Pinang'])
  expect(within(tabel).queryByText(/Ternak/)).toBeNull()
  expect(screen.queryByLabelText('Harga TBS Head Office')).toBeNull()
  expect(screen.queryByLabelText('Harga TBS Kebun Sosa')).toBeNull()
})

it('API-15/16: menampilkan hari efektif dari server dan menyimpan harga TBS per kebun', async () => {
  const calls = siapkanApi({
    'GET /referensi/unit': referensi, 'GET /tahun/2027/asumsi': [], 'PUT /tahun/2027/asumsi': null,
    'GET /tahun/2027/kalender': { hari_libur: [], bulan: [] },
    'GET /tahun/2027/kalender?unit=unit-bn': {
      hari_libur: [{ tanggal: '2027-01-01', nama: 'Tahun Baru', jenis: 'nasional' }],
      bulan: [{ bulan: 1, hari_kalender: 31, minggu: 5, hari_libur: 1, hari_efektif: 25 }],
    },
  })
  render(<PanelKalender {...konteks('MANAJER_KEUANGAN')} />)
  const pengguna = userEvent.setup()
  expect(await screen.findByText('1 · Tahun Baru')).toBeTruthy()
  expect(screen.getByText('25')).toBeTruthy()
  await pengguna.type(screen.getByLabelText('Harga TBS Kebun Binanga'), '2900')
  await pengguna.click(screen.getByRole('button', { name: 'Simpan Harga TBS Kebun Binanga' }))
  expect(calls).toHaveBeenCalledWith('/api/v1/tahun/2027/asumsi', expect.objectContaining({
    method: 'PUT', body: JSON.stringify({ kunci: 'harga_tbs', kebun_kode: 'BINANGA', nilai: '2900', satuan: 'Rp/kg' }),
  }))
})
