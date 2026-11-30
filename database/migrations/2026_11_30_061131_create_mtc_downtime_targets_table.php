<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mtc_downtime_targets', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->string('zona', 10);                 // "1", "2", "3 & 4", "5"
            $table->unsignedInteger('target_awal');     // menit, hari ke-1
            $table->unsignedInteger('target_akhir');    // menit, hari terakhir bulan itu
            $table->timestamps();

            $table->unique(['tahun', 'bulan', 'zona']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mtc_downtime_targets');
    }
};