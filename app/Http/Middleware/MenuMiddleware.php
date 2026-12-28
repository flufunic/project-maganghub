<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Inertia\Inertia;

class MenuMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        Inertia::share('menuAkses', fn () => $request->user()?->menu_akses);

        // Tamu diurus middleware auth; notif suara RRF memang publik
        if (!$user || $request->is('mtc/rrf/notif-baru')) {
            return $next($request);
        }

        foreach (config('menu') as $key => $menu) {
            if ($request->is(...$menu['paths']) && !$user->bolehMenu($key)) {
                abort(403, 'Anda tidak punya akses ke menu ini.');
            }
        }

        return $next($request);
    }
}
