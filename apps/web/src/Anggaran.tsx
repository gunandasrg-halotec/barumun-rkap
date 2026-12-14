import { Fragment, useState } from 'react'
import { api, GalatApi } from './api'
import { alasanTakDapatMenyunting, angka, bulan, FormAnggaran, Galat, PERAN_PENYUSUN, Statistik, STATUS_TERBUKA, useDataAnggaran, type Angka, type Konteks, type PropsAnggaran, type Unit } from './anggaranBersama'
import { PanelModul, FormProyek, PanelWbd, PanelRkb } from './ModulAnggaran'
import { PanelNominalBulanan } from './NominalBulanan'
import { TombolEkspor } from './Ekspor'
import { Progres } from './Laporan'
import { nilaiIsian } from './format'

// CALC-02: pusat biaya yang diisi sebagai nominal per bulan di luar templat biaya umum.
const PUSAT_NOMINAL = ['PDL', 'PTR', 'HBB']
/**
 * S2-06, K-42, ERR-RKP-02 — pusat biaya yang kelompoknya tidak dibuat di layar ini: `GSK`/`BUM`
 * memakai templat Gaji & Biaya Umum, `INV` memakai WBD proyek, sisanya nominal bulanan.
 * Sama dengan `KelompokKegiatanController::PUSAT_TANPA_KELOMPOK` di API; ubah keduanya bersama.
 */
const PUSAT_TANPA_KELOMPOK = ['GSK', 'BUM', 'INV', ...PUSAT_NOMINAL]

type Daftar = { versi: { id: string; kode: string; status: string; tahun: number }; unit: Unit[]; total: Unit }

