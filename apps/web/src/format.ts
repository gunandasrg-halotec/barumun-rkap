// NFR-02, SRS-04: format nilai dari API tanpa menghitung ulang anggaran.
const angka = new Intl.NumberFormat('id-ID')
const rupiah = new Intl.NumberFormat('id-ID', {
  style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
})
const ton0 = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
const ton1 = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })

export const formatAngka = (nilai: number) => angka.format(nilai)
export const formatRupiah = (nilai: number | bigint) => rupiah.format(nilai)

/**
 * S2-03, FR-LAP-01: satu aturan desimal untuk tonase di seluruh aplikasi —
 * 1 desimal, dan tanpa desimal mulai 1.000 ton agar angka besar tetap terbaca.
 * Masukan selalu dalam kg (satuan API, ENT-14/SRS-30).
 */
export function formatTon(kg: number): string {
  const ton = kg / 1000

  return Math.abs(ton) >= 1000 ? ton0.format(ton) : ton1.format(ton)
}

/**
 * S2-16, ENT-14: nilai desimal API (`numeric(20,6)`, mis. `3020.000000`) dipakai
 * sebagai isi kotak isian `type="number"` tanpa nol di belakang koma (`3020`,
 * `2.5` tetap `2.5`). Nilai yang bukan angka dikembalikan apa adanya.
 */
export function nilaiIsian(nilai: string | number | null | undefined): string {
  if (nilai == null || nilai === '') return ''
  const teks = String(nilai)
  if (!/^-?\d+(\.\d+)?$/.test(teks)) return teks
  const bilangan = Number(teks)

  return Number.isFinite(bilangan) ? String(bilangan) : teks
}
