import { test } from '@japa/runner'
import db from '@adonisjs/lucid/services/db'
import bcrypt from 'bcryptjs'
import ActivityLog from '#models/activity_log'
import Model from '#models/model'
import PurchaseOrder from '#models/purchase_order'
import User from '#models/user'
import ActivityLogService from '#services/activity_log_service'
import MasterDeletionService from '#services/master_deletion_service'
import PasswordService from '#services/password_service'
import StorageService from '#services/storage_service'

test.group('Fase 3 Foundation Services & Auth Helpers', (group) => {
  group.each.setup(async () => {
    await db.beginGlobalTransaction()
    return () => db.rollbackGlobalTransaction()
  })

  test('PasswordService verifies both native bcrypt and Laravel $2y$ hashes', async ({
    assert,
  }) => {
    const nativeHash = await PasswordService.hash('secret1234')
    assert.isTrue(await PasswordService.verify('secret1234', nativeHash))
    assert.isFalse(await PasswordService.verify('wrongpass', nativeHash))

    // Simulasikan hash Laravel ($2y$...)
    const standardBcrypt = await bcrypt.hash('laravel-pass', 10)
    const laravelHash = `$2y$${standardBcrypt.slice(4)}`
    assert.isTrue(await PasswordService.verify('laravel-pass', laravelHash))
    assert.isFalse(await PasswordService.verify('other-pass', laravelHash))
  })

  test('User role helpers and homePath match Laravel domain rules', async ({ assert }) => {
    const admin = new User().fill({ role: 'admin', isActive: true })
    const roving = new User().fill({ role: 'roving', isActive: true })
    const docMgr = new User().fill({ role: 'document', isActive: true })
    const auditorDash = new User().fill({
      role: 'auditor',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })
    const auditorDocOnly = new User().fill({
      role: 'auditor',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: true,
    })
    const inactive = new User().fill({ role: 'admin', isActive: false })

    assert.equal(admin.homePath(), '/dashboard')
    assert.isTrue(admin.canAccessPanel())
    assert.isTrue(admin.canManageDocuments())

    assert.equal(roving.homePath(), '/rqc')
    assert.isFalse(roving.hasDashboardAccess())
    assert.isFalse(roving.hasDocumentAccess())

    assert.equal(docMgr.homePath(), '/admin/ctq-documents')
    assert.isTrue(docMgr.canManageDocuments())
    assert.isTrue(docMgr.hasDashboardAccess())
    assert.isFalse(docMgr.canAccessPanel())

    assert.equal(auditorDash.homePath(), '/dashboard')
    assert.equal(auditorDocOnly.homePath(), '/ctq-documents')
    assert.isFalse(auditorDocOnly.hasDashboardAccess())
    assert.isTrue(auditorDocOnly.hasDocumentAccess())

    assert.isFalse(inactive.canAccessPanel())
    assert.isFalse(inactive.hasDashboardAccess())
    assert.isFalse(inactive.canManageDocuments())
  })

  test('ActivityLogService records activity and diffs attributes cleanly', async ({ assert }) => {
    const diff = ActivityLogService.diffAttributes(
      { name: 'Old', password: 'abc', isActive: true },
      { name: 'New', password: 'xyz', isActive: false }
    )
    assert.deepEqual(diff, {
      old: { name: 'Old', isActive: true },
      attributes: { name: 'New', isActive: false },
    })

    const entry = await ActivityLogService.log({
      logName: 'master',
      description: 'Model diperbarui',
      event: 'updated',
      subjectType: 'App\\Models\\Model',
      subjectId: 42,
      properties: diff,
    })

    const saved = await ActivityLog.findOrFail(entry.id)
    assert.equal(saved.event, 'updated')
    assert.deepEqual(saved.properties, diff)
  })

  test('MasterDeletionService blocks deletion when referenced and allows when unused', async ({
    assert,
  }) => {
    const model = await Model.create({ name: 'GAZELLE TEST', isActive: true })
    assert.isTrue(await MasterDeletionService.allowed('model', model.id))
    assert.isNull(await MasterDeletionService.reason('model', model.id))

    await PurchaseOrder.create({
      poNumber: 'PO-DEL-TEST-01',
      modelId: model.id,
    })

    assert.isFalse(await MasterDeletionService.allowed('model', model.id))
    const reason = await MasterDeletionService.reason('model', model.id)
    assert.include(reason!, 'Tidak bisa dihapus: masih dipakai oleh 1 PO.')
  })

  test('StorageService blocks path traversal and resolves valid relative paths', ({ assert }) => {
    assert.isNull(StorageService.resolveSafePath('../.env'))
    assert.isNull(StorageService.resolveSafePath('../../etc/passwd'))
    assert.isNull(StorageService.resolveSafePath('rqc/../../secret.txt'))

    const safe = StorageService.resolveSafePath('rqc-defects/photo.jpg')
    assert.isNotNull(safe)
    assert.include(safe!, 'storage/uploads/rqc-defects/photo.jpg')
    assert.equal(StorageService.publicUrl('rqc-defects/photo.jpg'), '/storage/rqc-defects/photo.jpg')
  })
})
