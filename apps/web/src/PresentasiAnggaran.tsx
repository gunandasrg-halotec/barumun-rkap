import { Fragment, useState } from 'react'
import { angka, type Angka } from './anggaranBersama'
import { useData, type Konteks } from './DataDasar'
import { LapisanPresentasi } from './Presentasi'
import type { PosAnggaran, Tahunan } from './AnggaranTahunan'

// FR-LAP-08, SRS-37, SRS-04: satu tabel layar penuh — baris = pos + item biaya;
// kolom = tiap unit × {Rp jt, Rp rb/ha TM, Rp/kg TBS}, lalu Total × {Rp, Rp/ha, Rp/kg, % pendapatan}.
const KOLOM_UNIT = ['Rp jt', 'Rp rb/ha TM', 'Rp/kg TBS']
const KOLOM_TOTAL = [...KOLOM_UNIT.slice(0, 1), 'Rp/ha TM', 'Rp/kg TBS', '% pend.']

const juta = (n: Angka | undefined) => n == null ? null : Number(n) / 1e6
const ribu = (n: Angka | undefined) => n == null ? null : Number(n) / 1e3

export function PresentasiAnggaran(k: Konteks & { filter: string; label: string; tutup: () => void }) {
  const [terbuka, setTerbuka] = useState<string[]>([])
  const jalur = `/laporan/anggaran-tahunan?tahun=${k.tahun}&filter=${encodeURIComponent(k.filter)}&tampilan=unit`
  const { data, galat } = useData<Tahunan>(jalur, k)
  const unit = data?.unit ?? []
  const lebar = 1 + unit.length * 3 + 4

  return <LapisanPresentasi
    judul="Anggaran per pos"
    keterangan={`Anggaran Tahunan ${k.tahun} · ${data?.versi?.kode ?? '—'} · ${data?.label_versi ?? 'Berlaku'} · ${k.label}`}
    tutup={k.tutup}
    alat={<>
      <span className="sub-dasbor">Rp jt = juta Rupiah · Rp rb/ha TM = ribu Rupiah per ha TM</span>
      <button type="button" className="tombol-data" onClick={() => setTerbuka((data?.pos ?? []).map(p => p.kode))}>Buka semua</button>
      <button type="button" className="tombol-data" onClick={() => setTerbuka([])}>Tutup semua</button>
    </>}>
    {!data ? <p role="status" className="konten">{galat ?? 'Memuat anggaran…'}</p> : (
      <table className="tabel-presentasi">
        <thead>
          <tr>
            <th rowSpan={2} className="kolom-pos">Pos anggaran</th>
            {/* Unit tanpa data tetap tampil dengan label "belum diisi" (SRS-37). */}
            {unit.map(u => <th key={u.unit} colSpan={3} className="grup-kolom">
              {u.unit}{!u.terisi && <small className="label-kosong">belum diisi</small>}
            </th>)}
            <th colSpan={4} className="grup-kolom kolom-total">Total</th>
          </tr>
          <tr>
            {unit.flatMap(u => KOLOM_UNIT.map((c, i) =>
              <th key={`${u.unit}:${c}`} className={i === 0 ? 'grup-kolom' : undefined}>{c}</th>))}
            {KOLOM_TOTAL.map((c, i) => <th key={`t:${c}`} className={`kolom-total${i === 0 ? ' grup-kolom' : ''}`}>{c}</th>)}
          </tr>
        </thead>
        <tbody>
          {data.pos.map(p => <Fragment key={p.kode}>
            <tr className={terbuka.includes(p.kode) ? 'baris-terbuka' : undefined}>
              <th scope="row" className="kolom-pos">
                <button type="button" aria-expanded={terbuka.includes(p.kode)}
                  onClick={() => setTerbuka(x => x.includes(p.kode) ? x.filter(c => c !== p.kode) : [...x, p.kode])}>
                  {terbuka.includes(p.kode) ? '▾' : '▸'} <span className="kode-pos">{p.kode}</span> {p.nama}
                </button>
              </th>
              <SelPresentasi pos={p} unit={unit.map(u => u.unit)} />
            </tr>
            {terbuka.includes(p.kode) && <ItemPresentasi {...k} pos={p.kode} unit={unit.map(u => u.unit)} lebar={lebar} />}
          </Fragment>)}
        </tbody>
      </table>
    )}
  </LapisanPresentasi>
}

function sel(nilai: Angka | undefined, rpHa: Angka | undefined, rpKg: Angka | undefined, kelas = '') {
  return <>
    <td className={`angka-anggaran grup-kolom${kelas}`}>{nilai == null ? '—' : angka(Number(juta(nilai)?.toFixed(1)))}</td>
    <td className={`angka-anggaran${kelas}`}>{rpHa == null ? '—' : angka(Number(ribu(rpHa)?.toFixed(0)))}</td>
    <td className={`angka-anggaran${kelas}`}>{rpKg == null ? '—' : angka(rpKg)}</td>
  </>
}

function SelPresentasi({ pos, unit }: { pos: PosAnggaran; unit: string[] }) {
  const peta = new Map((pos.unit ?? []).map(u => [u.unit, u]))

  return <>
    {unit.map(u => {
      const s = peta.get(u)

      return <Fragment key={u}>{sel(s?.terisi ? s.nilai : undefined, s?.rp_ha, s?.rp_kg)}</Fragment>
    })}
    {sel(pos.nilai, pos.rp_ha, pos.rp_kg, ' kolom-total')}
    <td className="angka-anggaran kolom-total">{pos.persen_pendapatan == null ? '—' : `${angka(pos.persen_pendapatan)}%`}</td>
  </>
}

function ItemPresentasi(k: Konteks & { pos: string; filter: string; unit: string[]; lebar: number }) {
  const { data } = useData<Tahunan>(
    `/laporan/anggaran-tahunan?tahun=${k.tahun}&filter=${encodeURIComponent(k.filter)}&rinci=${k.pos}`, k)
  const item = data?.rinci?.item
  if (!item) return <tr><td colSpan={k.lebar}>Memuat item biaya…</td></tr>
  if (!item.length) return <tr><td colSpan={k.lebar} className="sub-dasbor">Belum ada item biaya pada pos ini.</td></tr>

  return <>{item.map(it => {
    const peta = new Map(it.unit.map(u => [u.unit, u.nilai]))

    return <tr key={`${it.pusat_biaya}|${it.kelompok}`} className="baris-item">
      <td className="kolom-pos anak-anggaran">{it.pusat_biaya} › {it.kelompok}</td>
      {k.unit.map(u => <Fragment key={u}>{sel(peta.get(u), undefined, undefined)}</Fragment>)}
      {sel(it.nilai, undefined, undefined, ' kolom-total')}
      <td className="angka-anggaran kolom-total">—</td>
    </tr>
  })}</>
}
