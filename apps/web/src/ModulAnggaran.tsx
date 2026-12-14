import { Fragment, useState } from 'react'
import { api } from './api'
import { angka, bulan, FormAnggaran, Galat, Statistik, TautanHargaTbs, useDataAnggaran, type Angka, type Konteks, type Unit } from './anggaranBersama'
import { ProduksiVsRealisasi } from './Laporan'
import { PERAN_AGRONOMI } from './unit'
import { PanelNominalBulanan } from './NominalBulanan'
import { nilaiIsian } from './format'

type Bilangan = number | string
const refJalur=(k:Konteks)=>`/versi/${k.versi}/unit/${k.unit.id}`
const string=(f:FormData,nama:string)=>String(f.get(nama) ?? '')
type Sub = { id: string; name: string; category?: { name: string } }
type UnitRef = {id:string;code:string;name:string}

export function PanelModul(k:Konteks & {rute:string}) {
  if (k.rute !== 'produksi') return <BiayaUmum {...k} />
  // S2-09, BR-TRK-01: unit ternak tidak menjual TBS, jadi layarnya hanya pendapatan ternak (P3).
  return k.unit.jenis === 'ternak' ? <Pendapatan {...k} /> : <Produksi {...k} />
}

/**
 * S2-09, FR-RKP-09, FR-RKP-15 (a), BR-PND-01 — pendapatan unit dalam satu layar.
 *
 * Penjualan TBS (P1) dihitung dari rencana produksi × harga TBS kebun, sedangkan pendapatan
 * lain-lain (P2) dan pendapatan ternak (P3) diisi sebagai nominal bulanan. Grid yang dibuka
 * di sini sama dengan yang ada di pohon anggaran, bukan salinannya.
 */
function Pendapatan(k:Konteks & {p1?:Angka}) {
  const ternak = k.unit.jenis === 'ternak'
  const pusat = ternak ? 'PTR' : 'PDL'
  const {data,galat} = useDataAnggaran<{total:Angka}>(`${refJalur(k)}/nominal/${pusat}`,k.token,k.kedaluwarsa)
  const [buka,setBuka] = useState(false)
  const lain = data?.total ?? null
  // S2-02: tanpa harga TBS, P1 belum dapat dihitung sehingga totalnya pun belum ada.
  const total = k.p1 == null ? null : Number(k.p1) + Number(lain ?? 0)
  return <>
    <Statistik data={ternak
      ? [['P3 pendapatan ternak', angka(lain,true), 'nominal per bulan']]
      : [['P1 penjualan TBS', angka(k.p1,true), 'kg × harga TBS kebun'],
        ['P2 pendapatan lain-lain', angka(lain,true), 'nominal per bulan'],
        ['Total pendapatan', angka(total,true), 'P1 + P2']]} />
    <section className="kartu"><div className="bar-data">
      <h2>Pendapatan {k.unit.unit_kode}</h2>
      <button className="tombol-data" type="button" aria-expanded={buka} onClick={()=>setBuka(x=>!x)}>
        {buka ? 'Tutup form pendapatan' : ternak ? 'Isi pendapatan ternak' : 'Isi pendapatan lain-lain'}</button>
    </div>
      <Galat pesan={galat} />
      <p>{ternak ? 'Pendapatan ternak (pos T/P3) diisi per bulan.'
        : 'Pendapatan lain-lain (pos P2) diisi per bulan; penjualan TBS mengikuti rencana produksi dan harga TBS kebun.'}</p>
    </section>
    {buka && <PanelNominalBulanan {...k} pusat={pusat} />}
  </>
}

type Produksi = {
  target_kg_ha?:Bilangan; bjr?:Bilangan; luas_tm?:Bilangan; harga_tbs?:Bilangan; peringatan?:string|null
  kg_setahun?:Bilangan; pendapatan_setahun?:Bilangan; sebaran_default?:Bilangan[] | null
  bulan:{bulan:number;sebaran_persen?:Bilangan;kg?:Bilangan;tandan?:Bilangan;hari_panen?:Bilangan;pendapatan?:Bilangan}[]
  histori?: {tahun:number;bulan?:number;kg:Bilangan}[]
}

