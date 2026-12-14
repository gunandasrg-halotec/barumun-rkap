import { useEffect, useState } from 'react'
import { api, GalatApi, unduhTemplat, type Sesi } from './api'
import { angka, Galat, PERAN_PENYUSUN, useDataAnggaran, type Angka, type Unit } from './anggaranBersama'

type Konteks = { sesi: Sesi; tahun: string; kedaluwarsa: () => void; kodeUnit?: string; versi?: string }
type Temuan = { id: string; impor_baris_id: string | null; tingkat: 'galat' | 'peringatan'; kode: string; pesan: string; dikonfirmasi_pada: string | null }
type Baris = {
  id: string; lembar: string; baris_excel: number; data_mentah: { uraian?: string }
  hasil_pemetaan: { uraian?: string; bahan_id?: string; subkategori_ref?: string } | null
  total_excel: Angka; total_hitung: Angka; selisih: Angka
}
type Ringkasan = { nama: string; kode: string; total_excel: Angka; total_hitung: Angka; selisih: Angka }
type Harga = { bahan: string; tarif_excel: Angka; tarif_kebun: Angka; tarif_hitung: Angka }
type Batch = {
  id: string; unit_kode: string; kebun_kode: string; jenis_templat: string; nama_berkas: string
  status: 'diunggah' | 'divalidasi' | 'disimpan' | 'dibatalkan'; oleh: string; oleh_nama?: string; pada: string
  ringkasan: { jumlah_baris?: number; pusat_biaya?: Ringkasan[]; kelompok?: Ringkasan[]; penyeragaman_harga?: Harga[] } | null
  baris: Baris[]; temuan: Temuan[]
}
type Daftar = { versi: { id: string; status: string }; unit: Unit[] }
type Bahan = { id: string; kode: string; nama: string }
type Sub = { id: string; name: string; is_active?: boolean; category?: { name: string } }
type Konfirmasi = { temuan_ids?: string[]; pemetaan?: { impor_baris_id: string; bahan_id?: string; subkategori_ref?: string }[] }

// K-22: blok, luas, dan pokok milik Aplikasi Panen; fase dan luas non-tanaman diisi di layar Areal & Kalender.
// Impor areal hanya menghasilkan baris referensi (PengolahanImpor), jadi tidak ditawarkan di layar ini.
const templat = [
  ['produksi', 'Produksi', 'Histori bulanan, target kg/ha, BJR, sebaran'],
  ['tm', 'Pemeliharaan TM', 'Gaji, pemeliharaan tanaman, pemupukan, jangkos, tunas'],
  ['tbm', 'Pemeliharaan TBM', 'Per fase TBM I/II/III'],
  ['panen', 'Panen', 'Biaya panen dan alat panen'],
  ['angkutan', 'Angkutan TBS', 'Biaya angkutan, pemeliharaan truk, BBM'],
  ['bibitan', 'Bibitan', 'Pre nursery dan main nursery'],
  ['ternak', 'Ternak', 'Gaji, pemeliharaan, kandang'],
  ['rkb', 'RKB', 'Volume kegiatan per blok per bulan'],
  ['traksi', 'Traksi & kendaraan', 'Kendaraan selain truk TBS', false],
  ['biaya_umum', 'Gaji & Biaya Umum', '15 kelompok, nominal per bulan'],
  ['investasi', 'Investasi & tanam ulang', 'Tahapan proyek tanam ulang', false],
  ['ho', 'Head Office', 'Gaji dan biaya umum HO', false],
] as const
const statusBatch = { diunggah: 'Dalam antrean', divalidasi: 'Divalidasi', disimpan: 'Disimpan', dibatalkan: 'Dibatalkan' }
const jalurBatch = (id: string) => `/impor/${encodeURIComponent(id)}`
const uraian = (b?: Baris) => b?.hasil_pemetaan?.uraian || b?.data_mentah.uraian || '—'
const posisi = (b?: Baris) => b ? `${b.lembar} · ${b.baris_excel}` : 'Berkas'

function Tabel({ kolom, anak }: { kolom: string[]; anak: React.ReactNode }) {
  return <div className="tabel-data"><table><thead><tr>{kolom.map(k => <th scope="col" key={k}>{k}</th>)}</tr></thead><tbody>{anak}</tbody></table></div>
}

