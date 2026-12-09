<?php

namespace App\Services;

use App\Models\MtcWeeklyNote;
use App\Models\MtcWeeklySetting;
use App\Models\RrfAnalysis;
use App\Models\RrfKlasifikasi;
use App\Models\ScheduleZona;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Weekly Report Maintenance (pengganti Excel "WEEKLY REPORT EFFISIENSI LANTAI").
 * Sumber data = RRF terverifikasi lewat LaporanMesinService::ambil(), jadi angkanya SELALU sama
 * dengan Laporan Problem Mesin. Lantai dan zona (1..5, Zona 3 & 4 terpisah) diatur di config/mtc.php.
 *
 * Rumus mengikuti Excel (sheet "Data base" dan "data Resume"):
 *  mesin total = jumlah mesin x hari kerja | waktu efektif = waktu normal - downtime
 *  eff mesin = (mesin total - mesin problem) / mesin total
 *  eff waktu = waktu efektif total / (waktu normal x mesin total) | MTTR = downtime / frekuensi
 */
class LaporanWeeklyService
{
    private const TZ = 'Asia/Jakarta';

    /** Baris "Spesifikasi Problem" di Excel. */
    public const KATEGORI = [
        'part_aus'       => 'Part Aus',
        'penurunan_mutu' => 'Penurunan mutu (Life Time)',
        'kabel_accident' => 'Kabel putus by accident',
        'lain_accident'  => 'Lain-lain by accident',
        'rusak_human'    => 'Rusak by human error',
        'kabel_human'    => 'Kabel putus by human error',
        'tidak_jelas'    => 'Tidak jelas',
    ];

    public function __construct(private LaporanMesinService $dasar)
    {
    }

    /** Daftar lantai dari config/mtc.php. */
    public static function lantaiList(): array
    {
        return config('mtc.lantai', []);
    }

    /* ================================================================
     | PENGATURAN
     ================================================================ */

    public function setting(int $tahun, int $bulan, int $lantai = 1): MtcWeeklySetting
    {
        $ada = MtcWeeklySetting::where('tahun', $tahun)->where('bulan', $bulan)->where('lantai', $lantai)->first();

        if ($ada) {
            return $ada;
        }

        $def   = self::lantaiList()[$lantai];
        $acuan = MtcWeeklySetting::where('lantai', $lantai)->orderByDesc('tahun')->orderByDesc('bulan')->first();

        return new MtcWeeklySetting([
            'tahun'            => $tahun,
            'bulan'            => $bulan,
            'lantai'           => $lantai,
            'plant'            => $acuan?->plant ?? config('mtc.plant', 'Plant') . ' ' . $def['label'],
            'jumlah_mesin'     => $acuan?->jumlah_mesin ?? $def['mesin'],
            'waktu_normal'     => $acuan?->waktu_normal ?? $def['normal'],
            'target_eff_mesin' => $acuan?->target_eff_mesin ?? 99,
            'target_eff_waktu' => $acuan?->target_eff_waktu ?? 98,
            'target_mttr'      => $acuan?->target_mttr ?? 20,
            'hari_libur'       => null,
        ]);
    }

    /** Tanggal (angka) yang bukan hari kerja. Default: semua hari Minggu. */
    public function hariLibur(MtcWeeklySetting $s): array
    {
        if (is_array($s->hari_libur)) {
            return array_values(array_map('intval', $s->hari_libur));
        }

        $n   = Carbon::create($s->tahun, $s->bulan, 1)->daysInMonth;
        $out = [];

        for ($d = 1; $d <= $n; $d++) {
            if (Carbon::create($s->tahun, $s->bulan, $d)->isSunday()) {
                $out[] = $d;
            }
        }

        return $out;
    }

    /* ================================================================
     | LAPORAN
     ================================================================ */

