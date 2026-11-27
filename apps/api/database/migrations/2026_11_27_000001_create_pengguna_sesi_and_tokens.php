<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ENT-02, SRS-05
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengguna_sesi', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('pdo_user_id')->unique();
            $table->string('nama');
            $table->string('email');
            $table->string('peran');
            $table->jsonb('unit_refs');
            $table->timestampTz('diperbarui_pada')->index();
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('pengguna_sesi');
    }
};
