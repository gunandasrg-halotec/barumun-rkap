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
// S2-21: layar impor selalu membaca status pengisian per pusat biaya unit terpilih.
const statusDasar = { unit_kode: 'KP', jenis: 'kebun', batch_tertunda: [], pusat_biaya: [
  { kode: 'TM', nama: 'Pemeliharaan TM', status: 'kosong', baris: 0, baris_impor: 0, total: '0', impor: null }] }

function setup(jawaban: Record<string, unknown>, peran = 'MANAJER_KEBUN', dataDaftar: unknown = daftar) {
  const panggilan = vi.fn(async (jalur: string, init: RequestInit) => {
    const k = `${init.method || 'GET'} ${jalur.slice(7)}`
    if (k === `GET ${daftarJalur}`) return Response.json({ success: true, data: dataDaftar })
    if (k === `GET ${koleksi}/status` && !(k in jawaban)) return Response.json({ success: true, data: statusDasar })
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

it('FR-IMP-01, K-12, K-41: impor per bagian; jenis yang tidak dapat dipilih menyebut alasannya, dan jenis terpilih dijelaskan', async () => {
  setup({})
  const user = userEvent.setup()
  const pilih = await screen.findByLabelText('Jenis templat') as HTMLSelectElement
  const opsi = (nama: RegExp) => within(pilih).getByRole('option', { name: nama }) as HTMLOptionElement
  expect(pilih.value).toBe('produksi')
  expect(within(pilih).queryByRole('option', { name: /Areal/ })).toBeNull()
  // Berkas 2027 format lama (mis. lembar "Produksi 27") tetap dapat diunggah per bagian.
  expect(opsi(/^Excel kebun 2027 \(format lama\)$/).disabled).toBe(false)
  expect(screen.getByText('Histori bulanan, target kg/ha, BJR, sebaran')).toBeTruthy()
  expect(opsi(/^Head Office — templat menyusul \(K-12\)$/).disabled).toBe(true)
  expect(opsi(/^Traksi & kendaraan — templat menyusul/).disabled).toBe(true)
  expect(opsi(/^Gaji & Biaya Umum — khusus Manajer Keuangan$/).disabled).toBe(true)
  expect(opsi(/^Panen$/).disabled).toBe(false)
  await user.selectOptions(pilih, 'panen')
  expect(screen.getByText('Biaya panen dan alat panen')).toBeTruthy()
})

it('S2-23, K-41: unit ternak dapat memilih templat Ternak, Gaji & Biaya Umum, dan format lama 2027', async () => {
  const ternak = { id: 'trn', unit_kode: 'KP-Ternak', kebun_kode: 'Kota Pinang', jenis: 'ternak' }
  setup({ 'GET /versi/v1/unit/trn/impor/status': { ...statusDasar, unit_kode: 'KP-Ternak', jenis: 'ternak' } },
    'MANAJER_KEUANGAN', { ...daftar, unit: [ternak] })
  const pilih = await screen.findByLabelText('Jenis templat') as HTMLSelectElement
  const opsi = (nama: RegExp) => within(pilih).getByRole('option', { name: nama }) as HTMLOptionElement
  expect(pilih.value).toBe('ternak')
  expect(opsi(/^Ternak$/).disabled).toBe(false)
  expect(opsi(/^Gaji & Biaya Umum$/).disabled).toBe(false)
  expect(opsi(/^Panen — tidak berlaku untuk unit ternak$/).disabled).toBe(true)
  expect(opsi(/^Excel kebun 2027 \(format lama\)$/).disabled).toBe(false)
})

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
  expect((unggah.body as FormData).get('jenis_templat')).toBe('produksi')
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

it('S2-20, FR-IMP-04: rekonsiliasi per pusat biaya, jumlahnya, dan baris tanpa sub-kategori di atas tombol Simpan', async () => {
  const kedua = { ...baris, id: 'baris-2', baris_excel: 18, hasil_pemetaan: { subkategori_ref: 's1' },
    total_excel: '8000', total_hitung: '8000', selisih: '0' }
  const dua = {
    ...batch,
    baris: [{ ...baris, hasil_pemetaan: { uraian: 'Bahan uji' } }, kedua],
    temuan: [peringatan],
    ringkasan: { ...batch.ringkasan, pusat_biaya: [
      { kode: 'TM', nama: 'Pemeliharaan TM', ...baris },
      { kode: 'PNN', nama: 'Panen', ...kedua },
    ] },
  }
  setup({ [`POST ${koleksi}`]: { ...dua, status: 'diunggah' }, 'GET /impor/b1': dua })
  const user = userEvent.setup()
  await pilihBerkas(user)

  // Jumlah seluruh pusat biaya: Excel 12.000 + 8.000, hitung 14.500 + 8.000, selisih 2.500.
  const total = (await screen.findByText('Jumlah KP')).closest('tr')!
  expect(within(total).getAllByRole('cell').map(sel => sel.textContent?.replace(/\s/g, ' ')))
    .toEqual(['Rp 20.000', 'Rp 22.500', 'Rp 2.500'])
  // Satu dari dua baris belum punya sub-kategori PDO.
  expect(screen.getByText(/1 baris belum punya sub-kategori PDO/)).toBeTruthy()
  // Selisih nilai tidak boleh ikut tombol konfirmasi borongan; hanya tombol per baris.
  expect(screen.queryByRole('button', { name: /Konfirmasi peringatan selain/ })).toBeNull()
  expect(screen.getByRole('button', { name: /Konfirmasi ERR-IMP-13/ })).toBeTruthy()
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

// S2-21, FR-IMP-01..03, FR-RKP-01: bagian mana yang belum diimpor, dan batch yang berhenti.
it('S2-21: status per pusat biaya dan tanda batch belum disimpan', async () => {
  setup({ [`GET ${koleksi}/status`]: { unit_kode:'KP', jenis:'kebun', batch_tertunda:[{id:'b9',nama_berkas:'tm.xlsx',status:'divalidasi',pada:'2027-01-05T09:00:00Z'}],
    pusat_biaya:[
      {kode:'TM',nama:'Pemeliharaan TM',status:'batch_tertunda',baris:0,baris_impor:0,total:'0',impor:null},
      {kode:'PNN',nama:'Panen',status:'diimpor',baris:3,baris_impor:3,total:'900000',impor:{nama_berkas:'panen.xlsx',pada:'2027-01-04T09:00:00Z',total:'900000'}},
      {kode:'ANG',nama:'Angkutan TBS',status:'form',baris:2,baris_impor:0,total:'500000',impor:null},
      {kode:'BIB',nama:'Bibitan',status:'kosong',baris:0,baris_impor:0,total:'0',impor:null}] } })
  expect(await screen.findByText('Belum ada data')).toBeTruthy()
  expect(screen.getByText('Diisi lewat form')).toBeTruthy()
  expect(screen.getByText(/Diimpor 4\/1\/2027 · panen\.xlsx/)).toBeTruthy()
  expect(screen.getByText('Batch belum disimpan')).toBeTruthy()
  expect(screen.getByText(/1 batch belum disimpan/)).toBeTruthy()
  expect(screen.getByRole('button', { name: 'tm.xlsx' })).toBeTruthy()
})