    public function laporan(int $tahun, int $bulan, int $lantai = 1): array
    {
        $semuaLantai = self::lantaiList();
        $lantai      = isset($semuaLantai[$lantai]) ? $lantai : (int) array_key_first($semuaLantai);
        $s           = $this->setting($tahun, $bulan, $lantai);
        $awal        = Carbon::create($tahun, $bulan, 1, 0, 0, 0, self::TZ);
        $hariBulan   = $awal->daysInMonth;
        $libur       = $this->hariLibur($s);

        $semua = $this->dasar->ambil($awal->copy()->utc(), $awal->copy()->endOfMonth()->utc());

        // RRF yang zonanya belum terbaca / tidak ada di lantai mana pun
        $zonaDikenal = array_map('strval', array_merge(...array_column($semuaLantai, 'zona')));
        $tanpaZona   = $semua->filter(fn ($b) => !in_array($b['zona'], $zonaDikenal, true))->count();

        $zonaLantai = array_map('strval', $semuaLantai[$lantai]['zona']);
        $baris      = $semua->filter(fn ($b) => in_array($b['zona'], $zonaLantai, true))->values();
        $ids        = $baris->pluck('rrf_id');

        $klas    = RrfKlasifikasi::whereIn('rrf_id', $ids)->pluck('kategori', 'rrf_id');
        $analisa = RrfAnalysis::whereIn('rrf_id', $ids)->get()->keyBy('rrf_id');
        $notes   = MtcWeeklyNote::where('tahun', $tahun)->where('bulan', $bulan)->where('lantai', $lantai)->get()->keyBy('minggu');

        $minggu  = [];
        $acc     = 0;
        $hkBulan = 0;
        $otBulan = 0;

        for ($w = 1; $w <= 5; $w++) {
            $d1 = ($w - 1) * 7 + 1;
            $d2 = min($w * 7, $hariBulan);

            if ($d1 > $hariBulan) {
                continue;
            }

            $hk = count(array_filter(range($d1, $d2), fn ($d) => !in_array($d, $libur, true)));
            $g  = $baris->where('minggu', $w)->values();
            $m  = $this->hitung($g, $hk, $s, $klas);

            $note     = $notes->get($w);
            $overtime = (int) ($note?->cost_overtime ?? 0);
            $acc     += $m['cost_spare'] + $overtime;

            $hkBulan += $hk;
            $otBulan += $overtime;

            $minggu[] = $m + [
                'minggu'        => $w,
                'dari'          => $d1,
                'sampai'        => $d2,
                'cost_overtime' => $overtime,
                'cost_acc'      => $acc,
                'mesin_banyak'  => $this->mesinBanyakProblem($g),
                'terlama'       => $this->kejadianTerlama($g, $analisa),
                'sparepart_top' => $this->sparepartTop($g),
                'zona_menit'    => $this->perZona($g, $zonaLantai, 'menit'),
                'zona_frek'     => $this->perZona($g, $zonaLantai, 'frekuensi'),
                'catatan'       => $note?->data ?? [],
            ];
        }

        $mb = $this->hitung($baris->values(), $hkBulan, $s, $klas) + [
            'cost_overtime' => $otBulan,
            'cost_acc'      => $acc,
            'zona_menit'    => $this->perZona($baris, $zonaLantai, 'menit'),
            'zona_frek'     => $this->perZona($baris, $zonaLantai, 'frekuensi'),
        ];

        $hariKalender = [];
        for ($d = 1; $d <= $hariBulan; $d++) {
            $hariKalender[] = [
                'tgl'   => $d,
                'hari'  => ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'][Carbon::create($tahun, $bulan, $d)->dayOfWeek],
                'libur' => in_array($d, $libur, true),
            ];
        }

        $divisi = LaporanMesinService::zonaDivisi();

        return [
            'periode' => ['tahun' => $tahun, 'bulan' => $bulan, 'hari' => $hariBulan, 'lantai' => $lantai],
            'lantai'  => [
                'kode'       => $lantai,
                'label'      => $semuaLantai[$lantai]['label'],
                'zona'       => collect($zonaLantai)->map(fn ($z) => 'Zona ' . $z . ' (' . ($divisi[$z] ?? $z) . ')')->implode(', '),
                'tanpa_zona' => $tanpaZona,
                'zona_list'  => collect($zonaLantai)->map(fn ($z) => ['kode' => $z, 'divisi' => $this->labelZona($z)])->values()->all(),
            ],
            'setting' => [
                'plant'            => $s->plant,
                'jumlah_mesin'     => $s->jumlah_mesin,
                'waktu_normal'     => $s->waktu_normal,
                'target_eff_mesin' => $s->target_eff_mesin,
                'target_eff_waktu' => $s->target_eff_waktu,
                'target_mttr'      => $s->target_mttr,
                'tersimpan'        => $s->exists,
                'mesin_zona'       => $this->mesinDariZona($zonaLantai),
            ],
            'hariKalender' => $hariKalender,
            'minggu'       => $minggu,
            'bulan'        => $mb,
            'pareto'       => $this->pareto($baris),
            'rrf'          => $baris->sortBy('waktu_iso')->values()->map(fn ($b) => [
                'rrf_id'   => $b['rrf_id'],
                'rrf_no'   => $b['rrf_no'],
                'tanggal'  => $b['tanggal_tampil'],
                'minggu'   => $b['minggu'],
                'line'     => $b['lokasi'] ?: $b['line'],
                'problem'  => $b['problem'],
                'menit'    => $b['menit'],
                'kategori' => $klas->get($b['rrf_id']),
            ])->all(),
            'catatanBulan' => $notes->get(0)?->data ?? [],
        ];
    }

