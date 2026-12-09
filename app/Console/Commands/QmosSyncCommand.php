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
        {--prune : Soft delete unit yang sudah tidak ada di QMOS (hanya pakai kalau data QMOS lengkap)}
        {--force : Lewati batas aman penghapusan (25% dari total unit)}';

    protected $description = 'Sinkronisasi data mesin dari QMOS (upsert berdasarkan id QMOS / No Mesin / asset + urutan)';

    public function handle(): int
    {
        @set_time_limit(0);

        try {
            $fromApi = !$this->option('file');
            $prune   = (bool) $this->option('prune');

            $rows = $fromApi
                ? QmosClient::fetch()
                : QmosSync::readCsv((string) $this->option('file'));

            $this->info(count($rows) . ' baris diterima dari QMOS.');

            // dari API: hapus hanya kalau data yang diterima lengkap
            if ($prune && $fromApi) {
                $total = QmosClient::$lastTotal;

                if ($total !== null && count($rows) < $total) {
                    $this->warn(count($rows) . " dari {$total} baris. Data tidak lengkap, penghapusan (--prune) dibatalkan.");
                    $prune = false;
                }
            }

            $s = QmosSync::run($rows, $prune, (bool) $this->option('force'));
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
            ['Dilewati (data belum lengkap)', $s['skipped']],
            ['Dihapus (sudah tidak ada di QMOS)', $s['pruned']],
        ]);

        foreach ($s['skipped_rows'] as $x) {
            $this->warn(sprintf(
                '[Dilewati] ID QMOS %s · Nomor Mesin "%s" · %s · %s · kosong: %s',
                $x['id'] ?? '-',
                $x['no_mesin'],
                $x['nama'] ?? '-',
                $x['brand'] ?? '-',
                implode(', ', $x['kosong'])
            ));
        }

        foreach ($s['pruned_rows'] as $x) {
            $this->warn("[Dihapus] {$x['no_mesin']} · " . ($x['nama'] ?? '-') . ' · Aset ' . ($x['no_asset'] ?? '-'));
        }

        foreach (array_slice($s['warnings'], 0, 30) as $w) {
            $this->warn($w);
        }

        return self::SUCCESS;
    }
}