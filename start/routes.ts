/*
|--------------------------------------------------------------------------
| Routes file
|--------------------------------------------------------------------------
|
| The routes file is used for defining the HTTP routes.
|
*/

import path from 'node:path'
import router from '@adonisjs/core/services/router'
import { middleware } from '#start/kernel'
import CtqDocument from '#models/ctq_document'
import StorageService from '#services/storage_service'

const AuthController = () => import('#controllers/auth_controller')
const CtqDocumentPortalController = () => import('#controllers/ctq_document_portal_controller')
const DashboardController = () => import('#controllers/dashboard_controller')
const PublicCtqDocumentController = () => import('#controllers/public_ctq_document_controller')
const RqcInputController = () => import('#controllers/rqc_input_controller')
const AdminAreaController = () => import('#controllers/admin/area_controller')
const AdminArticleController = () => import('#controllers/admin/article_controller')
const AdminCellController = () => import('#controllers/admin/cell_controller')
const AdminCtqDocumentController = () => import('#controllers/admin/ctq_document_controller')
const AdminCtqTypeController = () => import('#controllers/admin/ctq_type_controller')
const AdminDashboardController = () => import('#controllers/admin/dashboard_controller')
const AdminDashboardSettingController = () =>
  import('#controllers/admin/dashboard_setting_controller')
const AdminModelController = () => import('#controllers/admin/model_controller')
const AdminModelProcessController = () => import('#controllers/admin/model_process_controller')
const AdminNotificationController = () => import('#controllers/admin/notification_controller')
const AdminPurchaseOrderController = () => import('#controllers/admin/purchase_order_controller')
const AdminRoleController = () => import('#controllers/admin/role_controller')
const AdminRqcImportController = () => import('#controllers/admin/rqc_import_controller')
const AdminRqcInspectionController = () => import('#controllers/admin/rqc_inspection_controller')
const AdminSettingController = () => import('#controllers/admin/setting_controller')
const AdminTqcDailyCheckController = () => import('#controllers/admin/tqc_daily_check_controller')
const AdminTqcImportController = () => import('#controllers/admin/tqc_import_controller')
const AdminTqcInspectionController = () => import('#controllers/admin/tqc_inspection_controller')
const AdminUserController = () => import('#controllers/admin/user_controller')
const AdminUspGroupController = () => import('#controllers/admin/usp_group_controller')

// Redirect /admin/login ke /login
router.get('/admin/login', async ({ response }) => response.redirect('/login'))

// Guest auth routes
router
  .group(() => {
    router.get('/login', [AuthController, 'showLogin']).as('login')
    router.post('/login', [AuthController, 'login'])
  })
  .use(middleware.guest())

// Authenticated common routes
router
  .group(() => {
    router.post('/logout', [AuthController, 'logout']).as('logout')
    router.put('/password', [AuthController, 'updatePassword']).as('password.update')

    router.get('/profile', [AuthController, 'editProfile']).as('profile.edit')
    router.patch('/profile', [AuthController, 'updateProfile']).as('profile.update')
    router.delete('/profile', [AuthController, 'destroyProfile']).as('profile.destroy')
  })
  .use(middleware.auth())

