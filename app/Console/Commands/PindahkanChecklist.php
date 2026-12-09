<?php

namespace App\Console\Commands;

use App\Models\CheckSheet;
use App\Models\CheckSheetItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PindahkanChecklist extends Command
{
    protected $signature = 'checksheet:pindahkan-centang {--jalankan : Tanpa ini hanya simulasi}';
    protected $description = 'Pindahkan centang dari item lama ke item check sheet hasil pecahan per line';

    public function handle()
    {
        $jalankan = $this->option('jalankan');

        // centang yang itemnya sudah tidak aktif
        $yatim = DB::table('check_sheet_checklists as c')
            ->leftJoin('check_sheet_items as i', 'i.id', '=', 'c.check_sheet_item_id')
            ->where(fn ($q) => $q->whereNull('i.id')->orWhereNotNull('i.deleted_at'))
            ->select('c.*')
            ->get();

        $this->info("Centang yatim: {$yatim->count()}");

        $pindah = 0; $gagal = 0; $bentrok = 0;

        DB::transaction(function () use ($yatim, $jalankan, &$pindah, &$gagal, &$bentrok) {
            foreach ($yatim as $c) {
                $itemLama = CheckSheetItem::withTrashed()->find($c->check_sheet_item_id);
                $sheetLama = $itemLama
                    ? CheckSheet::withTrashed()->find($itemLama->check_sheet_id)
                    : null;

                if (! $itemLama || ! $sheetLama || ! $c->line_id) { $gagal++; continue; }

                // check sheet baru: line sama + nama sama
                $sheetBaru = CheckSheet::where('line_id', $c->line_id)
                    ->where('nama_checksheet', $sheetLama->nama_checksheet)
                    ->first();

                if (! $sheetBaru) { $gagal++; continue; }

                // item baru: shift + inspection point sama
                $itemBaru = CheckSheetItem::where('check_sheet_id', $sheetBaru->id)
                    ->where('shift', $itemLama->shift)
                    ->where('inspection_point', $itemLama->inspection_point)
                    ->first();

                if (! $itemBaru) { $gagal++; continue; }

                // jangan menimpa centang yang sudah ada di item baru
                $sudahAda = DB::table('check_sheet_checklists')
                    ->where('check_sheet_item_id', $itemBaru->id)
                    ->where('line_id', $c->line_id)
                    ->where('tanggal', $c->tanggal)
                    ->exists();

                if ($sudahAda) { $bentrok++; continue; }

                if ($jalankan) {
                    DB::table('check_sheet_checklists')
                        ->where('id', $c->id)
                        ->update(['check_sheet_item_id' => $itemBaru->id]);
                }

                $pindah++;
            }
        });

        $this->info("Bisa dipindah: {$pindah} | Bentrok: {$bentrok} | Tidak ketemu pasangan: {$gagal}");
        $this->warn($jalankan ? 'SELESAI (data diubah).' : 'SIMULASI saja. Tambahkan --jalankan untuk menerapkan.');
    }
}