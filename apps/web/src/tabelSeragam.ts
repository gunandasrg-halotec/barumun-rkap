import { useEffect } from 'react'

// SRS-04, S1-12: gaya tabel seragam — baris data selang-seling dihitung per tabel dan
// hanya dari baris data; baris judul kelompok dan baris total dilewati, hitungan berlanjut
// di bawahnya (acuan `stripeTables()` pada mockup v0.1).
export const KELAS_LEWATI = ['grup-anggaran', 'baris-total', 'baris-terpilih']

export const KELAS_ZEBRA = 'baris-selang'

export function terapkanZebra(akar: ParentNode): void {
  for (const tbody of akar.querySelectorAll('table > tbody')) {
    let indeks = 0
    for (const baris of Array.from((tbody as HTMLTableSectionElement).rows)) {
      if (KELAS_LEWATI.some(kelas => baris.classList.contains(kelas))) {
        baris.classList.remove(KELAS_ZEBRA)

        continue
      }
      baris.classList.toggle(KELAS_ZEBRA, indeks % 2 === 1)
      indeks += 1
    }
  }
}

/** Dipasang sekali di akar aplikasi; tabel baru ikut tergaris tanpa kode per layar. */
export function useZebraTabel(): void {
  useEffect(() => {
    let dijadwalkan = false
    const jalankan = () => {
      dijadwalkan = false
      terapkanZebra(document.body)
    }
    const pengamat = new MutationObserver(() => {
      if (dijadwalkan) return
      dijadwalkan = true
      queueMicrotask(jalankan)
    })
    jalankan()
    pengamat.observe(document.body, { childList: true, subtree: true })
    return () => pengamat.disconnect()
  }, [])
}
