import { Fragment, useState } from 'react'
import { angka, bulan, type Angka } from './anggaranBersama'
import { StatusData, useData, type Konteks, type Referensi } from './DataDasar'
import { bulanAwal, PilihBulan, Progres, SumberLaporan, type MetaLaporan, type VersiLaporan } from './Laporan'
import { TombolEkspor } from './Ekspor'
import { LapisanPresentasi, TombolPresentasi } from './Presentasi'
import { formatTon } from './format'

type Rinci = { anggaran: Angka; realisasi: Angka; selisih: Angka }
type Baris = { kode: string; nama: string; satuan?: string; bulan: Rinci[]; total: Rinci; setahun: Angka }
type Kartu = Rinci & { kode: string; nama: string; capaian?: Angka; status?: string }
type ArusKas = {
  versi: VersiLaporan | null; bulan_sd: number; anggaran_kosong?: boolean; pendapatan_mekari_status?: string; meta?: MetaLaporan
  kartu: Kartu[]; bagian: { kode: string; nama: string; baris: Baris[] }[]
}
const statusKartu: Record<string, string> = {
  sesuai_atau_di_atas: 'Sesuai / di atas anggaran', di_bawah: 'Di bawah anggaran',
  dalam: 'Dalam anggaran', melebihi: 'Melebihi anggaran',
}
const kosong: Rinci = { anggaran: null, realisasi: null, selisih: null }
const kolom = ['Anggaran', 'Realisasi', 'Selisih']

