<?php

namespace App\Services;

use App\Models\MtcDowntimeHistory;
use App\Models\MtcDowntimeTarget;
use App\Models\Rrf;
use App\Models\RrfAnalysis;
use App\Models\ScheduleZona;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use App\Models\Machine;

/**
 * Laporan mesin (pengganti Excel "Reduce Pareto Problem Mesin") dari RRF "terverifikasi".
 * - req_start_at tersimpan UTC -> dikonversi ke WIB.
 * - Downtime = rrf.downtime_detik / 60.
 * - Zona = zona tunggal 1..5 (Zona 3 dan 4 berdiri sendiri), dipetakan dari nama line di menu Zona & Mesin.
 * - Grafik tahunan: bulan yang punya data di mtc_downtime_histories (hasil import Excel)
 *   memakai data itu; bulan lain memakai RRF.
 */
class LaporanMesinService
{
    private const TZ = 'Asia/Jakarta';

    /** Zona -> divisi (dari config/mtc.php, urutan = urutan tampil). */
    public static function zonaDivisi(): array
    {
        return config('mtc.zona_divisi', []);
    }

    public static function labelZona(string $kode): string
    {
        return 'Zona ' . $kode . ' - ' . (self::zonaDivisi()[$kode] ?? $kode);
    }

    /** Kembalikan kode zona kalau terdaftar di config, selain itu null (tidak ditebak). */
    public static function zonaValid(?string $z): ?string
    {
        return ($z !== null && $z !== '' && array_key_exists($z, self::zonaDivisi())) ? $z : null;
    }

    /* ================================================================
     | LAPORAN BULANAN
     ================================================================ */

