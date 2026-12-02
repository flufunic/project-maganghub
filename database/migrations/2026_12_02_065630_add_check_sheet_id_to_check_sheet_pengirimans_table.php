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

        // 1. kolom baru
        if (! Schema::hasColumn($tabel, 'check_sheet_id')) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->foreignId('check_sheet_id')
                    ->nullable()
                    ->after('divisi_id')
                    ->constrained('check_sheets')
                    ->nullOnDelete();
            });
        }

        // 2. pastikan divisi_id punya index sendiri (kalau FK-nya butuh)
        $indexAda = collect(DB::select("SHOW INDEX FROM `{$tabel}`"));

        $punyaIndexDivisi = $indexAda->contains(
            fn ($i) => $i->Column_name === 'divisi_id' && (int) $i->Seq_in_index === 1
        );

        if (! $punyaIndexDivisi) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->index('divisi_id');
            });
        }

        // 3. buang unique lama yang berisi minggu_mulai + divisi_id (apa pun namanya)
        $uniqueLama = $indexAda
            ->where('Non_unique', 0)
            ->where('Key_name', '!=', 'PRIMARY')
            ->groupBy('Key_name')
            ->filter(function ($kolom) {
                $nama = $kolom->pluck('Column_name')->sort()->values()->all();

                return $nama === ['divisi_id', 'minggu_mulai'];
            })
            ->keys();

        foreach ($uniqueLama as $nama) {
            DB::statement("ALTER TABLE `{$tabel}` DROP INDEX `{$nama}`");
        }

        // 4. unique baru: 1 check sheet per minggu
        $sudahAdaBaru = $indexAda->contains(
            fn ($i) => $i->Key_name === "{$tabel}_minggu_mulai_check_sheet_id_unique"
        );

        if (! $sudahAdaBaru) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->unique(['minggu_mulai', 'check_sheet_id']);
            });
        }
    }

    public function down(): void
    {
        $tabel = (new CheckSheetPengiriman)->getTable();

        Schema::table($tabel, function (Blueprint $table) use ($tabel) {
            $table->dropUnique("{$tabel}_minggu_mulai_check_sheet_id_unique");
        });

        Schema::table($tabel, function (Blueprint $table) {
            $table->dropConstrainedForeignId('check_sheet_id');
        });
    }
};