<?php

use App\Http\Controllers\Admin\AreaController;
use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\CellController;
use App\Http\Controllers\Admin\CtqDocumentController;
use App\Http\Controllers\Admin\CtqTypeController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DashboardSettingController;
use App\Http\Controllers\Admin\ModelController;
use App\Http\Controllers\Admin\ModelProcessController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PurchaseOrderController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\RqcImportController;
use App\Http\Controllers\Admin\RqcInspectionController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TqcDailyCheckController;
use App\Http\Controllers\Admin\TqcImportController;
use App\Http\Controllers\Admin\TqcInspectionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UspGroupController;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureDocumentManager;
use Illuminate\Support\Facades\Route;

Route::redirect('/admin/login', '/login')->name('admin.login');

Route::middleware(['auth', EnsureAdmin::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        // Notifikasi in-app (lonceng topbar)
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::post('/notifications/{notificationId}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

        // Modul RQC: Riwayat, Input/Koreksi, Ekspor XLSX, Unggah RQC
        Route::get('/rqc-inspections', [RqcInspectionController::class, 'index'])->name('rqc-inspections.index');
        Route::get('/rqc-inspections/export-xlsx', [RqcInspectionController::class, 'exportXlsx'])->name('rqc-inspections.export-xlsx');
        Route::get('/rqc-inspections/create', [RqcInspectionController::class, 'create'])->name('rqc-inspections.create');
        Route::get('/rqc-inspections/model-setup/{model}', [RqcInspectionController::class, 'modelSetup'])->name('rqc-inspections.model-setup');
        Route::post('/rqc-inspections', [RqcInspectionController::class, 'store'])->name('rqc-inspections.store');
        Route::post('/rqc-inspections/bulk-destroy', [RqcInspectionController::class, 'bulkDestroy'])->name('rqc-inspections.bulk-destroy');
        Route::get('/rqc-inspections/{rqcInspection}', [RqcInspectionController::class, 'show'])->name('rqc-inspections.show');
        Route::get('/rqc-inspections/{rqcInspection}/edit', [RqcInspectionController::class, 'edit'])->name('rqc-inspections.edit');
        Route::put('/rqc-inspections/{rqcInspection}', [RqcInspectionController::class, 'update'])->name('rqc-inspections.update');
        Route::delete('/rqc-inspections/{rqcInspection}', [RqcInspectionController::class, 'destroy'])->name('rqc-inspections.destroy');

        Route::get('/rqc-import', [RqcImportController::class, 'index'])->name('rqc-import.index');
        Route::get('/rqc-import/template', [RqcImportController::class, 'downloadTemplate'])->name('rqc-import.template');
        Route::post('/rqc-import/preview', [RqcImportController::class, 'preview'])->name('rqc-import.preview');
        Route::post('/rqc-import/import', [RqcImportController::class, 'import'])->name('rqc-import.import');

        // Modul TQC: Unggah, Riwayat Unggah, Data Defect TQC, Kalender Produksi
        Route::get('/tqc-import', [TqcImportController::class, 'upload'])->name('tqc-import.upload');
        Route::get('/tqc-import/template', [TqcImportController::class, 'downloadTemplate'])->name('tqc-import.template');
        Route::post('/tqc-import/preview', [TqcImportController::class, 'preview'])->name('tqc-import.preview');
        Route::post('/tqc-import/import', [TqcImportController::class, 'store'])->name('tqc-import.store');

        Route::get('/tqc-imports', [TqcImportController::class, 'index'])->name('tqc-imports.index');
        Route::get('/tqc-imports/{tqcImport}', [TqcImportController::class, 'show'])->name('tqc-imports.show');
        Route::delete('/tqc-imports/{tqcImport}', [TqcImportController::class, 'destroy'])->name('tqc-imports.destroy');

        Route::get('/tqc-inspections', [TqcInspectionController::class, 'index'])->name('tqc-inspections.index');
        Route::post('/tqc-inspections', [TqcInspectionController::class, 'store'])->name('tqc-inspections.store');
        Route::put('/tqc-defects/{tqcDefect}', [TqcInspectionController::class, 'updateDefect'])->name('tqc-defects.update');
        Route::put('/tqc-inspections/{tqcInspection}/header', [TqcInspectionController::class, 'updateHeader'])->name('tqc-inspections.header');
        Route::delete('/tqc-defects/{tqcDefect}', [TqcInspectionController::class, 'destroyDefect'])->name('tqc-defects.destroy');

        Route::get('/tqc-daily-checks', [TqcDailyCheckController::class, 'index'])->name('tqc-daily-checks.index');
        Route::post('/tqc-daily-checks/sync', [TqcDailyCheckController::class, 'sync'])->name('tqc-daily-checks.sync');
        Route::get('/tqc-daily-checks/{tqcDailyCheck}', [TqcDailyCheckController::class, 'show'])->name('tqc-daily-checks.show');
        Route::put('/tqc-daily-checks/{tqcDailyCheck}', [TqcDailyCheckController::class, 'update'])->name('tqc-daily-checks.update');
        Route::delete('/tqc-daily-checks/{tqcDailyCheck}', [TqcDailyCheckController::class, 'destroy'])->name('tqc-daily-checks.destroy');

        // Setup CTQ: Model, Proses & Defect, Grup USP
        Route::get('/models', [ModelController::class, 'index'])->name('models.index');
        Route::post('/models', [ModelController::class, 'store'])->name('models.store');
        Route::post('/models/bulk-status', [ModelController::class, 'bulkStatus'])->name('models.bulk-status');
        Route::get('/models/{model}', [ModelController::class, 'edit'])->name('models.edit');
        Route::put('/models/{model}', [ModelController::class, 'update'])->name('models.update');
        Route::delete('/models/{model}', [ModelController::class, 'destroy'])->name('models.destroy');
        Route::post('/models/{model}/duplicate', [ModelController::class, 'duplicate'])->name('models.duplicate');
        Route::post('/models/{model}/toggle-area', [ModelController::class, 'toggleAreaProcesses'])->name('models.toggle-area');
        Route::post('/models/{model}/sync-cells', [ModelController::class, 'syncCells'])->name('models.sync-cells');

        Route::get('/model-processes', [ModelProcessController::class, 'index'])->name('model-processes.index');
        Route::post('/model-processes', [ModelProcessController::class, 'store'])->name('model-processes.store');
        Route::post('/model-processes/bulk-status', [ModelProcessController::class, 'bulkStatus'])->name('model-processes.bulk-status');
        Route::put('/model-processes/{modelProcess}', [ModelProcessController::class, 'update'])->name('model-processes.update');
        Route::delete('/model-processes/{modelProcess}', [ModelProcessController::class, 'destroy'])->name('model-processes.destroy');
        Route::post('/model-processes/{modelProcess}/defects', [ModelProcessController::class, 'storeDefect'])->name('model-processes.defects.store');
        Route::put('/process-defects/{processDefect}', [ModelProcessController::class, 'updateDefect'])->name('process-defects.update');
        Route::delete('/process-defects/{processDefect}', [ModelProcessController::class, 'destroyDefect'])->name('process-defects.destroy');

        Route::get('/usp-groups', [UspGroupController::class, 'index'])->name('usp-groups.index');
        Route::post('/usp-groups', [UspGroupController::class, 'store'])->name('usp-groups.store');
        Route::put('/usp-groups/{uspGroup}', [UspGroupController::class, 'update'])->name('usp-groups.update');
        Route::delete('/usp-groups/{uspGroup}', [UspGroupController::class, 'destroy'])->name('usp-groups.destroy');

        // Master Data
        Route::get('/areas', [AreaController::class, 'index'])->name('areas.index');
        Route::post('/areas', [AreaController::class, 'store'])->name('areas.store');
        Route::put('/areas/{area}', [AreaController::class, 'update'])->name('areas.update');
        Route::delete('/areas/{area}', [AreaController::class, 'destroy'])->name('areas.destroy');

        Route::get('/cells', [CellController::class, 'index'])->name('cells.index');
        Route::post('/cells', [CellController::class, 'store'])->name('cells.store');
        Route::put('/cells/{cell}', [CellController::class, 'update'])->name('cells.update');
        Route::delete('/cells/{cell}', [CellController::class, 'destroy'])->name('cells.destroy');

        Route::get('/ctq-types', [CtqTypeController::class, 'index'])->name('ctq-types.index');
        Route::post('/ctq-types', [CtqTypeController::class, 'store'])->name('ctq-types.store');
        Route::put('/ctq-types/{ctqType}', [CtqTypeController::class, 'update'])->name('ctq-types.update');
        Route::delete('/ctq-types/{ctqType}', [CtqTypeController::class, 'destroy'])->name('ctq-types.destroy');

        Route::get('/articles', [ArticleController::class, 'index'])->name('articles.index');
        Route::post('/articles', [ArticleController::class, 'store'])->name('articles.store');
        Route::put('/articles/{article}', [ArticleController::class, 'update'])->name('articles.update');
        Route::delete('/articles/{article}', [ArticleController::class, 'destroy'])->name('articles.destroy');

        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::put('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->name('purchase-orders.update');
        Route::delete('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'destroy'])->name('purchase-orders.destroy');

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
        Route::post('/dashboard-settings/reset', [DashboardSettingController::class, 'reset'])->name('dashboard-settings.reset');
    });

Route::middleware(['auth', EnsureDocumentManager::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/ctq-documents', [CtqDocumentController::class, 'index'])->name('ctq-documents.index');
        Route::post('/ctq-documents', [CtqDocumentController::class, 'store'])->name('ctq-documents.store');
        Route::get('/ctq-documents/{ctqDocument}/edit', [CtqDocumentController::class, 'edit'])->name('ctq-documents.edit');
        Route::put('/ctq-documents/{ctqDocument}', [CtqDocumentController::class, 'update'])->name('ctq-documents.update');
        Route::delete('/ctq-documents/{ctqDocument}', [CtqDocumentController::class, 'destroy'])->name('ctq-documents.destroy');
        Route::post('/ctq-documents/{ctqDocument}/regenerate-token', [CtqDocumentController::class, 'regenerateToken'])->name('ctq-documents.regenerate-token');

        Route::post('/ctq-documents/{ctqDocument}/points', [CtqDocumentController::class, 'storePoint'])->name('ctq-documents.points.store');
        Route::put('/ctq-document-points/{point}', [CtqDocumentController::class, 'updatePoint'])->name('ctq-document-points.update');
        Route::delete('/ctq-document-points/{point}', [CtqDocumentController::class, 'destroyPoint'])->name('ctq-document-points.destroy');

        Route::post('/ctq-document-points/{point}/attachments', [CtqDocumentController::class, 'storeAttachment'])->name('ctq-document-points.attachments.store');
        Route::put('/ctq-document-points/{point}/labels', [CtqDocumentController::class, 'updateLabelGroup'])->name('ctq-document-points.labels.update');
        Route::put('/ctq-document-attachments/{attachment}', [CtqDocumentController::class, 'updateAttachment'])->name('ctq-document-attachments.update');
        Route::delete('/ctq-document-attachments/{attachment}', [CtqDocumentController::class, 'destroyAttachment'])->name('ctq-document-attachments.destroy');
    });
