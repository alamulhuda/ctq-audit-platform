<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDocumentManager
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->canManageDocuments()) {
            abort(403, 'Akses pengelolaan CTQ Document hanya untuk admin atau role Document.');
        }

        return $next($request);
    }
}
