<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jabatans', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 50)->unique();
            $table->string('role', 20); // tingkat akses: admin / pimpinan
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('plant', 20)->default('SC2');
            $table->foreignId('jabatan_id')->nullable()->constrained('jabatans');
        });

        foreach (['Foreman' => 'admin', 'SPV' => 'pimpinan'] as $nama => $role) {
            $id = DB::table('jabatans')->insertGetId(compact('nama', 'role') + ['created_at' => now(), 'updated_at' => now()]);
            DB::table('users')->where('role', $role)->update(['jabatan_id' => $id]);
        }

        // SPV yang aksesnya sudah pernah disimpan: tambahkan menu pimpinan
        foreach (DB::table('users')->where('role', 'pimpinan')->whereNotNull('menu_akses')->get() as $u) {
            $akses = array_merge(json_decode($u->menu_akses, true) ?? [], ['approval', 'checksheet-mingguan', 'users']);
            DB::table('users')->where('id', $u->id)->update(['menu_akses' => json_encode(array_values(array_unique($akses)))]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('jabatan_id');
            $table->dropColumn('plant');
        });
        Schema::dropIfExists('jabatans');
    }
};