    /* ================================================================
     | GRAFIK TAHUNAN WEEKLY (12 bulan, per lantai)
     ================================================================ */

    /**
     * Efisiensi mesin, efisiensi waktu, downtime, frekuensi, MTTR per bulan untuk satu lantai.
     * Bulan tanpa RRF terverifikasi = null (tidak digambar, bukan 100%).
     * Target diambil dari Pengaturan weekly tiap bulan.
     */
    public function tahunan(int $tahun, int $lantai, Collection $rrf): array
    {
        $semuaLantai = self::lantaiList();
        $lantai      = isset($semuaLantai[$lantai]) ? $lantai : (int) array_key_first($semuaLantai);
        $zonaLantai  = array_map('strval', $semuaLantai[$lantai]['zona']);

        $rows = $rrf
            ->filter(fn ($b) => (int) substr($b['tanggal'], 0, 4) === $tahun && in_array($b['zona'], $zonaLantai, true))
            ->groupBy(fn ($b) => (int) substr($b['tanggal'], 5, 2));

        $out = [
            'tahun'            => $tahun,
            'lantai'           => $lantai,
            'label'            => $semuaLantai[$lantai]['label'],
            'eff_mesin'        => array_fill(0, 12, null),
            'eff_waktu'        => array_fill(0, 12, null),
            'downtime'         => array_fill(0, 12, null),
            'frekuensi'        => array_fill(0, 12, null),
            'mttr'             => array_fill(0, 12, null),
            'mesin_problem'    => array_fill(0, 12, null),
            'target_eff_mesin' => array_fill(0, 12, null),
            'target_eff_waktu' => array_fill(0, 12, null),
            'target_mttr'      => array_fill(0, 12, null),
        ];

        for ($m = 1; $m <= 12; $m++) {
            $i  = $m - 1;
            $s  = $this->setting($tahun, $m, $lantai);
            $n  = Carbon::create($tahun, $m, 1)->daysInMonth;
            $hk = max(0, $n - count($this->hariLibur($s)));
            $g  = ($rows->get($m) ?? collect())->values();

            $out['target_eff_mesin'][$i] = (float) $s->target_eff_mesin;
            $out['target_eff_waktu'][$i] = (float) $s->target_eff_waktu;
            $out['target_mttr'][$i]      = (float) $s->target_mttr;

            if ($g->isEmpty()) {
                continue;
            }

            $h = $this->hitung($g, $hk, $s, collect());

            $out['eff_mesin'][$i]     = $h['eff_mesin'];
            $out['eff_waktu'][$i]     = $h['eff_waktu'];
            $out['downtime'][$i]      = $h['downtime'];
            $out['frekuensi'][$i]     = $h['frekuensi'];
            $out['mttr'][$i]          = $h['mttr'];
            $out['mesin_problem'][$i] = $h['mesin_problem'];
        }

        return $out;
    }

