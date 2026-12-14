import { Fragment, useState } from 'react'
import { angka, bulan, Statistik, TautanHargaTbs, type Angka, type Konteks as UnitKonteks, type Unit } from './anggaranBersama'
import { StatusData, Tabel, useData, type Konteks, type Referensi } from './DataDasar'
import { formatTon } from './format'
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

// S2-02: `kebun_tanpa_harga` menandai bahwa pendapatan dan laba gabungan belum dapat dihitung.
type Dasbor = { label_versi?: string; keterangan?: string; versi: VersiLaporan | null; unit: Unit[]; total: Unit; kebun_tanpa_harga?: string[]; meta?: MetaLaporan }
type Konsolidasi = { versi: VersiLaporan | null; baris: { kode: string; nama: string; total: Angka; bulan: Angka[] }[] }
type Komposisi = { total?: Angka; pusat_biaya: { kode: string; nama: string; total: Angka }[] }

// S2-03: satu aturan desimal untuk tonase (format.ts), dipakai kartu dan tabel.
function ton(kg?: Angka, satuan = true) {
  if (kg == null) return angka(kg)

  return `${formatTon(Number(kg))}${satuan ? ' ton' : ''}`
}

function rupiahRingkas(nilai?: Angka) {
  const utuh = angka(nilai, true)
  const nominal = Number(nilai)
  if (Math.abs(nominal) < 1e6 || nilai == null) return utuh
  const miliar = Math.abs(nominal) >= 1e9
  return <span title={utuh}>Rp {angka(Number((nominal / (miliar ? 1e9 : 1e6)).toFixed(miliar ? 2 : 1)))} {miliar ? 'M' : 'jt'}</span>
}

