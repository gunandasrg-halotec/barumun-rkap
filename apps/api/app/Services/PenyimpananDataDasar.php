<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// ENT-09..14, ENT-34: simpan data dan jejak perubahan secara atomik.
final class PenyimpananDataDasar
{
    public function simpan(string $tabel, Builder $pencarian, array $data, Request $request, bool $harusAda = false): array
    {
        try {
            return DB::transaction(function () use ($tabel, $pencarian, $data, $request, $harusAda): array {
                $lama = $pencarian->lockForUpdate()->first();
                abort_if($harusAda && ! $lama, 404);
                $oleh = $request->user()->pdo_user_id;
                $id = $lama->id ?? (string) Str::orderedUuid();
                $data = [...$data, 'updated_at' => now(), 'updated_by' => $oleh];
                if ($lama) {
                    DB::table($tabel)->where('id', $id)->update($data);
                } else {
                    DB::table($tabel)->insert([...$data, 'id' => $id, 'created_at' => now(), 'created_by' => $oleh]);
                }
                $baru = $this->baris(DB::table($tabel)->where('id', $id)->first());
                AuditLog::append($tabel, $id, $lama ? 'ubah' : 'buat', $lama ? $this->baris($lama) : null, $baru, $oleh, $request->ip());

                return $baru;
            });
        } catch (QueryException $e) {
            abort_if(in_array($e->getCode(), ['23503', '23505'], true), 409, 'Data berbenturan dengan referensi yang ada.');
            throw $e;
        }
    }

    public function hapus(string $tabel, string $id, Request $request): void
    {
        try {
            DB::transaction(function () use ($tabel, $id, $request): void {
                $query = DB::table($tabel)->where('id', $id);
                $lama = $query->lockForUpdate()->first();
                abort_unless($lama, 404);
                $query->delete();
                AuditLog::append($tabel, $id, 'hapus', $this->baris($lama), null, $request->user()->pdo_user_id, $request->ip());
            });
        } catch (QueryException $e) {
            abort_if($e->getCode() === '23503', 409, 'Data masih dipakai oleh referensi lain.');
            throw $e;
        }
    }

    public function baris(object $row): array
    {
        $data = (array) $row;
        if (isset($data['sinonim'])) {
            $data['sinonim'] = json_decode($data['sinonim'], true, flags: JSON_THROW_ON_ERROR);
        }

        return $data;
    }
}