    public function laporanBulanan(int $tahun, int $bulan, ?string $zona = null, ?int $minggu = null): array
    {
        $awal      = Carbon::create($tahun, $bulan, 1, 0, 0, 0, self::TZ);
        $akhir     = $awal->copy()->endOfMonth();
        $hariBulan = $awal->daysInMonth;

        $baris = $this->ambil($awal->copy()->utc(), $akhir->copy()->utc());

        if ($zona) {
            $baris = $baris->filter(fn ($b) => $b['zona'] === $zona)->values();
        }

        if ($minggu) {
            $baris = $baris->filter(fn ($b) => $b['minggu'] === $minggu)->values();
        }

        $harian = collect($this->harianPerLine($baris, $hariBulan));

        $totalHarian = array_fill(0, $hariBulan, 0);
        foreach ($harian as $h) {
            foreach ($h['hari'] as $i => $m) {
                $totalHarian[$i] += $m;
            }
        }

        $mingguan = [];
        foreach (self::zonaDivisi() as $kode => $nama) {
            $kode = (string) $kode;
            $row  = ['divisi' => $nama, 'label' => self::labelZona($kode), 'zona' => $kode, 'menit' => [], 'frekuensi' => []];

            for ($w = 1; $w <= 5; $w++) {
                $g = $baris->where('zona', $kode)->where('minggu', $w);
                $row['menit'][]     = $g->sum('menit');
                $row['frekuensi'][] = $g->count();
            }

            $mingguan[] = $row;
        }

        $targetZona = $this->targetPerZona($tahun, $bulan, $hariBulan);

        $perZona    = [];
        $zonaDetail = [];
        foreach (self::zonaDivisi() as $kode => $nama) {
            $kode = (string) $kode;
            $g    = $baris->where('zona', $kode);

            $perZona[] = [
                'zona'      => $kode,
                'divisi'    => $nama,
                'label'     => self::labelZona($kode),
                'menit'     => $g->sum('menit'),
                'frekuensi' => $g->count(),
                'target'    => isset($targetZona[$kode]) ? array_sum($targetZona[$kode]) : null,
            ];

            $zonaDetail[$kode] = $this->detailZona($g->values(), $hariBulan) + [
                'zona'   => $kode,
                'divisi' => $nama,
                'label'  => self::labelZona($kode),
                'target' => $targetZona[$kode] ?? null,
            ];
        }

        $targetHarian = array_fill(0, $hariBulan, 0);
        $adaTarget    = false;

        foreach (($zona ? [$zona] : array_keys(self::zonaDivisi())) as $kodeZona) {
            $kodeZona = (string) $kodeZona;

            if (!isset($targetZona[$kodeZona])) {
                continue;
            }

            $adaTarget = true;

            foreach ($targetZona[$kodeZona] as $i => $v) {
                $targetHarian[$i] += $v;
            }
        }

        $tanpaZona = $baris->whereNull('zona');
        if ($tanpaZona->isNotEmpty()) {
            $perZona[] = [
                'zona'      => '-',
                'divisi'    => 'Belum ada zona',
                'label'     => 'Belum ada zona',
                'menit'     => $tanpaZona->sum('menit'),
                'frekuensi' => $tanpaZona->count(),
            ];
        }

        $analisa = RrfAnalysis::whereIn('rrf_id', $baris->pluck('rrf_id'))->get()->keyBy('rrf_id');

        // LIST PROBLEM INTERNAL (kolom mengikuti Excel), urut tanggal naik
        $listProblem = $baris->sortBy('waktu_iso')->values()->map(function ($b, $i) use ($analisa) {
            $x = $analisa->get($b['rrf_id']);

            return [
                'no'               => $i + 1,
                'rrf_id'           => $b['rrf_id'],
                'rrf_no'           => $b['rrf_no'],
                'tanggal'          => $b['tanggal_tampil'],
                'pic'              => $b['pic'],
                'line'             => $b['lokasi'] ?: $b['line'],
                'model'            => $b['model'],
                'shift'            => $b['shift'],
                'problem'          => $b['problem'],
                'divisi'           => $b['divisi'],
                'zona'             => $b['zona'],
                'menit'            => $b['menit'],
                'jenis_problem'    => self::label($x?->jenis_problem),
                'faktor'           => self::label($x?->faktor),
                'kategori_4m'      => self::label($x?->kategori_4m),
                'pic_followup'     => $x?->pic_followup,
                'temporary_action' => $x?->temporary_action,
                'why_1'            => $x?->why_1,
                'why_2'            => $x?->why_2,
                'why_3'            => $x?->why_3,
                'why_4'            => $x?->why_4,
                'why_5'            => $x?->why_5,
                'root_cause'       => $x?->root_cause ?: $b['cause'],
                'counter_measure'  => ($x ? self::gabung5w1h($x) : null) ?: $b['counter_measure'],
                'target_selesai'   => $x?->target_selesai?->format('d/m/Y'),
                'hasil'            => self::label($x?->hasil),
                'mesin'            => $b['mesin'],
                'mesin_no'         => $b['mesin_no'],
                'parts'            => $b['parts'],
                'photos'           => $b['photos'],
                'ada_analisa'      => $x !== null,
            ];
        })->all();

        $sparepart = $baris
            ->flatMap(fn ($b) => collect($b['parts'])->map(fn ($p) => $p + ['tanggal' => $b['tanggal']]))
            ->groupBy(fn ($p) => mb_strtolower($p['part_name'] . '|' . $p['model_type']))
            ->map(fn (Collection $g) => [
                'part_name'  => $g->first()['part_name'],
                'model_type' => $g->first()['model_type'],
                'maker'      => $g->first()['maker'],
                'qty'        => $g->sum('qty'),
                'kali'       => $g->count(),
                'terakhir'   => Carbon::parse($g->max('tanggal'))->format('d/m/Y'),
            ])
            ->sortByDesc('qty')->values()->all();

        $sparepartMingguan = $baris
            ->sortBy('waktu_iso')
            ->flatMap(fn ($b) => collect($b['parts'])->map(fn ($p) => [
                'minggu'     => $b['minggu'],
                'divisi'     => $b['divisi'],
                'tanggal'    => $b['tanggal_tampil'],
                'tgl'        => Carbon::parse($b['tanggal'])->format('d/m/Y'),
                'part_name'  => $p['part_name'],
                'model_type' => $p['model_type'],
                'maker'      => $p['maker'],
                'qty'        => $p['qty'],
                'harga'      => $p['harga'] ?? null,
                'qty_akhir'  => $p['qty_akhir'] ?? null,
                'rrf_no'     => $b['rrf_no'],
            ]))
            ->values()->all();

        $menitTotal = $baris->sum('menit');

        return [
            'periode' => ['tahun' => $tahun, 'bulan' => $bulan, 'hari' => $hariBulan, 'minggu' => $minggu],
            'ringkasan' => [
                'menit'      => $menitTotal,
                'frekuensi'  => $baris->count(),
                'rata_menit' => $baris->count() ? round($menitTotal / $baris->count(), 1) : 0,
                'mesin'      => $baris->map(fn ($b) => self::kunciMesin($b))->unique()->count(),
                'tanpa_zona' => $tanpaZona->count(),
            ],
            'paretoMenit'       => array_slice($this->pareto($baris, 'menit'), 0, 10),
            'paretoFrekuensi'   => array_slice($this->pareto($baris, 'frekuensi'), 0, 10),
            'harian'            => ['baris' => $harian->all(), 'total' => $totalHarian],
            'mingguan'          => $mingguan,
            'perZona'           => $perZona,
            'zonaDetail'        => $zonaDetail,
            'target'            => ['ada' => $adaTarget, 'hari' => $targetHarian, 'bulan' => array_sum($targetHarian)],
            'listProblem'       => $listProblem,
            'sparepart'         => $sparepart,
            'sparepartMingguan' => $sparepartMingguan,
            'tahunan'           => $this->laporanTahunan($tahun, $zona),
        ];
    }

