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
 *  rutin / laporan / total : pengecekan harian, satuan MESIN per bulan
 *                            (mesin lengkap = SEMUA item harian dalam SATU shift/grup
 *                             (A atau B) pada minimal 1 hari kerja dicentang)
 *  abn / terbuka / kpi     : abnormality (per bulan, yang masih terbuka)
 *  kwh, planact, monitoring: per tipe, masing-masing punya 'persen_bulan'
 *                            (array 12 nilai, null = tidak ada kewajiban)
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

    /** Persen aman: tidak ada penyebut -> null */
    private static function persen(int $isi, int $wajib): ?float
    {
        return $wajib > 0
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

    /** Dari agregat [bulan => ['w' => wajib, 'i' => isi]] jadi 12 persen. */
    private static function persenBulanDari(array $agg): array
    {
        return array_map(
            fn ($m) => self::persen((int) ($agg[$m]['i'] ?? 0), (int) ($agg[$m]['w'] ?? 0)),
            range(1, 12)
        );
    }

    // =====================================================
    // RUTIN + ABNORMALITY
    //
    // Satu mesin pada satu hari kerja "lengkap" kalau SEMUA item harian dalam
    // SALAH SATU shift/grup (A atau B) yang sudah ada hari itu dicentang.
    //  - divisi dihitung sejak bulan pertama ada centang
    //  - centang mundur (sebelum item diinput) tetap dihitung
    //  - "Mesin sudah dicek hari ini": penyebut = SEMUA check sheet harian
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

        // ---------- item per check sheet, dikelompokkan per shift/grup (A, B) ----------
        $items = $dasar(
            DB::table('check_sheet_items as i')
                ->join('check_sheets as s', 's.id', '=', 'i.check_sheet_id')
                ->join('divisis as d', 'd.id', '=', 's.divisi_id')
                ->leftJoin('lines as l', 'l.id', '=', 's.line_id')
        )->get([
            'i.check_sheet_id as sid',
            'i.created_at',
            DB::raw("COALESCE(i.shift, '-') as shf"),
            's.nama_checksheet as cs',
            'd.nama_divisi as divisi',
            DB::raw("COALESCE(l.nama_line, '-') as mesin"),
        ]);

        $sheet = [];

        foreach ($items as $it) {
            $sheet[$it->sid] ??= ['mesin' => $it->mesin, 'cs' => $it->cs, 'divisi' => $it->divisi, 'dibuat' => []];
            $sheet[$it->sid]['dibuat'][$it->shf][] = $it->created_at ? substr((string) $it->created_at, 0, 10) : $awal;
        }

        foreach ($sheet as &$s) {
            foreach ($s['dibuat'] as &$list) {
                sort($list);
            }
            unset($list);
        }
        unset($s);

        // tanggal centang pertama tiap check sheet
        $awalIsi = $dasar(
            DB::table('check_sheet_checklists as c')
                ->join('check_sheet_items as i', 'i.id', '=', 'c.check_sheet_item_id')
                ->join('check_sheets as s', 's.id', '=', 'i.check_sheet_id')
        )
            ->where('c.status', 1)
            ->groupBy('i.check_sheet_id')
            ->selectRaw('i.check_sheet_id as sid, MIN(DATE(c.tanggal)) as tgl')
            ->pluck('tgl', 'sid');

        // kalau sudah dicentang sebelum item dibuat, mundurkan tanggal item awalnya
        foreach ($sheet as $sid => &$s) {
            $first = (string) ($awalIsi[$sid] ?? '');
            $asli = min(array_map(fn ($l) => $l[0], $s['dibuat']));

            if ($first === '' || $first >= $asli) {
                continue;
            }

            foreach ($s['dibuat'] as &$list) {
                $list = array_map(fn ($x) => $x === $asli ? $first : $x, $list);
                sort($list);
            }
            unset($list);
        }
        unset($s);

        // jumlah item yang sudah ada pada tanggal $d (untuk satu shift)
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

        // Status 1 check sheet pada tanggal $t: shift/grup yang paling dekat selesai.
        // Selesai kalau sisa = 0. null = belum ada item sama sekali pada tanggal itu.
        $cek = function (array $s, array $isiSid, string $t) use ($wajibPada): ?array {
            $best = null;

            foreach ($s['dibuat'] as $shf => $list) {
                $w = $wajibPada($list, $t);

                if ($w === 0) {
                    continue;
                }

                $n = min($isiSid[$t][$shf] ?? 0, $w);
                $sisa = $w - $n;

                if ($best === null
                    || $sisa < $best['sisa']
                    || ($sisa === $best['sisa'] && $w > $best['total'])) {
                    $best = ['sisa' => $sisa, 'total' => $w];
                }
            }

            return $best;
        };

        // ---------- centang: jumlah item tercentang per check sheet per tanggal per shift ----------
        $isi = [];

        $rows = $dasar(
            DB::table('check_sheet_checklists as c')
                ->join('check_sheet_items as i', 'i.id', '=', 'c.check_sheet_item_id')
                ->join('check_sheets as s', 's.id', '=', 'i.check_sheet_id')
        )
            ->where('c.status', 1)
            ->whereBetween('c.tanggal', [$awal, $akhir])
            ->selectRaw("i.check_sheet_id as sid, COALESCE(i.shift, '-') as shf, DATE(c.tanggal) as tgl, COUNT(DISTINCT c.check_sheet_item_id) as n")
            ->groupBy('i.check_sheet_id', DB::raw("COALESCE(i.shift, '-')"), DB::raw('DATE(c.tanggal)'))
            ->get();

        foreach ($rows as $r) {
            $isi[$r->sid][(string) $r->tgl][$r->shf] = (int) $r->n;
        }

        $peta = CheckSheetController::petaHariKerjaTahun($tahun);

        // bulan pertama yang ada centang, per divisi (bulan sebelum itu dibiarkan kosong)
        $mulaiDivisi = [];

        foreach ($sheet as $sid => $s) {
            if (empty($isi[$sid])) {
                continue;
            }

            $bln = substr(min(array_keys($isi[$sid])), 0, 7) . '-01';

            if (! isset($mulaiDivisi[$s['divisi']]) || $bln < $mulaiDivisi[$s['divisi']]) {
                $mulaiDivisi[$s['divisi']] = $bln;
            }
        }

        // ---------- mesin KWH & Plan/Act ----------
        // Ikut jadi penyebut. Dianggap "sudah diisi" di bulan itu kalau ada isiannya
        // (KWH: ada pembacaan meter, Plan/Act: ada Act yang dicentang).
        $khusus = DB::table('check_sheets as s')
            ->join('divisis as d', 'd.id', '=', 's.divisi_id')
            ->join('check_sheet_items as i', 'i.check_sheet_id', '=', 's.id')
            ->whereNull('s.deleted_at')
            ->whereNull('i.deleted_at')
            ->where(fn ($q) => $q->where('s.pakai_actual', 1)->orWhere('s.pakai_plan_act', 1))
            ->groupBy('s.id', 'd.nama_divisi')
            ->get(['s.id as sid', 'd.nama_divisi as divisi', DB::raw('MIN(i.created_at) as dibuat')]);

        $khIsi = [];   // [sid][bulan] => true

        if ($khusus->isNotEmpty()) {
            $khRows = DB::table('check_sheet_checklists as c')
                ->join('check_sheet_items as i', 'i.id', '=', 'c.check_sheet_item_id')
                ->whereNull('i.deleted_at')
                ->whereIn('i.check_sheet_id', $khusus->pluck('sid')->all())
                ->whereBetween('c.tanggal', [$awal, $akhir])
                ->where(fn ($q) => $q->where('c.status', 1)->orWhereNotNull('c.actual'))
                ->selectRaw('i.check_sheet_id as sid, MONTH(c.tanggal) as bln')
                ->groupBy('i.check_sheet_id', DB::raw('MONTH(c.tanggal)'))
                ->get();

            foreach ($khRows as $r) {
                $khIsi[$r->sid][(int) $r->bln] = true;

                $bln = sprintf('%04d-%02d-01', $tahun, (int) $r->bln);
                $dv = $khusus->firstWhere('sid', $r->sid)->divisi;

                if (! isset($mulaiDivisi[$dv]) || $bln < $mulaiDivisi[$dv]) {
                    $mulaiDivisi[$dv] = $bln;
                }
            }
        }

        $agg = [];
        $belumDipakai = 0;

        // Satuan = MESIN (check sheet). Per bulan:
        //   penyebut  = semua check sheet harian di divisi (sudah punya item di bulan itu)
        //   pembilang = check sheet yang sudah lengkap minimal 1 hari kerja di bulan itu
        $bulanAkhir = $tahun < (int) $hariIni->year ? 12 : ($tahun === (int) $hariIni->year ? $hariIni->month : 0);

        foreach ($sheet as $sid => $s) {
            $tk = $isi[$sid] ?? [];

            if (! $tk) {
                $belumDipakai++;
            }

            $mulai = $mulaiDivisi[$s['divisi']] ?? null;

            if ($mulai === null) {
                continue;
            }

            $lengkap = [];

            foreach ($peta as $t => $kerja) {
                if (! $kerja || $t < $mulai) {
                    continue;
                }

                $m = (int) substr($t, 5, 2);

                if (isset($lengkap[$m])) {
                    continue;
                }

                $c = $cek($s, $tk, $t);

                if ($c !== null && $c['sisa'] === 0) {
                    $lengkap[$m] = true;
                }
            }

            // tanggal item paling awal di check sheet ini
            $pertama = min(array_map(fn ($l) => $l[0], $s['dibuat']));

            for ($m = (int) substr($mulai, 5, 2); $m <= $bulanAkhir; $m++) {
                // mesin yang baru dibuat setelah bulan itu tidak ditagih
                if ($pertama > sprintf('%04d-%02d-31', $tahun, $m)) {
                    continue;
                }

                $agg[$s['divisi']][$m]['w'] = ($agg[$s['divisi']][$m]['w'] ?? 0) + 1;

                if (isset($lengkap[$m])) {
                    $agg[$s['divisi']][$m]['i'] = ($agg[$s['divisi']][$m]['i'] ?? 0) + 1;
                }
            }
        }

        // mesin KWH & Plan/Act masuk penyebut dan pembilang yang sama
        foreach ($khusus as $k) {
            $mulai = $mulaiDivisi[$k->divisi] ?? null;

            if ($mulai === null) {
                continue;
            }

            $dibuat = $k->dibuat ? substr((string) $k->dibuat, 0, 10) : $awal;

            for ($m = (int) substr($mulai, 5, 2); $m <= $bulanAkhir; $m++) {
                // belum dibuat di bulan itu DAN tidak ada isian -> tidak ditagih
                if ($dibuat > sprintf('%04d-%02d-31', $tahun, $m) && ! isset($khIsi[$k->sid][$m])) {
                    continue;
                }

                $agg[$k->divisi][$m]['w'] = ($agg[$k->divisi][$m]['w'] ?? 0) + 1;

                if (isset($khIsi[$k->sid][$m])) {
                    $agg[$k->divisi][$m]['i'] = ($agg[$k->divisi][$m]['i'] ?? 0) + 1;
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
                $c = $cek($s, $isi[$sid] ?? [], $hariIniStr);

                if ($c === null) {
                    continue;
                }

                $mesinHariIni++;

                if ($c['sisa'] === 0) {
                    $mesinSelesai++;
                } else {
                    $belumHariIni[] = [
                        'mesin' => $s['mesin'],
                        'checksheet' => $s['cs'],
                        'divisi' => $s['divisi'],
                        'sisa' => $c['sisa'],
                        'total' => $c['total'],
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

        $abnDiv = [];
        $abnSel = [];
        $abnBuka = [];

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

            $rowI = 0;
            $rowW = 0;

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

                $rowI += $i;
                $rowW += $w;
                $allI += $i;
                $allW += $w;

                if ($no === $fokus) {
                    $fokI += $i;
                    $fokW += $w;
                }
            }

            // gabungan semua divisi (dipakai grafik 1 garis "Harian")
            $row['persen_semua'] = self::persen($rowI, $rowW);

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
                'belum_hari_ini' => $belumHariIni,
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
    //   jumlah hari kalau mencakup libur.
    // - Anomali: meter turun, hari kerja kosong berturut-turut (>= 3), lonjakan.
    // - persen_bulan: hari kerja yang ada pembacaan / hari kerja (per meter),
    //   hari ini tidak ditagih.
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
        $bulanan = [];
        $laju = [];
        $info = [];
        $bacaKerja = [];
        $bacaTahun = [];  // [kunci][tgl] => true (seluruh tahun, untuk persen_bulan)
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

            // pembacaan mundur (sebelum item diinput) tetap dihitung
            $info[$kunci]['dibuat'] = min($info[$kunci]['dibuat'], $tgl);

            $bacaTahun[$kunci][$tgl] = true;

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

        // ---------- persen pembacaan per bulan ----------
        $aggBaca = [];

        foreach ($bacaTahun as $k => $dibaca) {
            foreach ($peta as $t => $kerja) {
                if (! $kerja || $t >= $hariIniStr || $t < $info[$k]['dibuat']) {
                    continue;
                }

                $m = (int) substr($t, 5, 2);
                $aggBaca[$m]['w'] = ($aggBaca[$m]['w'] ?? 0) + 1;

                if (isset($dibaca[$t])) {
                    $aggBaca[$m]['i'] = ($aggBaca[$m]['i'] ?? 0) + 1;
                }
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
            'rata_harian' => $hariData > 0 ? round($totalFokus / $hariData, 1) : 0,
            'bulanan' => $series,
            'persen_bulan' => self::persenBulanDari($aggBaca),
            'anomali' => array_slice($anom, 0, 10),
        ];
    }

    // =====================================================
    // PLAN / ACT
    // Plan dan Act dicocokkan seperti Preventif (Plan yang bergeser tetap terhitung).
    // Plan HARI INI yang belum di-Act belum dianggap terlewat.
    // persen_bulan: selesai / jatuh tempo, per bulan Plan.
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

        // persen per bulan: selesai / jatuh tempo
        $persenBulan = array_map(fn ($b) => self::persen(
            (int) ($b['tepat'] + $b['terlambat'] + $b['lebih_awal']),
            max((int) ($b['jadwal'] - $b['upcoming']), 0)
        ), $bulanan);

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
            'persen_bulan' => $persenBulan,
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
    // persen_bulan: minggu terisi / minggu wajib (Monitoring + BBM digabung).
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

    /** Agregat per bulan: ['w' => minggu wajib, 'i' => minggu terisi] */
    private static function mingguHitung($items, array $minggu, array $blocks, string $hariIniStr): array
    {
        $agg = [];

        foreach ($items as $it) {
            $dibuat = $it->created_at ? substr((string) $it->created_at, 0, 10) : '0000-00-00';

            foreach ($blocks as $b) {
                $m = $b['bulan'];
                $terisi = ($minggu[$it->id][$m][$b['week']] ?? null) !== null;

                // minggu sebelum item dibuat hanya dihitung kalau memang diisi
                if ($b['akhir'] >= $hariIniStr || ($b['akhir'] < $dibuat && ! $terisi)) {
                    continue;
                }

                $agg[$m]['w'] = ($agg[$m]['w'] ?? 0) + 1;

                if ($terisi) {
                    $agg[$m]['i'] = ($agg[$m]['i'] ?? 0) + 1;
                }
            }
        }

        return $agg;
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

        // ---------- persen minggu terisi per bulan ----------
        $aMon = self::mingguHitung($mon, $mw, $blocks, $hariIniStr);
        $aBbm = self::mingguHitung($bbm, $wb, $blocks, $hariIniStr);
        $aggGab = [];

        foreach (range(1, 12) as $m) {
            $aggGab[$m] = [
                'w' => ($aMon[$m]['w'] ?? 0) + ($aBbm[$m]['w'] ?? 0),
                'i' => ($aMon[$m]['i'] ?? 0) + ($aBbm[$m]['i'] ?? 0),
            ];
        }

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
            'persen_bulan' => self::persenBulanDari($aggGab),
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