// FR-IMP-01..07, API-40..44, JOB-01
export function PanelImpor(k: Konteks) {
  const [tab, setTab] = useState('berjalan')
  const daftar = useDataAnggaran<Daftar>(`/versi/${encodeURIComponent(k.versi ?? 'v0')}/unit?tahun=${encodeURIComponent(k.tahun)}`, k.sesi.token, k.kedaluwarsa)
  const penyusun = PERAN_PENYUSUN.includes(k.sesi.peran)
  return <div className="tumpuk-data impor">
    <p className="sub-impor">Unggah → validasi → hitung ulang → pratinjau → simpan</p>
    {/* S2-07: impor adalah pengisian data awal; sesudahnya angka diubah lewat form di pohon anggaran. */}
    <p className="catatan-data">Impor dipakai untuk data awal; perubahan selanjutnya lewat form.</p>
    <nav aria-label="Bagian impor Excel" className="tab-data">
      {[['berjalan', 'Impor berjalan'], ['riwayat', 'Riwayat impor'], ['templat', 'Templat']].map(([id, nama]) =>
        <button type="button" key={id} aria-pressed={tab === id} onClick={() => setTab(id)}>{nama}</button>)}
    </nav>
    {tab === 'templat' && <Templat {...k} />}
    {daftar.data ? <ImporUnit {...k} tab={tab} setTab={setTab} daftar={daftar.data} penyusun={penyusun} />
      : tab !== 'templat' && <section className="kartu">
        {daftar.status === 404 ? <p>RKAP {k.tahun} belum dibuka. <a className="tautan-impor" href="#/rkap">Buka daftar RKAP</a></p>
          : daftar.galat ? <Galat pesan={daftar.galat} /> : <p role="status">Memuat unit RKAP…</p>}
      </section>}
  </div>
}

function Templat(k: Konteks) {
  const [sibuk, setSibuk] = useState('')
  const [pesan, setPesan] = useState('')
  async function unduh(jenis: string) {
    setPesan(''); setSibuk(jenis)
    try { await unduhTemplat(jenis, k.sesi.token) }
    catch (e) { if (e instanceof GalatApi && e.status === 401) k.kedaluwarsa(); else setPesan(e instanceof Error ? e.message : 'Unduhan gagal.') }
    finally { setSibuk('') }
  }
  return <section className="kartu">
    <h2>Templat Excel baku</h2>
    <p>Gunakan kolom pada templat sesuai jenis RKAP. Impor dilakukan per bagian: unggah satu berkas untuk setiap templat.</p>
    <Galat pesan={pesan} />
    <Tabel kolom={['Templat', 'Isi', 'Status', 'Unduhan']} anak={templat.map(([id, nama, isi, aktif]) =>
      <tr key={id}><th scope="row">{nama}</th><td>{isi}</td><td>{aktif === false ? 'Disusun (K-12)' : 'Tersedia'}</td>
        <td><button type="button" className="tombol-data" aria-label={`Unduh ${nama}`} onClick={() => unduh(id)} disabled={aktif === false || Boolean(sibuk)}>{sibuk === id ? 'Mengunduh…' : 'Unduh'}</button></td></tr>)}
  />
  </section>
}

