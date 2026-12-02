<?php

namespace App\Http\Controllers;

use App\Models\CheckSheet;
use App\Models\CheckSheetNotification;
use App\Models\CheckSheetPengiriman;
use App\Services\CheckSheetMingguan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CheckSheetPimpinanController extends Controller
{
    public function index(Request $request): Response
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
            ->map(fn ($p) => $this->format($p, $divisis, $namaSheets));

        // =====================================================
        // NOTIFIKASI KHUSUS CHECK SHEET PIMPINAN
        // =====================================================

        $queryNotifikasi = CheckSheetNotification::with('pengiriman')
            ->where('user_id', $request->user()->id)
            ->whereHas('pengiriman')
            ->latest();

        $unreadCount = (clone $queryNotifikasi)
            ->whereNull('dibaca_pada')
            ->count();

        $notifications = (clone $queryNotifikasi)
            ->limit(10)
            ->get()
            ->map(function ($notification) {
                return [
                    'id'       => $notification->id,
                    'judul'    => $notification->judul,
                    'pesan'    => $notification->pesan,
                    'dibaca'   => ! is_null($notification->dibaca_pada),
                    'waktu'    => $notification->created_at?->diffForHumans(),
                    'url'      => route(
                        'pimpinan.check-sheet.show',
                        $notification->pengiriman->id
                    ),
                    'read_url' => route(
                        'pimpinan.check-sheet.notifikasi.baca',
                        $notification->id
                    ),
                ];
            })
            ->values();

        return Inertia::render('Pimpinan/CheckSheet/Index', [
            'user' => [
                'name' => $request->user()?->name,
                'role' => $request->user()?->role,
            ],

            'pengirimans'   => $pengirimans,
            'notifications' => $notifications,
            'unreadCount'   => $unreadCount,
        ]);
    }

    public function show(Request $request, CheckSheetPengiriman $pengiriman): Response
    {
        // Pimpinan sudah membuka detailnya, jadi notifikasi pengiriman ini
        // otomatis dianggap terbaca.
        $this->tandaiNotifikasiTerbaca($request, $pengiriman);

        return Inertia::render('Pimpinan/CheckSheet/Detail', [
            'user' => [
                'name' => $request->user()?->name,
                'role' => $request->user()?->role,
            ],
            'pengiriman' => $this->format(
                $pengiriman->load('pengirim'),
                CheckSheetMingguan::divisiList(),
                CheckSheetMingguan::namaCheckSheet()
            ),

            // check_sheet_id terisi -> hanya check sheet itu.
            // NULL (data lama) -> seluruh check sheet divisi.
            'rekap' => CheckSheetMingguan::rekap(
                $pengiriman->minggu_mulai,
                (int) $pengiriman->divisi_id,
                $pengiriman->check_sheet_id ? (int) $pengiriman->check_sheet_id : null,
                (string) $pengiriman->shift
            ),

            'detail' => $this->detailTambahan($pengiriman),
        ]);
    }

    public function periksa(Request $request, CheckSheetPengiriman $pengiriman)
    {
        if ($pengiriman->status !== 'menunggu') {
            return back()->withErrors(['pengiriman' => 'Pengiriman ini sudah diproses.']);
        }

        $pengiriman->update(['status' => 'diperiksa']);

        $this->tandaiNotifikasiTerbaca($request, $pengiriman);

        return redirect()
            ->route('pimpinan.check-sheet.index')
            ->with('success', 'Check sheet ditandai sudah diperiksa.');
    }

    public function tolak(Request $request, CheckSheetPengiriman $pengiriman)
    {
        if ($pengiriman->status !== 'menunggu') {
            return back()->withErrors(['pengiriman' => 'Pengiriman ini sudah diproses.']);
        }

        $request->validate([
            'alasan_penolakan' => ['required', 'string', 'max:1000'],
        ]);

        $pengiriman->update([
            'status'           => 'ditolak',
            'alasan_penolakan' => $request->alasan_penolakan,
        ]);

        $this->tandaiNotifikasiTerbaca($request, $pengiriman);

        return redirect()
            ->route('pimpinan.check-sheet.index')
            ->with('success', 'Check sheet ditolak dan alasan penolakan disimpan.');
    }

    // Soft delete: catatan pengiriman disembunyikan, data check sheet asli tidak disentuh
    public function destroy(Request $request, CheckSheetPengiriman $pengiriman)
    {
        $pengiriman->update(['dihapus_oleh' => $request->user()->id]);
        $pengiriman->delete();

        return redirect()
            ->route('pimpinan.check-sheet.index')
            ->with('success', 'Data pengiriman berhasil dihapus.');
    }

    /** Tandai notifikasi pengiriman ini (milik pimpinan yang sedang login) sebagai terbaca. */
    private function tandaiNotifikasiTerbaca(Request $request, CheckSheetPengiriman $pengiriman): void
    {
        CheckSheetNotification::where('user_id', $request->user()->id)
            ->where('check_sheet_pengiriman_id', $pengiriman->id)
            ->whereNull('dibaca_pada')
            ->update(['dibaca_pada' => now()]);
    }

    private function format(CheckSheetPengiriman $p, array $divisis, array $namaSheets): array
    {
        return [
            'id'               => $p->id,
            'mulai'            => $p->minggu_mulai->format('Y-m-d'),
            'label'            => CheckSheetMingguan::label($p->minggu_mulai),
            'divisi'           => $divisis[$p->divisi_id] ?? '-',
            'check_sheet_id'   => $p->check_sheet_id,
            // NULL = data lama yang dikirim per divisi
            'check_sheet'      => $p->check_sheet_id ? ($namaSheets[$p->check_sheet_id] ?? '-') : null,
            'shift'            => $p->shift,
            'shift_label'      => CheckSheetMingguan::labelShift((string) $p->shift),
            'dikirim_oleh'     => $p->pengirim?->name,
            'dikirim_pada'     => $p->dikirim_pada?->translatedFormat('d F Y'),
            'status'           => $p->status,
            'alasan_penolakan' => $p->alasan_penolakan,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | DATA TAMBAHAN PER CHECK SHEET
    |--------------------------------------------------------------------------
    | Pelumasan, Monitoring Running Hours, dan BBM. Kalau pengiriman ini
    | per check sheet, hanya check sheet itu yang diambil.
    */

    private function detailTambahan(CheckSheetPengiriman $p): array
    {
        $mulai = Carbon::parse($p->minggu_mulai)->startOfDay();
        $akhir = $mulai->copy()->addDays(6);

        // Week bisa melewati pergantian bulan, jadi ambil kedua bulan itu
        $filterBulan = function ($query) use ($mulai, $akhir) {
            $query->where(function ($w) use ($mulai, $akhir) {
                $w->where(function ($a) use ($mulai) {
                    $a->where('bulan', $mulai->month)->where('tahun', $mulai->year);
                })->orWhere(function ($b) use ($akhir) {
                    $b->where('bulan', $akhir->month)->where('tahun', $akhir->year);
                });
            });
        };

        return CheckSheet::with([
            'lubrications' => function ($q) {
                $q->orderBy('no')->orderBy('id');
            },

            'monitoringItems' => function ($q) {
                $q->orderBy('no')->orderBy('id');
            },
            'monitoringItems.weeks' => $filterBulan,

            'bbmItems' => function ($q) {
                $q->orderBy('no')->orderBy('id');
            },
            'bbmItems.weeks' => $filterBulan,
        ])
            ->where('divisi_id', $p->divisi_id)
            ->when($p->check_sheet_id, fn ($q) => $q->where('id', $p->check_sheet_id))
            ->where(function ($q) {
                $q->where('pakai_pelumasan', true)
                    ->orWhere('pakai_monitoring', true);
            })
            ->orderBy('id')
            ->get()
            ->map(fn (CheckSheet $cs) => [
                'id'               => $cs->id,
                'nama_checksheet'  => $cs->nama_checksheet,
                'nomor_dokumen'    => $cs->nomor_dokumen,
                'pakai_pelumasan'  => (bool) $cs->pakai_pelumasan,
                'pakai_monitoring' => (bool) $cs->pakai_monitoring,
                'pakai_bbm'        => (bool) $cs->pakai_bbm,

                'pelumasan' => $cs->pakai_pelumasan
                    ? $cs->lubrications->map(fn ($l) => [
                        'id'        => $l->id,
                        'sub_mesin' => $l->sub_mesin,
                        'jenis'     => $l->jenis_pelumasan,
                        'qty'       => $l->qty,
                        'method'    => $l->method,
                        'tools'     => $l->tools,
                        'time'      => $l->time_minutes,
                        'interval'  => $l->interval, // day | week | month | year
                        'pic'       => $l->pic,
                    ])->values()->all()
                    : [],

                'monitoring' => $cs->pakai_monitoring
                    ? $cs->monitoringItems->map(fn ($m) => $m->toArray())->values()->all()
                    : [],

                'bbm' => ($cs->pakai_monitoring && $cs->pakai_bbm)
                    ? $cs->bbmItems->map(fn ($m) => $m->toArray())->values()->all()
                    : [],
            ])
            ->values()
            ->all();
    }
}