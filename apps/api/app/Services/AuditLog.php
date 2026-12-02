<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// SRS-02, ENT-34, NFR-04
final class AuditLog
{
    public static function append(
        string $objekJenis,
        string $objekId,
        string $aksi,
        ?array $sebelum = null,
        ?array $sesudah = null,
        ?string $oleh = null,
        ?string $ip = null,
    ): string {
        $id = (string) Str::orderedUuid();
        $pada = now();

        DB::table('audit_log')->insert([
            'id' => $id,
            'objek_jenis' => $objekJenis,
            'objek_id' => $objekId,
            'aksi' => $aksi,
            'sebelum' => $sebelum === null ? null : json_encode($sebelum, JSON_THROW_ON_ERROR),
            'sesudah' => $sesudah === null ? null : json_encode($sesudah, JSON_THROW_ON_ERROR),
            'oleh' => $oleh,
            'pada' => $pada,
            'ip' => $ip,
            'created_at' => $pada,
            'updated_at' => $pada,
            'created_by' => $oleh,
            'updated_by' => $oleh,
        ]);

        return $id;
    }
}
