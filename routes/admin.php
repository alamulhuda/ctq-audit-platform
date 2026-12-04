<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DashboardSettingController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureAdmin::class])
    ->prefix('admin-v2')
    ->name('admin-v2.')
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        // Akses: Pengguna & Peran
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::get('/roles', RoleController::class)->name('roles.index');

        // Pengaturan Domain & Tampilan Dashboard
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingController::class, 'store'])->name('settings.store');
        Route::put('/settings/{setting}', [SettingController::class, 'update'])->name('settings.update');

        Route::get('/dashboard-settings', [DashboardSettingController::class, 'edit'])->name('dashboard-settings.edit');
        Route::put('/dashboard-settings', [DashboardSettingController::class, 'update'])->name('dashboard-settings.update');
    });