// FR-RKP-01/10/11, BR-HO-01, CALC-04
export function PanelAnggaran({ sesi, tahun, rute, kodeUnit, versi = 'v0', muatVersi, kedaluwarsa }: PropsAnggaran) {
  const { data, galat, status, muat } = useDataAnggaran<Daftar>(`/versi/${encodeURIComponent(versi)}/unit?tahun=${tahun}`, sesi.token, kedaluwarsa)
  const penyusun = PERAN_PENYUSUN.includes(sesi.peran)
  if (!data) {
    if (status === 404) return <section className="kartu tumpuk-data">
      <h2>RKAP {tahun} belum dibuka</h2>
      {sesi.peran === 'MANAJER_KEUANGAN' && <FormAnggaran judul="Buka tahun anggaran" kedaluwarsa={kedaluwarsa} kirim={async f => {
        await api('/tahun', { metode: 'POST', token: sesi.token, data: { tahun: Number(tahun), ...(f.has('salin') ? { salin_dari: Number(tahun) - 1 } : {}) } }); muat(); muatVersi?.()
      }}><label className="flex items-center gap-2"><input name="salin" type="checkbox" /> Salin dari {Number(tahun) - 1}</label></FormAnggaran>}
    </section>
    return <section className="kartu">{galat ? <Galat pesan={galat} /> : <p role="status">Memuat RKAP…</p>}</section>
  }
  const cocok = (u: Unit) => u.unit_kode === kodeUnit || u.id === kodeUnit
  // S2-24, K-41: Gaji & Biaya Umum memakai templat yang sama untuk kebun dan unit ternak
  // (KP, KP-Ternak, BN, JM, SS) — bukan Head Office (templatnya belum ada, K-12) dan bukan proyek.
  const unitTampil = rute === 'umum' ? data.unit.filter(u => ['kebun', 'ternak'].includes(u.jenis))
    // S2-09, BR-HO-01: Produksi & Pendapatan untuk kebun dan unit ternak (P3), bukan HO atau proyek.
    : rute === 'produksi' ? data.unit.filter(u => ['kebun', 'ternak'].includes(u.jenis)) : data.unit
  const unit = unitTampil.find(cocok) ?? unitTampil[0]
  const editable = penyusun && STATUS_TERBUKA.includes(data.versi.status)
  // S2-07, NFR-11: bila layar hanya dapat dibaca, pengguna diberi tahu sebabnya.
  const alasanKunci = alasanTakDapatMenyunting(sesi.peran, data.versi.status)
  const konteks = unit ? { token:sesi.token, kedaluwarsa, versi:data.versi.id, unit, tahun, bolehUbah:editable, peran:sesi.peran } : undefined
  if (rute === 'rkap') return <div className="tumpuk-data anggaran">
    <section className="kartu">
      <div className="bar-data"><h2>Daftar unit, proyek, dan versi</h2><span className="status-anggaran">{data.versi.status} · {data.versi.kode}</span></div>
      {editable && sesi.peran==='MANAJER_KEUANGAN' && <FormProyek versi={data.versi.id} unit={data.unit} token={sesi.token} kedaluwarsa={kedaluwarsa} muat={muat} tahun={tahun} />}
      <div className="tabel-data"><table><thead><tr>{['Kebun / unit / proyek','Status','Kelengkapan','Luas lahan (ha)','Ton/ha','Produksi (kg)','Harga TBS (Rp/kg)','Pendapatan','OPEX','CAPEX','COP kebun (Rp/kg)','Laba','Aksi'].map(k => <th key={k}>{k}</th>)}</tr></thead><tbody>
        {[...new Set(data.unit.map(u => u.kebun_kode))].map(kebun => <Fragment key={kebun}><tr className="grup-anggaran"><th colSpan={13}>{kebun || 'Unit tanpa kebun'}</th></tr>
          {data.unit.filter(u => u.kebun_kode === kebun).map(u => <tr key={u.id}><th><a href={`#/unit/${encodeURIComponent(u.unit_kode)}`}>{u.nama || u.unit_kode}</a></th><td>{u.status_siap}</td><td><Progres nilai={u.kelengkapan} label={`Kelengkapan ${u.unit_kode}`} /></td><NilaiUnit unit={u} />
            <td>{editable && u.jenis === 'kebun' && <a href={`#/impor/${encodeURIComponent(u.unit_kode)}`} aria-label={`Impor Excel ${u.unit_kode}`} className="tombol-data">Impor</a>}</td></tr>)}
        </Fragment>)}
        <tr className="grup-anggaran"><th colSpan={3}>Total RKAP</th><NilaiUnit unit={data.total} /><td /></tr>
      </tbody></table></div>
    </section>
    <p className="catatan-data">Ton/ha memakai luas TM dari areal statemen. Harga TBS memakai asumsi per kebun. Head Office hanya menampilkan biaya.</p>
  </div>
  if (!konteks) return <section className="kartu"><p>Tidak ada unit dalam cakupan.</p></section>
  return <div className="tumpuk-data anggaran">
    <nav aria-label="Unit anggaran" className="tab-anggaran">
      {unitTampil.map(u => <a key={u.id} aria-current={u.id === unit.id ? 'page' : undefined} href={`#/${rute}/${encodeURIComponent(u.unit_kode)}`}>{u.unit_kode}</a>)}
    </nav>
    {rute === 'unit' && unit.jenis === 'kebun' && <TombolEkspor key={`ekspor:${unit.id}`} laporan="rkap-unit"
      parameter={{ tahun: Number(tahun), versi: data.versi.id, unit: unit.unit_kode }} token={sesi.token} kedaluwarsa={kedaluwarsa} />}
    {rute === 'unit' ? unit.jenis === 'proyek' ? <PanelWbd key={unit.id} {...konteks} /> : <PanelPohon key={unit.id} {...konteks} muatRingkasan={muat} alasanKunci={alasanKunci} />
      : <PanelModul key={`${rute}:${unit.id}`} rute={rute} {...konteks} />}
  </div>
}

