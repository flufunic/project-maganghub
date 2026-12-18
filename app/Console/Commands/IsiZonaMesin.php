<?php

namespace App\Console\Commands;

use App\Models\Machine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Isi kolom machines.zona secara massal berdasarkan awalan no_kontrol.
 *
 *   php artisan mtc:isi-zona --cek        -> hanya tampilkan rencana, tidak menyimpan
 *   php artisan mtc:isi-zona              -> simpan (hanya mesin yang zonanya masih kosong)
 *   php artisan mtc:isi-zona --batalkan   -> kosongkan lagi zona yang DIISI command ini
 *                                            (zona yang kamu isi manual tidak disentuh)
 *
 * Aturan ada di konstanta ATURAN di bawah, mudah diubah.
 * Pembagian mesin sewing ke Zona 3 / 4 TIDAK bisa ditebak dari nomor mesin (awalan sama),
 * jadi di sini dibagi sementara berdasarkan porsi (PORSI_ZONA_3). Ganti dengan pembagian asli
 * lewat layar Daftar Mesin kalau data line sudah tersedia.
 */
class IsiZonaMesin extends Command
{
    protected $signature = 'mtc:isi-zona
                            {--cek : Hanya tampilkan rencana, tidak menyimpan}
                            {--batalkan : Kosongkan lagi zona yang diisi oleh command ini}';

    protected $description = 'Isi zona mesin di Daftar Mesin secara massal berdasarkan awalan nomor kontrol';

    /** awalan no_kontrol (tanpa garis miring penutup) => zona */
    private const ATURAN = [
        ['awalan' => 'SC2/HR/MCN',  'zona' => '1', 'ket' => 'Headrest'],
        ['awalan' => 'SC2/HRS/MCN', 'zona' => '1', 'ket' => 'Headrest Sewing'],
        ['awalan' => 'SC2/SDN/MCN', 'zona' => '2', 'ket' => 'Saidan'],
    ];

    /** Mesin sewing: awalan sama untuk Zona 3 dan Zona 4. */
    private const AWALAN_SEWING = 'SC2/SW/MCN';

    /** Porsi mesin sewing (urut id) yang masuk Zona 3, sisanya Zona 4. SEMENTARA, bukan data asli. */
    private const PORSI_ZONA_3 = 0.5;

    /** Catatan id mesin yang diisi command ini (di storage/app). */
    private const BERKAS = 'isi-zona-mesin.json';

    public function handle(): int
    {
        if ($this->option('batalkan')) {
            return $this->batalkan();
        }

        $mesin = Machine::query()
            ->where(fn ($q) => $q->whereNull('zona')->orWhere('zona', ''))
            ->orderBy('id')
            ->get(['id', 'no_kontrol', 'zona']);

        $rencana      = []; // id => zona
        $sewing       = [];
        $tidakDikenal = [];

        foreach ($mesin as $m) {
            $no    = strtoupper(trim((string) $m->no_kontrol));
            $zona  = null;

            foreach (self::ATURAN as $a) {
                if (str_starts_with($no, $a['awalan'] . '/')) {
                    $zona = $a['zona'];
                    break;
                }
            }

            if ($zona !== null) {
                $rencana[$m->id] = $zona;
                continue;
            }

            if (str_starts_with($no, self::AWALAN_SEWING . '/')) {
                $sewing[] = $m->id;
                continue;
            }

            $tidakDikenal[] = $m->no_kontrol;
        }

        $batas = (int) ceil(count($sewing) * self::PORSI_ZONA_3);

        foreach ($sewing as $i => $id) {
            $rencana[$id] = $i < $batas ? '3' : '4';
        }

        $this->tampilkan($rencana, $tidakDikenal);

        if (!$rencana) {
            $this->info('Tidak ada mesin yang perlu diisi.');

            return self::SUCCESS;
        }

        if ($this->option('cek')) {
            $this->newLine();
            $this->info('Mode --cek: tidak ada yang disimpan.');

            return self::SUCCESS;
        }

        $perZona = [];
        foreach ($rencana as $id => $z) {
            $perZona[$z][] = $id;
        }

        DB::transaction(function () use ($perZona) {
            foreach ($perZona as $zona => $ids) {
                foreach (array_chunk($ids, 500) as $potong) {
                    Machine::whereIn('id', $potong)
                        ->where(fn ($q) => $q->whereNull('zona')->orWhere('zona', ''))
                        ->update(['zona' => (string) $zona]);
                }
            }
        });

        $this->simpanCatatan($perZona);

        $this->newLine();
        $this->info('Selesai. Zona terisi untuk ' . count($rencana) . ' mesin.');
        $this->line('Berikutnya: php artisan mtc:isi-dummy   (untuk mengisi RRF dummy).');
        $this->line('Untuk membatalkan: php artisan mtc:isi-zona --batalkan');

        return self::SUCCESS;
    }

    private function tampilkan(array $rencana, array $tidakDikenal): void
    {
        $hitung = array_count_values($rencana);
        ksort($hitung);

        $ket = ['1' => 'Headrest (SC2/HR, SC2/HRS)', '2' => 'Saidan (SC2/SDN)', '3' => 'Sewing, porsi pertama (SEMENTARA)',
                '4' => 'Sewing, porsi sisanya (SEMENTARA)', '5' => 'Utility'];

        $baris = [];
        foreach (['1', '2', '3', '4', '5'] as $z) {
            $baris[] = ['Zona ' . $z, $ket[$z], $hitung[$z] ?? 0];
        }

        $this->table(['Zona', 'Sumber', 'Jumlah mesin'], $baris);

        if (($hitung['5'] ?? 0) === 0) {
            $this->warn('Zona 5 (Utility) tidak punya mesin di Daftar Mesin, jadi tidak terisi otomatis.');
        }

        if ($tidakDikenal) {
            $this->warn(count($tidakDikenal) . ' mesin dilewati karena awalan nomornya tidak dikenal: ' . implode(', ', array_slice($tidakDikenal, 0, 5)) . (count($tidakDikenal) > 5 ? ' ...' : ''));
        }
    }

    private function path(): string
    {
        return storage_path('app/' . self::BERKAS);
    }

    private function simpanCatatan(array $perZona): void
    {
        $lama = File::exists($this->path()) ? (json_decode(File::get($this->path()), true) ?: []) : [];

        foreach ($perZona as $zona => $ids) {
            $lama[$zona] = array_values(array_unique(array_merge($lama[$zona] ?? [], $ids)));
        }

        File::put($this->path(), json_encode($lama));
    }

    private function batalkan(): int
    {
        if (!File::exists($this->path())) {
            $this->info('Tidak ada catatan isian dari command ini, tidak ada yang dibatalkan.');

            return self::SUCCESS;
        }

        $catatan = json_decode(File::get($this->path()), true) ?: [];
        $total   = 0;

        DB::transaction(function () use ($catatan, &$total) {
            foreach ($catatan as $zona => $ids) {
                foreach (array_chunk($ids, 500) as $potong) {
                    // hanya yang zonanya masih sama seperti yang diisi command (isian manual kamu aman)
                    $total += Machine::whereIn('id', $potong)->where('zona', (string) $zona)->update(['zona' => null]);
                }
            }
        });

        File::delete($this->path());

        $this->info("Zona dikosongkan lagi untuk {$total} mesin.");

        return self::SUCCESS;
    }
}