// API-26, FR-RKP-08/09, BR-PRD-01/02
function Produksi(k:Konteks) {
  const jalur=`${refJalur(k)}/produksi`
  const {data,galat,muat}=useDataAnggaran<Produksi>(jalur,k.token,k.kedaluwarsa)
  if(!data) return <section className="kartu">{galat?<Galat pesan={galat}/>:<p role="status">Memuat produksi…</p>}</section>
  const daftar=data.bulan ?? []
  return <>
    <Statistik data={[[`Produksi TBS ${k.unit.unit_kode}`,angka(data.kg_setahun ?? k.unit.kg),'kg setahun'],['Pendapatan',angka(data.pendapatan_setahun ?? k.unit.pendapatan,true)],['Luas TM',angka(data.luas_tm),'ha'],['Harga TBS',angka(data.harga_tbs ?? k.unit.rp_kg,true),'per kg']]}/>
    {data.peringatan && <p className="catatan-data">{data.peringatan}</p>}
    {/* S2-10, FR-DAT-09, BR-PND-01: tanpa harga TBS, pendapatan tidak dapat dihitung. */}
    <TautanHargaTbs kebun={(data.harga_tbs ?? k.unit.rp_kg) == null ? [k.unit.kebun_kode ?? k.unit.unit_kode] : []} peran={k.peran} />
    <div className="grid-data">
      <section className="kartu"><h2>Rencana produksi & pendapatan per bulan</h2><div className="tabel-data"><table><thead><tr>{['Bulan','Sebaran (%)','Kg','Tandan','Hari panen','Pendapatan'].map(x=><th key={x}>{x}</th>)}</tr></thead><tbody>
        {bulan.map((b,i)=>{const row=daftar.find(r=>r.bulan===i+1);return <tr key={b}><th>{b}</th>{([row?.sebaran_persen,row?.kg,row?.tandan,row?.hari_panen,row?.pendapatan]).map((v,j)=><td key={j} className="angka-anggaran">{angka(v,j===4)}</td>)}</tr>})}
      </tbody></table></div><p className="mt-2">Pendapatan memakai harga TBS kebun yang ditetapkan di Kalender Kerja & Asumsi Data Keuangan.</p></section>
      <section className="kartu"><h2>Parameter target</h2><p>Luas dari areal statemen.</p>
        {k.bolehUbah && <FormAnggaran kedaluwarsa={k.kedaluwarsa} kirim={async f=>{
          await api(jalur,{metode:'PUT',token:k.token,data:{target_kg_ha:Number(f.get('target_kg_ha')),bjr:Number(f.get('bjr')),sebaran:bulan.map((_,i)=>Number(f.get(`sebaran-${i}`)))}});muat()
        }}>
          <div className="bidang-data"><label>Target produktivitas (kg/ha/tahun)<input name="target_kg_ha" type="number" step="any" min={0} required defaultValue={nilaiIsian(data.target_kg_ha)}/></label>
          <label>BJR (kg/tandan)<input name="bjr" type="number" step="any" min="0.000001" required defaultValue={nilaiIsian(data.bjr)}/></label></div>
          <h3>Sebaran bulanan (100%)</h3><div className="bidang-data">{bulan.map((b,i)=><label key={b}>{b}<input name={`sebaran-${i}`} type="number" min={0} max={100} step="any" required defaultValue={nilaiIsian(daftar.find(r=>r.bulan===i+1)?.sebaran_persen ?? data.sebaran_default?.[i] ?? 0)}/></label>)}</div>
        </FormAnggaran>}
        {!k.bolehUbah && <p>Target: {angka(data.target_kg_ha)} kg/ha · BJR: {angka(data.bjr)} kg/tandan</p>}
      </section>
    </div>
    <HistoriProduksi histori={data.histori ?? []} />
    {/* S2-09: ringkasan pendapatan unit dan jalan masuk ke pendapatan lain-lain. */}
    <Pendapatan {...k} p1={data.pendapatan_setahun ?? k.unit.pendapatan ?? null} />
    <ProduksiVsRealisasi {...k} />
  </>
}