// FR-RKP-01 (K-35): urutan kolom PRD; HO dan Ternak hanya kolom yang relevan (BR-HO-01, BR-TRK-01).
const KOLOM_UNIT = ['luas_tm','ton_ha','kg','rp_kg','pendapatan','opex','capex','cop_kebun','laba'] as const
const KOLOM_HO = ['opex','capex']
const KOLOM_TERNAK = ['pendapatan','opex','capex','laba']

function NilaiUnit({unit}: {unit:Unit}) {
  const relevan = unit.jenis === 'ho' ? KOLOM_HO : unit.jenis === 'ternak' ? KOLOM_TERNAK : null
  return <>{KOLOM_UNIT.map(k =>
    <td key={k} className="angka-anggaran">{angka(relevan && !relevan.includes(k) ? null : unit[k], !['luas_tm','kg','ton_ha'].includes(k))}</td>)}</>
}

type Ringkas = { id: string; total: Angka; bulan: Angka[] }
type BarisRingkas = Ringkas & { uraian: string }
type Kelompok = Ringkas & { nama: string; baris: BarisRingkas[]; kegiatan_id?: string | null; pos_anggaran_kode?: string | null }
type Pusat = Ringkas & { kode: string; nama: string; kelompok: Kelompok[] }
type Pohon = { unit: Unit; pusat_biaya: Pusat[]; total?: Angka; bulan?: Angka[]; batch_tertunda?: number }
type Temuan = { kode: string; pesan: string; tingkat: string }
type Validasi = { status_siap: string; temuan: Temuan[] }

