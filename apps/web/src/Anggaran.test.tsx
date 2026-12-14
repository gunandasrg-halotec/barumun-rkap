import { cleanup, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelAnggaran } from './Anggaran'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })
const kp = { id:'kp', unit_kode:'KP', kebun_kode:'Kota Pinang', jenis:'kebun', status_siap:'draf', kg:2500, ton_ha:2.5, pendapatan:5000000, rp_kg:2000, biaya:123, hpp:30, profit_loss:4999877, luas_tm:2.5, biaya_tm_per_ha:'49', opex:123, capex:0, cop_kebun:30, hpp_lapangan:30, laba:4999877, kelengkapan:100 }
const ho = { ...kp, id:'ho', unit_kode:'HO', kebun_kode:'Head Office', jenis:'ho', biaya:440, opex:440, capex:0, kelengkapan:50 }
const ternak = { ...kp, id:'trn', unit_kode:'KP-Ternak', kebun_kode:'Kota Pinang', jenis:'ternak', kg:null, ton_ha:null, biaya:300, opex:300, capex:0, pendapatan:500, laba:200, cop_kebun:null, kelengkapan:25 }
const proyek = { ...kp, id:'rpl', unit_kode:'RPL-27', jenis:'proyek', proyek_id:'proyek' }
// S2-09: grid pendapatan lain-lain (P2) ikut dibaca layar Produksi & Pendapatan.
const pdl = { unit_kode:'KP', pusat_biaya:{kode:'PDL',nama:'Pendapatan lain-lain'}, pos_anggaran_kode:'P2', item:[], total:250000 }
const daftar = { versi:{id:'v1',kode:'v0',status:'draf',tahun:2027}, unit:[kp,ho,ternak,proyek], total:kp }
const setup = (rute:string, jawaban:Record<string,unknown>, kodeUnit='KP', peran='MANAJER_KEUANGAN') => {
  const calls = vi.fn(async (jalur:string, init:RequestInit) => {
    const k=`${init.method || 'GET'} ${jalur.slice(7)}`
    if(!(k in jawaban)) throw new Error('Permintaan tak terduga: '+k)
    return Response.json({ success:true, data:jawaban[k] })
  })
  vi.stubGlobal('fetch',calls)
  render(<PanelAnggaran rute={rute} kodeUnit={kodeUnit} tahun="2027" sesi={{token:'uji',unit:[],peran,pengguna:{id:'uji',nama:'Uji',email:'uji@example.test'}}} kedaluwarsa={vi.fn()} />)
  return calls
}

// FR-RKP-01, BR-HO-01, BR-TRK-01 (K-35): urutan kolom dan kolom relevan per jenis unit.
it('API-21: HO hanya OPEX/CAPEX dan Ternak tanpa produksi, ton/ha, dan COP', async () => {
  setup('rkap',{'GET /versi/v0/unit?tahun=2027':daftar})
  const kantor=(await screen.findByRole('link',{name:'HO'})).closest('tr')!
  // Kolom relevan HO: OPEX dan CAPEX saja (6 kolom lain kosong).
  expect(within(kantor).getAllByText('—')).toHaveLength(7)
  expect(within(kantor).getByText(/Rp.*440/)).toBeTruthy()
  const unitTernak=screen.getByRole('link',{name:'KP-Ternak'}).closest('tr')!
  // Ternak: produksi, ton/ha, Rp/kg, dan COP kebun tidak relevan.
  expect(within(unitTernak).getAllByText('—')).toHaveLength(5)
  expect(Array.from(document.querySelectorAll('thead th'), h => h.textContent)).toEqual(
    ['Kebun / unit / proyek','Status','Kelengkapan','Luas lahan (ha)','Ton/ha','Produksi (kg)','Harga TBS (Rp/kg)','Pendapatan','OPEX','CAPEX','COP kebun (Rp/kg)','Laba','Aksi'])
})

