<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Services\LaporanMesinService;
use App\Services\LaporanWeeklyService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MtcLaporanController extends Controller
{
    private function izin(Request $request): void
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'pimpinan'], true), 403);
    }

    /** Dashboard: downtime per zona, pareto per zona, MTTR/MTBF, weekly (+ grafik tahunan), per zona, list problem. */
    public function index(Request $request, LaporanMesinService $service, LaporanWeeklyService $weekly)
    {
        $this->izin($request);

        $sekarang = Carbon::now('Asia/Jakarta');
        $tahun    = min(2100, max(2020, (int) $request->input('tahun', $sekarang->year)));
        $bulan    = min(12, max(1, (int) $request->input('bulan', $sekarang->month)));

        $lantai = (int) $request->input('lantai', 1);
        $lantai = isset(LaporanWeeklyService::lantaiList()[$lantai]) ? $lantai : 1;

        // Filter zona sudah tidak dipakai: semua zona selalu tampil.
        $laporan = $service->laporanBulanan($tahun, $bulan);

        // satu kali query setahun, dipakai grafik zona, pareto zona, MTTR/MTBF, dan weekly tahunan
        $rows = $service->ambil(
            Carbon::create($tahun, 1, 1, 0, 0, 0, 'Asia/Jakarta')->utc(),
            Carbon::create($tahun, 12, 31, 23, 59, 59, 'Asia/Jakarta')->utc(),
            true
        );

        $laporan['zonaTahun'] = $service->zonaTahunan($tahun, $rows);
        $laporan['mttrMtbf']  = $weekly->mttrMtbfTahunan($tahun, $rows);

        $peran = $request->user()->role;

        return Inertia::render('Mtc/Laporan/Index', [
            'laporan' => $laporan,
            'filters' => ['tahun' => $tahun, 'bulan' => $bulan, 'lantai' => $lantai],

            // data tab Weekly: semua lantai sekaligus
            'weekly'         => collect(array_keys(LaporanWeeklyService::lantaiList()))
                ->map(fn ($kode) => $weekly->laporan($tahun, $bulan, (int) $kode))
                ->values(),
            'weeklyTahunan'  => $weekly->tahunanSemuaLantai($tahun, $rows),
            'weeklyMingguan' => $weekly->mingguanSemuaLantai($tahun, $bulan),
            'lantaiOptions'  => collect(LaporanWeeklyService::lantaiList())
                ->map(fn ($l, $kode) => ['kode' => $kode, 'label' => $l['label']])->values(),
            'kategori'       => collect(LaporanWeeklyService::KATEGORI)
                ->map(fn ($label, $kode) => ['kode' => $kode, 'label' => $label])->values(),
            'peran'          => $peran,
            'bisaEdit'       => $peran === 'admin',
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