function ImporUnit(k: Konteks & { tab: string; setTab: (tab: string) => void; daftar: Daftar; penyusun: boolean }) {
  const unit = k.daftar.unit
  const [unitId, setUnitId] = useState((unit.find(u => u.unit_kode === k.kodeUnit) ?? unit.find(u => u.jenis === 'kebun') ?? unit[0])?.id ?? '')
  const [batch, setBatch] = useState<Batch>()
  const [pesan, setPesan] = useState('')
  const [sibuk, setSibuk] = useState(false)
  const [status, setStatus] = useState('')
  const [ulang, setUlang] = useState(0)
  const [pilihBatal, setPilihBatal] = useState(false)
  const dipilih = unit.find(u => u.id === unitId)
  const jalur = `/versi/${encodeURIComponent(k.daftar.versi.id)}/unit/${encodeURIComponent(unitId)}/impor`
  const editable = k.penyusun && ['draf', 'dikembalikan'].includes(k.daftar.versi.status)
  // S2-24, K-41: unit ternak hanya menerima templat Gaji & Biaya Umum dan Ternak (pusat biaya TRN);
  // templat kebun lainnya tidak berlaku di sana (SRS-09).
  const unitTernak = dipilih?.jenis === 'ternak'
  const bolehUnggah = editable && (dipilih?.jenis === 'kebun' || unitTernak)
  const bolehBiayaUmum = k.sesi.peran === 'MANAJER_KEUANGAN'
  // Alasan sebuah jenis tidak dapat dipilih ditampilkan di label opsinya, supaya pilihan yang abu-abu
  // tidak membingungkan penyusun (FR-IMP-01, K-12, K-41).
  // Impor dilakukan per bagian supaya prosesnya singkat dan kesalahan cukup diperbaiki di bagian itu;
  // Berkas RKAP 2027 yang masih berformat lama (mis. satu lembar "Produksi 27") tetap dapat diunggah
  // per bagian lewat `excel_kebun_2027`: lembarnya dikenali dari nama, bukan dari header baris 1.
  const pilihanJenis: { id: string; nama: string; isi: string; alasan?: string }[] = [...templat.map(([id, nama, isi, aktif]) => ({
    id, nama, isi,
    alasan: aktif === false ? 'templat menyusul (K-12)'
      : id === 'biaya_umum' ? (bolehBiayaUmum ? undefined : 'khusus Manajer Keuangan')
        : unitTernak && id !== 'ternak' ? 'tidak berlaku untuk unit ternak' : undefined,
  })), {
    id: 'excel_kebun_2027', nama: 'Excel kebun 2027 (format lama)',
    isi: 'Berkas RKAP 2027 format lama; lembar dikenali dari namanya, mis. "Produksi 27"',
  }]
  const jenisAwal = (unitTernak ? 'ternak' : pilihanJenis.find(p => !p.alasan)?.id) ?? ''
  // Pilihan jenis berlaku untuk unit tempat ia dipilih; ganti unit kembali ke bawaan unit itu.
  const [pilihan, setPilihan] = useState<{ unitId: string; jenis: string }>()
  const jenis = pilihan?.unitId === unitId ? pilihan.jenis : jenisAwal
  const keteranganJenis = pilihanJenis.find(p => p.id === jenis)?.isi
  const bolehUbahBatch = editable && (batch?.jenis_templat !== 'biaya_umum' || bolehBiayaUmum)
  const menunggu = batch?.status === 'diunggah' ? batch.id : undefined
  const { kedaluwarsa } = k
  const token = k.sesi.token

  useEffect(() => {
    if (!menunggu) return
    const kontrol = new AbortController()
    let timer = 0
    async function pantau(id: string) {
      try {
        const hasil = await api<Batch>(jalurBatch(id), { token, signal: kontrol.signal })
        if (kontrol.signal.aborted) return
        setBatch(hasil)
        if (hasil.status === 'diunggah') timer = window.setTimeout(() => pantau(id), 1200)
      } catch (e) {
        if (kontrol.signal.aborted) return
        if (e instanceof GalatApi && e.status === 401) kedaluwarsa()
        else setPesan(e instanceof Error ? e.message : 'Status impor tidak dapat dimuat.')
      }
    }
    void pantau(menunggu)
    return () => { kontrol.abort(); window.clearTimeout(timer) }
  }, [menunggu, token, kedaluwarsa, ulang])

  async function jalankan(aksi: () => Promise<void>) {
    setSibuk(true); setPesan(''); setStatus('')
    try { await aksi() }
    catch (e) { if (e instanceof GalatApi && e.status === 401) kedaluwarsa(); else setPesan(e instanceof Error ? e.message : 'Permintaan gagal.') }
    finally { setSibuk(false) }
  }
  function buka(id: string) {
    return jalankan(async () => { setBatch(await api<Batch>(jalurBatch(id), { token })); k.setTab('berjalan') })
  }
  function unggah(data: FormData) {
    return jalankan(async () => { setBatch(await api<Batch>(jalur, { metode: 'POST', token, data })); setPilihBatal(false) })
  }

  if (k.tab === 'templat') return null
  return <>
    <section className="kartu">
      <div className="bar-data"><h2>{k.tab === 'riwayat' ? 'Riwayat impor' : 'Pilih unit & jenis'}</h2></div>
      {k.tab === 'riwayat' && <p>Berkas sumber disimpan bersama log validasi.</p>}
      {unit.length ? <label className="label-unit-impor">Unit RKAP <select aria-label="Unit RKAP" value={unitId} disabled={sibuk} onChange={e => {
        setUnitId(e.target.value); setBatch(undefined); setPesan(''); setStatus(''); setPilihBatal(false)
      }}>{unit.map(u => <option key={u.id} value={u.id}>{u.unit_kode} · {u.nama || u.kebun_kode}</option>)}</select></label> : <p>Tidak ada unit dalam cakupan.</p>}
      {k.tab === 'berjalan' && bolehUnggah && (!batch || batch.status === 'dibatalkan' || batch.status === 'disimpan') &&
        <form className="form-anggaran" onSubmit={e => { e.preventDefault(); void unggah(new FormData(e.currentTarget)) }}>
          <fieldset disabled={sibuk}>
            <div className="bidang-data">
              <label>Jenis templat<select name="jenis_templat" value={jenis} onChange={e => setPilihan({ unitId, jenis: e.target.value })}>
                {pilihanJenis.map(p => <option key={p.id} value={p.id} disabled={Boolean(p.alasan)}>{p.alasan ? `${p.nama} — ${p.alasan}` : p.nama}</option>)}
              </select></label>
              <label>Berkas Excel<input name="berkas" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required /></label>
            </div>
            {keteranganJenis && <p className="catatan-data">{keteranganJenis}</p>}
            <button type="submit" className="tombol-utama">{sibuk ? 'Memproses…' : 'Unggah berkas'}</button>
          </fieldset>
        </form>}
      {k.tab === 'berjalan' && !bolehUnggah && <p>{!editable ? 'Unggah dan konfirmasi hanya tersedia bagi penyusun pada versi yang dapat diubah.' : 'Templat impor untuk unit ini belum tersedia (IS-08).'}</p>}
      <Galat pesan={pesan} />
      {status && <p role="status">{status}</p>}
    </section>
    {/* S2-21: daftar pusat biaya yang diharapkan beserta statusnya, sebelum tahap impor. */}
    {k.tab === 'berjalan' && unitId && <StatusPusatBiaya key={`status:${jalur}`} jalur={jalur} token={token} kedaluwarsa={kedaluwarsa} buka={buka} sibuk={sibuk} />}
    {k.tab === 'riwayat' && unitId && <Riwayat key={jalur} jalur={jalur} token={token} kedaluwarsa={kedaluwarsa} buka={buka} sibuk={sibuk} />}
    {k.tab === 'berjalan' && <ol className="langkah-impor" aria-label="Tahap impor">
      {['Pilih unit & jenis', 'Unggah berkas', 'Validasi & hitung ulang', 'Pratinjau & konfirmasi', 'Simpan'].map((nama, i) => {
        const tahap = !batch || batch.status === 'dibatalkan' ? 1 : batch.status === 'diunggah' ? 3 : batch.status === 'divalidasi' ? 4 : 5
        return <li key={nama} aria-current={tahap === i + 1 ? 'step' : undefined} className={tahap > i + 1 || batch?.status === 'disimpan' ? 'selesai' : undefined}><b>{i + 1}</b> {nama}</li>
      })}
    </ol>}
    {k.tab === 'berjalan' && batch && batch.status !== 'dibatalkan' && <>
      {menunggu && <section className="kartu"><p role="status">Memvalidasi dan menghitung ulang {batch.nama_berkas}…</p>
        {pesan && <button className="tombol-data" type="button" onClick={() => { setPesan(''); setUlang(i => i + 1) }}>Periksa status ulang</button>}
      </section>}
      {!menunggu && <Pratinjau batch={batch} token={token} editable={bolehUbahBatch && batch.status === 'divalidasi'} kedaluwarsa={kedaluwarsa} sibuk={sibuk}
        konfirmasi={data => jalankan(async () => { setBatch(await api<Batch>(`${jalurBatch(batch.id)}/konfirmasi`, { metode: 'POST', token, data })); setStatus('Pratinjau diperbarui.') })}
        simpan={() => jalankan(async () => {
          try { setBatch(await api<Batch>(`${jalurBatch(batch.id)}/simpan`, { metode: 'POST', token })) }
          catch (e) {
            if (e instanceof GalatApi && e.status === 422) setBatch(await api<Batch>(jalurBatch(batch.id), { token }))
            throw e
          }
          setStatus(`Impor disimpan ke RKAP ${batch.unit_kode}.`)
        })} />}
      {bolehUbahBatch && (batch.status === 'diunggah' || batch.status === 'divalidasi') && <section className="kartu">
        <button className="tombol-data" type="button" disabled={sibuk} aria-expanded={pilihBatal} onClick={() => setPilihBatal(!pilihBatal)}>Unggah ulang</button>
        {pilihBatal && <div className="mt-2"><p>Batalkan impor ini sebelum memilih berkas pengganti. Baris RKAP yang sudah disimpan tidak berubah.</p>
          <button className="tombol-data mt-2" type="button" disabled={sibuk} onClick={() => jalankan(async () => {
            setBatch(await api<Batch>(jalurBatch(batch.id), { metode: 'DELETE', token }))
            setPilihBatal(false); setStatus('Impor dibatalkan. Pilih berkas pengganti.')
          })}>Batalkan impor ini</button></div>}
      </section>}
    </>}
  </>
}

