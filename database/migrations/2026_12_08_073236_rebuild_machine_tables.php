<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BUANG tabel lama, bangun ulang mengikuti struktur QMOS.
 * SEMUA DATA machines & machine_types LAMA HILANG (termasuk data uji coba).
 *
 * CSV QMOS:  No. | Plant | Divisi | Kategori | No. Asset | Urutan asset | No Mesin | Nama Mesin
 *
 *  machine_categories : Kategori (MACHINE, TFF, ...)
 *  machine_types      : 1 baris per (Plant + No. Asset)  -> data level asset + data tambahan manual
 *  machines           : 1 baris per baris QMOS (unit)    -> No., Urutan asset, No Mesin, Nama Mesin + zona manual
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('machines');
        Schema::dropIfExists('machine_types');
        Schema::dropIfExists('machine_categories');
        Schema::enableForeignKeyConstraints();

        Schema::create('machine_categories', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 100)->unique();      // Kategori QMOS
            $t->timestamps();
        });

        Schema::create('machine_types', function (Blueprint $t) {
            $t->id();

            // ---- dari QMOS ----
            $t->string('plant', 20)->default('');
            $t->string('divisi')->nullable();
            $t->foreignId('machine_category_id')->nullable()
                ->constrained('machine_categories')->nullOnDelete();
            $t->string('no_asset', 50);
            $t->string('nama_alat');
            $t->unsignedInteger('qty')->default(0);         // dihitung otomatis
            $t->string('no_kontrol_raw')->nullable();       // rentang No Mesin, dihitung otomatis
            $t->timestamp('qmos_synced_at')->nullable();

            // ---- diisi manual di aplikasi (tidak ditimpa sinkron) ----
            $t->string('merk')->nullable();
            $t->string('model_type')->nullable();
            $t->string('electric_consumption')->nullable();
            $t->string('negara_pembuat')->nullable();
            $t->unsignedSmallInteger('tahun_pembuatan')->nullable();
            $t->unsignedSmallInteger('start_operasional')->nullable();
            $t->string('supplier_name')->nullable();
            $t->boolean('supplier_active')->default(false);
            $t->boolean('supplier_repair')->default(false);
            $t->string('secondtier')->nullable();
            $t->string('kontak_person')->nullable();
            $t->string('keterangan')->nullable();
            $t->string('panel_monitor_kwh')->nullable();

            $t->timestamps();
            $t->softDeletes();

            $t->unique(['plant', 'no_asset'], 'machine_types_plant_asset_unique');
        });

        Schema::create('machines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('machine_type_id')->constrained('machine_types')->cascadeOnDelete();

            // ---- dari QMOS ----
            $t->unsignedInteger('qmos_no')->nullable();     // kolom "No."
            $t->unsignedInteger('urutan')->nullable();      // kolom "Urutan asset"
            $t->string('no_kontrol', 100)->unique();        // kolom "No Mesin"
            $t->string('nama_mesin')->nullable();           // kolom "Nama Mesin"
            $t->string('barcode', 100)->nullable()->index();
            $t->unsignedSmallInteger('tahun')->nullable();  // diambil dari pola No Mesin
            $t->timestamp('qmos_synced_at')->nullable();

            // ---- manual ----
            $t->string('zona', 20)->nullable()->index();

            $t->timestamps();
            $t->softDeletes();

            $t->index(['machine_type_id', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('machines');
        Schema::dropIfExists('machine_types');
        Schema::dropIfExists('machine_categories');
        Schema::enableForeignKeyConstraints();
    }
};