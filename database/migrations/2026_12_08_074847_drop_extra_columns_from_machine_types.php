<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Buang kolom data tambahan (merk, negara, tahun, supplier, kontak, dll).
 * machine_types sekarang hanya berisi data QMOS.
 */
return new class extends Migration
{
    private array $cols = [
        'merk', 'model_type', 'electric_consumption', 'negara_pembuat',
        'tahun_pembuatan', 'start_operasional', 'supplier_name',
        'supplier_active', 'supplier_repair', 'secondtier',
        'kontak_person', 'keterangan', 'panel_monitor_kwh',
    ];

    public function up(): void
    {
        $ada = array_values(array_filter($this->cols, fn ($c) => Schema::hasColumn('machine_types', $c)));

        if ($ada) {
            Schema::table('machine_types', function (Blueprint $t) use ($ada) {
                $t->dropColumn($ada);
            });
        }
    }

    public function down(): void
    {
        Schema::table('machine_types', function (Blueprint $t) {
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
        });
    }
};