type StatusPusat = {
  kode: string; nama: string; status: 'kosong' | 'form' | 'diimpor' | 'batch_tertunda'
  baris: number; baris_impor: number; total: Angka
  impor: { nama_berkas: string | null; pada: string | null; total: Angka } | null
}
type StatusUnit = { unit_kode: string; jenis: string; pusat_biaya: StatusPusat[]
  batch_tertunda: { id: string; nama_berkas: string; status: string; pada: string }[] }

const tanggal = (nilai?: string | null) => nilai ? new Date(nilai).toLocaleDateString('id-ID') : '—'

/**
 * S2-21, FR-IMP-01..03, FR-RKP-01, SRS-09 — bagian mana dari unit ini yang belum diimpor.
 *
 * Statusnya terhubung dengan kolom *Kelengkapan* (S2-01): selama ada batch yang berhenti di
 * pratinjau atau konfirmasi, unit tidak pernah dihitung lengkap.
 */
function StatusPusatBiaya(k: { jalur: string; token: string; kedaluwarsa: () => void; buka: (id: string) => Promise<void>; sibuk: boolean }) {
  const { data, galat } = useDataAnggaran<StatusUnit>(`${k.jalur}/status`, k.token, k.kedaluwarsa)
  const label = (p: StatusPusat) => p.status === 'batch_tertunda' ? 'Batch belum disimpan'
    : p.status === 'diimpor' ? `Diimpor ${tanggal(p.impor?.pada)} · ${p.impor?.nama_berkas ?? '—'}`
      : p.status === 'form' ? 'Diisi lewat form' : 'Belum ada data'
  return <section className="kartu">
    <div className="bar-data"><h2>Status pengisian per pusat biaya</h2></div>
    <Galat pesan={galat} />
    {!data && !galat && <p role="status">Memuat status pengisian…</p>}
    {data && <>
      {data.batch_tertunda.length > 0 && <p className="catatan-data">{data.batch_tertunda.length} batch belum disimpan
        untuk {data.unit_kode}. Selama belum disimpan atau dibatalkan, angkanya belum masuk RKAP dan unit ini
        tidak pernah dihitung lengkap.{' '}
        {data.batch_tertunda.map(b => <button key={b.id} className="tautan-impor" type="button" disabled={k.sibuk}
          onClick={() => void k.buka(b.id)}>{b.nama_berkas}</button>)
          .flatMap((t, i) => i === 0 ? [t] : [<span key={`p${i}`}> · </span>, t])}</p>}
      <Tabel kolom={['Pusat biaya', 'Status', 'Baris', 'Total']} anak={data.pusat_biaya.map(p => <tr key={p.kode}
        className={p.status === 'kosong' || p.status === 'batch_tertunda' ? 'baris-disorot' : undefined}>
        <th scope="row">{p.nama}</th><td>{label(p)}</td>
        <td className="angka-anggaran">{p.baris ? angka(p.baris) : '—'}</td>
        <td className="angka-anggaran">{p.baris ? angka(p.total, true) : '—'}</td></tr>)} />
      <p>Daftar pusat biaya mengikuti jenis unit; bagian yang belum ada datanya dapat diimpor atau diisi lewat form.</p>
    </>}
  </section>
}

