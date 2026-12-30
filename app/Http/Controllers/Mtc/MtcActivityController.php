<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Models\RrfAnalysis;
use App\Services\LaporanMesinService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MtcActivityController extends Controller
{
    /** Daftar activity perbaikan satu tahun. Filter zona/bulan dilakukan di halaman. */
    public function index(Request $request, LaporanMesinService $service)
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'pimpinan'], true), 403);

        $tahun = min(2100, max(2020, (int) $request->input('tahun', Carbon::now('Asia/Jakarta')->year)));

        // Sekali ambil RRF setahun: tanpa sparepart, tanpa hitungan pareto/target/grafik.
        // Zona, divisi, dan menit tetap dihitung service, jadi sama dengan halaman Laporan.
        $rrf = $service->ambil(
            Carbon::create($tahun, 1, 1, 0, 0, 0, 'Asia/Jakarta')->utc(),
            Carbon::create($tahun, 12, 31, 23, 59, 59, 'Asia/Jakarta')->utc(),
            true,   // tanpa sparepart
            true    // dengan foto
        );

        $analisa = RrfAnalysis::whereIn('rrf_id', $rrf->pluck('rrf_id'))
            ->get(['rrf_id', 'root_cause', 'cm_what', 'cm_how', 'pic_followup', 'hasil'])
            ->keyBy('rrf_id');

        $baris = $rrf->map(function (array $b) use ($analisa) {
            $a = $analisa->get($b['rrf_id']);

            return [
                'rrf_id'         => $b['rrf_id'],
                'rrf_no'         => $b['rrf_no'],
                'bulan'          => (int) substr($b['tanggal'], 5, 2),
                'tanggal'        => $b['tanggal_tampil'],
                'zona'           => $b['zona'] ?? '-',
                'divisi'         => $b['divisi'],
                'line'           => $b['lokasi'] ?: $b['line'],
                'problem'        => $b['problem'],
                'menit'          => $b['menit'],
                'cause'          => $a?->root_cause ?: $b['cause'],
                'countermeasure' => $a?->cm_how ?: ($a?->cm_what ?: $b['counter_measure']),
                'pic'            => $a?->pic_followup ?: $b['pic'],
                'hasil'          => $a?->hasil,
                'ada_analisa'    => $a !== null,
                'photos'         => $b['photos'],
            ];
        })->values();

        return Inertia::render('Mtc/Laporan/Activity', [
            'tahun' => $tahun,
            'baris' => $baris,
        ]);
    }
}