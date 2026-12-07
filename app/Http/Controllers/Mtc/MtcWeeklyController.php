<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Models\MtcWeeklyNote;
use App\Models\MtcWeeklySetting;
use App\Models\Rrf;
use App\Models\RrfKlasifikasi;
use App\Services\LaporanWeeklyService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class MtcWeeklyController extends Controller
{
    /** Kunci teks manual per minggu (lihat sheet "Laporan" di Excel). */
    private const TEKS_MINGGU = [
        'preventive', 'komentar_mesin', 'komentar_waktu', 'kendala_mttr',
        'penanganan', 'introspeksi', 'ket_sparepart',
    ];

    private function peran(Request $request): string
    {
        $role = $request->user()?->role;

        abort_unless(in_array($role, ['admin', 'pimpinan'], true), 403);

        return $role;
    }

    /** Lantai yang dipilih (1 atau 2). */
    private function lantai(Request $request): int
    {
        $l = (int) $request->input('lantai', 1);

        return isset(LaporanWeeklyService::lantaiList()[$l]) ? $l : 1;
    }

    private function adminSaja(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403);
    }

    /** Halaman Weekly Report (Resume + Laporan + Klasifikasi + Pengaturan). */
    public function index(Request $request, LaporanWeeklyService $service)
    {
        $peran = $this->peran($request);

        $sekarang = Carbon::now('Asia/Jakarta');
        $tahun    = min(2100, max(2020, (int) $request->input('tahun', $sekarang->year)));
        $bulan    = min(12, max(1, (int) $request->input('bulan', $sekarang->month)));
        $lantai   = $this->lantai($request);

        return Inertia::render('Mtc/Laporan/Weekly', [
            'laporan'  => $service->laporan($tahun, $bulan, $lantai),
            'filters'  => ['tahun' => $tahun, 'bulan' => $bulan, 'lantai' => $lantai],
            'lantaiOptions' => collect(LaporanWeeklyService::lantaiList())
                ->map(fn ($l, $kode) => ['kode' => $kode, 'label' => $l['label']])
                ->values(),
            'peran'    => $peran,
            'bisaEdit' => $peran === 'admin',
            'kategori' => collect(LaporanWeeklyService::KATEGORI)
                ->map(fn ($label, $kode) => ['kode' => $kode, 'label' => $label])
                ->values(),
        ]);
    }

    /** Admin: jumlah mesin, waktu normal, target, hari libur satu bulan. */
    public function simpanSetting(Request $request)
    {
        $this->adminSaja($request);

        $data = $request->validate([
            'tahun'            => ['required', 'integer', 'between:2020,2100'],
            'bulan'            => ['required', 'integer', 'between:1,12'],
            'lantai'           => ['required', 'integer', 'between:1,2'],
            'plant'            => ['required', 'string', 'max:100'],
            'jumlah_mesin'     => ['required', 'integer', 'between:1,5000'],
            'waktu_normal'     => ['required', 'integer', 'between:1,1440'],
            'target_eff_mesin' => ['required', 'numeric', 'between:0,100'],
            'target_eff_waktu' => ['required', 'numeric', 'between:0,100'],
            'target_mttr'      => ['required', 'numeric', 'min:0', 'max:100000'],
            'hari_libur'       => ['nullable', 'array', 'max:31'],
            'hari_libur.*'     => ['integer', 'between:1,31'],
        ]);

        MtcWeeklySetting::updateOrCreate(
            ['tahun' => $data['tahun'], 'bulan' => $data['bulan'], 'lantai' => $data['lantai']],
            array_merge(Arr::except($data, ['tahun', 'bulan', 'lantai']), [
                'hari_libur' => array_values(array_unique(array_map('intval', $data['hari_libur'] ?? []))),
            ])
        );

        return back()->with('success', 'Pengaturan weekly report disimpan.');
    }

    /**
     * Catatan manual. minggu 1-5 = kartu per minggu, minggu 0 = catatan bulanan.
     * Pimpinan hanya boleh mengisi "Advice Pimpinan" (minggu 0, kunci advice).
     */
    public function simpanCatatan(Request $request)
    {
        $peran = $this->peran($request);

        $v = $request->validate([
            'tahun'         => ['required', 'integer', 'between:2020,2100'],
            'bulan'         => ['required', 'integer', 'between:1,12'],
            'lantai'        => ['required', 'integer', 'between:1,2'],
            'minggu'        => ['required', 'integer', 'between:0,5'],
            'cost_overtime' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'data'          => ['nullable', 'array'],

            'data.preventive'      => ['nullable', 'string', 'max:500'],
            'data.komentar_mesin'  => ['nullable', 'string', 'max:2000'],
            'data.komentar_waktu'  => ['nullable', 'string', 'max:2000'],
            'data.kendala_mttr'    => ['nullable', 'string', 'max:2000'],
            'data.penanganan'      => ['nullable', 'string', 'max:2000'],
            'data.introspeksi'     => ['nullable', 'string', 'max:2000'],
            'data.ket_sparepart'   => ['nullable', 'string', 'max:2000'],

            'data.advice'          => ['nullable', 'string', 'max:3000'],
            'data.follow_up'       => ['nullable', 'string', 'max:3000'],
            'data.hasil_pengamatan'   => ['nullable', 'array', 'max:10'],
            'data.hasil_pengamatan.*' => ['nullable', 'string', 'max:500'],

            'data.activity_plan'                => ['nullable', 'array', 'max:15'],
            'data.activity_plan.*.background'   => ['nullable', 'string', 'max:500'],
            'data.activity_plan.*.activity'     => ['nullable', 'string', 'max:500'],
            'data.activity_plan.*.target'       => ['nullable', 'string', 'max:255'],
            'data.activity_plan.*.pic'          => ['nullable', 'string', 'max:255'],
            'data.activity_plan.*.keterangan'   => ['nullable', 'string', 'max:500'],
            'data.activity_plan.*.w'            => ['nullable', 'array', 'max:5'],
            'data.activity_plan.*.w.*'          => ['boolean'],
        ]);

        $minggu = (int) $v['minggu'];
        $data   = $v['data'] ?? [];
        $cost   = $v['cost_overtime'] ?? null;

        if ($peran === 'pimpinan') {
            abort_unless($minggu === 0, 403);

            $data = Arr::only($data, ['advice']);
            $cost = null;
        }

        $note = MtcWeeklyNote::firstOrNew([
            'tahun'  => $v['tahun'],
            'bulan'  => $v['bulan'],
            'lantai' => $v['lantai'],
            'minggu' => $minggu,
        ]);

        // Gabung dengan isi lama supaya kunci yang tidak dikirim tidak hilang.
        $note->data = array_merge($note->data ?? [], $data);

        if ($cost !== null) {
            $note->cost_overtime = $cost;
        }

        $note->save();

        return back()->with('success', $minggu === 0 ? 'Catatan bulanan disimpan.' : "Catatan minggu {$minggu} disimpan.");
    }

    /** Admin: pilih penyebab kerusakan (baris "Spesifikasi Problem") untuk satu RRF. */
    public function simpanKlasifikasi(Request $request, Rrf $rrf)
    {
        $this->adminSaja($request);
        abort_unless($rrf->status === 'terverifikasi', 404);

        $v = $request->validate([
            'kategori' => ['nullable', Rule::in(array_keys(LaporanWeeklyService::KATEGORI))],
        ]);

        if (empty($v['kategori'])) {
            RrfKlasifikasi::where('rrf_id', $rrf->id)->delete();
        } else {
            RrfKlasifikasi::updateOrCreate(['rrf_id' => $rrf->id], ['kategori' => $v['kategori']]);
        }

        return back();
    }
}