    /* ================================================================
     | LAPORAN TAHUNAN (semua tahun yang ada datanya, bukan cuma 2 tahun)
     ================================================================ */

    public function laporanTahunan(int $tahun, ?string $zona = null): array
    {
        // Tampilkan semua tahun yang ada datanya, termasuk tahun setelah tahun terpilih
        $akhirTahun = max($tahun, (int) MtcDowntimeHistory::max('tahun'));
        $awalTahun  = (int) (MtcDowntimeHistory::min('tahun') ?: $tahun);
        $awalTahun  = max(min($awalTahun, $tahun), $akhirTahun - 9);

        $rrf = $this->ambil(
            Carbon::create($awalTahun, 1, 1, 0, 0, 0, self::TZ)->utc(),
            Carbon::create($akhirTahun, 12, 31, 23, 59, 59, self::TZ)->utc(),
            true
        );

        $hist = MtcDowntimeHistory::whereBetween('tahun', [$awalTahun, $akhirTahun])->get()
            ->groupBy(fn ($h) => $h->tahun . '-' . $h->bulan);

        $tahunList = [];
        $dataTahun = [];

        for ($y = $awalTahun; $y <= $akhirTahun; $y++) {
            $d = $this->gabungTahun($y, $rrf, $hist);
            $t = $this->targetBulanan($y);

            $dataTahun[$y] = $d;
            $tahunList[]   = [
                'tahun'     => $y,
                'menit'     => $zona ? ($d['zona'][$zona]['menit'] ?? array_fill(0, 12, 0)) : $d['total']['menit'],
                'frekuensi' => $zona ? ($d['zona'][$zona]['frek'] ?? array_fill(0, 12, 0)) : $d['total']['frek'],
                'target'    => $zona ? ($t['zona'][$zona] ?? null) : $t['total'],
            ];
        }

        $kini = $dataTahun[$tahun];
        $tIni = $this->targetBulanan($tahun);

        $zonaBulanan = [];
        foreach (self::zonaDivisi() as $kode => $nama) {
            $kode = (string) $kode;

            $zonaBulanan[] = [
                'zona'      => $kode,
                'divisi'    => $nama,
                'label'     => self::labelZona($kode),
                'menit'     => $kini['zona'][$kode]['menit'],
                'frekuensi' => $kini['zona'][$kode]['frek'],
                'target'    => $tIni['zona'][$kode] ?? null,
            ];
        }

        // Kejadian downtime terbesar tiap bulan (hanya bulan yang datanya dari RRF)
        $kejadian = $rrf->filter(fn ($b) => (int) substr($b['tanggal'], 0, 4) === $tahun);
        $kejadian = $zona ? $kejadian->filter(fn ($b) => $b['zona'] === $zona) : $kejadian;
        $activity = [];

        for ($m = 1; $m <= 12; $m++) {
            $top = $kejadian->filter(fn ($b) => $this->bulanDari($b) === $m)->sortByDesc('menit')->first();

            if (!$top) {
                continue;
            }

            $foto = collect($top['photos'])->firstWhere('tipe', 'after') ?? ($top['photos'][0] ?? null);

            $activity[] = [
                'bulan'           => $m,
                'menit'           => $top['menit'],
                'tanggal'         => $top['tanggal_tampil'],
                'line'            => $top['lokasi'] ?: $top['line'],
                'problem'         => $top['problem'],
                'cause'           => $top['cause'],
                'counter_measure' => $top['counter_measure'],
                'rrf_no'          => $top['rrf_no'],
                'foto'            => isset($foto['path']) ? '/storage/' . ltrim($foto['path'], '/') : null,
            ];
        }

        return [
            'tahun'     => $tahun,
            'tahunList' => $tahunList,
            'zona'      => $zonaBulanan,
            'activity'  => $activity,
        ];
    }

    /** Kode zona -> label tampil ("Zona 3 - Sewing"). Zona 3 dan 4 masing-masing berdiri sendiri. */
    public static function zonaTampil(): array
    {
        $out = [];

        foreach (self::zonaDivisi() as $kode => $nama) {
            $out[(string) $kode] = self::labelZona((string) $kode);
        }

        return $out;
    }

    /** Zona yang bisa diisi targetnya: semua zona 1..5. */
    public static function zonaTarget(): array
    {
        return self::zonaTampil();
    }

