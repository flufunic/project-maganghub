<?php

use App\Models\CheckSheetPengiriman;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tabel = (new CheckSheetPengiriman)->getTable();

        // '' = semua shift (baris lama), '-' = item tanpa shift, selain itu nilai shift
        if (! Schema::hasColumn($tabel, 'shift')) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->string('shift', 20)->default('')->after('check_sheet_id');
            });
        }

        $indexAda = collect(DB::select("SHOW INDEX FROM `{$tabel}`"));

        // buang unique lama (minggu_mulai + check_sheet_id), apa pun namanya
        $uniqueLama = $indexAda
            ->where('Non_unique', 0)
            ->where('Key_name', '!=', 'PRIMARY')
            ->groupBy('Key_name')
            ->filter(fn ($kolom) => $kolom->pluck('Column_name')->sort()->values()->all()
                === ['check_sheet_id', 'minggu_mulai'])
            ->keys();

        foreach ($uniqueLama as $nama) {
            DB::statement("ALTER TABLE `{$tabel}` DROP INDEX `{$nama}`");
        }

        $namaBaru = "{$tabel}_minggu_mulai_check_sheet_id_shift_unique";

        if (! $indexAda->contains(fn ($i) => $i->Key_name === $namaBaru)) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->unique(['minggu_mulai', 'check_sheet_id', 'shift']);
            });
        }
    }

    public function down(): void
    {
        $tabel = (new CheckSheetPengiriman)->getTable();

        Schema::table($tabel, function (Blueprint $table) use ($tabel) {
            $table->dropUnique("{$tabel}_minggu_mulai_check_sheet_id_shift_unique");
        });

        Schema::table($tabel, function (Blueprint $table) {
            $table->dropColumn('shift');
            $table->unique(['minggu_mulai', 'check_sheet_id']);
        });
    }
};