// API-22..24/30, FR-RKP-02/03/04/05/06/12
function PanelPohon(k: Konteks & { muatRingkasan: () => void; alasanKunci: string | null }) {
  const jalur = `/versi/${k.versi}/unit/${k.unit.id}`
  const { data, galat, muat } = useDataAnggaran<Pohon>(`${jalur}/pohon?bulan=1`, k.token, k.kedaluwarsa)
  const [bulanAktif, setBulanAktif] = useState(false)
  // `null` berarti pengguna belum membuka/menutup apa pun, sehingga bawaan S2-07 masih berlaku.
  const [terbuka, setTerbuka] = useState<string[] | null>(null)
  const [detail, setDetail] = useState<{ kelompok: Kelompok; id?: string }>()
  const [validasi, setValidasi] = useState<Validasi>()
  const [pesan, setPesan] = useState('')
  const [tampilRkb, setTampilRkb] = useState(false)
  const [nominal, setNominal] = useState<string>()
  const [kelompokBaru, setKelompokBaru] = useState<Pusat>()
  function muatPohon() { muat(); k.muatRingkasan() }
  async function hapusKelompok(id: string) {
    setPesan('')
    try { await api(`/kelompok/${id}`, { metode:'DELETE', token:k.token }); muatPohon() }
    catch (e) { if(e instanceof GalatApi && e.status === 401) k.kedaluwarsa(); else setPesan(e instanceof Error ? e.message : 'Kelompok tidak dapat dihapus.') }
  }
  async function validasiUnit() {
    setPesan('')
    try { setValidasi(await api<Validasi>(`${jalur}/validasi`, { token:k.token })) }
    catch (e) { if(e instanceof GalatApi && e.status === 401) k.kedaluwarsa(); else setPesan(e instanceof Error ? e.message : 'Validasi gagal.') }
  }
  const sel = (r: Ringkas) => <><td className="angka-anggaran">{angka(r.total,true)}</td>{bulanAktif && bulan.map((b,i)=><td key={b} className="angka-anggaran">{angka(r.bulan[i],true)}</td>)}</>
  const kebun = k.unit.jenis === 'kebun'
  const lebarBaris = bulanAktif ? 14 : 2
  // S2-07: unit yang belum punya satu pun rincian dibuka seluruhnya, supaya tombol tambah
  // terlihat tanpa harus membuka pusat biaya satu per satu.
  const kosong = data ? !data.pusat_biaya.some(p => p.kelompok.some(g => g.baris.length > 0)) : false
  const semua = data?.pusat_biaya.map(p => p.id) ?? []
  const dibuka = terbuka ?? (kosong ? semua : [])
  const buka = (id: string) => setTerbuka(dibuka.includes(id) ? dibuka.filter(x => x !== id) : [...dibuka, id])
  const kpi: Parameters<typeof Statistik>[0]['data'] = [
    [`Total biaya ${k.unit.unit_kode}`, angka(data?.total ?? k.unit.biaya, true),
      data && `${data.pusat_biaya.filter(p => p.kelompok.some(g => g.baris.length > 0)).length} dari ${data.pusat_biaya.length} pusat biaya terisi`],
  ]
  if (kebun) kpi.push(
    ['Biaya TM per ha', angka(k.unit.biaya_tm_per_ha, true), k.unit.biaya_tm_per_ha == null ? undefined : `Pemeliharaan TM ÷ ${angka(k.unit.luas_tm)} ha`],
    ['HPP', k.unit.hpp == null ? angka(null) : `${angka(k.unit.hpp, true)}/kg`, k.unit.kg == null ? undefined : `${angka(k.unit.kg)} kg TBS`],
  )
  kpi.push(['Status unit', (validasi?.status_siap ?? k.unit.status_siap) === 'siap' ? 'Siap' : 'Draf'])
  return <>
    <Statistik data={kpi} className={kebun ? 'grid-kpi-unit' : undefined} />
    <section className="kartu">
      <div className="bar-data"><h2>Pohon anggaran — {k.unit.unit_kode}</h2><div className="tab-data">
        {['kebun', 'ternak'].includes(k.unit.jenis) && <a className="tombol-data" href={`#/umum/${encodeURIComponent(k.unit.unit_kode)}`}>Gaji & Biaya Umum</a>}
        {k.bolehUbah && k.unit.jenis === 'kebun' && <a className="tombol-data" href={`#/impor/${encodeURIComponent(k.unit.unit_kode)}`}>Impor Excel</a>}
        {k.unit.jenis === 'kebun' && <button type="button" className="tombol-data" aria-expanded={tampilRkb} onClick={()=>setTampilRkb(x=>!x)}>Rencana Kerja Bulanan</button>}
        <button type="button" className="tombol-data" onClick={validasiUnit}>Validasi unit</button>
        <button type="button" className="tombol-data" onClick={() => setTerbuka(semua)}>Buka semua</button>
        <label className="kontrol"><input type="checkbox" checked={bulanAktif} onChange={e=>setBulanAktif(e.target.checked)} /> Tampilkan 12 bulan</label>
      </div></div>
      <Galat pesan={galat || pesan} />
      {/* S2-07, NFR-11: sebab layar ini hanya dapat dibaca. */}
      {k.alasanKunci && <p className="catatan-data">{k.alasanKunci}</p>}
      {/* S2-21, FR-IMP-02: berkas impor yang berhenti sebelum disimpan — angkanya belum masuk. */}
      {!!data?.batch_tertunda && <p className="catatan-data">{data.batch_tertunda} batch belum disimpan.{' '}
        <a className="tautan-anggaran" href={`#/impor/${encodeURIComponent(k.unit.unit_kode)}`}>Selesaikan di Impor Excel</a></p>}
      {validasi &&<div className="catatan-data" role="status"><b>{validasi.status_siap}</b><ul>{validasi.temuan.map((t,i)=><li key={i}>{t.kode}: {t.pesan}</li>)}</ul></div>}
      {!data && !galat && <p role="status">Memuat pohon anggaran…</p>}
      {data && <div className="tabel-data"><table><thead><tr><th>Pusat biaya / kelompok kegiatan</th><th>Total setahun</th>{bulanAktif && bulan.map(b=><th key={b}>{b}</th>)}</tr></thead><tbody>
        {data.pusat_biaya.map(p=><Fragment key={p.id}>
          <tr className="grup-anggaran"><th><button type="button" aria-expanded={dibuka.includes(p.id)} onClick={()=>buka(p.id)}>{dibuka.includes(p.id)?'▾':'▸'} {p.nama}</button>
            {/* S2-06, K-42: kelompok kegiatan baru dipilih dari master, tidak diketik bebas. */}
            {k.bolehUbah && !PUSAT_TANPA_KELOMPOK.includes(p.kode) && <button type="button" className="tombol-data"
              aria-label={`Tambah kelompok kegiatan ${p.nama}`} onClick={()=>setKelompokBaru(p)}>＋ Kelompok</button>}</th>{sel(p)}</tr>
          {/* FR-RKP-15 (a)/(c): pusat biaya nominal bulanan diisi di grid tersendiri, bukan Level 2. */}
          {dibuka.includes(p.id) && PUSAT_NOMINAL.includes(p.kode) && <tr><td colSpan={bulanAktif ? 14 : 2}>
            <button className="tombol-data" type="button" onClick={()=>setNominal(x=>x===p.kode?undefined:p.kode)}>
              {nominal===p.kode ? 'Tutup nominal bulanan' : 'Isi nominal bulanan'}</button></td></tr>}
          {dibuka.includes(p.id) && !PUSAT_NOMINAL.includes(p.kode) && p.kelompok.map(g=><Fragment key={g.id}>
            <tr><th>{g.nama} {k.bolehUbah && <button className="tombol-data" type="button" onClick={()=>setDetail({kelompok:g})}>＋ Rincian</button>}</th>{sel(g)}</tr>
            {/* S2-07: kelompok kosong menyebutkan dua jalan masuknya data — form dan impor data awal. */}
            {g.baris.length === 0 && <tr><td className="anak-anggaran kosong-anggaran" colSpan={lebarBaris}>Belum ada rincian —{' '}
              {k.bolehUbah && <><button className="tombol-data" type="button" onClick={()=>setDetail({kelompok:g})}>＋ Tambah rincian</button> atau{' '}</>}
              {k.unit.jenis === 'kebun' ? <a className="tautan-anggaran" href={`#/impor/${encodeURIComponent(k.unit.unit_kode)}`}>Impor Excel</a> : 'Impor Excel'} untuk data awal.
              {/* S2-06, ERR-RKP-05: kelompok kosong boleh dihapus; yang berisi ditolak API. */}
              {k.bolehUbah && !PUSAT_TANPA_KELOMPOK.includes(p.kode) && <button type="button" className="tombol-data"
                aria-label={`Hapus kelompok ${g.nama}`} onClick={()=>void hapusKelompok(g.id)}>Hapus kelompok</button>}</td></tr>}
            {g.baris.map(b=><tr key={b.id}><td className="anak-anggaran"><button className="tautan-anggaran" type="button" onClick={()=>setDetail({kelompok:g,id:b.id})}>{b.uraian}</button></td>{sel(b)}</tr>)}
          </Fragment>)}
        </Fragment>)}
      </tbody></table></div>}
      <p className="mt-2">Nominal dihitung dari rincian, bukan diisi langsung pada Level 1.</p>
    </section>
    {kelompokBaru && <KelompokBaru key={kelompokBaru.id} {...k} pusat={kelompokBaru}
      tutup={()=>setKelompokBaru(undefined)} muat={muatPohon} />}
    {nominal && <PanelNominalBulanan key={nominal} {...k} pusat={nominal} />}
    {tampilRkb && <PanelRkb {...k} />}
    {detail && <Rincian key={detail.id || detail.kelompok.id} {...k} {...detail} tutup={()=>setDetail(undefined)} muat={()=>{muat(); k.muatRingkasan()}} />}
  </>
}

