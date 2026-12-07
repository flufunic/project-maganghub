<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Models\MtcDowntimeTarget;
use App\Services\LaporanMesinService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class MtcTargetController extends Controller
{
    /** Admin dan Pimpinan: lihat target per bulan. */
    public function index(Request $request)
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'pimpinan'], true), 403);

        $sekarang = Carbon::now('Asia/Jakarta');
        $tahun    = min(2100, max(2020, (int) $request->input('tahun', $sekarang->year)));
        $bulan    = min(12, max(1, (int) $request->input('bulan', $sekarang->month)));

        $ada = MtcDowntimeTarget::where('tahun', $tahun)->where('bulan', $bulan)->get()->keyBy('zona');

        $baris = collect(LaporanMesinService::zonaDivisi())
            ->map(fn ($divisi, $zona) => [
                'zona'         => (string) $zona,
                'divisi'       => $divisi,
                'target_awal'  => $ada->get((string) $zona)?->target_awal,
                'target_akhir' => $ada->get((string) $zona)?->target_akhir,
            ])
            ->values();

        return Inertia::render('Mtc/Laporan/Target', [
            'filters'   => ['tahun' => $tahun, 'bulan' => $bulan],
            'baris'     => $baris,
            'hariBulan' => Carbon::create($tahun, $bulan, 1)->daysInMonth,
            'bisaEdit'  => $request->user()->role === 'admin',
        ]);
    }

    /** Admin: simpan target 4 zona sekaligus untuk satu bulan. */
    public function simpan(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $data = $request->validate([
            'tahun'                => ['required', 'integer', 'between:2020,2100'],
            'bulan'                => ['required', 'integer', 'between:1,12'],
            'target'               => ['required', 'array'],
            'target.*.zona'        => ['required', Rule::in(array_keys(LaporanMesinService::zonaDivisi()))],
            'target.*.target_awal'  => ['nullable', 'integer', 'min:0', 'max:100000'],
            'target.*.target_akhir' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], [
            'target.*.target_awal.integer'  => 'Target harus berupa angka bulat (menit).',
            'target.*.target_akhir.integer' => 'Target harus berupa angka bulat (menit).',
        ]);

        foreach ($data['target'] as $t) {
            $kunci = ['tahun' => $data['tahun'], 'bulan' => $data['bulan'], 'zona' => (string) $t['zona']];
            $awal  = $t['target_awal'] ?? null;
            $akhir = $t['target_akhir'] ?? null;

            // Dua-duanya kosong = target zona itu dihapus.
            if ($awal === null && $akhir === null) {
                MtcDowntimeTarget::where($kunci)->delete();
                continue;
            }

            // Kalau hanya satu yang diisi, target dianggap tetap sama setiap hari.
            MtcDowntimeTarget::updateOrCreate($kunci, [
                'target_awal'  => $awal ?? $akhir,
                'target_akhir' => $akhir ?? $awal,
            ]);
        }

        return back()->with('success', 'Target repair berhasil disimpan.');
    }
}