// API-63, SRS-30, BR-HO-01: tampilan biaya saja untuk HO; null berarti data belum ada.
export function PanelArusKas(k: Konteks) {
  const [lingkup, setLingkup] = useState('semua')
  const [unit, setUnit] = useState('')
  const filter = unit ? `unit:${unit}` : lingkup
  const [batas, setBatas] = useState(bulanAwal(k.tahun))
  const [rinci, setRinci] = useState(false)
  const [presentasi, setPresentasi] = useState(false)
  const refs = useData<Referensi>('/referensi/unit', k)
  const kebun = refs.data?.kebun.filter(o => o.units.some(u => u.code !== 'HO')) ?? []
  const opsi = [{ kode: 'semua', nama: 'Semua' },
    ...kebun.map(o => ({ kode: `kebun:${o.code}`, nama: `Kebun ${o.name}` })),
    ...(refs.data?.unit.some(u => u.code === 'HO') ? [{ kode: 'ho', nama: 'Head Office' }] : []),
  ]
  const ho = filter === 'ho'
  const parameter = { tahun: Number(k.tahun), filter, bulan_sd: batas, rinci_unit: rinci }
  const jalur = `/laporan/arus-kas?tahun=${k.tahun}&filter=${encodeURIComponent(filter)}&bulan_sd=${batas}&rinci_unit=${rinci ? 1 : 0}`
  const sumber = useData<ArusKas>(jalur, k)
  const data = sumber.data
  const bagian = (data?.bagian ?? []).filter(b => !ho || b.kode === 'biaya')
  const kartu = (data?.kartu ?? []).filter(o => !ho || ['biaya', 'selisih_biaya', 'sisa_anggaran'].includes(o.kode))
  const daftar = bagian.flatMap(o => o.baris)
  const kontrolFilter = <>
    <nav className="tab-data" aria-label="Filter kebun">
      {opsi.map(o => <button key={o.kode} type="button" aria-pressed={o.kode === lingkup} onClick={() => { setLingkup(o.kode); setUnit('') }}>{o.nama}</button>)}
    </nav>
    {lingkup.startsWith('kebun:') && <label>Unit <select value={unit} onChange={e => setUnit(e.target.value)}>
      <option value="">Semua unit kebun</option>
      {kebun.find(o => `kebun:${o.code}` === lingkup)?.units.map(u => <option key={u.id} value={u.code}>Unit {u.code}</option>)}
    </select></label>}
  </>
  return <div className="tumpuk-data laporan">
    <div className="catatan-data">{ho
      ? 'Head Office hanya dikendalikan dari sisi biaya. Anggaran dari RKAP versi Berlaku.'
      : 'Anggaran dari RKAP versi Berlaku. Produksi dan pendapatan SP dari Aplikasi Panen; pendapatan transfer dari Mekari; biaya dari PDO dan sumber biaya luar PDO yang tersedia.'}</div>
    <section className="kartu">
      <div className="bar-data">
        {kontrolFilter}
        <PilihBulan nilai={batas} atur={setBatas}/>
        {data?.versi && <TombolEkspor key={jalur} laporan="arus-kas" parameter={parameter} token={k.sesi.token} kedaluwarsa={k.kedaluwarsa}/>}
      </div>
      <StatusData {...refs}/>
    </section>
    <StatusData {...sumber}/>
    {data && <>
      <SumberLaporan meta={data.meta}/>
      {!data.versi && <div className="catatan-data">Belum ada RKAP Berlaku untuk tahun ini.</div>}
      {!ho && data.pendapatan_mekari_status && <div className="catatan-data">Pendapatan Mekari: {data.pendapatan_mekari_status}.</div>}
      {ho && data.anggaran_kosong && <div className="catatan-data">Anggaran biaya Head Office belum disusun.</div>}
      {kartu.length > 0 && <div className="grid-kpi grid-kpi-arus">
        {kartu.map(o => <section className="kartu kpi-anggaran" key={o.kode}>
          <p>{o.nama} {o.kode === 'sisa_anggaran' ? '' : `s.d. ${bulan[data.bulan_sd-1] ?? ''}`}</p>
          <b className={o.status === 'di_bawah' || o.status === 'melebihi' ? 'angka-buruk' : ''}>{angka(o.realisasi, true)}</b>
          <small>Anggaran {angka(o.anggaran, true)}</small>
          <Progres nilai={o.capaian} buruk={o.status === 'di_bawah' || o.status === 'melebihi'}/>
          {o.status && <small>{statusKartu[o.status] ?? o.status}</small>}
          {o.selisih != null && o.kode !== 'selisih_biaya' && <small>Selisih {angka(o.selisih, true)}</small>}
        </section>)}
      </div>}
      <div className={ho ? 'tumpuk-data' : 'grid-data'}>
        {!ho && <Grafik baris={daftar.find(o => o.kode === 'total_pendapatan')} judul="Pendapatan per bulan (transfer pabrik)" />}
        <Grafik baris={daftar.find(o => o.kode === 'total_biaya')} judul="Biaya per bulan" />
      </div>
      <section className="kartu">
        <div className="bar-data">
          <div><h2>{ho ? 'Biaya Head Office per bulan' : 'Ringkasan per bulan — format arus kas'}</h2>
            <p>Rupiah penuh. Geser tabel ke kanan untuk bulan berikutnya.{!ho && ' Produksi ditampilkan dalam ton.'}</p></div>
          <label className="kontrol"><input type="checkbox" checked={rinci} onChange={e => setRinci(e.target.checked)}/> Rinci biaya per unit</label>
          {/* FR-LAP-07, SRS-30: tombol Presentasi membuka tabel ini layar penuh (SRS-04). */}
          <TombolPresentasi buka={() => setPresentasi(true)}/>
        </div>
        <TabelArus bagian={bagian} sampai={data.bulan_sd}/>
      </section>
      {/* FR-LAP-07, SRS-30: susunan baris dan kolom sama dengan layar biasa; filter kebun/unit
          dan Rinci per unit tetap dapat diubah dan memanggil ulang API-63 (SRS-04). */}
      {presentasi && <LapisanPresentasi
        judul={ho ? 'Biaya Head Office per bulan' : 'Ringkasan per bulan — format arus kas'}
        keterangan={`Anggaran & Realisasi ${k.tahun} · ${opsi.find(o => o.kode === lingkup)?.nama ?? lingkup}${unit ? ` · Unit ${unit}` : ''} · realisasi s.d. ${bulan[data.bulan_sd-1] ?? ''}`}
        tutup={() => setPresentasi(false)}
        alat={<>{kontrolFilter}<PilihBulan nilai={batas} atur={setBatas}/>
          <label className="kontrol"><input type="checkbox" checked={rinci} onChange={e => setRinci(e.target.checked)}/> Rinci biaya per unit</label></>}>
        <TabelArus bagian={bagian} sampai={data.bulan_sd} presentasi/>
      </LapisanPresentasi>}
    </>}
  </div>
}

