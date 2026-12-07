<?php

namespace App\Support;

use App\Http\Controllers\CheckSheetController;
use App\Models\CheckSheetAbnormality;
use App\Models\CheckSheetBbmItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Semua data dashboard Check Sheet (tahunan, Januari - Desember).
 *
 *  rutin / laporan / total : pengecekan harian, satuan MESIN-HARI
 *                            (mesin lengkap = semua item harian hari itu dicentang)
 *  abn / terbuka / kpi     : abnormality (per bulan, yang masih terbuka)
 *  kwh, planact, monitoring: per tipe
 *
 * Hari kerja SATU sumber: CheckSheetController::petaHariKerjaTahun().
 */
class CheckSheetDashboardExtra
{
    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public static function build(int $tahun): array
    {
        return self::rutinDanAbnormalitas($tahun) + [
            'kwh' => self::kwh($tahun),
            'planact' => self::planAct($tahun),
            'monitoring' => self::monitoring($tahun),
        ];
    }

    /** Persen aman: data terlalu sedikit -> null */
    private static function persen(int $isi, int $wajib): ?float
    {
        return $wajib >= CheckSheetController::MIN_WAJIB
            ? min(100, round($isi / $wajib * 100, 1))
            : null;
    }

    private static function median(array $a): float
    {
        if (! $a) {
            return 0.0;
        }

        sort($a);
        $n = count($a);

        return $n % 2 ? (float) $a[intdiv($n, 2)] : ($a[$n / 2 - 1] + $a[$n / 2]) / 2;
    }

    /** 5 teratas + "Lainnya", per bulan. Return [series, total]. */
    private static function seriesTop(array $bulanan, int $top = 5): array
    {
        $total = array_map('array_sum', $bulanan);
        arsort($total);

        $nama = array_keys($total);
        $series = [];

        foreach (array_slice($nama, 0, $top) as $m) {
            $series[] = [
                'name' => $m,
                'values' => array_map(fn ($b) => round($bulanan[$m][$b] ?? 0, 1), range(1, 12)),
            ];
        }

        $lain = array_slice($nama, $top);

        if ($lain) {
            $series[] = [
                'name' => 'Lainnya',
                'values' => array_map(
                    fn ($b) => round(array_sum(array_map(fn ($m) => $bulanan[$m][$b] ?? 0, $lain)), 1),
                    range(1, 12)
                ),
            ];
        }

        return [$series, array_sum($total)];
    }

    // =====================================================
    // RUTIN + ABNORMALITY
    //
    // Satuan = MESIN-HARI, bukan item. Satu mesin pada satu hari kerja
    // "lengkap" kalau semua item harian yang sudah ada hari itu dicentang.
    //  - mesin dihitung sejak centang pertamanya di tahun itu
    //    (mesin yang belum dipakai tidak menurunkan persen)
    //  - hari ini tidak masuk persen, tampil terpisah (belum_hari_ini)
    //  - hanya item harian; item mingguan / bulanan tidak ikut dihitung
    // =====================================================

