import { Fragment, useState } from 'react'
import { angka, bulan, Statistik, type Angka, type Konteks as UnitKonteks, type Unit } from './anggaranBersama'
import { StatusData, Tabel, useData, type Konteks, type Referensi } from './DataDasar'
import { labelStatusVersi } from './Persetujuan'

export type VersiLaporan = { id: string; kode: string; status?: string }
export type MetaLaporan = {
  sumber_basi?: { server: string; terakhir_sukses_pada: string }[]
  sumber_tidak_tersedia?: string[]
}
const formatTanggal = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' })

// NFR-10: nilai kosong dan data terakhir yang diketahui punya makna berbeda.
export function SumberLaporan({ meta }: { meta?: MetaLaporan }) {
  const basi = meta?.sumber_basi ?? []
  const kosong = meta?.sumber_tidak_tersedia ?? []
  if (!basi.length && !kosong.length) return null
  return <div className="catatan-data" role="status">
    {basi.map((s, i) => <p key={`${s.server}:${i}`}>Sumber {s.server} tidak tersedia. Data per {formatTanggal.format(new Date(s.terakhir_sukses_pada))}.</p>)}
    {!!kosong.length && <p>Belum ada data realisasi dari {kosong.join(', ')}.</p>}
  </div>
}

export function Nominal({ nilai, uang = true }: { nilai?: Angka; uang?: boolean }) {
  return <td className="angka-anggaran">{angka(nilai, uang)}</td>
}

export function PilihBulan({ nilai, atur }: { nilai: number; atur: (bulan: number) => void }) {
  return <label className="kontrol">Realisasi s.d.
    <select value={nilai} onChange={e => atur(Number(e.target.value))} aria-label="Realisasi sampai bulan">
      {bulan.map((b, i) => <option key={b} value={i+1}>{b}</option>)}
    </select>
  </label>
}

export function bulanAwal(tahun: string) {
  const kini = new Date()
  return Number(tahun) === kini.getFullYear() ? kini.getMonth() + 1 : 12
}

type Dasbor = { versi: VersiLaporan | null; unit: (Unit & { kelengkapan?: Angka })[]; total: Unit; meta?: MetaLaporan }
type Konsolidasi = { versi: VersiLaporan | null; baris: { kode: string; nama: string; total: Angka; bulan: Angka[] }[] }

// API-60/64, FR-LAP-01/05, BR-HO-01: kartu hanya memakai angka API.
export function PanelDasbor(k: Konteks) {
  const sumber = useData<Dasbor>(`/laporan/dasbor?tahun=${k.tahun}`, k)
  const data = sumber.data
  const unit = data?.unit ?? []
  const biayaMaks = Math.max(1, ...unit.map(u => Number(u.biaya ?? 0)))
  return <div className="tumpuk-data laporan">
    <StatusData {...sumber} />
    {data && <>
      <SumberLaporan meta={data.meta} />
      <div className="catatan-data">{data.versi ? <>RKAP {k.tahun} · {data.versi.kode} · <b>{labelStatusVersi(data.versi.status ?? 'disahkan')}</b>.</> : 'Belum ada versi RKAP untuk tahun ini.'}</div>
      {!!data.versi && data.total && <>
        <Statistik data={[
          ['Produksi TBS', angka(data.total.kg), 'kg'],
          ['Pendapatan TBS', angka(data.total.pendapatan, true)],
          ['Total biaya', angka(data.total.biaya, true)],
          ['HPP', angka(data.total.hpp, true), 'per kg'],
          ['Profit / Loss', <span className={Number(data.total.profit_loss) < 0 ? 'angka-buruk' : ''}>{angka(data.total.profit_loss, true)}</span>, 'Pendapatan − total biaya'],
        ]} />
        <div className="grid-data panel-dasbor">
          <section className="kartu anggaran">
            <h2>Status penyusunan per unit</h2><p>Unit harus siap sebelum RKAP konsolidasi dapat diajukan.</p>
            <Tabel nama="Status penyusunan" kolom={['Kebun', 'Unit / proyek', 'Status', 'Kelengkapan', 'Biaya']} anak={unit.map(u => <tr key={u.id ?? u.unit_kode}>
              <td>{u.kebun_kode}</td><th scope="row"><a href={`#/unit/${encodeURIComponent(u.unit_kode)}`}>{u.nama ?? u.unit_kode}</a>{u.jenis === 'proyek' && <small> · Proyek</small>}</th>
              <td><span className="status-anggaran">{u.status_siap === 'siap' ? 'Siap' : u.status_siap === 'draf' ? 'Draf' : 'Belum diisi'}</span></td>
              <td>{u.kelengkapan != null ? <Progres nilai={u.kelengkapan} /> : u.status_siap === 'siap' ? 'Lengkap' : '—'}</td>
              <Nominal nilai={u.biaya} />
            </tr>)} />
          </section>
          <section className="kartu">
            <h2>Biaya per unit</h2><p>Anggaran dalam cakupan Anda.</p>
            <div className="daftar-bilah">{unit.map(u => <div key={u.id ?? u.unit_kode}>
              <b>{u.nama ?? u.unit_kode}</b><progress aria-label={`Biaya ${u.unit_kode}`} value={Math.max(0, Number(u.biaya ?? 0))} max={biayaMaks} />
              <span>{angka(u.biaya, true)}</span>
            </div>)}</div>
          </section>
        </div>
        <PanelKonsolidasi {...k} />
      </>}
    </>}
  </div>
}

