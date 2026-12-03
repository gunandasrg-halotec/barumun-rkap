import { useState } from 'react'
import { api, GalatApi, type Sesi } from './api'
import { angka, FormAnggaran, Galat, useDataAnggaran, type Angka, type Unit } from './anggaranBersama'

export type VersiRkap = { id: string; kode: string; tahun: number; status: string; induk_versi_id?: string | null; diajukan_oleh?: string | null; alasan_revisi?: string | null }
type Riwayat = { versi: VersiRkap; peran_menyetujui: string[]; riwayat: { id: string; aksi: string; peran: string; pengguna_nama: string | null; alasan: string | null; pada: string }[] }
const penyetuju = [
  ['DIREKTUR_OPERASIONAL', 'Direktur Operasional', 'DO'],
  ['DIREKTUR_KEUANGAN', 'Direktur Keuangan', 'DK'],
] as const
export const aksesPersetujuan = (peran: string) => ['MANAJER_KEUANGAN', 'ADMIN', ...penyetuju.map(([kode]) => kode)].includes(peran)

const status: Record<string, string> = { draf: 'Draf', diajukan: 'Diajukan', disetujui_sebagian: 'Disetujui Sebagian', disahkan: 'Disahkan', dikembalikan: 'Dikembalikan', diarsipkan: 'Diarsipkan' }
export const labelStatusVersi = (kode: string) => status[kode] ?? kode
const aksiRiwayat: Record<string, string> = { ajukan: 'Diajukan', setuju: 'Disetujui', tolak: 'Dikembalikan', sahkan: 'Disahkan', arsipkan: 'Diarsipkan' }
const kesiapan: Record<string, string> = { belum: 'Belum diisi', draf: 'Draf', siap: 'Siap' }
const waktu = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
const judulVersi = (v: VersiRkap) => v.kode === 'v0' ? 'RKAP Awal (v0)' : `Revisi ${v.kode}`
const jalurVersi = (v: string) => `/versi/${encodeURIComponent(v)}`

