<?php

namespace App\Services;

use App\Models\MtcDowntimeHistory;
use App\Models\MtcDowntimeTarget;
use App\Models\MtcZona;
use App\Models\Rrf;
use App\Models\RrfAnalysis;
use App\Models\ScheduleZona;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Models\MtcWeeklySetting;

/**
 * Laporan mesin (pengganti Excel "Reduce Pareto Problem Mesin") dari RRF "terverifikasi".
 * - req_start_at tersimpan UTC -> dikonversi ke WIB.
 * - Downtime = rrf.downtime_detik / 60.
 * - Zona = zona tunggal 1..5 (Zona 3 dan 4 berdiri sendiri), dipetakan dari menu Zona & Mesin
 *   (lihat petaZona() dan zonaUntuk()): kata divisi dicocokkan dengan divisi pelapor RRF, kata lokasi dengan
 *   lokasi / nama mesin RRF. Kolom zona di Daftar Mesin hanya informasi, tidak dipakai di sini.
 * - Grafik tahunan: bulan yang punya data di mtc_downtime_histories (hasil import Excel)
 *   memakai data itu; bulan lain memakai RRF.
 * - List problem menampilkan SEMUA RRF (per bulan atau setahun). Problem yang masuk 10 besar
 *   pareto (menit) zonanya diberi peringkat (badge "Pareto #n") di halaman Index.
 *
 * OPTIMASI:
 * - ambil() di-memo per instance (query yang sama dalam satu request hanya jalan sekali).
 * - peta zona / target di-memo per instance.
 * - data multi-tahun tidak memuat foto/part, dan hanya mulai dari bulan yang benar-benar butuh RRF.
 * - pengelompokan per bulan dilakukan sekali (bukan filter ulang 12x per tahun).
 */
class LaporanMesinService
{
    private const TZ = 'Asia/Jakarta';
    /** Target total per bulan dari Excel Resume Downtime. */
    private const TARGET_EXCEL = [2024 => 1967, 2025 => 1225];

    /** Target total per bulan yang dipatok SPV. Menimpa Target Repair. */
    private const TARGET_TETAP = [2026 => 900];

    /** @var array<string, Collection> hasil ambil() per kombinasi argumen */
    private array $memoAmbil = [];

    /** @var array<string, Collection> data multi-tahun per "tahun|foto" */
    private array $memoRentang = [];

    /** @var array<int, array> batas tahun tampil per tahun terpilih */
    private array $memoBatas = [];

    private ?array $memoPetaZona = null;

    /** @var array<int, Collection> */
    private array $memoMenuTarget = [];
    private array $memoHistTarget = [];

    /** @var array<int, Collection> */
    private array $memoLibur = [];

    /** @var array<string, string>|null cache zona_divisi per request */
    private static ?array $cacheZonaDivisi = null;

    public static function clearZonaCache(): void
    {
        self::$cacheZonaDivisi = null;
    }