    /** MTTR & MTBF 12 bulan (semua lantai + per lantai). MTBF dalam jam. */
    public function mttrMtbfTahunan(int $tahun, Collection $rrf): array
    {
        $semua = self::lantaiList();
        $rows  = $rrf->filter(fn ($b) => (int) substr($b['tanggal'], 0, 4) === $tahun)
            ->groupBy(fn ($b) => (int) substr($b['tanggal'], 5, 2));

        $opT = $dtT = $fqT = $tgT = array_fill(0, 12, 0);
        $lantai = [];

        foreach ($semua as $kode => $def) {
            $zonaLantai = array_map('strval', $def['zona']);
            $mttr = $mtbf = $tgt = array_fill(0, 12, null);

            for ($m = 1; $m <= 12; $m++) {
                $i    = $m - 1;
                $s    = $this->setting($tahun, $m, (int) $kode);
                $n    = Carbon::create($tahun, $m, 1)->daysInMonth;
                $hk   = $n - count($this->hariLibur($s));
                $g    = ($rows->get($m) ?? collect())->filter(fn ($b) => in_array($b['zona'], $zonaLantai, true));
                $down = (int) $g->sum('menit');
                $frek = $g->count();
                $op   = $s->jumlah_mesin * $hk * $s->waktu_normal;

                $opT[$i] += $op;
                $dtT[$i] += $down;
                $fqT[$i] += $frek;
                $tgT[$i] += (float) $s->target_mttr;

                $tgt[$i]  = (float) $s->target_mttr;
                $mttr[$i] = $frek ? round($down / $frek, 1) : null;
                $mtbf[$i] = $frek ? round(max(0, $op - $down) / $frek / 60, 1) : null;
            }

            $lantai[] = ['kode' => (int) $kode, 'label' => $def['label'], 'mttr' => $mttr, 'mtbf' => $mtbf, 'target_mttr' => $tgt];
        }

        $banyak = max(1, count($semua));
        $total  = ['downtime' => $dtT, 'frekuensi' => $fqT, 'mttr' => [], 'mtbf' => [], 'target_mttr' => []];

        for ($i = 0; $i < 12; $i++) {
            $total['mttr'][]        = $fqT[$i] ? round($dtT[$i] / $fqT[$i], 1) : null;
            $total['mtbf'][]        = $fqT[$i] ? round(max(0, $opT[$i] - $dtT[$i]) / $fqT[$i] / 60, 1) : null;
            $total['target_mttr'][] = round($tgT[$i] / $banyak, 1);
        }

        return ['total' => $total, 'lantai' => $lantai];
    }

    /** Grafik tahunan efisiensi untuk SEMUA lantai sekaligus (urutan sesuai config/mtc.php). */
    public function tahunanSemuaLantai(int $tahun, Collection $rrf): array
    {
        $out = [];

        foreach (self::lantaiList() as $kode => $def) {
            $out[] = $this->tahunan($tahun, (int) $kode, $rrf);
        }

        return $out;
    }

