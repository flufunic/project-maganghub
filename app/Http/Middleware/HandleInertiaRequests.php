<?php

namespace App\Http\Middleware;

use App\Models\RrfNotification;
use App\Services\SidebarNotificationService;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Inertia\Middleware;
use App\Models\CheckSheetNotification;
use App\Services\MtcRepairSyncer;
use Illuminate\Support\Facades\Cache;
use function Illuminate\Support\defer;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        if ($user && in_array($user->role, ['admin', 'pimpinan'], true)
            && Cache::add('mtc-sync-jeda', true, 30)) {
            defer(fn () => Cache::lock('mtc-sync', 120)
                ->get(fn () => app(MtcRepairSyncer::class)->jalankan()));
        }

        return [
            ...parent::share($request),

            'auth' => [
                'user' => $user ? [
                    'id'        => $user->id,
                    'name'      => $user->name,
                    'role'      => $user->role,
                    'jabatan'   => $user->jabatan?->nama,
                    'divisi_id' => $user->divisi_id,
                    'divisi'    => $user->divisi?->nama_divisi,
                ] : null,
            ],

            'flash' => [
                'success'       => fn () => $request->session()->get('success'),
                'error'         => fn () => $request->session()->get('error'),
                'import_result' => fn () => $request->session()->get('import_result'),
            ],

            'rrfForm' => [
                'form_no'    => config('rrf.form_no'),
                'form_rev'   => config('rrf.form_rev'),
                'perusahaan' => config('rrf.perusahaan'),
            ],

            
            'rrfNotifications' => fn () => $user
                ? (function () use ($user) {
                    // Hanya notifikasi RRF.
                    // Notifikasi Check Sheet punya lonceng sendiri di halaman Check Sheet.
                    $daftar = RrfNotification::where('user_id', $user->id)
                        ->with('rrf:id,rrf_no')
                        ->latest()
                        ->take(10)
                        ->get()
                        ->map(fn ($notification) => [
                            'id' => 'rrf-' . $notification->id,
                            'judul' => $notification->judul,
                            'pesan' => $notification->pesan,
                            'dibaca' => !is_null($notification->dibaca_pada),
                            'waktu' => Waktu::wib($notification->created_at),
                            'rrf_no' => $notification->rrf?->rrf_no,
                            'read_url' => route(
                                'rrf.notifikasi.baca',
                                $notification->id
                            ),
                        ])
                        ->values();

                    // Hitung semua yang belum dibaca, bukan hanya 10 yang tampil.
                    $jumlahBelumDibaca = RrfNotification::where('user_id', $user->id)
                        ->whereNull('dibaca_pada')
                        ->count();

                    return [
                        'jumlah_belum_dibaca' => $jumlahBelumDibaca,
                        'daftar' => $daftar,
                    ];
                })()
                : [
                    'jumlah_belum_dibaca' => 0,
                    'daftar' => [],
                ],

            'sidebarNotifications' => fn () => app(SidebarNotificationService::class)->forUser($user),

        ];
    }
}