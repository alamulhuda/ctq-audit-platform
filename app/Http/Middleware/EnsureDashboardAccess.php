<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDashboardAccess
{
    /**
     * Only admin and auditor may access the auditor dashboard.
     *
     * User yang tidak berhak tidak diberi 403, tapi diarahkan ke "rumah"
     * role-nya masing-masing (mis. roving ke form input RQC), supaya tautan
     * lama/bookmark tidak berakhir di halaman error.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->canAccessDashboard()) {
            $home = $user->homeRouteName();

            // Jangan redirect ke route yang sedang dibuka: akun nonaktif
            // rumahnya juga dashboard, tanpa guard ini terjadi loop.
            if ($home === $request->route()?->getName()) {
                abort(403, 'Akun tidak aktif.');
            }

            return redirect()->route($home);
        }

        return $next($request);
    }
}
