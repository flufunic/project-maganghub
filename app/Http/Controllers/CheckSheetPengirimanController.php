<?php

namespace App\Http\Controllers;

use App\Models\CheckSheet;
use App\Models\CheckSheetNotification;
use App\Models\CheckSheetPengiriman;
use App\Models\User;
use App\Services\CheckSheetMingguan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CheckSheetPengirimanController extends Controller
{
    public function index(Request $request): Response
    {
        $tahun = max(2020, min(2040, (int) ($request->tahun ?: now()->year)));
        $bulan = max(1, min(12, (int) ($request->bulan ?: now()->month)));

        $awalBulan  = Carbon::create($tahun, $bulan, 1);
        $akhirBulan = $awalBulan->copy()->endOfMonth();
        $seninAwal  = CheckSheetMingguan::senin($awalBulan);

        $daftarSheet = CheckSheetMingguan::checkSheetList();

        // soft delete otomatis menyembunyikan data yang sudah dihapus pimpinan
        $pengirimans = CheckSheetPengiriman::with('pengirim')
            ->whereNotNull('check_sheet_id')
            ->whereBetween('minggu_mulai', [
                $seninAwal->toDateString(),
                $akhirBulan->toDateString(),
            ])
            ->get()
            ->keyBy(fn ($p) => $p->minggu_mulai->format('Y-m-d') . '|' . $p->check_sheet_id . '|' . $p->shift);

        $minggu = [];

        for ($w = $seninAwal->copy(); $w->lte($akhirBulan); $w->addWeek()) {
            $key  = $w->format('Y-m-d');
            $rows = [];

            foreach ($daftarSheet as $cs) {
                foreach ($cs['shifts'] as $shift) {
                    $p = $pengirimans->get($key . '|' . $cs['id'] . '|' . $shift);

                    $rows[] = [
                        'key'              => $cs['id'] . '|' . $shift,
                        'check_sheet_id'   => $cs['id'],
                        'shift'            => $shift,
                        'shift_label'      => CheckSheetMingguan::labelShift($shift),
                        'nama'             => $cs['nama'],
                        'nomor_dokumen'    => $cs['nomor_dokumen'],
                        'divisi_id'        => $cs['divisi_id'],
                        'divisi'           => $cs['divisi'],
                        'line'             => $cs['line'],
                        'status'           => $p?->status,
                        'alasan_penolakan' => $p?->alasan_penolakan,
                        'dikirim_oleh'     => $p?->pengirim?->name,
                        'dikirim_pada'     => $p?->dikirim_pada?->translatedFormat('d F Y'),
                        'boleh_kirim'      => $w->lte(now()) && (! $p || $p->status === 'ditolak'),
                    ];
                }
            }

            $minggu[] = [
                'mulai'   => $key,
                'selesai' => $w->copy()->addDays(6)->format('Y-m-d'),
                'label'   => CheckSheetMingguan::label($w),
                'sheets'  => $rows,
            ];
        }

        return Inertia::render('CheckSheet/Pengiriman', [
            'tahun'  => $tahun,
            'bulan'  => $bulan,
            'minggu' => $minggu,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'minggu_mulai'              => ['required', 'date_format:Y-m-d'],

            // format baru: tiap target = check sheet + shift
            'targets'                   => ['nullable', 'array'],
            'targets.*.check_sheet_id'  => ['required', 'integer', 'exists:check_sheets,id'],
            'targets.*.shift'           => ['nullable', 'string', 'max:20'],

            // format lama (tanpa shift) -> semua shift dikirim
            'check_sheet_ids'           => ['nullable', 'array'],
            'check_sheet_ids.*'         => ['integer', 'exists:check_sheets,id'],
            'check_sheet_id'            => ['nullable', 'integer', 'exists:check_sheets,id'],
            'divisi_id'                 => ['nullable', 'integer', 'exists:check_sheets,divisi_id'],
        ]);

        // id check sheet dari format lama
        $idLama = collect($data['check_sheet_ids'] ?? [])
            ->when(! empty($data['check_sheet_id']), fn ($c) => $c->push((int) $data['check_sheet_id']))
            ->filter()
            ->unique()
            ->values();

        if ($idLama->isEmpty() && empty($data['targets']) && ! empty($data['divisi_id'])) {
            $idLama = CheckSheet::where('divisi_id', $data['divisi_id'])->pluck('id');
        }

        $idSemua = collect($data['targets'] ?? [])->pluck('check_sheet_id')
            ->merge($idLama)
            ->unique()
            ->values();

        if ($idSemua->isEmpty()) {
            return back()->withErrors(['pengiriman' => 'Pilih check sheet yang akan dikirim.']);
        }

        $mulai = CheckSheetMingguan::senin($data['minggu_mulai']);

        if ($mulai->isFuture()) {
            return back()->withErrors([
                'pengiriman' => 'Minggu ini belum dimulai, belum bisa dikirim.',
            ]);
        }

        $sheets = CheckSheet::with('items')->whereIn('id', $idSemua)->get()->keyBy('id');

        // susun daftar target [check_sheet_id, shift]
        $targets = collect($data['targets'] ?? [])
            ->filter(fn ($t) => $sheets->has($t['check_sheet_id']))
            ->map(fn ($t) => [
                'id'    => (int) $t['check_sheet_id'],
                'shift' => (string) ($t['shift'] ?? ''),
            ]);

        foreach ($idLama as $id) {
            if (! $sheets->has($id)) {
                continue;
            }

            foreach (CheckSheetMingguan::shiftList($sheets[$id]) as $shift) {
                $targets->push(['id' => (int) $id, 'shift' => $shift]);
            }
        }

        $targets = $targets
            ->unique(fn ($t) => $t['id'] . '|' . $t['shift'])
            ->sortBy([
                fn ($a, $b) => $sheets[$a['id']]->divisi_id <=> $sheets[$b['id']]->divisi_id,
                fn ($a, $b) => $a['id'] <=> $b['id'],
                fn ($a, $b) => strnatcmp($a['shift'], $b['shift']),
            ])
            ->values();

        $labelMinggu = CheckSheetMingguan::label($mulai);
        $pimpinans   = User::where('role', 'pimpinan')->get();

        $terkirim = [];
        $dilewati = [];

        foreach ($targets as $t) {
            $cs     = $sheets[$t['id']];
            $shift  = $t['shift'];
            $namaCs = $cs->nama_checksheet
                . ($shift !== '' ? ' (' . CheckSheetMingguan::labelShift($shift) . ')' : '');

            // withTrashed: kalau pernah dihapus pimpinan, pakai baris lama (hindari bentrok unique index)
            $pengiriman = CheckSheetPengiriman::withTrashed()
                ->where('minggu_mulai', $mulai->toDateString())
                ->where('check_sheet_id', $cs->id)
                ->where('shift', $shift)
                ->first() ?? new CheckSheetPengiriman();

            if ($pengiriman->exists && ! $pengiriman->trashed() && $pengiriman->status !== 'ditolak') {
                $dilewati[] = $namaCs;
                continue;
            }

            $pengiriman->minggu_mulai     = $mulai->toDateString();
            $pengiriman->minggu_selesai   = $mulai->copy()->addDays(6)->toDateString();
            $pengiriman->divisi_id        = $cs->divisi_id;
            $pengiriman->check_sheet_id   = $cs->id;
            $pengiriman->shift            = $shift;
            $pengiriman->dikirim_oleh     = $request->user()->id;
            $pengiriman->dikirim_pada     = now();
            $pengiriman->status           = 'menunggu';
            $pengiriman->alasan_penolakan = null;
            $pengiriman->dihapus_oleh     = null;
            $pengiriman->deleted_at       = null; // pulihkan kalau sebelumnya dihapus
            $pengiriman->save();

            foreach ($pimpinans as $pimpinan) {
                CheckSheetNotification::create([
                    'user_id'                   => $pimpinan->id,
                    'check_sheet_pengiriman_id' => $pengiriman->id,
                    'judul'                     => 'Check Sheet Mingguan Baru',
                    'pesan'                     => "{$namaCs} · {$labelMinggu} dikirim untuk diperiksa.",
                ]);
            }

            $terkirim[] = $namaCs;
        }

        if (count($terkirim) === 0) {
            return back()->withErrors([
                'pengiriman' => 'Check sheet yang dipilih sudah dikirim untuk minggu tersebut.',
            ]);
        }

        $pesan = count($terkirim) === 1
            ? "Check sheet {$terkirim[0]} · {$labelMinggu} berhasil dikirim ke pimpinan."
            : count($terkirim) . " check sheet · {$labelMinggu} berhasil dikirim ke pimpinan.";

        if ($dilewati) {
            $pesan .= ' Dilewati (sudah terkirim): ' . implode(', ', $dilewati) . '.';
        }

        return back()->with('success', $pesan);
    }

    // Notifikasi untuk admin: hasil pemeriksaan pimpinan (7 hari terakhir)
    public function notifikasi()
    {
        $divisis    = CheckSheetMingguan::divisiList();
        $namaSheets = CheckSheetMingguan::namaCheckSheet();

        $items = CheckSheetPengiriman::whereNotNull('divisi_id')
            ->whereIn('status', ['diperiksa', 'ditolak'])
            ->where('updated_at', '>=', now()->subDays(7))
            ->orderByDesc('updated_at')
            ->limit(15)
            ->get()
            ->map(fn ($p) => [
                'id'               => $p->id,
                'divisi'           => $divisis[$p->divisi_id] ?? '-',
                'check_sheet'      => $p->check_sheet_id ? ($namaSheets[$p->check_sheet_id] ?? '-') : null,
                'shift'            => $p->shift,
                'shift_label'      => CheckSheetMingguan::labelShift((string) $p->shift),
                'label'            => CheckSheetMingguan::label($p->minggu_mulai),
                'bulan'            => (int) $p->minggu_mulai->format('n'),
                'tahun'            => (int) $p->minggu_mulai->format('Y'),
                'status'           => $p->status,
                'alasan_penolakan' => $p->alasan_penolakan,
                'waktu'            => $p->updated_at?->translatedFormat('d M Y'),
                'ts'               => $p->updated_at?->timestamp ?? 0,
            ])
            ->values();

        return response()->json(['items' => $items]);
    }

    // Halaman riwayat: semua pengiriman yang pernah dikirim admin
    public function riwayat(): Response
    {
        $divisis    = CheckSheetMingguan::divisiList();
        $namaSheets = CheckSheetMingguan::namaCheckSheet();

        $pengirimans = CheckSheetPengiriman::with('pengirim')
            ->whereNotNull('divisi_id')
            ->orderByDesc('minggu_mulai')
            ->orderBy('divisi_id')
            ->orderBy('check_sheet_id')
            ->orderBy('shift')
            ->get()
            ->map(fn ($p) => [
                'id'               => $p->id,
                'label'            => CheckSheetMingguan::label($p->minggu_mulai),
                'bulan'            => (int) $p->minggu_mulai->format('n'),
                'tahun'            => (int) $p->minggu_mulai->format('Y'),
                'divisi_id'        => $p->divisi_id,
                'divisi'           => $divisis[$p->divisi_id] ?? '-',
                'check_sheet_id'   => $p->check_sheet_id,
                'check_sheet'      => $p->check_sheet_id ? ($namaSheets[$p->check_sheet_id] ?? '-') : null,
                'shift'            => $p->shift,
                'shift_label'      => CheckSheetMingguan::labelShift((string) $p->shift),
                'status'           => $p->status,
                'alasan_penolakan' => $p->alasan_penolakan,
                'dikirim_oleh'     => $p->pengirim?->name,
                'dikirim_pada'     => $p->dikirim_pada?->translatedFormat('d F Y'),
            ])
            ->values();

        return Inertia::render('CheckSheet/Riwayat', [
            'pengirimans' => $pengirimans,
            'divisis'     => collect($divisis)->map(fn ($nama, $id) => [
                'id'   => $id,
                'nama' => $nama,
            ])->values(),
        ]);
    }
}