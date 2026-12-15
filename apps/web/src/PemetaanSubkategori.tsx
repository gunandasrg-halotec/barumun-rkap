import { useCallback, useEffect, useState } from 'react'
import { api, GalatApi, type Sesi } from './api'
import { formatRupiah } from './format'

// FR-PDO-06, BR-PGU-05, SRS-38, K-39 — menyambungkan sub-kategori PDO ke anggaran
// pada versi Berlaku. Memindahkan pagu, tidak pernah menciptakannya.
type Subkategori = { id: string; name: string; category: { id: string; name: string } }
type Baris = {
  id: string; pusat_biaya: string; kelompok: string; uraian: string
  subkategori_ref: string | null; subkategori_nama: string | null; kategori_nama: string | null; setahun: number
}
type Layar = {
  versi: { id: string; kode: string; disahkan_pada: string }
  unit: { id: string; unit_ref: string; unit_kode: string }
  belum_dianggarkan: Subkategori[]
  baris: Baris[]
}
type Sisi = { subkategori_ref: string | null; subkategori_nama: string | null; setahun_sebelum: number; setahun_sesudah: number }
type Dampak = { baris: { id: string; uraian: string; setahun: number }; asal: Sisi; tujuan: Sisi }

const MIN_ALASAN = 10

export function PemetaanSubkategori(
  { tahun, kodeUnit, sesi, kedaluwarsa }:
  { tahun: string; kodeUnit?: string; sesi: Sesi; kedaluwarsa: () => void },
) {
  const [layar, setLayar] = useState<Layar | null>(null)
  const [tujuan, setTujuan] = useState('')
  const [kategori, setKategori] = useState('')
  const [barisId, setBarisId] = useState('')
  const [dampak, setDampak] = useState<Dampak | null>(null)
  const [alasan, setAlasan] = useState('')
  const [pesan, setPesan] = useState(''), [galat, setGalat] = useState('')
  const [sibuk, setSibuk] = useState(false)
  const [versi, refresh] = useState(0)
  const unit = kodeUnit ?? ''

  const tangani = useCallback((e: unknown) => {
    if (e instanceof GalatApi && e.status === 401) kedaluwarsa()
    else setGalat(e instanceof Error ? e.message : 'Gagal memuat pemetaan.')
  }, [kedaluwarsa])

  useEffect(() => {
    if (!unit) return
    const ctl = new AbortController()
    api<Layar>(`/pemetaan?tahun=${tahun}&unit=${encodeURIComponent(unit)}`, { token: sesi.token, signal: ctl.signal })
      .then(hasil => { setGalat(''); setLayar(hasil) })
      .catch(e => { if (!ctl.signal.aborted) tangani(e) })
    return () => ctl.abort()
  }, [tahun, unit, sesi.token, tangani, versi])

  // Dampak dihitung server (API-35) supaya angka di layar sama dengan yang disimpan.
  useEffect(() => {
    if (!tujuan || !barisId) return
    const ctl = new AbortController()
    api<Dampak>(`/pemetaan/baris/${barisId}/dampak?subkategori_ref=${tujuan}`, { token: sesi.token, signal: ctl.signal })
      .then(setDampak)
      .catch(e => { if (!ctl.signal.aborted) tangani(e) })
    return () => ctl.abort()
  }, [tujuan, barisId, sesi.token, tangani])

  async function simpan() {
    setSibuk(true); setGalat(''); setPesan('')
    try {
      await api(`/pemetaan/baris/${barisId}`, {
        metode: 'PUT', token: sesi.token, data: { subkategori_ref: tujuan, alasan },
      })
      setPesan('Pemetaan tersimpan; pagu sudah dihitung ulang.')
      setTujuan(''); setBarisId(''); setAlasan(''); setDampak(null); refresh(v => v + 1)
    } catch (e) { tangani(e) } finally { setSibuk(false) }
  }

  if (!unit) {
    return <section className="kartu"><h2>Pemetaan Sub-kategori PDO</h2>
      <p>Pilih unit kebun lebih dulu untuk melihat sub-kategori PDO yang belum punya anggaran.</p></section>
  }

  const baris = layar?.baris.find(b => b.id === barisId)
  // Nama sub-kategori bisa kembar di kategori berbeda: pilih kategori dulu, baru daftar sub-kategorinya muncul.
  const kategoriDaftar = [...new Map((layar?.belum_dianggarkan ?? []).map(x => [x.category.id, x.category.name])).entries()]
    .sort((a, b) => a[1].localeCompare(b[1]))
  const subTampil = (layar?.belum_dianggarkan ?? []).filter(x => x.category.id === kategori)

  return <>
    <section className="kartu">
      <h2>Pemetaan Sub-kategori PDO — {unit}</h2>
      <p>
        Layar ini <b>memindahkan</b> sub-kategori PDO sebuah baris anggaran pada versi <b>Berlaku</b>
        {layar ? ` (${layar.versi.kode})` : ''} — tanpa revisi dan tanpa mengubah nilai anggaran.
        Biaya yang memang belum dianggarkan tetap menuntut revisi RKAP; layar ini tidak dapat membuat anggaran baru.
      </p>
      {galat ? <p role="alert">{galat}</p> : null}
      <p role="status">{pesan}</p>
    </section>

    <section className="kartu">
      <h3>Sub-kategori PDO yang belum punya anggaran di unit ini</h3>
      {!layar ? <p role="status">Memuat…</p>
        : layar.belum_dianggarkan.length === 0
          ? <p>Semua sub-kategori PDO aktif sudah tersambung ke anggaran unit ini.</p>
          : <>
            <label>Kategori PDO <select aria-label="Kategori PDO" value={kategori}
              onChange={e => { setKategori(e.target.value); setTujuan(''); setBarisId(''); setDampak(null) }}>
              <option value="">Pilih kategori PDO…</option>
              {kategoriDaftar.map(([id, nama]) => <option key={id} value={id}>{nama}</option>)}
            </select></label>
            {kategori ? <table><thead><tr><th>Kategori PDO</th><th>Sub-kategori PDO</th><th>Tindakan</th></tr></thead><tbody>
              {subTampil.map(s => <tr key={s.id}>
                <td>{s.category.name}</td><td>{s.name}</td>
                <td><button disabled={sibuk} aria-pressed={tujuan === s.id}
                  onClick={() => { setTujuan(s.id); setBarisId(''); setDampak(null) }}>Sambungkan…</button></td>
              </tr>)}
            </tbody></table> : null}
          </>}
    </section>

    <section className="kartu">
      <h3>Baris anggaran unit {unit}</h3>
      <p>{tujuan ? 'Pilih baris anggaran yang biayanya memang untuk sub-kategori tujuan.' : 'Pilih dulu sub-kategori tujuan di atas.'}</p>
      <table><thead><tr><th>Pusat biaya</th><th>Kelompok</th><th>Uraian</th><th>Anggaran setahun</th>
        <th>Kategori PDO sekarang</th><th>Sub-kategori PDO sekarang</th><th>Aksi</th></tr></thead><tbody>
        {layar?.baris.map(b => <tr key={b.id}>
          <td>{b.pusat_biaya}</td><td>{b.kelompok}</td><td>{b.uraian}</td>
          <td>{formatRupiah(b.setahun)}</td><td>{b.kategori_nama ?? '—'}</td><td>{b.subkategori_nama ?? '—'}</td>
          <td><button disabled={sibuk || !tujuan} aria-pressed={barisId === b.id}
            onClick={() => { setBarisId(b.id); setDampak(null) }}>Pindahkan</button></td>
        </tr>)}
      </tbody></table>
    </section>

    {dampak && baris ? <section className="kartu">
      <h3>Dampak sebelum disimpan</h3>
      <table><thead><tr><th>Sub-kategori</th><th>Anggaran setahun sebelum</th><th>Sesudah</th></tr></thead><tbody>
        <tr><td>{dampak.asal.subkategori_nama ?? '— belum dipetakan —'} (asal)</td>
          <td>{formatRupiah(dampak.asal.setahun_sebelum)}</td><td>{formatRupiah(dampak.asal.setahun_sesudah)}</td></tr>
        <tr><td><b>{dampak.tujuan.subkategori_nama}</b> (tujuan)</td>
          <td>{formatRupiah(dampak.tujuan.setahun_sebelum)}</td><td><b>{formatRupiah(dampak.tujuan.setahun_sesudah)}</b></td></tr>
        <tr><td><b>Total anggaran unit</b></td><td colSpan={2}>tetap — pemetaan ulang tidak menambah atau mengurangi anggaran</td></tr>
      </tbody></table>
      <label>Alasan pemetaan ulang (wajib, minimal {MIN_ALASAN} karakter)
        <textarea rows={2} value={alasan} onChange={e => setAlasan(e.target.value)} /></label>
      <button disabled={sibuk || alasan.trim().length < MIN_ALASAN} onClick={() => void simpan()}>Simpan pemetaan</button>
      <button disabled={sibuk} onClick={() => { setTujuan(''); setBarisId(''); setAlasan(''); setDampak(null) }}>Batal</button>
    </section> : null}
  </>
}
