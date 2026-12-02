<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ENT-31, NFR-10
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_call_log', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('server');
            $table->string('tool');
            $table->jsonb('argumen');
            $table->unsignedInteger('durasi_ms');
            $table->string('status');
            $table->string('pesan_galat')->nullable();
            $table->timestampTz('pada');
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->index(['server', 'status', 'pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_call_log');
    }
};
