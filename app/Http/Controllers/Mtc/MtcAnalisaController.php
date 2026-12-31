<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Models\Rrf;
use App\Models\RrfAnalysis;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class MtcAnalisaController extends Controller
{
    private const FIELD = [
        'jenis_problem', 'faktor', 'kategori_4m', 'temporary_action', 'cek_4m',
        'why_1', 'why_2', 'why_3', 'why_4', 'why_5', 'root_cause',
        'cm_what', 'cm_why', 'cm_where', 'cm_when', 'cm_who', 'cm_how',
        'pic_followup', 'target_selesai', 'evaluasi', 'hasil',
        'part_name', 'part_no', 'preventive_text', 'berulang_text',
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

        foreach (RrfAnalysis::LAMPIRAN as $k) {
            $isi[$k] = $analisa?->lampiran($k) ?? [];
        }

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

    /** Admin: simpan analisa beserta gambar, lalu buka report. */
    public function simpan(Request $request, Rrf $rrf)
    {
        $user = $request->user();

        abort_unless($user?->role === 'admin', 403);
        abort_unless($rrf->status === 'terverifikasi', 404);

        $m4    = ['man', 'machine', 'material', 'method', 'environment'];
        $rules = [
            'jenis_problem'     => ['nullable', Rule::in(['baru', 'berulang'])],
            'faktor'            => ['nullable', Rule::in(['internal', 'eksternal'])],
            'kategori_4m'       => ['nullable', Rule::in($m4)],
            'temporary_action'  => ['nullable', 'string', 'max:2000'],
            'cek_4m'            => ['nullable', 'array', 'max:20'],
            'cek_4m.*.kategori' => ['nullable', Rule::in($m4)],
            'cek_4m.*.potensi'  => ['nullable', 'string', 'max:255'],
            'cek_4m.*.std'      => ['nullable', 'string', 'max:255'],
            'cek_4m.*.act'      => ['nullable', 'string', 'max:255'],
            'cek_4m.*.hasil'    => ['nullable', Rule::in(['O', 'X'])],
            'root_cause'        => ['nullable', 'string', 'max:2000'],
            'pic_followup'      => ['nullable', 'string', 'max:255'],
            'target_selesai'    => ['nullable', 'date'],
            'evaluasi'          => ['nullable', 'string', 'max:2000'],
            'hasil'             => ['nullable', Rule::in(['efektif', 'belum_efektif'])],
            'part_name'         => ['nullable', 'string', 'max:255'],
            'part_no'           => ['nullable', 'string', 'max:255'],
            'preventive_text'   => ['nullable', 'string', 'max:2000'],
            'berulang_text'     => ['nullable', 'string', 'max:2000'],
            'corrective_text'   => ['nullable', 'string', 'max:2000'],
        ];

        foreach (['why_1', 'why_2', 'why_3', 'why_4', 'why_5', 'cm_what', 'cm_why', 'cm_where', 'cm_when', 'cm_who', 'cm_how'] as $k) {
            $rules[$k] = ['nullable', 'string', 'max:1000'];
        }

        foreach (RrfAnalysis::LAMPIRAN as $k) {
            $rules[$k]           = ['nullable', 'array', 'max:5'];
            $rules["{$k}.*.path"] = ['nullable', 'string'];
            $rules["{$k}.*.ket"]  = ['nullable', 'string', 'max:500'];
            $rules["{$k}.*.file"] = ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:4096'];
        }

        $data = $request->validate($rules);

        // Baris 4M tanpa "potensi problem" dibuang.
        $data['cek_4m'] = collect($data['cek_4m'] ?? [])
            ->filter(fn ($r) => filled($r['potensi'] ?? null))
            ->values()
            ->all();

        $analisa = RrfAnalysis::firstOrNew(['rrf_id' => $rrf->id]);

        if (!$analisa->exists) {
            $analisa->created_by = $user->id;
        }

        $buang = [];
        $semua = $request->all();

        foreach (RrfAnalysis::LAMPIRAN as $k) {
            $lama = collect($analisa->{$k})->pluck('path')->all();
            $baru = [];

            foreach ($semua[$k] ?? [] as $f) {
                if (isset($f['file'])) {
                    $path = $f['file']->store("rrf-analisa/{$rrf->id}", 'public');
                } elseif (in_array($f['path'] ?? null, $lama, true)) {
                    $path = $f['path'];   // hanya path milik analisa ini yang diterima
                } else {
                    continue;
                }

                $baru[] = ['path' => $path, 'ket' => $f['ket'] ?? null];
            }

            $buang    = array_merge($buang, array_diff($lama, array_column($baru, 'path')));
            $data[$k] = $baru;
        }

        $analisa->fill($data);
        $analisa->updated_by = $user->id;
        $analisa->save();

        Storage::disk('public')->delete($buang);

        return redirect('/mtc/laporan/analisa/' . $rrf->id . '/report')
            ->with('success', 'Analisa berhasil disimpan.');
    }

    /** Admin: hapus analisa satu RRF (form kembali kosong). */
    public function hapus(Request $request, Rrf $rrf)
    {
        abort_unless($request->user()?->setaraAdmin(), 403);
        abort_unless($rrf->status === 'terverifikasi', 404);

        RrfAnalysis::where('rrf_id', $rrf->id)->delete();
        Storage::disk('public')->deleteDirectory("rrf-analisa/{$rrf->id}");

        return redirect('/mtc/laporan/analisa/' . $rrf->id)
            ->with('success', 'Analisa berhasil dihapus.');
    }

}