function Riwayat(k: { jalur: string; token: string; kedaluwarsa: () => void; buka: (id: string) => Promise<void>; sibuk: boolean }) {
  const { data, galat } = useDataAnggaran<Batch[]>(k.jalur, k.token, k.kedaluwarsa)
  return <section className="kartu"><Galat pesan={galat} />{!data && !galat && <p role="status">Memuat riwayat…</p>}
    {data && (data.length ? <Tabel kolom={['Waktu', 'Unit', 'Berkas', 'Oleh', 'Baris', 'Hasil']} anak={data.map(b => <tr key={b.id}>
      <td>{b.pada ? new Date(b.pada).toLocaleString('id-ID') : '—'}</td><td>{b.unit_kode}</td>
      <th scope="row"><button className="tautan-impor" type="button" disabled={k.sibuk} onClick={() => k.buka(b.id)}>{b.nama_berkas}</button></th>
      <td>{b.oleh_nama || b.oleh}</td><td>{angka(b.ringkasan?.jumlah_baris)}</td>
      {/* S2-21: batch yang berhenti di pratinjau/konfirmasi ditandai jelas, bukan hanya status mentahnya. */}
      <td>{statusBatch[b.status]}{['diunggah', 'divalidasi'].includes(b.status) && <b> · belum disimpan</b>}</td></tr>)} /> : <p>Belum ada riwayat untuk unit ini.</p>)}
  </section>
}