    /** Efisiensi per minggu (W1..W5) untuk SEMUA lantai pada bulan terpilih. */
    public function mingguanSemuaLantai(int $tahun, int $bulan): array
    {
        $out = [];

        foreach (self::lantaiList() as $kode => $def) {
            $l = $this->laporan($tahun, $bulan, (int) $kode);

            $out[] = [
                'kode'             => (int) $kode,
                'label'            => $def['label'],
                'target_eff_mesin' => (float) $l['setting']['target_eff_mesin'],
                'target_eff_waktu' => (float) $l['setting']['target_eff_waktu'],
                'minggu'           => array_map(fn ($w) => [
                    'minggu'    => $w['minggu'],
                    'eff_mesin' => $w['eff_mesin'],
                    'eff_waktu' => $w['eff_waktu'],
                ], $l['minggu']),
            ];
        }

        return $out;
    }

    /* ================================================================
     | LABEL ZONA
     ================================================================ */

    /**
     * Label baris zona di Resume. Kalau beberapa zona memakai nama divisi yang sama
     * (mis. Zona 3 dan 4 = Sewing), daftar line dari menu Zona & Mesin ditambahkan
     * supaya keduanya bisa dibedakan: "Sewing (D52, D14, D74)".
     */
    private function labelZona(string $kode): string
    {
        $divisi = LaporanMesinService::zonaDivisi();
        $nama   = (string) ($divisi[$kode] ?? $kode);
        $kembar = count(array_keys($divisi, $nama, true)) > 1;

        if (!$kembar) {
            return $nama;
        }

        $line = ScheduleZona::whereRaw('UPPER(TRIM(zona)) = ?', [strtoupper($kode)])
            ->orderBy('no')->pluck('nama_line')->implode(', ');

        return $nama . ($line !== '' ? " ({$line})" : '');
    }

    /* ================================================================
     | RUMUS (mengikuti Excel)
     ================================================================ */

    private function hitung(Collection $g, int $hk, MtcWeeklySetting $s, Collection $klas): array
    {
        $mesinTotal = $s->jumlah_mesin * $hk;

        // Tiap hari dihitung berapa mesin berbeda yang rusak, lalu dijumlah
        $mesinProblem = (int) $g->groupBy('hari')->sum(
            fn ($h) => $h->map(fn ($b) => LaporanMesinService::kunciMesin($b))->unique()->count()
        );

        $downtime = (int) $g->sum('menit');
        $normal   = $s->waktu_normal * $hk;
        $efektif  = $normal - $downtime;
        $mesinOk  = $mesinTotal - $mesinProblem;
        $efTotal  = $mesinOk * $efektif;
        $frek     = $g->count();

        // MTBF (tambahan, tidak ada di Excel)
        $operasi = $mesinTotal * $s->waktu_normal;
        $uptime  = max(0, $operasi - $downtime);

        $spes = [];
        foreach (array_keys(self::KATEGORI) as $k) {
            $spes[$k] = $g->filter(fn ($b) => $klas->get($b['rrf_id'], 'tidak_jelas') === $k)->count();
        }

        $costSpare = $g->sum(
            fn ($b) => collect($b['parts'])->sum(fn ($p) => (int) $p['qty'] * (float) ($p['harga'] ?? 0))
        );

        return [
            'hari_kerja'          => $hk,
            'mesin_total'         => $mesinTotal,
            'mesin_problem'       => $mesinProblem,
            'mesin_normal'        => $mesinOk,
            'downtime'            => $downtime,
            'waktu_normal'        => $normal,
            'waktu_efektif'       => $efektif,
            'waktu_efektif_total' => $efTotal,
            'frekuensi'           => $frek,
            'eff_mesin'           => $mesinTotal > 0 ? round($mesinOk / $mesinTotal * 100, 2) : null,
            'eff_waktu'           => ($normal * $mesinTotal) > 0 ? round($efTotal / ($normal * $mesinTotal) * 100, 2) : null,
            'avg_mesin_problem'   => $hk > 0 ? round($mesinProblem / $hk, 2) : null,
            'avg_waktu'           => $hk > 0 ? round($efektif / $hk, 1) : null,
            'mttr'                => $frek > 0 ? round($downtime / $frek, 1) : 0,
            'mtbf'                => $frek > 0 ? round($uptime / $frek, 1) : null,
            'spesifikasi'         => $spes,
            'part_rusak'          => array_sum($spes),
            'cost_spare'          => (int) round($costSpare),
        ];
    }

