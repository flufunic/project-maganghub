<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Models\MtcDowntimeTarget;
use App\Services\LaporanMesinService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MtcTargetController extends Controller
{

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