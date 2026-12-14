import { useCallback, useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { api, GalatApi, type Sesi } from './api'
import { formatAngka, formatRupiah } from './format'

export const bulan = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des']
export type Angka = number | string | null
export function angka(nilai: Angka | undefined, uang = false) {
  if (nilai == null) return '—'
  return uang ? formatRupiah(/^-?\d+$/.test(String(nilai)) ? BigInt(nilai) : Number(nilai)) : formatAngka(Number(nilai))
}

export type PropsAnggaran = { sesi: Sesi; tahun: string; rute: string; kodeUnit?: string; versi?: string; muatVersi?: () => void; kedaluwarsa: () => void }
export type Unit = {
  id: string; unit_kode: string; kebun_kode: string; jenis: string; status_siap: string; nama?: string; unit_ref?: string; proyek_id?: string
  kg?: Angka; ton_ha?: Angka; pendapatan?: Angka; rp_kg?: Angka; biaya?: Angka; hpp?: Angka; profit_loss?: Angka
  luas_tm?: Angka; biaya_tm_per_ha?: Angka
  // CALC-04, K-35: OPEX/CAPEX, COP kebun, HPP lapangan, dan laba tanpa CAPEX.
  opex?: Angka; capex?: Angka; cop_kebun?: Angka; hpp_lapangan?: Angka; laba?: Angka
  ebitda?: Angka; laba_sebelum_penyusutan_pajak?: Angka; belum_terpetakan?: Angka
  // S2-01, FR-RKP-01, API-60: kemajuan pengisian unit (0–100), bukan hasil validasi.
  kelengkapan?: Angka
}
export type Konteks = { token: string; kedaluwarsa: () => void; versi: string; unit: Unit; tahun: string; bolehUbah: boolean; peran: string }

export function useDataAnggaran<T>(jalur: string | null, token: string, kedaluwarsa: () => void) {
  const [hasil, setHasil] = useState<{ jalur: string; token: string; data?: T; galat?: string; status?: number }>()
  const [revisi, setRevisi] = useState(0)
  const muat = useCallback(() => setRevisi(x => x + 1), [])
  useEffect(() => {
    if (!jalur) return
    const kontrol = new AbortController()
    api<T>(jalur, { token, signal: kontrol.signal }).then(data => {
      if (!kontrol.signal.aborted) setHasil({ jalur, token, data })
    }).catch(e => {
      if (kontrol.signal.aborted) return
      if (e instanceof GalatApi && e.status === 401) kedaluwarsa()
      else setHasil({ jalur, token, galat: e instanceof Error ? e.message : 'Permintaan gagal.', status: e instanceof GalatApi ? e.status : undefined })
    })
    return () => kontrol.abort()
  }, [jalur, token, kedaluwarsa, revisi])
  return { ...(hasil?.jalur === jalur && hasil.token === token ? hasil : undefined), muat }
}

export function Galat({ pesan }: { pesan?: string }) {
  return pesan ? <p role="alert" className="pesan-galat">{pesan}</p> : null
}

export function FormAnggaran({ judul, kirim, children, kedaluwarsa }: {
  judul?: string; kirim: (data: FormData) => Promise<unknown>; children: ReactNode; kedaluwarsa: () => void
}) {
  const [sibuk, setSibuk] = useState(false)
  const [galat, setGalat] = useState('')
  const [sukses, setSukses] = useState(false)
  async function simpan(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    setSibuk(true); setGalat(''); setSukses(false)
    try { await kirim(new FormData(e.currentTarget)); setSukses(true) }
    catch (err) {
      if (err instanceof GalatApi && err.status === 401) kedaluwarsa()
      else setGalat(err instanceof Error ? err.message : 'Tidak dapat menyimpan.')
    } finally { setSibuk(false) }
  }
  return <form onSubmit={simpan} className="form-anggaran">
    <fieldset disabled={sibuk}>
      {children}
      <button className="tombol-utama" type="submit">{sibuk ? 'Memproses…' : judul || 'Simpan'}</button>
    </fieldset>
    <Galat pesan={galat} />{sukses && <p role="status">Tersimpan.</p>}
  </form>
}

/**
 * S2-10, FR-DAT-09, BR-PND-01 — jalan pintas ke layar penetapan harga TBS.
 * Manajer Keuangan langsung ke isian kebun yang bersangkutan; peran lain hanya melihat layarnya.
 */
export function TautanHargaTbs({ kebun, peran }: { kebun: readonly string[]; peran: string }) {
  if (kebun.length === 0) return null
  const layar = 'Kalender Kerja & Asumsi Data Keuangan'
  return <p className="catatan-data">Harga TBS belum ditetapkan untuk {kebun.join(', ')}.{' '}
    {peran === 'MANAJER_KEUANGAN'
      ? kebun.map(k => <a key={k} className="tautan-harga" href={`#/kalender/${encodeURIComponent(k)}`}>Tetapkan harga TBS {k}</a>)
        .flatMap((a, i) => i === 0 ? [a] : [<span key={`p${i}`}> · </span>, a])
      : <a href="#/kalender">Lihat {layar}</a>}</p>
}

/** Peran yang menyusun RKAP; selain ini layar penyusunan hanya dapat dibaca (FR-RKP-04). */
export const PERAN_PENYUSUN = ['MANAJER_KEUANGAN', 'MANAJER_KEBUN', 'STAFF_AGRONOMI']
/** Status versi yang masih boleh disunting (SRS-11, ERR-RKP-01). */
export const STATUS_TERBUKA = ['draf', 'dikembalikan']
const NAMA_PERAN: Record<string, string> = {
  ADMIN: 'Admin', MANAJER_KEUANGAN: 'Manajer Keuangan', MANAJER_KEBUN: 'Manajer Kebun', STAFF_AGRONOMI: 'Staf Agronomi',
  DIREKTUR_OPERASIONAL: 'Direktur Operasional', DIREKTUR_KEUANGAN: 'Direktur Keuangan',
  STAFF_KEUANGAN: 'Staf Keuangan', STAFF_PURCHASING: 'Staf Purchasing', AUDITOR: 'Auditor',
}
export const namaPeran = (peran: string) => NAMA_PERAN[peran] ?? peran.replaceAll('_', ' ').toLowerCase()

/**
 * S2-07, NFR-11 — alasan layar penyusunan tidak dapat disunting, dalam satu kalimat yang
 * menyebut sebabnya: peran pengguna atau status versi. `null` berarti boleh menyunting.
 */
export function alasanTakDapatMenyunting(peran: string, statusVersi: string): string | null {
  if (!PERAN_PENYUSUN.includes(peran))
    return `Anda masuk sebagai ${namaPeran(peran)} — penyusunan dilakukan Manajer Keuangan/Manajer Kebun/Staf Agronomi.`
  if (!STATUS_TERBUKA.includes(statusVersi))
    return `Versi sudah diajukan (${statusVersi}) — rincian hanya dapat diubah pada versi draf atau yang dikembalikan.`
  return null
}

export function Statistik({ data, className = '' }: { data: [string, ReactNode, string?][]; className?: string }) {
  return <div className={`grid-kpi ${className}`}>{data.map(([label,nilai,catatan]) => <section key={label} className="kartu kpi-anggaran"><p>{label}</p><b>{nilai}</b>{catatan && <small>{catatan}</small>}</section>)}</div>
}
