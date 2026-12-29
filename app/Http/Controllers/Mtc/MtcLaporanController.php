<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Services\LaporanMesinService;
use App\Services\LaporanWeeklyService;
use App\Models\MtcDowntimeTarget;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;


class MtcLaporanController extends Controller
{
    private function izin(Request $request): void
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'pimpinan'], true), 403);
    }

    /**
     * Prop yang TIDAK dihitung saat halaman pertama dibuka, hanya saat diminta lewat
     * router.reload({ only: [...] }). Otomatis cocok untuk Inertia v1 (lazy) maupun v2 (optional).
     */
    private function lazy(Closure $fn)
    {
        return class_exists(\Inertia\OptionalProp::class)
            ? Inertia::optional($fn)
            : Inertia::lazy($fn);
    }

    /**
     * Dashboard laporan.
     *
     * Dibuka pertama kali (tab Downtime) hanya menghitung: laporan bulan terpilih + downtime tahunan + zona.
     * Tab MTTR, Weekly, dan List problem mode "Setahun" dihitung saat dibuka (lihat useEffect di Index.jsx).
     *
     * Semua prop berat dibungkus closure supaya partial reload tidak ikut menghitung prop lain.
     */
    public function index(Request $request, LaporanWeeklyService $weekly)
    {
        $this->izin($request);

        // PENTING: pakai instance service milik $weekly supaya hasil query (memo) dipakai bersama,
        // bukan query ulang di tiap bagian.
        $service = $weekly->dasar();

        $sekarang = Carbon::now('Asia/Jakarta');
        $tahun    = min(2100, max(2020, (int) $request->input('tahun', $sekarang->year)));
        $bulan    = min(12, max(1, (int) $request->input('bulan', $sekarang->month)));

        $lantai = (int) $request->input('lantai', 1);
        $lantai = isset(LaporanWeeklyService::lantaiList()[$lantai]) ? $lantai : 1;

        $peran = $request->user()->role;

        // laporan weekly semua kelompok zona: dihitung sekali per request, dipakai weekly + mingguan
        $weeklyList  = null;
        $ambilWeekly = function () use (&$weeklyList, $weekly, $tahun, $bulan) {
            return $weeklyList ??= array_map(
                fn ($kode) => $weekly->laporan($tahun, $bulan, (int) $kode),
                array_keys(LaporanWeeklyService::lantaiList())
            );
        };

        return Inertia::render('Mtc/Laporan/Index', [
            'filters' => ['tahun' => $tahun, 'bulan' => $bulan, 'lantai' => $lantai],

            // ---- selalu dimuat (tab Downtime, Pareto, kartu ringkas, Per zona, List problem bulan) ----
            // urutan penting: 'laporan' dulu supaya data multi-tahun dipakai ulang oleh 'zonaTahun'
            'laporan'   => fn () => $service->laporanBulanan($tahun, $bulan, null, null, true),
            'zonaTahun' => fn () => $service->zonaTahunan($tahun, $service->ambilTahun($tahun)),
            'mtbfBulan' => fn () => $weekly->mtbfBulan($tahun, $bulan, $service->ambilBulan($tahun, $bulan)),

            // ---- hanya dimuat saat tabnya dibuka ----
            'mttrMtbf'         => $this->lazy(fn () => $weekly->mttrMtbfTahunan($tahun, $service->ambilTahun($tahun))),
            'weekly'           => $this->lazy(fn () => $ambilWeekly()),
            'weeklyTahunan'    => $this->lazy(fn () => $weekly->tahunanSemuaLantai($tahun, $service->ambilTahun($tahun))),
            'weeklyMingguan'   => $this->lazy(fn () => $weekly->mingguanDariLaporan($ambilWeekly())),
            'listProblemTahun' => $this->lazy(fn () => $service->listProblemTahunan($tahun)),
            'paretoBulanan'    => $this->lazy(fn () => collect(range(1, 12))->map(
                fn ($b) => collect(data_get($service->laporanBulanan($tahun, $b, null, null, true), 'listProblem', []))
                    ->map(fn ($r) => ['zona' => data_get($r, 'zona'), 'problem' => data_get($r, 'problem'), 'menit' => data_get($r, 'menit')])
                    ->values()
            )),
            'targetBaris'      => $this->lazy(function () use ($tahun, $bulan, $service) {
                $ada = MtcDowntimeTarget::where('tahun', $tahun)->where('bulan', $bulan)->get()
                    ->keyBy(fn ($t) => (string) $t->zona);

                return collect(LaporanMesinService::zonaDivisi())->map(fn ($divisi, $zona) => [
                    'zona'         => (string) $zona,
                    'hari_kerja'   => $service->jumlahHariKerja($tahun, $bulan, (string) $zona),
                    'divisi'       => $divisi,
                    'target_awal'  => $ada->get((string) $zona)?->target_awal,
                    'target_akhir' => $ada->get((string) $zona)?->target_akhir,
                    'default'      => (int) config('mtc.target_default_hari', 10),
                ])->values();
            }),

            // ---- murah ----
            'lantaiOptions' => collect(LaporanWeeklyService::lantaiList())
                ->map(fn ($l, $kode) => ['kode' => $kode, 'label' => $weekly->namaGrup((int) $kode)['label']])->values(),
            'kategori'      => collect(LaporanWeeklyService::KATEGORI)
                ->map(fn ($label, $kode) => ['kode' => $kode, 'label' => $label])->values(),
            'peran'         => $peran,
            'bisaEdit'      => in_array($peran, ['admin', 'pimpinan'], true),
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

    public function simpanTargetTotal(Request $request)
    {
        $this->izin($request);

        $isi = $request->validate([
            'tahun'  => 'required|integer|between:2020,2100',
            'target' => 'required|integer|min:1',
        ]);

        $data = json_decode(Storage::get('mtc_target_total.json') ?? '[]', true);
        $data[$isi['tahun']] = (int) $isi['target'];
        Storage::put('mtc_target_total.json', json_encode($data));

        return back();
    }
}