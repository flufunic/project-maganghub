<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Models\Rrf;
use App\Models\RrfAnalysis;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class MtcAnalisaController extends Controller
{
    private const FIELD = [
        'jenis_problem', 'faktor', 'kategori_4m', 'temporary_action', 'cek_4m',
        'why_1', 'why_2', 'why_3', 'why_4', 'why_5', 'root_cause',
        'cm_what', 'cm_why', 'cm_where', 'cm_when', 'cm_who', 'cm_how',
        'pic_followup', 'target_selesai', 'evaluasi', 'hasil',
    ];

    /** Admin dan Pimpinan: lihat / isi analisa satu RRF terverifikasi. */
    public function show(Request $request, Rrf $rrf)
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'pimpinan'], true), 403);
        abort_unless($rrf->status === 'terverifikasi', 404);

        $rrf->load(['mtcRepair', 'photos']);

        $repair   = $rrf->mtcRepair;
        $mulaiRaw = $repair?->getRawOriginal('req_start_at');
        $mulai    = $mulaiRaw ? Carbon::parse($mulaiRaw, 'UTC')->setTimezone('Asia/Jakarta') : null;

        // Berapa kali problem yang sama terjadi di mesin yang sama dalam 90 hari sebelumnya.
        $pernah = 0;

        if ($repair && $mulaiRaw) {
            $batasBawah = Carbon::parse($mulaiRaw, 'UTC')->subDays(90)->format('Y-m-d H:i:s');

            $pernah = Rrf::query()
                ->where('id', '!=', $rrf->id)
                ->where('status', 'terverifikasi')
                ->whereHas('mtcRepair', function ($q) use ($repair, $mulaiRaw, $batasBawah) {
                    $q->where('problem', $repair->problem)
                        ->whereBetween('req_start_at', [$batasBawah, $mulaiRaw]);

                    if ($repair->machine_no) {
                        $q->where('machine_no', $repair->machine_no);
                    } else {
                        $q->where('location', $repair->location);
                    }
                })
                ->count();
        }

        $analisa = RrfAnalysis::where('rrf_id', $rrf->id)->first();

        $isi = $analisa ? $analisa->only(self::FIELD) : array_fill_keys(self::FIELD, null);
        $isi['target_selesai'] = $analisa?->target_selesai?->format('Y-m-d');

        return Inertia::render('Mtc/Laporan/Analisa', [
            'rrf' => [
                'id'              => $rrf->id,
                'rrf_no'          => $rrf->rrf_no,
                'tanggal'         => $mulai?->format('d/m/Y'),
                'bulan'           => $mulai ? mb_strtoupper($mulai->copy()->locale('id')->translatedFormat('F Y')) : null,
                'minggu'          => $mulai ? (int) ceil($mulai->day / 7) : null,
                'mesin'           => $repair?->machine,
                'mesin_no'        => $repair?->machine_no,
                'lokasi'          => $repair?->location,
                'problem'         => $repair?->problem,
                'menit'           => $rrf->downtime_detik !== null ? intdiv((int) $rrf->downtime_detik, 60) : null,
                'cause'           => $rrf->cause,
                'counter_measure' => $rrf->counter_measure,
                'pic'             => $rrf->pic_nama,
                'photos'          => $rrf->photos->map(fn ($p) => [
                    'tipe' => $p->tipe,
                    'url'  => '/storage/' . ltrim($p->file_path, '/'),
                ])->values(),
            ],
            'analisa'  => $isi,
            'ada'      => $analisa !== null,
            'pernah'   => $pernah,
            'bisaEdit' => $request->user()->role === 'admin',
        ]);
    }

    /** Admin: simpan analisa, lalu kembali ke Laporan tab Activity. */
    public function simpan(Request $request, Rrf $rrf)
    {
        $user = $request->user();

        abort_unless($user?->role === 'admin', 403);
        abort_unless($rrf->status === 'terverifikasi', 404);

        $data = $request->validate([
            'jenis_problem'     => ['nullable', Rule::in(['baru', 'berulang'])],
            'faktor'            => ['nullable', Rule::in(['internal', 'eksternal'])],
            'kategori_4m'       => ['nullable', Rule::in(['man', 'machine', 'material', 'method', 'environment'])],
            'temporary_action'  => ['nullable', 'string', 'max:2000'],
            'cek_4m'            => ['nullable', 'array', 'max:20'],
            'cek_4m.*.kategori' => ['nullable', Rule::in(['man', 'machine', 'material', 'method', 'environment'])],
            'cek_4m.*.potensi'  => ['nullable', 'string', 'max:255'],
            'cek_4m.*.std'      => ['nullable', 'string', 'max:255'],
            'cek_4m.*.act'      => ['nullable', 'string', 'max:255'],
            'cek_4m.*.hasil'    => ['nullable', Rule::in(['O', 'X'])],
            'why_1'             => ['nullable', 'string', 'max:1000'],
            'why_2'             => ['nullable', 'string', 'max:1000'],
            'why_3'             => ['nullable', 'string', 'max:1000'],
            'why_4'             => ['nullable', 'string', 'max:1000'],
            'why_5'             => ['nullable', 'string', 'max:1000'],
            'root_cause'        => ['nullable', 'string', 'max:2000'],
            'cm_what'           => ['nullable', 'string', 'max:1000'],
            'cm_why'            => ['nullable', 'string', 'max:1000'],
            'cm_where'          => ['nullable', 'string', 'max:1000'],
            'cm_when'           => ['nullable', 'string', 'max:1000'],
            'cm_who'            => ['nullable', 'string', 'max:1000'],
            'cm_how'            => ['nullable', 'string', 'max:1000'],
            'pic_followup'      => ['nullable', 'string', 'max:255'],
            'target_selesai'    => ['nullable', 'date'],
            'evaluasi'          => ['nullable', 'string', 'max:2000'],
            'hasil'             => ['nullable', Rule::in(['efektif', 'belum_efektif'])],
        ]);

        // Baris 4M tanpa "potensi problem" dibuang.
        $data['cek_4m'] = collect($data['cek_4m'] ?? [])
            ->filter(fn ($r) => filled($r['potensi'] ?? null))
            ->values()
            ->all();

        $analisa = RrfAnalysis::firstOrNew(['rrf_id' => $rrf->id]);

        if (!$analisa->exists) {
            $analisa->created_by = $user->id;
        }

        $analisa->fill($data);
        $analisa->updated_by = $user->id;
        $analisa->save();

        // Kembali ke Laporan, tab Activity, di periode tempat RRF ini berada (WIB).
        $mulaiRaw = $rrf->mtcRepair?->getRawOriginal('req_start_at');
        $mulai    = $mulaiRaw
            ? Carbon::parse($mulaiRaw, 'UTC')->setTimezone('Asia/Jakarta')
            : now('Asia/Jakarta');

        return redirect()
            ->route('mtc.laporan.index', [
                'tab'   => 'activity',
                'bulan' => $mulai->month,
                'tahun' => $mulai->year,
            ])
            ->with('success', 'Analisa berhasil disimpan.');
    }

    /** Admin: hapus analisa satu RRF (form kembali kosong). */
    public function hapus(Request $request, Rrf $rrf)
    {
        abort_unless($request->user()?->role === 'admin', 403);
        abort_unless($rrf->status === 'terverifikasi', 404);

        RrfAnalysis::where('rrf_id', $rrf->id)->delete();

        return redirect('/mtc/laporan/analisa/' . $rrf->id)
            ->with('success', 'Analisa berhasil dihapus.');
    }
}