/** Histori produksi: baris = tahun, kolom = bulan, supaya bulan yang sama antartahun mudah dibandingkan. */
export function HistoriProduksi({ histori }: { histori: { tahun: number; bulan?: number; kg: Bilangan }[] }) {
  const tahun = [...new Set(histori.map(h => h.tahun))].sort((a, b) => a - b)
  const sel = (t: number, b: number) => histori.find(h => h.tahun === t && h.bulan === b)?.kg
  // Total memakai baris tahunan (tanpa bulan) bila ada; selain itu jumlah bulan yang tersedia.
  const total = (t: number) => histori.find(h => h.tahun === t && !h.bulan)?.kg
    ?? histori.filter(h => h.tahun === t && h.bulan).reduce((n, h) => n + Number(h.kg ?? 0), 0)
  return <section className="kartu"><h2>Histori produksi (kg)</h2>
    {!tahun.length ? <p>Belum ada histori.</p> : <div className="tabel-data"><table>
      <thead><tr><th scope="col">Tahun</th>{bulan.map(b => <th key={b} scope="col">{b}</th>)}<th scope="col">Total</th></tr></thead>
      <tbody>{tahun.map(t => <tr key={t}><th scope="row">{t}</th>
        {bulan.map((b, i) => { const kg = sel(t, i + 1); return <td key={b} className="angka-anggaran">{angka(kg)}</td> })}
        <td className="angka-anggaran"><strong>{angka(total(t))}</strong></td></tr>)}</tbody>
    </table></div>}
  </section>
}

type Biaya = { kelompok:{kelompok_no:number;nama:string;pusat_biaya_kode:string;item:{id:string;jabatan?:string;uraian:string;subkategori_ref?:string;bulan:Bilangan[];total:Bilangan}[]}[]; total:Bilangan; gaji?:Bilangan; umum?:Bilangan }

