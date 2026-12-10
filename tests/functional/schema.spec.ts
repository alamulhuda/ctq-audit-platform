import { test } from '@japa/runner'
import db from '@adonisjs/lucid/services/db'
import { DateTime } from 'luxon'
import Area from '#models/area'
import Article from '#models/article'
import Cell from '#models/cell'
import CtqDocument from '#models/ctq_document'
import CtqType from '#models/ctq_type'
import DashboardSetting from '#models/dashboard_setting'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import ProcessDefect from '#models/process_defect'
import PurchaseOrder from '#models/purchase_order'
import RqcInspection from '#models/rqc_inspection'
import TqcDailyCheck from '#models/tqc_daily_check'
import User from '#models/user'

test.group('Fase 2 PostgreSQL Schema & Lucid Models', (group) => {
  group.each.setup(async () => {
    await db.beginGlobalTransaction()
    return () => db.rollbackGlobalTransaction()
  })

  test('can create and relate core master, RQC, TQC, and CTQ document models', async ({
    assert,
  }) => {
    const user = await User.create({
      nik: '9990001',
      name: 'Test Roving',
      email: 'roving.test@example.com',
      password: 'hashed-password',
      role: 'roving',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: false,
    })

    const model = await Model.create({ name: 'SAMBA OG TEST', isActive: true })
    const area = await Area.create({ name: 'Assembly Test' })
    const cell = await Cell.create({ name: 'F1-01', factory: 'Factory 1' })
    const ctqType = await CtqType.create({ name: 'CTQ Visual' })
    const article = await Article.create({ code: 'B75806', name: 'White/Black', isActive: true })

    await model.related('assignedUsers').attach([user.id])
    await model.related('articles').attach([article.id])
    await model.related('cells').attach({ [cell.id]: { is_active: true } })

    const po = await PurchaseOrder.create({
      poNumber: 'MTF-0046039874',
      modelId: model.id,
      articleId: article.id,
      article: article.code,
      qtyOrder: 1200,
    })

    const proc = await ModelProcess.create({
      modelId: model.id,
      areaId: area.id,
      ctqTypeId: ctqType.id,
      name: 'Cementing',
      qtyCheckDefault: 20,
      isUsp: false,
      sortOrder: 1,
      isActive: true,
    })

    const defect = await ProcessDefect.create({
      modelProcessId: proc.id,
      name: 'Bond Gap',
      sortOrder: 1,
      isActive: true,
    })

    const inspection = await RqcInspection.create({
      userId: user.id,
      createdBy: user.id,
      inspectedDate: DateTime.fromISO('2026-12-09'),
      checkingTime: 'MORNING',
      cellId: cell.id,
      modelId: model.id,
      purchaseOrderId: po.id,
    })
    await inspection.related('areas').attach([area.id])

    await TqcDailyCheck.create({
      checkDate: DateTime.fromISO('2026-12-09'),
      cellId: cell.id,
      modelId: model.id,
      targetPerHour: 120,
      hours: 8,
      qtyCheck: 960,
      origin: 'file',
    })

    const doc = await CtqDocument.create({
      modelId: model.id,
      articles: ['B75806', 'B75807'],
      overallStatus: 'DRAFT',
      publicToken: 'a'.repeat(40),
      createdBy: user.id,
    })

    const setting = await DashboardSetting.create({
      dailyDefectThreshold: 20,
      weeklyDefectThreshold: 5,
      chartPointWidth: 32,
      topDefectLimit: 10,
      findingsLimit: 20,
      panelRowLimit: 6,
      summaryWidgets: ['gauges', 'trend'],
      rqcWidgets: ['summary_stats', 'findings'],
    })

    const loadedInspection = await RqcInspection.query()
      .where('id', inspection.id)
      .preload('areas')
      .preload('model')
      .firstOrFail()

    assert.equal(loadedInspection.model.name, 'SAMBA OG TEST')
    assert.lengthOf(loadedInspection.areas, 1)
    assert.equal(defect.name, 'Bond Gap')

    const reloadedDoc = await CtqDocument.findOrFail(doc.id)
    assert.deepEqual(reloadedDoc.articles, ['B75806', 'B75807'])

    const reloadedSetting = await DashboardSetting.findOrFail(setting.id)
    assert.equal(reloadedSetting.dailyDefectThreshold, 20)
    assert.deepEqual(reloadedSetting.summaryWidgets, ['gauges', 'trend'])
  })
})