    /** Zona -> divisi (dari config/mtc.php + zona tambahan dari menu Zona & Mesin). */
    public static function zonaDivisi(): array
    {
        if (self::$cacheZonaDivisi !== null) {
            return self::$cacheZonaDivisi;
        }

        $hasil = [];
        foreach (config('mtc.zona_divisi', []) as $k => $v) {
            $hasil[(string) $k] = (string) $v;
        }

        try {
            if (Schema::hasTable('mtc_zonas')) {
                foreach (MtcZona::orderBy('id')->get(['kode', 'divisi']) as $z) {
                    $kode = (string) $z->kode;

                    if ($kode !== '' && !array_key_exists($kode, $hasil)) {
                        $hasil[$kode] = (string) $z->divisi;
                    }
                }
            }

            if (Schema::hasTable('schedule_zonas')) {
                $baris = ScheduleZona::orderBy('no')->orderBy('id')
                    ->get(['zona', 'nama_line', 'kata_divisi']);

                foreach ($baris as $b) {
                    $kode = self::normalZona($b->zona);

                    if (
                        $kode === null
                        || str_contains($kode, '&')
                        || str_contains($kode, ',')
                        || in_array($kode, ['ALL', 'ALL_TARGET', 'LAMA', '-'], true)
                    ) {
                        continue;
                    }

                    if (!array_key_exists($kode, $hasil)) {
                        $kataDiv = ScheduleZona::pecahKata($b->kata_divisi);
                        $hasil[$kode] = $kataDiv ? ucfirst($kataDiv[0]) : (trim((string) $b->nama_line) ?: $kode);
                    }
                }
            }
        } catch (\Throwable) {
            // aman saat boot/artisan sebelum tabel siap
        }

        return self::$cacheZonaDivisi = $hasil;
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

    /**
     * @param bool $ringkas true = hanya bagian yang dipakai halaman Laporan (Index.jsx):
     *                      tanpa harian total, mingguan, pareto, sparepart, dan tanpa activity/foto tahunan.
     *                      List problem diberi peringkat pareto 10 besar (badge) tapi TIDAK difilter.
     *                      Export Excel tetap memanggil tanpa $ringkas (hasil sama seperti dulu).
     */
    public function laporanBulanan(int $tahun, int $bulan, ?string $zona = null, ?int $minggu = null, bool $ringkas = false): array
    {
        $awal      = Carbon::create($tahun, $bulan, 1, 0, 0, 0, self::TZ);
        $hariBulan = $awal->daysInMonth;

        $baris = $this->ambilBulan($tahun, $bulan);

        if ($zona) {
            $baris = $baris->filter(fn ($b) => $b['zona'] === $zona)->values();
        }

        if ($minggu) {
            $baris = $baris->filter(fn ($b) => $b['minggu'] === $minggu)->values();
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

        // Tahunan dihitung lebih dulu supaya data multi-tahun (memo) dipakai ulang untuk peringkat pareto
        $tahunan = $this->laporanTahunan($tahun, $zona, !$ringkas);

        // Halaman Index: peringkat pareto 10 besar tiap zona (setahun) untuk badge di List problem
        $top = $ringkas ? $this->kunciParetoTop($this->ambilTahun($tahun)) : null;

        $analisa = RrfAnalysis::whereIn('rrf_id', $baris->pluck('rrf_id'))->get()->keyBy('rrf_id');

        // LIST PROBLEM INTERNAL (kolom mengikuti Excel), SEMUA RRF bulan itu, urut tanggal naik
        $listProblem = $baris->sortBy('waktu_iso')->values()
            ->map(fn ($b, $i) => $this->itemList($b, $i + 1, $analisa, $top))
            ->all();

        $menitTotal = $baris->sum('menit');

        $hasil = [
            'periode' => ['tahun' => $tahun, 'bulan' => $bulan, 'hari' => $hariBulan, 'minggu' => $minggu],
            'ringkasan' => [
                'menit'      => $menitTotal,
                'frekuensi'  => $baris->count(),
                'rata_menit' => $baris->count() ? round($menitTotal / $baris->count(), 1) : 0,
                'mesin'      => $baris->map(fn ($b) => self::kunciMesin($b))->unique()->count(),
                'tanpa_zona' => $tanpaZona->count(),
            ],
            'perZona'     => $perZona,
            'zonaDetail'  => $zonaDetail,
            'target'      => ['ada' => $adaTarget, 'hari' => $targetHarian, 'bulan' => array_sum($targetHarian)],
            'listProblem' => $listProblem,
            'tahunan'     => $tahunan,
        ];

        if ($ringkas) {
            return $hasil;
        }

        /* ---- bagian di bawah ini hanya dipakai Export Excel, bukan halaman Index ---- */

        $harian      = collect($this->harianPerLine($baris, $hariBulan));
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

        return $hasil + [
            'paretoMenit'       => array_slice($this->pareto($baris, 'menit'), 0, 10),
            'paretoFrekuensi'   => array_slice($this->pareto($baris, 'frekuensi'), 0, 10),
            'harian'            => ['baris' => $harian->all(), 'total' => $totalHarian],
            'mingguan'          => $mingguan,
            'sparepart'         => $sparepart,
            'sparepartMingguan' => $sparepartMingguan,
        ];
    }

    /* ================================================================
     | LIST PROBLEM
     ================================================================ */

    /**
     * List problem SETAHUN: semua RRF terverifikasi tahun itu (lengkap dengan part & foto).
     * Dipakai tab "List problem" mode Setahun (dimuat lazy, hanya saat toggle dibuka).
     * Problem yang masuk 10 besar pareto zonanya diberi peringkat (badge).
     */
    public function listProblemTahunan(int $tahun): array
    {
        $top = $this->kunciParetoTop($this->ambilTahun($tahun));

        $baris = $this->ambil(
            Carbon::create($tahun, 1, 1, 0, 0, 0, self::TZ)->utc(),
            Carbon::create($tahun, 12, 31, 23, 59, 59, self::TZ)->utc()
        );

        $analisa = RrfAnalysis::whereIn('rrf_id', $baris->pluck('rrf_id'))->get()->keyBy('rrf_id');

        return $baris->sortBy('waktu_iso')->values()
            ->map(fn ($b, $i) => $this->itemList($b, $i + 1, $analisa, $top))
            ->all();
    }

    /** Kunci "zona|problem" (huruf kecil) untuk mencocokkan RRF dengan pareto. */
    private function kunciTop(?string $zona, ?string $problem): string
    {
        return ($zona ?? '-') . '|' . mb_strtolower((string) $problem);
    }

    /** "zona|problem" => peringkat (1..10) untuk 10 besar pareto (menit) tiap zona, setahun. */
    private function kunciParetoTop(Collection $rrfTahun): array
    {
        $out = [];

        foreach (array_map('strval', array_keys(self::zonaDivisi())) as $k) {
            $x = $rrfTahun->where('zona', $k)->values();

            foreach (array_slice($this->pareto($x, 'menit'), 0, 10) as $i => $p) {
                $out[$this->kunciTop($k, $p['problem'])] = $i + 1;
            }
        }

        return $out;
    }

    /** Satu baris List problem (dipakai versi bulanan dan tahunan). */
    private function itemList(array $b, int $no, Collection $analisa, ?array $top): array
    {
        $x = $analisa->get($b['rrf_id']);

        return [
            'no'               => $no,
            'rrf_id'           => $b['rrf_id'],
            'rrf_no'           => $b['rrf_no'],
            'tanggal'          => $b['tanggal_tampil'],
            'pic'              => $b['pic'],
            'line'             => $b['lokasi'] ?: $b['line'],
            'model'            => $b['model'],
            'shift'            => $b['shift'],
            'ket'              => $b['ket'],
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
            'peringkat'        => $top[$this->kunciTop($b['zona'], $b['problem'])] ?? null,
        ];
    }

    /* ================================================================
     | LAPORAN TAHUNAN (semua tahun yang ada datanya, bukan cuma 2 tahun)
     ================================================================ */

    /**
     * @param bool $denganActivity true = ikut menyusun "activity" (kejadian terbesar tiap bulan, butuh foto).
     *                             Halaman Index tidak memakai activity, jadi dikirim false.
     */
    public function laporanTahunan(int $tahun, ?string $zona = null, bool $denganActivity = true): array
    {
        [$awalTahun, $akhirTahun] = $this->batasTahun($tahun);

        $hist = MtcDowntimeHistory::whereBetween('tahun', [$awalTahun, $akhirTahun])->get()
            ->groupBy(fn ($h) => $h->tahun . '-' . $h->bulan);

        $this->muatTarget($awalTahun, $akhirTahun);

        $rrf  = $this->ambilRentang($tahun, $awalTahun, $akhirTahun, $hist, $denganActivity);
        $grup = $this->grupBulan($rrf);

        $tahunList = [];
        $dataTahun = [];

        for ($y = $awalTahun; $y <= $akhirTahun; $y++) {
            $d = $this->gabungTahun($y, $grup, $hist);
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
        $activity = [];

        if ($denganActivity) {
            for ($m = 1; $m <= 12; $m++) {
                $g = $grup->get($tahun . '-' . $m, collect());

                if ($zona) {
                    $g = $g->filter(fn ($b) => $b['zona'] === $zona);
                }

                $top = $g->sortByDesc('menit')->first();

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

        $grup = $this->grupBulan($rrf);

        $dasar = $this->gabungTahun($tahun, $grup, $hist);
        $menu  = $this->targetTahunan($tahun);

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
            $hari = $this->jumlahHariKerja($tahun, $m);
            $g    = $grup->get($tahun . '-' . $m, collect());

            $htot = $this->totalHist($hist->get($tahun . '-' . $m, collect()));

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

                $t = ($menu[$k][$i] ?? 0) > 0 ? $menu[$k][$i] : null;

                $zona[$k]['target'][$i] = (int) ($t ?? $default * $this->jumlahHariKerja($tahun, $m, $k));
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

        if ($tetap = self::targetTotal($tahun)) {
            $total['target'] = array_fill(0, 12, $tetap);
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
            'paretoSemua'    => [
                'menit'     => $this->paretoPisahZona($rrfTahun, 'menit'),
                'frekuensi' => $this->paretoPisahZona($rrfTahun, 'frekuensi'),
            ],
            'target_default' => $default,
        ];
    }

    /**
     * Downtime 12 bulan satu tahun: total + per zona (menit & frekuensi).
     * Bulan yang punya data di tabel history (total > 0) memakai history, selain itu RRF.
     *
     * @param Collection $grup RRF yang sudah dikelompokkan per bulan (lihat grupBulan), kunci "tahun-bulan"
     */
    private function gabungTahun(int $y, Collection $grup, Collection $hist): array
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
            $htot   = $this->totalHist($rows);

            if ($htot > 0) {
                $out['total']['menit'][$i] = $htot;
                $out['total']['frek'][$i]  = (int) $semua->sum('frekuensi');

                foreach ($rows->whereIn('zona', $kode) as $r) {
                    $out['zona'][$r->zona]['menit'][$i] = (int) $r->menit;
                    $out['zona'][$r->zona]['frek'][$i]  = (int) $r->frekuensi;
                }

                continue;
            }

            $g = $grup->get($y . '-' . $m, collect());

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

    /** Total menit history satu bulan: baris "ALL" kalau ada, selain itu jumlah semua zona. */
    private function totalHist(Collection $rows): int
    {
        $all = $rows->firstWhere('zona', 'ALL');

        return $all
            ? (int) $all->menit
            : (int) $rows->whereNotIn('zona', ['ALL', 'ALL_TARGET'])->sum('menit');
    }

    /** RRF dikelompokkan per bulan satu kali: kunci "tahun-bulan" (angka, tanpa nol di depan). */
    private function grupBulan(Collection $rrf): Collection
    {
        return $rrf->groupBy(fn ($b) => ((int) substr($b['tanggal'], 0, 4)) . '-' . ((int) substr($b['tanggal'], 5, 2)));
    }

    /**
     * Target menit sebulan (12 angka) satu tahun: ['total' => [...]|null, 'zona' => [kode => [...]|null]].
     * Menu Target Repair (mtc_downtime_targets) menimpa target dari history.
     */
    /** Target total per bulan: isian dari halaman Laporan, kalau kosong pakai TARGET_TETAP. */
    public static function targetTotal(int $tahun): ?int
    {
        $data = json_decode(Storage::get('mtc_target_total.json') ?? '[]', true);

        return $data[$tahun] ?? (self::TARGET_TETAP[$tahun] ?? null);
    }

    private function targetBulanan(int $y): array
    {
        $menu    = $this->targetTahunan($y);
        $default = (int) config('mtc.target_default_hari', 10);
        $zona    = [];
        $total   = array_fill(0, 12, 0);

        foreach (array_map('strval', array_keys(self::zonaDivisi())) as $z) {
            for ($i = 0; $i < 12; $i++) {
                $v = ($menu[$z][$i] ?? 0) > 0 ? $menu[$z][$i] : $default * $this->jumlahHariKerja($y, $i + 1, $z);
                $zona[$z][$i] = $v;
                $total[$i] += $v;
            }
        }

        // pakai target Excel kalau bulan itu tidak diisi di menu Target Repair
        if (isset(self::TARGET_EXCEL[$y])) {
            for ($i = 0; $i < 12; $i++) {
                if (collect($menu)->every(fn ($m) => ($m[$i] ?? 0) <= 0)) {
                    $total[$i] = self::TARGET_EXCEL[$y];
                }
            }
        }

        // target total yang diisi lewat halaman Laporan (2026 default 900)
        if ($tetap = self::targetTotal($y)) {
            $total = array_fill(0, 12, $tetap);
        }

        return ['total' => $total, 'zona' => $zona];
    }

    /** Muat target semua tahun sekaligus (2 query), supaya targetBulanan/targetTahunan tidak query per tahun. */
    private function muatTarget(int $awal, int $akhir): void
    {
        $menu = MtcDowntimeTarget::whereBetween('tahun', [$awal, $akhir])->get()->groupBy('tahun');
        $hist = MtcDowntimeHistory::whereBetween('tahun', [$awal, $akhir])->whereNotNull('target')->get()->groupBy('tahun');

        for ($y = $awal; $y <= $akhir; $y++) {
            $this->memoMenuTarget[$y] = $menu->get($y, collect());
            $this->memoHistTarget[$y] = $hist->get($y, collect());
        }
    }

    /* ================================================================
     | HISTORY MESIN
     ================================================================ */

    public function daftarMesin(string $cari = ''): array
    {
        // daftar mesin tidak butuh part maupun foto
        $list = $this->ambil(null, null, true, false)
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

    /* ================================================================
     | PENGAMBILAN DATA RRF
     ================================================================ */

    /** RRF satu bulan (WIB), lengkap dengan part & foto. Dipakai laporan bulanan dan weekly (di-memo). */
    public function ambilBulan(int $tahun, int $bulan): Collection
    {
        $awal  = Carbon::create($tahun, $bulan, 1, 0, 0, 0, self::TZ);
        $akhir = $awal->copy()->endOfMonth();

        return $this->ambil($awal->copy()->utc(), $akhir->copy()->utc());
    }

    /**
     * RRF satu tahun penuh, versi ringan (tanpa part dan foto).
     * Kalau data multi-tahun sudah diambil di request yang sama, dipakai ulang (tanpa query lagi).
     */
    public function ambilTahun(int $tahun): Collection
    {
        foreach ([0, 1] as $foto) {
            $ada = $this->memoRentang[$tahun . '|' . $foto] ?? null;

            if ($ada) {
                return $ada->filter(fn ($b) => (int) substr($b['tanggal'], 0, 4) === $tahun)->values();
            }
        }

        return $this->ambil(
            Carbon::create($tahun, 1, 1, 0, 0, 0, self::TZ)->utc(),
            Carbon::create($tahun, 12, 31, 23, 59, 59, self::TZ)->utc(),
            true,
            false
        );
    }

    /** Batas tahun yang ditampilkan di grafik tahunan: [awal, akhir]. */
    private function batasTahun(int $tahun): array
    {
        return [$tahun - 2, $tahun];
    }

    /**
     * RRF multi-tahun untuk grafik tahunan. Tanpa part, foto hanya kalau diminta.
     * RRF hanya dipakai untuk bulan yang TIDAK punya data history, jadi query dimulai dari
     * tahun paling awal yang punya bulan kosong di history (minimal tahun terpilih).
     */
    private function ambilRentang(int $tahun, int $awal, int $akhir, Collection $hist, bool $foto): Collection
    {
        $kunci = $tahun . '|' . (int) $foto;

        if (isset($this->memoRentang[$kunci])) {
            return $this->memoRentang[$kunci];
        }

        $mulai = $tahun;

        for ($y = $awal; $y < $tahun; $y++) {
            for ($m = 1; $m <= 12; $m++) {
                if ($this->totalHist($hist->get($y . '-' . $m, collect())) <= 0) {
                    $mulai = $y;
                    break 2;
                }
            }
        }

        return $this->memoRentang[$kunci] = $this->ambil(
            Carbon::create($mulai, 1, 1, 0, 0, 0, self::TZ)->utc(),
            Carbon::create($akhir, 12, 31, 23, 59, 59, self::TZ)->utc(),
            true,
            $foto
        );
    }

    /**
     * @param bool $ringan     true = tanpa part
     * @param bool $denganFoto false = tanpa foto
     */
    public function ambil(?Carbon $dariUtc = null, ?Carbon $sampaiUtc = null, bool $ringan = false, bool $denganFoto = true): Collection
    {
        $kunci = ($dariUtc?->getTimestamp() ?? 0) . '|' . ($sampaiUtc?->getTimestamp() ?? 0) . '|' . (int) $ringan . '|' . (int) $denganFoto;

        if (isset($this->memoAmbil[$kunci])) {
            return $this->memoAmbil[$kunci];
        }

        $peta = $this->petaZona();

        $with = ['mtcRepair'];

        if (!$ringan) {
            $with[] = 'parts';
        }

        if ($denganFoto) {
            $with[] = 'photos';
        }

        return $this->memoAmbil[$kunci] = Rrf::query()
            ->with($with)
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
            ->map(fn (Rrf $rrf) => $this->baris($rrf, $peta))
            ->filter()
            ->values();
    }

    private function baris(Rrf $rrf, array $peta): ?array
    {
        $r   = $rrf->mtcRepair;
        $raw = $r?->getRawOriginal('req_start_at');

        if (!$r || !$raw) {
            return null;
        }

        $mulai   = Carbon::parse($raw, 'UTC')->setTimezone(self::TZ);
        $zona    = $this->zonaUntuk($r, $peta);
        $model   = $this->kodeModel($r->location);
        $problem = trim(preg_replace('/\s+/', ' ', (string) $r->problem)) ?: '(tanpa problem)';
        $parts   = $rrf->relationLoaded('parts') ? $rrf->parts : collect();
        $photos  = $rrf->relationLoaded('photos') ? $rrf->photos : collect();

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
            'ket'             => $rrf->remark,
            'model'           => $model,
            'mesin'           => $r->machine,
            'mesin_no'        => $r->machine_no,
            'divisi_pelapor'  => $r->division_pelapor,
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
            'photos'          => $photos->map(fn ($p) => [
                'tipe' => $p->tipe,
                'url'  => '/storage/' . ltrim($p->file_path, '/'),
                'path' => $p->file_path,
            ])->values()->all(),
        ];
    }

    /* ================================================================
     | PEMETAAN ZONA (dari menu Zona & Mesin)
     ================================================================ */

    /**
     * Aturan dari menu Zona & Mesin, urut No terkecil dulu (baris yang dihapus tidak ikut).
     * Baris yang zonanya bukan satu angka 1-5 (mis. data lama "3 & 4") dilewati, bukan ditebak.
     *
     * @return array<int, array{zona:string, divisi:array<int,string>, lokasi:array<int,string>}>
     */
    private function petaZona(): array
    {
        if ($this->memoPetaZona !== null) {
            return $this->memoPetaZona;
        }

        $aturan = [];

        $baris = ScheduleZona::orderBy('no')->orderBy('id')
            ->get(['id', 'no', 'zona', 'nama_line', 'kata_divisi', 'kata_kunci']);

        foreach ($baris as $b) {
            $zona = self::zonaValid(self::normalZona($b->zona));

            if ($zona === null) {
                continue;
            }

            $divisi = self::regexList($b->daftarKataDivisi());
            $lokasi = self::regexList($b->daftarKataKunci());

            if (!$divisi && !$lokasi) {
                continue;
            }

            $aturan[] = ['zona' => $zona, 'divisi' => $divisi, 'lokasi' => $lokasi];
        }

        return $this->memoPetaZona = $aturan;
    }

    /** Daftar kata -> daftar regex (kata kurang dari 3 huruf diabaikan). */
    private static function regexList(array $kataList): array
    {
        $out = [];

        foreach ($kataList as $kata) {
            $kata = mb_strtolower(trim((string) $kata));

            if (mb_strlen($kata) >= 3) {
                $out[] = self::regexKata($kata);
            }
        }

        return $out;
    }

    /** Ubah kata jadi regex: spasi, tanda hubung, titik, garis bawah di antara huruf diabaikan. */
    private static function regexKata(string $kata): string
    {
        $huruf = preg_split('//u', preg_replace('/[\s\-_.]+/u', '', $kata), -1, PREG_SPLIT_NO_EMPTY);
        $pola  = implode('[\s\-_.]*', array_map(fn ($c) => preg_quote($c, '/'), $huruf));
        $akhir = preg_match('/\d$/', $kata) ? '(?!\d)' : '';   // "d26" cocok D26A, tidak cocok D260

        return '/(?<![a-z0-9])' . $pola . $akhir . '/iu';
    }

    private static function cocokSalahSatu(array $regexList, string $teks): bool
    {
        foreach ($regexList as $re) {
            if (preg_match($re, $teks)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Zona sebuah RRF. Baris menu Zona & Mesin dicek berurutan dari No terkecil; baris pertama yang SEMUA
     * syaratnya terpenuhi menang:
     *  - kata divisi : salah satu ada di divisi pelapor RRF (kalau diisi)
     *  - kata lokasi : salah satu ada di lokasi / nama mesin RRF (kalau diisi)
     *  - keduanya kosong -> nama line dipakai sebagai kata lokasi
     * Tidak ada yang cocok -> null (muncul di peringatan "belum terpetakan", tidak ditebak).
     */
    private function zonaUntuk($repair, array $peta): ?string
    {
        $divisi = mb_strtolower(trim((string) $repair->division_pelapor));
        $teks   = mb_strtolower(trim($repair->machine . ' ' . $repair->location));

        foreach ($peta as $a) {
            if ($a['divisi'] && !self::cocokSalahSatu($a['divisi'], $divisi)) {
                continue;
            }

            if ($a['lokasi'] && !self::cocokSalahSatu($a['lokasi'], $teks)) {
                continue;
            }

            return $a['zona'];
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
            if (!$this->hariKerja((int) $t->tahun, (int) $t->bulan, $d, (string) $t->zona)) {
                $per[] = 0;   // Sabtu dan Minggu tidak punya target
                continue;
            }

            $per[] = $hariBulan > 1
                ? (int) round($t->target_awal + ($t->target_akhir - $t->target_awal) * ($d - 1) / ($hariBulan - 1))
                : (int) $t->target_awal;
        }

        return $per;
    }

    /** Hari kerja = Senin sampai Jumat (Sabtu dan Minggu libur). */
    private function hariKerja(int $tahun, int $bulan, int $hari, ?string $zona = null): bool
    {
        foreach (config('mtc.lantai', []) as $lantai => $l) {
            if (!in_array($zona, array_map('strval', $l['zona']), true)) continue;

            $libur = $this->memoLibur["$tahun-$bulan-$lantai"] ??=
                MtcWeeklySetting::where(compact('tahun', 'bulan', 'lantai'))->first()?->hari_libur ?? false;

            if (is_array($libur)) return !in_array($hari, array_map('intval', $libur), true);
        }

        return !in_array(Carbon::create($tahun, $bulan, $hari, 0, 0, 0, self::TZ)->dayOfWeek, [0, 6], true);
    }

    public function jumlahHariKerja(int $tahun, int $bulan, ?string $zona = null): int
    {
        $n = Carbon::create($tahun, $bulan, 1, 0, 0, 0, self::TZ)->daysInMonth;
        $k = 0;

        for ($d = 1; $d <= $n; $d++) {
            if ($this->hariKerja($tahun, $bulan, $d, $zona)) $k++;
        }

        return $k;
    }

    private function targetPerZona(int $tahun, int $bulan, int $hariBulan): array
    {
        $hasil = [];

        $rows = ($this->memoMenuTarget[$tahun]
            ??= MtcDowntimeTarget::where('tahun', $tahun)->get())
            ->where('bulan', $bulan);

        foreach ($rows as $t) {
            $hasil[(string) $t->zona] = $this->targetHarian($t, $hariBulan);
        }

        // belum ada target -> default per hari
        foreach (array_keys(self::zonaDivisi()) as $k) {
            $k = (string) $k;

            $hasil[$k] ??= array_map(
                fn ($d) => $this->hariKerja($tahun, $bulan, $d, $k) ? (int) config('mtc.target_default_hari', 10) : 0,
                range(1, $hariBulan)
            );
        }

        return $hasil;
    }

    /** zona => [target menit per bulan (12 angka)] dari menu Target Repair. */
    private function targetTahunan(int $tahun): array
    {
        $hasil = [];

        $rows = $this->memoMenuTarget[$tahun]
            ??= MtcDowntimeTarget::where('tahun', $tahun)->get();

        foreach ($rows as $t) {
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

    /** 10 teratas semua zona, problem yang sama di zona berbeda dihitung terpisah. */
    private function paretoPisahZona(Collection $baris, string $metrik): array
    {
        $semua = $baris->groupBy(fn ($b) => $b['zona'] ?? '-')
            ->flatMap(fn (Collection $g, $zona) => collect($this->pareto($g->values(), $metrik))
                ->map(fn ($p) => [
                    'problem'    => $p['problem'],
                    'menit'      => $p['menit'],
                    'frekuensi'  => $p['frekuensi'],
                    'per_divisi' => [['divisi' => self::labelZona((string) $zona), 'menit' => $p['menit'], 'frekuensi' => $p['frekuensi']]],
                ]))
            ->sortByDesc($metrik)
            ->values();

        $total = max(1, $semua->sum($metrik));
        $kum   = 0;

        return $semua->take(10)->map(function ($p) use ($metrik, $total, &$kum) {
            $kum += $p[$metrik];
            $p['kumulatif'] = round($kum / $total * 100, 1);

            return $p;
        })->values()->all();
    }

    /** Activity perbaikan untuk dashboard: 'bulanan' (seperti Excel), 'bulan10' dan 'top10'. */
    public function activityTahunan(int $tahun): array
    {
        $rrf = $this->ambil(
            Carbon::create($tahun, 1, 1, 0, 0, 0, self::TZ)->utc(),
            Carbon::create($tahun, 12, 31, 23, 59, 59, self::TZ)->utc(),
            true,
            true
        );

        $analisa = RrfAnalysis::whereIn('rrf_id', $rrf->pluck('rrf_id'))->get()->keyBy('rrf_id');

        $isi = function (array $b, ?int $total = null) use ($analisa) {
            $a     = $analisa->get($b['rrf_id']);
            $cause = $a?->root_cause ?: $b['cause'];

            return [
                'rrf_id'         => $b['rrf_id'],
                'bulan'          => (int) substr($b['tanggal'], 5, 2),
                'menit'          => $total ?? $b['menit'],
                'problem'        => $b['problem'],
                'zona'           => $b['zona'] ? self::labelZona($b['zona']) : 'Belum ada zona',
                // teks bawaan impor bukan cause sebenarnya
                'cause'          => str_starts_with((string) $cause, 'Impor Excel') ? null : $cause,
                'countermeasure' => $a?->cm_how ?: ($a?->cm_what ?: $b['counter_measure']),
                'foto'           => collect($b['photos'])->where('tipe', 'before')->pluck('url')->values()->all(),
                'ket'            => $b['ket'],
            ];
        };

        // satu kejadian terlama tiap bulan
        $bulanan = $rrf->groupBy(fn ($b) => (int) substr($b['tanggal'], 5, 2))
            ->sortKeys()
            ->map(fn (Collection $g) => $isi($g->sort(fn ($x, $y) =>
                [$y['menit'], $analisa->has($y['rrf_id'])] <=> [$x['menit'], $analisa->has($x['rrf_id'])]
            )->first()))
            ->values()->all();

        // 10 problem terbesar; wakilnya yang sudah dianalisa, kalau belum ada yang terlama
        $peringkat = fn (Collection $data) => $data->groupBy(fn ($b) => $this->kunciTop($b['zona'], $b['problem']))
            ->map(fn (Collection $g) => [
                'total' => $g->sum('menit'),
                'kali'  => $g->count(),
                'wakil' => $g->sort(fn ($x, $y) =>
                    [$analisa->has($y['rrf_id']), $y['menit']] <=> [$analisa->has($x['rrf_id']), $x['menit']]
                )->first(),
            ])
            ->sortBy([['total', 'desc'], ['kali', 'desc']])
            ->take(10)
            ->map(fn ($g) => $isi($g['wakil'], $g['total']))
            ->values()->all();

        // 10 besar tiap bulan, kuncinya nomor bulan
        $bulan10 = $rrf->groupBy(fn ($b) => (int) substr($b['tanggal'], 5, 2))
            ->map($peringkat)
            ->all();

        return ['bulanan' => $bulanan, 'bulan10' => $bulan10, 'top10' => $peringkat($rrf)];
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