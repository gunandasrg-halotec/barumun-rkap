import { useEffect, type ReactNode } from 'react'

// SRS-04, FR-LAP-07/08: mode Presentasi adalah lapisan layar penuh di klien — memakai respons
// API yang sama, tanpa endpoint baru. Fullscreen API dipakai bila diizinkan peramban; bila
// ditolak, lapisan tetap tampil penuh jendela.
export function LapisanPresentasi({ judul, keterangan, alat, tutup, children }: {
  judul: string; keterangan?: ReactNode; alat?: ReactNode; tutup: () => void; children: ReactNode
}) {
  useEffect(() => {
    const akar = document.documentElement
    if (akar.requestFullscreen && !document.fullscreenElement) {
      void akar.requestFullscreen().catch(() => {})
    }
    document.body.classList.add('presentasi-aktif')
    const tekan = (e: KeyboardEvent) => {
      if (e.key === 'Escape') { e.preventDefault(); tutup() }
    }
    // Pindah menu juga menutup mode presentasi.
    const pindah = () => tutup()
    const keluarLayarPenuh = () => { if (!document.fullscreenElement) tutup() }
    document.addEventListener('keydown', tekan)
    window.addEventListener('hashchange', pindah)
    document.addEventListener('fullscreenchange', keluarLayarPenuh)

    return () => {
      document.removeEventListener('keydown', tekan)
      window.removeEventListener('hashchange', pindah)
      document.removeEventListener('fullscreenchange', keluarLayarPenuh)
      document.body.classList.remove('presentasi-aktif')
      if (document.fullscreenElement && document.exitFullscreen) void document.exitFullscreen().catch(() => {})
    }
  }, [tutup])

  return <div className="lapisan-presentasi" role="dialog" aria-modal="true" aria-label={judul}>
    <div className="kepala-presentasi">
      <div>
        {keterangan && <div className="sub-dasbor">{keterangan}</div>}
        <h2 className="judul-presentasi">{judul}</h2>
      </div>
      <div className="tab-data">
        {alat}
        <button type="button" className="tombol-utama" onClick={tutup}>Keluar (Esc)</button>
      </div>
    </div>
    <div className="isi-presentasi">{children}</div>
  </div>
}

export function TombolPresentasi({ buka, label = 'Presentasi' }: { buka: () => void; label?: string }) {
  return <button type="button" className="tombol-data" onClick={buka}>⛶ {label}</button>
}
