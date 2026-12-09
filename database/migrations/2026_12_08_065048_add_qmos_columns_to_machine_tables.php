<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // machine_types = 1 baris per "No. Asset" QMOS
        Schema::table('machine_types', function (Blueprint $table) {
            $table->string('plant', 20)->nullable();
            $table->string('divisi')->nullable();
            $table->string('kategori')->nullable();
            $table->string('no_asset', 50)->nullable();
            $table->timestamp('qmos_synced_at')->nullable();

            $table->unique(['plant', 'no_asset'], 'machine_types_plant_asset_unique');
        });

        // machines = 1 baris per "No Mesin" QMOS (kolom no_kontrol = No Mesin, barcode = barcode QMOS)
        Schema::table('machines', function (Blueprint $table) {
            $table->unsignedInteger('urutan')->nullable();
            $table->string('nama_mesin')->nullable();
            $table->unsignedSmallInteger('tahun')->nullable();
            $table->timestamp('qmos_synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn(['urutan', 'nama_mesin', 'tahun', 'qmos_synced_at']);
        });

        Schema::table('machine_types', function (Blueprint $table) {
            $table->dropUnique('machine_types_plant_asset_unique');
            $table->dropColumn(['plant', 'divisi', 'kategori', 'no_asset', 'qmos_synced_at']);
        });
    }
};