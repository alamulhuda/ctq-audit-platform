<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRoving
{
    /**
     * Halaman input RQC di Vue hanya untuk roving. Admin dan auditor
     * diarahkan ke rumahnya masing-masing supaya tidak ada halaman ganda.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->isRoving()) {
            return redirect()->route($user->homeRouteName());
        }

        return $next($request);
    }
}
