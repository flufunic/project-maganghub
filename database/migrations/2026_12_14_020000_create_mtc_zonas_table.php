<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('mtc_zonas')) {
            Schema::create('mtc_zonas', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 20)->unique();
                $table->string('divisi', 100);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mtc_zonas');
    }
};
