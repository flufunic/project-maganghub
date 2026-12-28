<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // null = semua menu (Foreman dan SPV bawaan)
        Schema::table('jabatans', fn (Blueprint $table) => $table->json('menu_akses')->nullable());
    }

    public function down(): void
    {
        Schema::table('jabatans', fn (Blueprint $table) => $table->dropColumn('menu_akses'));
    }
};
