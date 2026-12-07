<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pengganti sel input di sheet "Data base": D2 (920), D3 (33), target 99% / 98% / 20.
        Schema::create('mtc_weekly_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('tahun');
            $t->unsignedTinyInteger('bulan');
            $t->string('plant', 100)->default('SC-2 Lantai 1');
            $t->unsignedInteger('jumlah_mesin')->default(33);
            $t->unsignedSmallInteger('waktu_normal')->default(920);      // menit kerja normal per hari
            $t->decimal('target_eff_mesin', 5, 2)->default(99);
            $t->decimal('target_eff_waktu', 5, 2)->default(98);
            $t->decimal('target_mttr', 8, 2)->default(20);               // menit
            $t->json('hari_libur')->nullable();                          // null = Minggu otomatis libur
            $t->timestamps();

            $t->unique(['tahun', 'bulan']);
        });

        // Teks / angka manual per minggu (minggu 0 = catatan satu bulan penuh).
        Schema::create('mtc_weekly_notes', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('tahun');
            $t->unsignedTinyInteger('bulan');
            $t->unsignedTinyInteger('minggu');                           // 0..5
            $t->unsignedBigInteger('cost_overtime')->default(0);
            $t->json('data')->nullable();
            $t->timestamps();

            $t->unique(['tahun', 'bulan', 'minggu']);
        });

        // Klasifikasi penyebab kerusakan per RRF (baris 11-17 sheet "Data base").
        Schema::create('rrf_klasifikasis', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('rrf_id')->unique();
            $t->string('kategori', 30);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rrf_klasifikasis');
        Schema::dropIfExists('mtc_weekly_notes');
        Schema::dropIfExists('mtc_weekly_settings');
    }
};