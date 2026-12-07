<?php

use App\Http\Controllers\CtqDocumentPortalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicCtqDocumentController;
use App\Http\Controllers\RqcInputController;
use App\Http\Middleware\EnsureDashboardAccess;
use App\Http\Middleware\EnsureDocumentViewer;
use App\Http\Middleware\EnsureRoving;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureDashboardAccess::class])->group(function () {
    Route::get('/', [DashboardController::class, 'home'])->name('home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/ctq/{ctqType}', [DashboardController::class, 'ctqType'])
        ->whereNumber('ctqType')
        ->name('dashboard.ctq');
    Route::get('/dashboard/rqc', [DashboardController::class, 'rqc'])->name('dashboard.rqc');
    Route::get('/dashboard/defect-ctq', [DashboardController::class, 'defectCtq'])->name('dashboard.defect-ctq');
    Route::get('/dashboard/rqc/immediate-action', [DashboardController::class, 'immediateAction'])
        ->name('dashboard.rqc.immediate-action');
    Route::get('/dashboard/tqc', [DashboardController::class, 'tqc'])->name('dashboard.tqc');
});

Route::middleware(['auth', EnsureDocumentViewer::class])
    ->prefix('ctq-documents')
    ->name('ctq-documents.')
    ->group(function () {
        Route::get('/', [CtqDocumentPortalController::class, 'index'])->name('index');
        Route::get('/{model}', [CtqDocumentPortalController::class, 'show'])
            ->whereNumber('model')
            ->name('show');
    });

// Endpoint publik QR Barcode (tanpa login, dilindungi token acak 40 karakter)
Route::prefix('d')->name('public.ctq-documents.')->group(function () {
    Route::get('/f/{token}', [PublicCtqDocumentController::class, 'downloadFile'])->name('file');
    Route::get('/l/{token}', [PublicCtqDocumentController::class, 'showLabelBundle'])->name('label');
    Route::get('/l/{token}/zip', [PublicCtqDocumentController::class, 'downloadLabelZip'])->name('label-zip');
    Route::get('/m/{token}', [PublicCtqDocumentController::class, 'showBundle'])->name('show');
    Route::get('/m/{token}/zip', [PublicCtqDocumentController::class, 'downloadBundleZip'])->name('zip');
});

Route::middleware(['auth', EnsureRoving::class])
    ->prefix('rqc')
    ->name('rqc.')
    ->group(function () {
        Route::get('/', [RqcInputController::class, 'index'])->name('index');

        Route::get('/profil', [RqcInputController::class, 'profile'])->name('profile');

        Route::get('/riwayat', [RqcInputController::class, 'history'])->name('history');

        Route::get('/riwayat/{inspection}', [RqcInputController::class, 'show'])
            ->whereNumber('inspection')
            ->name('history.show');

        Route::get('/riwayat/{inspection}/edit', [RqcInputController::class, 'edit'])
            ->whereNumber('inspection')
            ->name('history.edit');

        Route::put('/riwayat/{inspection}', [RqcInputController::class, 'update'])
            ->whereNumber('inspection')
            ->name('history.update');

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

require __DIR__.'/admin.php';
require __DIR__.'/auth.php';
