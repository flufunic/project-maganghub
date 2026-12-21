<?php

namespace App\Console\Commands;

use App\Models\MtcDowntimeHistory;
use App\Models\Rrf;
use App\Services\LaporanMesinService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Isi data laporan MTC HANYA dari yang tertulis di Excel
 * "DOWN_TIME_MESIN_SC2.xlsx", "RESUME_DOWNTIME_2025.xlsx" dan "REDUCE PARETO PROBLEM MESIN" per bulan.
 * Tidak ada data karangan.
 *
 *   php artisan mtc:isi-excel                    -> history (tab Downtime) + RRF dari kejadian Jan-Nov 2026
 *   php artisan mtc:isi-excel --tanpa-rrf        -> hanya history
 *   php artisan mtc:isi-excel --tanpa-ambigu     -> RRF hanya dari kejadian yang pasangan line-problem-nya pasti
 *   php artisan mtc:isi-excel --pecah-zona34     -> pecah "Zona 3 & 4" tahun 2025 dengan rasio 55:45 (PERKIRAAN, bukan data Excel)
 *   php artisan mtc:isi-excel --hapus            -> hapus RRF hasil script ini (EXCEL-) dan RRF dummy lama (DUMMY-)
 *
 * Yang dipakai dari Excel:
 *  - Downtime bulanan: 2024 (total), 2025 dan 2026 (per zona).
 *  - Zona 3 dan Zona 4 tahun 2026 dipisah PASTI per line (lihat PISAH_2026). Tahun 2025 di Excel masih digabung.
 *  - Kejadian per hari Jan-Nov 2026 dari sheet Problem Saidan / Headrest / Sewing / Utility di file REDUCE PARETO
 *    tiap bulan. Disimpan di database/data/mtc-kejadian-2026.json (Jan-Nov),
 *    format tiap baris: [bulan, hari, zona, lokasi, problem, menit, pasti].
 *
 * Yang TIDAK ada di Excel, jadi tidak diisi:
 *  - Jam kejadian (Excel hanya mencatat tanggal). Semua RRF diberi jam 08:00 WIB.
 *  - Kejadian tahun 2025 (hanya ada total per bulan). Frekuensi 2025 diisi 0.
 *  - Pemisahan Zona 3 vs 4 tahun 2025 (kecuali pakai --pecah-zona34).
 *
 * Catatan pasangan line-problem:
 *  Excel mencatat tabel per line dan tabel per problem secara terpisah, tidak dipasangkan.
 *  pasti = true  : hari itu hanya ada satu kemungkinan pasangan.
 *  pasti = false : ada beberapa kemungkinan, dipilih salah satu. Total menit per line dan per problem tetap sama
 *                  dengan Excel; yang bisa tertukar hanya nama problem antar line di hari yang sama.
 */
class ImporDataExcelMtc extends Command
{
    protected $signature = 'mtc:isi-excel
                            {--tanpa-rrf : Hanya isi mtc_downtime_histories (tab Downtime)}
                            {--tanpa-ambigu : Lewati kejadian yang pasangan line dan problem-nya tidak pasti}
                            {--pecah-zona34 : Pecah Zona 3 & 4 tahun 2025 dengan rasio 55:45 (perkiraan)}
                            {--hapus : Hapus RRF hasil script ini dan RRF dummy lama}';

    protected $description = 'Isi data laporan MTC dari Excel Down Time Mesin SC2 (tanpa data karangan)';

    /** Prefix nomor RRF hasil script ini, dan prefix RRF dummy lama (ikut dibersihkan). */
    private const PREFIX     = 'EXCEL-';
    private const PREFIX_LAMA = 'DUMMY-';

    /** qmos_repair_id harus unik. Dipakai 900000000 + nomor urut, jauh dari id QMOS asli. */
    private const QMOS_BASE = 900000000;