function Pratinjau(k: {
  batch: Batch; token: string; kedaluwarsa: () => void; editable: boolean; sibuk: boolean
  konfirmasi: (data: Konfirmasi) => Promise<void>; simpan: () => Promise<void>
}) {
  const { batch } = k
  const baris = new Map(batch.baris.map(b => [b.id, b]))
  const galat = batch.temuan.filter(t => t.tingkat === 'galat')
  const peringatan = batch.temuan.filter(t => t.tingkat === 'peringatan')
  const belum = peringatan.filter(t => !t.dikonfirmasi_pada)
  const perluPemetaan = ['ERR-IMP-10', 'ERR-IMP-14']
  // S2-20: peringatan yang mengubah angka anggaran dikonfirmasi satu per satu, bukan borongan —
  // selisih nilai (ERR-IMP-13) dan tarif (ERR-IMP-11/12) adalah keputusan orang atas tiap baris.
  const putusanSatuan = [...perluPemetaan, 'ERR-IMP-11', 'ERR-IMP-12', 'ERR-IMP-13']
  const dapatKonfirmasi = belum.filter(t => !putusanSatuan.includes(t.kode))
  const takTerpeta = batch.baris.filter(b => b.hasil_pemetaan && !b.hasil_pemetaan.subkategori_ref).length
  const dataBahan = useDataAnggaran<Bahan[]>(k.editable && belum.some(t => ['ERR-IMP-10', 'ERR-IMP-11'].includes(t.kode)) ? '/bahan' : null, k.token, k.kedaluwarsa)
  const dataSub = useDataAnggaran<Sub[]>(k.editable && galat.some(t => t.kode === 'ERR-IMP-14') ? '/referensi/subkategori' : null, k.token, k.kedaluwarsa)
  const cariBaris = (t: Temuan) => t.impor_baris_id ? baris.get(t.impor_baris_id) : undefined

  function bagianTemuan(judul: string, temuan: Temuan[]) {
    return <section className="kartu">
      <h2>{judul}</h2>
      {!temuan.length ? <p>Tidak ada {judul.toLowerCase()}.</p> :
        <Tabel kolom={['Lembar · baris', 'Uraian di Excel', 'Masalah', 'Tindakan']} anak={temuan.map(t => {
          const b = cariBaris(t)
          return <tr key={t.id}><th scope="row">{posisi(b)}</th><td>{uraian(b)}</td><td><code>{t.kode}</code> · {t.pesan}</td><td>
            {k.editable && b && (!t.dikonfirmasi_pada && [...perluPemetaan, 'ERR-IMP-11'].includes(t.kode)) && <Pemetaan
              id={t.id} referensi={t.kode === 'ERR-IMP-14' ? dataSub : dataBahan} bahan={t.kode !== 'ERR-IMP-14'} baris={b} konfirmasi={k.konfirmasi} sibuk={k.sibuk} />}
            {t.dikonfirmasi_pada ? 'Dikonfirmasi' : k.editable && b && perluPemetaan.includes(t.kode) ? null
              : k.editable && t.tingkat === 'peringatan' ? <button className="tombol-data" type="button" disabled={k.sibuk}
                onClick={() => k.konfirmasi({ temuan_ids: [t.id] })} aria-label={`Konfirmasi ${t.kode} ${posisi(b)}`}>Konfirmasi</button>
                : t.tingkat === 'galat' ? 'Perbaiki berkas dan unggah ulang.' : 'Belum dikonfirmasi'}
          </td></tr>
        })} />}
    </section>
  }

  return <>
    <div className="grid-kpi">
      {[
        ['Berkas', batch.nama_berkas, `Unit ${batch.unit_kode} · Kebun ${batch.kebun_kode} · ${statusBatch[batch.status]}`],
        ['Baris terbaca', angka(batch.baris.length)],
        ['Galat (memblokir)', angka(galat.length), 'Harus dibetulkan sebelum simpan'],
        ['Peringatan', angka(peringatan.length), `${angka(belum.length)} perlu konfirmasi`],
      ].map(([label, nilai, catatan], i) => <section key={label} className={`kartu kpi-anggaran kpi-impor-${i}`}><p>{label}</p><b>{nilai}</b>{catatan && <small>{catatan}</small>}</section>)}
    </div>
    {bagianTemuan('Galat', galat)}
    {bagianTemuan('Peringatan', peringatan)}
    <section className="kartu">
      <h2>Hasil hitung ulang per baris</h2>
      <p>Nilai RKAP memakai hasil hitung ulang. Selisih ditampilkan per baris dan per kelompok.</p>
      <Tabel kolom={['Lembar · baris', 'Uraian', 'Excel', 'Hitung ulang', 'Selisih']} anak={batch.baris.map(b => <tr key={b.id}>
        <th scope="row">{posisi(b)}</th><td>{uraian(b)}</td><NilaiBanding nilai={b} /></tr>)} />
    </section>
    <section className="kartu">
      <h2>Penyeragaman harga Kebun {batch.kebun_kode}</h2>
      <p>Satu daftar harga per kebun. Impor memakai harga termahal setelah pemetaan bahan diselesaikan.</p>
      {batch.ringkasan?.penyeragaman_harga?.length ? <Tabel kolom={['Bahan', 'Harga di berkas', 'Harga kebun saat ini', 'Harga hasil hitung']} anak={
        batch.ringkasan.penyeragaman_harga.map((h, i) => <tr key={i}><th scope="row">{h.bahan}</th>
          {[h.tarif_excel, h.tarif_kebun, h.tarif_hitung].map((v, n) => <td className="angka-anggaran" key={n}>{angka(v, true)}</td>)}</tr>)
      } /> : <p>Tidak ada perubahan harga tercatat.</p>}
    </section>
    <section className="kartu">
      <h2>Ringkasan setelah koreksi</h2>
      {/* S2-20: rekonsiliasi Total Excel vs hasil hitung ulang per pusat biaya, berikut jumlahnya,
          harus terbaca di atas tombol Simpan — itu yang disetujui pemilik produk sebelum impor. */}
      {([['Pusat biaya', batch.ringkasan?.pusat_biaya], ['Kelompok', batch.ringkasan?.kelompok]] as const).map(([judul, data]) =>
        data?.length ? <Tabel key={judul} kolom={[judul, 'Excel', 'Hitung ulang', 'Selisih']} anak={<>
          {data.map((r, i) => <tr key={i}><th scope="row">{r.nama || r.kode}</th><NilaiBanding nilai={r} /></tr>)}
          {judul === 'Pusat biaya' && <tr className="grup-anggaran"><th scope="row">Jumlah {batch.unit_kode}</th>
            <NilaiBanding nilai={jumlah(data)} /></tr>}
        </>} /> : null)}
      <p>{takTerpeta ? `${angka(takTerpeta)} baris belum punya sub-kategori PDO.` : 'Semua baris sudah punya sub-kategori PDO.'}{' '}
        Selisih yang tersisa berarti hasil hitung ulang CALC-01 berbeda dari kolom Total Biaya di Excel;
        nilai yang disimpan adalah hasil hitung ulang.</p>
      {k.editable && <div className="bar-data mt-4">
        {!!dapatKonfirmasi.length && <button type="button" className="tombol-data" disabled={k.sibuk}
          onClick={() => k.konfirmasi({ temuan_ids: dapatKonfirmasi.map(t => t.id) })}>Konfirmasi peringatan selain bahan, harga, dan selisih nilai</button>}
        <button type="button" className="tombol-utama" disabled={k.sibuk || !!galat.length || !!belum.length} onClick={k.simpan}>Simpan ke RKAP {batch.unit_kode}</button>
      </div>}
      {k.editable && (!!galat.length || !!belum.length) && <p>Perbaiki semua galat dan konfirmasi semua peringatan sebelum menyimpan.</p>}
    </section>
  </>
}