type KegiatanMaster = { id: string; kode: string; nama: string; pos_anggaran_default: string | null }

/**
 * S2-06, API-72, K-42 — drawer *Tambah kelompok kegiatan*.
 *
 * Nama kelompok tidak dapat diketik: daftarnya adalah master kegiatan pusat biaya ini yang
 * belum dipakai, dan pos anggarannya mengikuti pos default kegiatan (hanya ADMIN yang dapat
 * mengubahnya, API-71).
 */
function KelompokBaru(k: Konteks & { pusat: Pusat; tutup: () => void; muat: () => void }) {
  const { data, galat } = useDataAnggaran<{ kegiatan: KegiatanMaster[] }>(
    `/pusat-biaya/${k.pusat.id}/kegiatan-tersedia`, k.token, k.kedaluwarsa)
  return <dialog open className="drawer-anggaran" aria-label="Tambah kelompok kegiatan">
    <div className="bar-data"><div><h2>Tambah kelompok kegiatan</h2><p>{k.unit.unit_kode} › {k.pusat.nama}</p></div>
      <button type="button" className="tombol-data" onClick={k.tutup}>Tutup</button></div>
    <p className="catatan-data">Kelompok kegiatan dipilih dari master kegiatan pusat biaya ini (Data Dasar › Kegiatan,
      Bahan &amp; Satuan); nama tidak dapat diketik bebas. Pos anggaran mengikuti pos default kegiatan; hanya Admin
      yang dapat mengubahnya. Kegiatan yang belum ada di master diminta ke Admin lebih dulu.</p>
    <Galat pesan={galat} />
    {!data && !galat && <p role="status">Memuat kegiatan master…</p>}
    {data && (data.kegiatan.length === 0
      ? <p>Semua kegiatan master pusat biaya ini sudah dipakai, atau masternya belum diisi Admin.</p>
      : <FormAnggaran judul="Tambah kelompok" kedaluwarsa={k.kedaluwarsa} kirim={async f=>{
        await api(`/pusat-biaya/${k.pusat.id}/kelompok`, { metode:'POST', token:k.token, data:{ kegiatan_id:String(f.get('kegiatan_id')) } })
        k.muat(); k.tutup()
      }}>
        <div className="tabel-data"><table><thead><tr><th /><th>Kode</th><th>Kegiatan (master)</th><th>Pos anggaran</th></tr></thead><tbody>
          {data.kegiatan.map((x,i)=><tr key={x.id}><td><input type="radio" name="kegiatan_id" value={x.id} required defaultChecked={i===0}
            aria-label={`Pilih kegiatan ${x.nama}`} /></td><td>{x.kode}</td><td>{x.nama}</td><td>{x.pos_anggaran_default ?? '—'}</td></tr>)}
        </tbody></table></div>
      </FormAnggaran>)}
  </dialog>
}