    /**
     * Downtime 12 bulan per zona + Pareto 10 teratas PER ZONA (setahun).
     * Bulan yang berasal dari import Excel lama tidak bisa dipecah per zona 3/4,
     * selisihnya ditampilkan sebagai segmen "Data import lama" supaya total tetap benar.
     */
    public function zonaTahunan(int $tahun, Collection $rrf): array
    {
        $induk   = array_map('strval', array_keys(self::zonaDivisi()));
        $default = (int) config('mtc.target_default_hari', 10);

        $hist = MtcDowntimeHistory::where('tahun', $tahun)->get()
            ->groupBy(fn ($h) => $h->tahun . '-' . $h->bulan);

        $dasar = $this->gabungTahun($tahun, $rrf, $hist);
        $menu  = $this->targetTahunan($tahun);
        $tHist = $this->targetBulanan($tahun)['zona'];

        $zona = [];
        foreach (self::zonaTampil() as $k => $label) {
            $zona[(string) $k] = [
                'kode'      => (string) $k,
                'label'     => $label,
                'menit'     => array_fill(0, 12, 0),
                'frekuensi' => array_fill(0, 12, 0),
                'target'    => array_fill(0, 12, 0),
            ];
        }

        $zona['lama'] = [
            'kode'      => 'lama',
            'label'     => 'Data import lama (belum dipecah per zona)',
            'menit'     => array_fill(0, 12, 0),
            'frekuensi' => array_fill(0, 12, 0),
            'target'    => array_fill(0, 12, 0),
        ];

        $rrfTahun = $rrf->filter(fn ($b) => (int) substr($b['tanggal'], 0, 4) === $tahun);

        for ($m = 1; $m <= 12; $m++) {
            $i    = $m - 1;
            $hari = Carbon::create($tahun, $m, 1, 0, 0, 0, self::TZ)->daysInMonth;
            $g    = $rrfTahun->filter(fn ($b) => $this->bulanDari($b) === $m);

            $rows = $hist->get($tahun . '-' . $m, collect());
            $all  = $rows->firstWhere('zona', 'ALL');
            $htot = $all ? (int) $all->menit : (int) $rows->whereNotIn('zona', ['ALL', 'ALL_TARGET'])->sum('menit');

            $sumM = 0;
            $sumF = 0;

            foreach ($induk as $k) {
                if ($htot > 0) {
                    // bulan import: pakai data history per zona
                    $zona[$k]['menit'][$i]     = (int) ($dasar['zona'][$k]['menit'][$i] ?? 0);
                    $zona[$k]['frekuensi'][$i] = (int) ($dasar['zona'][$k]['frek'][$i] ?? 0);
                } else {
                    $x = $g->where('zona', $k);
                    $zona[$k]['menit'][$i]     = (int) $x->sum('menit');
                    $zona[$k]['frekuensi'][$i] = $x->count();
                }

                $sumM += $zona[$k]['menit'][$i];
                $sumF += $zona[$k]['frekuensi'][$i];

                $t = ($menu[$k][$i] ?? 0) > 0 ? $menu[$k][$i] : (($tHist[$k][$i] ?? 0) > 0 ? $tHist[$k][$i] : null);

                $zona[$k]['target'][$i] = (int) ($t ?? $default * $hari);
            }

            if ($htot > 0) {
                $zona['lama']['menit'][$i]     = max(0, (int) $dasar['total']['menit'][$i] - $sumM);
                $zona['lama']['frekuensi'][$i] = max(0, (int) $dasar['total']['frek'][$i] - $sumF);
            }
        }

        if (array_sum($zona['lama']['menit']) + array_sum($zona['lama']['frekuensi']) === 0) {
            unset($zona['lama']);
        }

        $total = ['menit' => array_fill(0, 12, 0), 'frekuensi' => array_fill(0, 12, 0), 'target' => array_fill(0, 12, 0)];
        foreach ($zona as $z) {
            foreach (['menit', 'frekuensi', 'target'] as $f) {
                foreach ($z[$f] as $i => $v) {
                    $total[$f][$i] += $v;
                }
            }
        }

        // Pareto 10 teratas setahun, masing-masing zona punya sendiri
        $paretoZona = [];
        foreach ($induk as $k) {
            $x = $rrfTahun->where('zona', $k)->values();

            $paretoZona[] = [
                'kode'            => $k,
                'label'           => self::labelZona($k),
                'total_menit'     => (int) $x->sum('menit'),
                'total_frekuensi' => $x->count(),
                'menit'           => array_slice($this->pareto($x, 'menit'), 0, 10),
                'frekuensi'       => array_slice($this->pareto($x, 'frekuensi'), 0, 10),
            ];
        }

        return [
            'tahun'          => $tahun,
            'zona'           => array_values($zona),
            'total'          => $total,
            'paretoZona'     => $paretoZona,
            'target_default' => $default,
        ];
    }

