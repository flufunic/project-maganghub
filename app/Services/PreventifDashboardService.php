<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Mencocokkan Plan dengan ACT per item, lalu merangkum jadi data dashboard.
 *
 * Aturan pencocokan (per item, lintas bulan dalam rentang):
 *  1. ACT di tanggal Plan yang sama      -> tepat
 *  2. ACT terdekat (-7 s/d +31 hari)     -> terlambat (+) / lebih_awal (-)
 *  3. Plan tanpa ACT, tanggal sudah lewat -> overdue
 *  4. Plan tanpa ACT, tanggal belum tiba  -> upcoming
 *  5. ACT yang tidak cocok ke Plan mana pun -> tanpa_jadwal
 */
class PreventifDashboardService
{
    private const JENDELA_AWAL = 7;
    private const JENDELA_TELAT = 31;

    /**
     * @param Collection $items  PreventifMesin (checklists & planOverrides sudah di-load)
     * @param callable   $resolver fn(PreventifMesin $item, int $tahun, int $bulan): array<Y-m-d>
     */
    public function build(
        Collection $items,
        Carbon $awal,
        Carbon $akhir,
        callable $resolver,
        int $tahun,
        int $bulan,
        int $idxMulai,
        int $idxSelesai,
        array $daftarDivisi,
        Collection $abnormalitas
    ): array {
        $hariIni = Carbon::today();
        $today = $hariIni->toDateString();
        $idx = fn (string $d) => ((int) substr($d, 0, 4)) * 12 + ((int) substr($d, 5, 2)) - 1;

        $records = [];
        $orphans = [];
        $semuaAct = [];
        $tanpaJadwal = [];

        foreach ($items as $it) {
            $divisi = $it->divisi ?: 'Lainnya';
            $nama = $it->item_preventif;

            $plans = [];
            for ($c = $awal->copy()->startOfMonth(); $c->lte($akhir); $c->addMonthNoOverflow()) {
                foreach ($resolver($it, $c->year, $c->month) as $d) {
                    $plans[$d] = $d;
                }
            }
            sort($plans);

            if (empty($plans) && empty($it->tanggal_plan_awal) && $it->planOverrides->isEmpty()) {
                $tanpaJadwal[] = [
                    'no' => $it->no,
                    'divisi' => $divisi,
                    'no_item' => $it->no_item,
                    'item' => $nama,
                ];
            }

            $acts = $it->checklists
                ->filter(fn ($c) => (bool) $c->status)
                ->map(fn ($c) => substr((string) $c->tanggal, 0, 10))
                ->unique()->sort()->values()->all();

            foreach ($acts as $a) {
                $semuaAct[] = ['divisi' => $divisi, 'date' => $a];
            }

            $catatanMap = $it->checklists
                ->filter(fn ($c) => filled($c->catatan))
                ->mapWithKeys(fn ($c) => [substr((string) $c->tanggal, 0, 10) => trim($c->catatan)])
                ->all();

            $sisa = array_flip($acts);
            $cocok = [];

            // 1) tepat
            foreach ($plans as $p) {
                if (isset($sisa[$p])) {
                    unset($sisa[$p]);
                    $cocok[$p] = [$p, 0];
                }
            }

            // 2) terdekat dalam jendela
            foreach ($plans as $p) {
                if (isset($cocok[$p])) {
                    continue;
                }

                $terbaik = null;
                $selisihBaik = 0;

                foreach (array_keys($sisa) as $a) {
                    $s = (int) round((strtotime($a) - strtotime($p)) / 86400);

                    if ($s < -self::JENDELA_AWAL || $s > self::JENDELA_TELAT) {
                        continue;
                    }

                    if ($terbaik === null || abs($s) < abs($selisihBaik)) {
                        $terbaik = $a;
                        $selisihBaik = $s;
                    }
                }

                if ($terbaik !== null) {
                    unset($sisa[$terbaik]);
                    $cocok[$p] = [$terbaik, $selisihBaik];
                }
            }

            foreach ($plans as $p) {
                if (isset($cocok[$p])) {
                    [$a, $s] = $cocok[$p];
                    $status = $s === 0 ? 'tepat' : ($s > 0 ? 'terlambat' : 'lebih_awal');
                } else {
                    $a = null;
                    $s = null;
                    $status = $p < $today ? 'overdue' : 'upcoming';
                }

                $records[] = [
                    'divisi' => $divisi,
                    'no' => $it->no,
                    'no_item' => $it->no_item,
                    'item' => $nama,
                    'plan' => $p,
                    'act' => $a,
                    'selisih' => $s,
                    'status' => $status,
                    'catatan' => $a ? ($catatanMap[$a] ?? null) : null,
                    'idx' => $idx($p),
                ];
            }

            foreach (array_keys($sisa) as $a) {
                $orphans[] = ['divisi' => $divisi, 'date' => $a, 'idx' => $idx($a)];
            }
        }

        $recs = collect($records);
        $orph = collect($orphans);

        $periode = $recs->filter(fn ($r) => $r['idx'] >= $idxMulai && $r['idx'] <= $idxSelesai);
        $periodeOrph = $orph->filter(fn ($o) => $o['idx'] >= $idxMulai && $o['idx'] <= $idxSelesai);

        $idxBulan = $tahun * 12 + $bulan - 1;
        $bulanIni = $recs->where('idx', $idxBulan);
        $bulanIniOrph = $orph->where('idx', $idxBulan);

        // ---------- per bulan (annualReport) ----------
        $perBulan = [];
        for ($i = $idxMulai; $i <= $idxSelesai; $i++) {
            $perBulan[intdiv($i, 12) . '-' . (($i % 12) + 1)] = $this->ringkas(
                $recs->where('idx', $i),
                $orph->where('idx', $i)->count()
            );
        }

        // ---------- per divisi ----------
        $divisiBulanan = [];
        $divisiPeriode = [];
        $divisiBulan = [];

        foreach ($daftarDivisi as $d) {
            $divisiBulanan[$d] = $this->ringkas(
                $bulanIni->where('divisi', $d),
                $bulanIniOrph->where('divisi', $d)->count()
            );

            $divisiPeriode[] = ['divisi' => $d] + $this->ringkas(
                $periode->where('divisi', $d),
                $periodeOrph->where('divisi', $d)->count()
            );

            $sel = [];
            for ($i = $idxMulai; $i <= $idxSelesai; $i++) {
                $r = $this->ringkas($recs->where('idx', $i)->where('divisi', $d), 0);

                $sel[] = [
                    'tahun' => intdiv($i, 12),
                    'bulan' => ($i % 12) + 1,
                    'jatuh_tempo' => $r['jatuh_tempo'],
                    'selesai' => $r['selesai'],
                    'persen' => $r['jatuh_tempo'] > 0
                        ? round($r['selesai'] / $r['jatuh_tempo'] * 100, 1)
                        : null,
                ];
            }

            $divisiBulan[] = ['divisi' => $d, 'bulan' => $sel];
        }

        // ---------- progres harian (kumulatif) ----------
        $jumlahHari = Carbon::create($tahun, $bulan, 1)->daysInMonth;
        $bulanSekarang = $hariIni->year === $tahun && $hariIni->month === $bulan;
        $batasAct = $bulanSekarang ? $hariIni->day : ($idxBulan < ($hariIni->year * 12 + $hariIni->month - 1) ? $jumlahHari : 0);

        $actBulan = collect($semuaAct)->filter(fn ($a) => $idx($a['date']) === $idxBulan);
        $progres = [];
        $actTerakhir = 0;

        for ($h = 1; $h <= $jumlahHari; $h++) {
            $tgl = sprintf('%04d-%02d-%02d', $tahun, $bulan, $h);

            if ($h <= $batasAct) {
                $actTerakhir = $actBulan->filter(fn ($a) => $a['date'] <= $tgl)->count();
            }

            $progres[] = [
                'hari' => $h,
                'plan' => $bulanIni->filter(fn ($r) => $r['plan'] <= $tgl)->count(),
                'act' => $actTerakhir, // setelah hari ini nilainya datar
            ];
        }

        // ---------- tertunda ----------
        $hariTelat = fn ($r) => $r['status'] === 'overdue'
            ? (int) round((strtotime($today) - strtotime($r['plan'])) / 86400)
            : abs((int) $r['selisih']);

        $terlambatBulan = $bulanIni->where('status', 'overdue')
            ->map(fn ($r) => [
                'divisi' => $r['divisi'],
                'item' => $r['item'],
                'tanggal' => $r['plan'],
                'hari' => $hariTelat($r),
            ])->sortByDesc('hari')->values()->all();

        $terlambatPeriode = $periode
            ->filter(fn ($r) => in_array($r['status'], ['overdue', 'terlambat'], true))
            ->groupBy('no')
            ->map(fn ($g) => [
                'divisi' => $g->first()['divisi'],
                'item' => $g->first()['item'],
                'jumlah' => $g->count(),
                'terlama' => $g->map($hariTelat)->max(),
            ])->sortByDesc('jumlah')->take(8)->values()->all();

        // ---------- jadwal 7 hari ke depan ----------
        $sampai = $hariIni->copy()->addDays(6)->toDateString();

        $jadwal7 = $recs
            ->filter(fn ($r) => $r['plan'] >= $today && $r['plan'] <= $sampai && $r['status'] === 'upcoming')
            ->sortBy([['plan', 'asc'], ['divisi', 'asc'], ['no_item', 'asc']])
            ->map(fn ($r) => [
                'tanggal' => $r['plan'],
                'divisi' => $r['divisi'],
                'no_item' => $r['no_item'],
                'item' => $r['item'],
            ])->values()->all();

        // ---------- semua yang terlewat (tidak dibatasi bulan) ----------
        $terlewatSemua = $recs->where('status', 'overdue')->count();

        // ---------- abnormality ----------
        $abn = $abnormalitas->map(function ($a) use ($hariIni) {
            $pertama = $a->preventifMesins->first();

            return [
                'id' => $a->id,
                'tanggal' => $a->tanggal->format('Y-m-d'),
                'umur' => $a->tanggal->diffInDays($hariIni),
                'checksheet' => $a->checkSheet?->nama_checksheet,
                'mesin' => $a->line?->nama_line,
                'abnormality' => $a->abnormality,
                'items' => $a->preventifMesins->map(fn ($p) => [
                    'divisi' => $p->divisi,
                    'item' => $p->item_preventif,
                ])->values()->all(),
                'url' => $pertama
                    ? route('preventif-checksheets.untuk-item', [
                        'preventifMesin' => $pertama->no,
                        'abnormality' => $a->id,
                    ])
                    : null,
            ];
        })->sortByDesc('umur')->values()->all();

        return [
            'perBulan' => $perBulan,
            'divisiBulanan' => $divisiBulanan,
            'divisiPeriode' => $divisiPeriode,
            'divisiBulan' => $divisiBulan,
            'ringkasanBulanan' => $this->ringkas($bulanIni, $bulanIniOrph->count()),
            'ringkasanPeriode' => $this->ringkas($periode, $periodeOrph->count()),
            'progresHarian' => $progres,
            'terlambatBulan' => $terlambatBulan,
            'terlambatPeriode' => $terlambatPeriode,
            'pergeseranBulanan' => $this->pergeseran($bulanIni),
            'pergeseranPeriode' => $this->pergeseran($periode),
            'jadwal7Hari' => $jadwal7,
            'terlewatSemua' => $terlewatSemua,
            'tanpaJadwal' => $tanpaJadwal,
            'abnormalitasTerbuka' => $abn,
        ];
    }

