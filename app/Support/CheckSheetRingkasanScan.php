<?php

namespace App\Support;

use App\Http\Controllers\CheckSheetController;
use App\Models\CheckSheet;
use App\Models\CheckSheetAbnormality;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CheckSheetRingkasanScan
{
    // rekap Januari - Desember: pakai hitungan yang sama dengan list bulanan
    public static function tahunan(int $tahun): array
    {
        $perBulan = [];
        $mesin = [];
        $matriks = [];
        $tanda = [];
        $hari = 0;
        $abnormal = 0;
        $total = 0;

        for ($b = 1; $b <= 12; $b++) {
            if (Carbon::create($tahun, $b, 1)->isFuture()) {
                $perBulan[] = null;
                continue;
            }

            $data = collect(self::build($b, $tahun));
            foreach ($data as $d) {
                $matriks[$d['id']] ??= array_fill(0, 12, null);
                $matriks[$d['id']][$b - 1] = $d['persen'];

                if ($d['abnormal_total'] > 0) {
                    $tanda[$d['id']][$b - 1] = ['total' => $d['abnormal_total'], 'open' => $d['abnormal']];
                }
            }

            $persen = $data->pluck('persen')->reject(fn ($p) => $p === null);

            $perBulan[] = $persen->isEmpty() ? null : (int) floor($persen->avg());
            $mesin = array_merge($mesin, $data->where('hari_diisi', '>', 0)->pluck('id')->all());
            $hari += $data->sum('hari_diisi');
            $abnormal += $data->sum('abnormal');
            $total += $data->sum('abnormal_total');
        }

        $terisi = collect($perBulan)->reject(fn ($p) => $p === null);

        return [
            'per_bulan' => $perBulan,
            'matriks'   => $matriks,
            // object kosong kalau tidak ada abnormality
            'tanda'     => (object) $tanda,
            'rata'      => $terisi->isEmpty() ? null : (int) floor($terisi->avg()),
            'mesin'     => count(array_unique($mesin)),
            'hari'      => $hari,
            'abnormal'  => $abnormal,
            'abnormal_total' => $total,
        ];
    }

    public static function build(int $bulan, int $tahun): array
    {
        $now     = now();
        $hariIni = $now->toDateString();
        $pilih   = Carbon::create($tahun, $bulan, 1);
        $awal    = $pilih->toDateString();
        $akhir   = $pilih->copy()->endOfMonth()->toDateString();

        // hari kerja di bulan terpilih sampai hari ini (hari ini belum dihitung)
        $hariKerja = collect(CheckSheetController::petaHariKerjaTahun($tahun))
            ->filter(fn ($kerja, $tgl) => $kerja && $tgl >= $awal && $tgl <= $akhir && $tgl <= $hariIni)
            ->keys();

        // hari ini tetap dihitung di hari kerja, walau belum ada yang mengisi
        if ($hariIni >= $awal && $hariIni <= $akhir && ! $now->isWeekend()
            && CheckSheetController::hariKerjaDefault($now)) {
            $hariKerja = $hariKerja->push($hariIni)->unique()->values();
        }

        $sheets = CheckSheet::with(['divisi:id,nama_divisi', 'line:id,nama_line', 'items'])
            ->whereNotNull('line_id')
            ->orderBy('divisi_id')->orderBy('line_id')->orderBy('id')
            ->get();

        $centang = DB::table('check_sheet_checklists as c')
            ->join('check_sheet_items as i', 'i.id', '=', 'c.check_sheet_item_id')
            ->join('check_sheets as s', 's.id', '=', 'i.check_sheet_id')
            ->whereColumn('c.line_id', 's.line_id')
            ->whereNull('i.deleted_at')
            ->whereNull('s.deleted_at')
            ->where('c.status', 1)
            ->whereDate('c.tanggal', '>=', $awal)
            ->whereDate('c.tanggal', '<=', min($akhir, $hariIni))
            ->selectRaw('i.check_sheet_id as sid, i.id as iid, DATE(c.tanggal) as tgl')
            ->get()
            ->groupBy('sid');

        $semuaAbnormal = CheckSheetAbnormality::whereDate('tanggal', '>=', $awal)
            ->whereDate('tanggal', '<=', $akhir)
            ->get(['check_sheet_id', 'status']);

        $totalAbnormal = $semuaAbnormal->countBy('check_sheet_id');

        $abnormal = $semuaAbnormal
            ->reject(fn ($a) => in_array(strtolower(trim($a->status)), CheckSheetAbnormality::STATUS_SELESAI, true))
            ->countBy('check_sheet_id');

        return $sheets->map(function ($s) use ($centang, $abnormal, $totalAbnormal, $hariIni, $hariKerja) {
            $rows   = $centang->get($s->id, collect());
            $harian = $s->items->filter(fn ($i) => ($i->frekuensi ?: 'daily') === 'daily');
            $sudah  = $rows->map(fn ($r) => $r->iid . '|' . $r->tgl)->flip();

            $wajib = 0;
            $isi = 0;

            foreach ($harian as $item) {
                $dibuat = $item->created_at ? Carbon::parse($item->created_at)->toDateString() : null;

                foreach ($hariKerja as $tgl) {
                    if ($dibuat && $tgl < $dibuat) {
                        continue;
                    }
                    $wajib++;
                    $isi += $sudah->has($item->id . '|' . $tgl) ? 1 : 0;
                }
            }

            $doneToday = $harian->filter(fn ($i) => $sudah->has($i->id . '|' . $hariIni))->count();

            return [
                'id'          => $s->id,
                'nama'        => $s->nama_checksheet,
                'line'        => $s->line?->nama_line,
                'divisi'      => $s->divisi?->nama_divisi,
                'item_harian' => $harian->count(),
                'hari_ini'    => $doneToday,
                'hari_diisi'  => $rows->pluck('tgl')->unique()->count(),
                'persen'      => $wajib ? (int) floor($isi / $wajib * 100) : null,
                'abnormal'    => $abnormal->get($s->id, 0),
                'abnormal_total' => $totalAbnormal->get($s->id, 0),
            ];
        })->values()->all();
    }
}