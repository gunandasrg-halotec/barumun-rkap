import { useState } from 'react'
import { angka, bulan } from './anggaranBersama'
import { StatusData, Tabel, useData, type Konteks, type Referensi } from './DataDasar'
import { bulanAwal, Nominal, SumberLaporan, type MetaLaporan, type VersiLaporan } from './Laporan'

// FR-PDO-03/04/05, BR-PGU-01…04, NFR-06: tampilan Form PDO dengan panel Pagu RKAP mengikuti mockup (K-40).
// Pengajuan dilakukan di aplikasi PDO; layar ini pratinjau baca-saja dari angka API-61 (/laporan/serapan).
type Nilai = { anggaran?: number | string | null; pengajuan?: number | string | null }
type Serapan = {
  versi: VersiLaporan | null; meta?: MetaLaporan
  baris: { unit_kode: string; subcategory_id: string; subcategory_name: string | null; bulan: Nilai[]; total: { anggaran_setahun?: number | string | null } }[]
}
type Status = 'ok' | 'warn' | 'blok'

const jumlah = (n: (number | string | null | undefined)[]) => n.reduce<number>((a, b) => a + (Number(b) || 0), 0)

export function PanelFormPdo(k: Konteks) {
  const [pilihan, setPilihan] = useState('')
  const [periode, setPeriode] = useState(bulanAwal(k.tahun))
  const [alasan, setAlasan] = useState<Record<string, string>>({})
  const refs = useData<Referensi>('/referensi/unit', k)
  const unit = refs.data?.unit.filter(u => u.is_active !== false) ?? []
  const kode = unit.some(u => u.code === pilihan) ? pilihan : unit[0]?.code
  const sumber = useData<Serapan>(kode ? `/laporan/serapan?tahun=${k.tahun}&unit=${encodeURIComponent(kode)}&bulan_sd=${periode}` : null, k)
  const data = sumber.data
  const baris = (data?.baris ?? []).map(r => {
    const pagu = jumlah(r.bulan.slice(0, periode).map(b => b.anggaran))
    const sebelumnya = jumlah(r.bulan.slice(0, periode - 1).map(b => b.pengajuan))
    const ini = Number(r.bulan[periode - 1]?.pengajuan) || 0
    const setahun = Number(r.total.anggaran_setahun) || 0
    const terpakai = sebelumnya + ini
    // BR-PGU-01…03: melampaui pagu s.d. bulan → justifikasi; melampaui anggaran setahun / di luar RKAP → diblokir.
    const status: Status = ini > 0 && (setahun === 0 || terpakai > setahun) ? 'blok' : terpakai > pagu ? 'warn' : 'ok'
    return { id: r.subcategory_id, nama: r.subcategory_name || r.subcategory_id, pagu, sebelumnya, ini, terpakai, setahun, status }
  })
  const warn = baris.filter(r => r.status === 'warn')
  const blok = baris.filter(r => r.status === 'blok')
  return <div className="tumpuk-data laporan">
    <div className="catatan-data">Tampilan mengikuti form di aplikasi PDO. Pagu dari RKAP versi Berlaku; pengajuan diisi dan diajukan di aplikasi PDO, layar ini hanya pratinjau.</div>
    <div className="kartu bar-data">
      <nav className="tab-data" aria-label="Unit form PDO">
        {unit.map(u => <button type="button" key={u.id} aria-pressed={kode === u.code} onClick={() => setPilihan(u.code)}>{u.code}</button>)}
      </nav>
      <label className="kontrol">Periode PDO
        <select value={periode} onChange={e => setPeriode(Number(e.target.value))} aria-label="Periode PDO">
          {bulan.map((b, i) => <option key={b} value={i+1}>{b}</option>)}
        </select>
      </label>
      <StatusData {...refs}/>
    </div>
    <StatusData {...sumber}/>
    {data && <>
      <SumberLaporan meta={data.meta}/>
      {!data.versi && <div className="catatan-data">Belum ada RKAP Berlaku untuk tahun ini, sehingga pagu belum tersedia.</div>}
      <section className="kartu"><h2>Pagu RKAP per sub-kategori</h2>
        <p>Kumulatif Jan–{bulan[periode-1]}, unit {kode}. Pagu disimpan bersama PDO saat diajukan (BR-PGU-04).</p>
        <Tabel nama="Pagu RKAP per sub-kategori" kolom={['Sub-kategori', `Pagu s.d. ${bulan[periode-1]}`, 'Terpakai sebelumnya', 'PDO ini', 'Total terpakai', 'Sisa pagu', 'Anggaran setahun', 'Status']} anak={
          baris.length === 0 ? <tr><td colSpan={8}>Belum ada pagu untuk unit ini.</td></tr> :
            baris.map(r => <tr key={r.id}>
              <th scope="row">{r.nama}</th>
              <Nominal nilai={r.pagu}/><Nominal nilai={r.sebelumnya}/><td className="angka-anggaran"><b>{angka(r.ini, true)}</b></td><Nominal nilai={r.terpakai}/>
              <td className="angka-anggaran" style={r.pagu - r.terpakai < 0 ? { color: '#b91c1c' } : undefined}>{angka(r.pagu - r.terpakai, true)}</td>
              <td className="angka-anggaran">{r.setahun ? angka(r.setahun, true) : '—'}</td>
              <td>{r.status === 'ok' ? 'Dalam pagu' : r.status === 'warn' ? 'Melampaui pagu s.d. bulan'
                : r.setahun ? 'Lewat anggaran setahun · diblokir' : 'Di luar RKAP · diblokir'}</td>
            </tr>)
        }/>
      </section>
      <div className="grid-data">
        <section className="kartu"><h2>Justifikasi wajib</h2>
          <p>Untuk sub-kategori yang melampaui pagu s.d. bulan (BR-PGU-02). Tampil di setiap tahap approval PDO dan tercatat di riwayat.</p>
          {warn.length === 0 ? <p>Tidak ada sub-kategori yang melampaui pagu.</p> : warn.map(r =>
            <label key={r.id} className="kontrol">{r.nama} — melampaui {angka(r.terpakai - r.pagu, true)}
              <textarea rows={2} placeholder="Alasan pelampauan…" value={alasan[r.id] ?? ''} onChange={e => setAlasan({ ...alasan, [r.id]: e.target.value })}/>
            </label>)}
        </section>
        <section className="kartu" role="alert" hidden={blok.length === 0}><h2>Diblokir</h2>
          <p>BR-PGU-03, FR-PDO-05. Baris ini tidak dapat diajukan; hapus baris atau ajukan revisi RKAP.</p>
          <ul>{blok.map(r => <li key={r.id}><b>{r.nama}</b> — {r.setahun ? `melampaui anggaran setahun ${angka(r.terpakai - r.setahun, true)}` : 'tidak dianggarkan di RKAP (pagu = 0)'}</li>)}</ul>
        </section>
      </div>
      <div className="bar-data">
        <button type="button" disabled title="Simpan draf dilakukan di aplikasi PDO">Simpan draf</button>
        <button type="button" disabled title={blok.length ? 'Masih ada baris yang diblokir' : 'Pengajuan dilakukan di aplikasi PDO'}>Ajukan PDO</button>
      </div>
    </>}
  </div>
}
