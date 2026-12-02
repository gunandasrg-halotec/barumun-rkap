<?php

namespace App\Models\Concerns;

use App\Models\PenggunaSesi;
use Illuminate\Database\Eloquent\Builder;

// SRS-07: pasang pada model berkolom unit_id saat modelnya ditambahkan.
trait MembatasiUnit
{
    protected static function bootMembatasiUnit(): void
    {
        static::addGlobalScope('unit_access', function (Builder $query): void {
            $pengguna = auth()->user();

            if ($pengguna instanceof PenggunaSesi && $pengguna->punyaAksesSemuaUnit()) {
                return;
            }

            $query->whereIn($query->getModel()->qualifyColumn('unit_id'),
                $pengguna instanceof PenggunaSesi ? ($pengguna->unit_refs ?? []) : []);
        });
    }
}