export function Progres({ nilai, buruk = false }: { nilai?: Angka; buruk?: boolean }) {
  return <div className={`progres-laporan${buruk ? ' angka-buruk' : ''}`}>
    {nilai != null && <progress aria-label="Capaian" value={Math.min(100, Math.max(0, Number(nilai)))} max={100} />}
    <span>{nilai == null ? '—' : `${angka(nilai)}%`}</span>
  </div>
}

function PanelKonsolidasi(k: Konteks) {
  const [tingkat, setTingkat] = useState('pusat')
  const sumber = useData<Konsolidasi>(`/laporan/konsolidasi?tahun=${k.tahun}&tingkat=${tingkat}`, k)
  return <section className="kartu">
    <div className="bar-data"><h2>Konsolidasi biaya</h2>
      <label className="kontrol">Tingkat <select aria-label="Tingkat konsolidasi" value={tingkat} onChange={e => setTingkat(e.target.value)}>
        <option value="pusat">Pusat biaya</option><option value="kategori">Kategori PDO</option><option value="subkategori">Sub-kategori PDO</option>
      </select></label>
    </div>
    <StatusData {...sumber}/>
    {sumber.data && (sumber.data.baris.length ? <Tabel nama="Konsolidasi biaya" kolom={['Uraian', ...bulan, 'Total setahun']} anak={sumber.data.baris.map(b =>
      <tr key={b.kode}><th scope="row">{b.nama}</th>{bulan.map((m, i) => <Nominal key={m} nilai={b.bulan[i]} />)}<Nominal nilai={b.total} /></tr>
    )} /> : <p>Belum ada biaya untuk tingkat ini.</p>)}
  </section>
}

type NilaiSerapan = { anggaran: Angka; pengajuan: Angka; realisasi: Angka }
type TotalSerapan = NilaiSerapan & { anggaran_setahun?: Angka; serapan?: Angka; melampaui?: number }
type Serapan = {
  versi: VersiLaporan | null; bulan_sd: number; meta?: MetaLaporan; total?: TotalSerapan
  baris: { unit_kode: string; subcategory_id: string; subcategory_name: string | null; bulan: NilaiSerapan[]; total: TotalSerapan; status?: string }[]
}
const statusSerapan: Record<string, string> = { dalam: 'Dalam pagu', dalam_pagu: 'Dalam pagu', melampaui: 'Melampaui pagu', melampaui_bulan: 'Melampaui pagu s.d. bulan', melampaui_setahun: 'Lewat anggaran setahun', di_luar: 'Di luar RKAP', luar_rkap: 'Di luar RKAP', di_luar_rkap: 'Di luar RKAP' }