    /* ================================================================
     | BAGIAN "LAPORAN" (otomatis dari RRF)
     ================================================================ */

    /** Menit / frekuensi per zona (kunci = kode zona). */
    private function perZona(Collection $g, array $kode, string $metrik): array
    {
        $out = [];

        foreach ($kode as $z) {
            $x = $g->where('zona', $z);

            $out[$z] = $metrik === 'menit' ? (int) $x->sum('menit') : $x->count();
        }

        return $out;
    }

    /** Jumlah mesin menurut menu Zona & Mesin, hanya petunjuk di Pengaturan. */
    private function mesinDariZona(array $zonaLantai): ?int
    {
        $total = ScheduleZona::get(['zona', 'jumlah_mesin'])
            ->filter(fn ($z) => in_array(LaporanMesinService::normalZona($z->zona), $zonaLantai, true))
            ->sum('jumlah_mesin');

        return $total > 0 ? (int) $total : null;
    }

    private function mesinBanyakProblem(Collection $g): ?array
    {
        if ($g->isEmpty()) {
            return null;
        }

        return $g->groupBy(fn ($b) => LaporanMesinService::kunciMesin($b))
            ->map(function (Collection $x) {
                $t = $x->first();

                return [
                    'nama'     => $t['lokasi'] ?: $t['mesin'],
                    'mesin_no' => $t['mesin_no'],
                    'kali'     => $x->count(),
                    'menit'    => $x->sum('menit'),
                ];
            })
            ->sortByDesc(fn ($m) => [$m['kali'], $m['menit']])
            ->first();
    }

    private function kejadianTerlama(Collection $g, Collection $analisa): ?array
    {
        $top = $g->sortByDesc('menit')->first();

        if (!$top) {
            return null;
        }

        $x = $analisa->get($top['rrf_id']);

        return [
            'rrf_id'          => $top['rrf_id'],
            'rrf_no'          => $top['rrf_no'],
            'tanggal'         => $top['tanggal_tampil'],
            'line'            => $top['lokasi'] ?: $top['line'],
            'problem'         => $top['problem'],
            'menit'           => $top['menit'],
            'root_cause'      => $x?->root_cause ?: $top['cause'],
            'counter_measure' => ($x ? LaporanMesinService::gabung5w1h($x) : null) ?: $top['counter_measure'],
        ];
    }

    private function sparepartTop(Collection $g): array
    {
        return $g->flatMap(fn ($b) => $b['parts'])
            ->groupBy(fn ($p) => mb_strtolower((string) $p['part_name']))
            ->map(fn (Collection $x) => [
                'part_name' => $x->first()['part_name'],
                'qty'       => $x->sum('qty'),
                'kali'      => $x->count(),
            ])
            ->sortByDesc('qty')->take(3)->values()->all();
    }

    private function pareto(Collection $baris): array
    {
        $kel = $baris->groupBy(fn ($b) => mb_strtolower($b['problem']))
            ->map(fn (Collection $x) => [
                'problem'   => $x->first()['problem'],
                'menit'     => $x->sum('menit'),
                'frekuensi' => $x->count(),
            ])
            ->sortByDesc('menit')->values();

        $total = max(1, $kel->sum('menit'));
        $kum   = 0;

        return $kel->map(function ($k) use ($total, &$kum) {
            $kum += $k['menit'];
            $k['kumulatif'] = round($kum / $total * 100, 1);

            return $k;
        })->take(10)->values()->all();
    }
}