<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->is_active || ! $user->isAdmin()) {
            abort(403, 'Akses panel admin hanya untuk akun admin aktif.');
        }

        return $next($request);
    }
}
