/*
|--------------------------------------------------------------------------
| Routes file
|--------------------------------------------------------------------------
|
| The routes file is used for defining the HTTP routes.
|
*/

import router from '@adonisjs/core/services/router'
import { middleware } from '#start/kernel'
import StorageService from '#services/storage_service'

const AuthController = () => import('#controllers/auth_controller')
const AdminAreaController = () => import('#controllers/admin/area_controller')
const AdminArticleController = () => import('#controllers/admin/article_controller')
const AdminCellController = () => import('#controllers/admin/cell_controller')
const AdminCtqTypeController = () => import('#controllers/admin/ctq_type_controller')
const AdminDashboardSettingController = () =>
  import('#controllers/admin/dashboard_setting_controller')
const AdminModelController = () => import('#controllers/admin/model_controller')
const AdminModelProcessController = () => import('#controllers/admin/model_process_controller')
const AdminPurchaseOrderController = () => import('#controllers/admin/purchase_order_controller')
const AdminRoleController = () => import('#controllers/admin/role_controller')
const AdminSettingController = () => import('#controllers/admin/setting_controller')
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
    // Setup CTQ: Model, Proses & Defect, Grup USP
    router.get('/models', [AdminModelController, 'index'])
    router.post('/models', [AdminModelController, 'store'])
    router.post('/models/bulk-status', [AdminModelController, 'bulkStatus'])
    router.get('/models/:model', [AdminModelController, 'edit'])
    router.put('/models/:model', [AdminModelController, 'update'])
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
    router.put('/articles/:article', [AdminArticleController, 'update'])
    router.delete('/articles/:article', [AdminArticleController, 'destroy'])

    router.get('/purchase-orders', [AdminPurchaseOrderController, 'index'])
    router.post('/purchase-orders', [AdminPurchaseOrderController, 'store'])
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

// Safe local storage serving (/storage/*) — kompatibel dengan URL foto Laravel
router.get('/storage/*', async ({ params, response }) => {
  const wildcard = Array.isArray(params['*']) ? params['*'].join('/') : String(params['*'] ?? '')
  const resolved = StorageService.resolveSafePath(wildcard)
  if (!resolved || !(await StorageService.exists(wildcard))) {
    return response.notFound('File tidak ditemukan.')
  }
  return response.download(resolved)
})

// Placeholder root redirect (diganti DashboardController di Fase 8)
router.get('/', async ({ auth, response }) => {
  if (await auth.check()) {
    return response.redirect(auth.user!.homePath())
  }
  return response.redirect('/login')
})
