import { test } from '@japa/runner'
import { DateTime } from 'luxon'
import db from '@adonisjs/lucid/services/db'
import env from '#start/env'
import Area from '#models/area'
import Article from '#models/article'
import Cell from '#models/cell'
import CtqType from '#models/ctq_type'
import Model from '#models/model'
import ModelCell from '#models/model_cell'
import ModelProcess from '#models/model_process'
import ProcessDefect from '#models/process_defect'
import PurchaseOrder from '#models/purchase_order'
import RqcInspection from '#models/rqc_inspection'
import RqcItem from '#models/rqc_item'
import RqcItemDefect from '#models/rqc_item_defect'
import TqcDailyCheck from '#models/tqc_daily_check'
import TqcDefect from '#models/tqc_defect'
import TqcImport from '#models/tqc_import'
import TqcInspection from '#models/tqc_inspection'
import User from '#models/user'
import UspGroup from '#models/usp_group'
import UspGroupTqcDefect from '#models/usp_group_tqc_defect'
import AuditDashboardService from '#services/audit_dashboard_service'
import DashboardFilters from '#services/dashboard_filters'
import PasswordService from '#services/password_service'
import TqcDashboardService from '#services/tqc_dashboard_service'

const baseUrl = `http://${env.get('HOST')}:${env.get('PORT')}`

class CookieJar {
  private cookies = new Map<string, string>()

  capture(res: Response) {
    const rawList =
      typeof res.headers.getSetCookie === 'function' ? res.headers.getSetCookie() : []
    for (const raw of rawList) {
      const [pair] = raw.split(';')
      const eqIdx = pair.indexOf('=')
      if (eqIdx === -1) continue
      const name = pair.slice(0, eqIdx).trim()
      const value = pair.slice(eqIdx + 1).trim()
      if (value === '' || value === 'deleted') {
        this.cookies.delete(name)
      } else {
        this.cookies.set(name, value)
      }
    }
  }

  header(): string {
    return [...this.cookies.entries()].map(([k, v]) => `${k}=${v}`).join('; ')
  }

  xsrfToken(): string | null {
    const raw = this.cookies.get('XSRF-TOKEN')
    return raw ? decodeURIComponent(raw) : null
  }
}

async function loginAs(identifier: string, password: string): Promise<CookieJar> {
  const jar = new CookieJar()
  const getLogin = await fetch(`${baseUrl}/login`)
  jar.capture(getLogin)

  const headers: Record<string, string> = {
    'content-type': 'application/json',
    accept: 'application/json',
    cookie: jar.header(),
  }
  const xsrf = jar.xsrfToken()
  if (xsrf) {
    headers['x-xsrf-token'] = xsrf
  }

  const postLogin = await fetch(`${baseUrl}/login`, {
    method: 'POST',
    headers,
    body: JSON.stringify({ email: identifier, password }),
    redirect: 'manual',
  })
  jar.capture(postLogin)

  return jar
}

