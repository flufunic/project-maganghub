<?php

namespace App\Services;

use App\Http\Controllers\PreventifMesinController;
use App\Models\CheckSheetAbnormality;
use App\Models\CheckSheetNotification;
use App\Models\CheckSheetPengiriman;
use App\Models\PreventifChecksheet;
use App\Models\PreventifLaporanMingguan;
use App\Models\PreventifMesin;
use App\Models\RrfNotification;
use App\Models\User;
use Carbon\Carbon;

class SidebarNotificationService
{
    /**
     * Hitung jumlah notifikasi per key menu di Sidebar untuk user tertentu.
     *
     * @return array{counts: array<string, int>, total: int}
     */
    public function forUser(?User $user): array
    {
        if (! $user) {
            return [
                'counts' => [],
                'total'  => 0,
            ];
        }

        $role = $user->role;
        $counts = [];

        // 1. RRF (Admin & Pimpinan)
        $rrfCount = RrfNotification::where('user_id', $user->id)
            ->whereNull('dibaca_pada')
            ->count();
        if ($rrfCount > 0) {
            $counts['rrf'] = $rrfCount;
        }

        // 2. Menu khusus Pimpinan
        if ($role === 'pimpinan') {
            $approvalCount = PreventifLaporanMingguan::whereIn('status', ['menunggu', 'diperiksa'])
                ->count();
            if ($approvalCount > 0) {
                $counts['preventif-approval'] = $approvalCount;
            }

            $csMingguanCount = CheckSheetNotification::where('user_id', $user->id)
                ->whereNull('dibaca_pada')
                ->whereHas('pengiriman')
                ->count();
            if ($csMingguanCount > 0) {
                $counts['checksheet-mingguan'] = $csMingguanCount;
            }
        }

        // 3. Menu khusus Admin
        if ($role === 'admin' || $role !== 'pimpinan') {
            // Report Mingguan yang ditolak & perlu revisi admin
            $laporanDitolak = PreventifLaporanMingguan::where('status', 'ditolak')->count();
            if ($laporanDitolak > 0) {
                $counts['laporan-mingguan'] = $laporanDitolak;
            }

            // Check Sheet Prediktif yang ditolak pimpinan (7 hari terakhir)
            $csDitolak = CheckSheetPengiriman::whereNotNull('divisi_id')
                ->where('status', 'ditolak')
                ->where('updated_at', '>=', now()->subDays(7))
                ->count();
            if ($csDitolak > 0) {
                $counts['check-sheets'] = $csDitolak;
            }
        }

        // 4. Abnormality terbuka untuk Checksheet Preventif & Preventif Mesin
        $abnormalitasTerbuka = CheckSheetAbnormality::query()
            ->belumSelesai()
            ->with('preventifMesins:no')
            ->get();

        $terbukaPerItem = $abnormalitasTerbuka
            ->flatMap(fn ($a) => $a->preventifMesins->pluck('no'))
            ->countBy();

        $csPreventifCount = PreventifChecksheet::whereNotNull('preventif_mesin_id')
            ->pluck('preventif_mesin_id')
            ->sum(fn ($pmId) => (int) $terbukaPerItem->get($pmId, 0));

        if ($csPreventifCount > 0) {
            $counts['checksheet-preventif'] = $csPreventifCount;
        }

        // 5. Preventif Mesin (H-1, terlambat, dan abnormality terkait item preventif)
        $preventifMesinCount = $this->hitungNotifPreventifMesin($terbukaPerItem);
        if ($preventifMesinCount > 0) {
            $counts['preventif-mesin'] = $preventifMesinCount;
        }

        // Total untuk badge hamburger (hindari double counting parent+child)
        // Buang notif dari menu yang tidak dicentang (null = semua menu)
        $akses = $user->menu_akses;

        if ($akses !== null) {
            $peta = [
                'preventif-approval' => ['approval'],
                'check-sheets'       => ['check-sheet'],
                'rrf'                => ['rrf', 'rrf-approval'],
            ];

            $counts = array_filter(
                $counts,
                fn ($key) => (bool) array_intersect($peta[$key] ?? [$key], $akses),
                ARRAY_FILTER_USE_KEY
            );
        }

        $total = array_sum($counts);

        return [
            'counts' => $counts,
            'total'  => $total,
        ];
    }

    private function hitungNotifPreventifMesin($terbukaPerItem): int
    {
        $hariIni = Carbon::today();
        $tanggalKemarin = $hariIni->copy()->subDay();
        $tanggalBesok = $hariIni->copy()->addDay();

        $kemarinStr = $tanggalKemarin->format('Y-m-d');
        $besokStr = $tanggalBesok->format('Y-m-d');

        $semuaPreventif = PreventifMesin::where('is_hidden', false)
            ->with([
                'checklists' => fn ($q) => $q->whereDate('tanggal', $kemarinStr),
                'planOverrides',
            ])
            ->get();

        /** @var PreventifMesinController $controller */
        $controller = app(PreventifMesinController::class);

        $jumlah = 0;

        foreach ($semuaPreventif as $preventif) {
            $planKemarin = $controller->getTanggalPlanEfektif(
                $preventif,
                $tanggalKemarin->year,
                $tanggalKemarin->month
            );

            $planBesok = $controller->getTanggalPlanEfektif(
                $preventif,
                $tanggalBesok->year,
                $tanggalBesok->month
            );

            if (in_array($besokStr, $planBesok, true)) {
                $jumlah++;
            }

            if (in_array($kemarinStr, $planKemarin, true)) {
                $sudahDilakukan = $preventif->checklists->contains(function ($checklist) use ($tanggalKemarin) {
                    return Carbon::parse($checklist->tanggal)->isSameDay($tanggalKemarin)
                        && (bool) $checklist->status === true;
                });

                if (! $sudahDilakukan) {
                    $jumlah++;
                }
            }

            $jumlah += (int) $terbukaPerItem->get($preventif->no, 0);
        }

        return $jumlah;
    }
}
