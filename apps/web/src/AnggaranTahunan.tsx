import { Fragment, useState } from 'react'
import { angka, bulan, Statistik, type Angka } from './anggaranBersama'
import { StatusData, useData, type Konteks, type Referensi } from './DataDasar'
import { SumberLaporan, type MetaLaporan, type VersiLaporan } from './Laporan'
import { TombolEkspor } from './Ekspor'
import { TombolPresentasi } from './Presentasi'
import { PresentasiAnggaran } from './PresentasiAnggaran'

// Kode unit PDO dicocokkan tanpa memandang huruf besar/kecil: PDO menulis `KP-TERNAK`,
// sedangkan dokumen dan fixture menulis `KP-Ternak`.
const ternakKode = (kode: string) => kode.toUpperCase().endsWith('-TERNAK')

export type PosAnggaran = {
  kode: string; nama: string; golongan: string; ukuran: string
  nilai: Angka; terisi: boolean; rp_ha?: Angka; rp_kg?: Angka; rp_pokok?: Angka; rp_ekor?: Angka
  persen_pendapatan?: Angka; bulan?: number[]
  unit?: { unit: string; terisi: boolean; nilai: Angka; rp_ha?: Angka; rp_kg?: Angka }[]
}
export type UnitTahunan = { unit: string; nama: string; jenis: string; kebun_kode: string; terisi: boolean; luas_tm: Angka; kg: Angka }
export type Tahunan = {
  versi: VersiLaporan | null; label_versi?: string; filter: string; tampilan: string
  pos: PosAnggaran[]
  hasil: Record<string, Angka>
  unit: UnitTahunan[]
  asumsi: { harga_tbs: Record<string, Angka>; luas_tm: Angka; luas_tbm: Angka; produksi_kg: Angka } & Record<string, Angka | Record<string, Angka>>
  kpi: Record<string, Angka> & {
    // BR-STR-02 (K-37): KPI kebun penjual TBS.
    potongan_sortasi_persen?: { anggaran: Angka; realisasi: Angka }
    harga_bersih?: { anggaran: Angka; realisasi: Angka }
  }
  rinci?: { pos: string; item: { pusat_biaya: string; kelompok: string; nilai: Angka; unit: { unit: string; nilai: Angka }[] }[] }
  meta?: MetaLaporan
}

// BR-STR-01: urutan blok Pendapatan → OPEX → EBITDA → CAPEX.
const JUDUL_GOLONGAN: Record<string, string> = {
  pendapatan: 'PENDAPATAN',
  opex_kebun: 'BIAYA OPERASIONAL (OPEX) — A. Biaya produksi kebun',
  opex_ternak: 'BIAYA OPERASIONAL (OPEX) — Ternak',
  opex_ho: 'BIAYA OPERASIONAL (OPEX) — B. G&A Head Office',
  capex: 'BELANJA MODAL (CAPEX) — tidak masuk laba rugi',
}
// Baris hasil yang ditampilkan setelah golongan tertentu (CALC-10).
const HASIL_SETELAH: Record<string, [string, string][]> = {
  pendapatan: [['pendapatan', 'Total pendapatan']],
  opex_kebun: [['biaya_produksi_kebun', 'Total biaya produksi kebun'], ['laba_kotor_kebun', 'Laba kotor kebun (P1 + P2 − A)']],
  opex_ternak: [['laba_ternak', 'Laba ternak (P3 − T)']],
  opex_ho: [['ebitda', 'EBITDA'], ['laba_sebelum_penyusutan_pajak', 'Laba sebelum penyusutan & pajak']],
  capex: [['capex', 'Total CAPEX']],
}