it('API-22: pohon membuka pusat biaya dan bulan server', async () => {
  const galatReact = vi.spyOn(console, 'error')
  try {
    // Kelompok sengaja berisi satu baris: unit yang masih kosong dibuka sendiri oleh S2-07,
    // sehingga klik pada pusat biaya justru menutupnya.
    setup('unit', {'GET /versi/v0/unit?tahun=2027':daftar,'GET /versi/v1/unit/kp/pohon?bulan=1': {
      unit:kp,total:100,pusat_biaya:[{id:'tm',kode:'TM',nama:'Pemeliharaan TM',total:100,bulan:[100],kelompok:[{id:'kel',nama:'Kelompok uji',total:100,bulan:[100],
        baris:[{id:'baris',uraian:'Baris uji',total:100,bulan:[100]}]}]}],
    }})
    const user=userEvent.setup()
    // S2-06 menambah tombol ＋ Kelompok di baris yang sama, jadi tombol bukanya disebut persis.
    await user.click(await screen.findByRole('button',{name:'▸ Pemeliharaan TM'}))
  const kartuTm = screen.getByText('Biaya TM per ha').closest('section')!
  expect(within(kartuTm).getByText(/Rp.*49/)).toBeTruthy()
  expect(within(kartuTm).getByText('Pemeliharaan TM ÷ 2,5 ha')).toBeTruthy()
    expect(screen.getByText('Kelompok uji')).toBeTruthy()
    await user.click(screen.getByLabelText('Tampilkan 12 bulan'))
    expect(screen.getByRole('columnheader',{name:'Des'})).toBeTruthy()
    expect(galatReact.mock.calls.some(([pesan]) => String(pesan).includes('same key'))).toBe(false)
  } finally {
    galatReact.mockRestore()
  }
})

it('API-21, CALC-04: biaya TM per ha tidak dibuat-buat saat areal TM kosong', async () => {
  setup('unit', {
    'GET /versi/v0/unit?tahun=2027': { ...daftar, unit: [{ ...kp, luas_tm: 0, biaya_tm_per_ha: null }] },
    'GET /versi/v1/unit/kp/pohon?bulan=1': { unit: kp, pusat_biaya: [] },
  })
  const kartuTm = (await screen.findByText('Biaya TM per ha')).closest('section')!
  expect(within(kartuTm).getByText('—')).toBeTruthy()
})

it('API-25: menyimpan hanya sel nominal yang berubah', async () => {
  const biaya={total:0,kelompok:[{kelompok_no:1,nama:'Gaji',pusat_biaya_kode:'GSK',item:[{id:'item',uraian:'Mandor',bulan:Array(12).fill(0),total:0}]}]}
  const calls=setup('umum',{'GET /versi/v0/unit?tahun=2027':daftar,'GET /versi/v1/unit/kp/biaya-umum':biaya,'GET /referensi/subkategori':[], 'PUT /versi/v1/unit/kp/biaya-umum':biaya})
  const user=userEvent.setup()
  await user.click(await screen.findByRole('button',{name:/1\. Gaji/}))
  const sel=screen.getByLabelText('Mandor Jan')
  await user.clear(sel)
  await user.type(sel,'12')
  await user.click(screen.getByRole('button',{name:'Simpan nominal'}))
  await waitFor(()=>expect(calls).toHaveBeenCalledWith('/api/v1/versi/v1/unit/kp/biaya-umum',expect.objectContaining({method:'PUT',body:JSON.stringify({sel:[{item_id:'item',bulan:1,nilai:12}]})})))
})

// S2-10, FR-DAT-09, BR-PND-01: tanpa harga TBS, layar produksi menautkan ke penetapan harga.
it('S2-10: Produksi & Pendapatan menautkan ke isian harga TBS kebun tanpa harga', async () => {
  const tanpaHarga = { ...daftar, unit: [{ ...kp, rp_kg: null }, ho, ternak, proyek] }
  setup('produksi', { 'GET /versi/v0/unit?tahun=2027': tanpaHarga,
    'GET /versi/v1/unit/kp/produksi': { bulan: [{ bulan: 1, kg: 777 }], histori: [], harga_tbs: null },
    'GET /versi/v1/unit/kp/nominal/PDL': pdl })
  const tautan = await screen.findByRole('link', { name: 'Tetapkan harga TBS Kota Pinang' })
  expect(tautan.getAttribute('href')).toBe('#/kalender/Kota%20Pinang')
  cleanup()
  setup('produksi', { 'GET /versi/v0/unit?tahun=2027': daftar,
    'GET /versi/v1/unit/kp/produksi': { bulan: [{ bulan: 1, kg: 777 }], histori: [], harga_tbs: '2000' },
    'GET /versi/v1/unit/kp/nominal/PDL': pdl })
  expect(await screen.findByText('777')).toBeTruthy()
  expect(screen.queryByRole('link', { name: /Tetapkan harga TBS/ })).toBeNull()
})

