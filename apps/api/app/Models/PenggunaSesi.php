<?php

namespace App\Models;

use App\Auth\Peran;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

// ENT-02, SRS-05..07
final class PenggunaSesi extends User
{
    use HasApiTokens, HasUuids;

    protected $table = 'pengguna_sesi';

    protected $fillable = ['pdo_user_id', 'nama', 'email', 'peran', 'unit_refs', 'diperbarui_pada'];

    protected function casts(): array
    {
        return ['unit_refs' => 'array', 'diperbarui_pada' => 'immutable_datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::orderedUuid();
    }

    public function punyaAksesSemuaUnit(): bool
    {
        return Peran::tryFrom($this->peran)?->punyaAksesSemuaUnit() ?? false;
    }

    public function cakupanBasi(): bool
    {
        return $this->diperbarui_pada->lte(now()->subHour());
    }
}