// API-61, SRS-31, FR-LAP-02: tabel kumulatif; rincian bulanan tetap tersedia.
export function PanelSerapan(k: Konteks & { kodeUnit?: string }) {
  const [pilihan, setPilihan] = useState(k.kodeUnit ?? '')
  const [batas, setBatas] = useState(bulanAwal(k.tahun))
  const refs = useData<Referensi>('/referensi/unit', k)
  const unit = refs.data?.unit.filter(u => u.is_active !== false) ?? []
  const kode = unit.some(u => u.code === pilihan) ? pilihan : unit[0]?.code
  const sumber = useData<Serapan>(kode ? `/laporan/serapan?tahun=${k.tahun}&unit=${encodeURIComponent(kode)}&bulan_sd=${batas}` : null, k)
  const data = sumber.data
  return <div className="tumpuk-data laporan">
    <div className="catatan-data">Anggaran dari RKAP versi Berlaku. Pengajuan bulanan dan Tambahan serta realisasi dibaca dari PDO.</div>
    <div className="kartu bar-data">
      <nav className="tab-data" aria-label="Unit serapan">
        {unit.map(u => <button type="button" key={u.id} aria-pressed={kode === u.code} onClick={() => setPilihan(u.code)}>{u.code}</button>)}
      </nav>
      <PilihBulan nilai={batas} atur={setBatas}/>
      <StatusData {...refs}/>
      {refs.data && !unit.length && <p>Tidak ada unit dalam cakupan.</p>}
    </div>
    <StatusData {...sumber}/>
    {data && <>
      <SumberLaporan meta={data.meta}/>
      {!data.versi && <div className="catatan-data">Belum ada RKAP Berlaku untuk tahun ini.</div>}
      {data.total && <Statistik data={[
        [`Pagu s.d. ${bulan[batas-1]}`, angka(data.total.anggaran, true)],
        ['Pengajuan PDO', angka(data.total.pengajuan, true)],
        ['Realisasi', angka(data.total.realisasi, true)],
        ['Sub-kategori melampaui', angka(data.total.melampaui)],
      ]}/>}
      <section className="kartu"><h2>Per sub-kategori PDO</h2><p>Serapan dihitung dari realisasi ÷ pagu kumulatif.</p>
        <Tabel nama="Serapan per sub-kategori" kolom={['Sub-kategori PDO', 'Anggaran setahun', `Pagu s.d. ${bulan[batas-1]}`, 'Pengajuan', 'Realisasi', 'Serapan', 'Status']} anak={
          data.baris.length === 0 ? <tr><td colSpan={7}>Belum ada data serapan.</td></tr> :
            data.baris.map(r => <tr key={`${r.unit_kode}:${r.subcategory_id}`}>
              <th scope="row"><details><summary>{r.subcategory_name || r.subcategory_id}</summary>
                <Tabel nama={`Rincian bulanan ${r.subcategory_name || r.subcategory_id}`} kolom={['Bulan','Anggaran','Pengajuan','Realisasi']} anak={r.bulan.map((b,i) =>
                  <tr key={i}><th scope="row">{bulan[i]}</th><Nominal nilai={b.anggaran}/><Nominal nilai={b.pengajuan}/><Nominal nilai={b.realisasi}/></tr>)} />
              </details></th>
              <Nominal nilai={r.total.anggaran_setahun}/><Nominal nilai={r.total.anggaran}/><Nominal nilai={r.total.pengajuan}/><Nominal nilai={r.total.realisasi}/>
              <td><Progres nilai={r.total.serapan} buruk={Number(r.total.serapan) > 100}/></td>
              <td>{r.status ? statusSerapan[r.status] ?? r.status : '—'}</td>
            </tr>)
        }/>
      </section>
    </>}
  </div>
}

type UkuranProduksi = { kg?: Angka; tandan?: Angka; bjr?: Angka; hari_panen?: Angka; harga_tbs?: Angka }
type LaporanProduksi = { versi: VersiLaporan | null; bulan: { bulan: number; anggaran: UkuranProduksi | null; realisasi: UkuranProduksi | null }[]; meta?: MetaLaporan }

// API-62, FR-LAP-03: rencana Berlaku dibandingkan data PKS, terpisah dari editor draf.
export function ProduksiVsRealisasi(k: UnitKonteks) {
  const sumber = useData<LaporanProduksi>(`/laporan/produksi?tahun=${k.tahun}&unit=${encodeURIComponent(k.unit.unit_kode)}`, {
    sesi: { token: k.token }, kedaluwarsa: k.kedaluwarsa,
  })
  const data = sumber.data
  return <section className="kartu laporan">
    <h2>Produksi RKAP vs realisasi</h2><p>Anggaran versi Berlaku dibandingkan berat netto PKS dari Aplikasi Panen.</p>
    <StatusData {...sumber}/>
    {data && <>
      <SumberLaporan meta={data.meta}/>
      {!data.versi && <p>Belum ada RKAP Berlaku untuk tahun ini.</p>}
      {!!data.bulan?.length && <Tabel nama="Produksi RKAP vs realisasi" kolom={['Bulan', 'Kg RKAP', 'Kg realisasi', 'Janjang RKAP', 'Janjang realisasi', 'BJR RKAP', 'BJR realisasi', 'Hari panen RKAP', 'Hari panen realisasi', 'Harga TBS realisasi']} anak={data.bulan.map(b =>
        <tr key={b.bulan}><th scope="row">{bulan[b.bulan-1]}</th>{(['kg','tandan','bjr','hari_panen'] as const).map(kolom =>
          <Fragment key={kolom}><Nominal nilai={b.anggaran?.[kolom]} uang={false}/><Nominal nilai={b.realisasi?.[kolom]} uang={false}/></Fragment>)}
          <Nominal nilai={b.realisasi?.harga_tbs}/></tr>)}/>}
    </>}
  </section>
}
