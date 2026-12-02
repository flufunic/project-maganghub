<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rrf_analyses', function (Blueprint $table) {
            // Tabel "Analisa 4M": [{kategori, potensi, std, act, hasil (O/X)}, ...]
            $table->json('cek_4m')->nullable()->after('temporary_action');
        });
    }

    public function down(): void
    {
        Schema::table('rrf_analyses', function (Blueprint $table) {
            $table->dropColumn('cek_4m');
        });
    }
};