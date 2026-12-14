import { useState, type FormEvent } from 'react'
import type { Sesi } from './api'
import { StatusData, Tabel, useData, useSimpan, type Referensi } from './DataDasar'

// Peran tambahan RKAP (keputusan pemilik produk 2026-12-14): Staff Agronomi tidak ada di PDO.
// Admin RKAP menetapkannya untuk akun PDO (email). Login dan kata sandi tetap di PDO.
type PeranRkap = { id: string; email: string; nama: string | null; peran: string; unit_refs: string[] }

export function PanelPenggunaRkap({ sesi, kedaluwarsa }: { sesi: Sesi; kedaluwarsa: () => void }) {
  const konteks = { tahun: '', sesi, kedaluwarsa }
  const data = useData<PeranRkap[]>('/pengguna-rkap', konteks)
  const refs = useData<Referensi>('/referensi/unit', konteks)
  const simpan = useSimpan(konteks, data.muatUlang)
  const [kunciForm, aturKunciForm] = useState(0)
  const kodeUnit = new Map((refs.data?.unit ?? []).map(u => [u.id.toLowerCase(), u.code]))

  async function kirim(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    await simpan.simpan('/pengguna-rkap', 'PUT', {
      email: String(f.get('email') ?? ''), nama: String(f.get('nama') ?? '') || null,
      peran: 'STAFF_AGRONOMI', unit_refs: f.getAll('unit_refs').map(String),
    })
    aturKunciForm(k => k + 1)
  }

  return <section className="kartu tumpuk-data" aria-labelledby="judul-pengguna-rkap">
    <h2 id="judul-pengguna-rkap">Peran tambahan RKAP</h2>
    <p className="catatan-data">Staf Agronomi masuk dengan akun PDO-nya. Di RKAP ia berwenang seperti Manajer Kebun
      (menyusun dan mengimpor anggaran, mengisi areal, RKB, dan norma) pada unit yang dipilih di sini, tanpa memberi persetujuan.</p>
    <StatusData {...data} /><StatusData galat={refs.galat} /><StatusData galat={simpan.galat} />
    {simpan.pesan && <p role="status">{simpan.pesan}</p>}
    {data.data && (data.data.length === 0 ? <p>Belum ada peran tambahan.</p> :
      <Tabel nama="Daftar peran tambahan" kolom={['Email akun PDO', 'Nama', 'Peran', 'Unit', 'Aksi']} anak={data.data.map(p =>
        <tr key={p.id}>
          <th scope="row">{p.email}</th><td>{p.nama ?? '—'}</td><td>Staf Agronomi</td>
          <td>{p.unit_refs.map(r => kodeUnit.get(r.toLowerCase()) ?? r).join(', ')}</td>
          <td><button type="button" className="tombol-data" disabled={simpan.sibuk}
            onClick={() => simpan.simpan(`/pengguna-rkap/${p.id}`, 'DELETE')}>Cabut</button></td>
        </tr>)} />)}
    <form key={kunciForm} className="form-data" onSubmit={kirim} aria-label="Tetapkan Staf Agronomi">
      <label>Email akun PDO<input name="email" type="email" required maxLength={255} /></label>
      <label>Nama<input name="nama" maxLength={255} /></label>
      <fieldset><legend>Unit</legend>
        {(refs.data?.unit ?? []).filter(u => u.code.toUpperCase() !== 'HO').map(u =>
          <label key={u.id} className="flex items-center gap-2"><input type="checkbox" name="unit_refs" value={u.id} /> {u.code}</label>)}
      </fieldset>
      <button className="tombol-utama" type="submit" disabled={simpan.sibuk}>Simpan sebagai Staf Agronomi</button>
    </form>
  </section>
}
