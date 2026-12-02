<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('check_sheet_items', function (Blueprint $table) {
            // item lama otomatis 'daily' -> tidak ada data yang berubah / hilang
            $table->string('frekuensi', 10)->default('daily')->after('method')->index();
        });
    }

    public function down(): void
    {
        Schema::table('check_sheet_items', function (Blueprint $table) {
            $table->dropIndex(['frekuensi']);
            $table->dropColumn('frekuensi');
        });
    }
};