// API-60/64, FR-LAP-01/05, BR-HO-01: kartu hanya memakai angka API.
export function PanelDasbor(k: Konteks) {
  const sumber = useData<Dasbor>(`/laporan/dasbor?tahun=${k.tahun}`, k)
  const data = sumber.data
  const unit = data?.unit ?? []
  const berproduksi = unit.filter(u => Number(u.kg) > 0)
  const berbiaya = unit.filter(u => Number(u.biaya) > 0)
  const siap = unit.filter(u => u.status_siap === 'siap').length
  // S2-02, BR-PND-01: tanpa harga TBS, pendapatan dan laba tidak dihitung — bukan Rp 0.
  const tanpaHarga = data?.kebun_tanpa_harga ?? []
  const biayaMaks = Math.max(1, ...berbiaya.map(u => Number(u.biaya)))
  const kp = berbiaya.find(u => u.unit_kode === 'KP')
  const komposisi = useData<Komposisi>(kp && data?.versi
    ? `/versi/${encodeURIComponent(data.versi.id)}/unit/${encodeURIComponent(kp.id)}/pohon?bulan=1` : null, k)
  return <div className="tumpuk-data laporan dasbor">
    <StatusData {...sumber} />
    {data && <>
      <SumberLaporan meta={data.meta} />
      <div className="catatan-data">{data.versi ? <>RKAP {k.tahun} · {data.versi.kode} · <b>{data.label_versi ?? labelStatusVersi(data.versi.status ?? 'disahkan')}</b>. {unit.length > 0 && <>{siap} dari {unit.length} unit/proyek dalam cakupan berstatus siap.</>}</> : data.keterangan ?? 'Belum ada RKAP Berlaku untuk tahun ini.'}</div>
      {!!data.versi && data.total && <>
        {/* FR-LAP-01 (K-35): urutan kartu Produksi, Pendapatan, OPEX, COP kebun, Laba (EBITDA), CAPEX. */}
        <Statistik data={[
          ['Produksi TBS', ton(data.total.kg),
            berproduksi.length ? `${berproduksi.map(u => `${u.unit_kode} ${ton(u.kg, false)}`).join(' · ')} ton` : ''],
          ['Pendapatan', tanpaHarga.length ? 'Belum dihitung' : rupiahRingkas(data.total.pendapatan),
            tanpaHarga.length ? `Harga TBS belum ditetapkan: ${tanpaHarga.join(', ')}`
              : berproduksi.map(u => `${u.unit_kode} ${angka(u.rp_kg, true)}/kg`).join(' · ')],
          // S2-04, BR-STR-01: keterangan menyebut komponen OPEX seperti mockup #/dasbor, lalu unit penyumbangnya.
          ['Biaya operasional (OPEX)', rupiahRingkas(data.total.opex),
            `Biaya produksi kebun A1–A6 + ternak (T) + HO (B1–B3)${berbiaya.length ? ` · ${berbiaya.map(u => u.unit_kode).join(' · ')}` : ''}`],
          ['COP kebun', data.total.cop_kebun == null ? angka(null) : `${angka(data.total.cop_kebun, true)}/kg`,
            data.total.hpp_lapangan == null ? 'A1–A6 ÷ kg TBS' : `A1–A6 ÷ kg TBS · HPP lapangan ${angka(data.total.hpp_lapangan, true)}/kg`],
          ['Laba (EBITDA)', tanpaHarga.length ? 'Belum dihitung'
            : <span className={Number(data.total.ebitda) < 0 ? 'angka-buruk' : ''}>{rupiahRingkas(data.total.ebitda)}</span>,
            tanpaHarga.length ? 'Menunggu harga TBS; tanpa harga, laba tidak dapat dihitung'
              : 'Pendapatan − OPEX di luar bunga; CAPEX tidak masuk laba rugi'],
          ['CAPEX', rupiahRingkas(data.total.capex), 'Pemel. TBM, bibitan, tanam ulang, investasi non-tanaman'],
        ]} />
        {/* S2-10, FR-DAT-09: jalan pintas ke penetapan harga TBS kebun yang belum punya harga. */}
        <TautanHargaTbs kebun={tanpaHarga} peran={k.sesi.peran} />
        {Number(data.total.belum_terpetakan) > 0 && <p className="catatan-data">
          {rupiahRingkas(data.total.belum_terpetakan)} biaya berada di kelompok kegiatan yang belum punya pos anggaran
          dan tidak masuk OPEX maupun CAPEX (BR-STR-01).</p>}
        <div className="grid-data panel-dasbor">
          <section className="kartu anggaran">
            <h3>Status penyusunan per unit</h3><p className="sub-dasbor">Unit harus berstatus <b>Siap</b> sebelum RKAP konsolidasi dapat diajukan.</p>
            <Tabel nama="Status penyusunan" kolom={['Kebun', 'Unit / proyek', 'Status', 'Kelengkapan', 'Biaya']} anak={unit.map(u => <tr key={u.id ?? u.unit_kode}>
              <td>{u.kebun_kode}</td><th scope="row"><a href={`#/unit/${encodeURIComponent(u.unit_kode)}`}>{u.nama ?? u.unit_kode}</a>{u.nama && u.nama !== u.unit_kode && <small className="sub-dasbor"> {u.unit_kode}</small>}{u.jenis === 'proyek' && <> <span className="status-anggaran">Proyek</span></>}</th>
              <td><span className={`status-anggaran ${u.status_siap === 'siap' ? 'status-siap' : u.status_siap === 'belum' ? 'status-belum' : ''}`}>{u.status_siap === 'siap' ? 'Siap' : u.status_siap === 'draf' ? 'Draf' : 'Belum mulai'}</span></td>
              <td>{u.kelengkapan != null ? <Progres nilai={u.kelengkapan} label={`Kelengkapan ${u.unit_kode}`} /> : u.status_siap === 'siap' ? 'Lengkap' : '—'}</td>
              <td className="angka-anggaran">{rupiahRingkas(u.biaya)}</td>
            </tr>)} />
          </section>
          <section className="kartu">
            <h3>Biaya per unit</h3><p className="sub-dasbor">Hanya unit dengan biaya dalam cakupan Anda.</p>
            {!berbiaya.length && <p>Belum ada biaya.</p>}
            <div className="daftar-bilah">{berbiaya.map(u => <div key={u.id ?? u.unit_kode}>
              <span>{u.nama ?? u.unit_kode}</span><progress aria-label={`Biaya ${u.unit_kode}`} value={Number(u.biaya)} max={biayaMaks} />
              <span>{rupiahRingkas(u.biaya)}</span>
            </div>)}</div>
            {kp && <>
              <h3 className="judul-komposisi">Komposisi biaya KP</h3>
              <StatusData {...komposisi} />
              {Number(komposisi.data?.total) > 0 && <div className="daftar-bilah">{komposisi.data?.pusat_biaya.filter(p => Number(p.total) > 0).map(p => {
                const bagian = Number(p.total) / Number(komposisi.data?.total) * 100
                return <div key={p.kode}>
                  <span>{p.nama}</span><progress aria-label={p.nama} value={bagian} max={100} />
                  <span>{angka(Number(bagian.toFixed(1)))}%</span>
                </div>
              })}</div>}
            </>}
          </section>
        </div>
        <PanelKonsolidasi {...k} />
      </>}
    </>}
  </div>
}

