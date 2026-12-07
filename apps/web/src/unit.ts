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
