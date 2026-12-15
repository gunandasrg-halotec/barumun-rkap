import { useCallback, useEffect, useState } from 'react'
import { api, GalatApi, type Sesi } from './api'
import { PemetaanSubkategori } from './PemetaanSubkategori'

// FR-IMP-05, FR-PDO-06 — pemetaan sub-kategori PDO pada versi draf, per kebun dan per pusat biaya
// (TM, TBM, dst). Impor tidak memeriksa pemetaan; layar ini melengkapinya sebelum pengajuan.
type Sub = { id: string; name: string; kategori_id: string; kategori_nama: string }
type Baris = { id: string; unit_kode: string; kelompok: string; uraian: string; subkategori_ref: string | null; subkategori_nama: string | null; kategori_nama: string | null }
type Pusat = { pusat_biaya_kode: string; pusat_biaya: string; jumlah: number; belum: number; baris: Baris[] }
type Layar = { versi: { id: string; kode: string; status: string }; kebun: string | null; kebun_daftar: string[]; subkategori: Sub[]; pusat_biaya: Pusat[] }

export const PERAN_PEMETAAN = ['MANAJER_KEUANGAN', 'STAFF_KEUANGAN']

type Props = { tahun: string; kodeUnit?: string; sesi: Sesi; kedaluwarsa: () => void }

export function PanelPemetaan(p: Props) {
  const [tab, setTab] = useState<'draf' | 'berlaku'>('draf')
  if (!PERAN_PEMETAAN.includes(p.sesi.peran)) return <section className="kartu"><p>Menu ini hanya untuk Manajer Keuangan dan Staff Keuangan.</p></section>
  return <>
    <nav className="tab-anggaran" aria-label="Jenis pemetaan">
      <a href="#/pemetaan" aria-current={tab === 'draf' ? 'page' : undefined} onClick={e => { e.preventDefault(); setTab('draf') }}>Draft RKAP (per kebun)</a>
      <a href="#/pemetaan" aria-current={tab === 'berlaku' ? 'page' : undefined} onClick={e => { e.preventDefault(); setTab('berlaku') }}>Versi Berlaku (pindahkan)</a>
    </nav>
    {tab === 'draf' ? <PemetaanDraf {...p} />
      : p.sesi.peran === 'MANAJER_KEUANGAN' ? <PemetaanSubkategori {...p} />
        : <section className="kartu"><p>Memindahkan sub-kategori pada versi Berlaku hanya untuk Manajer Keuangan.</p></section>}
  </>
}

