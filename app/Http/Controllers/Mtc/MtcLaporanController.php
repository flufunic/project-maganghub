<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Services\LaporanMesinService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MtcLaporanController extends Controller
{
    private function izin(Request $request): void
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'pimpinan'], true), 403);
    }

    /** Dashboard pareto, daily per line, mingguan, activity perbaikan, sparepart. */
    public function index(Request $request, LaporanMesinService $service)
    {
        $this->izin($request);

        $sekarang = Carbon::now('Asia/Jakarta');
        $tahun    = min(2100, max(2020, (int) $request->input('tahun', $sekarang->year)));
        $bulan    = min(12, max(1, (int) $request->input('bulan', $sekarang->month)));

        $zona = $request->filled('zona') ? LaporanMesinService::normalZona($request->input('zona')) : null;

        if ($zona !== null && !array_key_exists($zona, LaporanMesinService::zonaDivisi())) {
            $zona = null;
        }

        return Inertia::render('Mtc/Laporan/Index', [
            'laporan' => $service->laporanBulanan($tahun, $bulan, $zona),
            'filters' => ['tahun' => $tahun, 'bulan' => $bulan, 'zona' => $zona ?? ''],
            'zonaOptions' => collect(LaporanMesinService::zonaDivisi())
                ->map(fn ($nama, $kode) => ['kode' => (string) $kode, 'label' => "Zona {$kode} - {$nama}"])
                ->values(),
        ]);
    }

    /** History mesin: daftar mesin + riwayat perbaikan satu mesin. */
    public function history(Request $request, LaporanMesinService $service)
    {
        $this->izin($request);

        $cari  = trim((string) $request->query('cari', ''));
        $mesin = $request->query('mesin');

        return Inertia::render('Mtc/Laporan/History', [
            'mesinList' => $service->daftarMesin($cari),
            'terpilih'  => $mesin ? $service->riwayat((string) $mesin) : null,
            'filters'   => ['cari' => $cari, 'mesin' => $mesin],
        ]);
    }
}