    /**
     * Downtime 12 bulan satu tahun: total + per zona (menit & frekuensi).
     * Bulan yang punya data di tabel history (total > 0) memakai history, selain itu RRF.
     */
    private function gabungTahun(int $y, Collection $rrf, Collection $hist): array
    {
        $kode = array_map('strval', array_keys(self::zonaDivisi()));
        $out  = ['total' => ['menit' => array_fill(0, 12, 0), 'frek' => array_fill(0, 12, 0)], 'zona' => []];

        foreach ($kode as $z) {
            $out['zona'][$z] = ['menit' => array_fill(0, 12, 0), 'frek' => array_fill(0, 12, 0)];
        }

        for ($m = 1; $m <= 12; $m++) {
            $i      = $m - 1;
            $rows   = $hist->get($y . '-' . $m, collect());
            $semua  = $rows->whereNotIn('zona', ['ALL', 'ALL_TARGET']);
            $all    = $rows->firstWhere('zona', 'ALL');
            $htot   = $all ? (int) $all->menit : (int) $semua->sum('menit');

            if ($htot > 0) {
                $out['total']['menit'][$i] = $htot;
                $out['total']['frek'][$i]  = (int) $semua->sum('frekuensi');

                foreach ($rows->whereIn('zona', $kode) as $r) {
                    $out['zona'][$r->zona]['menit'][$i] = (int) $r->menit;
                    $out['zona'][$r->zona]['frek'][$i]  = (int) $r->frekuensi;
                }

                continue;
            }

            $g = $rrf->filter(fn ($b) => (int) substr($b['tanggal'], 0, 4) === $y && $this->bulanDari($b) === $m);

            $out['total']['menit'][$i] = (int) $g->sum('menit');
            $out['total']['frek'][$i]  = $g->count();

            foreach ($kode as $z) {
                $zz = $g->where('zona', $z);
                $out['zona'][$z]['menit'][$i] = (int) $zz->sum('menit');
                $out['zona'][$z]['frek'][$i]  = $zz->count();
            }
        }

        return $out;
    }

    /**
     * Target menit sebulan (12 angka) satu tahun: ['total' => [...]|null, 'zona' => [kode => [...]|null]].
     * Menu Target Repair (mtc_downtime_targets) menimpa target dari history.
     */
    private function targetBulanan(int $y): array
    {
        $kode = array_map('strval', array_keys(self::zonaDivisi()));
        $hist = MtcDowntimeHistory::where('tahun', $y)->whereNotNull('target')->get();
        $menu = $this->targetTahunan($y);

        $zona = [];
        foreach ($kode as $z) {
            $per = array_fill(0, 12, 0);

            foreach ($hist->where('zona', $z) as $h) {
                $per[$h->bulan - 1] = (int) $h->target;
            }

            foreach ($menu[$z] ?? [] as $i => $v) {
                if ($v > 0) {
                    $per[$i] = $v;
                }
            }

            $zona[$z] = array_sum($per) > 0 ? $per : null;
        }

        $total = array_fill(0, 12, 0);
        for ($i = 0; $i < 12; $i++) {
            $dariMenu = 0;
            foreach ($kode as $z) {
                $dariMenu += $menu[$z][$i] ?? 0;
            }

            if ($dariMenu > 0) {
                $total[$i] = $dariMenu;
                continue;
            }

            $semua = $hist->where('bulan', $i + 1)->firstWhere('zona', 'ALL_TARGET')
                ?? $hist->where('bulan', $i + 1)->firstWhere('zona', 'ALL');

            $total[$i] = $semua ? (int) $semua->target : (int) $hist->where('bulan', $i + 1)->whereIn('zona', $kode)->sum('target');
        }

        return ['total' => array_sum($total) > 0 ? $total : null, 'zona' => $zona];
    }

    /* ================================================================
     | HISTORY MESIN
     ================================================================ */

    public function daftarMesin(string $cari = ''): array
    {
        $list = $this->ambil()
            ->groupBy(fn ($b) => self::kunciMesin($b))
            ->map(function (Collection $g, $kunci) {
                $t = $g->sortByDesc('waktu_iso')->first();

                return [
                    'kunci'    => (string) $kunci,
                    'mesin_no' => $t['mesin_no'],
                    'mesin'    => $t['mesin'],
                    'lokasi'   => $g->pluck('lokasi')->filter()->unique()->values()->all(),
                    'divisi'   => $t['divisi'],
                    'kali'     => $g->count(),
                    'menit'    => $g->sum('menit'),
                    'terakhir' => $t['tanggal_tampil'],
                ];
            })
            ->values();

        if ($cari !== '') {
            $c    = mb_strtolower($cari);
            $list = $list->filter(fn ($m) => str_contains(
                mb_strtolower(implode(' ', [$m['mesin_no'], $m['mesin'], $m['divisi'], implode(' ', $m['lokasi'])])),
                $c
            ));
        }

        return $list->sortByDesc('kali')->values()->all();
    }