// API-25, FR-RKP-11, BR-HIT-08
function BiayaUmum(k:Konteks) {
  const bolehUbah = k.bolehUbah && k.peran==='MANAJER_KEUANGAN'
  const jalur=`${refJalur(k)}/biaya-umum`
  const {data,galat,muat}=useDataAnggaran<Biaya>(jalur,k.token,k.kedaluwarsa)
  const {data:sub}=useDataAnggaran<Sub[]>('/referensi/subkategori',k.token,k.kedaluwarsa)
  const [buka,setBuka]=useState<number[]>([])
  const [sel,setSel]=useState<Record<string,{item_id:string;bulan:number;nilai:number}>>({})
  const [tambah,setTambah]=useState(false)
  if(!data) return <section className="kartu">{galat?<Galat pesan={galat}/>:<p role="status">Memuat templat biaya umum…</p>}</section>
  // S2-24, K-41, BR-TRK-01: templat yang sama dipakai kebun dan unit ternak; yang berbeda hanya
  // pos anggarannya — kebun ke A6 (biaya umum kebun), ternak ke T (OPEX ternak).
  const ternak = k.unit.jenis === 'ternak'
  return <><p className="catatan-data">Templat RKAP Biaya Umum: 15 kelompok. Isi nominal tiap bulan; hasil setahun dihitung server.{' '}
      {ternak ? <>Unit ternak: kelompok 1–2 masuk <b>Gaji staf &amp; karyawan</b>, 3–15 masuk <b>Biaya umum</b> unit ternak, keduanya pos anggaran <b>T — Biaya ternak</b>.</>
        : <>Kelompok 1–2 masuk pusat biaya <b>Gaji staf &amp; karyawan kebun</b>, 3–15 masuk <b>Biaya umum</b>; keduanya pos anggaran <b>A6 — Biaya umum kebun</b>.</>}</p>
    <Statistik data={ [['Gaji staf & karyawan',angka(data.gaji,true),'Kelompok 1–2'],['Biaya umum',angka(data.umum,true),'Kelompok 3–15'],['Total setahun',angka(data.total,true)]] }/>
    <section className="kartu"><div className="bar-data"><h2>Rencana anggaran biaya umum {k.unit.unit_kode} {k.tahun}</h2><div className="tab-data">
      <button className="tombol-data" type="button" onClick={()=>setBuka(data.kelompok.map(g=>g.kelompok_no))}>Buka semua</button>
      {bolehUbah && <button className="tombol-data" type="button" onClick={()=>setTambah(x=>!x)}>{tambah?'Tutup form':'＋ Tambah item'}</button>}
    </div></div>
    {tambah && <FormAnggaran judul="Tambah item" kedaluwarsa={k.kedaluwarsa} kirim={async f=>{
      await api(jalur,{metode:'PUT',token:k.token,data:{sel:[],item_baru:{kelompok_no:Number(f.get('kelompok_no')),uraian:string(f,'uraian'),subkategori_ref:string(f,'subkategori_ref')||null}}});setTambah(false);muat()
    }}><div className="bidang-data"><label>Kelompok<select name="kelompok_no" required>{data.kelompok.map(g=><option key={g.kelompok_no} value={g.kelompok_no}>{g.kelompok_no}. {g.nama}</option>)}</select></label><label>Uraian item<input name="uraian" required maxLength={255}/></label><label>Sub-kategori PDO<select name="subkategori_ref"><option value="">Belum dipetakan</option>{sub?.map(s=><option key={s.id} value={s.id}>{s.name}</option>)}</select></label></div></FormAnggaran>}
    <div className="tabel-data"><table><thead><tr><th>No · Uraian</th>{bulan.map(b=><th key={b}>{b}</th>)}<th>Jumlah</th><th>Sub-kategori PDO</th></tr></thead><tbody>
      {data.kelompok.map(g=><Fragment key={g.kelompok_no}><tr className="grup-anggaran"><th colSpan={15}>
        <button type="button" aria-expanded={buka.includes(g.kelompok_no)} onClick={()=>setBuka(x=>x.includes(g.kelompok_no)?x.filter(i=>i!==g.kelompok_no):[...x,g.kelompok_no])}>{buka.includes(g.kelompok_no)?'▾':'▸'} {g.kelompok_no}. {g.nama}</button>
      </th></tr>
      {buka.includes(g.kelompok_no) && g.item.map(it=><tr key={it.id}><th>{it.jabatan && <small>{it.jabatan} · </small>}{it.uraian}</th>
        {bulan.map((b,i)=><td key={b} className="angka-anggaran">{bolehUbah?<input className="nominal-bulan" aria-label={`${it.uraian} ${b}`} type="number" min={0} step={1} value={sel[`${it.id}:${i}`]?.nilai ?? it.bulan[i] ?? 0} onChange={e=>setSel(x=>({...x,[`${it.id}:${i}`]:{item_id:it.id,bulan:i+1,nilai:Number(e.target.value)}}))}/>:angka(it.bulan[i],true)}</td>)}
        <td className="angka-anggaran">{angka(it.total,true)}</td><td>{sub?.find(s=>s.id===it.subkategori_ref)?.name ?? 'Belum dipetakan'}</td></tr>)}
      </Fragment>)}
    </tbody></table></div>
    {bolehUbah && Object.keys(sel).length>0 && <FormAnggaran judul="Simpan nominal" kedaluwarsa={k.kedaluwarsa} kirim={async()=>{
      await api(jalur,{metode:'PUT',token:k.token,data:{sel:Object.values(sel)}});setSel({});muat()
    }}><p>{Object.keys(sel).length} sel berubah. Jumlah diperbarui setelah disimpan.</p></FormAnggaran>}
    </section>
  </>
}

type Blok = { id:string; kode_blok:string; aktif:boolean; fase?:string | null }

