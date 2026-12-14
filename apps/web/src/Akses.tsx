import { useEffect, useState, type FormEvent } from 'react'
import { api, GalatApi, type Profil, type Sesi, type StatusIntegrasi } from './api'
import { dipakaiRkap, PERAN_SEMUA_UNIT } from './unit'

// SRS-04, API-01: formulir tidak menyimpan kredensial.
export function FormMasuk({ masuk, pesan }: { masuk: (sesi: Sesi) => void; pesan: string }) {
  const [memuat, aturMemuat] = useState(false)
  const [galat, aturGalat] = useState('')

  async function kirim(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (memuat) return
    const data = new FormData(event.currentTarget)
    aturGalat('')
    aturMemuat(true)
    try {
      const sesi = await api<Sesi>('/auth/login', {
        metode: 'POST',
        data: { email: data.get('email'), password: data.get('password') },
      })
      const profil = await api<Profil>('/me', { token: sesi.token })
      masuk({ ...profil, token: sesi.token })
    } catch (error) {
      aturGalat(error instanceof GalatApi ? error.message : 'Tidak dapat menghubungi layanan RKAP.')
    } finally {
      aturMemuat(false)
    }
  }

  return (
    <main className="halaman-masuk">
      <section className="kartu panel-masuk" aria-labelledby="judul-masuk">
        <div className="brand flex items-center gap-3">
          <span className="logo" aria-hidden="true">RKAP</span>
          <div><strong>RKAP Barumun</strong><small>PT Barumun Palma Nauli</small></div>
        </div>
        <h1 id="judul-masuk">Masuk ke RKAP</h1>
        <p>Gunakan akun PDO untuk mengakses RKAP.</p>
        {(galat || pesan) && <p className="pesan-galat" role="alert">{galat || pesan}</p>}
        <form className="form-masuk" onSubmit={kirim}>
          <label>Email<input name="email" type="email" autoComplete="username" required /></label>
          <label>Kata sandi<input name="password" type="password" autoComplete="current-password" required /></label>
          <button className="tombol-utama" type="submit" disabled={memuat}>
            {memuat ? 'Memeriksa…' : 'Masuk'}
          </button>
        </form>
      </section>
    </main>
  )
}

const formatWaktu = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' })

// API-06, NFR-10
export function PanelIntegrasi({ sesi, kedaluwarsa }: { sesi: Sesi; kedaluwarsa: () => void }) {
  const [status, aturStatus] = useState<StatusIntegrasi[] | null>(null)
  const [galat, aturGalat] = useState('')

  useEffect(() => {
    const kontrol = new AbortController()
    api<StatusIntegrasi[]>('/integrasi/status', { token: sesi.token, signal: kontrol.signal })
      .then(hasil => { if (!kontrol.signal.aborted) aturStatus(hasil) })
      .catch(error => {
        if (kontrol.signal.aborted) return
        if (error instanceof GalatApi && error.status === 401) kedaluwarsa()
        else aturGalat(error instanceof GalatApi ? error.message : 'Status integrasi tidak dapat dimuat.')
      })
    return () => kontrol.abort()
  }, [sesi.token, kedaluwarsa])

  return (
    <section className="kartu" aria-labelledby="judul-status">
      <h2 id="judul-status">Status koneksi MCP</h2>
      {galat ? <p role="alert">{galat}</p> : status === null ? <p role="status">Memuat status integrasi…</p>
        : status.length === 0 ? <p>Belum ada status koneksi.</p> : (
          <div className="tabel-status">
            <table>
              <thead><tr><th scope="col">Server</th><th scope="col">Terakhir sukses</th><th scope="col">Galat terakhir</th></tr></thead>
              <tbody>{status.map(baris => (
                <tr key={baris.server}>
                  <th scope="row">{baris.server}</th>
                  <td>{baris.terakhir_sukses_pada ? formatWaktu.format(new Date(baris.terakhir_sukses_pada)) : 'Belum ada'}</td>
                  <td>{baris.galat_terakhir ?? '—'}</td>
                </tr>
              ))}</tbody>
            </table>
          </div>
        )}
    </section>
  )
}

// API-03, SRS-06/07: peran dan unit ditampilkan dari server, bukan pilihan pengguna.
// Profil membawa UUID unit PDO; yang ditampilkan adalah kode unitnya, bukan UUID. Peran HO
// berakses semua unit cukup ditulis "semua unit". Unit yang bukan unit RKAP (K-44) tidak tampil.
export function RingkasanProfil({ profil }: { profil: Profil & { token?: string } }) {
  const namaPeran = profil.peran.toLocaleLowerCase('id-ID').replaceAll('_', ' ')
  const semuaUnit = PERAN_SEMUA_UNIT.includes(profil.peran)
  const [kode, aturKode] = useState<string[] | null>(null)
  const perluKode = !semuaUnit && profil.unit.length > 0 && Boolean(profil.token)

  useEffect(() => {
    if (!perluKode || !profil.token) return
    const kontrol = new AbortController()
    api<{ unit: { id: string; code: string }[] }>('/referensi/unit', { token: profil.token, signal: kontrol.signal })
      .then(hasil => {
        if (kontrol.signal.aborted) return
        const cakupan = new Set(profil.unit.map(u => u.toLowerCase()))
        aturKode(hasil.unit.filter(u => cakupan.has(u.id.toLowerCase()) && dipakaiRkap(u.code)).map(u => u.code))
      })
      .catch(() => { if (!kontrol.signal.aborted) aturKode([]) })
    return () => kontrol.abort()
  }, [perluKode, profil.token, profil.unit])

  const teksUnit = semuaUnit ? 'semua unit' : kode && kode.length > 0 ? kode.join(', ') : null
  return (
    <>
      <strong>{profil.pengguna.nama}</strong>
      <div className="nama-peran">{namaPeran}</div>
      {teksUnit && <div className="cakupan-unit">Unit: {teksUnit}</div>}
    </>
  )
}
