<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\MtcWeeklyNote;
use App\Models\MtcWeeklySetting;
use App\Models\RrfAnalysis;
use App\Models\RrfKlasifikasi;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Weekly Report Maintenance. Sumber data = RRF terverifikasi lewat LaporanMesinService.
 * Kelompok zona (1,2,5 dan 3,4) diatur di config/mtc.php ('lantai'), tampil sebagai "Zona ...".
 *
 * Rumus (mengikuti Excel):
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

    /** Zona Sewing: jumlah mesinnya tidak diambil dari Daftar Mesin (pakai Pengaturan weekly / config lantai). */
    private const ZONA_SEWING = ['3', '4'];

    /** @var array<string, MtcWeeklySetting> */
    private array $memoSetting = [];

    /** @var array<string, int>|null jumlah mesin per zona (selain Sewing), di-memo per request */
    private ?array $memoMesinZona = null;

    /** @var array<int, Collection> setting satu tahun, kunci "lantai-bulan" */
    private array $settingTahun = [];

    /** Setting per kelompok, terbaru dulu. */
    private ?Collection $acuanSemua = null;

    /** @var array<string, string> */
    private array $memoLabelZona = [];

    public function __construct(private LaporanMesinService $dasar)
    {
    }

    public function dasar(): LaporanMesinService
    {
        return $this->dasar;
    }

    public static function lantaiList(): array
    {
        return config('mtc.lantai', []);
    }

    /* ================================================================
     | PENGATURAN
     ================================================================ */

    public function setting(int $tahun, int $bulan, int $lantai = 1): MtcWeeklySetting
    {
        $kunci = "{$tahun}-{$bulan}-{$lantai}";

        if (isset($this->memoSetting[$kunci])) {
            return $this->memoSetting[$kunci];
        }

        $this->settingTahun[$tahun] ??= MtcWeeklySetting::where('tahun', $tahun)->get()
            ->keyBy(fn ($r) => $r->lantai . '-' . $r->bulan);

        $ada   = $this->settingTahun[$tahun]->get($lantai . '-' . $bulan);
        $def   = self::lantaiList()[$lantai];
        $acuan = $this->acuan($lantai);

        // jumlah mesin: Daftar Mesin / config mesin_zona (selain Sewing) lebih dulu, lalu Pengaturan, lalu config lantai
        $mesinGrup = $this->mesinGrup($lantai);
        $mesinDef  = $mesinGrup ?? $acuan?->jumlah_mesin ?? $def['mesin'];
        $normalDef = $acuan?->waktu_normal ?? $def['normal'];

        if ($ada) {
            // Baris tersimpan tapi jumlah mesin / waktu normal kosong atau 0 membuat eff_waktu null
            // (pembagi 0). Isi dari acuan hanya di memori, database tidak diubah.
            if ((float) $ada->waktu_normal <= 0) {
                $ada->waktu_normal = $normalDef;
            }

            if ($mesinGrup !== null || (int) $ada->jumlah_mesin <= 0) {
                $ada->jumlah_mesin = $mesinDef;
            }

            return $this->memoSetting[$kunci] = $ada;
        }

        return $this->memoSetting[$kunci] = new MtcWeeklySetting([
            'tahun'            => $tahun,
            'bulan'            => $bulan,
            'lantai'           => $lantai,
            'plant'            => $acuan?->plant ?? config('mtc.plant', 'Plant') . ' ' . $def['label'],
            'jumlah_mesin'     => $mesinDef,
            'waktu_normal'     => $normalDef,
            'target_eff_mesin' => $acuan?->target_eff_mesin ?? 99,
            'target_eff_waktu' => $acuan?->target_eff_waktu ?? 98,
            'target_mttr'      => $acuan?->target_mttr ?? 20,
            'hari_libur'       => null,
        ]);
    }

    /** Pengaturan terbaru yang valid (mesin dan waktu normal terisi) milik satu kelompok. */
    private function acuan(int $lantai): ?MtcWeeklySetting
    {
        $this->acuanSemua ??= MtcWeeklySetting::orderByDesc('tahun')->orderByDesc('bulan')->get()->groupBy('lantai');

        return $this->acuanSemua->get($lantai)
            ?->first(fn ($r) => (float) $r->waktu_normal > 0 && (int) $r->jumlah_mesin > 0);
    }

    /** Tanggal (angka) yang bukan hari kerja. Default: semua hari Sabtu dan Minggu. */
    public function hariLibur(MtcWeeklySetting $s): array
    {
        if (is_array($s->hari_libur)) {
            return array_values(array_map('intval', $s->hari_libur));
        }

        $n   = Carbon::create($s->tahun, $s->bulan, 1)->daysInMonth;
        $out = [];

        for ($d = 1; $d <= $n; $d++) {
            // 0 = Minggu, 6 = Sabtu
            if (in_array(Carbon::create($s->tahun, $s->bulan, $d)->dayOfWeek, [0, 6], true)) {
                $out[] = $d;
            }
        }

        return $out;
    }

    /* ================================================================
     | NAMA KELOMPOK ZONA
     ================================================================ */

    /**
     * label   = "Zona 1, 2, 5"
     * rincian = "Zona 1 Headrest · Zona 2 Saidan · Zona 5 Utility"
     */
    public function namaGrup(int $lantai): array
    {
        $zona = array_map('strval', self::lantaiList()[$lantai]['zona'] ?? []);

        return [
            'label'   => 'Zona ' . implode(', ', $zona),
            'rincian' => collect($zona)->map(fn ($z) => 'Zona ' . $z . ' ' . $this->labelZona($z))->implode(' · '),
        ];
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

        $semua = $this->dasar->ambilBulan($tahun, $bulan);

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
        $spareBulan = 0;

        for ($w = 1; $w <= 5; $w++) {
            $d1 = ($w - 1) * 7 + 1;
            $d2 = min($w * 7, $hariBulan);

            if ($d1 > $hariBulan) {
                continue;
            }

            $hk = count(array_filter(range($d1, $d2), fn ($d) => !in_array($d, $libur, true)));
            $g  = $baris->where('minggu', $w)->values();
            $m  = $this->hitung($g, $hk, $s, $klas);
            if ($g->isEmpty() && Carbon::create($tahun, $bulan, $d1, 0, 0, 0, self::TZ)->isFuture()) {
                $m['eff_mesin'] = $m['eff_waktu'] = $m['mtbf'] = null;
            }

            $note     = $notes->get($w);
            $overtime = (int) ($note?->cost_overtime ?? 0);

            // Isian manual (seperti Excel) dipakai kalau ada; kalau kosong, hitung dari harga part di RRF
            if ($note?->cost_spare !== null) {
                $m['cost_spare'] = (int) $note->cost_spare;
            }

            $acc        += $m['cost_spare'] + $overtime;
            $spareBulan += $m['cost_spare'];

            $hkBulan += $hk;
            $otBulan += $overtime;

            $minggu[] = $m + [
                'minggu'        => $w,
                'dari'          => $d1,
                'sampai'        => $d2,
                'cost_overtime' => $overtime,
                'cost_spare_manual' => $note?->cost_spare,
                'cost_acc'      => $acc,
                'mesin_banyak'  => $this->mesinBanyakProblem($g),
                'terlama'       => $this->kejadianTerlama($g, $analisa),
                'sparepart_top' => $this->sparepartTop($g),
                'zona_frek'     => $this->perZona($g, $zonaLantai, 'frekuensi'),
                'zona_mttr'     => $this->mttrZona($g, $zonaLantai),
                'zona_menit'    => $this->perZona($g, $zonaLantai, 'menit'),
                'catatan'       => $note?->data ?? [],
            ];
        }

        $mb = $this->hitung($baris->values(), $hkBulan, $s, $klas) + [
            'cost_overtime' => $otBulan,
            'cost_acc'      => $acc,
            'zona_menit'    => $this->perZona($baris, $zonaLantai, 'menit'),
            'zona_frek'     => $this->perZona($baris, $zonaLantai, 'frekuensi'),
            'zona_mttr'     => $this->mttrZona($baris, $zonaLantai),
        ];
        
        $mb['cost_spare'] = $spareBulan;

        if ($semua->isEmpty()) {
            $mb['mtbf'] = null;
            foreach ($minggu as &$w) {
                $w['mtbf'] = null;
            }
            unset($w);
        }

        $hariKalender = [];
        for ($d = 1; $d <= $hariBulan; $d++) {
            $hariKalender[] = [
                'tgl'   => $d,
                'hari'  => ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'][Carbon::create($tahun, $bulan, $d)->dayOfWeek],
                'libur' => in_array($d, $libur, true),
            ];
        }

        $nama = $this->namaGrup($lantai);

        return [
            'periode' => ['tahun' => $tahun, 'bulan' => $bulan, 'hari' => $hariBulan, 'lantai' => $lantai],
            'lantai'  => [
                'kode'       => $lantai,
                'label'      => $nama['label'],
                'rincian'    => $nama['rincian'],
                'zona'       => $nama['rincian'],
                'tanpa_zona' => $tanpaZona,
                'zona_list'  => collect($zonaLantai)->map(fn ($z) => [
                    'kode'   => $z,
                    'divisi' => 'Zona ' . $z . ' ' . $this->labelZona($z),
                ])->values()->all(),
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
                'mesin_per_zona'   => array_intersect_key($this->mesinPerZona(), array_flip($zonaLantai)),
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
     | GRAFIK TAHUNAN WEEKLY
     ================================================================ */

    /** Bulan tanpa RRF terverifikasi = null (tidak digambar). Target dari Pengaturan weekly tiap bulan. */
    public function tahunan(int $tahun, int $lantai, Collection $rrf): array
    {
        $semuaLantai = self::lantaiList();
        $lantai      = isset($semuaLantai[$lantai]) ? $lantai : (int) array_key_first($semuaLantai);
        $zonaLantai  = array_map('strval', $semuaLantai[$lantai]['zona']);
        $nama        = $this->namaGrup($lantai);

        $rows = $rrf
            ->filter(fn ($b) => (int) substr($b['tanggal'], 0, 4) === $tahun && in_array($b['zona'], $zonaLantai, true))
            ->groupBy(fn ($b) => (int) substr($b['tanggal'], 5, 2));

        $out = [
            'tahun'            => $tahun,
            'lantai'           => $lantai,
            'label'            => $nama['label'],
            'rincian'          => $nama['rincian'],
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


    /** MTTR & MTBF 12 bulan (semua dalam MENIT): total semua zona + per kelompok zona. */
    public function mttrMtbfTahunan(int $tahun, Collection $rrf): array
    {
        $semua = self::lantaiList();
        $rows  = $rrf->filter(fn ($b) => (int) substr($b['tanggal'], 0, 4) === $tahun)
            ->groupBy(fn ($b) => (int) substr($b['tanggal'], 5, 2));

        $dtT = $fqT = $tgT = $tmT = array_fill(0, 12, 0);
        $lantai = [];

        foreach ($semua as $kode => $def) {
            $zonaLantai = array_map('strval', $def['zona']);
            $mttr = $mtbf = $tgt = $tgtMtbf = array_fill(0, 12, null);
            $mttrZona = $mtbfZona = [];

            for ($m = 1; $m <= 12; $m++) {
                $i     = $m - 1;
                $s     = $this->setting($tahun, $m, (int) $kode);
                $hk    = Carbon::create($tahun, $m, 1)->daysInMonth - count($this->hariLibur($s));
                $g     = ($rows->get($m) ?? collect())->filter(fn ($b) => in_array($b['zona'], $zonaLantai, true));
                $down  = (int) $g->sum('menit');
                $frek  = $g->count();
                $belum = !$rows->has($m);
                $berjalan = Carbon::create($tahun, $m, 1, 0, 0, 0, self::TZ)->endOfMonth()->isFuture();

                $targetMtbf = $s->waktu_normal * $hk;   // 920 / 460 x hari kerja

                $dtT[$i] += $down;
                $fqT[$i] += $frek;
                $tgT[$i] += (float) $s->target_mttr;
                $tmT[$i] += $targetMtbf;

                $tgt[$i]     = (float) $s->target_mttr;
                $tgtMtbf[$i] = round($targetMtbf, 1);
                $mttr[$i]    = $frek ? round($down / $frek, 1) : null;
                $mtbf[$i]    = ($frek === 0 && ($belum || $berjalan)) ? null : $this->mtbf($targetMtbf, $down, $frek);

                foreach ($zonaLantai as $z) {
                    $x  = $g->where('zona', $z);
                    $f  = $x->count();
                    $dt = (int) $x->sum('menit');

                    $mttrZona[$z][$i] = $f ? round($dt / $f, 1) : null;
                    $mtbfZona[$z][$i] = ($f === 0 && ($belum || $berjalan)) ? null : $this->mtbf($targetMtbf, $dt, $f);
                }
            }

            $nama = $this->namaGrup((int) $kode);
            $info = fn ($z) => ['kode' => $z, 'label' => 'Zona ' . $z . ' ' . $this->labelZona($z)];

            $lantai[] = [
                'kode'        => (int) $kode,
                'label'       => $nama['label'],
                'rincian'     => $nama['rincian'],
                'mttr'        => $mttr,
                'mtbf'        => $mtbf,
                'target_mttr' => $tgt,
                'target_mtbf' => $tgtMtbf,
                'mttr_zona'   => array_map(fn ($z) => $info($z) + ['mttr' => $mttrZona[$z]], $zonaLantai),
                'mtbf_zona'   => array_map(fn ($z) => $info($z) + ['mtbf' => $mtbfZona[$z]], $zonaLantai),
            ];
        }

        $banyak = max(1, count($semua));
        $total  = ['downtime' => $dtT, 'frekuensi' => $fqT, 'mttr' => [], 'mtbf' => [], 'target_mttr' => [], 'target_mtbf' => []];

        for ($i = 0; $i < 12; $i++) {
            $target = $tmT[$i] / $banyak;
            $belum = !$rows->has($i + 1);

            $total['mttr'][]        = $fqT[$i] ? round($dtT[$i] / $fqT[$i], 1) : null;
            $total['mtbf'][]        = ($fqT[$i] === 0 && $belum) ? null : $this->mtbf($target, $dtT[$i], $fqT[$i]);
            $total['target_mttr'][] = round($tgT[$i] / $banyak, 1);
            $total['target_mtbf'][] = round($target, 1);
        }

        return ['total' => $total, 'lantai' => $lantai];
    }

    /** MTBF (menit) semua zona untuk satu bulan, untuk kartu ringkas. */
    public function mtbfBulan(int $tahun, int $bulan, Collection $rrfBulan): ?float
    {
        $n      = Carbon::create($tahun, $bulan, 1)->daysInMonth;
        $target = 0;
        $down   = 0;
        $frek   = 0;
        $banyak = max(1, count(self::lantaiList()));

        foreach (self::lantaiList() as $kode => $def) {
            $zonaLantai = array_map('strval', $def['zona']);
            $s          = $this->setting($tahun, $bulan, (int) $kode);
            $hk         = $n - count($this->hariLibur($s));
            $g          = $rrfBulan->filter(fn ($b) => in_array($b['zona'], $zonaLantai, true));

            $target += $s->waktu_normal * $hk;
            $down   += (int) $g->sum('menit');
            $frek   += $g->count();
        }

        if ($frek === 0) {
            return null;
        }

        return $this->mtbf($target / $banyak, $down, $frek);
    }
    public function tahunanSemuaLantai(int $tahun, Collection $rrf): array
    {
        $out = [];

        foreach (self::lantaiList() as $kode => $def) {
            $out[] = $this->tahunan($tahun, (int) $kode, $rrf);
        }

        return $out;
    }

    /** Efisiensi per minggu (W1..W5) semua kelompok zona, disusun dari hasil laporan() yang sudah ada. */
    public function mingguanDariLaporan(array $laporanList): array
    {
        return array_map(fn ($l) => [
            'kode'             => (int) $l['lantai']['kode'],
            'label'            => $l['lantai']['label'],
            'rincian'          => $l['lantai']['rincian'],
            'target_eff_mesin' => (float) $l['setting']['target_eff_mesin'],
            'target_eff_waktu' => (float) $l['setting']['target_eff_waktu'],
            'minggu'           => array_map(fn ($w) => [
                'minggu'    => $w['minggu'],
                'eff_mesin' => $w['eff_mesin'],
                'eff_waktu' => $w['eff_waktu'],
            ], $l['minggu']),
        ], array_values($laporanList));
    }

    public function mingguanSemuaLantai(int $tahun, int $bulan): array
    {
        return $this->mingguanDariLaporan(
            array_map(fn ($kode) => $this->laporan($tahun, $bulan, (int) $kode), array_keys(self::lantaiList()))
        );
    }

    /* ================================================================
     | LABEL ZONA
     ================================================================ */

    private function labelZona(string $kode): string
    {
        return $this->memoLabelZona[$kode] ??= (string) (LaporanMesinService::zonaDivisi()[$kode] ?? $kode);
    }

    /* ================================================================
     | RUMUS
     ================================================================ */

    private function hitung(Collection $g, int $hk, MtcWeeklySetting $s, Collection $klas): array
    {
        $mesinTotal = $s->jumlah_mesin * $hk;

        // Total mesin yang terjadi downtime = berapa kali problem terjadi (tiap kejadian dihitung), sama dengan frekuensi
        $mesinProblem = $g->count();

        $downtime = (int) $g->sum('menit');
        $normal   = $s->waktu_normal * $hk;
        $efektif  = $normal - $downtime;
        $mesinOk  = $mesinTotal - $mesinProblem;
        $efTotal  = $mesinOk * $efektif;
        $frek     = $g->count();

        $operasi = $mesinTotal * $s->waktu_normal;

        // Mengikuti Excel: dihitung per PART rusak (jumlah qty part di RRF), bukan per RRF.
        $spes = [];
        foreach (array_keys(self::KATEGORI) as $k) {
            $spes[$k] = (int) $g
                ->filter(fn ($b) => $klas->get($b['rrf_id'], 'tidak_jelas') === $k)
                ->sum(fn ($b) => collect($b['parts'])->sum(fn ($p) => (int) ($p['qty'] ?? 0)));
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
            'mtbf'                => $this->mtbf($normal, $downtime, $frek),
            'target_mtbf'         => round($normal, 1),      // waktu normal x hari kerja
            'spesifikasi'         => $spes,
            'part_rusak'          => array_sum($spes),
            'cost_spare'          => (int) round($costSpare),
        ];
    }

    /** MTBF (menit) per mesin = (waktu normal x hari kerja - downtime) / frekuensi. Tanpa kerusakan = target. */
    private function mtbf(float $target, float $downtime, int $frek): ?float
    {
        if ($target <= 0) {
            return null;   // hari kerja 0 / waktu normal belum diisi
        }

        return round(max(0, $target - $downtime) / max(1, $frek), 1);
    }

    /** MTTR (menit / kejadian) per zona. */
    private function mttrZona(Collection $g, array $kode): array
    {
        $out = [];

        foreach ($kode as $z) {
            $x = $g->where('zona', $z);
            $f = $x->count();

            $out[$z] = $f ? round((int) $x->sum('menit') / $f, 1) : null;
        }

        return $out;
    }

    /* ================================================================
     | BAGIAN "LAPORAN"
     ================================================================ */

    private function perZona(Collection $g, array $kode, string $metrik): array
    {
        $out = [];

        foreach ($kode as $z) {
            $x = $g->where('zona', $z);

            $out[$z] = $metrik === 'menit' ? (int) $x->sum('menit') : $x->count();
        }

        return $out;
    }

    /**
     * Jumlah mesin per zona, selain Sewing. Sumber: Daftar Mesin (kolom zona); zona yang belum terisi di
     * Daftar Mesin memakai config('mtc.mesin_zona'), mis. ['1' => 4, '2' => 21, '5' => 8].
     *
     * @return array<string, int>
     */
    private function mesinPerZona(): array
    {
        if ($this->memoMesinZona !== null) {
            return $this->memoMesinZona;
        }

        $daftar = Machine::whereNotNull('zona')->pluck('zona')
            ->map(fn ($z) => LaporanMesinService::normalZona((string) $z))
            ->countBy()->all();

        $out = [];

        foreach (config('mtc.mesin_zona', []) as $z => $n) {
            $out[(string) $z] = (int) $n;
        }

        foreach ($daftar as $z => $n) {
            if ($n > 0) {
                $out[(string) $z] = (int) $n;
            }
        }

        foreach (self::ZONA_SEWING as $z) {
            unset($out[$z]);
        }

        return $this->memoMesinZona = array_filter($out, fn ($n) => $n > 0);
    }

    /** Total mesin satu kelompok zona dari Daftar Mesin / config, atau null kalau tidak ada (mis. Sewing). */
    private function mesinGrup(int $lantai): ?int
    {
        return $this->mesinDariZona(array_map('strval', self::lantaiList()[$lantai]['zona'] ?? []));
    }

    private function mesinDariZona(array $zonaLantai): ?int
    {
        $total = array_sum(array_intersect_key($this->mesinPerZona(), array_flip($zonaLantai)));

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