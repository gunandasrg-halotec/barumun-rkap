<?php

namespace App\Domain\Hitung;

/**
 * CALC-01, SRS-10 — jembatan aman dari nilai PHP ke brick/math.
 *
 * `BigNumber::of()` hanya menerima `BigNumber|int|string`. Float yang masuk ke sana dikonversi
 * secara implisit menjadi int, sehingga **0,81435 menjadi 0** tanpa pengecualian apa pun — hanya
 * sebuah notice "Implicit conversion from float ... loses precision". Pembacaan Excel dan badan
 * permintaan JSON keduanya menghasilkan float, jadi setiap pecahan dari sumber itu diam-diam
 * terpotong sebelum dihitung.
 *
 * Konversinya memakai representasi terpendek yang bolak-balik sama persis (`serialize_precision`
 * bawaan PHP, −1), bukan pembulatan sewenang-wenang: nilai float yang sama akan menghasilkan
 * desimal yang sama setiap kali.
 */
final class Desimal
{
    /** Kembalikan nilai yang aman dilewatkan ke BigDecimal/BigRational/BigInteger::of(). */
    public static function aman(mixed $nilai): mixed
    {
        if (! is_float($nilai)) {
            return $nilai;
        }
        if (! is_finite($nilai)) {
            throw new GalatHitung('ERR-HIT-01', 'Nilai desimal tidak terhingga.');
        }

        // var_export memakai serialize_precision; notasi eksponen tetap dipahami brick/math.
        return var_export($nilai, true);
    }

    /** Sama seperti aman(), untuk seluruh isi larik (mis. bobot bulanan). */
    public static function semua(array $nilai): array
    {
        return array_map(self::aman(...), $nilai);
    }
}
