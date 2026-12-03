<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// ENT-33: nilai awal ditetapkan migrasi.
final class Pengaturan
{
    public static function nilai(string $kunci): string
    {
        return DB::table('pengaturan')->where('kunci', $kunci)->soleValue('nilai');
    }
}
