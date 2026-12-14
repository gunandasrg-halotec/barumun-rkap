// S2-15, BR-TRK-01, K-36 — satu tempat untuk menentukan jenis unit dari kode PDO.
// Kode unit PDO dicocokkan tanpa memandang huruf besar/kecil: PDO menulis `KP-TERNAK` dan
// `SS-RPL`, sedangkan dokumen dan fixture menulis `KP-Ternak`. Aturan yang sama ditulis ulang
// di API pada `apps/api/app/Domain/UnitRkap.php`; keduanya harus berubah bersama.

export type JenisUnit = 'ho' | 'ternak' | 'proyek' | 'kebun'

export function jenisUnit(kode: string): JenisUnit {
  const k = kode.trim().toUpperCase()
  if (k === 'HO') return 'ho'
  if (k.endsWith('-TERNAK')) return 'ternak'
  if (k.endsWith('-RPL') || k.startsWith('RPL-')) return 'proyek'
  return 'kebun'
}

/** Unit penghasil TBS: bukan HO, bukan unit ternak, bukan proyek tanam ulang. */
export const penghasilTbs = (kode: string) => jenisUnit(kode) === 'kebun'

/** Kebun yang punya unit penghasil TBS aktif — dasar tampil/tidaknya harga TBS (ENT-14, K-37). */
export const kebunPenghasilTbs = (kebun: { units: { code: string; is_active?: boolean }[] }) =>
  kebun.units.some(u => u.is_active !== false && penghasilTbs(u.code))

/**
 * K-44: unit PDO yang bukan unit RKAP. SS-RPL (tanam ulang Sosa) berakhir 31 Des 2026; TBM I Sosa
 * dianggarkan di unit SS. Sama dengan `UnitRkap::BUKAN_UNIT_RKAP` di API.
 */
export const BUKAN_UNIT_RKAP = ['SS-RPL']
export const dipakaiRkap = (kode: string) => !BUKAN_UNIT_RKAP.includes(kode.trim().toUpperCase())

/**
 * Peran yang mengisi data agronomi dan menyusun anggaran unit seperti Manajer Kebun. Staff Agronomi
 * adalah peran tambahan RKAP (tidak ada di PDO), berakses semua unit seperti Manajer Kebun.
 */
export const PERAN_AGRONOMI = ['MANAJER_KEBUN', 'STAFF_AGRONOMI']

/** Peran PDO yang berkedudukan di HO dan berakses semua unit (sama dengan `Peran::punyaAksesSemuaUnit`). */
export const PERAN_SEMUA_UNIT = ['MANAJER_KEBUN', 'MANAJER_KEUANGAN', 'DIREKTUR_OPERASIONAL', 'DIREKTUR_KEUANGAN',
  'ADMIN', 'STAFF_KEUANGAN', 'STAFF_PURCHASING', 'STAFF_AGRONOMI']
