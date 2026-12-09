<?php

namespace App\Console\Commands;

use App\Support\QmosClient;
use App\Support\QmosSync;
use Illuminate\Console\Command;
use Throwable;

class QmosSyncCommand extends Command
{
    protected $signature = 'qmos:sync
        {--file= : Path file CSV QMOS (kalau kosong, data diambil dari API QMOS)}
        {--prune : Soft delete unit yang sudah tidak ada di QMOS (hanya pakai kalau data QMOS lengkap)}';

    protected $description = 'Sinkronisasi data mesin dari QMOS (upsert berdasarkan No Mesin / asset + urutan)';

    public function handle(): int
    {
        @set_time_limit(0);

        try {
            $rows = $this->option('file')
                ? QmosSync::readCsv((string) $this->option('file'))
                : QmosClient::fetch();

            $this->info(count($rows) . ' baris diterima dari QMOS.');

            $s = QmosSync::run($rows, (bool) $this->option('prune'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Hasil', 'Jumlah'], [
            ['Baris dibaca', $s['rows']],
            ['Jenis mesin baru', $s['types_new']],
            ['Unit baru', $s['units_new']],
            ['Unit diperbarui', $s['units_updated']],
            ['Unit dipulihkan', $s['units_restored']],
            ['Dilewati (No Mesin kosong)', $s['skipped']],
            ['Dihapus (prune)', $s['pruned']],
        ]);

        foreach (array_slice($s['warnings'], 0, 30) as $w) {
            $this->warn($w);
        }

        return self::SUCCESS;
    }
}