export function Progres({ nilai, buruk = false, label = 'Capaian' }: { nilai?: Angka; buruk?: boolean; label?: string }) {
  return <div className={`progres-laporan${buruk ? ' angka-buruk' : ''}`}>
    {nilai != null && <progress aria-label={label} value={Math.min(100, Math.max(0, Number(nilai)))} max={100} />}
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

// SRS-31, MCP-04: `ditransfer` adalah transfer HO ke kebun pada bulan periode PDO.
type NilaiSerapan = { anggaran: Angka; pengajuan: Angka; ditransfer?: Angka; belum_ditransfer?: Angka; realisasi: Angka }
type TotalSerapan = NilaiSerapan & { anggaran_setahun?: Angka; serapan?: Angka; melampaui?: number }
type Serapan = {
  versi: VersiLaporan | null; bulan_sd: number; meta?: MetaLaporan; total?: TotalSerapan
  kartu?: { nilai: Angka; pengajuan: Angka; persen_pengajuan: Angka; belum_ditransfer: Angka; tersedia: boolean }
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
      {/* SRS-31: kartu Ditransfer s.d. <bulan> — nilai, % dari pengajuan, belum ditransfer. */}
      {data.kartu && !data.kartu.tersedia && <div className="catatan-data">
        Angka <b>Ditransfer</b> belum dikirim aplikasi PDO (field <code>ditransfer</code> pada
        <code> budget_usage</code>); kolom dan kartu menampilkan “—”.</div>}
      {(data.total || data.kartu) && <Statistik data={[
        [`Pagu s.d. ${bulan[batas-1]}`, angka(data.total?.anggaran, true)],
        ['Pengajuan PDO', angka(data.total?.pengajuan ?? data.kartu?.pengajuan, true)],
        [`Ditransfer s.d. ${bulan[batas-1]}`, angka(data.kartu?.nilai, true),
          data.kartu?.tersedia
            ? `${angka(data.kartu.persen_pengajuan)}% dari pengajuan${data.kartu.belum_ditransfer == null ? '' : ` · belum ${angka(data.kartu.belum_ditransfer, true)}`}`
            : 'sumber PDO belum mengirim angka ini'],
        ['Realisasi', angka(data.total?.realisasi, true)],
        ['Sub-kategori melampaui', angka(data.total?.melampaui ?? data.baris.filter(r => r.status?.startsWith('melampaui')).length)],
      ]}/>}
      <section className="kartu"><h2>Per sub-kategori PDO</h2><p>Serapan dihitung dari realisasi ÷ pagu kumulatif.</p>
        {/* FR-LAP-02: urutan kolom Anggaran setahun → Pagu s.d. → Pengajuan → Ditransfer → Realisasi. */}
        <Tabel nama="Serapan per sub-kategori" kolom={['Sub-kategori PDO', 'Anggaran setahun', `Pagu s.d. ${bulan[batas-1]}`, 'Pengajuan', 'Ditransfer', 'Realisasi', 'Serapan', 'Status']} anak={
          data.baris.length === 0 ? <tr><td colSpan={8}>Belum ada data serapan.</td></tr> :
            data.baris.map(r => <tr key={`${r.unit_kode}:${r.subcategory_id}`}>
              <th scope="row"><details><summary>{r.subcategory_name || r.subcategory_id}</summary>
                <Tabel nama={`Rincian bulanan ${r.subcategory_name || r.subcategory_id}`} kolom={['Bulan','Anggaran','Pengajuan','Ditransfer','Realisasi']} anak={r.bulan.map((b,i) =>
                  <tr key={i}><th scope="row">{bulan[i]}</th><Nominal nilai={b.anggaran}/><Nominal nilai={b.pengajuan}/>
                    <td className="angka-anggaran">{angka(b.ditransfer, true)}{b.belum_ditransfer != null && <small className="sub-dasbor"> belum {angka(b.belum_ditransfer, true)}</small>}</td>
                    <Nominal nilai={b.realisasi}/></tr>)} />
              </details></th>
              <Nominal nilai={r.total.anggaran_setahun}/><Nominal nilai={r.total.anggaran}/><Nominal nilai={r.total.pengajuan}/>
              <td className="angka-anggaran">{angka(r.total.ditransfer, true)}
                {r.total.belum_ditransfer != null && <small className="sub-dasbor"> belum {angka(r.total.belum_ditransfer, true)}</small>}</td>
              <Nominal nilai={r.total.realisasi}/>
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
