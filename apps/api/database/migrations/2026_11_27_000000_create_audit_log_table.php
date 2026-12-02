<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ENT-34, NFR-04: larang perubahan dan penghapusan audit langsung di PostgreSQL.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('objek_jenis');
            $table->uuid('objek_id');
            $table->string('aksi');
            $table->jsonb('sebelum')->nullable();
            $table->jsonb('sesudah')->nullable();
            $table->uuid('oleh')->nullable();
            $table->timestampTz('pada');
            $table->ipAddress('ip')->nullable();
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_log_jaga_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Riwayat audit hanya boleh ditambah' USING ERRCODE = '55000';
            END;
            $$;
            CREATE TRIGGER audit_log_append_only
                BEFORE UPDATE OR DELETE OR TRUNCATE ON audit_log
                FOR EACH STATEMENT EXECUTE FUNCTION audit_log_jaga_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
        DB::unprepared('DROP FUNCTION IF EXISTS audit_log_jaga_append_only()');
    }
};
