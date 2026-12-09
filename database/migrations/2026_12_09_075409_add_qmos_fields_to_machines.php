<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $t) {
            $t->unsignedBigInteger('qmos_machine_id')->nullable()->after('qmos_no')->index();
            $t->string('tipe_mesin')->nullable()->after('nama_mesin');
            $t->string('brand')->nullable()->after('tipe_mesin');
            $t->string('post_no')->nullable()->after('brand');
            $t->string('line')->nullable()->after('post_no');
            $t->string('placement_status')->nullable()->after('line');
            $t->boolean('is_active')->default(true)->after('placement_status');
        });

        Schema::table('machine_types', function (Blueprint $t) {
            $t->string('divisi_kode', 20)->nullable()->after('divisi');
            $t->string('tipe_mesin')->nullable()->after('nama_alat');
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $t) {
            $t->dropColumn(['qmos_machine_id', 'tipe_mesin', 'brand', 'post_no', 'line', 'placement_status', 'is_active']);
        });
        Schema::table('machine_types', function (Blueprint $t) {
            $t->dropColumn(['divisi_kode', 'tipe_mesin']);
        });
    }
};