test.group('Fase 8 Dashboards PostgreSQL Aggregations & Routes', (group) => {
  group.each.setup(async () => {
    await db.beginGlobalTransaction()
    return () => db.rollbackGlobalTransaction()
  })

  test('AuditDashboardService computes active-process sample, Mon-Fri Week 1-5, ModelCellVisibility, findingRows, USP & CTQ', async ({
    assert,
  }) => {
    const roving = await User.create({
      nik: 'ROV-F8-1',
      name: 'Roving F8',
      email: 'rov-f8@example.com',
      password: 'x',
      role: 'roving',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: false,
    })

    const model = await Model.create({ name: 'MODEL F8 AUDIT', isActive: true })
    const area1 = await Area.create({ name: 'Cutting F8' })
    const cell1 = await Cell.create({ name: 'F1-81', factory: 'Factory 1' })
    const cell2 = await Cell.create({ name: 'F1-82', factory: 'Factory 1' })
    const ctqType = await CtqType.create({ name: 'Bonding F8' })
    const po = await PurchaseOrder.create({ poNumber: 'PO-F8-01', modelId: model.id })

    const activeProc = await ModelProcess.create({
      modelId: model.id,
      areaId: area1.id,
      ctqTypeId: ctqType.id,
      name: 'Skiving Active',
      qtyCheckDefault: 20,
      isUsp: true,
      sortOrder: 1,
      isActive: true,
    })
    const inactiveProc = await ModelProcess.create({
      modelId: model.id,
      areaId: area1.id,
      ctqTypeId: ctqType.id,
      name: 'Skiving Inactive',
      qtyCheckDefault: 30,
      isUsp: false,
      sortOrder: 2,
      isActive: false,
    })

    const defect1 = await ProcessDefect.create({
      modelProcessId: activeProc.id,
      name: 'Uneven Skive',
      sortOrder: 1,
      isActive: true,
    })
    const defect2 = await ProcessDefect.create({
      modelProcessId: inactiveProc.id,
      name: 'Old Defect',
      sortOrder: 1,
      isActive: true,
    })

    const uspGroup = await UspGroup.create({
      modelId: model.id,
      name: 'USP Group A',
      sortOrder: 1,
      isActive: true,
    })
    activeProc.uspGroupId = uspGroup.id
    await activeProc.save()

    // Jumat 2026-12-04 (weekday) di cell1 (MORNING)
    const inspFri = await RqcInspection.create({
      userId: roving.id,
      createdBy: roving.id,
      inspectedDate: DateTime.fromISO('2026-12-04'),
      checkingTime: 'MORNING',
      cellId: cell1.id,
      modelId: model.id,
      purchaseOrderId: po.id,
    })
    await inspFri.related('areas').sync([area1.id])

    const itemActive = await RqcItem.create({
      rqcInspectionId: inspFri.id,
      modelProcessId: activeProc.id,
      ctqTypeId: ctqType.id,
      qtyCheck: 20,
      qtyDefect: 2,
      actionPlan: 'Item mirror action',
      photo: 'rqc/mirror-photo.jpg',
    })
    // Item milik proses nonaktif: TIDAK boleh dihitung
    const itemInactive = await RqcItem.create({
      rqcInspectionId: inspFri.id,
      modelProcessId: inactiveProc.id,
      ctqTypeId: ctqType.id,
      qtyCheck: 30,
      qtyDefect: 5,
    })
    await RqcItemDefect.create({
      rqcItemId: itemInactive.id,
      processDefectId: defect2.id,
      qty: 5,
      rootCause: 'x',
      actionPlan: 'y',
    })

    // Item defect dengan detail kosong (uji fallback mirror item-level)
    await RqcItemDefect.create({
      rqcItemId: itemActive.id,
      processDefectId: defect1.id,
      qty: 2,
      rootCause: 'Operator baru',
      actionPlan: null, // fallback ke 'Item mirror action'
      photo: null, // fallback ke 'rqc/mirror-photo.jpg'
    })

    // Sabtu 2026-12-05 (weekend) di cell1 (AFTERNOON) -> masuk DAILY, diabaikan WEEKLY
    const inspSat = await RqcInspection.create({
      userId: roving.id,
      createdBy: roving.id,
      inspectedDate: DateTime.fromISO('2026-12-05'),
      checkingTime: 'AFTERNOON',
      cellId: cell1.id,
      modelId: model.id,
      purchaseOrderId: po.id,
    })
    await RqcItem.create({
      rqcInspectionId: inspSat.id,
      modelProcessId: activeProc.id,
      ctqTypeId: ctqType.id,
      qtyCheck: 20,
      qtyDefect: 0,
    })

    // Senin 2026-12-07 (Week 1) di cell2 (AFTERNOON)
    const inspMon = await RqcInspection.create({
      userId: roving.id,
      createdBy: roving.id,
      inspectedDate: DateTime.fromISO('2026-12-07'),
      checkingTime: 'AFTERNOON',
      cellId: cell2.id,
      modelId: model.id,
      purchaseOrderId: po.id,
    })
    await RqcItem.create({
      rqcInspectionId: inspMon.id,
      modelProcessId: activeProc.id,
      ctqTypeId: ctqType.id,
      qtyCheck: 20,
      qtyDefect: 0,
    })

    // DAILY: 3 sesi x 20 = 60 sample, 2 defect (proses nonaktif 30/5 diabaikan)
    const dailyFilters = DashboardFilters.forDates(
      DateTime.fromISO('2026-12-01'),
      DateTime.fromISO('2026-12-10'),
      'daily',
      model.id
    )
    const dailySummary = await AuditDashboardService.summary(dailyFilters)
    assert.equal(dailySummary.sessions, 3)
    assert.equal(dailySummary.sample, 60)
    assert.equal(dailySummary.defect, 2)
    assert.approximately(dailySummary.defect_rate!, 2 / 60, 0.0001)

    // WEEKLY: Sabtu 2026-12-05 diabaikan -> sisa Jumat + Senin = 40 sample, 2 defect
    const weeklyFilters = dailyFilters.withPeriod('weekly')
    const weeklySummary = await AuditDashboardService.summary(weeklyFilters)
    assert.equal(weeklySummary.sessions, 2)
    assert.equal(weeklySummary.sample, 40)
    assert.equal(weeklySummary.defect, 2)

    const weeklySeries = await AuditDashboardService.series(weeklyFilters, 'weekly')
    // Range 1-10 Des memiliki Week 1 (1-7 Des, key 2026-12-01) dan Week 2 (8-14 Des, key 2026-12-08)
    assert.isAtLeast(weeklySeries.length, 2)
    assert.equal(weeklySeries[0].key, '2026-12-01')
    assert.equal(weeklySeries[0].label, 'Week 1')
    assert.equal(weeklySeries[0].sample, 40)

    // Checking time breakdown
    const checkingTimes = await AuditDashboardService.checkingTimeBreakdown(
      dailyFilters,
      model.id,
      area1.id
    )
    const morning = checkingTimes.find((c) => c.value === 'MORNING')!
    const afternoon = checkingTimes.find((c) => c.value === 'AFTERNOON')!
    assert.equal(morning.label, 'Morning')
    assert.equal(morning.sample, 20)
    assert.equal(morning.defect, 2)
    assert.equal(afternoon.label, 'Afternoon')
    assert.equal(afternoon.sample, 40)
    assert.equal(afternoon.defect, 0)

    // findingRows + legacy mirror fallback
    const findings = await AuditDashboardService.findingRows(dailyFilters)
    assert.lengthOf(findings, 1)
    assert.equal(findings[0].defect, 'Uneven Skive')
    assert.equal(findings[0].action_plan, 'Item mirror action')
    assert.equal(findings[0].photo_url, '/storage/rqc/mirror-photo.jpg')

    // USP summary & defect rates (dengan fallback NO DEFECT)
    const uspDefects = await AuditDashboardService.uspDefectRates(dailyFilters, [activeProc.id])
    assert.isTrue(uspDefects.some((d) => d.name === 'Uneven Skive' && d.qty === 2))
    assert.isTrue(uspDefects.some((d) => d.name === 'NO DEFECT' && d.qty === 0))

    // CTQ Type breakdown
    const ctqBreakdown = await AuditDashboardService.ctqTypeBreakdown(dailyFilters, model.id)
    assert.lengthOf(ctqBreakdown, 1)
    assert.equal(ctqBreakdown[0].name, 'Bonding F8')
    assert.equal(ctqBreakdown[0].sample, 60)

    // ModelCellVisibility: hanya cell2 aktif -> cell1 disembunyikan (20 sample, 0 defect)
    await ModelCell.create({ modelId: model.id, cellId: cell1.id, isActive: false })
    await ModelCell.create({ modelId: model.id, cellId: cell2.id, isActive: true })

    const visibleSummary = await AuditDashboardService.summary(dailyFilters)
    assert.equal(visibleSummary.sessions, 1)
    assert.equal(visibleSummary.sample, 20)
    assert.equal(visibleSummary.defect, 0)

    // Jika semua cell nonaktif -> 0 tanpa SQL error
    await ModelCell.query().where('model_id', model.id).update({ is_active: false })
    const emptySummary = await AuditDashboardService.summary(dailyFilters)
    assert.equal(emptySummary.sample, 0)
    assert.equal(emptySummary.defect, 0)
    assert.isNull(emptySummary.pass_rate)
  })

  test('TqcDashboardService uses tqc_daily_checks denominator, Mon-Fri filter, and area/defect breakdowns', async ({
    assert,
  }) => {
    const admin = await User.create({
      nik: 'ADM-F8-TQC',
      name: 'Admin TQC',
      email: 'adm-tqc-f8@example.com',
      password: 'x',
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const model = await Model.create({ name: 'MODEL TQC F8', isActive: true })
    const cell = await Cell.create({ name: 'F1-83', factory: 'Factory 1' })
    const article = await Article.create({ code: 'ART-F8', isActive: true })
    await article.related('models').attach([model.id])
    const po = await PurchaseOrder.create({
      poNumber: 'PO-TQC-F8',
      modelId: model.id,
      articleId: article.id,
    })

    const imp = await TqcImport.create({
      userId: admin.id,
      fileName: 'tqc-f8.xlsx',
      status: 'completed',
      rowsRead: 2,
      rowsImported: 2,
      rowsCreated: 2,
      rowsSkipped: 0,
      rowsFailed: 0,
      defectQty: 12,
    })

    // Kalender produksi Jumat 2026-12-04: 960, Sabtu 2026-12-05: 960
    await TqcDailyCheck.create({
      checkDate: DateTime.fromISO('2026-12-04'),
      cellId: cell.id,
      modelId: model.id,
      targetPerHour: 120,
      hours: 8,
      qtyCheck: 960,
      origin: 'file',
    })
    await TqcDailyCheck.create({
      checkDate: DateTime.fromISO('2026-12-05'),
      cellId: cell.id,
      modelId: model.id,
      targetPerHour: 120,
      hours: 8,
      qtyCheck: 960,
      origin: 'file',
    })

    // Inspeksi TQC
    const inspFri = await TqcInspection.create({
      tqcImportId: imp.id,
      inspectedDate: DateTime.fromISO('2026-12-04'),
      timeStart: 'A007',
      cellId: cell.id,
      purchaseOrderId: po.id,
      articleId: article.id,
      category: 'Assembly',
    })
    await TqcDefect.create({
      tqcInspectionId: inspFri.id,
      defectName: 'Dirty',
      defectCode: 'D01',
      qty: 12,
    })

    const inspSat = await TqcInspection.create({
      tqcImportId: imp.id,
      inspectedDate: DateTime.fromISO('2026-12-05'),
      timeStart: 'A008',
      cellId: cell.id,
      purchaseOrderId: po.id,
      articleId: article.id,
      category: 'Assembly',
    })
    await TqcDefect.create({
      tqcInspectionId: inspSat.id,
      defectName: 'Dirty',
      defectCode: 'D01',
      qty: 4,
    })

    const dailyFilters = DashboardFilters.forDates(
      DateTime.fromISO('2026-12-01'),
      DateTime.fromISO('2026-12-10'),
      'daily',
      model.id
    )
    const dailySummary = await TqcDashboardService.summary(dailyFilters)
    assert.equal(dailySummary.sample, 1920) // 2 x 960 dari kalender
    assert.equal(dailySummary.defect, 16)
    assert.approximately(dailySummary.defect_rate!, 16 / 1920, 0.0001)

    // Weekly excludes Sabtu 2026-12-05
    const weeklySummary = await TqcDashboardService.summary(dailyFilters.withPeriod('weekly'))
    assert.equal(weeklySummary.sample, 960)
    assert.equal(weeklySummary.defect, 12)

    const areas = await TqcDashboardService.areaBreakdown(dailyFilters)
    assert.lengthOf(areas, 1)
    assert.equal(areas[0].name, 'Assembly')
    assert.equal(areas[0].defect, 16)

    const mapped = await TqcDashboardService.summaryForDefects(dailyFilters, ['  dirty  '])
    assert.equal(mapped.defect, 16)
    assert.isTrue(mapped.mapped)
  })

  test('Dashboard HTTP routes enforce role access and render expected Inertia pages', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    await User.create({
      nik: 'ADM-HTTP-8',
      name: 'Admin HTTP 8',
      email: 'adm-http-8@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })
    await User.create({
      nik: 'AUD-HTTP-8',
      name: 'Auditor HTTP 8',
      email: 'aud-http-8@example.com',
      password: hash,
      role: 'auditor',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })
    await User.create({
      nik: 'ROV-HTTP-8',
      name: 'Roving HTTP 8',
      email: 'rov-http-8@example.com',
      password: hash,
      role: 'roving',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: false,
    })

    const model = await Model.create({ name: 'HTTP ROUTE MODEL', isActive: true })
    const area = await Area.create({ name: 'Assembly HTTP' })
    const ctqType = await CtqType.create({ name: 'Stitching HTTP' })
    const proc = await ModelProcess.create({
      modelId: model.id,
      areaId: area.id,
      ctqTypeId: ctqType.id,
      name: 'Backseam HTTP',
      qtyCheckDefault: 20,
      isUsp: true,
      sortOrder: 1,
      isActive: true,
    })
    const uspGroup = await UspGroup.create({
      modelId: model.id,
      name: 'USP HTTP',
      sortOrder: 1,
      isActive: true,
    })
    proc.uspGroupId = uspGroup.id
    await proc.save()
    await UspGroupTqcDefect.create({
      uspGroupId: uspGroup.id,
      defectName: 'Open Stitch',
      defectCode: 'OS',
    })

    // 1. Admin dapat mengakses semua halaman dashboard auditor + admin dashboard
    const adminJar = await loginAs('ADM-HTTP-8', 'secret1234')
    const adminPages: Array<[string, string]> = [
      ['/', 'Dashboard/Home'],
      [`/dashboard?model_id=${model.id}`, 'Dashboard'],
      [`/dashboard/rqc?model_id=${model.id}`, 'Dashboard/Rqc'],
      [`/dashboard/tqc?model_id=${model.id}`, 'Dashboard/Tqc'],
      [`/dashboard/defect-ctq?model_id=${model.id}`, 'Dashboard/DefectCtq'],
      [`/dashboard/rqc/immediate-action?model_id=${model.id}`, 'Dashboard/ImmediateAction'],
      [`/dashboard/ctq/${ctqType.id}?model_id=${model.id}`, 'Dashboard/CtqType'],
      ['/admin', 'Admin/Dashboard'],
    ]

    for (const [urlPath, component] of adminPages) {
      const res = await fetch(`${baseUrl}${urlPath}`, {
        headers: { cookie: adminJar.header() },
        redirect: 'manual',
      })
      const body = await res.text()
      assert.equal(res.status, 200, `Expected 200 on ${urlPath}, got ${res.status}`)
      assert.include(body, component)
    }

    // 2. Auditor dapat mengakses /dashboard, ditolak 403 di /admin
    const auditorJar = await loginAs('AUD-HTTP-8', 'secret1234')
    const audDash = await fetch(`${baseUrl}/dashboard?model_id=${model.id}`, {
      headers: { cookie: auditorJar.header() },
      redirect: 'manual',
    })
    assert.equal(audDash.status, 200)

    const audAdmin = await fetch(`${baseUrl}/admin`, {
      headers: { cookie: auditorJar.header() },
      redirect: 'manual',
    })
    assert.equal(audAdmin.status, 403)

    // 3. Roving dialihkan ke /rqc saat mengakses /dashboard
    const rovingJar = await loginAs('ROV-HTTP-8', 'secret1234')
    const rovDash = await fetch(`${baseUrl}/dashboard`, {
      headers: { cookie: rovingJar.header() },
      redirect: 'manual',
    })
    assert.equal(rovDash.status, 302)
    assert.include(rovDash.headers.get('location') ?? '', '/rqc')
  })

  test('Admin Dashboard todayRovings lists active roving users, sessions, defect rate, status, and respects filters', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    const today = DateTime.now().startOf('day')
    const yesterday = today.minus({ days: 1 })

    await User.create({
      nik: 'ADM-ROV-STAT',
      name: 'Admin Monitor',
      email: 'adm-rov-stat@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
    })
    await User.create({
      nik: 'AUD-ROV-STAT',
      name: 'Auditor Monitor',
      email: 'aud-rov-stat@example.com',
      password: hash,
      role: 'auditor',
      isActive: true,
    })
    await User.create({
      nik: 'ROV-INACTIVE',
      name: 'Roving Nonaktif',
      email: 'rov-inactive@example.com',
      password: hash,
      role: 'roving',
      isActive: false,
    })

    const rovZero = await User.create({
      nik: 'ROV-001',
      name: 'Roving Alpha',
      email: 'rov-alpha@example.com',
      password: hash,
      role: 'roving',
      isActive: true,
    })
    const rovPartial = await User.create({
      nik: 'ROV-002',
      name: 'Roving Beta',
      email: 'rov-beta@example.com',
      password: hash,
      role: 'roving',
      isActive: true,
    })
    const rovFull = await User.create({
      nik: 'ROV-003',
      name: 'Roving Charlie',
      email: 'rov-charlie@example.com',
      password: hash,
      role: 'roving',
      isActive: true,
    })

    const model1 = await Model.create({ name: 'MODEL-ROV-1', isActive: true })
    const model2 = await Model.create({ name: 'MODEL-ROV-2', isActive: true })
    const area = await Area.create({ name: 'Sewing Rov' })
    const ctqType = await CtqType.create({ name: 'CTQ Rov' })
    const cell1 = await Cell.create({ name: 'F1-01', factory: 'Factory 1' })
    const cell2 = await Cell.create({ name: 'F1-02', factory: 'Factory 1' })
    const po = await PurchaseOrder.create({ poNumber: 'PO-ROV-1', modelId: model1.id })
    const proc = await ModelProcess.create({
      modelId: model1.id,
      areaId: area.id,
      ctqTypeId: ctqType.id,
      name: 'Stitching Rov',
      qtyCheckDefault: 20,
      sortOrder: 1,
      isActive: true,
    })

    // Roving Beta: 1 session today (20 check, 2 defect => 10%, Sebagian)
    const inspBeta = await RqcInspection.create({
      userId: rovPartial.id,
      inspectedDate: today,
      checkingTime: 'Pagi',
      cellId: cell1.id,
      modelId: model1.id,
      purchaseOrderId: po.id,
    })
    await RqcItem.create({
      rqcInspectionId: inspBeta.id,
      modelProcessId: proc.id,
      ctqTypeId: ctqType.id,
      qtyCheck: 20,
      qtyDefect: 2,
    })

    // Roving Charlie: 2 sessions today (40 check, 10 defect => 25% > 20%, Lengkap) + 1 yesterday (ignored)
    const inspCharlie1 = await RqcInspection.create({
      userId: rovFull.id,
      inspectedDate: today,
      checkingTime: 'Pagi',
      cellId: cell1.id,
      modelId: model1.id,
      purchaseOrderId: po.id,
    })
    await RqcItem.create({
      rqcInspectionId: inspCharlie1.id,
      modelProcessId: proc.id,
      ctqTypeId: ctqType.id,
      qtyCheck: 20,
      qtyDefect: 4,
    })

    const inspCharlie2 = await RqcInspection.create({
      userId: rovFull.id,
      inspectedDate: today,
      checkingTime: 'Sore',
      cellId: cell1.id,
      modelId: model1.id,
      purchaseOrderId: po.id,
    })
    await RqcItem.create({
      rqcInspectionId: inspCharlie2.id,
      modelProcessId: proc.id,
      ctqTypeId: ctqType.id,
      qtyCheck: 20,
      qtyDefect: 6,
    })

    const inspCharlieYesterday = await RqcInspection.create({
      userId: rovFull.id,
      inspectedDate: yesterday,
      checkingTime: 'Pagi',
      cellId: cell1.id,
      modelId: model1.id,
      purchaseOrderId: po.id,
    })
    await RqcItem.create({
      rqcInspectionId: inspCharlieYesterday.id,
      modelProcessId: proc.id,
      ctqTypeId: ctqType.id,
      qtyCheck: 20,
      qtyDefect: 10,
    })

    const adminJar = await loginAs('ADM-ROV-STAT', 'secret1234')

    const parseInertiaPage = async (urlPath: string) => {
      const res = await fetch(`${baseUrl}${urlPath}`, {
        headers: { cookie: adminJar.header() },
        redirect: 'manual',
      })
      assert.equal(res.status, 200)
      const html = await res.text()
      const match = html.match(/data-page="([^"]+)"/)
      assert.isNotNull(match, 'Expected Inertia data-page attribute')
      const decoded = match![1]
        .replace(/&quot;/g, '"')
        .replace(/&#39;/g, "'")
        .replace(/&amp;/g, '&')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
      return JSON.parse(decoded)
    }

    // 1. Unfiltered /admin
    const page = await parseInertiaPage('/admin')
    assert.equal(page.component, 'Admin/Dashboard')
    const tr = page.props.todayRovings
    assert.equal(tr.without_input, 1)
    assert.lengthOf(tr.rows, 3)

    // Ordered by sessions asc: Roving Alpha (0), Roving Beta (1), Roving Charlie (2)
    assert.deepEqual(
      tr.rows.map((r: any) => ({
        id: r.id,
        name: r.name,
        nik: r.nik,
        sessions: r.sessions,
        defect_rate: r.defect_rate,
        over_threshold: r.over_threshold,
        status: r.status,
      })),
      [
        {
          id: Number(rovZero.id),
          name: 'Roving Alpha',
          nik: 'ROV-001',
          sessions: 0,
          defect_rate: null,
          over_threshold: false,
          status: 'Belum input',
        },
        {
          id: Number(rovPartial.id),
          name: 'Roving Beta',
          nik: 'ROV-002',
          sessions: 1,
          defect_rate: 10,
          over_threshold: false,
          status: 'Sebagian',
        },
        {
          id: Number(rovFull.id),
          name: 'Roving Charlie',
          nik: 'ROV-003',
          sessions: 2,
          defect_rate: 25,
          over_threshold: true,
          status: 'Lengkap',
        },
      ]
    )

    // 2. Filtered by model2 (no sessions for model2) => all 3 roving show 0 sessions
    const pageModel2 = await parseInertiaPage(`/admin?model_id=${model2.id}`)
    assert.equal(pageModel2.props.todayRovings.without_input, 3)
    assert.isTrue(pageModel2.props.todayRovings.rows.every((r: any) => r.sessions === 0))

    // 3. Filtered by cell2 (no sessions for cell2) => all 3 roving show 0 sessions
    const pageCell2 = await parseInertiaPage(`/admin?cell_id=${cell2.id}`)
    assert.equal(pageCell2.props.todayRovings.without_input, 3)
    assert.isTrue(pageCell2.props.todayRovings.rows.every((r: any) => r.sessions === 0))
  })
})