    private static function rutinDanAbnormalitas(int $tahun): array
    {
        $awal = "{$tahun}-01-01";
        $akhir = "{$tahun}-12-31";
        $hariIni = now()->startOfDay();
        $hariIniStr = $hariIni->toDateString();
        $fokus = $tahun === $hariIni->year ? $hariIni->month : ($tahun < $hariIni->year ? 12 : 1);

        $kosong = [
            'tahun' => $tahun,
            'divisi' => [],
            'laporan' => [],
            'total' => [],
            'rutin' => [],
            'kpi' => ['abnormal_total' => 0, 'abnormal_selesai' => 0, 'abnormal_terbuka' => 0],
            'abn' => ['rata_umur' => 0, 'terlama' => 0, 'terbuka_total' => 0, 'terhubung' => 0],
            'terbuka' => [],
        ];

        $divisiList = DB::table('divisis as d')
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('check_sheets as s')
                    ->whereColumn('s.divisi_id', 'd.id')
                    ->whereNull('s.deleted_at');
            })
            ->orderBy('d.id')
            ->pluck('d.nama_divisi')
            ->all();

        if (! $divisiList) {
            return $kosong;
        }

        // filter dasar: item harian di check sheet rutin
        $dasar = fn ($q) => $q
            ->whereNull('i.deleted_at')
            ->whereNull('s.deleted_at')
            ->where('s.pakai_actual', 0)
            ->where('s.pakai_plan_act', 0)
            ->whereRaw("COALESCE(i.frekuensi, 'daily') = 'daily'");

        // ---------- item per check sheet ----------
        $items = $dasar(
            DB::table('check_sheet_items as i')
                ->join('check_sheets as s', 's.id', '=', 'i.check_sheet_id')
                ->join('divisis as d', 'd.id', '=', 's.divisi_id')
                ->leftJoin('lines as l', 'l.id', '=', 's.line_id')
        )->get([
            'i.check_sheet_id as sid',
            'i.created_at',
            's.nama_checksheet as cs',
            'd.nama_divisi as divisi',
            DB::raw("COALESCE(l.nama_line, '-') as mesin"),
        ]);

        $sheet = [];

        foreach ($items as $it) {
            $sheet[$it->sid] ??= ['mesin' => $it->mesin, 'cs' => $it->cs, 'divisi' => $it->divisi, 'dibuat' => []];
            $sheet[$it->sid]['dibuat'][] = $it->created_at ? substr((string) $it->created_at, 0, 10) : $awal;
        }

        foreach ($sheet as &$s) {
            sort($s['dibuat']);
        }
        unset($s);

        // jumlah item yang sudah ada pada tanggal $d
        $wajibPada = function (array $dibuat, string $d): int {
            $n = 0;

            foreach ($dibuat as $x) {
                if ($x > $d) {
                    break;
                }

                $n++;
            }

            return $n;
        };

        // ---------- centang: jumlah item tercentang per check sheet per tanggal ----------
        $isi = [];

        $rows = $dasar(
            DB::table('check_sheet_checklists as c')
                ->join('check_sheet_items as i', 'i.id', '=', 'c.check_sheet_item_id')
                ->join('check_sheets as s', 's.id', '=', 'i.check_sheet_id')
        )
            ->where('c.status', 1)
            ->whereBetween('c.tanggal', [$awal, $akhir])
            ->selectRaw('i.check_sheet_id as sid, DATE(c.tanggal) as tgl, COUNT(DISTINCT c.check_sheet_item_id) as n')
            ->groupBy('i.check_sheet_id', DB::raw('DATE(c.tanggal)'))
            ->get();

        foreach ($rows as $r) {
            $isi[$r->sid][(string) $r->tgl] = (int) $r->n;
        }

        // ---------- hitung mesin-hari per divisi per bulan ----------
        $peta = CheckSheetController::petaHariKerjaTahun($tahun);

        $hariKerja = [];

        foreach ($peta as $t => $k) {
            if ($k && $t < $hariIniStr) {
                $hariKerja[] = $t;
            }
        }

        $agg = [];            // [divisi][bulan] => ['w' => due, 'i' => lengkap]
        $belumDipakai = 0;

        foreach ($sheet as $sid => $s) {
            $tk = $isi[$sid] ?? [];

            if (! $tk) {
                $belumDipakai++;

                continue;
            }

            $mulai = min(array_keys($tk));

            foreach ($hariKerja as $t) {
                if ($t < $mulai) {
                    continue;
                }

                $w = $wajibPada($s['dibuat'], $t);

                if ($w === 0) {
                    continue;
                }

                $m = (int) substr($t, 5, 2);

                $agg[$s['divisi']][$m]['w'] = ($agg[$s['divisi']][$m]['w'] ?? 0) + 1;

                if (($tk[$t] ?? 0) >= $w) {
                    $agg[$s['divisi']][$m]['i'] = ($agg[$s['divisi']][$m]['i'] ?? 0) + 1;
                }
            }
        }

        // ---------- hari ini ----------
        $hariIniKerja = $tahun === (int) $hariIni->year && ($peta[$hariIniStr] ?? false);
        $belumHariIni = [];
        $mesinHariIni = 0;
        $mesinSelesai = 0;

        if ($hariIniKerja) {
            foreach ($sheet as $sid => $s) {
                $tk = $isi[$sid] ?? [];

                if (! $tk) {
                    continue;
                }

                $w = $wajibPada($s['dibuat'], $hariIniStr);

                if ($w === 0) {
                    continue;
                }

                $mesinHariIni++;
                $n = min($tk[$hariIniStr] ?? 0, $w);

                if ($n >= $w) {
                    $mesinSelesai++;
                } else {
                    $belumHariIni[] = [
                        'mesin' => $s['mesin'],
                        'checksheet' => $s['cs'],
                        'divisi' => $s['divisi'],
                        'sisa' => $w - $n,
                        'total' => $w,
                    ];
                }
            }

            usort($belumHariIni, fn ($a, $b) => $b['sisa'] <=> $a['sisa']);
        }

        // ---------- abnormality per bulan per divisi (1 query) ----------
        $selesai = array_map('strtolower', CheckSheetAbnormality::STATUS_SELESAI);

        $abnRows = DB::table('check_sheet_abnormalities as a')
            ->join('check_sheets as s', 's.id', '=', 'a.check_sheet_id')
            ->join('divisis as d', 'd.id', '=', 's.divisi_id')
            ->whereNull('a.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereBetween('a.tanggal', [$awal, $akhir])
            ->selectRaw('MONTH(a.tanggal) as bulan, d.nama_divisi as divisi, LOWER(TRIM(a.status)) as st, COUNT(*) as n')
            ->groupBy(DB::raw('MONTH(a.tanggal)'), 'd.nama_divisi', DB::raw('LOWER(TRIM(a.status))'))
            ->get();

        $abnDiv = [];   // [bulan][divisi] => jumlah
        $abnSel = [];   // [bulan] => selesai
        $abnBuka = [];  // [bulan] => belum selesai

        foreach ($abnRows as $r) {
            $m = (int) $r->bulan;
            $abnDiv[$m][$r->divisi] = ($abnDiv[$m][$r->divisi] ?? 0) + (int) $r->n;

            if (in_array((string) $r->st, $selesai, true)) {
                $abnSel[$m] = ($abnSel[$m] ?? 0) + (int) $r->n;
            } else {
                $abnBuka[$m] = ($abnBuka[$m] ?? 0) + (int) $r->n;
            }
        }

        // ---------- susun laporan 12 bulan ----------
        $laporan = [];
        $total = [];

        foreach ($divisiList as $dv) {
            $total[$dv] = [
                'centang' => 0, 'diisi' => 0, 'target' => 0, 'persen' => null, 'abnormality' => 0,
                'mingguan' => ['diisi' => 0, 'target' => 0, 'persen' => null],
                'bulanan' => ['diisi' => 0, 'target' => 0, 'persen' => null],
            ];
        }

        $allI = 0;
        $allW = 0;
        $fokI = 0;
        $fokW = 0;

        foreach (self::BULAN as $no => $nama) {
            $row = [
                'bulan' => $no,
                'nama_bulan' => mb_substr($nama, 0, 3),
                'centang' => [], 'wajib' => [], 'persen' => [],
                'persen_mingguan' => [], 'persen_bulanan' => [],
                'abnormality' => [],
                'abn_selesai' => $abnSel[$no] ?? 0,
                'abn_terbuka' => $abnBuka[$no] ?? 0,
            ];

            foreach ($divisiList as $dv) {
                $w = $agg[$dv][$no]['w'] ?? 0;
                $i = $agg[$dv][$no]['i'] ?? 0;
                $a = $abnDiv[$no][$dv] ?? 0;

                $row['centang'][$dv] = $i;
                $row['wajib'][$dv] = $w;
                $row['persen'][$dv] = self::persen($i, $w);
                $row['persen_mingguan'][$dv] = null;
                $row['persen_bulanan'][$dv] = null;
                $row['abnormality'][$dv] = $a;

                $total[$dv]['centang'] += $i;
                $total[$dv]['diisi'] += $i;
                $total[$dv]['target'] += $w;
                $total[$dv]['abnormality'] += $a;

                $allI += $i;
                $allW += $w;

                if ($no === $fokus) {
                    $fokI += $i;
                    $fokW += $w;
                }
            }

            $laporan[] = $row;
        }

        foreach ($divisiList as $dv) {
            $total[$dv]['persen'] = self::persen($total[$dv]['diisi'], $total[$dv]['target']);
        }

        // ---------- abnormality yang masih terbuka (semua tahun) ----------
        $terbukaAbn = CheckSheetAbnormality::query()
            ->with(['checkSheet.divisi:id,nama_divisi', 'line:id,nama_line'])
            ->withCount('preventifMesins')
            ->belumSelesai()
            ->orderBy('tanggal')
            ->get();

        $totalUmur = 0;
        $terlama = 0;
        $terhubung = 0;
        $daftar = [];

        foreach ($terbukaAbn as $a) {
            $umur = (int) $a->tanggal->copy()->startOfDay()->diffInDays($hariIni);

            $totalUmur += $umur;
            $terlama = max($terlama, $umur);

            if ($a->preventif_mesins_count > 0) {
                $terhubung++;
            }

            $daftar[] = [
                'abnormality' => (string) $a->abnormality,
                'divisi' => $a->checkSheet?->divisi?->nama_divisi,
                'mesin' => $a->line?->nama_line ?: $a->checkSheet?->nama_checksheet,
                'checksheet' => $a->checkSheet?->nama_checksheet,
                'pic' => $a->pic,
                'umur' => $umur,
            ];
        }

        $nBuka = $terbukaAbn->count();

        return [
            'tahun' => $tahun,
            'divisi' => $divisiList,
            'laporan' => $laporan,
            'total' => $total,
            'rutin' => [
                'bulan_fokus_no' => $fokus,
                'bulan_fokus' => self::BULAN[$fokus],
                'hari_ini_kerja' => $hariIniKerja,
                'belum_hari_ini' => array_slice($belumHariIni, 0, 8),
                // kompatibilitas PDF / kode lama
                'frekuensi' => [[
                    'key' => 'daily', 'label' => 'Harian (mesin lengkap)',
                    'diisi' => $allI, 'seharusnya' => $allW, 'persen' => self::persen($allI, $allW),
                ]],
                'terendah' => [],
                'heatmap' => ['hari' => [], 'rows' => []],
                'kpi' => [
                    'persen_harian' => self::persen($allI, $allW),
                    'persen_bulan' => self::persen($fokI, $fokW),
                    'diisi_harian' => $allI,
                    'wajib_harian' => $allW,
                    'persen_mingguan' => null,
                    'persen_bulanan' => null,
                    'sheet_fokus' => count($sheet) - $belumDipakai,
                    'sheet_rendah' => 0,
                    'sheet_tidak_aktif' => $belumDipakai,
                    'belum_hari_ini' => count($belumHariIni),
                    'mesin_hari_ini' => $mesinHariIni,
                    'mesin_selesai_hari_ini' => $mesinSelesai,
                ],
            ],
            'kpi' => [
                'abnormal_total' => array_sum($abnSel) + array_sum($abnBuka),
                'abnormal_selesai' => array_sum($abnSel),
                'abnormal_terbuka' => $nBuka,
            ],
            'abn' => [
                'rata_umur' => $nBuka > 0 ? round($totalUmur / $nBuka, 1) : 0,
                'terlama' => $terlama,
                'terbuka_total' => $nBuka,
                'terhubung' => $terhubung,
            ],
            'terbuka' => array_slice($daftar, 0, 10),
        ];
    }

    // =====================================================
    // KWH / METER
    // - Konsumsi = selisih pembacaan sebelumnya (item + line sama), dibagi
    //   jumlah hari kalau mencakup libur (Senin setelah libur bukan lonjakan).
    // - Anomali: meter turun, hari kerja kosong berturut-turut (>= 3), lonjakan.
    // =====================================================

    private static function kwh(int $tahun): array
    {
        $awal = "{$tahun}-01-01";
        $akhir = "{$tahun}-12-31";
        $mulai = Carbon::create($tahun, 1, 1)->subDays(31)->toDateString();

        $rows = DB::table('check_sheet_checklists as c')
            ->join('check_sheet_items as i', 'i.id', '=', 'c.check_sheet_item_id')
            ->join('check_sheets as s', 's.id', '=', 'i.check_sheet_id')
            ->leftJoin('lines as l', 'l.id', '=', 'c.line_id')
            ->whereNull('i.deleted_at')
            ->whereNull('s.deleted_at')
            ->where('s.pakai_actual', 1)
            ->whereNotNull('c.actual')
            ->whereBetween('c.tanggal', [$mulai, $akhir])
            ->orderBy('c.check_sheet_item_id')
            ->orderBy('c.line_id')
            ->orderBy('c.tanggal')
            ->get([
                'c.check_sheet_item_id as item_id',
                'c.line_id',
                'c.tanggal',
                'c.actual',
                'i.created_at as dibuat_item',
                's.nama_checksheet',
                'l.nama_line',
            ]);

        if ($rows->isEmpty()) {
            return ['ada' => false];
        }

        $peta = CheckSheetController::petaHariKerjaTahun($tahun);
        $hariIni = now()->startOfDay();
        $hariIniStr = $hariIni->toDateString();
        $fokus = $tahun === $hariIni->year ? $hariIni->month : ($tahun < $hariIni->year ? 12 : null);
        $fokusStr = $fokus ? sprintf('%04d-%02d', $tahun, $fokus) : null;

        $hkFokus = [];

        if ($fokus) {
            foreach ($peta as $t => $k) {
                if ($k && str_starts_with($t, $fokusStr) && $t <= $hariIniStr) {
                    $hkFokus[] = $t;
                }
            }
        }

        $prev = [];
        $bulanan = [];    // [mesin][bulan] => konsumsi
        $laju = [];       // [mesin][] => ['tgl','r']
        $info = [];       // [kunci] => ['mesin','dibuat']
        $bacaKerja = [];  // [kunci][tgl] => true (hari kerja, bulan fokus)
        $anom = [];
        $hariData = 0;

        foreach ($rows as $r) {
            $mesin = $r->nama_line ?: $r->nama_checksheet;
            $kunci = $r->item_id . '-' . $r->line_id;
            $tgl = substr((string) $r->tanggal, 0, 10);
            $akt = (float) $r->actual;

            $p = $prev[$kunci] ?? null;
            $prev[$kunci] = ['t' => $tgl, 'a' => $akt];

            if ($tgl < $awal) {
                continue;
            }

            $b = (int) substr($tgl, 5, 2);

            $info[$kunci] ??= [
                'mesin' => $mesin,
                'dibuat' => $r->dibuat_item ? substr((string) $r->dibuat_item, 0, 10) : $awal,
            ];

            if ($fokus && $b === $fokus) {
                $hariData = max($hariData, (int) substr($tgl, 8, 2));
                $bacaKerja[$kunci] ??= [];

                if ($peta[$tgl] ?? false) {
                    $bacaKerja[$kunci][$tgl] = true;
                }
            }

            if (! $p) {
                continue;
            }

            $d = $akt - $p['a'];

            if ($d < 0) {
                $anom[] = ['jenis' => 'turun', 'tanggal' => $tgl, 'mesin' => $mesin, 'nilai' => round(-$d, 1)];

                continue;
            }

            $gap = max(1, (int) round((strtotime($tgl . ' UTC') - strtotime($p['t'] . ' UTC')) / 86400));

            $bulanan[$mesin][$b] = ($bulanan[$mesin][$b] ?? 0) + $d;
            $laju[$mesin][] = ['tgl' => $tgl, 'r' => $d / $gap];
        }

        [$series, $totalTahun] = self::seriesTop($bulanan);

        $totalFokus = 0;

        if ($fokus) {
            foreach ($bulanan as $per) {
                $totalFokus += $per[$fokus] ?? 0;
            }
        }

        // ---------- hari kerja kosong berturut-turut (bulan fokus) ----------
        foreach ($bacaKerja as $k => $dibaca) {
            $run = 0;
            $maxRun = 0;
            $runStart = null;
            $bestStart = null;

            foreach ($hkFokus as $t) {
                if ($t < $info[$k]['dibuat']) {
                    continue;
                }

                if (isset($dibaca[$t])) {
                    $run = 0;

                    continue;
                }

                // hari ini belum dibaca bukan kelalaian
                if ($t === $hariIniStr) {
                    continue;
                }

                if ($run === 0) {
                    $runStart = $t;
                }

                if (++$run > $maxRun) {
                    $maxRun = $run;
                    $bestStart = $runStart;
                }
            }

            if ($maxRun >= 3) {
                $anom[] = ['jenis' => 'kosong', 'tanggal' => $bestStart, 'mesin' => $info[$k]['mesin'], 'hari' => $maxRun];
            }
        }

        // ---------- lonjakan: laju harian > 1.5x median mesin itu ----------
        foreach ($laju as $mesin => $list) {
            if (count($list) < 5) {
                continue;
            }

            $med = self::median(array_column($list, 'r'));

            if ($med <= 0) {
                continue;
            }

            foreach ($list as $x) {
                if ($x['r'] > $med * 1.5) {
                    $anom[] = [
                        'jenis' => 'lonjak',
                        'tanggal' => $x['tgl'],
                        'mesin' => $mesin,
                        'nilai' => round($x['r'], 1),
                        'rata' => round($med, 1),
                        'rasio' => round($x['r'] / $med, 1),
                    ];
                }
            }
        }

        $prioritas = ['turun' => 0, 'kosong' => 1, 'lonjak' => 2];

        usort($anom, fn ($a, $b) => [$prioritas[$a['jenis']], -($a['rasio'] ?? 0), $b['tanggal']]
            <=> [$prioritas[$b['jenis']], -($b['rasio'] ?? 0), $a['tanggal']]);

        return [
            'ada' => true,
            'bulan_fokus' => $fokus ? self::BULAN[$fokus] : null,
            'total_tahun' => round($totalTahun, 1),
            'total_fokus' => round($totalFokus, 1),
            // rata-rata per HARI KALENDER (meter tetap jalan di hari libur)
            'rata_harian' => $hariData > 0 ? round($totalFokus / $hariData, 1) : 0,
            'bulanan' => $series,
            'anomali' => array_slice($anom, 0, 10),
        ];
    }

    // =====================================================
    // PLAN / ACT
    // Plan dan Act dicocokkan seperti Preventif (Plan yang bergeser tetap terhitung).
    // Plan HARI INI yang belum di-Act belum dianggap terlewat.
    // =====================================================

    private static function planAct(int $tahun): array
    {
        $awal = "{$tahun}-01-01";
        $akhir = "{$tahun}-12-31";
        $akhirPlus = Carbon::create($tahun, 12, 31)->addDays(60)->toDateString();

        $rows = DB::table('check_sheet_checklists as c')
            ->join('check_sheet_items as i', 'i.id', '=', 'c.check_sheet_item_id')
            ->join('check_sheets as s', 's.id', '=', 'i.check_sheet_id')
            ->leftJoin('lines as l', 'l.id', '=', 'c.line_id')
            ->whereNull('i.deleted_at')
            ->whereNull('s.deleted_at')
            ->where('s.pakai_plan_act', 1)
            ->where(fn ($q) => $q->where('c.plan', 1)->orWhere('c.status', 1))
            ->whereBetween('c.tanggal', [$awal, $akhirPlus])
            ->get([
                'c.check_sheet_item_id as item_id',
                'c.line_id',
                'c.tanggal',
                'c.plan',
                'c.status',
                'c.catatan',
                'c.catatan_plan',
                'i.inspection_point',
                's.nama_checksheet',
                'l.nama_line',
            ]);

        $adaPlan = $rows->contains(
            fn ($r) => (int) $r->plan === 1 && substr((string) $r->tanggal, 0, 10) <= $akhir
        );

        if (! $adaPlan) {
            return ['ada' => false];
        }

        $hariN = fn (string $d) => intdiv(strtotime($d . ' UTC'), 86400);
        $tglDari = fn (int $n) => gmdate('Y-m-d', $n * 86400);
        $bulanDari = fn (int $n) => (int) gmdate('n', $n * 86400);
        $tahunDari = fn (int $n) => (int) gmdate('Y', $n * 86400);

        $grup = [];

        foreach ($rows as $r) {
            $tgl = substr((string) $r->tanggal, 0, 10);
            $n = $hariN($tgl);
            $k = $r->item_id . '-' . $r->line_id;

            $grup[$k] ??= [
                'mesin' => $r->nama_line ?: $r->nama_checksheet,
                'item' => $r->inspection_point,
                'plans' => [], 'acts' => [], 'catP' => [], 'catA' => [],
            ];

            if ((int) $r->plan === 1 && $tgl <= $akhir) {
                $grup[$k]['plans'][] = $n;

                if (trim((string) $r->catatan_plan) !== '') {
                    $grup[$k]['catP'][$n] = trim((string) $r->catatan_plan);
                }
            }

            if ((int) $r->status === 1) {
                $grup[$k]['acts'][] = $n;

                if (trim((string) $r->catatan) !== '') {
                    $grup[$k]['catA'][$n] = trim((string) $r->catatan);
                }
            }
        }

        $kosong = [
            'jadwal' => 0, 'act' => 0, 'tepat' => 0, 'terlambat' => 0,
            'lebih_awal' => 0, 'tanpa_jadwal' => 0, 'overdue' => 0, 'upcoming' => 0,
        ];

        $bulanan = [];

        foreach (range(1, 12) as $b) {
            $bulanan[$b] = ['bulan' => $b, 'nama_bulan' => self::BULAN[$b]] + $kosong;
        }

        $hariIniN = $hariN(now()->toDateString());
        $pairs = [];
        $berjalan = 0;

        foreach ($grup as $g) {
            $m = JadwalMatcher::cocokkan($g['plans'], $g['acts'], 30, 7);

            foreach (array_unique($g['plans']) as $n) {
                $bulanan[$bulanDari($n)]['jadwal']++;
            }

            foreach (array_unique($g['acts']) as $n) {
                if ($tahunDari($n) === $tahun) {
                    $bulanan[$bulanDari($n)]['act']++;
                }
            }

            foreach ($m['tepat'] as $n) {
                $bulanan[$bulanDari($n)]['tepat']++;
            }

            foreach ($m['pasangan'] as [$pn, $an]) {
                $d = $an - $pn;

                $bulanan[$bulanDari($pn)][$d > 0 ? 'terlambat' : 'lebih_awal']++;

                $pairs[] = [
                    'item' => $g['item'],
                    'divisi' => $g['mesin'],
                    'plan' => $tglDari($pn),
                    'act' => $tglDari($an),
                    'selisih' => $d,
                    'lintas_bulan' => $bulanDari($an) !== $bulanDari($pn) || $tahunDari($an) !== $tahun,
                    'catatan' => $g['catA'][$an] ?? $g['catP'][$pn] ?? null,
                ];
            }

            // Act tanpa Plan: dipisah, TIDAK dihitung sebagai pencapaian
            foreach ($m['act_sisa'] as $n) {
                if ($tahunDari($n) === $tahun) {
                    $bulanan[$bulanDari($n)]['tanpa_jadwal']++;
                }
            }

            foreach ($m['plan_sisa'] as $n) {
                if ($n < $hariIniN) {
                    $bulanan[$bulanDari($n)]['overdue']++;
                } else {
                    $bulanan[$bulanDari($n)]['upcoming']++;

                    if ($n === $hariIniN) {
                        $berjalan++;
                    }
                }
            }
        }

        $bulanan = array_values($bulanan);
        $jml = fn (string $k) => array_sum(array_column($bulanan, $k));

        $rs = [
            'jadwal' => $jml('jadwal'),
            'tepat' => $jml('tepat'),
            'terlambat' => $jml('terlambat'),
            'lebih_awal' => $jml('lebih_awal'),
            'tanpa_jadwal' => $jml('tanpa_jadwal'),
            'overdue' => $jml('overdue'),
            'upcoming' => $jml('upcoming'),
            'berjalan' => $berjalan,
        ];

        $rs['selesai'] = $rs['tepat'] + $rs['terlambat'] + $rs['lebih_awal'];
        $rs['jatuh_tempo'] = max($rs['jadwal'] - $rs['upcoming'], 0);
        $rs['persen_selesai'] = self::persen($rs['selesai'], $rs['jatuh_tempo']);
        $rs['persen_tepat'] = self::persen($rs['tepat'], $rs['jatuh_tempo']);

        return [
            'ada' => true,
            'bulanan' => $bulanan,
            'ringkasan' => $rs,
            'pergeseran' => JadwalMatcher::ringkasPergeseran($pairs, [3, 7, 14], 'hari', 12),
        ];
    }

    // =====================================================
    // MONITORING (Running Hours) + BBM (solar)
    // Input per MINGGU (blok 7 hari: 1-7, 8-14, 15-21, 22-28, 29-akhir).
    //  - minggu yang sudah berlalu   -> wajib diinput
    //  - minggu yang sedang berjalan -> tidak ditagih
    //  - minggu sebelum item dibuat  -> diabaikan
    // =====================================================

    private static function mingguBelum($items, array $minggu, array $blocks, string $hariIniStr): array
    {
        $belum = [];

        foreach ($items as $it) {
            $dibuat = $it->created_at ? substr((string) $it->created_at, 0, 10) : '0000-00-00';

            foreach ($blocks as $b) {
                if ($b['akhir'] >= $hariIniStr || $b['akhir'] < $dibuat) {
                    continue;
                }

                if (($minggu[$it->id][$b['bulan']][$b['week']] ?? null) === null) {
                    $belum[] = [
                        'mesin' => $it->mesin,
                        'item' => $it->item,
                        'periode' => 'Minggu ' . $b['week'] . ' ' . self::BULAN[$b['bulan']],
                        'mulai' => $b['mulai'],
                    ];
                }
            }
        }

        return $belum;
    }

    private static function monitoring(int $tahun): array
    {
        $hariIni = now()->startOfDay();
        $hariIniStr = $hariIni->toDateString();

        $mon = DB::table('check_sheet_monitoring_items as mi')
            ->join('check_sheets as s', 's.id', '=', 'mi.check_sheet_id')
            ->leftJoin('lines as l', 'l.id', '=', 's.line_id')
            ->whereNull('mi.deleted_at')
            ->whereNull('s.deleted_at')
            ->where('s.pakai_monitoring', 1)
            ->get([
                'mi.id', 'mi.created_at', 'mi.nama_item as item',
                DB::raw('COALESCE(l.nama_line, s.nama_checksheet) as mesin'),
            ]);

        $bbm = DB::table('check_sheet_bbm_items as bi')
            ->join('check_sheets as s', 's.id', '=', 'bi.check_sheet_id')
            ->leftJoin('lines as l', 'l.id', '=', 's.line_id')
            ->whereNull('bi.deleted_at')
            ->whereNull('s.deleted_at')
            ->where('s.pakai_bbm', 1)
            ->get([
                'bi.id', 'bi.created_at', 'bi.nama_item as item',
                'bi.solar_per_menit as rate', 's.bbm_kali_60 as kali60',
                DB::raw('COALESCE(l.nama_line, s.nama_checksheet) as mesin'),
            ]);

        if ($mon->isEmpty() && $bbm->isEmpty()) {
            return ['ada' => false];
        }

        $ambilMinggu = function (string $tabel, string $kolomItem) use ($tahun) {
            $hasil = [];

            foreach (DB::table($tabel)->where('tahun', $tahun)
                ->get([$kolomItem, 'bulan', 'week', 'running_hours']) as $w) {
                $hasil[$w->{$kolomItem}][(int) $w->bulan][(int) $w->week] =
                    $w->running_hours !== null ? (float) $w->running_hours : null;
            }

            return $hasil;
        };

        $mw = $ambilMinggu('check_sheet_monitoring_weeks', 'monitoring_item_id');
        $wb = $ambilMinggu('check_sheet_bbm_weeks', 'bbm_item_id');

        // ---------- blok minggu yang sudah berlalu ----------
        $fokus = $tahun === $hariIni->year ? $hariIni->month : ($tahun < $hariIni->year ? 12 : 1);
        $batas = $tahun < $hariIni->year ? 12 : ($tahun === $hariIni->year ? $hariIni->month : 0);

        $blocks = [];

        for ($m = 1; $m <= $batas; $m++) {
            $dim = Carbon::create($tahun, $m, 1)->daysInMonth;

            for ($w = 1; $w <= (int) ceil($dim / 7); $w++) {
                $blocks[] = [
                    'bulan' => $m,
                    'week' => $w,
                    'mulai' => sprintf('%04d-%02d-%02d', $tahun, $m, ($w - 1) * 7 + 1),
                    'akhir' => sprintf('%04d-%02d-%02d', $tahun, $m, min($w * 7, $dim)),
                ];
            }
        }

        $belum = array_merge(
            self::mingguBelum($mon, $mw, $blocks, $hariIniStr),
            self::mingguBelum($bbm, $wb, $blocks, $hariIniStr)
        );

        usort($belum, fn ($a, $b) => $b['mulai'] <=> $a['mulai']);

        // ---------- konsumsi solar ----------
        $bulananBbm = [];
        $rhFokus = 0.0;
        $konsFokus = 0.0;

        foreach ($bbm as $it) {
            $rate = (float) $it->rate;
            $kali60 = (bool) $it->kali60;

            foreach ($wb[$it->id] ?? [] as $m => $ws) {
                foreach ($ws as $rh) {
                    if ($rh === null) {
                        continue;
                    }

                    $kons = CheckSheetBbmItem::hitungKonsumsi($rh, $rate, $kali60) ?? 0.0;

                    $bulananBbm[$it->mesin][$m] = ($bulananBbm[$it->mesin][$m] ?? 0) + $kons;

                    if ($m === $fokus) {
                        $rhFokus += $rh;
                        $konsFokus += $kons;
                    }
                }
            }
        }

        [$seriesBbm, $totalBbm] = self::seriesTop($bulananBbm);

        return [
            'ada' => true,
            'bulan_fokus' => self::BULAN[$fokus],
            'ada_bbm' => $bbm->isNotEmpty(),
            'kpi' => [
                'belum_total' => count($belum),
                'konsumsi_fokus' => round($konsFokus, 1),
                'konsumsi_tahun' => round($totalBbm, 1),
                'rh_fokus' => round($rhFokus, 1),
            ],
            'belum' => array_slice($belum, 0, 10),
            'bbm' => ['bulanan' => $seriesBbm],
        ];
    }
}