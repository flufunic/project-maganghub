<?php

namespace App\Services;

use Carbon\Carbon;

/** Data downtime setahun untuk dashboard publik, sumbernya sama dengan halaman Laporan. */
class DashboardDowntimeService
{
    public function __construct(private LaporanWeeklyService $weekly)
    {
    }

    public function data(?int $tahun = null): array
    {
        $tahun = min(2100, max(2020, $tahun ?: Carbon::now('Asia/Jakarta')->year));
        $dasar = $this->weekly->dasar();

        // tahunan dulu supaya query RRF dipakai ulang
        $tahunan = $dasar->laporanTahunan($tahun, null, false);
        $rrf     = $dasar->ambilTahun($tahun);

        return [
            'tahun'     => $tahun,
            'tahunList' => $tahunan['tahunList'],
            'zonaTahun' => $dasar->zonaTahunan($tahun, $rrf),
            'mttrMtbf'  => $this->weekly->mttrMtbfTahunan($tahun, $rrf),
            'efisiensi' => $this->weekly->tahunanSemuaLantai($tahun, $rrf),
        ];
    }
}