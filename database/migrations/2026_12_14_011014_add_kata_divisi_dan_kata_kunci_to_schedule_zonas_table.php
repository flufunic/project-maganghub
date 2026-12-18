<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ISI FILE MIGRATION (hasil `php artisan make:migration ...`) dengan kode ini, menggantikan seluruh isinya.
 *
 * Menambah dua kolom di schedule_zonas:
 *  - kata_divisi : kata yang dicocokkan dengan DIVISI pelapor di RRF   (contoh: "headrest", "sewing")
 *  - kata_kunci  : kata yang dicocokkan dengan LOKASI / nama mesin RRF (contoh: "d52, d14, d74")
 * Aman dijalankan walau salah satu kolom sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('schedule_zonas', 'kata_divisi')) {
            Schema::table('schedule_zonas', function (Blueprint $table) {
                $table->text('kata_divisi')->nullable()->after('nama_line');
            });
        }

        if (!Schema::hasColumn('schedule_zonas', 'kata_kunci')) {
            Schema::table('schedule_zonas', function (Blueprint $table) {
                $table->text('kata_kunci')->nullable()->after('nama_line');
            });
        }
    }

    public function down(): void
    {
        foreach (['kata_divisi', 'kata_kunci'] as $kolom) {
            if (Schema::hasColumn('schedule_zonas', $kolom)) {
                Schema::table('schedule_zonas', function (Blueprint $table) use ($kolom) {
                    $table->dropColumn($kolom);
                });
            }
        }
    }
};