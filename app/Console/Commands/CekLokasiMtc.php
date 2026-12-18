<?php

namespace App\Console\Commands;

use App\Services\LaporanMesinService;
use Illuminate\Console\Command;

/**
 * Cek pemetaan zona RRF dari lokasi: berapa RRF per zona dan lokasi apa saja yang BELUM cocok
 * dengan Nama Line / Kata kunci di menu Zona & Mesin. Hasilnya dipakai untuk menambah kata kunci.
 *
 *   php artisan mtc:cek-lokasi                -> RRF asli saja (nomor RRF DUMMY- diabaikan)
 *   php artisan mtc:cek-lokasi --dengan-dummy -> sertakan RRF dummy
 *   php artisan mtc:cek-lokasi --tahun=2026   -> batasi satu tahun
 */
class CekLokasiMtc extends Command
{
    protected $signature = 'mtc:cek-lokasi
                            {--tahun= : Batasi ke satu tahun}
                            {--dengan-dummy : Sertakan RRF dummy (rrf_no DUMMY-...)}
                            {--batas=40 : Jumlah lokasi belum cocok yang ditampilkan}';

    protected $description = 'Cek pemetaan zona RRF dari lokasi dan tampilkan lokasi yang belum cocok';

    public function handle(LaporanMesinService $service): int
    {
        $baris = $service->ambil(null, null, true, false);

        if (!$this->option('dengan-dummy')) {
            $baris = $baris->reject(fn ($b) => str_starts_with((string) $b['rrf_no'], 'DUMMY-'));
        }

        if ($tahun = $this->option('tahun')) {
            $baris = $baris->filter(fn ($b) => str_starts_with((string) $b['tanggal'], (string) $tahun));
        }

        if ($baris->isEmpty()) {
            $this->warn('Tidak ada RRF terverifikasi untuk dicek.');

            return self::SUCCESS;
        }

        $this->info('Distribusi zona (' . $baris->count() . ' RRF):');

        $rows = [];
        foreach (array_keys(LaporanMesinService::zonaDivisi()) as $z) {
            $g      = $baris->where('zona', (string) $z);
            $rows[] = ['Zona ' . $z, $g->count(), $g->sum('menit')];
        }
        $tanpa  = $baris->whereNull('zona');
        $rows[] = ['BELUM TERPETAKAN', $tanpa->count(), $tanpa->sum('menit')];

        $this->table(['Zona', 'Jumlah RRF', 'Menit'], $rows);

        if ($tanpa->isEmpty()) {
            $this->info('Semua RRF sudah terpetakan ke zona.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->warn('Lokasi yang belum cocok dengan kata kunci (tambahkan kata divisi / kata kunci lokasinya di menu Zona & Mesin):');

        $daftar = $tanpa
            ->groupBy(fn ($b) => mb_strtolower(trim(($b['divisi_pelapor'] ?? '-') . ' | ' . ($b['lokasi'] ?: '-') . ' | ' . ($b['mesin'] ?: '-'))))
            ->map(fn ($g) => [
                trim((string) ($g->first()['divisi_pelapor'] ?? '-')) ?: '-',
                trim((string) ($g->first()['lokasi'] ?: '-')),
                trim((string) ($g->first()['mesin'] ?: '-')),
                $g->count(),
                $g->sum('menit'),
            ])
            ->sortByDesc(fn ($x) => $x[3])
            ->take((int) $this->option('batas'))
            ->values()
            ->all();

        $this->table(['Divisi RRF', 'Lokasi', 'Mesin', 'Jumlah RRF', 'Menit'], $daftar);

        return self::SUCCESS;
    }
}