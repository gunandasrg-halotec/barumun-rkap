import { useEffect, useState } from 'react'
import { api, GalatApi } from './api'
import { Galat } from './anggaranBersama'

type HasilEkspor = {
  id: string; status: 'antre' | 'diproses' | 'selesai' | 'gagal'
  url_unduh?: string; kedaluwarsa_pada?: string; galat?: string
}

// API-65, JOB-04, SRS-32: sumber privat; tautan bertanda tangan tetap memakai token pemilik.
export function TombolEkspor({ laporan, parameter, token, kedaluwarsa }: {
  laporan: 'rkap-unit' | 'arus-kas' | 'anggaran-tahunan'; parameter: object; token: string; kedaluwarsa: () => void
}) {
  const [format, setFormat] = useState<'xlsx' | 'pdf'>('xlsx')
  const [hasil, setHasil] = useState<HasilEkspor>()
  const [galat, setGalat] = useState('')
  const [sibuk, setSibuk] = useState(false)
  const id = hasil?.id
  const status = hasil?.status
  const berjalan = sibuk || status === 'antre' || status === 'diproses'

  useEffect(() => {
    if (!id || (status !== 'antre' && status !== 'diproses')) return
    const kontrol = new AbortController()
    let timer: number
    const mulai = Date.now()
    const periksa = async () => {
      try {
        const baru = await api<HasilEkspor>(`/ekspor/${encodeURIComponent(id)}`, { token, signal: kontrol.signal })
        if (kontrol.signal.aborted) return
        setHasil(baru)
        if (baru.status === 'antre' || baru.status === 'diproses') {
          if (Date.now() - mulai < 120_000) timer = window.setTimeout(periksa, 1500)
          else { setGalat('Ekspor belum selesai. Coba lagi nanti.'); setHasil(undefined) }
        }
      } catch (e) {
        if (kontrol.signal.aborted) return
        if (e instanceof GalatApi && e.status === 401) kedaluwarsa()
        else { setGalat(e instanceof Error ? e.message : 'Status ekspor tidak tersedia.'); setHasil(undefined) }
      }
    }
    timer = window.setTimeout(periksa, 1200)
    return () => { kontrol.abort(); window.clearTimeout(timer) }
  }, [id, status, token, kedaluwarsa])

  async function ekspor() {
    setSibuk(true)
    setHasil(undefined)
    setGalat('')
    try { setHasil(await api<HasilEkspor>('/ekspor', { metode: 'POST', token, data: { laporan, parameter, format } })) }
    catch (e) {
      if (e instanceof GalatApi && e.status === 401) kedaluwarsa()
      else setGalat(e instanceof Error ? e.message : 'Ekspor gagal.')
    } finally { setSibuk(false) }
  }

  async function unduh() {
    setGalat('')
    setSibuk(true)
    try {
      const url = new URL(hasil?.url_unduh ?? '', window.location.origin)
      if (url.origin !== window.location.origin || !url.pathname.startsWith('/api/v1/ekspor/')) throw new Error('Tautan unduhan tidak sah.')
      const res = await fetch(url.pathname + url.search, { headers: { Authorization: `Bearer ${token}` }, cache: 'no-store', credentials: 'omit', redirect: 'error' })
      if (res.status === 401) { kedaluwarsa(); return }
      if (!res.ok) throw new Error('Berkas tidak dapat diunduh. Buat ekspor baru bila tautan sudah kedaluwarsa.')
      const tautan = URL.createObjectURL(await res.blob())
      const a = document.createElement('a')
      a.href = tautan
      a.download = `rkap-${laporan}.${format}`
      a.click()
      window.setTimeout(() => URL.revokeObjectURL(tautan), 1000)
    } catch (e) {
      setGalat(e instanceof Error ? e.message : 'Unduhan gagal.')
    } finally { setSibuk(false) }
  }

  return <div className="ekspor-laporan">
    <select aria-label="Format ekspor" className="tahun" value={format} disabled={berjalan} onChange={e => { setFormat(e.target.value as 'xlsx' | 'pdf'); setHasil(undefined); setGalat('') }}>
      <option value="xlsx">Excel (.xlsx)</option><option value="pdf">PDF</option>
    </select>
    <button className="tombol-data" type="button" disabled={berjalan} onClick={ekspor}>Ekspor</button>
    {berjalan && <small role="status">Memproses ekspor…</small>}
    {hasil?.status === 'selesai' && <button className="tombol-utama" type="button" disabled={sibuk} onClick={unduh}>Unduh</button>}
    <Galat pesan={galat || (hasil?.status === 'gagal' ? hasil.galat ?? 'Ekspor gagal.' : '')} />
  </div>
}
