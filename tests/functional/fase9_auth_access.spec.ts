import { test } from '@japa/runner'
import crypto from 'node:crypto'
import { DateTime } from 'luxon'
import db from '@adonisjs/lucid/services/db'
import Area from '#models/area'
import Cell from '#models/cell'
import CtqType from '#models/ctq_type'
import Model from '#models/model'
import Notification from '#models/notification'
import PurchaseOrder from '#models/purchase_order'
import RqcInspection from '#models/rqc_inspection'
import User from '#models/user'
import PasswordService from '#services/password_service'
import { loginWith, sendReq } from '../support/http_helper.js'

test.group('Fase 9 Auth, Role Access, Profile & Notifications', (group) => {
  group.each.setup(async () => {
    await db.beginGlobalTransaction()
    return () => db.rollbackGlobalTransaction()
  })

  test('login works via NIK and email, blocks inactive/invalid password, and logout clears session', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    await User.create({
      nik: 'NIK-AUTH-91',
      name: 'Auditor Aktif',
      email: 'auditor91@example.com',
      password: hash,
      role: 'auditor',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    await User.create({
      nik: 'NIK-INACT-92',
      name: 'Auditor Nonaktif',
      email: 'inactive92@example.com',
      password: hash,
      role: 'auditor',
      isActive: false,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    // 1. Login via NIK -> redirect ke / (pilihan model)
    const byNik = await loginWith('NIK-AUTH-91', 'secret1234')
    assert.equal(byNik.res.status, 302)
    assert.equal(byNik.res.headers.get('location'), '/')

    // 2. Logout membersihkan sesi
    const logoutRes = await sendReq(byNik.jar, 'POST', '/logout')
    assert.equal(logoutRes.status, 302)
    assert.equal(logoutRes.headers.get('location'), '/login')

    const afterLogout = await sendReq(byNik.jar, 'GET', '/dashboard')
    assert.equal(afterLogout.status, 401)

    // 3. Login via email
    const byEmail = await loginWith('auditor91@example.com', 'secret1234')
    assert.equal(byEmail.res.status, 302)
    assert.equal(byEmail.res.headers.get('location'), '/')

    // 4. Password salah -> gagal login (tidak terautentikasi)
    const wrongPass = await loginWith('NIK-AUTH-91', 'salah-banget')
    assert.equal(wrongPass.res.status, 302)
    assert.equal((await sendReq(wrongPass.jar, 'GET', '/dashboard')).status, 401)

    // 5. Akun nonaktif -> ditolak login (tidak terautentikasi)
    const inactiveRes = await loginWith('NIK-INACT-92', 'secret1234')
    assert.equal(inactiveRes.res.status, 302)
    assert.equal((await sendReq(inactiveRes.jar, 'GET', '/dashboard')).status, 401)
  })

  test('profile update works for authenticated user and password update is admin-only', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    const auditor = await User.create({
      nik: 'PROF-91',
      name: 'Profil Awal',
      email: 'prof91@example.com',
      password: hash,
      role: 'auditor',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const { jar: auditorJar } = await loginWith('PROF-91', 'secret1234')
    const editRes = await sendReq(auditorJar, 'GET', '/profile')
    assert.equal(editRes.status, 200)

    const patchRes = await sendReq(auditorJar, 'PATCH', '/profile', {
      name: 'Profil Diubah',
      email: 'prof91new@example.com',
    })
    assert.equal(patchRes.status, 302)
    await auditor.refresh()
    assert.equal(auditor.name, 'Profil Diubah')
    assert.equal(auditor.email, 'prof91new@example.com')

    // Non-admin ditolak (403) saat mencoba mengubah kata sandi
    const auditorPassRes = await sendReq(auditorJar, 'PUT', '/password', {
      current_password: 'secret1234',
      password: 'newpassword123',
      password_confirmation: 'newpassword123',
    })
    assert.equal(auditorPassRes.status, 403)
    await auditor.refresh()
    assert.isTrue(await PasswordService.verify('secret1234', auditor.password))

    // Admin diizinkan mengubah kata sandi (302)
    const admin = await User.create({
      nik: 'PROF-ADM-91',
      name: 'Admin Profil',
      email: 'prof-adm91@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
    })
    const { jar: adminJar } = await loginWith('PROF-ADM-91', 'secret1234')
    const adminPassRes = await sendReq(adminJar, 'PUT', '/password', {
      current_password: 'secret1234',
      password: 'newpassword123',
      password_confirmation: 'newpassword123',
    })
    assert.equal(adminPassRes.status, 302)
    await admin.refresh()
    assert.isTrue(await PasswordService.verify('newpassword123', admin.password))
  })

  test('strict role-based access across admin, auditor, roving, and document roles', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    await User.create({
      nik: 'ADM-RBAC-9',
      name: 'Admin RBAC',
      email: 'adm-rbac9@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })
    await User.create({
      nik: 'AUD-RBAC-9',
      name: 'Auditor RBAC',
      email: 'aud-rbac9@example.com',
      password: hash,
      role: 'auditor',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })
    await User.create({
      nik: 'ROV-RBAC-9',
      name: 'Roving RBAC',
      email: 'rov-rbac9@example.com',
      password: hash,
      role: 'roving',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: false,
    })
    await User.create({
      nik: 'DOC-RBAC-9',
      name: 'Doc RBAC',
      email: 'doc-rbac9@example.com',
      password: hash,
      role: 'document',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    // Admin
    const adm = (await loginWith('ADM-RBAC-9', 'secret1234')).jar
    for (const p of [
      '/admin',
      '/admin/users',
      '/admin/rqc-inspections',
      '/admin/tqc-inspections',
      '/admin/tqc-daily-checks',
      '/admin/settings',
      '/admin/dashboard-settings',
      '/admin/ctq-documents',
      '/dashboard',
      '/ctq-documents',
    ]) {
      const r = await sendReq(adm, 'GET', p)
      assert.equal(r.status, 200, `Admin expected 200 on ${p}`)
    }

    // Auditor
    const aud = (await loginWith('AUD-RBAC-9', 'secret1234')).jar
    assert.equal((await sendReq(aud, 'GET', '/dashboard')).status, 200)
    assert.equal((await sendReq(aud, 'GET', '/ctq-documents')).status, 200)
    assert.equal((await sendReq(aud, 'GET', '/admin')).status, 403)
    assert.equal((await sendReq(aud, 'GET', '/admin/users')).status, 403)
    assert.equal((await sendReq(aud, 'GET', '/admin/ctq-documents')).status, 403)
    const audRqc = await sendReq(aud, 'GET', '/rqc')
    assert.equal(audRqc.status, 302)
    assert.equal(audRqc.headers.get('location'), '/')

    // Roving
    const rov = (await loginWith('ROV-RBAC-9', 'secret1234')).jar
    assert.equal((await sendReq(rov, 'GET', '/rqc')).status, 200)
    assert.equal((await sendReq(rov, 'GET', '/admin')).status, 403)
    assert.equal((await sendReq(rov, 'GET', '/ctq-documents')).status, 403)
    const rovDash = await sendReq(rov, 'GET', '/dashboard')
    assert.equal(rovDash.status, 302)
    assert.equal(rovDash.headers.get('location'), '/rqc')

    // Document manager
    const doc = (await loginWith('DOC-RBAC-9', 'secret1234')).jar
    assert.equal((await sendReq(doc, 'GET', '/admin/ctq-documents')).status, 200)
    assert.equal((await sendReq(doc, 'GET', '/dashboard')).status, 200)
    assert.equal((await sendReq(doc, 'GET', '/admin/users')).status, 403)
    assert.equal((await sendReq(doc, 'GET', '/admin/settings')).status, 403)
  })

  test('admin self-protection, user deletion guard, and notifications API work', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    const admin = await User.create({
      nik: 'ADM-SELF-9',
      name: 'Admin Self',
      email: 'adm-self9@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const rovingWithData = await User.create({
      nik: 'ROV-DATA-9',
      name: 'Roving Dengan Data',
      email: 'rov-data9@example.com',
      password: hash,
      role: 'roving',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: false,
    })

    const model = await Model.create({ name: 'MODEL GUARD 9', isActive: true })
    await Area.create({ name: 'Cutting Guard 9' })
    await CtqType.create({ name: 'Visual Guard 9' })
    const cell = await Cell.create({ name: 'F1-G9', factory: 'Factory 1' })
    const po = await PurchaseOrder.create({ poNumber: 'PO-GUARD-9', modelId: model.id })

    await RqcInspection.create({
      userId: rovingWithData.id,
      createdBy: admin.id,
      inspectedDate: DateTime.fromISO('2026-12-09'),
      checkingTime: 'MORNING',
      cellId: cell.id,
      modelId: model.id,
      purchaseOrderId: po.id,
    })

    const { jar } = await loginWith('ADM-SELF-9', 'secret1234')

    // Admin tidak boleh menurunkan peran / menonaktifkan / menghapus diri sendiri
    await sendReq(jar, 'PUT', `/admin/users/${admin.id}`, {
      name: admin.name,
      nik: admin.nik,
      email: admin.email,
      role: 'auditor',
      is_active: true,
    })
    await admin.refresh()
    assert.equal(admin.role, 'admin')

    await sendReq(jar, 'PUT', `/admin/users/${admin.id}`, {
      name: admin.name,
      nik: admin.nik,
      email: admin.email,
      role: 'admin',
      is_active: false,
    })
    await admin.refresh()
    assert.isTrue(Boolean(admin.isActive))

    await sendReq(jar, 'DELETE', `/admin/users/${admin.id}`)
    assert.isNotNull(await User.find(admin.id))

    // User yang punya riwayat RQC tidak boleh dihapus
    await sendReq(jar, 'DELETE', `/admin/users/${rovingWithData.id}`)
    assert.isNotNull(await User.find(rovingWithData.id))

    // Notifikasi admin
    const n1 = await Notification.create({
      id: crypto.randomUUID(),
      type: 'App\\Notifications\\RqcSubmittedNotification',
      notifiableType: 'App\\Models\\User',
      notifiableId: admin.id,
      data: JSON.stringify({
        severity: 'warning',
        event: 'created',
        title: 'Sesi RQC Baru',
        message: 'Ada stop line',
        has_stop_line: true,
      }),
    })
    await Notification.create({
      id: crypto.randomUUID(),
      type: 'App\\Notifications\\RqcSubmittedNotification',
      notifiableType: 'App\\Models\\User',
      notifiableId: admin.id,
      data: JSON.stringify({
        severity: 'info',
        event: 'created',
        title: 'Sesi RQC 2',
        message: 'Info biasa',
      }),
    })

    const listRes = await sendReq(jar, 'GET', '/admin/notifications')
    assert.equal(listRes.status, 200)
    const listJson = (await listRes.json()) as { unread_count: number; items: unknown[] }
    assert.equal(listJson.unread_count, 2)
    assert.lengthOf(listJson.items, 2)

    const readOneRes = await sendReq(jar, 'POST', `/admin/notifications/${n1.id}/read`)
    const readOneJson = (await readOneRes.json()) as { unread_count: number }
    assert.equal(readOneJson.unread_count, 1)

    const readAllRes = await sendReq(jar, 'POST', '/admin/notifications/read-all')
    const readAllJson = (await readAllRes.json()) as { unread_count: number }
    assert.equal(readAllJson.unread_count, 0)
  })
})