export function FormProyek({ versi, token, kedaluwarsa, tahun, muat, unit }: {versi:string;token:string;kedaluwarsa:()=>void;tahun:string;muat:()=>void;unit:Unit[]}) {
  const [buka,setBuka]=useState(false)
  return <><button className="tombol-data" type="button" onClick={()=>setBuka(x=>!x)}>{buka?'Tutup form':'＋ Proyek tanam ulang'}</button>
    {buka && <DetilProyek {...{versi,token,kedaluwarsa,tahun,muat,unit}} tutup={()=>setBuka(false)} />}
  </>
}
function DetilProyek({ versi, token, kedaluwarsa, tahun, muat, unit, tutup }: {versi:string;token:string;kedaluwarsa:()=>void;tahun:string;muat:()=>void;unit:Unit[];tutup:()=>void}) {
  const {data:referensi,galat}=useDataAnggaran<{unit:UnitRef[]}>('/referensi/unit',token,kedaluwarsa)
  const [induk,setInduk]=useState('')
  return <><Galat pesan={galat}/>
    <FormAnggaran judul="Buat proyek" kedaluwarsa={kedaluwarsa} kirim={async f=>{
      await api(`/versi/${versi}/proyek`,{metode:'POST',token,data:{nama:string(f,'nama'),unit_induk_ref:induk,unit_pdo_pengendali_ref:string(f,'unit_pdo_pengendali_ref')||null,blok_refs:f.getAll('blok_refs').map(String),...(f.has('pmo')?{salin_dari_pmo:'Tanam Ulang Sosa 2026'}:{})}});muat();tutup()
    }}><div className="bidang-data">
      <label>Nama proyek<input name="nama" required maxLength={255}/></label>
      <label>Unit induk (lokasi)<select required value={induk} onChange={e=>setInduk(e.target.value)}><option value="">Pilih unit</option>{unit.filter(u=>u.jenis==='kebun' && u.unit_ref).map(u=><option key={u.id} value={u.unit_ref}>{u.nama || u.unit_kode}</option>)}</select></label>
      <label>Unit PDO pengendali<select name="unit_pdo_pengendali_ref"><option value="">Belum ditetapkan</option>{referensi?.unit.map(u=><option key={u.id} value={u.id}>{u.code} · {u.name}</option>)}</select></label>
      <label className="kontrol"><input name="pmo" type="checkbox"/> Salin WBD Tanam Ulang Sosa 2026 dari PMO</label>
    </div>{induk && <PilihanBlok key={induk} token={token} unit={induk} tahun={tahun} kedaluwarsa={kedaluwarsa}/>}</FormAnggaran>
  </>
}
function PilihanBlok({ token, tahun, unit, kedaluwarsa }: { token:string;tahun:string;unit:string;kedaluwarsa:()=>void }) {
  const {data,galat}=useDataAnggaran<{blok:Blok[]}>(`/tahun/${tahun}/areal?unit=${unit}`,token,kedaluwarsa)
  return <><Galat pesan={galat}/><div className="tab-data" aria-label="Blok yang ditanam ulang">{data?.blok.filter(b=>b.aktif && b.fase).map(b=><label key={b.id} className="kontrol"><input name="blok_refs" type="checkbox" value={b.id}/>{b.kode_blok}</label>)}</div></>
}

type ItemWbd={id?:string;kode?:string;uraian:string;satuan:string;volume:Bilangan;tarif:Bilangan;biaya?:Bilangan;rencana_mulai?:string|null;rencana_selesai?:string|null;subkategori_ref?:string|null}
type GrupWbd={id?:string;kode?:string;nama:string;item:ItemWbd[]}
type Wbd={id:string;nama:string;rkap_unit_id:string;kelompok:GrupWbd[];total:Bilangan; unit_pdo_pengendali_ref?: string | null; unit_induk_ref?:string; luas_ha?:Bilangan}

