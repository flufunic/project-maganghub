<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('mtc_repairs', function (Blueprint $table) {
            $table->string('sumber', 20)->default('qmos')->index();
        });

        // Baris impor Excel yang sudah ada (kalau ada) ditandai
        DB::table('mtc_repairs')
            ->where('qmos_repair_id', '>=', 900000000)
            ->update(['sumber' => 'excel']);
    }

    public function down(): void
    {
        Schema::table('mtc_repairs', function (Blueprint $table) {
            $table->dropColumn('sumber');
        });
    }
};
