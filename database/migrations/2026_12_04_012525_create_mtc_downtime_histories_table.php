<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data downtime bulanan SEBELUM sistem RRF dipakai (dari Excel "Down Time Mesin SC2").
 * zona: 'ALL' (total tanpa pecahan zona, mis. 2025), '1', '2', '3 & 4', '5',
 *       'ALL_TARGET' (hanya untuk menyimpan target total sebulan).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('mtc_downtime_histories', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('tahun');
            $t->unsignedTinyInteger('bulan');
            $t->string('zona', 10);
            $t->unsignedInteger('menit')->default(0);
            $t->unsignedInteger('frekuensi')->nullable();
            $t->unsignedInteger('target')->nullable();   // target menit sebulan
            $t->timestamps();

            $t->unique(['tahun', 'bulan', 'zona']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mtc_downtime_histories');
    }
};