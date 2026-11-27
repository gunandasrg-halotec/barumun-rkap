<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ENT-27, SRS-25, FR-APR-03.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persetujuan_log', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('rkap_versi_id')->constrained('rkap_versi')->restrictOnDelete();
            $t->unsignedInteger('putaran');
            $t->string('aksi', 20);
            $t->string('peran', 40);
            $t->uuid('pengguna_id');
            $t->string('pengguna_nama');
            $t->text('alasan')->nullable();
            $t->timestampTz('pada', 6);
            $t->timestampsTz();
            $t->uuid('created_by');
            $t->uuid('updated_by');
            $t->index(['rkap_versi_id', 'putaran']);
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX rkap_versi_satu_berlaku ON rkap_versi (tahun_anggaran_id) WHERE status = 'disahkan';
            CREATE UNIQUE INDEX persetujuan_log_satu_setuju_peran ON persetujuan_log (rkap_versi_id, putaran, peran) WHERE aksi = 'setuju';
            CREATE TRIGGER persetujuan_log_append_only
                BEFORE UPDATE OR DELETE OR TRUNCATE ON persetujuan_log
                FOR EACH STATEMENT EXECUTE FUNCTION audit_log_jaga_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('persetujuan_log');
        DB::statement('DROP INDEX IF EXISTS rkap_versi_satu_berlaku');
    }
};