// API-70, FR-LAP-08, SRS-37: layar hanya menampilkan angka dari API (NFR-05).
export function PanelAnggaranTahunan(k: Konteks) {
  const [filter, setFilter] = useState('semua')
  const [kolomUnit, setKolomUnit] = useState(false)
  const [perBulan, setPerBulan] = useState(false)
  const [terbuka, setTerbuka] = useState<string[]>([])
  const [presentasi, setPresentasi] = useState(false)
  const refs = useData<Referensi>('/referensi/unit', k)
  const kebunUnit = refs.data?.kebun ?? []
  const opsi = [
    { kode: 'semua', nama: 'Konsolidasi' },
    ...kebunUnit.filter(o => o.units.some(u => u.code !== 'HO' && !ternakKode(u.code)))
      .map(o => ({ kode: `kebun:${o.code}`, nama: `Kebun ${o.name}` })),
    ...(refs.data?.unit ?? []).filter(u => ternakKode(u.code)).map(() => ({ kode: 'ternak', nama: 'Ternak' })),
    ...((refs.data?.unit ?? []).some(u => u.code === 'HO') ? [{ kode: 'ho', nama: 'Head Office' }] : []),
  ]
  const tampilan = perBulan ? 'bulan' : kolomUnit && (filter === 'semua' || filter.startsWith('kebun:')) ? 'unit' : 'pos'
  const jalur = `/laporan/anggaran-tahunan?tahun=${k.tahun}&filter=${encodeURIComponent(filter)}&tampilan=${tampilan}`
  const sumber = useData<Tahunan>(jalur, k)
  const data = sumber.data
  const kolom = tampilan === 'unit' ? data?.unit.map(u => u.unit) ?? [] : []
  const lebar = tampilan === 'unit' ? kolom.length * 3 + 5 : perBulan ? 14 : 5

  return <div className="tumpuk-data laporan anggaran-tahunan">
    <section className="kartu">
      <div className="bar-data">
        <nav className="tab-data" aria-label="Tampilan anggaran tahunan">
          {opsi.map(o => <button key={o.kode} type="button" aria-pressed={o.kode === filter}
            onClick={() => { setFilter(o.kode); if (o.kode !== 'semua' && !o.kode.startsWith('kebun:')) setKolomUnit(false) }}>{o.nama}</button>)}
        </nav>
        {(filter === 'semua' || filter.startsWith('kebun:')) && <label className="kontrol">
          <input type="checkbox" checked={kolomUnit} disabled={perBulan} onChange={e => setKolomUnit(e.target.checked)} /> Unit sebagai kolom
        </label>}
        <label className="kontrol"><input type="checkbox" checked={perBulan} onChange={e => setPerBulan(e.target.checked)} /> Tampilkan 12 bulan</label>
        {data?.versi && <TombolEkspor key={k.tahun} laporan="anggaran-tahunan" parameter={{ tahun: Number(k.tahun) }} token={k.sesi.token} kedaluwarsa={k.kedaluwarsa} />}
      </div>
      <StatusData {...refs} />
      <p className="catatan-data">Ekspor Excel berisi lembar Konsolidasi, lembar per kebun dengan lebih dari satu unit, dan lembar per unit.</p>
    </section>
    <StatusData {...sumber} />
    {data && <>
      <SumberLaporan meta={data.meta} />
      <div className="catatan-data">{data.versi
        ? <>RKAP {k.tahun} · {data.versi.kode} · <b>{data.label_versi ?? 'Berlaku'}</b>.</>
        : 'Belum ada RKAP Berlaku untuk tahun ini.'}</div>
      {filter !== 'ho' && filter !== 'ternak' && <section className="kartu">
        <h2>Asumsi dasar</h2>
        <p>Harga TBS per kebun: {Object.entries(data.asumsi.harga_tbs).map(([kebun, h]) =>
          `${kebun}: ${h == null ? 'belum ditetapkan' : `${angka(h, true)}/kg`}`).join(' · ') || '—'}.
          Luas TM {angka(data.asumsi.luas_tm)} ha · produksi {angka(data.asumsi.produksi_kg)} kg
          {data.asumsi.upah_hk != null && <> · upah HK {angka(data.asumsi.upah_hk as Angka, true)}</>}
          {data.asumsi.harga_pupuk_utama != null && <> · pupuk utama {angka(data.asumsi.harga_pupuk_utama as Angka, true)}</>}
          {data.asumsi.harga_bbm != null && <> · BBM {angka(data.asumsi.harga_bbm as Angka, true)}</>}.</p>
      </section>}
      <Statistik data={kpiTampil(data, filter)} />
      {filter !== 'ho' && filter !== 'ternak' && <section className="kartu">
        <h2>KPI kebun penjual TBS</h2>
        <p>Kebun tidak memiliki timbangan — seluruh berat dan harga berasal dari surat pengantar (SP) PKS pembeli.</p>
        <div className="tabel-data"><table>
          <thead><tr><th>KPI</th><th>Anggaran</th><th>Realisasi</th><th>Dasar</th></tr></thead>
          <tbody>
            <tr><th scope="row">Potongan sortasi</th>
              <td className="angka-anggaran">{data.kpi.potongan_sortasi_persen?.anggaran == null
                ? 'belum ditetapkan' : `${angka(data.kpi.potongan_sortasi_persen.anggaran)}%`}</td>
              <td className="angka-anggaran">{data.kpi.potongan_sortasi_persen?.realisasi == null
                ? '—' : `${angka(data.kpi.potongan_sortasi_persen.realisasi)}%`}</td>
              <td className="sub-dasbor">Target per kebun di Kalender &amp; Asumsi; realisasi = potongan ÷ berat kirim (bruto − tara) dari SP PKS.</td></tr>
            <tr><th scope="row">Harga bersih</th>
              <td className="angka-anggaran">{data.kpi.harga_bersih?.anggaran == null
                ? '—' : `${angka(data.kpi.harga_bersih.anggaran, true)}/kg`}</td>
              <td className="angka-anggaran">{data.kpi.harga_bersih?.realisasi == null
                ? '—' : `${angka(data.kpi.harga_bersih.realisasi, true)}/kg`}</td>
              <td className="sub-dasbor">(Penjualan TBS − pengangkutan A2) ÷ kg × (1 − target potongan); realisasi dari pendapatan SP dan berat kirim SP.</td></tr>
          </tbody>
        </table></div>
      </section>}
      <section className="kartu">
        <div className="bar-data">
          <div><h2>Anggaran per pos</h2>
            <p>Klik pos untuk melihat item biaya (pusat biaya › kelompok kegiatan) dan unit asalnya.</p></div>
          <button className="tombol-data" type="button" onClick={() => setTerbuka(data.pos.map(p => p.kode))}>Buka semua</button>
          <button className="tombol-data" type="button" onClick={() => setTerbuka([])}>Tutup semua</button>
          {/* FR-LAP-08: tombol Presentasi di kartu Anggaran per pos (SRS-04). */}
          <TombolPresentasi buka={() => setPresentasi(true)} />
        </div>
        <div className="tabel-data" role="region" aria-label="Anggaran per pos" tabIndex={0}>
          <table><thead>
            {tampilan === 'unit'
              ? <><tr><th rowSpan={2}>Pos anggaran</th>{kolom.map(u => <th key={u} colSpan={3}>{u}</th>)}<th colSpan={4}>Total</th></tr>
                <tr>{[...kolom, 'total'].flatMap(u => ['Rp', 'Rp/ha TM', 'Rp/kg TBS'].map(c => <th key={`${u}:${c}`}>{c}</th>))}<th>% pendapatan</th></tr></>
              : perBulan
                ? <tr><th>Pos anggaran</th>{bulan.map(b => <th key={b}>{b}</th>)}<th>Rp setahun</th></tr>
                : <tr><th>Pos anggaran</th><th>Rp setahun</th><th>Rp/ha TM</th><th>Rp/kg TBS</th><th>% pendapatan</th></tr>}
          </thead><tbody>
            {blok(data).map(([golongan, daftar]) => <Fragment key={golongan}>
              <tr className="grup-anggaran"><th colSpan={lebar}>{JUDUL_GOLONGAN[golongan] ?? golongan}</th></tr>
              {daftar.map(p => <Fragment key={p.kode}>
                <tr className={terbuka.includes(p.kode) ? 'baris-terbuka' : undefined}>
                  <th scope="row"><button type="button" aria-expanded={terbuka.includes(p.kode)}
                    onClick={() => setTerbuka(x => x.includes(p.kode) ? x.filter(c => c !== p.kode) : [...x, p.kode])}>
                    {terbuka.includes(p.kode) ? '▾' : '▸'} <span className="kode-pos">{p.kode}</span> {p.nama}
                    {!p.terisi && <small className="sub-dasbor"> · belum diisi</small>}
                  </button></th>
                  <SelPos pos={p} tampilan={tampilan} />
                </tr>
                {terbuka.includes(p.kode) && <RincianPos {...k} pos={p.kode} filter={filter} kolom={kolom} lebar={lebar} />}
              </Fragment>)}
              {(HASIL_SETELAH[golongan] ?? []).filter(([kunci]) => data.hasil[kunci] != null).map(([kunci, label]) =>
                <tr key={kunci} className="baris-total"><th scope="row">{label}</th>
                  <td className="angka-anggaran">{angka(data.hasil[kunci], true)}</td>
                  <td colSpan={lebar - 2} /></tr>)}
            </Fragment>)}
          </tbody></table>
        </div>
      </section>
      {presentasi && <PresentasiAnggaran {...k} filter={filter}
        label={opsi.find(o => o.kode === filter)?.nama ?? filter} tutup={() => setPresentasi(false)} />}
    </>}
  </div>
}

