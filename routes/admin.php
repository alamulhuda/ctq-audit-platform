<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureAdmin::class])
    ->prefix('admin-v2')
    ->name('admin-v2.')
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
    });
