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

        $ada     = MtcDowntimeTarget::where('tahun', $tahun)->where('bulan', $bulan)->get()->keyBy('zona');
        $default = (int) config('mtc.target_default_hari', 10);

        // Zona 1, 2, 3, 4, 5 (3 dan 4 terpisah). Belum ada target tersimpan -> tampil default.
        $baris = collect(LaporanMesinService::zonaTarget())
            ->map(function ($label, $zona) use ($ada, $default) {
                $zona = (string) $zona;
                $row  = $ada->get($zona);

                return [
                    'zona'         => $zona,
                    // Target.jsx sudah menulis "Zona {zona} - {divisi}", jadi ambil nama divisinya saja
                    'divisi'       => explode(' - ', $label, 2)[1] ?? $label,
                    'target_awal'  => $row ? $row->target_awal : $default,
                    'target_akhir' => $row ? $row->target_akhir : $default,
                ];
            })
            ->values();

        return Inertia::render('Mtc/Laporan/Target', [
            'filters'   => ['tahun' => $tahun, 'bulan' => $bulan],
            'baris'     => $baris,
            'hariBulan' => Carbon::create($tahun, $bulan, 1)->daysInMonth,
            'bisaEdit'  => $request->user()->role === 'admin',
        ]);
    }

    /** Admin: simpan target semua zona sekaligus untuk satu bulan. */
    public function simpan(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $data = $request->validate([
            'tahun'                 => ['required', 'integer', 'between:2020,2100'],
            'bulan'                 => ['required', 'integer', 'between:1,12'],
            'target'                => ['required', 'array'],
            'target.*.zona'         => ['required', Rule::in(array_map('strval', array_keys(LaporanMesinService::zonaTarget())))],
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

            // Dua-duanya kosong = target zona itu dihapus (grafik kembali memakai default).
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