function blok(data: Tahunan): [string, PosAnggaran[]][] {
  const urut: string[] = []
  const peta = new Map<string, PosAnggaran[]>()
  for (const p of data.pos) {
    if (!peta.has(p.golongan)) { peta.set(p.golongan, []); urut.push(p.golongan) }
    peta.get(p.golongan)!.push(p)
  }
  return urut.map(g => [g, peta.get(g)!])
}

function SelPos({ pos, tampilan }: { pos: PosAnggaran; tampilan: string }) {
  if (tampilan === 'unit') return <>
    {(pos.unit ?? []).map(u => <Fragment key={u.unit}>
      <td className="angka-anggaran">{u.terisi ? angka(u.nilai, true) : '—'}</td>
      <td className="angka-anggaran">{angka(u.rp_ha, true)}</td>
      <td className="angka-anggaran">{angka(u.rp_kg, true)}</td>
    </Fragment>)}
    <td className="angka-anggaran">{angka(pos.nilai, true)}</td>
    <td className="angka-anggaran">{angka(pos.rp_ha, true)}</td>
    <td className="angka-anggaran">{angka(pos.rp_kg, true)}</td>
    <td className="angka-anggaran">{pos.persen_pendapatan == null ? '—' : `${angka(pos.persen_pendapatan)}%`}</td>
  </>
  if (tampilan === 'bulan') return <>
    {bulan.map((b, i) => <td key={b} className="angka-anggaran">{angka(pos.bulan?.[i], true)}</td>)}
    <td className="angka-anggaran">{angka(pos.nilai, true)}</td>
  </>
  return <>
    <td className="angka-anggaran">{angka(pos.nilai, true)}</td>
    <td className="angka-anggaran">{angka(pos.rp_ha, true)}</td>
    <td className="angka-anggaran">{angka(pos.rp_kg, true)}</td>
    <td className="angka-anggaran">{pos.persen_pendapatan == null ? '—' : `${angka(pos.persen_pendapatan)}%`}</td>
  </>
}