// API-50..55, SRS-25, BR-APR-01..05, BR-REV-01/02
export function PanelPersetujuan({ sesi, tahun, versi, daftarVersi, muatVersi, kedaluwarsa }: {
  sesi: Sesi; tahun: string; versi?: string; daftarVersi: VersiRkap[]; muatVersi: (id?: string) => void; kedaluwarsa: () => void
}) {
  const jalur = versi ? jalurVersi(versi) : null
  const audit = useDataAnggaran<Riwayat>(jalur ? `${jalur}/riwayat` : null, sesi.token, kedaluwarsa)
  const unit = useDataAnggaran<{ unit: Unit[]; total: Unit }>(jalur ? `${jalur}/unit` : null, sesi.token, kedaluwarsa)
  const [form, setForm] = useState<'tolak' | 'revisi'>()
  const [sibuk, setSibuk] = useState(false)
  const [galat, setGalat] = useState('')
  async function tindakan(aksi: 'ajukan' | 'setujui' | 'tolak' | 'revisi', data?: { alasan: string }) {
    if (!jalur) return
    const hasil = await api<{ versi: VersiRkap }>(`${jalur}/${aksi}`, { metode: 'POST', token: sesi.token, data })
    if (aksi === 'revisi') muatVersi(hasil.versi.id)
    else { audit.muat(); unit.muat(); muatVersi() }
    setForm(undefined)
  }
  async function langsung(aksi: 'ajukan' | 'setujui') {
    setSibuk(true); setGalat('')
    try { await tindakan(aksi) }
    catch (e) {
      if (e instanceof GalatApi && e.status === 401) kedaluwarsa()
      else setGalat(e instanceof Error ? e.message : 'Tindakan tidak berhasil.')
    } finally { setSibuk(false) }
  }

  if (!versi) return <section className="kartu"><p>Belum ada versi RKAP. <a className="tautan-impor" href="#/rkap">Lihat RKAP {tahun}</a></p></section>
  const riwayat = audit.data
  const v = riwayat?.versi
  if (!v) return <section className="kartu">{audit.galat ? <Galat pesan={audit.galat} /> : <p role="status">Memuat persetujuan…</p>}</section>
  const keuangan = sesi.peran === 'MANAJER_KEUANGAN'
  const siapAjukan = !!unit.data?.unit.length && unit.data.unit.every(u => u.status_siap === 'siap')
  const menunggu = ['diajukan', 'disetujui_sebagian'].includes(v.status)
  const pengajuSendiri = v.diajukan_oleh === sesi.pengguna.id
  const berlaku = v.status === 'disahkan'
  const nama = `RKAP ${tahun} — ${judulVersi(v)}`
  return <div className="grid-persetujuan">
    <div className="tumpuk-data">
      <section className="kartu">
        <div className="bar-data">
          <h2>{nama}</h2><span className="status-anggaran">{labelStatusVersi(v.status)}{berlaku ? ' · Berlaku' : ''}</span>
          {keuangan && ['draf','dikembalikan'].includes(v.status) && <button type="button" className="tombol-utama" disabled={sibuk || !!form || !siapAjukan} onClick={() => void langsung('ajukan')}>Ajukan RKAP</button>}
          {keuangan && berlaku && <button type="button" className="tombol-data" disabled={sibuk || !!form} onClick={() => { setGalat(''); setForm('revisi') }}>Buat revisi</button>}
          {keuangan && v.induk_versi_id && ['draf', 'dikembalikan'].includes(v.status) && <a href="#/rkap" className="tombol-data">Susun revisi</a>}
        </div>
        {unit.data && <p>Konsolidasi {unit.data.unit.filter(u => u.jenis !== 'proyek').length} unit + {unit.data.unit.filter(u => u.jenis === 'proyek').length} proyek · Total biaya {angka(unit.data.total.biaya, true)} · Pendapatan {angka(unit.data.total.pendapatan, true)}</p>}
        {v.alasan_revisi && <p>Alasan revisi: {v.alasan_revisi}</p>}
        <h3>Penyetuju — paralel, tanpa urutan</h3>
        {penyetuju.map(([kode, label, inisial]) => {
          const setuju = riwayat.peran_menyetujui.includes(kode)
          const catatan = setuju ? riwayat.riwayat.find(x => x.aksi === 'setuju' && x.peran === kode) : undefined
          const boleh = menunggu && sesi.peran === kode && !pengajuSendiri
          return <div key={kode} className="penyetuju-rkap">
            <span aria-hidden="true" className="avatar-penyetuju">{inisial}</span>
            <div className="grow"><b>{label}</b><p className="text-xs">{catatan ? `Menyetujui ${waktu.format(new Date(catatan.pada))}` : v.status === 'dikembalikan' ? 'Persetujuan sebelumnya gugur' : menunggu ? 'Menunggu persetujuan' : '—'}</p></div>
            {setuju && <span className="status-anggaran">Setuju</span>}
            {boleh && <>
              <button type="button" className="tombol-data tombol-tolak" disabled={sibuk || !!form} onClick={() => { setGalat(''); setForm('tolak') }}>Kembalikan</button>
              {!setuju && <button type="button" className="tombol-utama" disabled={sibuk || !!form} onClick={() => void langsung('setujui')}>Setujui</button>}
            </>}
          </div>
        })}
        <Galat pesan={galat} />
        {form && <FormAnggaran key={form} judul={form === 'tolak' ? 'Kembalikan ke Draf' : 'Buat draf revisi'} kedaluwarsa={kedaluwarsa} kirim={async f => {
          const alasan = String(f.get('alasan') ?? '').trim()
          if (!alasan) throw new Error('Alasan wajib diisi.')
          await tindakan(form, { alasan })
        }}>
          <label className="alasan-persetujuan">Alasan (wajib)<textarea name="alasan" autoFocus rows={3} required maxLength={1000} /></label>
          <button type="button" className="tombol-data justify-self-start" onClick={() => setForm(undefined)}>Batal</button>
        </FormAnggaran>}
        {berlaku && <div className="catatan-data mt-3">RKAP disahkan dan terkunci. Pagu PDO memakai versi ini.</div>}
        {v.status === 'dikembalikan' && <div className="catatan-data mt-3">RKAP dapat diperbaiki dan diajukan ulang. Persetujuan lama gugur.</div>}
        <p className="text-xs mt-3">Pengaju tidak dapat menyetujui RKAP sendiri. Notifikasi WhatsApp memakai gateway PDO.</p>
      </section>
      <Perbandingan sesi={sesi} daftar={daftarVersi} versi={v} kedaluwarsa={kedaluwarsa} />
    </div>
    <div className="tumpuk-data">
      <section className="kartu">
        <h2>Kesiapan unit</h2><p>Syarat pengajuan</p>
        <Galat pesan={unit.galat} />
        {!unit.data && !unit.galat && <p role="status">Memuat kesiapan…</p>}
        <ul className="daftar-kesiapan">
          {unit.data?.unit.map(u => <li key={u.id}>
            <span aria-hidden="true" className={u.status_siap === 'siap' ? 'tanda-siap' : ''}>{u.status_siap === 'siap' ? '✓' : '○'}</span>
            <div><a className="tautan-impor" href={`#/unit/${encodeURIComponent(u.unit_kode)}`}>{u.nama || u.unit_kode}</a><p>{kesiapan[u.status_siap] ?? u.status_siap}</p></div>
          </li>)}
        </ul>
      </section>
      <section className="kartu">
        <h2>Riwayat</h2><p>Tidak dapat diubah</p>
        {riwayat.riwayat.length > 0 ? <ol className="daftar-riwayat">{riwayat.riwayat.map(r => <li key={r.id}>
          <b>{aksiRiwayat[r.aksi] ?? r.aksi}</b> · {r.pengguna_nama ?? r.peran.replaceAll('_', ' ').toLowerCase()}
          <p><time dateTime={r.pada}>{waktu.format(new Date(r.pada))}</time>{r.alasan ? ` — ${r.alasan}` : ''}</p>
        </li>)}</ol> : <p>Belum ada aktivitas persetujuan.</p>}
      </section>
    </div>
  </div>
}
const tingkatOpsi = [['pusat','Pusat biaya'], ['kelompok','Kelompok'], ['subkategori','Sub-kategori PDO'], ['baris','Baris rincian']] as const
type Banding = { baris: { kunci: string; jenis?: string; unit_kode: string; nama: string; nilai_lama: Angka; nilai_baru: Angka; selisih: Angka; persen: Angka }[] }
function Perbandingan({ sesi, daftar, versi, kedaluwarsa }: { sesi: Sesi; daftar: VersiRkap[]; versi: VersiRkap; kedaluwarsa: () => void }) {
  const [pilihLama, setPilihLama] = useState('')
  const [pilihBaru, setPilihBaru] = useState('')
  const [tingkat, setTingkat] = useState('pusat')
  const lama = daftar.find(v => v.id === pilihLama) ?? daftar.find(v => v.id === versi.induk_versi_id) ?? daftar.find(v => v.kode === 'v0') ?? daftar[0]
  const baru = daftar.find(v => v.id === pilihBaru) ?? (versi.id !== lama?.id ? versi : daftar.find(v => v.id !== lama.id))
  const jalur = lama && baru && lama.id !== baru.id ? `${jalurVersi(lama.id)}/banding/${encodeURIComponent(baru.id)}?tingkat=${tingkat}` : null
  const hasil = useDataAnggaran<Banding>(jalur, sesi.token, kedaluwarsa)
  return <section className="kartu tumpuk-data">
    <h2>Perbandingan versi</h2>
    {daftar.length < 2 ? <p>Tersedia setelah ada revisi.</p> : <>
      <div className="bidang-data">
        <label>Versi lama<select value={lama?.id ?? ''} onChange={e => setPilihLama(e.target.value)}>{daftar.map(v => <option key={v.id} value={v.id}>{judulVersi(v)}</option>)}</select></label>
        <label>Versi baru<select value={baru?.id ?? ''} onChange={e => setPilihBaru(e.target.value)}>{daftar.map(v => <option key={v.id} value={v.id}>{judulVersi(v)}</option>)}</select></label>
        <label>Tingkat<select value={tingkat} onChange={e => setTingkat(e.target.value)}>{tingkatOpsi.map(([id, label]) => <option key={id} value={id}>{label}</option>)}</select></label>
      </div>
      {!jalur ? <p>Pilih dua versi berbeda.</p> : hasil.galat ? <Galat pesan={hasil.galat} /> : !hasil.data ? <p role="status">Memuat perbandingan…</p> : hasil.data.baris.length === 0 ? <p>Tidak ada rincian untuk dibandingkan.</p> :
        <div className="tabel-data"><table><thead><tr>{['Uraian', 'Unit', lama?.kode, baru?.kode, 'Selisih', 'Perubahan'].map(k => <th key={k} scope="col">{k}</th>)}</tr></thead>
          <tbody>{hasil.data.baris.map(r => <tr key={r.kunci}><th scope="row">{r.nama}{['tambah', 'hapus'].includes(r.jenis ?? '') && ` · ${r.jenis}`}</th><td>{r.unit_kode}</td>
            {[r.nilai_lama, r.nilai_baru, r.selisih].map((n, i) => <td className="angka-anggaran" key={i}>{angka(n, true)}</td>)}
            <td className="angka-anggaran">{r.persen == null ? '—' : `${angka(r.persen)}%`}</td></tr>)}</tbody>
        </table></div>}
    </>}
  </section>
}
