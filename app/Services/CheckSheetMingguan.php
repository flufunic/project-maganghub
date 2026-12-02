<?php

namespace App\Services;

use App\Models\CheckSheet;
use App\Models\CheckSheetAbnormality;
use App\Models\CheckSheetChecklist;
use App\Models\CheckSheetItem;
use App\Models\Line;
use Carbon\Carbon;

/**
 * Menyusun rekap check sheet untuk 1 minggu (Senin - Minggu).
 * Dipakai halaman detail pimpinan. Bisa difilter per divisi.
 */
class CheckSheetMingguan
{
    public const NAMA_HARI = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

    // Senin-Jumat = 5 hari kerja
    public const JUMLAH_HARI_KERJA = 5;

    // Urutan tampil item berdasarkan frekuensi
    private const URUTAN_FREKUENSI = ['daily' => 0, 'weekly' => 1, 'monthly' => 2];

    public static function senin(Carbon|string $tanggal): Carbon
    {
        return Carbon::parse($tanggal)->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    public static function label(Carbon $mulai): string
    {
        $akhir = $mulai->copy()->addDays(6);

        return 'Minggu ' . $mulai->isoWeek
            . ' · ' . $mulai->translatedFormat('d M')
            . ' – ' . $akhir->translatedFormat('d M Y');
    }

    /**
     * Daftar divisi yang punya check sheet: [divisi_id => nama_divisi]
     */
    public static function divisiList(): array
    {
        return CheckSheet::with('divisi')
            ->whereNotNull('divisi_id')
            ->get()
            ->pluck('divisi')
            ->filter()
            ->unique('id')
            ->sortBy('id')
            ->mapWithKeys(fn ($d) => [$d->id => $d->nama_divisi])
            ->all();
    }

        /** Kunci shift item: nilai shift-nya, atau '-' kalau kosong. */
    public static function shiftKey($item): string
    {
        $s = trim((string) $item->shift);

        return $s === '' ? '-' : $s;
    }

    /** Teks tampil: '' -> null, '-' -> "Tanpa shift", "1" -> "Shift 1". */
    public static function labelShift(string $shift): ?string
    {
        if ($shift === '') {
            return null;
        }

        if ($shift === '-') {
            return 'Tanpa shift';
        }

        return stripos($shift, 'shift') === 0 ? $shift : 'Shift ' . $shift;
    }

    /** Daftar shift yang dimiliki sebuah check sheet (butuh relasi items). */
    public static function shiftList(CheckSheet $cs): array
    {
        $daftar = $cs->items
            ->map(fn ($i) => self::shiftKey($i))
            ->unique()
            ->sort(SORT_NATURAL)
            ->values()
            ->all();

        return $daftar ?: ['-'];
    }

    /** [check_sheet_id => nama_checksheet], termasuk yang sudah dihapus. */
    public static function namaCheckSheet(): array
    {
        return CheckSheet::withTrashed()->pluck('nama_checksheet', 'id')->all();
    }

    /**
     * Daftar semua check sheet untuk halaman kirim admin.
     */
    public static function checkSheetList(): array
    {
        return CheckSheet::with(['divisi', 'line', 'items'])
            ->whereNotNull('divisi_id')
            ->orderBy('divisi_id')
            ->orderBy('id')
            ->get()
            ->map(fn ($c) => [
                'id'            => $c->id,
                'nama'          => $c->nama_checksheet,
                'nomor_dokumen' => $c->nomor_dokumen,
                'divisi_id'     => $c->divisi_id,
                'divisi'        => $c->divisi?->nama_divisi ?? '-',
                'line'          => $c->line?->nama_line,
                'shifts'        => self::shiftList($c),
            ])
            ->values()
            ->all();
    }


    /** Frekuensi yang tidak dikenal / kosong dianggap daily. */
    private static function frekuensiItem($item): string
    {
        return in_array($item->frekuensi, CheckSheetItem::FREKUENSI, true)
            ? $item->frekuensi
            : 'daily';
    }

    /**
     * @param Carbon   $mulai    tanggal di minggu yang dimaksud (otomatis dijadikan Senin)
     * @param int|null $divisiId kalau diisi, hanya divisi itu yang direkap
     */
    public static function rekap(Carbon $mulai, ?int $divisiId = null, ?int $checkSheetId = null, string $shift = ''): array
    {
        $mulai = self::senin($mulai);
        $akhir = $mulai->copy()->addDays(6);

        // 7 tanggal dalam minggu ini
        $hari = [];
        for ($i = 0; $i < 7; $i++) {
            $tgl = $mulai->copy()->addDays($i);

            $hari[] = [
                'tanggal' => $tgl->format('Y-m-d'),
                'nama'    => self::NAMA_HARI[$i],
                'tgl'     => $tgl->day,
            ];
        }

        // Line untuk check sheet divisi (bukan per mesin), contoh Headrest
        $lineDivisi = Line::where('per_mesin', false)
            ->orderBy('id')
            ->get()
            ->groupBy('divisi_id');

        $sheets = CheckSheet::with([
            'divisi',
            'line',
            'items' => fn ($q) => $q->orderBy('shift')->orderBy('no')->orderBy('id'),
        ])
            ->when($divisiId, fn ($q) => $q->where('divisi_id', $divisiId))
            ->when($checkSheetId, fn ($q) => $q->where('id', $checkSheetId))
            ->orderBy('divisi_id')
            ->orderBy('id')
            ->get();

        // Frekuensi tiap item: item_id => daily|weekly|monthly
        $frekItem = [];

        foreach ($sheets as $sheet) {
            foreach ($sheet->items as $item) {
                $frekItem[$item->id] = self::frekuensiItem($item);
            }
        }

        // Semua checklist, diindeks: item -> "line|tanggal".
        // Dimulai dari awal bulan karena centang weekly/monthly disimpan di
        // tanggal jangkar blok, yang bisa jatuh sebelum Senin minggu ini.
        $itemIds = array_keys($frekItem);

        $map = [];

        CheckSheetChecklist::whereIn('check_sheet_item_id', $itemIds)
            ->whereBetween('tanggal', [
                $mulai->copy()->startOfMonth()->toDateString(),
                $akhir->toDateString(),
            ])
            ->get()
            ->each(function ($c) use (&$map) {
                $key = ($c->line_id ?? 0) . '|' . $c->tanggal->format('Y-m-d');
                $map[$c->check_sheet_item_id][$key] = $c;
            });

        // Hari yang ditampilkan & dihitung sebagai target:
        // Senin-Jumat selalu ada. Sabtu/Minggu hanya ikut kalau ada centang
        // item DAILY pada hari itu (lembur / shift tambahan). Centang weekly /
        // monthly tidak dihitung, karena jangkarnya bisa jatuh di akhir pekan.
        $adaCentang = [];
        $awalMinggu = $mulai->toDateString();

        foreach ($map as $itemId => $perItem) {
            if (($frekItem[$itemId] ?? 'daily') !== 'daily') {
                continue;
            }

            foreach ($perItem as $key => $c) {
                $tgl = explode('|', $key)[1];

                if ($c->status && $tgl >= $awalMinggu) {
                    $adaCentang[$tgl] = true;
                }
            }
        }

        $hari = array_values(array_filter(
            $hari,
            fn ($h, $i) => $i < self::JUMLAH_HARI_KERJA || isset($adaCentang[$h['tanggal']]),
            ARRAY_FILTER_USE_BOTH
        ));

        // ---------- SUSUN PER DIVISI ----------
        $divisis = [];
        $totalTerisi = 0;
        $totalTarget = 0;

        foreach ($sheets as $sheet) {
            $mode = $sheet->pakai_actual
                ? 'actual'
                : ($sheet->pakai_plan_act ? 'plan_act' : 'biasa');

            $lines = $sheet->line_id
                ? collect([$sheet->line])->filter()
                : ($lineDivisi[$sheet->divisi_id] ?? collect());

            if ($lines->isEmpty()) {
                $lines = collect([null]);
            }

            // Urut: daily -> weekly -> monthly, lalu shift, no, id
            $items = $sheet->items
                ->sort(fn ($a, $b) => [
                    self::URUTAN_FREKUENSI[$frekItem[$a->id]],
                    (string) $a->shift,
                    $a->no,
                    $a->id,
                ] <=> [
                    self::URUTAN_FREKUENSI[$frekItem[$b->id]],
                    (string) $b->shift,
                    $b->no,
                    $b->id,
                ])
                ->values()
                ->filter(fn ($i) => $shift === '' || self::shiftKey($i) === $shift)
                ->values();

            foreach ($lines as $line) {
                $lineId = $line?->id ?? 0;

                $baris = [];
                $terisi = 0;
                $target = 0;

                foreach ($items as $item) {
                    $frek = $frekItem[$item->id];
                    $segmen = [];

                    foreach ($hari as $h) {
                        // blok yang memuat hari ini (daily = hari itu sendiri)
                        [$blokMulai, $blokAkhir] = CheckSheetItem::rentangBlok($frek, $h['tanggal']);

                        $terakhir = count($segmen) - 1;

                        // hari berikutnya di blok yang sama -> gabung ke sel sebelumnya
                        if ($terakhir >= 0 && $segmen[$terakhir]['anchor'] === $blokMulai) {
                            $segmen[$terakhir]['span']++;
                            continue;
                        }

                        $c = $map[$item->id][$lineId . '|' . $blokMulai] ?? null;

                        $target++;

                        if ($c && $c->status) {
                            $terisi++;
                        }

                        $segmen[] = [
                            'span'   => 1,
                            'anchor' => $blokMulai,
                            'blok'   => $frek === 'daily'
                                ? null
                                : Carbon::parse($blokMulai)->format('d/m') . ' – ' . Carbon::parse($blokAkhir)->format('d/m'),
                            'data'   => $c ? [
                                'status'  => (bool) $c->status,
                                'plan'    => (bool) $c->plan,
                                'actual'  => $c->actual !== null ? (float) $c->actual : null,
                                'catatan' => $c->catatan,
                            ] : null,
                        ];
                    }

                    $baris[] = [
                        'id'               => $item->id,
                        'no'               => $item->no,
                        'shift'            => $item->shift,
                        'frekuensi'        => $frek,
                        'inspection_point' => $item->inspection_point,
                        'segmen'           => $segmen,
                    ];
                }

                $totalTerisi += $terisi;
                $totalTarget += $target;

                $divisiNama = $sheet->divisi?->nama_divisi ?? '-';

                $divisis[$divisiNama]['nama'] = $divisiNama;
                $divisis[$divisiNama]['sheets'][] = [
                    'key'           => $sheet->id . '-' . $lineId,
                    'nama'          => $sheet->nama_checksheet,
                    'nomor_dokumen' => $sheet->nomor_dokumen,
                    'line'          => $line?->nama_line,
                    'mode'          => $mode,
                    'terisi'        => $terisi,
                    'target'        => $target,
                    'persen'        => $target > 0 ? round($terisi / $target * 100, 1) : null,
                    'items'         => $baris,
                ];
            }
        }

        // Ringkasan per divisi
        foreach ($divisis as $nama => $d) {
            $terisi = collect($d['sheets'])->sum('terisi');
            $target = collect($d['sheets'])->sum('target');

            $divisis[$nama]['terisi'] = $terisi;
            $divisis[$nama]['target'] = $target;
            $divisis[$nama]['persen'] = $target > 0 ? round($terisi / $target * 100, 1) : null;
        }

        // ---------- ABNORMALITY MINGGU INI ----------
        $abnormalities = CheckSheetAbnormality::with(['checkSheet.divisi', 'line', 'preventifMesins'])
            ->when($divisiId, fn ($q) => $q->whereHas(
                'checkSheet',
                fn ($c) => $c->where('divisi_id', $divisiId)
            ))
            ->when($checkSheetId, fn ($q) => $q->where('check_sheet_id', $checkSheetId))
            ->when($shift !== '', function ($q) use ($shift) {
                $q->where(function ($w) use ($shift) {
                    $w->whereNull('check_sheet_item_id')
                        ->orWhereHas('item', function ($i) use ($shift) {
                            $shift === '-'
                                ? $i->where(fn ($x) => $x->whereNull('shift')->orWhere('shift', ''))
                                : $i->where('shift', $shift);
                        });
                });
            })
            ->whereBetween('tanggal', [$mulai->toDateString(), $akhir->toDateString()])
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get()
            ->map(function ($a) {
                $status = strtolower(trim((string) $a->status));

                return [
                    'id'             => $a->id,
                    'tanggal_format' => $a->tanggal?->translatedFormat('d F Y'),
                    'divisi'         => $a->checkSheet?->divisi?->nama_divisi,
                    'check_sheet'    => $a->checkSheet?->nama_checksheet,
                    'line'           => $a->line?->nama_line,
                    'abnormality'    => $a->abnormality,
                    'countermeasure' => $a->countermeasure,
                    'status'         => $a->status,
                    'pic'            => $a->pic,
                    'selesai'        => in_array($status, CheckSheetAbnormality::STATUS_SELESAI, true),
                    'preventif'      => $a->preventifMesins
                        ->map(fn ($p) => "{$p->divisi} No. {$p->no_item}: {$p->item_preventif}")
                        ->values()
                        ->all(),
                ];
            })
            ->values();

        return [
            'hari'          => $hari,
            'divisis'       => array_values($divisis),
            'abnormalities' => $abnormalities,
            'ringkasan'     => [
                'terisi'              => $totalTerisi,
                'target'              => $totalTarget,
                'persen'              => $totalTarget > 0 ? round($totalTerisi / $totalTarget * 100, 1) : null,
                'abnormality'         => $abnormalities->count(),
                'abnormality_terbuka' => $abnormalities->where('selesai', false)->count(),
            ],
        ];
    }
}