type RincianData = BarisRingkas & Record<string, unknown> & { rumus?: Record<string, Angka>; sumber_angka?: Record<string, string> }
type Referensi = { id: string; nama?: string; name?: string; kode?: string; is_active?: boolean; category?: { name: string } }
function Rincian(k: Konteks & { id?:string; kelompok:Kelompok; tutup:()=>void; muat:()=>void }) {
  return <dialog open className="drawer-anggaran" aria-label="Rincian anggaran">
    <div className="bar-data"><div><h2>Rincian Anggaran · Level 2</h2><p>{k.kelompok.nama}</p></div><button type="button" className="tombol-data" onClick={k.tutup}>Tutup</button></div>
    {k.id ? <RincianAda {...k} id={k.id} /> : <EditorBaris {...k}/>}
  </dialog>
}
function RincianAda(k: Konteks & { id:string; kelompok:Kelompok; tutup:()=>void; muat:()=>void }) {
  const {data,galat}=useDataAnggaran<RincianData>(`/baris/${k.id}`, k.token,k.kedaluwarsa)
  return <><Galat pesan={galat}/>{!data && !galat && <p role="status">Memuat rincian…</p>}
    {data && <>
      <section className="kotak-rumus"><b>Volume × dosis ÷ konversi × rotasi × tarif × faktor alokasi</b>
        {Object.entries(data.rumus ?? {}).map(([label,nilai])=><div key={label}>{label.replaceAll('_',' ')}: {angka(nilai,label==='total')}</div>)}
        {Object.entries(data.sumber_angka ?? {}).map(([label,nilai])=><div key={label}>Sumber {label}: {typeof nilai === 'string' ? nilai : JSON.stringify(nilai)}</div>)}
      </section>
      <div className="tabel-data"><table><thead><tr>{bulan.map(b=><th key={b}>{b}</th>)}</tr></thead><tbody><tr>{data.bulan.map((v,i)=><td key={i}>{angka(v,true)}</td>)}</tr></tbody></table></div>
      {k.bolehUbah && <EditorBaris {...k} data={data}/>}
      {k.bolehUbah && <FormAnggaran judul="Hapus rincian" kedaluwarsa={k.kedaluwarsa} kirim={async()=>{
        await api(`/baris/${k.id}`,{metode:'DELETE',token:k.token});k.muat();k.tutup()
      }}><label className="flex items-center gap-2"><input type="checkbox" required/> Konfirmasi hapus rincian</label></FormAnggaran>}
      <Komentar {...k}/>
    </>}
  </>
}

