import { useEffect, useState } from 'react'
import { api, GalatApi, type Sesi } from './api'

type Data = { unit: { id: string; code: string }[]; akun: { id: string; kode: string; nama: string }[];
  pemetaan: { unit_ref: string; akun_id: string; akun_kode: string; akun_nama: string; jenis: string; aktif: boolean }[] }

export function PemetaanMekari({ sesi, kedaluwarsa }: { sesi: Sesi; kedaluwarsa: () => void }) {
  const [data, setData] = useState<Data | null>(null)
  const [unit, setUnit] = useState(''), [akun, setAkun] = useState('')
  const [pesan, setPesan] = useState(''), [sibuk, setSibuk] = useState(false)
  const [versi, refresh] = useState(0)
  useEffect(() => {
    const ctl = new AbortController()
    api<Data>('/mekari/pemetaan', { token: sesi.token, signal: ctl.signal }).then(setData).catch(e => {
      if (ctl.signal.aborted) return
      if (e instanceof GalatApi && e.status === 401) kedaluwarsa()
      else setPesan(e.message)
    })
    return () => ctl.abort()
  }, [sesi.token, kedaluwarsa, versi])
  async function simpan(unit_ref: string, akun_id: string, aktif: boolean, jenis = 'pendapatan_tbs') {
    setSibuk(true); setPesan('')
    try {
      await api('/mekari/pemetaan', { metode: 'PUT', token: sesi.token, data: { unit_ref, akun_id, jenis, aktif } })
      setPesan('Pemetaan disimpan.'); refresh(v => v + 1)
    } catch (e) {
      if (e instanceof GalatApi && e.status === 401) kedaluwarsa()
      else setPesan(e instanceof Error ? e.message : 'Gagal menyimpan pemetaan.')
    } finally { setSibuk(false) }
  }
  return <section className="kartu"><h2>Pemetaan akun pendapatan Mekari</h2>
    <p>Pilih akun pendapatan TBS per unit. Akun BN dan JM harus berbeda.</p>
    <form onSubmit={e => { e.preventDefault(); void simpan(unit, akun, true) }}>
      <label>Unit kebun <select required value={unit} onChange={e => setUnit(e.target.value)}><option value="">Pilih unit</option>
        {data?.unit.map(u => <option key={u.id} value={u.id}>{u.code}</option>)}</select></label>
      <label>Akun pendapatan <select required value={akun} onChange={e => setAkun(e.target.value)}><option value="">Pilih akun</option>
        {data?.akun.map(a => <option key={a.id} value={a.id}>{a.kode} — {a.nama}</option>)}</select></label>
      <button disabled={sibuk || !data}>Simpan pemetaan</button>
    </form><p role="status">{pesan}</p>
    <table><thead><tr><th>Unit</th><th>Akun</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>
      {data?.pemetaan.map(p => <tr key={p.akun_id}><td>{data.unit.find(u => u.id === p.unit_ref)?.code}</td>
        <td>{p.akun_kode} — {p.akun_nama}</td><td>{p.aktif ? 'Aktif' : 'Nonaktif'}</td>
        <td><button disabled={sibuk} onClick={() => void simpan(p.unit_ref, p.akun_id, !p.aktif, p.jenis)}>{p.aktif ? 'Nonaktifkan' : 'Aktifkan'}</button></td></tr>)}
    </tbody></table></section>
}
