<?php

namespace App\Console\Commands;

use App\Models\Machine;
use App\Models\MachineCategory;
use App\Models\MachineType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class QmosResetCommand extends Command
{
    protected $signature = 'qmos:reset {--force : Lewati pertanyaan konfirmasi}';

    protected $description = 'HAPUS PERMANEN semua data mesin (unit, jenis, kategori, zona, data tambahan). Tabel lain tidak disentuh.';

    public function handle(): int
    {
        $unit  = Machine::withTrashed()->count();
        $jenis = MachineType::withTrashed()->count();
        $kat   = MachineCategory::count();

        $this->warn("Akan menghapus PERMANEN: {$unit} unit, {$jenis} jenis, {$kat} kategori (termasuk zona & data tambahan).");

        if (!$this->option('force') && !$this->confirm('Yakin hapus semuanya?')) {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        Schema::disableForeignKeyConstraints();
        Machine::truncate();          // truncate = hapus beneran, bukan soft delete
        MachineType::truncate();
        MachineCategory::truncate();
        Schema::enableForeignKeyConstraints();

        $this->info('Selesai. Data mesin kosong; jalankan Sinkron QMOS / Import CSV untuk mengisi ulang.');

        return self::SUCCESS;
    }
}