function EditorBaris(k: Konteks & { id?:string; data?:RincianData; kelompok:Kelompok; tutup:()=>void; muat:()=>void }) {
  const {data:sub,galat}=useDataAnggaran<Referensi[]>('/referensi/subkategori',k.token,k.kedaluwarsa)
  const {data:satuan}=useDataAnggaran<Referensi[]>('/satuan',k.token,k.kedaluwarsa)
  const {data:kegiatan}=useDataAnggaran<Referensi[]>('/kegiatan',k.token,k.kedaluwarsa)
  const {data:bahan}=useDataAnggaran<Referensi[]>('/bahan',k.token,k.kedaluwarsa)
  const [metode,setMetode]=useState(String(k.data?.metode_fasing ?? 'rata'))
  const [sumber,setSumber]=useState(String(k.data?.sumber_volume ?? 'manual'))
  const nilai=(nama:string,fallback='')=>String(k.data?.[nama] ?? fallback)
  const bulanDipilih = Array.isArray(k.data?.bulan_tertentu) ? k.data.bulan_tertentu : []
  return <><Galat pesan={galat}/><FormAnggaran kirim={async f=>{
    const value=(key:string)=>String(f.get(key)||'')
    const data:Record<string,unknown>={uraian:value('uraian'),satuan_kode:value('satuan_kode'),sumber_volume:sumber,metode_fasing:metode,
      tarif_ditimpa:f.has('tarif_ditimpa'),bulan_tertentu:f.getAll('bulan_tertentu').map(Number),subkategori_ref:value('subkategori_ref') || null,
      kegiatan_id:value('kegiatan_id') || null,bahan_id:value('bahan_id') || null,induk_upah_id:value('induk_upah_id') || null,alasan_tarif:value('alasan_tarif') || null}
    for(const key of ['volume','dosis','konversi','rotasi','tarif','faktor_alokasi']) if(value(key)!=='') data[key]=Number(value(key))
    await api(k.id ? `/baris/${k.id}` : `/kelompok/${k.kelompok.id}/baris`,{metode:k.id?'PUT':'POST',token:k.token,data});k.muat();k.tutup()
  }} kedaluwarsa={k.kedaluwarsa}>
    <div className="bidang-data">
      <label>Uraian<input name="uraian" required maxLength={255} defaultValue={nilai('uraian')}/></label>
      <label>Satuan<select name="satuan_kode" required defaultValue={nilai('satuan_kode')}><option value="">Pilih satuan</option>{satuan?.map(x=><option key={x.id} value={x.kode}>{x.nama}</option>)}</select></label>
      <label>Sumber volume<select value={sumber} onChange={e=>setSumber(e.target.value)}><option value="manual">Manual</option><option value="areal">Areal statemen</option><option value="produksi">Produksi</option></select></label>
      {/* S2-16: desimal ENT (`numeric(20,6)`) tampil tanpa nol di belakang koma. */}
      {[['volume','Volume','1'],['dosis','Dosis','1'],['konversi','Konversi','1'],['rotasi','Rotasi','1'],['tarif','Tarif',''],['faktor_alokasi','Faktor alokasi','1']].map(([nama,label,awal])=>
        <label key={nama}>{label}<input name={nama} type="number" min={0} step="any" defaultValue={nilaiIsian(nilai(nama,awal))} disabled={nama==='volume' && sumber!=='manual'}/></label>)}
      <label>Sub-kategori PDO<select name="subkategori_ref" defaultValue={nilai('subkategori_ref')}><option value="">Belum dipetakan</option>{sub?.map(x=><option key={x.id} value={x.id}>{x.category?.name} › {x.name}</option>)}</select></label>
      <label>Kegiatan<select name="kegiatan_id" defaultValue={nilai('kegiatan_id')}><option value="">Tanpa kegiatan</option>{kegiatan?.map(x=><option key={x.id} value={x.id}>{x.nama}</option>)}</select></label>
      <label>Bahan<select name="bahan_id" defaultValue={nilai('bahan_id')}><option value="">Tanpa bahan</option>{bahan?.map(x=><option key={x.id} value={x.id}>{x.nama}</option>)}</select></label>
      <label>Baris upah induk<select name="induk_upah_id" defaultValue={nilai('induk_upah_id')}><option value="">Tanpa baris induk</option>{k.kelompok.baris.filter(b=>b.id!==k.id).map(b=><option key={b.id} value={b.id}>{b.uraian}</option>)}</select></label>
      <label>Alasan perubahan tarif<input name="alasan_tarif" defaultValue={nilai('alasan_tarif')}/></label>
      <label className="flex items-center"><input type="checkbox" name="tarif_ditimpa" defaultChecked={Boolean(k.data?.tarif_ditimpa)}/> Timpa tarif</label>
      <label>Metode fasing<select value={metode} onChange={e=>setMetode(e.target.value)}>{[['rata','Rata 12 bulan'],['rkb','Ikuti RKB'],['bulan_tertentu','Bulan tertentu'],['produksi','Ikuti produksi']].map(([v,l])=><option key={v} value={v}>{l}</option>)}</select></label>
    </div>
    {metode==='bulan_tertentu' && <div className="tab-data">{bulan.map((b,i)=><label key={b} className="kontrol"><input type="checkbox" name="bulan_tertentu" value={i+1} defaultChecked={bulanDipilih.includes(i+1)}/>{b}</label>)}</div>}
  </FormAnggaran></>
}

function Komentar(k: Konteks & { id:string }) {
  const jalur=`/komentar?objek_jenis=baris&objek_id=${k.id}`
  const {data,galat,muat}=useDataAnggaran<{id:string;isi:string}[]>(jalur,k.token,k.kedaluwarsa)
  return <section className="mt-4"><h2>Komentar</h2><Galat pesan={galat}/><ul>{data?.map(c=><li key={c.id}>{c.isi}</li>)}</ul>
    <FormAnggaran judul="Kirim komentar" kedaluwarsa={k.kedaluwarsa} kirim={async f=>{
      await api('/komentar',{metode:'POST',token:k.token,data:{objek_jenis:'baris',objek_id:k.id,isi:String(f.get('isi'))}});muat()
    }}><label>Catatan <input name="isi" required maxLength={2000}/></label></FormAnggaran>
  </section>
}