/** S2-20 — baris jumlah rekonsiliasi; dijumlah di layar supaya sama dengan tabel di atasnya. */
function jumlah(data: readonly Ringkasan[]): Pick<Ringkasan, 'total_excel' | 'total_hitung' | 'selisih'> {
  const total = (ambil: (r: Ringkasan) => Angka) => data.reduce((n, r) => n + Number(ambil(r) ?? 0), 0)
  return { total_excel: total(r => r.total_excel), total_hitung: total(r => r.total_hitung), selisih: total(r => r.selisih) }
}

function NilaiBanding({ nilai }: { nilai: Pick<Baris, 'total_excel' | 'total_hitung' | 'selisih'> }) {
  return <>{[nilai.total_excel, nilai.total_hitung, nilai.selisih].map((n, i) =>
    <td key={i} className={`angka-anggaran ${i === 2 && Number(n) < 0 ? 'selisih-negatif' : ''}`}>{angka(n, true)}</td>)}</>
}

function Pemetaan(k: { id: string; bahan: boolean; baris: Baris; referensi: { data?: Bahan[] | Sub[]; galat?: string }; konfirmasi: (data: Konfirmasi) => Promise<void>; sibuk: boolean }) {
  const { data, galat } = k.referensi
  const label = k.bahan ? 'Bahan' : 'Sub-kategori PDO'
  return <form className="pemetaan-impor" onSubmit={e => {
    e.preventDefault()
    const pilihan = new FormData(e.currentTarget).get('pemetaan')
    if (typeof pilihan === 'string' && pilihan) void k.konfirmasi({ pemetaan: [{ impor_baris_id: k.baris.id, [k.bahan ? 'bahan_id' : 'subkategori_ref']: pilihan }] })
  }}>
    <label htmlFor={`pemetaan-${k.id}`}>{label}</label>
    <select id={`pemetaan-${k.id}`} name="pemetaan" required defaultValue="" disabled={!data || k.sibuk}>
      <option value="">Pilih {label.toLowerCase()}…</option>
      {data?.filter(x => 'kode' in x || x.is_active !== false).map(x => <option key={x.id} value={x.id}>
        {'kode' in x ? `${x.kode} · ${x.nama}` : `${x.category?.name ? x.category.name + ' › ' : ''}${x.name}`}
      </option>)}
    </select>
    <button type="submit" className="tombol-data" disabled={!data || k.sibuk}>Terapkan pemetaan</button>
    <Galat pesan={galat} />
  </form>
}
