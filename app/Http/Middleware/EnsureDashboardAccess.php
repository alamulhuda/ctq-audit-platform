<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDashboardAccess
{
    /**
     * Only admin and pembaca may access the auditor dashboard.
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->canAccessDashboard(), 403);

        return $next($request);
    }
}
