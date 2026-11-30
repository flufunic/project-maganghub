<?php

namespace App\Services;

use App\Models\MtcDowntimeTarget;
use App\Models\Rrf;
use App\Models\RrfAnalysis;
use App\Models\ScheduleZona;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan mesin (pengganti Excel "Reduce Pareto Problem Mesin") yang dihitung
 * dari RRF berstatus "terverifikasi" + data Repair QMOS.
 *
 * - Jam mulai (req_start_at) tersimpan UTC -> dikonversi ke WIB sebelum
 *   dikelompokkan per hari / minggu.
 * - Downtime memakai rrf.downtime_detik (sudah dihitung saat Admin menyimpan RRF).
 * - Zona dibaca dari tabel schedule_zonas (withTrashed, supaya laporan lama aman).
 */
class LaporanMesinService
{
    private const TZ = 'Asia/Jakarta';

    /** Zona -> nama divisi di laporan Excel. */
    public const ZONA_DIVISI = [
        '1'     => 'Headrest',
        '2'     => 'Saidan',
        '3 & 4' => 'Sewing',
        '5'     => 'Utility',
    ];

    /** Cadangan bila nama mesin tidak cocok dengan nama_line di schedule_zonas. */
    private const DIVISI_KATA = [
        'headrest' => '1',
        'saidan'   => '2',
        'shima'    => '2',
        'entangki' => '2',
        'sewing'   => '3 & 4',
        'utility'  => '5',
    ];

    /* ================================================================
     | LAPORAN BULANAN
     ================================================================ */

