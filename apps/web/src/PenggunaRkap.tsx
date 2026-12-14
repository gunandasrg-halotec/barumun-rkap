import { useState, type FormEvent } from 'react'
import type { Sesi } from './api'
import { StatusData, Tabel, useData, useSimpan } from './DataDasar'

// Peran tambahan RKAP (keputusan pemilik produk 2026-12-14): Staff Agronomi tidak ada di PDO.
// Admin RKAP menetapkannya untuk akun PDO (email). Login dan kata sandi tetap di PDO.
type PeranRkap = { id: string; email: string; nama: string | null; peran: string; unit_refs: string[] }

export function PanelPenggunaRkap({ sesi, kedaluwarsa }: { sesi: Sesi; kedaluwarsa: () => void }) {
  const konteks = { tahun: '', sesi, kedaluwarsa }
  const data = useData<PeranRkap[]>('/pengguna-rkap', konteks)
  const simpan = useSimpan(konteks, data.muatUlang)
  const [kunciForm, aturKunciForm] = useState(0)

  async function kirim(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    await simpan.simpan('/pengguna-rkap', 'PUT', {
      email: String(f.get('email') ?? ''), nama: String(f.get('nama') ?? '') || null,
      peran: 'STAFF_AGRONOMI',
    })
    aturKunciForm(k => k + 1)
  }

  return <section className="kartu tumpuk-data" aria-labelledby="judul-pengguna-rkap">
    <h2 id="judul-pengguna-rkap">Peran tambahan RKAP</h2>
    <p className="catatan-data">Staf Agronomi masuk dengan akun PDO-nya. Di RKAP ia berwenang seperti Manajer Kebun
      di semua unit (menyusun dan mengimpor anggaran, mengisi areal, RKB, dan norma), tanpa memberi persetujuan.</p>
    <StatusData {...data} /><StatusData galat={simpan.galat} />
    {simpan.pesan && <p role="status">{simpan.pesan}</p>}
    {data.data && (data.data.length === 0 ? <p>Belum ada peran tambahan.</p> :
      <Tabel nama="Daftar peran tambahan" kolom={['Email akun PDO', 'Nama', 'Peran', 'Unit', 'Aksi']} anak={data.data.map(p =>
        <tr key={p.id}>
          <th scope="row">{p.email}</th><td>{p.nama ?? '—'}</td><td>Staf Agronomi</td>
          <td>Semua unit</td>
          <td><button type="button" className="tombol-data" disabled={simpan.sibuk}
            onClick={() => simpan.simpan(`/pengguna-rkap/${p.id}`, 'DELETE')}>Cabut</button></td>
        </tr>)} />)}
    <form key={kunciForm} className="form-data" onSubmit={kirim} aria-label="Tetapkan Staf Agronomi">
      <label>Email akun PDO<input name="email" type="email" required maxLength={255} /></label>
      <label>Nama<input name="nama" maxLength={255} /></label>
      <button className="tombol-utama" type="submit" disabled={simpan.sibuk}>Simpan sebagai Staf Agronomi</button>
    </form>
  </section>
}
