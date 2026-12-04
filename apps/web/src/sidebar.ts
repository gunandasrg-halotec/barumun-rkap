import { useCallback, useEffect, useState } from 'react'

// NFR-12, SRS-04: pilihan sidebar disimpan di peramban (`rkap.sideOff`), bukan di server.
export const KUNCI_SIDEBAR = 'rkap.sideOff'

function baca(): boolean {
  try {
    return window.localStorage.getItem(KUNCI_SIDEBAR) === '1'
  } catch {
    return false
  }
}

function tulis(sembunyi: boolean): void {
  try {
    window.localStorage.setItem(KUNCI_SIDEBAR, sembunyi ? '1' : '0')
  } catch {
    // Peramban tanpa penyimpanan lokal tetap dapat memakai tombol untuk sesi ini.
  }
}

/** Pintasan tidak aktif saat fokus berada di kolom isian (NFR-12). */
export function pintasanSidebar(e: KeyboardEvent): boolean {
  if (!(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 'b') return false
  const fokus = e.target as HTMLElement | null
  if (fokus && (/^(INPUT|TEXTAREA|SELECT)$/.test(fokus.tagName) || fokus.isContentEditable)) return false

  return true
}

export function useSidebar(): { sembunyi: boolean; alihkan: () => void } {
  const [sembunyi, aturSembunyi] = useState(baca)
  const alihkan = useCallback(() => aturSembunyi(x => {
    tulis(!x)

    return !x
  }), [])

  useEffect(() => {
    const tekan = (e: KeyboardEvent) => {
      if (!pintasanSidebar(e)) return
      e.preventDefault()
      alihkan()
    }
    document.addEventListener('keydown', tekan)

    return () => document.removeEventListener('keydown', tekan)
  }, [alihkan])

  return { sembunyi, alihkan }
}