// API-29, FR-RKP-10/14
export function PanelWbd(k:Konteks) {
  const id=k.unit.proyek_id
  if(!id) return <section className="kartu"><p>Referensi WBD proyek tidak tersedia.</p></section>
  return <WbdDraft key={id} {...k} id={id}/>
}
function WbdDraft(k:Konteks & {id:string}) {
  const bolehUbah = k.bolehUbah && k.peran==='MANAJER_KEUANGAN'
  const jalur=`/proyek/${k.id}/wbd`
  const {data,galat,muat}=useDataAnggaran<Wbd>(jalur,k.token,k.kedaluwarsa)
  const {data:sub}=useDataAnggaran<Sub[]>('/referensi/subkategori',k.token,k.kedaluwarsa)
  const [draf,setDraf]=useState<GrupWbd[] | null>(null)
  if(!data) return <section className="kartu">{galat?<Galat pesan={galat}/>:<p role="status">Memuat WBD…</p>}</section>
  const grup=draf ?? data.kelompok
  const ubah=(i:number,g:GrupWbd)=>setDraf(grup.map((x,j)=>j===i?g:x))
  const item=(i:number,j:number,perubahan:Partial<ItemWbd>)=>ubah(i,{...grup[i],item:grup[i].item.map((x,n)=>n===j?{...x,...perubahan}:x)})
  return <>
    <p className="catatan-data">Struktur persiapan pekerjaan, item dan jadwal proyek. Anggaran dihitung server.</p>
    <Statistik data={ [['Anggaran proyek',angka(data.total,true)],['Kelompok pekerjaan',angka(grup.length)],['Luas proyek',angka(data.luas_ha),'ha']] }/>
    <section className="kartu"><div className="bar-data"><h2>WBD anggaran tanam ulang — {data.nama}</h2>
      {bolehUbah && <button type="button" className="tombol-data" onClick={()=>setDraf([...grup,{nama:'',item:[]}])}>＋ Kelompok pekerjaan</button>}
    </div>
    {grup.map((g,i)=><details key={g.id ?? i} className="blok-wbd"><summary>{g.kode || 'Baru'} · {g.nama || 'Kelompok baru'} ({g.item.length} item)</summary>
      {bolehUbah && <div className="bar-data"><label>Nama kelompok <input aria-label="Nama kelompok" required value={g.nama} onChange={e=>ubah(i,{...g,nama:e.target.value})}/></label><button className="tombol-data" type="button" onClick={()=>setDraf(grup.filter((_,j)=>j!==i))}>Hapus kelompok</button></div>}
      <div className="tabel-data"><table><thead><tr>{['Kode','Uraian','Satuan','Volume','Tarif','Biaya','Mulai','Selesai','Sub-kategori','Aksi'].map(x=><th key={x}>{x}</th>)}</tr></thead><tbody>
        {g.item.map((x,j)=><tr key={x.id ?? j}><th>{x.kode || 'Baru'}</th>{(['uraian','satuan','volume','tarif'] as const).map(n=><td key={n}>{bolehUbah?<input aria-label={`${n} ${x.kode ?? j+1}`} value={x[n]} type={['volume','tarif'].includes(n)?'number':'text'} min={0} step="any" onChange={e=>item(i,j,{[n]:e.target.value})}/>:x[n]}</td>)}
          <td>{angka(x.biaya,true)}</td>{(['rencana_mulai','rencana_selesai'] as const).map(n=><td key={n}>{bolehUbah?<input aria-label={n.replace('_',' ')} value={x[n] ?? ''} type="date" onChange={e=>item(i,j,{[n]:e.target.value||null})}/>:x[n] ?? '—'}</td>)}
          <td>{bolehUbah?<select aria-label="Sub-kategori PDO" value={x.subkategori_ref ?? ''} onChange={e=>item(i,j,{subkategori_ref:e.target.value||null})}><option value="">Belum dipetakan</option>{sub?.map(s=><option key={s.id} value={s.id}>{s.name}</option>)}</select>:sub?.find(s=>s.id===x.subkategori_ref)?.name ?? '—'}</td>
          <td>{bolehUbah && <button type="button" className="tombol-data" onClick={()=>ubah(i,{...g,item:g.item.filter((_,n)=>n!==j)})}>Hapus item</button>}</td></tr>)}
      </tbody></table></div>
      {bolehUbah && <button type="button" className="tombol-data" onClick={()=>ubah(i,{...g,item:[...g.item,{uraian:'',satuan:'',volume:1,tarif:0}]})}>＋ Tambah item pekerjaan</button>}
    </details>)}
    {bolehUbah && draf && <FormAnggaran judul="Simpan WBD" kedaluwarsa={k.kedaluwarsa} kirim={async()=>{
      await api(jalur,{metode:'PUT',token:k.token,data:{kelompok:grup.map(g=>({id:g.id,nama:g.nama,item:g.item.map(x=>({id:x.id,uraian:x.uraian,satuan:x.satuan,volume:Number(x.volume),tarif:Number(x.tarif),rencana_mulai:x.rencana_mulai,rencana_selesai:x.rencana_selesai,subkategori_ref:x.subkategori_ref}))}))}});setDraf(null);muat()
    }}><p>Perubahan kelompok dan item belum tersimpan.</p></FormAnggaran>}
    </section>
    <section className="kartu"><h2>Baseline untuk PMO</h2><p>WBD baru tersedia bagi PMO setelah RKAP disahkan.</p></section>
  </>
}

type AktualRkb = {rkp_id:string; pekerjaan:string; blok:string|null; periode:string; realisasi:Bilangan|null; satuan:string|null; target:Bilangan|null; pct_tercapai:Bilangan|null; hk_realisasi:Bilangan|null}

