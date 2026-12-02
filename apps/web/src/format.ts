// NFR-02, SRS-04: format nilai dari API tanpa menghitung ulang anggaran.
const angka = new Intl.NumberFormat('id-ID')
const rupiah = new Intl.NumberFormat('id-ID', {
  style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
})

export const formatAngka = (nilai: number) => angka.format(nilai)
export const formatRupiah = (nilai: number | bigint) => rupiah.format(nilai)