    /** Kalau tabel rrfs / mtc_repairs punya kolom WAJIB lain, tambahkan di sini. */
    private const EXTRA_RRF    = [];
    private const EXTRA_REPAIR = [];

    /** Jam kejadian (Excel hanya mencatat tanggal). */
    private const JAM_KEJADIAN = 8;

    /** Rasio Zona 3 : Zona 4. HANYA dipakai dengan --pecah-zona34 (tahun selain 2026). */
    private const RASIO_ZONA_3 = 0.55;

    /** Target total semua zona per bulan: 2024 = 1967, 2025 = 1225, 2026 = 900. */
    private const TARGET_TOTAL = [2024 => 1967, 2025 => 1225, 2026 => 900];

    /** Downtime total 2024 (Excel hanya punya total, tanpa per zona). */
    private const TOTAL_2024 = [2795, 2475, 2190, 1875, 2645, 1835, 2035, 1850, 1480, 1425, 1170, 1555];

    /** Tahun dan file kejadian per hari (relatif terhadap folder proyek). Urutan file = urutan bulan. */
    private const TAHUN_KEJADIAN = 2026;
    private const FILE_KEJADIAN  = [
        'database/data/mtc-kejadian-2026.json', // Jan-Nov (sudah digabung)
    ];

    private const BULAN_PENDEK = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];

    /**
     * Downtime per zona per bulan (menit). Kunci '34' = "Zona 3 & 4" gabungan seperti di Excel.
     * 2025 dari RESUME_DOWNTIME_2025.xlsx, 2026 (Jan-Okt) dari sheet "Down Time Mesin SC2" di DOWN_TIME_MESIN_SC2.xlsx,
     * Nov 2026 dari REDUCE PARETO PROBLEM MESIN W4 November.
     */
    private const DATA = [
        2025 => [
            '1'  => [40, 20, 20, 100, 10, 15, 235, 5, 30, 25, 0, 100],
            '2'  => [170, 560, 95, 45, 285, 55, 130, 30, 30, 85, 55, 95],
            '34' => [805, 565, 495, 570, 760, 525, 260, 203, 124, 210, 178, 246],
            '5'  => [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
        ],
        2026 => [
            '1'  => [20, 0, 5, 5, 8, 20, 25, 15, 15, 60, 0],
            '2'  => [25, 60, 70, 30, 5, 73, 45, 45, 171, 5, 41],
            '34' => [215, 175, 154, 195, 157, 159, 225, 198, 223, 202, 161],
            '5'  => [0, 60, 0, 0, 0, 0, 0, 0, 0, 0, 0],
        ],
    ];

    /**
     * Pecahan Zona 3 dan Zona 4 per bulan 2026 (Jan-Nov, menit), dari sheet "Problem Sewing":
     *   Zona 3 = SEWING D14N + D52L + D74A
     *   Zona 4 = SEWING D55L + D26A
     * Jumlah keduanya harus sama dengan '34' di DATA (dicek saat script jalan).
     */
    private const PISAH_2026 = [
        '3' => [129, 100, 93, 81, 94, 92, 94, 100, 124, 101, 69],
        '4' => [86, 75, 61, 114, 63, 67, 131, 98, 99, 101, 92],
    ];

    public function handle(): int
    {
        if ($this->option('hapus')) {
            return $this->hapus();
        }

        try {
            $kejadian = $this->kejadian();
        } catch (\Throwable $e) {
            $this->error('Gagal membaca file kejadian: ' . $e->getMessage());
            $this->line('Taruh file mtc-kejadian-2026.json di folder database/data/ proyek ini.');

            return self::FAILURE;
        }

        $this->isiHistory($kejadian);

        if (!$this->option('tanpa-rrf')) {
            if (!$this->isiRrf($kejadian)) {
                return self::FAILURE;
            }

            $this->verifikasi($kejadian);
        }

        $this->newLine();
        $this->info('Selesai. Buka /mtc/laporan, pilih tahun 2026.');

        return self::SUCCESS;
    }

    /* ================================================================
     | DATA TURUNAN
     ================================================================ */

    /**
     * Kejadian Jan-Nov 2026 dari file JSON (setelah opsi --tanpa-ambigu).
     * Tiap baris: [bulan, hari, zona, lokasi, problem, menit, pasti].
     */
    private function kejadian(): array
    {
        $k = [];

        foreach (self::FILE_KEJADIAN as $file) {
            $path = base_path($file);

            if (!is_file($path)) {
                throw new \RuntimeException("file tidak ada: {$path}");
            }

            $k = array_merge($k, json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR));
        }

        if ($this->option('tanpa-ambigu')) {
            $k = array_values(array_filter($k, fn ($e) => $e[6] === true));
        }

        return $k;
    }

    /** Zona 3 dan 4 dipisah untuk tahun ini? 2026 = pecahan pasti, tahun lain hanya dengan --pecah-zona34. */
    private function zonaTerpisah(int $tahun): bool
    {
        return $tahun === 2026 || (bool) $this->option('pecah-zona34');
    }

    /** Target downtime per zona per bulan. Excel: 307 per kelompok zona (Zona 3 & 4 dibagi 154 + 153 kalau dipisah). */
    private function targetZona(int $tahun): array
    {
        return $this->zonaTerpisah($tahun)
            ? ['1' => 307, '2' => 307, '3' => 154, '4' => 153, '5' => 307]
            : ['1' => 307, '2' => 307, '3' => 307, '4' => null, '5' => 307];
    }

    /**
     * Downtime per zona.
     * 2026: Zona 3 dan 4 dari PISAH_2026 (pasti). 2025: tetap gabungan di baris zona 3 (zona 4 diisi 0),
     * atau dipecah 55:45 dengan --pecah-zona34.
     */
    private function dataPerZona(): array
    {
        $out = [];

        foreach (self::DATA as $tahun => $z) {
            $tiga  = [];
            $empat = [];

            foreach ($z['34'] as $i => $v) {
                if ($tahun === 2026) {
                    $tiga[$i]  = self::PISAH_2026['3'][$i];
                    $empat[$i] = self::PISAH_2026['4'][$i];

                    if ($tiga[$i] + $empat[$i] !== $v) {
                        throw new \RuntimeException('Pecahan Zona 3 + 4 bulan ' . ($i + 1) . " tahun 2026 ({$tiga[$i]} + {$empat[$i]}) tidak sama dengan total Excel ({$v}).");
                    }
                } elseif ($this->option('pecah-zona34')) {
                    $a = (int) round($v * self::RASIO_ZONA_3);
                    $tiga[$i]  = $a;
                    $empat[$i] = $v - $a;
                } else {
                    $tiga[$i]  = $v;
                    $empat[$i] = 0;
                }
            }

            $out[$tahun] = ['1' => $z['1'], '2' => $z['2'], '3' => $tiga, '4' => $empat, '5' => $z['5']];
        }

        return $out;
    }

    /** Jumlah kejadian per tahun-bulan-zona dari data Excel (bulan tanpa catatan kejadian = 0). */
    private function frekuensi(array $kejadian): array
    {
        $f = [];

        foreach ($kejadian as $e) {
            $zona = (string) $e[2];

            // Zona 3 & 4 digabung kalau tahunnya tidak dipisah (sama seperti menit)
            if ($zona === '4' && !$this->zonaTerpisah(self::TAHUN_KEJADIAN)) {
                $zona = '3';
            }

            $key = self::TAHUN_KEJADIAN . '-' . (int) $e[0] . '-' . $zona;
            $f[$key] = ($f[$key] ?? 0) + 1;
        }

        return $f;
    }

    /* ================================================================
     | 1) HISTORY  (tab Downtime: grafik per tahun & per zona)
     ================================================================ */

    private function isiHistory(array $kejadian): void
    {
        $this->info('Mengisi mtc_downtime_histories ...');

        $perZona = $this->dataPerZona();
        $frek    = $this->frekuensi($kejadian);
        $jumlah  = 0;

        DB::transaction(function () use ($perZona, $frek, &$jumlah) {
            MtcDowntimeHistory::unguarded(function () use ($perZona, $frek, &$jumlah) {
                $simpan = function (int $tahun, int $bulan, string $zona, int $menit, int $f, ?int $tgt) use (&$jumlah) {
                    MtcDowntimeHistory::updateOrCreate(
                        ['tahun' => $tahun, 'bulan' => $bulan, 'zona' => $zona],
                        ['menit' => $menit, 'frekuensi' => $f, 'target' => $tgt]
                    );
                    $jumlah++;
                };

                // 2024: hanya total per bulan (Excel tidak punya rincian zona maupun frekuensi)
                foreach (self::TOTAL_2024 as $i => $menit) {
                    $simpan(2024, $i + 1, 'ALL', $menit, 0, null);
                    $simpan(2024, $i + 1, 'ALL_TARGET', 0, 0, self::TARGET_TOTAL[2024]);
                }

                // 2025 & 2026: per zona
                foreach ($perZona as $tahun => $zonaData) {
                    $target = $this->targetZona($tahun);

                    for ($b = 1; $b <= 12; $b++) {
                        $i        = $b - 1;
                        $adaData  = isset($zonaData['1'][$i]);
                        $sumMenit = 0;
                        $sumFrek  = 0;

                        foreach ($zonaData as $zona => $arr) {
                            $menit = $adaData ? (int) $arr[$i] : 0;
                            $f     = $frek["{$tahun}-{$b}-{$zona}"] ?? 0;

                            $simpan($tahun, $b, (string) $zona, $menit, $f, $target[$zona]);

                            $sumMenit += $menit;
                            $sumFrek  += $f;
                        }

                        if ($adaData) {
                            $simpan($tahun, $b, 'ALL', $sumMenit, $sumFrek, null);
                        }

                        $simpan($tahun, $b, 'ALL_TARGET', 0, 0, self::TARGET_TOTAL[$tahun]);
                    }
                }
            });
        });

        $this->line("  {$jumlah} baris history ditulis (2024, 2025, 2026).");
        $this->line('  Frekuensi 2026 = jumlah kejadian di file JSON; 2024 dan 2025 = 0 (Excel hanya punya total menit).');
        $this->line('  2026: Zona 3 dan 4 dipisah pasti dari sheet Problem Sewing (D14/D52/D74 = zona 3, D55/D26 = zona 4).');

        if (!$this->option('pecah-zona34')) {
            $this->line('  2025: Zona 3 & 4 tetap GABUNGAN di baris zona 3 (zona 4 = 0), sama seperti di Excel. Pakai --pecah-zona34 untuk perkiraan 55:45.');
        }
    }

    /* ================================================================
     | 2) RRF dari kejadian yang tercatat di Excel
     ================================================================ */

    private function isiRrf(array $kejadian): bool
    {
        $this->info('Mengisi RRF dari kejadian Excel ...');

        $hapus = $this->hapusRrfLama();
        if ($hapus > 0) {
            $this->line("  {$hapus} RRF lama (dummy / hasil script ini) dihapus dulu.");
        }

        $divisi = LaporanMesinService::zonaDivisi();
        $no     = 0;

        try {
            DB::transaction(function () use ($kejadian, $divisi, &$no) {
                $nomorBulan = [];

                foreach ($kejadian as [$bulan, $hari, $zona, $lokasi, $problem, $menit, $pasti]) {
                    $no++;
                    $nomorBulan[$bulan] = ($nomorBulan[$bulan] ?? 0) + 1;

                    $this->buatRrf(
                        self::TAHUN_KEJADIAN,
                        (int) $bulan,
                        (int) $hari,
                        (string) $zona,
                        (string) $lokasi,
                        (string) $problem,
                        (int) $menit,
                        $no,
                        $nomorBulan[$bulan],
                        $divisi[(string) $zona] ?? 'Lainnya'
                    );
                }
            });
        } catch (\Throwable $e) {
            $this->error('Gagal membuat RRF (semua dibatalkan): ' . $e->getMessage());
            $this->line('Kemungkinan tabel rrfs / mtc_repairs punya kolom wajib lain. Tambahkan di EXTRA_RRF / EXTRA_REPAIR di file ini.');

            return false;
        }

        $ambigu = count(array_filter($kejadian, fn ($e) => $e[6] === false));

        $this->line("  {$no} RRF dibuat (rrf_no diawali " . self::PREFIX . ').');

        if ($ambigu > 0) {
            $this->warn("  {$ambigu} dari {$no} RRF punya pasangan line-problem yang tidak pasti (Excel mencatat tabel line dan tabel problem terpisah).");
            $this->warn('  Menit, tanggal, dan line tetap sama dengan Excel; yang bisa tertukar hanya nama problem antar line di hari yang sama.');
        }

        return true;
    }

    private function buatRrf(int $tahun, int $bulan, int $hari, string $zona, string $lokasi, string $problem, int $menit, int $no, int $urut, string $divisi): void
    {
        $mulai = Carbon::create($tahun, $bulan, $hari, self::JAM_KEJADIAN, 0, 0, 'Asia/Jakarta')->utc();

        $attrRrf = [
            'rrf_no'            => sprintf('%s%d-%02d-%04d', self::PREFIX, $tahun, $bulan, $urut),
            'status'            => 'terverifikasi',
            'jenis_permintaan'  => 'Perbaikkan Troubleshooting',
            'problem'           => $problem,
            'req_schedule_at'   => $mulai->format('Y-m-d H:i:s'),
            'serv_schedule_at'  => $mulai->format('Y-m-d H:i:s'),
            'stop_line_at'      => $mulai->format('Y-m-d H:i:s'),
            'downtime_detik'    => $menit * 60,
            'time_repair_detik' => $menit * 60,
            'cause'             => 'Impor Excel Down Time Mesin SC2 (' . self::BULAN_PENDEK[$bulan] . ' ' . $tahun . '): ' . $problem . ' pada ' . $lokasi,
        ] + self::EXTRA_RRF;

        $rrf = new Rrf();
        $attrRrf += $this->kolomWajib($rrf->getTable(), array_keys($attrRrf));
        $rrf->forceFill($attrRrf);
        $rrf->save();

        $relasi  = $rrf->mtcRepair();
        $attrRep = [
            'problem'          => $problem,
            'sumber'           => 'excel',
            'machine'          => $lokasi,
            'machine_no'       => $lokasi,
            'location'         => $lokasi,
            'division_pelapor' => $divisi,
            'jenis_permintaan' => 'Perbaikkan Troubleshooting',
            'status'           => 'Completed',
            'rrf_status'       => 'terverifikasi',
            'judge'            => 'OK',
            'repair_date'      => $mulai->copy()->setTimezone('Asia/Jakarta')->format('Y-m-d'),
            'req_start_at'     => $mulai->format('Y-m-d H:i:s'),
            'qmos_repair_id'   => self::QMOS_BASE + $no,
        ] + self::EXTRA_REPAIR;

        $attrRep += $this->kolomWajib(
            $relasi->getRelated()->getTable(),
            array_merge(array_keys($attrRep), [$relasi->getForeignKeyName()])
        );

        $repair = Model::unguarded(fn () => $relasi->create($attrRep));

        // pastikan tersimpan persis sebagai UTC (laporan membaca nilai mentahnya sebagai UTC)
        DB::table($repair->getTable())->where($repair->getKeyName(), $repair->getKey())
            ->update(['req_start_at' => $mulai->format('Y-m-d H:i:s')]);

        // sambungkan RRF ke repair-nya (tanpa ini laporan tidak membaca RRF)
        $rrf->mtc_repair_id = $repair->getKey();
        $rrf->save();
    }

    /**
     * Kolom NOT NULL tanpa default di sebuah tabel (selain yang sudah kita isi) diisi nilai aman
     * berdasarkan tipe kolomnya.
     */
    private function kolomWajib(string $tabel, array $sudah): array
    {
        static $cache = [];

        if (!isset($cache[$tabel])) {
            $db = DB::getDatabaseName();

            $kolom = DB::select(
                "SELECT COLUMN_NAME AS n, DATA_TYPE AS t, COLUMN_TYPE AS ct, EXTRA AS e, CHARACTER_MAXIMUM_LENGTH AS l
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND IS_NULLABLE = 'NO' AND COLUMN_DEFAULT IS NULL",
                [$db, $tabel]
            );

            $fk = collect(DB::select(
                "SELECT COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS rt, REFERENCED_COLUMN_NAME AS rc
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL",
                [$db, $tabel]
            ))->keyBy('c');

            $out = [];

            foreach ($kolom as $k) {
                $e = strtolower((string) $k->e);

                if (str_contains($e, 'auto_increment') || str_contains($e, 'generated')) {
                    continue;
                }

                $out[$k->n] = $this->nilaiAman($k, $fk->get($k->n));
            }

            $cache[$tabel] = $out;

            if ($out) {
                $this->line("  Tabel {$tabel}: kolom wajib diisi otomatis -> " . json_encode($out, JSON_UNESCAPED_UNICODE));
            }
        }

        return array_diff_key($cache[$tabel], array_flip($sudah));
    }

    private function nilaiAman(object $k, ?object $fk): mixed
    {
        $t = strtolower((string) $k->t);

        if ($fk) {
            $id = DB::table($fk->rt)->orderBy($fk->rc)->value($fk->rc);

            if ($id !== null) {
                return $id;
            }
        }

        if (in_array($t, ['enum', 'set'], true)) {
            preg_match_all("/'((?:[^']|'')*)'/", (string) $k->ct, $m);
            $opsi = array_map(fn ($x) => str_replace("''", "'", $x), $m[1] ?? []);

            foreach ($opsi as $o) {
                if (preg_match('/repair|perbaikan|mtc|maintenance/i', $o)) {
                    return $o;
                }
            }

            return $opsi[0] ?? '';
        }

        return match (true) {
            in_array($t, ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double', 'bit', 'year']) => 0,
            $t === 'date'                                  => now()->toDateString(),
            in_array($t, ['datetime', 'timestamp'], true)  => now()->toDateTimeString(),
            $t === 'time'                                  => '00:00:00',
            $t === 'json'                                  => '{}',
            default                                        => mb_substr('-', 0, 1),
        };
    }

    /* ================================================================
     | HAPUS
     ================================================================ */

    /** Hapus RRF hasil script ini (EXCEL-) dan RRF dummy lama (DUMMY-) beserta repair-nya. */
    private function hapusRrfLama(): int
    {
        $n = 0;

        Rrf::where(function ($q) {
            $q->where('rrf_no', 'like', self::PREFIX . '%')->orWhere('rrf_no', 'like', self::PREFIX_LAMA . '%');
        })->get()->each(function (Rrf $r) use (&$n) {
            $rep = $r->mtcRepair;

            if ($rep) {
                method_exists($rep, 'forceDelete') ? $rep->forceDelete() : $rep->delete();
            }

            method_exists($r, 'forceDelete') ? $r->forceDelete() : $r->delete();
            $n++;
        });

        // sisa repair yatim (dari percobaan yang gagal / RRF dummy tanpa sambungan)
        DB::table('mtc_repairs')->where('qmos_repair_id', '>=', self::QMOS_BASE)->delete();

        return $n;
    }

    private function hapus(): int
    {
        $n = $this->hapusRrfLama();
        $this->line("RRF dihapus: {$n}");

        if ($this->confirm('Hapus juga SEMUA baris mtc_downtime_histories tahun 2024-2026? (jangan jika di sana ada data import asli)', false)) {
            $h = MtcDowntimeHistory::whereBetween('tahun', [2024, 2026])->delete();
            $this->line("Baris history dihapus: {$h}");
        }

        return self::SUCCESS;
    }

    /* ================================================================
     | CEK HASIL
     ================================================================ */

    /** Bandingkan RRF yang dibuat dengan yang terbaca oleh LaporanMesinService, per zona dan per bulan. */
    private function verifikasi(array $kejadian): void
    {
        $this->newLine();
        $this->info('Cek pemetaan zona (dibaca ulang lewat LaporanMesinService):');

        $service = app(LaporanMesinService::class);
        $baris   = $service->ambilTahun(self::TAHUN_KEJADIAN)
            ->filter(fn ($b) => str_starts_with((string) $b['rrf_no'], self::PREFIX));

        $rows = [];

        foreach (['1', '2', '3', '4', '5'] as $z) {
            $harus = array_filter($kejadian, fn ($e) => (string) $e[2] === $z);
            $g     = $baris->where('zona', $z);

            $rows[] = [
                'Zona ' . $z,
                count($harus),
                array_sum(array_column($harus, 5)),
                $g->count(),
                $g->sum('menit'),
                ($g->count() === count($harus)) ? 'OK' : 'BEDA',
            ];
        }

        $tanpa  = $baris->whereNull('zona');
        $rows[] = ['TANPA ZONA', 0, 0, $tanpa->count(), $tanpa->sum('menit'), $tanpa->count() === 0 ? 'OK' : 'BEDA'];

        $this->table(['Zona', 'RRF seharusnya', 'Menit seharusnya', 'RRF terbaca', 'Menit terbaca', 'Status'], $rows);

        if (collect($rows)->where(5, 'BEDA')->count() > 0) {
            $this->warn('Ada zona yang jumlah RRF-nya tidak sama. Cek lokasi dengan: php artisan mtc:cek-lokasi');
            $this->warn('Nama line di file JSON harus cocok dengan Nama Line di menu Zona & Mesin; kalau perlu isi Kata divisi (saidan / headrest / utility) di menu itu.');
        }

        // total menit RRF per bulan dibanding rekap Excel (DATA)
        $this->newLine();
        $this->info('Cek total menit per bulan (RRF vs rekap Excel):');

        $bulanRows   = [];
        $bulanTerisi = count(self::DATA[self::TAHUN_KEJADIAN]['1']);

        for ($b = 1; $b <= $bulanTerisi; $b++) {
            $ev  = array_filter($kejadian, fn ($e) => (int) $e[0] === $b);
            $rrf = $baris->filter(fn ($x) => (int) substr((string) $x['tanggal'], 5, 2) === $b);

            $rekap = 0;
            foreach (self::DATA[self::TAHUN_KEJADIAN] as $arr) {
                $rekap += (int) ($arr[$b - 1] ?? 0);
            }

            $bulanRows[] = [
                self::BULAN_PENDEK[$b],
                count($ev),
                $rrf->count(),
                $rrf->sum('menit'),
                $rekap,
                ($rrf->count() === count($ev) && (int) $rrf->sum('menit') === $rekap) ? 'OK' : 'BEDA',
            ];
        }

        $this->table(['Bulan', 'Kejadian di JSON', 'RRF terbaca', 'Menit RRF', 'Menit rekap Excel', 'Status'], $bulanRows);

        $this->newLine();
        $this->line('Catatan: pareto 10 besar per zona dihitung dari nama problem di Excel. Di Zona 3 dan 4 (Sewing) tabel problem tidak memisahkan line,');
        $this->line('jadi pembagian problem antara Zona 3 dan Zona 4 pada hari yang sama adalah perkiraan; total menit per zona tetap sesuai Excel.');
    }
}