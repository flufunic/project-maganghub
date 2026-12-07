<?php

namespace Database\Seeders;

use App\Models\MtcDowntimeHistory;
use Illuminate\Database\Seeder;

/** Data dari Excel DOWN_TIME_MESIN_SC2.xlsx (sheet "Down Time Mesin SC2"). */
class MtcDowntimeHistorySeeder extends Seeder
{
    public function run(): void
    {
        // 2025: total per bulan (belum ada pecahan zona). Target 1225 / bulan.
        foreach ([1015, 1145, 610, 715, 1055, 595, 625, 238, 184, 281, 239, 441] as $i => $menit) {
            $this->simpan(2025, $i + 1, 'ALL', $menit, 1225);
        }

        // 2026 per zona (Jan - Okt). Target zona 307 / bulan.
        $zona2026 = [
            '1'     => [20, 0, 5, 5, 8, 20, 25, 15, 15, 60],
            '2'     => [25, 60, 70, 30, 5, 73, 45, 45, 171, 5],
            '3 & 4' => [215, 175, 154, 195, 157, 159, 225, 198, 223, 202],
            '5'     => [0, 60, 0, 0, 0, 0, 0, 0, 0, 0],
        ];

        foreach ($zona2026 as $zona => $nilai) {
            foreach (range(1, 12) as $b) {
                $this->simpan(2026, $b, (string) $zona, $nilai[$b - 1] ?? 0, 307);
            }
        }

        // Target total 2026 = 900 menit / bulan
        foreach (range(1, 12) as $b) {
            $this->simpan(2026, $b, 'ALL_TARGET', 0, 900);
        }
    }

    private function simpan(int $tahun, int $bulan, string $zona, int $menit, ?int $target): void
    {
        MtcDowntimeHistory::updateOrCreate(
            ['tahun' => $tahun, 'bulan' => $bulan, 'zona' => $zona],
            ['menit' => $menit, 'target' => $target]
        );
    }
}