    private function ringkas($recs, int $tanpaJadwal): array
    {
        $c = fn (string $s) => $recs->where('status', $s)->count();

        $tepat = $c('tepat');
        $terlambat = $c('terlambat');
        $awal = $c('lebih_awal');
        $upcoming = $c('upcoming');
        $jadwal = $recs->count();

        return [
            'jadwal' => $jadwal,
            'jatuh_tempo' => $jadwal - $upcoming,
            'selesai' => $tepat + $terlambat + $awal,
            'tepat' => $tepat,
            'terlambat' => $terlambat,
            'lebih_awal' => $awal,
            'tanpa_jadwal' => $tanpaJadwal,
            'overdue' => $c('overdue'),
            'upcoming' => $upcoming,
        ];
    }

    private function pergeseran($recs): array
    {
        $geser = $recs->filter(fn ($r) => in_array($r['status'], ['terlambat', 'lebih_awal'], true));

        $abs = $geser->map(fn ($r) => abs($r['selisih']));

        // hari keterlambatan (hanya yang terlambat, bukan lebih awal)
        $telat = $geser->where('status', 'terlambat')->map(fn ($r) => $r['selisih']);

        return [
            'jumlah' => $geser->count(),
            'satuan' => 'hari',
            'sebaran' => [
                ['key' => 'awal', 'label' => 'Lebih awal', 'jumlah' => $geser->where('status', 'lebih_awal')->count()],
                ['key' => 'b1', 'label' => '1-3 hari', 'jumlah' => $telat->filter(fn ($v) => $v >= 1 && $v <= 3)->count()],
                ['key' => 'b2', 'label' => '4-7 hari', 'jumlah' => $telat->filter(fn ($v) => $v >= 4 && $v <= 7)->count()],
                ['key' => 'b3', 'label' => '8-14 hari', 'jumlah' => $telat->filter(fn ($v) => $v >= 8 && $v <= 14)->count()],
                ['key' => 'b4', 'label' => '>14 hari', 'jumlah' => $telat->filter(fn ($v) => $v > 14)->count()],
            ],
            'rata' => $abs->isNotEmpty() ? round($abs->avg(), 1) : 0,
            'maks' => $abs->max() ?? 0,
            'lintas' => $geser->filter(fn ($r) => substr($r['plan'], 0, 7) !== substr($r['act'], 0, 7))->count(),
            'daftar' => $geser->sortByDesc(fn ($r) => abs($r['selisih']))
                ->map(fn ($r) => [
                    'divisi' => $r['divisi'],
                    'item' => $r['item'],
                    'plan' => $r['plan'],
                    'act' => $r['act'],
                    'selisih' => $r['selisih'], // + terlambat, - lebih awal
                    'catatan' => $r['catatan'] ?? null,
                ])->values()->all(),
        ];
    }
}