function PemetaanDraf({ tahun, kodeUnit, sesi, kedaluwarsa }: Props) {
  const [kebun, setKebun] = useState(kodeUnit ?? '')
  const [layar, setLayar] = useState<Layar | null>(null)
  const [galat, setGalat] = useState(''), [pesan, setPesan] = useState('')
  const [pilih, setPilih] = useState<Record<string, boolean>>({})
  const [tujuan, setTujuan] = useState<Record<string, string>>({})
  // Nama sub-kategori bisa kembar di kategori berbeda: pilih kategori dulu, baru sub-kategorinya.
  const [kategoriPilih, setKategoriPilih] = useState<Record<string, string>>({})
  // Filter global berlaku untuk semua pusat biaya; filter per pusat biaya menimpanya hanya untuk satu kelompok.
  const [hanyaBelum, setHanyaBelum] = useState(true)
  const [hanyaBelumPer, setHanyaBelumPer] = useState<Record<string, boolean>>({})
  const [sibuk, setSibuk] = useState(false)
  const [muatUlang, setMuatUlang] = useState(0)

  const tangani = useCallback((e: unknown) => {
    if (e instanceof GalatApi && e.status === 401) kedaluwarsa()
    else setGalat(e instanceof Error ? e.message : 'Gagal memuat pemetaan.')
  }, [kedaluwarsa])

  useEffect(() => {
    const ctl = new AbortController()
    api<Layar>(`/pemetaan/draf?tahun=${tahun}${kebun ? `&kebun=${encodeURIComponent(kebun)}` : ''}`, { token: sesi.token, signal: ctl.signal })
      .then(h => { setGalat(''); setLayar(h); setPilih({}) })
      .catch(e => { if (!ctl.signal.aborted) { setLayar(null); tangani(e) } })
    return () => ctl.abort()
  }, [tahun, kebun, sesi.token, tangani, muatUlang])

  async function terapkan(kode: string) {
    const ids = Object.keys(pilih).filter(id => pilih[id])
    setSibuk(true); setGalat(''); setPesan('')
    try {
      await api('/pemetaan/draf', { metode: 'PUT', token: sesi.token, data: { baris: ids, subkategori_ref: tujuan[kode] } })
      setPesan(`${ids.length} baris dipetakan.`); setMuatUlang(v => v + 1)
    } catch (e) { tangani(e) } finally { setSibuk(false) }
  }

  const kategori = [...new Map((layar?.subkategori ?? []).map(x => [x.kategori_id, x.kategori_nama])).entries()]
    .sort((a, b) => a[1].localeCompare(b[1]))

  return <>
    <section className="kartu">
      <h2>Pemetaan Sub-kategori PDO — Draft {tahun}</h2>
      <p>Pemetaan dilakukan per kebun dan dikelompokkan per pusat biaya. Pilih baris, pilih sub-kategori PDO, lalu terapkan.
        Baris yang masih kosong menahan pengajuan RKAP.</p>
      <div className="filter-bar-pemetaan">
        {layar && <label className="pilih-kebun">Kebun <select value={layar.kebun ?? ''} onChange={e => setKebun(e.target.value)}>
          {layar.kebun_daftar.map(k => <option key={k} value={k}>{k}</option>)}</select></label>}
        <label className="filter-pemetaan"><input type="checkbox" checked={hanyaBelum}
          onChange={e => { setHanyaBelum(e.target.checked); setHanyaBelumPer({}) }} /> Tampilkan hanya item yang belum dipetakan <small>(semua kategori)</small></label>
      </div>
      {galat ? <p role="alert">{galat}</p> : null}
      <p role="status">{pesan}</p>
    </section>
    {!layar && !galat ? <section className="kartu"><p role="status">Memuat…</p></section> : null}
    {layar?.pusat_biaya.map(pb => {
      const kode = pb.pusat_biaya_kode
      const hanyaBelumIni = hanyaBelumPer[kode] ?? hanyaBelum
      const tampil = pb.baris.filter(b => !hanyaBelumIni || !b.subkategori_ref)
      const terpilih = pb.baris.filter(b => pilih[b.id]).length
      return <section className="kartu" key={kode}>
        <div className="kepala-pemetaan">
          <h3>{pb.pusat_biaya_kode} — {pb.pusat_biaya} <small>({pb.belum} dari {pb.jumlah} baris belum dipetakan)</small></h3>
          <label className="filter-pemetaan"><input type="checkbox" checked={hanyaBelumIni}
            onChange={e => setHanyaBelumPer(s => ({ ...s, [kode]: e.target.checked }))} /> Tampilkan hanya item yang belum dipetakan</label>
        </div>
        {tampil.length === 0 ? <p>{hanyaBelumIni ? 'Semua baris sudah dipetakan.' : 'Tidak ada baris.'}</p> : <>
          <div className="bar-data">
            <button type="button" className="tombol-data" onClick={() => setPilih(s => ({ ...s, ...Object.fromEntries(tampil.map(b => [b.id, true])) }))}>Pilih semua yang tampil</button>
            <select aria-label={`Kategori PDO untuk ${kode}`} value={kategoriPilih[kode] ?? ''}
              onChange={e => { setKategoriPilih(s => ({ ...s, [kode]: e.target.value })); setTujuan(s => ({ ...s, [kode]: '' })) }}>
              <option value="">Pilih kategori PDO…</option>
              {kategori.map(([id, nama]) => <option key={id} value={id}>{nama}</option>)}
            </select>
            {kategoriPilih[kode] ? <select aria-label={`Sub-kategori untuk ${kode}`} value={tujuan[kode] ?? ''} onChange={e => setTujuan(s => ({ ...s, [kode]: e.target.value }))}>
              <option value="">Pilih sub-kategori PDO…</option>
              {layar.subkategori.filter(x => x.kategori_id === kategoriPilih[kode]).map(x => <option key={x.id} value={x.id}>{x.name}</option>)}
            </select> : null}
            <button type="button" className="tombol-data" disabled={sibuk || !terpilih || !tujuan[kode]} onClick={() => void terapkan(kode)}>
              Terapkan ke {terpilih} baris</button>
          </div>
          <div className="tabel-data tabel-pemetaan"><table><thead><tr><th /><th>Unit</th><th>Kelompok</th><th>Uraian</th><th>Kategori PDO</th><th>Sub-kategori PDO</th></tr></thead><tbody>
            {tampil.map(b => <tr key={b.id}>
              <td><input type="checkbox" aria-label={`Pilih ${b.uraian}`} checked={!!pilih[b.id]} onChange={e => setPilih(s => ({ ...s, [b.id]: e.target.checked }))} /></td>
              <td>{b.unit_kode}</td><td>{b.kelompok}</td><td>{b.uraian}</td><td>{b.kategori_nama ?? '—'}</td><td>{b.subkategori_nama ?? '—'}</td></tr>)}
          </tbody></table></div></>}
      </section>
    })}
  </>
}