    public function riwayat(string $kunci): ?array
    {
        $g = $this->ambil()
            ->filter(fn ($b) => self::kunciMesin($b) === $kunci)
            ->sortBy('waktu_iso')
            ->values();

        if ($g->isEmpty()) {
            return null;
        }

        $mtbf = null;
        if ($g->count() > 1) {
            $selisih = [];
            for ($i = 1; $i < $g->count(); $i++) {
                $selisih[] = abs(Carbon::parse($g[$i]['waktu_iso'])->diffInMinutes(Carbon::parse($g[$i - 1]['waktu_iso']))) / 1440;
            }
            $mtbf = round(array_sum($selisih) / count($selisih), 1);
        }

        $t = $g->last();

        return [
            'kunci'     => $kunci,
            'mesin'     => $t['mesin'],
            'mesin_no'  => $t['mesin_no'],
            'divisi'    => $t['divisi'],
            'lokasi'    => $g->pluck('lokasi')->filter()->unique()->values()->all(),
            'ringkasan' => [
                'kali'      => $g->count(),
                'menit'     => $g->sum('menit'),
                'rata'      => round($g->sum('menit') / $g->count(), 1),
                'mtbf_hari' => $mtbf,
            ],
            'kejadian'  => $g->sortByDesc('waktu_iso')->values()->all(),
        ];
    }

    /* ================================================================
     | PEMBANTU
     ================================================================ */

    public static function kunciMesin(array $b): string
    {
        return $b['mesin_no'] ?: trim(($b['mesin'] ?? '-') . ' | ' . ($b['lokasi'] ?? '-'));
    }

    /**
     * Rapikan kode zona: "3 " -> "3". Penulisan gabungan lama ("3&4") dikembalikan "3 & 4"
     * supaya TIDAK dianggap zona valid (lihat zonaValid) dan muncul di peringatan "belum terpetakan".
     */
    public static function normalZona(?string $z): ?string
    {
        $z = strtoupper(preg_replace('/\s+/', '', (string) $z));

        if ($z === '') {
            return null;
        }

        return in_array($z, ['3&4', '4&3'], true) ? '3 & 4' : $z;
    }

    public static function label(?string $nilai): ?string
    {
        return $nilai ? ucfirst(str_replace('_', ' ', $nilai)) : null;
    }

    public static function gabung5w1h(RrfAnalysis $x): ?string
    {
        $baris = [];

        foreach (['cm_what' => 'What', 'cm_why' => 'Why', 'cm_where' => 'Where', 'cm_when' => 'When', 'cm_who' => 'Who', 'cm_how' => 'How'] as $k => $label) {
            if (filled($x->{$k})) {
                $baris[] = "{$label}: {$x->{$k}}";
            }
        }

        return $baris ? implode("\n", $baris) : null;
    }

    private function bulanDari(array $b): int
    {
        return (int) substr($b['tanggal'], 5, 2);
    }

    private function harianPerLine(Collection $baris, int $hariBulan): array
    {
        return $baris->groupBy('line')->map(function (Collection $g, $line) use ($hariBulan) {
            $per = array_fill(1, $hariBulan, 0);

            foreach ($g as $b) {
                $per[$b['hari']] += $b['menit'];
            }

            return [
                'line'      => (string) $line,
                'divisi'    => $g->first()['divisi'],
                'hari'      => array_values($per),
                'total'     => $g->sum('menit'),
                'frekuensi' => $g->count(),
            ];
        })->sortByDesc('total')->values()->all();
    }

    private function detailZona(Collection $g, int $hariBulan): array
    {
        $problem = $g->groupBy(fn ($b) => mb_strtolower($b['problem']))
            ->map(function (Collection $p) use ($hariBulan) {
                $per = array_fill(1, $hariBulan, 0);

                foreach ($p as $b) {
                    $per[$b['hari']] += $b['menit'];
                }

                return [
                    'problem'   => $p->first()['problem'],
                    'hari'      => array_values($per),
                    'total'     => $p->sum('menit'),
                    'frekuensi' => $p->count(),
                ];
            })
            ->sortByDesc('total')->values()->all();

        return [
            'harian'    => $this->harianPerLine($g, $hariBulan),
            'problem'   => $problem,
            'menit'     => $g->sum('menit'),
            'frekuensi' => $g->count(),
        ];
    }

