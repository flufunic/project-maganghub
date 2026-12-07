<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Weekly report dipisah per lantai:
 *   Lantai 1 = zona 1 (Headrest), 2 (Saidan), 5 (Utility)
 *   Lantai 2 = zona 3 dan 4 (Sewing)
 * Data lama (yang dibuat sebelum migration ini) otomatis menjadi Lantai 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mtc_weekly_settings', function (Blueprint $t) {
            $t->unsignedTinyInteger('lantai')->default(1)->after('bulan');
        });

        Schema::table('mtc_weekly_settings', function (Blueprint $t) {
            $t->dropUnique(['tahun', 'bulan']);
            $t->unique(['tahun', 'bulan', 'lantai']);
        });

        Schema::table('mtc_weekly_notes', function (Blueprint $t) {
            $t->unsignedTinyInteger('lantai')->default(1)->after('bulan');
        });

        Schema::table('mtc_weekly_notes', function (Blueprint $t) {
            $t->dropUnique(['tahun', 'bulan', 'minggu']);
            $t->unique(['tahun', 'bulan', 'lantai', 'minggu']);
        });
    }

    public function down(): void
    {
        Schema::table('mtc_weekly_notes', function (Blueprint $t) {
            $t->dropUnique(['tahun', 'bulan', 'lantai', 'minggu']);
            $t->unique(['tahun', 'bulan', 'minggu']);
            $t->dropColumn('lantai');
        });

        Schema::table('mtc_weekly_settings', function (Blueprint $t) {
            $t->dropUnique(['tahun', 'bulan', 'lantai']);
            $t->unique(['tahun', 'bulan']);
            $t->dropColumn('lantai');
        });
    }
};