// Admin Panel routes (/admin/*)
router
  .group(() => {
    router.get('/', [AdminDashboardController, 'index'])

    // Notifikasi in-app (lonceng topbar)
    router.get('/notifications', [AdminNotificationController, 'index'])
    router.post('/notifications/read-all', [AdminNotificationController, 'markAllRead'])
    router.post('/notifications/:notificationId/read', [AdminNotificationController, 'markRead'])

    // Modul RQC: Riwayat, Input/Koreksi, Ekspor XLSX, Unggah RQC
    router.get('/rqc-inspections', [AdminRqcInspectionController, 'index'])
    router.get('/rqc-inspections/export-xlsx', [AdminRqcInspectionController, 'exportXlsx'])
    router.get('/rqc-inspections/create', [AdminRqcInspectionController, 'create'])
    router.get('/rqc-inspections/model-setup/:model', [AdminRqcInspectionController, 'modelSetup'])
    router.post('/rqc-inspections', [AdminRqcInspectionController, 'store'])
    router.post('/rqc-inspections/bulk-destroy', [AdminRqcInspectionController, 'bulkDestroy'])
    router.get('/rqc-inspections/:rqcInspection', [AdminRqcInspectionController, 'show'])
    router.get('/rqc-inspections/:rqcInspection/edit', [AdminRqcInspectionController, 'edit'])
    router.put('/rqc-inspections/:rqcInspection', [AdminRqcInspectionController, 'update'])
    router
      .post('/rqc-inspections/:rqcInspection', [AdminRqcInspectionController, 'update'])
      .where('rqcInspection', router.matchers.number())
    router.delete('/rqc-inspections/:rqcInspection', [AdminRqcInspectionController, 'destroy'])

    router.get('/rqc-import', [AdminRqcImportController, 'index'])
    router.get('/rqc-import/preview', async ({ response }) => response.redirect('/admin/rqc-import'))
    router.get('/rqc-import/template', [AdminRqcImportController, 'downloadTemplate'])
    router.post('/rqc-import/preview', [AdminRqcImportController, 'preview'])
    router.post('/rqc-import/import', [AdminRqcImportController, 'import'])

    // Modul TQC: Unggah, Riwayat Unggah, Data Defect TQC, Kalender Produksi
    router.get('/tqc-import', [AdminTqcImportController, 'upload'])
    router.get('/tqc-import/preview', async ({ response }) => response.redirect('/admin/tqc-import'))
    router.get('/tqc-import/template', [AdminTqcImportController, 'downloadTemplate'])
    router.post('/tqc-import/preview', [AdminTqcImportController, 'preview'])
    router.post('/tqc-import/import', [AdminTqcImportController, 'store'])

    router.get('/tqc-imports', [AdminTqcImportController, 'index'])
    router.get('/tqc-imports/:tqcImport', [AdminTqcImportController, 'show'])
    router.delete('/tqc-imports/:tqcImport', [AdminTqcImportController, 'destroy'])

    router.get('/tqc-inspections', [AdminTqcInspectionController, 'index'])
    router.post('/tqc-inspections', [AdminTqcInspectionController, 'store'])
    router.put('/tqc-defects/:tqcDefect', [AdminTqcInspectionController, 'updateDefect'])
    router.put('/tqc-inspections/:tqcInspection/header', [
      AdminTqcInspectionController,
      'updateHeader',
    ])
    router.delete('/tqc-defects/:tqcDefect', [AdminTqcInspectionController, 'destroyDefect'])
    router.post('/tqc-defects/bulk-destroy', [AdminTqcInspectionController, 'bulkDestroyDefects'])

    router.get('/tqc-daily-checks', [AdminTqcDailyCheckController, 'index'])
    router.post('/tqc-daily-checks/sync', [AdminTqcDailyCheckController, 'sync'])
    router.get('/tqc-daily-checks/:tqcDailyCheck', [AdminTqcDailyCheckController, 'show'])
    router.put('/tqc-daily-checks/:tqcDailyCheck', [AdminTqcDailyCheckController, 'update'])
    router.delete('/tqc-daily-checks/:tqcDailyCheck', [AdminTqcDailyCheckController, 'destroy'])

    // Setup CTQ: Model, Proses & Defect, Grup USP
    router.get('/models', [AdminModelController, 'index'])
    router.post('/models', [AdminModelController, 'store'])
    router.post('/models/bulk-status', [AdminModelController, 'bulkStatus'])
    router.get('/models/:model', [AdminModelController, 'edit'])
    router.put('/models/:model', [AdminModelController, 'update'])
    router
      .post('/models/:model', [AdminModelController, 'update'])
      .where('model', router.matchers.number())
    router.delete('/models/:model', [AdminModelController, 'destroy'])
    router.post('/models/:model/duplicate', [AdminModelController, 'duplicate'])
    router.post('/models/:model/toggle-area', [AdminModelController, 'toggleAreaProcesses'])
    router.post('/models/:model/sync-cells', [AdminModelController, 'syncCells'])

    router.get('/model-processes', [AdminModelProcessController, 'index'])
    router.post('/model-processes', [AdminModelProcessController, 'store'])
    router.post('/model-processes/bulk-status', [AdminModelProcessController, 'bulkStatus'])
    router.put('/model-processes/:modelProcess', [AdminModelProcessController, 'update'])
    router.delete('/model-processes/:modelProcess', [AdminModelProcessController, 'destroy'])
    router.post('/model-processes/:modelProcess/defects', [
      AdminModelProcessController,
      'storeDefect',
    ])
    router.put('/process-defects/:processDefect', [AdminModelProcessController, 'updateDefect'])
    router.delete('/process-defects/:processDefect', [AdminModelProcessController, 'destroyDefect'])

    router.get('/usp-groups', [AdminUspGroupController, 'index'])
    router.post('/usp-groups', [AdminUspGroupController, 'store'])
    router.put('/usp-groups/:uspGroup', [AdminUspGroupController, 'update'])
    router.delete('/usp-groups/:uspGroup', [AdminUspGroupController, 'destroy'])

    // Master Data
    router.get('/areas', [AdminAreaController, 'index'])
    router.post('/areas', [AdminAreaController, 'store'])
    router.put('/areas/:area', [AdminAreaController, 'update'])
    router.delete('/areas/:area', [AdminAreaController, 'destroy'])

    router.get('/cells', [AdminCellController, 'index'])
    router.post('/cells', [AdminCellController, 'store'])
    router.put('/cells/:cell', [AdminCellController, 'update'])
    router.delete('/cells/:cell', [AdminCellController, 'destroy'])

    router.get('/ctq-types', [AdminCtqTypeController, 'index'])
    router.post('/ctq-types', [AdminCtqTypeController, 'store'])
    router.put('/ctq-types/:ctqType', [AdminCtqTypeController, 'update'])
    router.delete('/ctq-types/:ctqType', [AdminCtqTypeController, 'destroy'])

    router.get('/articles', [AdminArticleController, 'index'])
    router.post('/articles', [AdminArticleController, 'store'])
    router.post('/articles/bulk-destroy', [AdminArticleController, 'bulkDestroy'])
    router.put('/articles/:article', [AdminArticleController, 'update'])
    router.delete('/articles/:article', [AdminArticleController, 'destroy'])

    router.get('/purchase-orders', [AdminPurchaseOrderController, 'index'])
    router.post('/purchase-orders', [AdminPurchaseOrderController, 'store'])
    router.post('/purchase-orders/bulk-destroy', [AdminPurchaseOrderController, 'bulkDestroy'])
    router.put('/purchase-orders/:purchaseOrder', [AdminPurchaseOrderController, 'update'])
    router.delete('/purchase-orders/:purchaseOrder', [AdminPurchaseOrderController, 'destroy'])

    // Akses: Pengguna & Peran
    router.get('/users', [AdminUserController, 'index'])
    router.post('/users', [AdminUserController, 'store'])
    router.put('/users/:user', [AdminUserController, 'update'])
    router.delete('/users/:user', [AdminUserController, 'destroy'])
    router.get('/roles', [AdminRoleController, 'index'])

    // Pengaturan Domain & Tampilan Dashboard
    router.get('/settings', [AdminSettingController, 'index'])
    router.post('/settings', [AdminSettingController, 'store'])
    router.put('/settings/:setting', [AdminSettingController, 'update'])

    router.get('/dashboard-settings', [AdminDashboardSettingController, 'edit'])
    router.put('/dashboard-settings', [AdminDashboardSettingController, 'update'])
    router.post('/dashboard-settings/reset', [AdminDashboardSettingController, 'reset'])
  })
  .prefix('/admin')
  .use([middleware.auth(), middleware.admin()])

