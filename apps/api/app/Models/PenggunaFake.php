<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

// SRS-05: fixture autentikasi lokal/CI.
final class PenggunaFake extends Model
{
    use HasUuids;

    protected $table = 'pengguna_fake';

    protected $fillable = ['email', 'nama', 'kata_sandi', 'peran', 'unit_refs', 'aktif'];

    protected $hidden = ['kata_sandi'];

    protected function casts(): array
    {
        return ['unit_refs' => 'array', 'aktif' => 'boolean'];
    }

    public function identitas(): array
    {
        return [
            'nama' => $this->nama,
            'email' => $this->email,
            'peran' => $this->peran,
            'unit_refs' => $this->unit_refs,
        ];
    }
}
