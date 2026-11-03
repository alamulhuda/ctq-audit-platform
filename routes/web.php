<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RqcInputController;
use App\Http\Middleware\EnsureDashboardAccess;
use App\Http\Middleware\EnsureRoving;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (Request $request) {
    $user = $request->user();

    if (! $user) {
        return redirect()->route('login');
    }

    if (! $user->canAccessDashboard()) {
        return redirect()->route($user->homeRouteName());
    }

    return Inertia::render('Dashboard');
})->name('home');

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified', EnsureDashboardAccess::class])->name('dashboard');

Route::middleware(['auth', EnsureRoving::class])
    ->prefix('rqc')
    ->name('rqc.')
    ->group(function () {
        Route::get('/', [RqcInputController::class, 'index'])->name('index');

        Route::get('/riwayat', [RqcInputController::class, 'history'])->name('history');

        // Static sebelum dinamis. whereNumber('model') menjaga /input/cek-sesi
        // tidak tertangkap sebagai {model}.
        Route::get('/input/cek-sesi', [RqcInputController::class, 'checkSession'])->name('input.check-session');

        Route::get('/input/{model}/setup', [RqcInputController::class, 'setup'])
            ->whereNumber('model')
            ->name('input.setup');

        Route::post('/input/{model}', [RqcInputController::class, 'store'])
            ->whereNumber('model')
            ->name('input.store');

        Route::get('/input/{model}', [RqcInputController::class, 'create'])
            ->whereNumber('model')
            ->name('input.create');
    });

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