// Admin CTQ Documents (akses oleh admin & role document)
router
  .group(() => {
    router.get('/ctq-documents', [AdminCtqDocumentController, 'index'])
    router.post('/ctq-documents', [AdminCtqDocumentController, 'store'])
    router.get('/ctq-documents/:ctqDocument/edit', [AdminCtqDocumentController, 'edit'])
    router.put('/ctq-documents/:ctqDocument', [AdminCtqDocumentController, 'update'])
    router.delete('/ctq-documents/:ctqDocument', [AdminCtqDocumentController, 'destroy'])
    router.post('/ctq-documents/:ctqDocument/regenerate-token', [
      AdminCtqDocumentController,
      'regenerateToken',
    ])

    router.post('/ctq-documents/:ctqDocument/points', [AdminCtqDocumentController, 'storePoint'])
    router.put('/ctq-document-points/:point', [AdminCtqDocumentController, 'updatePoint'])
    router.delete('/ctq-document-points/:point', [AdminCtqDocumentController, 'destroyPoint'])

    router.post('/ctq-document-points/:point/attachments', [
      AdminCtqDocumentController,
      'storeAttachment',
    ])
    router.put('/ctq-document-points/:point/labels', [
      AdminCtqDocumentController,
      'updateLabelGroup',
    ])
    router.put('/ctq-document-attachments/:attachment', [
      AdminCtqDocumentController,
      'updateAttachment',
    ])
    router.delete('/ctq-document-attachments/:attachment', [
      AdminCtqDocumentController,
      'destroyAttachment',
    ])
  })
  .prefix('/admin')
  .use([middleware.auth(), middleware.documentManager()])

// Portal CTQ Documents (hanya-baca untuk admin, document, dan auditor berizin)
router
  .group(() => {
    router.get('/', [CtqDocumentPortalController, 'index'])
    router
      .get('/:ctqDocument', [CtqDocumentPortalController, 'show'])
      .where('ctqDocument', router.matchers.number())
  })
  .prefix('/ctq-documents')
  .use([middleware.auth(), middleware.documentViewer()])