type BarisRkb = { kegiatan_id: string; blok_ref: string; bulan: number; volume: Bilangan }

// API-27, FR-RKP-07
export function PanelRkb(k: Konteks) {
  const jalur=`${refJalur(k)}/rkb`
  const {data,galat,muat}=useDataAnggaran<BarisRkb[] | {baris:BarisRkb[]; realisasi?:AktualRkb[]|null; realisasi_basi?:boolean}>(jalur,k.token,k.kedaluwarsa)
  const {data:kegiatan}=useDataAnggaran<{id:string;nama:string}[]>('/kegiatan',k.token,k.kedaluwarsa)
  const {data:areal}=useDataAnggaran<{blok:Blok[]}>(`/tahun/${k.tahun}/areal?unit=${k.unit.unit_ref}`,k.token,k.kedaluwarsa)
  const baris=Array.isArray(data)?data:data?.baris ?? []
  return <section className="kartu">
    <h2>Rencana Kerja Bulanan</h2><p>Volume kegiatan per blok per bulan sebagai dasar fasing.</p>
    <Galat pesan={galat}/>
    {data && <>
      <div className="tabel-data"><table><thead><tr>{['Kegiatan','Blok','Bulan','Volume'].map(x=><th key={x}>{x}</th>)}</tr></thead><tbody>
        {baris.map(b=><tr key={`${b.kegiatan_id}:${b.blok_ref}:${b.bulan}`}><th>{kegiatan?.find(x=>x.id===b.kegiatan_id)?.nama ?? b.kegiatan_id}</th>
          <td>{areal?.blok.find(x=>x.id===b.blok_ref)?.kode_blok ?? b.blok_ref}</td><td>{bulan[b.bulan-1]}</td><td>{angka(b.volume)}</td></tr>)}
      </tbody></table></div>
      <h3>Realisasi pemeliharaan dari Panen</h3>
      {Array.isArray(data) || data.realisasi == null ? <p>Data Panen tidak tersedia.</p> : <>
        {data.realisasi_basi && <p>Menampilkan data Panen terakhir yang tersedia.</p>}
        {data.realisasi.length === 0 ? <p>Belum ada realisasi pemeliharaan.</p> :
          <div className="tabel-data"><table><thead><tr>{['Kegiatan','Blok','Periode rencana','Target','Realisasi','Tercapai (%)','HK realisasi'].map(x=><th key={x}>{x}</th>)}</tr></thead><tbody>
            {data.realisasi.map(r=><tr key={r.rkp_id}><th>{r.pekerjaan}</th><td>{r.blok ?? '—'}</td><td>{r.periode}</td><td>{angka(r.target)}</td><td>{angka(r.realisasi)} {r.satuan}</td><td>{angka(r.pct_tercapai)}</td><td>{angka(r.hk_realisasi)}</td></tr>)}
          </tbody></table></div>}
      </>}
      {k.bolehUbah && PERAN_AGRONOMI.includes(k.peran) && <FormAnggaran kedaluwarsa={k.kedaluwarsa} kirim={async f=>{
        const baru={kegiatan_id:string(f,'kegiatan_id'),blok_ref:string(f,'blok_ref'),bulan:Number(f.get('bulan')),volume:Number(f.get('volume'))}
        const tanpa=baris.filter(b=>!(b.kegiatan_id===baru.kegiatan_id && b.blok_ref===baru.blok_ref && b.bulan===baru.bulan))
        await api(jalur,{metode:'PUT',token:k.token,data:{baris:[...tanpa,baru]}});muat()
      }}><div className="bidang-data">
        <label>Kegiatan<select name="kegiatan_id" required><option value="">Pilih kegiatan</option>{kegiatan?.map(x=><option key={x.id} value={x.id}>{x.nama}</option>)}</select></label>
        <label>Blok<select name="blok_ref" required><option value="">Pilih blok</option>{areal?.blok.filter(x=>x.aktif && x.fase).map(x=><option key={x.id} value={x.id}>{x.kode_blok}</option>)}</select></label>
        <label>Bulan<select name="bulan">{bulan.map((b,i)=><option key={b} value={i+1}>{b}</option>)}</select></label>
        <label>Volume<input required name="volume" type="number" min={0} step="any"/></label>
      </div></FormAnggaran>}
    </>}
  </section>
}