// Histori produksi: baris tahun, kolom bulan, agar bulan yang sama antartahun dapat dibandingkan.
it('histori produksi tampil sebagai tabel tahun × bulan dengan total', async () => {
  setup('produksi', { 'GET /versi/v0/unit?tahun=2027': daftar,
    'GET /versi/v1/unit/kp/produksi': { bulan: [], harga_tbs: '2000', histori: [
      { tahun: 2023, bulan: 1, kg: 187180 }, { tahun: 2023, bulan: 2, kg: 142130 },
      { tahun: 2024, bulan: 2, kg: 137035 } ] },
    'GET /versi/v1/unit/kp/nominal/PDL': pdl })
  const judul = await screen.findByRole('heading', { name: 'Histori produksi (kg)' })
  const tabel = within(judul.closest('section')!).getByRole('table')
  const baris = within(tabel).getAllByRole('row')
  expect(within(baris[0]).getAllByRole('columnheader').map(c => c.textContent)).toEqual(
    ['Tahun', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des', 'Total'])
  expect(within(baris[1]).getByRole('rowheader').textContent).toBe('2023')
  expect(within(baris[1]).getAllByRole('cell').map(c => c.textContent).slice(0, 2)).toEqual(['187.180', '142.130'])
  expect(within(baris[1]).getAllByRole('cell').at(-1)!.textContent).toBe('329.310')
  expect(within(baris[2]).getAllByRole('cell')[1].textContent).toBe('137.035')
})

// S2-24, K-41, BR-TRK-01: Gaji & Biaya Umum berlaku untuk kebun dan unit ternak, bukan HO
// (templatnya belum ada, K-12) dan bukan proyek; pos anggarannya berbeda menurut jenis unit.
it('S2-24: pilihan unit Gaji & Biaya Umum dan keterangan pos per jenis unit', async () => {
  const biaya = { total:0, kelompok:[{ kelompok_no:1, nama:'Gaji', pusat_biaya_kode:'GSK', item:[] }] }
  setup('umum', {'GET /versi/v0/unit?tahun=2027':daftar, 'GET /versi/v1/unit/kp/biaya-umum':biaya, 'GET /referensi/subkategori':[]})
  const tab = (await screen.findByRole('link',{name:'KP'})).closest('nav')!
  expect(within(tab).getAllByRole('link').map(a => a.textContent)).toEqual(['KP','KP-Ternak'])
  expect(await screen.findByText(/A6 — Biaya umum kebun/)).toBeTruthy()
  cleanup()

  setup('umum', {'GET /versi/v0/unit?tahun=2027':daftar, 'GET /versi/v1/unit/trn/biaya-umum':biaya, 'GET /referensi/subkategori':[]}, 'KP-Ternak')
  expect(await screen.findByText(/T — Biaya ternak/)).toBeTruthy()
  expect(screen.queryByText(/A6 — Biaya umum kebun/)).toBeNull()
})

it('API-26/29: membaca produksi dan WBD dari API terpisah', async () => {
  setup('produksi',{'GET /versi/v0/unit?tahun=2027':daftar,'GET /versi/v1/unit/kp/produksi':{bulan:[{bulan:1,kg:777}],histori:[]},
    'GET /versi/v1/unit/kp/nominal/PDL':pdl})
  expect(await screen.findByText('777')).toBeTruthy()
  cleanup()
  setup('unit',{'GET /versi/v0/unit?tahun=2027':daftar,'GET /proyek/proyek/wbd':{id:'proyek',nama:'Tanam Ulang Uji',total:11,kelompok:[]},'GET /referensi/subkategori':[]},'RPL-27')
  expect(await screen.findByRole('heading',{name:/WBD anggaran tanam ulang — Tanam Ulang Uji/})).toBeTruthy()
})

// S2-07, FR-RKP-04, NFR-11: jalan masuk form terlihat tanpa mencari, dan bila layar terkunci
// pengguna diberi tahu sebabnya — peran atau status versi.
const pohonKosong = { unit:kp, total:0, pusat_biaya:[
  {id:'tm',kode:'TM',nama:'Pemeliharaan TM',total:0,bulan:[0],kelompok:[{id:'kel',nama:'Pemupukan',total:0,bulan:[0],baris:[]}]}] }

it('S2-07: unit kosong terbuka sendiri dan tiap kelompok menawarkan form atau impor', async () => {
  setup('unit', {'GET /versi/v0/unit?tahun=2027':daftar,'GET /versi/v1/unit/kp/pohon?bulan=1':pohonKosong})
  // Butir 2: kelompok terlihat tanpa membuka pusat biaya satu per satu.
  expect(await screen.findByText('Pemupukan')).toBeTruthy()
  const baris = screen.getByText(/Belum ada rincian/).closest('td')!
  expect(within(baris).getByRole('button',{name:'＋ Tambah rincian'})).toBeTruthy()
  expect(within(baris).getByRole('link',{name:'Impor Excel'}).getAttribute('href')).toBe('#/impor/KP')
  expect(screen.queryByText(/Anda masuk sebagai|Versi sudah diajukan/)).toBeNull()
})

it('S2-07: peran bukan penyusun diberi tahu alasannya, tanpa tombol tambah', async () => {
  setup('unit', {'GET /versi/v0/unit?tahun=2027':daftar,'GET /versi/v1/unit/kp/pohon?bulan=1':pohonKosong}, 'KP', 'DIREKTUR_KEUANGAN')
  expect(await screen.findByText('Anda masuk sebagai Direktur Keuangan — penyusunan dilakukan Manajer Keuangan/Manajer Kebun/Staf Agronomi.')).toBeTruthy()
  expect(await screen.findByText(/Belum ada rincian/)).toBeTruthy()
  expect(screen.queryByRole('button',{name:'＋ Tambah rincian'})).toBeNull()
})

it('S2-07: versi yang sudah diajukan menyebut status versi sebagai alasannya', async () => {
  const diajukan = { ...daftar, versi:{...daftar.versi, status:'diajukan'} }
  setup('unit', {'GET /versi/v0/unit?tahun=2027':diajukan,'GET /versi/v1/unit/kp/pohon?bulan=1':pohonKosong})
  expect(await screen.findByText(/Versi sudah diajukan \(diajukan\)/)).toBeTruthy()
  expect(await screen.findByText(/Belum ada rincian/)).toBeTruthy()
  expect(screen.queryByRole('button',{name:'＋ Tambah rincian'})).toBeNull()
})

// S2-06, K-42, API-72: kelompok kegiatan ditambah dari master kegiatan, tanpa nama bebas,
// dan kelompok kosong dapat dihapus kembali.
it('S2-06: drawer menambah kelompok dari master kegiatan, bukan nama ketikan', async () => {
  const calls = setup('unit', {'GET /versi/v0/unit?tahun=2027':daftar,'GET /versi/v1/unit/kp/pohon?bulan=1':pohonKosong,
    'GET /pusat-biaya/tm/kegiatan-tersedia': { pusat_biaya:{id:'tm',kode:'TM',nama:'Pemeliharaan TM',unit_kode:'KP'},
      kegiatan:[{id:'keg-pp',kode:'TM-PP',nama:'Pemupukan',pos_anggaran_default:'A3'}] },
    'POST /pusat-biaya/tm/kelompok': { kelompok:{id:'kel-baru',nama:'Pemupukan',pos_anggaran_kode:'A3'}, baris:[] }})
  const user = userEvent.setup()
  await user.click(await screen.findByRole('button',{name:'Tambah kelompok kegiatan Pemeliharaan TM'}))
  const drawer = await screen.findByRole('dialog',{name:'Tambah kelompok kegiatan'})
  // Pilihan datang dari master; tidak ada isian nama.
  expect(within(drawer).getByText('TM-PP')).toBeTruthy()
  expect(within(drawer).getByText('A3')).toBeTruthy()
  expect(within(drawer).queryByRole('textbox')).toBeNull()
  await user.click(within(drawer).getByRole('button',{name:'Tambah kelompok'}))
  await waitFor(()=>expect(calls).toHaveBeenCalledWith('/api/v1/pusat-biaya/tm/kelompok',
    expect.objectContaining({method:'POST',body:JSON.stringify({kegiatan_id:'keg-pp'})})))
})

it('S2-06: kelompok kosong dapat dihapus, dan tombolnya tidak ada di pusat biaya templat', async () => {
  const calls = setup('unit', {'GET /versi/v0/unit?tahun=2027':daftar,'GET /versi/v1/unit/kp/pohon?bulan=1':{...pohonKosong,
    pusat_biaya:[...pohonKosong.pusat_biaya,
      {id:'gsk',kode:'GSK',nama:'Gaji staf & karyawan kebun',total:0,bulan:[0],kelompok:[{id:'kel-gsk',nama:'Gaji',total:0,bulan:[0],baris:[]}]}]},
    'DELETE /kelompok/kel':null})
  const user = userEvent.setup()
  await user.click(await screen.findByRole('button',{name:'Hapus kelompok Pemupukan'}))
  await waitFor(()=>expect(calls).toHaveBeenCalledWith('/api/v1/kelompok/kel',expect.objectContaining({method:'DELETE'})))
  // ERR-RKP-02: GSK memakai templat Gaji & Biaya Umum, jadi kelompoknya tidak dikelola di sini.
  expect(screen.queryByRole('button',{name:'Hapus kelompok Gaji'})).toBeNull()
  expect(screen.queryByRole('button',{name:'Tambah kelompok kegiatan Gaji staf & karyawan kebun'})).toBeNull()
})

// S2-09, FR-RKP-09, FR-RKP-15 (a), API-70: pendapatan unit dalam satu layar.
it('S2-09: Produksi & Pendapatan menjumlahkan P1 + P2 dan membuka grid PDL yang sama', async () => {
  setup('produksi', {'GET /versi/v0/unit?tahun=2027':daftar,
    'GET /versi/v1/unit/kp/produksi':{bulan:[{bulan:1,kg:777}],histori:[],harga_tbs:'2000',pendapatan_setahun:1000000},
    'GET /versi/v1/unit/kp/nominal/PDL':pdl})
  const user = userEvent.setup()
  // Total = P1 + P2 (API-70); nilainya datang dari grid nominal bulanan, jadi ditunggu dulu.
  const total = (await screen.findByText(/^Rp.1\.250\.000$/)).closest('section')!
  expect(within(total).getByText('Total pendapatan')).toBeTruthy()
  const p2 = screen.getByText(/^Rp.250\.000$/).closest('section')!
  expect(within(p2).getByText('P2 pendapatan lain-lain')).toBeTruthy()
  const p1 = screen.getByText('P1 penjualan TBS').closest('section')!
  expect(within(p1).getByText(/^Rp.1\.000\.000$/)).toBeTruthy()
  // Tombolnya membuka grid nominal bulanan yang sama dengan di pohon anggaran.
  await user.click(screen.getByRole('button',{name:'Isi pendapatan lain-lain'}))
  expect(await screen.findByRole('heading',{name:/Pendapatan lain-lain — KP/})).toBeTruthy()
})

it('S2-09: unit ternak mengisi pendapatan ternak di layar yang sama, HO tidak tampil', async () => {
  const ptr = { unit_kode:'KP-Ternak', pusat_biaya:{kode:'PTR',nama:'Pendapatan ternak'}, pos_anggaran_kode:'P3', item:[], total:400000 }
  setup('produksi', {'GET /versi/v0/unit?tahun=2027':daftar,'GET /versi/v1/unit/trn/nominal/PTR':ptr}, 'KP-Ternak')
  const user = userEvent.setup()
  const kartu = (await screen.findByText(/^Rp.400\.000$/)).closest('section')!
  expect(within(kartu).getByText('P3 pendapatan ternak')).toBeTruthy()
  // BR-HO-01: Head Office tidak punya layar Produksi & Pendapatan.
  const tab = screen.getByRole('navigation',{name:'Unit anggaran'})
  expect(within(tab).getAllByRole('link').map(a=>a.textContent)).toEqual(['KP','KP-Ternak'])
  await user.click(screen.getByRole('button',{name:'Isi pendapatan ternak'}))
  expect(await screen.findByRole('heading',{name:/Pendapatan ternak — KP-Ternak/})).toBeTruthy()
})

// S2-21, FR-IMP-02: batch yang berhenti sebelum disimpan ditandai di pohon anggaran.
it('S2-21: pohon anggaran menyebut batch yang belum disimpan', async () => {
  setup('unit', {'GET /versi/v0/unit?tahun=2027':daftar,
    'GET /versi/v1/unit/kp/pohon?bulan=1':{...pohonKosong, batch_tertunda:1}})
  const catatan = await screen.findByText(/1 batch belum disimpan/)
  expect(within(catatan).getByRole('link',{name:'Selesaikan di Impor Excel'}).getAttribute('href')).toBe('#/impor/KP')
})
