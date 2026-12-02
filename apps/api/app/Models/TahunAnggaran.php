<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// ENT-01
final class TahunAnggaran extends Model
{
    protected $table = 'tahun_anggaran';

    public $incrementing = false;

    protected $keyType = 'string';

    public static function idUntuk(int $tahun): string
    {
        return self::query()->where('tahun', $tahun)->firstOrFail()->id;
    }
}