    public function ambil(?Carbon $dariUtc = null, ?Carbon $sampaiUtc = null, bool $ringan = false): Collection
    {
        $peta  = $this->petaZona();
        $mesin = $this->petaMesin();

        return Rrf::query()
            ->with($ringan ? ['mtcRepair', 'photos'] : ['mtcRepair', 'parts', 'photos'])
            ->where('status', 'terverifikasi')
            ->whereHas('mtcRepair', function ($q) use ($dariUtc, $sampaiUtc) {
                $q->whereNotNull('req_start_at');

                if ($dariUtc && $sampaiUtc) {
                    $q->whereBetween('req_start_at', [
                        $dariUtc->format('Y-m-d H:i:s'),
                        $sampaiUtc->format('Y-m-d H:i:s'),
                    ]);
                }
            })
            ->get()
            ->map(fn (Rrf $rrf) => $this->baris($rrf, $peta, $mesin))
            ->filter()
            ->values();
    }

    private function baris(Rrf $rrf, array $peta, array $mesin = []): ?array
    {
        $r   = $rrf->mtcRepair;
        $raw = $r?->getRawOriginal('req_start_at');

        if (!$r || !$raw) {
            return null;
        }

        $mulai   = Carbon::parse($raw, 'UTC')->setTimezone(self::TZ);
        $zona    = $this->zonaUntuk($r, $peta, $mesin);
        $model   = $this->kodeModel($r->location);
        $problem = trim(preg_replace('/\s+/', ' ', (string) $r->problem)) ?: '(tanpa problem)';
        $parts   = $rrf->relationLoaded('parts') ? $rrf->parts : collect();

        return [
            'rrf_id'          => $rrf->id,
            'rrf_no'          => $rrf->rrf_no,
            'waktu_iso'       => $mulai->format('Y-m-d H:i'),
            'tanggal'         => $mulai->format('Y-m-d'),
            'tanggal_tampil'  => $mulai->format('d/m/Y H:i'),
            'hari'            => (int) $mulai->day,
            'minggu'          => (int) ceil($mulai->day / 7),
            'zona'            => $zona,
            'divisi'          => $zona ? (self::zonaDivisi()[$zona] ?? 'Lainnya') : 'Belum ada zona',
            'line'            => $model ?? (trim((string) $r->location) ?: '-'),
            'lokasi'          => $r->location,
            'model'           => $model,
            'mesin'           => $r->machine,
            'mesin_no'        => $r->machine_no,
            'problem'         => $problem,
            'cause'           => $rrf->cause,
            'counter_measure' => $rrf->counter_measure,
            'pic'             => $rrf->pic_nama,
            'shift'           => $rrf->shift_kerja,
            'menit'           => $rrf->downtime_detik !== null ? intdiv((int) $rrf->downtime_detik, 60) : 0,
            'parts'           => $parts->map(fn ($p) => [
                'part_name'  => $p->part_name,
                'model_type' => $p->model_type,
                'maker'      => $p->maker,
                'qty'        => (int) $p->qty,
                'harga'      => $p->getAttribute('harga'),
                'qty_akhir'  => $p->getAttribute('qty_akhir'),
            ])->values()->all(),
            'photos'          => $rrf->photos->map(fn ($p) => [
                'tipe' => $p->tipe,
                'url'  => '/storage/' . ltrim($p->file_path, '/'),
                'path' => $p->file_path,
            ])->values()->all(),
        ];
    }

    /** no_kontrol (huruf besar, tanpa spasi) -> zona, dari kolom machines.zona */
    private function petaMesin(): array
    {
        return Machine::whereNotNull('zona')->get(['no_kontrol', 'zona'])
            ->mapWithKeys(fn ($m) => [
                strtoupper(preg_replace('/\s+/', '', (string) $m->no_kontrol)) => (string) $m->zona,
            ])
            ->filter(fn ($z) => self::zonaValid($z) !== null)
            ->all();
    }
    /**
     * Peta nama line (menu Zona & Mesin) -> zona tunggal 1..5.
     * Baris yang zonanya bukan zona valid (mis. data lama "3&4") dilewati, bukan ditebak.
     */
    private function petaZona(): array
    {
        $peta = ScheduleZona::withTrashed()
            ->orderByDesc('deleted_at')
            ->get(['zona', 'nama_line'])
            ->filter(fn ($z) => trim((string) $z->nama_line) !== '')
            ->mapWithKeys(function ($z) {
                $nama = mb_strtolower(trim((string) $z->nama_line));

                return [$nama => [
                    'zona'  => self::zonaValid(self::normalZona($z->zona)),
                    'rapat' => preg_replace('/[\s\-_.]+/u', '', $nama),
                ]];
            })
            ->filter(fn ($p) => $p['zona'] !== null)
            ->all();

        uksort($peta, fn ($a, $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));

        return $peta;
    }

