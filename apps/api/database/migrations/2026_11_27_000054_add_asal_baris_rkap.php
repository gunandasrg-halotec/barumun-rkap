<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// CALC-09, ENT-07: identitas baris asal lintas revisi.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('baris_rincian', fn (Blueprint $t) => $t->foreignUuid('asal_baris_id')
            ->nullable()->index()->constrained('baris_rincian'));
    }

    public function down(): void
    {
        Schema::table('baris_rincian', function (Blueprint $t): void {
            $t->dropIndex(['asal_baris_id']);
            $t->dropConstrainedForeignId('asal_baris_id');
        });
    }
};