// RQC Mobile Roving (/rqc/*)
router
  .group(() => {
    router.get('/', [RqcInputController, 'index'])
    router.get('/profil', [RqcInputController, 'profile'])
    router.get('/riwayat', [RqcInputController, 'history'])
    router
      .get('/riwayat/:inspection', [RqcInputController, 'show'])
      .where('inspection', router.matchers.number())
    router
      .get('/riwayat/:inspection/edit', [RqcInputController, 'edit'])
      .where('inspection', router.matchers.number())
    router
      .put('/riwayat/:inspection', [RqcInputController, 'update'])
      .where('inspection', router.matchers.number())
    router
      .post('/riwayat/:inspection', [RqcInputController, 'update'])
      .where('inspection', router.matchers.number())

    router.get('/input/cek-sesi', [RqcInputController, 'checkSession'])
    router
      .get('/input/:model/setup', [RqcInputController, 'setup'])
      .where('model', router.matchers.number())
    router
      .post('/input/:model', [RqcInputController, 'store'])
      .where('model', router.matchers.number())
    router
      .get('/input/:model', [RqcInputController, 'create'])
      .where('model', router.matchers.number())
  })
  .prefix('/rqc')
  .use([middleware.auth(), middleware.roving()])

// Endpoint QR Barcode CTQ Document (wajib login + izin akses dokumen)
router
  .group(() => {
    router.get('/f/:token', [PublicCtqDocumentController, 'downloadFile'])
    router.get('/l/:token', [PublicCtqDocumentController, 'showLabelBundle'])
    router.get('/l/:token/zip', [PublicCtqDocumentController, 'downloadLabelZip'])
    router.get('/m/:token', [PublicCtqDocumentController, 'showBundle'])
    router.get('/m/:token/zip', [PublicCtqDocumentController, 'downloadBundleZip'])
  })
  .prefix('/d')
  .use([middleware.auth(), middleware.documentViewer()])

// Safe local storage serving (/storage/*) — wajib login + otorisasi berbasis folder kanonik
const SAFE_INLINE_IMAGE_EXTS = new Set(['.png', '.jpg', '.jpeg', '.webp', '.gif', '.avif'])

router.get('/storage/*', async ({ params, auth, response }) => {
  const wildcard = Array.isArray(params['*']) ? params['*'].join('/') : String(params['*'] ?? '')
  const safe = StorageService.resolveSafeRelative(wildcard)
  if (!safe) {
    return response.notFound('File tidak ditemukan.')
  }

  const isAuthenticated = await auth.check()
  const user = auth.user
  if (!isAuthenticated || !user || !user.isActive) {
    return response.unauthorized('Silakan login untuk mengakses file ini.')
  }

  const { resolved, normalizedRelative } = safe

  // File impor mentah ERP hanya untuk admin
  if (
    normalizedRelative.startsWith('tqc-imports/') ||
    normalizedRelative.startsWith('rqc-imports/')
  ) {
    if (!user.isAdmin()) {
      return response.forbidden('Akses file impor hanya untuk admin.')
    }
  }

  // File CTQ Document wajib izin akses dokumen + hak akses model
  if (normalizedRelative.startsWith('ctq-documents/')) {
    if (!user.hasDocumentAccess()) {
      return response.forbidden('Akun ini tidak memiliki izin membuka dokumen CTQ.')
    }
    const docIdMatch = normalizedRelative.match(/^ctq-documents\/(\d+)\//)
    if (docIdMatch) {
      const doc = await CtqDocument.query()
        .where('id', Number(docIdMatch[1]))
        .select('id', 'model_id')
        .first()
      if (doc && !(await user.canViewModel(Number(doc.modelId)))) {
        return response.forbidden('Akun ini tidak memiliki akses ke dokumen model tersebut.')
      }
    }
  }

  if (!(await StorageService.exists(normalizedRelative))) {
    return response.notFound('File tidak ditemukan.')
  }

  response.header('Cache-Control', 'private, max-age=3600')
  const ext = path.extname(resolved).toLowerCase()
  if (!SAFE_INLINE_IMAGE_EXTS.has(ext)) {
    return response.attachment(resolved)
  }
  return response.download(resolved)
})

// Dashboard auditor (RQC, TQC, Gabungan)
router
  .group(() => {
    router.get('/', [DashboardController, 'home']).as('home')
    router.get('/dashboard', [DashboardController, 'index']).as('dashboard')
    router
      .get('/dashboard/ctq/:ctqType', [DashboardController, 'ctqType'])
      .where('ctqType', router.matchers.number())
      .as('dashboard.ctq')
    router.get('/dashboard/rqc', [DashboardController, 'rqc']).as('dashboard.rqc')
    router
      .get('/dashboard/defect-ctq', [DashboardController, 'defectCtq'])
      .as('dashboard.defect-ctq')
    router
      .get('/dashboard/rqc/immediate-action', [DashboardController, 'immediateAction'])
      .as('dashboard.rqc.immediate-action')
    router.get('/dashboard/tqc', [DashboardController, 'tqc']).as('dashboard.tqc')
  })
  .use([middleware.auth(), middleware.dashboardAccess()])