    /**
     * Zona sebuah RRF:
     * 1) nama line di menu Zona & Mesin termuat di nama mesin / lokasi (spasi & tanda hubung diabaikan)
     * 2) cadangan: kata kunci divisi pelapor / teks (config mtc.divisi_kata), hanya kalau hasilnya zona valid
     * Selain itu null -> muncul di peringatan "belum terpetakan".
     */
    private function zonaUntuk($repair, array $peta, array $mesin = []): ?string
    {
        // 1) paling pasti: nomor mesin RRF = machines.no_kontrol
        $no = strtoupper(preg_replace('/\s+/', '', (string) $repair->machine_no));

        if ($no !== '' && isset($mesin[$no])) {
            return $mesin[$no];
        }

        // 2) cadangan: nama line di menu Zona & Mesin
        $teks  = mb_strtolower(trim($repair->machine . ' ' . $repair->location));
        $rapat = preg_replace('/[\s\-_.]+/u', '', $teks);

        foreach ($peta as $nama => $p) {
            $nama = (string) $nama;

            if (mb_strlen($nama) < 3) {
                continue;
            }

            if (str_contains($teks, $nama) || (mb_strlen($p['rapat']) >= 3 && str_contains($rapat, $p['rapat']))) {
                return $p['zona'];
            }
        }

        // 3) cadangan: kata kunci divisi
        $divisi = mb_strtolower((string) $repair->division_pelapor);

        foreach (config('mtc.divisi_kata', []) as $kata => $zona) {
            $z = self::zonaValid(self::normalZona((string) $zona));

            if ($z && str_contains($divisi, (string) $kata)) {
                return $z;
            }
        }

        foreach (config('mtc.divisi_kata', []) as $kata => $zona) {
            $z = self::zonaValid(self::normalZona((string) $zona));

            if ($z && str_contains($teks, (string) $kata)) {
                return $z;
            }
        }

        return null;
    }

    private function kodeModel(?string $location): ?string
    {
        if (preg_match('/^\s*(D\s?\d{1,3}\s?[A-Z])(?![A-Z])/i', (string) $location, $m)) {
            return \strtoupper(preg_replace('/\s+/', '', $m[1]));
        }

        return null;
    }

    private function targetHarian(MtcDowntimeTarget $t, int $hariBulan): array
    {
        $per = [];

        for ($d = 1; $d <= $hariBulan; $d++) {
            $per[] = $hariBulan > 1
                ? (int) round($t->target_awal + ($t->target_akhir - $t->target_awal) * ($d - 1) / ($hariBulan - 1))
                : (int) $t->target_awal;
        }

        return $per;
    }

    private function targetPerZona(int $tahun, int $bulan, int $hariBulan): array
    {
        $hasil = [];

        foreach (MtcDowntimeTarget::where('tahun', $tahun)->where('bulan', $bulan)->get() as $t) {
            $hasil[(string) $t->zona] = $this->targetHarian($t, $hariBulan);
        }

        // belum ada target -> default per hari
        foreach (array_keys(self::zonaDivisi()) as $k) {
            $k = (string) $k;

            $hasil[$k] ??= array_fill(0, $hariBulan, (int) config('mtc.target_default_hari', 10));
        }

        return $hasil;
    }

    /** zona => [target menit per bulan (12 angka)] dari menu Target Repair. */
    private function targetTahunan(int $tahun): array
    {
        $hasil = [];

        foreach (MtcDowntimeTarget::where('tahun', $tahun)->get() as $t) {
            $bulan = (int) $t->bulan;

            if ($bulan < 1 || $bulan > 12) {
                continue;
            }

            $z    = (string) $t->zona;
            $hari = Carbon::create($tahun, $bulan, 1, 0, 0, 0, self::TZ)->daysInMonth;

            $hasil[$z] ??= array_fill(0, 12, 0);
            $hasil[$z][$bulan - 1] = array_sum($this->targetHarian($t, $hari));
        }

        return $hasil;
    }

    private function pareto(Collection $baris, string $metrik): array
    {
        $kelompok = $baris
            ->groupBy(fn ($b) => mb_strtolower($b['problem']))
            ->map(function (Collection $g) {
                $div = $g->groupBy('divisi')
                    ->map(fn (Collection $d, $nama) => [
                        'divisi'    => (string) $nama,
                        'menit'     => $d->sum('menit'),
                        'frekuensi' => $d->count(),
                    ])
                    ->sortByDesc('menit')->values()->all();

                return [
                    'problem'    => $g->first()['problem'],
                    'menit'      => $g->sum('menit'),
                    'frekuensi'  => $g->count(),
                    'divisi'     => collect($div)->pluck('divisi')->implode(', '),
                    'per_divisi' => $div,
                ];
            })
            ->sortByDesc($metrik)
            ->values();

        $total = max(1, $kelompok->sum($metrik));
        $kum   = 0;

        return $kelompok->map(function ($k) use ($metrik, $total, &$kum) {
            $kum += $k[$metrik];
            $k['kumulatif'] = round($kum / $total * 100, 1);

            return $k;
        })->all();
    }
}