    public function laporanBulanan(int $tahun, int $bulan, ?string $zona = null): array
    {
        $awal      = Carbon::create($tahun, $bulan, 1, 0, 0, 0, self::TZ);
        $akhir     = $awal->copy()->endOfMonth();
        $hariBulan = $awal->daysInMonth;

        $baris = $this->ambil($awal->copy()->utc(), $akhir->copy()->utc());

        if ($zona) {
            $baris = $baris->filter(fn ($b) => $b['zona'] === $zona)->values();
        }

        // 1. Daily per line (menit)
        $harian = $baris->groupBy('line')->map(function (Collection $g, $line) use ($hariBulan) {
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
        })->sortByDesc('total')->values();

        $totalHarian = array_fill(0, $hariBulan, 0);
        foreach ($harian as $h) {
            foreach ($h['hari'] as $i => $m) {
                $totalHarian[$i] += $m;
            }
        }

        // 2. Mingguan per divisi (W1 = tgl 1-7, W2 = 8-14, dst.)
        $mingguan = [];
        foreach (self::ZONA_DIVISI as $kode => $nama) {
            $row = ['divisi' => $nama, 'zona' => $kode, 'menit' => [], 'frekuensi' => []];

            for ($w = 1; $w <= 5; $w++) {
                $g = $baris->where('zona', $kode)->where('minggu', $w);
                $row['menit'][]     = $g->sum('menit');
                $row['frekuensi'][] = $g->count();
            }

            $mingguan[] = $row;
        }

        // 3. Ringkasan per zona (+ target bulanan bila sudah diisi di menu Target Repair)
        $targetZona = $this->targetPerZona($tahun, $bulan, $hariBulan);

        $perZona = [];
        foreach (self::ZONA_DIVISI as $kode => $nama) {
            $kode = (string) $kode;   // kunci array bisa menjadi int; di JS harus tetap teks
            $g    = $baris->where('zona', $kode);

            $perZona[] = [
                'zona'      => $kode,
                'divisi'    => $nama,
                'menit'     => $g->sum('menit'),
                'frekuensi' => $g->count(),
                'target'    => isset($targetZona[$kode]) ? array_sum($targetZona[$kode]) : null,
            ];
        }

        // Target harian untuk zona yang sedang ditampilkan (semua zona dijumlahkan bila tanpa filter)
        $targetHarian = array_fill(0, $hariBulan, 0);
        $adaTarget    = false;

        foreach (($zona ? [$zona] : array_keys(self::ZONA_DIVISI)) as $kodeZona) {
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
            $perZona[] = ['zona' => '-', 'divisi' => 'Belum ada zona', 'menit' => $tanpaZona->sum('menit'), 'frekuensi' => $tanpaZona->count()];
        }

        // 4. Activity perbaikan (kolom Excel: Line, Model, Problem, Cause, Foto, Countermeasure, PIC)
        $punyaAnalisa = RrfAnalysis::whereIn('rrf_id', $baris->pluck('rrf_id'))->pluck('rrf_id')->flip();

        $activity = $baris->sortByDesc('waktu_iso')->values()->map(fn ($b) => [
            'rrf_id'          => $b['rrf_id'],
            'rrf_no'          => $b['rrf_no'],
            'tanggal'         => $b['tanggal_tampil'],
            'line'            => $b['lokasi'] ?: $b['line'],
            'model'           => $b['model'],
            'mesin'           => $b['mesin'],
            'mesin_no'        => $b['mesin_no'],
            'divisi'          => $b['divisi'],
            'problem'         => $b['problem'],
            'cause'           => $b['cause'],
            'counter_measure' => $b['counter_measure'],
            'pic'             => $b['pic'],
            'menit'           => $b['menit'],
            'photos'          => $b['photos'],
            'ada_analisa'     => $punyaAnalisa->has($b['rrf_id']),
        ])->all();

        // 5. Sparepart terpakai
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

        $menitTotal = $baris->sum('menit');

        return [
            'periode' => ['tahun' => $tahun, 'bulan' => $bulan, 'hari' => $hariBulan],
            'ringkasan' => [
                'menit'          => $menitTotal,
                'frekuensi'      => $baris->count(),
                'rata_menit'     => $baris->count() ? round($menitTotal / $baris->count(), 1) : 0,
                'mesin'          => $baris->map(fn ($b) => self::kunciMesin($b))->unique()->count(),
                'tanpa_zona'     => $tanpaZona->count(),
            ],
            'paretoMenit'     => $this->pareto($baris, 'menit'),
            'paretoFrekuensi' => $this->pareto($baris, 'frekuensi'),
            'harian'          => ['baris' => $harian->all(), 'total' => $totalHarian],
            'mingguan'        => $mingguan,
            'perZona'         => $perZona,
            'target'          => ['ada' => $adaTarget, 'hari' => $targetHarian, 'bulan' => array_sum($targetHarian)],
            'activity'        => $activity,
            'sparepart'       => $sparepart,
        ];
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

        // Rata-rata jarak antar kerusakan (hari), perlu minimal 2 kejadian.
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

    /** Kunci unik mesin: nomor mesin; bila kosong, gabungan nama mesin + lokasi. */
    public static function kunciMesin(array $b): string
    {
        return $b['mesin_no'] ?: trim(($b['mesin'] ?? '-') . ' | ' . ($b['lokasi'] ?? '-'));
    }

    /** "3", "4", "3&4" -> "3 & 4"; selain itu apa adanya. */
    public static function normalZona(?string $z): ?string
    {
        $z = strtoupper(preg_replace('/\s+/', '', (string) $z));

        if ($z === '') {
            return null;
        }

        return in_array($z, ['3', '4', '3&4', '4&3'], true) ? '3 & 4' : $z;
    }

    /** RRF terverifikasi (opsional dibatasi rentang waktu UTC) -> baris data datar. */
    private function ambil(?Carbon $dariUtc = null, ?Carbon $sampaiUtc = null): Collection
    {
        $peta = $this->petaZona();

        return Rrf::query()
            ->with(['mtcRepair', 'parts', 'photos'])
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

        return [
            'rrf_id'          => $rrf->id,
            'rrf_no'          => $rrf->rrf_no,
            'waktu_iso'       => $mulai->format('Y-m-d H:i'),
            'tanggal'         => $mulai->format('Y-m-d'),
            'tanggal_tampil'  => $mulai->format('d/m/Y H:i'),
            'hari'            => (int) $mulai->day,
            'minggu'          => (int) ceil($mulai->day / 7),
            'zona'            => $zona,
            'divisi'          => $zona ? (self::ZONA_DIVISI[$zona] ?? 'Lainnya') : 'Belum ada zona',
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
            'parts'           => $rrf->parts->map(fn ($p) => [
                'part_name'  => $p->part_name,
                'model_type' => $p->model_type,
                'maker'      => $p->maker,
                'qty'        => (int) $p->qty,
            ])->values()->all(),
            'photos'          => $rrf->photos->map(fn ($p) => [
                'tipe' => $p->tipe,
                'url'  => '/storage/' . ltrim($p->file_path, '/'),
            ])->values()->all(),
        ];
    }

    /** nama_line (huruf kecil) => zona. Nama terpanjang dicoba lebih dulu. */
    private function petaZona(): array
    {
        $peta = ScheduleZona::withTrashed()
            ->orderByDesc('deleted_at')      // yang aktif terakhir, jadi menimpa yang terhapus
            ->get(['zona', 'nama_line'])
            ->mapWithKeys(fn ($z) => [mb_strtolower(trim($z->nama_line)) => self::normalZona($z->zona)])
            ->all();

        uksort($peta, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        return $peta;
    }

    private function zonaUntuk($repair, array $peta): ?string
    {
        $teks = mb_strtolower($repair->machine . ' ' . $repair->location);

        // 1) nama mesin / lokasi memuat nama_line (cocok untuk Saidan, Utility, Headrest)
        foreach ($peta as $nama => $zona) {
            if (mb_strlen($nama) >= 4 && str_contains($teks, $nama)) {
                return $zona;
            }
        }

        // 2) cadangan: divisi pelapor, lalu kata di nama mesin (cocok untuk Sewing)
        $divisi = mb_strtolower((string) $repair->division_pelapor);

        foreach (self::DIVISI_KATA as $kata => $zona) {
            if (str_contains($divisi, $kata)) {
                return $zona;
            }
        }

        foreach (self::DIVISI_KATA as $kata => $zona) {
            if (str_contains($teks, $kata)) {
                return $zona;
            }
        }

        return null;
    }

    /** "D14N Front Cushion" -> "D14N", "D26A- FRONT CUSHION NO.01" -> "D26A", "FB 3" -> null */
    private function kodeModel(?string $location): ?string
    {
        if (preg_match('/^\s*(D\s?\d{1,3}\s?[A-Z])(?![A-Z])/i', (string) $location, $m)) {
            return strtoupper(preg_replace('/\s+/', '', $m[1]));
        }

        return null;
    }

    /** zona => [target menit hari 1, hari 2, ...], berubah rata dari target_awal ke target_akhir. */
    private function targetPerZona(int $tahun, int $bulan, int $hariBulan): array
    {
        $hasil = [];

        foreach (MtcDowntimeTarget::where('tahun', $tahun)->where('bulan', $bulan)->get() as $t) {
            $per = [];

            for ($d = 1; $d <= $hariBulan; $d++) {
                $per[] = $hariBulan > 1
                    ? (int) round($t->target_awal + ($t->target_akhir - $t->target_awal) * ($d - 1) / ($hariBulan - 1))
                    : (int) $t->target_awal;
            }

            $hasil[(string) $t->zona] = $per;
        }

        return $hasil;
    }

    private function pareto(Collection $baris, string $metrik): array
    {
        $kelompok = $baris
            ->groupBy(fn ($b) => mb_strtolower($b['problem']))
            ->map(fn (Collection $g) => [
                'problem'   => $g->first()['problem'],
                'menit'     => $g->sum('menit'),
                'frekuensi' => $g->count(),
            ])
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