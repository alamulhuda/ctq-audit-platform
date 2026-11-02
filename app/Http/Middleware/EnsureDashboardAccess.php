<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDashboardAccess
{
    /**
     * Only admin and pembaca may access the auditor dashboard.
     *
     * User yang tidak berhak tidak diberi 403, tapi diarahkan ke "rumah"
     * role-nya masing-masing (mis. roving ke panel input), supaya tautan
     * lama/bookmark tidak berakhir di halaman error.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->canAccessDashboard()) {
            return $user
                ? redirect()->route($user->homeRouteName())
                : redirect()->route('login');
        }

        return $next($request);
    }
}
