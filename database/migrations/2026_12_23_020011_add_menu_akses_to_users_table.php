<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // null = belum diatur, semua menu boleh (user lama tidak terkunci)
        Schema::table('users', fn (Blueprint $table) => $table->json('menu_akses')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('menu_akses'));
    }
};