// FR-LAP-08: rincian dikelompokkan per item biaya; unit menjadi baris di bawah item.
function RincianPos(k: Konteks & { pos: string; filter: string; kolom: string[]; lebar: number }) {
  const { data, galat } = useData<Tahunan>(
    `/laporan/anggaran-tahunan?tahun=${k.tahun}&filter=${encodeURIComponent(k.filter)}&rinci=${k.pos}`, k)
  const item = data?.rinci?.item ?? []
  const satuUnit = k.filter.startsWith('unit:') || k.filter === 'ho' || k.filter === 'ternak'
  if (!data) return <tr><td colSpan={k.lebar}>{galat ?? 'Memuat item biaya…'}</td></tr>
  if (!item.length) return <tr><td colSpan={k.lebar} className="sub-dasbor">Belum ada item biaya pada pos ini.</td></tr>
  return <>{item.map(it => <Fragment key={`${it.pusat_biaya}|${it.kelompok}`}>
    <tr className="baris-item"><td className="anak-anggaran">{it.pusat_biaya} › <b>{it.kelompok}</b></td>
      <td className="angka-anggaran">{angka(it.nilai, true)}</td><td colSpan={k.lebar - 2} /></tr>
    {!satuUnit && it.unit.map(u => <tr key={u.unit}><td className="anak-anggaran sub-dasbor">{u.unit}</td>
      <td className="angka-anggaran sub-dasbor">{angka(u.nilai, true)}</td><td colSpan={k.lebar - 2} /></tr>)}
  </Fragment>)}</>
}

function kpiTampil(data: Tahunan, filter: string): [string, string, string?][] {
  const rp = (n: Angka | undefined, satuan = '') => n == null ? '—' : `${angka(n, true)}${satuan}`
  if (filter === 'ho') return [
    ['G&A Head Office', rp(data.hasil.opex), 'B1 + B2 + B3'],
    ['CAPEX HO', rp(data.hasil.capex), 'investasi non-tanaman HO'],
  ]
  if (filter === 'ternak') {
    const ternak = data.pos.find(p => p.kode === 'T')
    return [
      ['Biaya ternak', rp(ternak?.nilai), ternak?.rp_ekor == null ? undefined : `${angka(ternak.rp_ekor, true)}/ekor`],
      ['Pendapatan ternak', rp(data.pos.find(p => p.kode === 'P3')?.nilai)],
      ['Laba ternak', rp(data.hasil.laba_ternak), 'P3 − T'],
    ]
  }
  return [
    ['COP kebun', rp(data.kpi.cop_kebun, '/kg'), 'A1–A6 ÷ kg TBS'],
    ['HPP lapangan', rp(data.kpi.hpp_lapangan, '/kg'), '(Pemel. TM + Panen + Angkutan) ÷ kg'],
    ['Harga jual TBS', rp(data.kpi.harga_jual, '/kg'), 'rata-rata tertimbang harga kebun'],
    ['Biaya produksi / ha TM', rp(data.kpi.biaya_produksi_per_ha), `${angka(data.asumsi.luas_tm)} ha TM`],
    [filter === 'semua' ? 'EBITDA / ha TM' : 'Laba kotor / ha TM',
      rp(filter === 'semua' ? data.kpi.ebitda_per_ha : data.kpi.laba_kotor_per_ha)],
    ['CAPEX', rp(data.kpi.capex), data.kpi.capex_per_ha == null ? undefined : `${angka(data.kpi.capex_per_ha, true)}/ha TM`],
  ]
}