// SRS-30: satu susunan tabel dipakai layar biasa dan mode Presentasi.
function TabelArus({ bagian, sampai, presentasi = false }: {
  bagian: { kode: string; nama: string; baris: Baris[] }[]; sampai: number; presentasi?: boolean
}) {
  return <div className={presentasi ? 'isi-presentasi' : 'tabel-data tabel-arus'}
    role="region" aria-label="Tabel anggaran dan realisasi" tabIndex={0}>
    <table className={presentasi ? 'tabel-presentasi' : undefined}>
      <thead>
        <tr><th rowSpan={2} scope="col" className="kolom-pos">Uraian</th>
          {bulan.map(b => <th colSpan={3} scope="colgroup" key={b} className="grup-kolom">{b}</th>)}
          <th colSpan={3} scope="colgroup" className="grup-kolom kolom-total">Total s.d. {bulan[sampai-1]}</th>
          <th rowSpan={2} scope="col" className="kolom-total">Anggaran setahun</th></tr>
        <tr>{[...bulan, 'total'].flatMap(b => kolom.map((c, i) =>
          <th key={`${b}:${c}`} scope="col" className={`${i === 0 ? 'grup-kolom' : ''}${b === 'total' ? ' kolom-total' : ''}`}>{c}</th>))}</tr>
      </thead>
      <tbody>{bagian.map(g => <Fragment key={g.kode}>
        <tr className="grup-anggaran"><th colSpan={41} scope="rowgroup" className="kolom-pos">{g.nama}</th></tr>
        {/* SRS-30 (K-35): subtotal OPEX/CAPEX dan total ditebalkan seperti baris grup. */}
        {g.baris.map(r => <tr key={r.kode} className={r.kode.startsWith('subtotal_') || r.kode.startsWith('total_') ? 'baris-total' : undefined}>
          {/* S2-03: baris bersatuan ton memakai aturan desimal yang sama dengan kartu dasbor. */}
          <th scope="row" className="kolom-pos">{r.nama}{r.satuan === 'ton' && ' (ton)'}</th>
          {[...bulan.map((_, i) => r.bulan[i] ?? kosong), r.total ?? kosong].map((o, i) =>
            <NilaiArus key={i} data={o} biaya={g.kode === 'biaya'} uang={!['kg','ton'].includes(r.satuan ?? '')}
              ton={r.satuan === 'ton'} total={i === bulan.length}/>)}
          <td className="angka-anggaran kolom-total">{nilaiArus(r.setahun, !['kg','ton'].includes(r.satuan ?? ''), r.satuan === 'ton')}</td>
        </tr>)}
      </Fragment>)}</tbody>
    </table>
  </div>
}

// S2-03, SRS-30: nilai arus kas — kg ditampilkan sebagai ton dengan aturan format.ts.
function nilaiArus(nilai: Angka | undefined, uang: boolean, ton: boolean) {
  if (ton) return nilai == null ? angka(nilai) : formatTon(Number(nilai))

  return angka(nilai, uang)
}

function NilaiArus({ data, biaya, uang, ton = false, total = false }: { data: Rinci; biaya: boolean; uang: boolean; ton?: boolean; total?: boolean }) {
  const buruk = data.selisih != null && (biaya ? Number(data.selisih) > 0 : Number(data.selisih) < 0)
  const kelas = total ? ' kolom-total' : ''
  return <>
    <td className={`angka-anggaran grup-kolom${kelas}`}>{nilaiArus(data.anggaran, uang, ton)}</td>
    <td className={`angka-anggaran${kelas}`}>{nilaiArus(data.realisasi, uang, ton)}</td>
    <td className={`angka-anggaran${buruk ? ' angka-buruk' : ''}${kelas}`}>{nilaiArus(data.selisih, uang, ton)}{buruk && <span className="sr-only"> (tidak menguntungkan)</span>}</td>
  </>
}

function Grafik({ judul, baris }: { judul: string; baris?: Baris }) {
  if (!baris) return null
  const maks = Math.max(1, ...baris.bulan.flatMap(x => [Number(x.anggaran ?? 0), Number(x.realisasi ?? 0)]))
  return <section className="kartu grafik-laporan">
    <div className="bar-data"><h2>{judul}</h2><div className="legenda-laporan"><span>Anggaran</span><span>Realisasi</span></div></div>
    <div className="grafik-bulan" role="img" aria-label={`${judul}. Angka tiap bulan tersedia di tabel.`}>
      {bulan.map((m, i) => {
        const b = baris.bulan[i] ?? kosong
        return <div key={m} className="grafik-kolom">
          <div className="grafik-pasang">
            {[b.anggaran,b.realisasi].map((nilai,j) => <i key={j} style={{height:`${Math.max(0, Number(nilai ?? 0)) / maks * 100}%`}} title={`${m} ${kolom[j]}: ${angka(nilai, true)}`}/>)}
          </div><small>{m}</small>
        </div>
      })}
    </div>
  </section>
}
