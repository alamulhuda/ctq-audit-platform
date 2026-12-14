import { test } from '@japa/runner'
import db from '@adonisjs/lucid/services/db'
import Area from '#models/area'
import Article from '#models/article'
import CtqType from '#models/ctq_type'
import DashboardSetting from '#models/dashboard_setting'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import ProcessDefect from '#models/process_defect'
import PurchaseOrder from '#models/purchase_order'
import Setting from '#models/setting'
import User from '#models/user'
import UspGroup from '#models/usp_group'
import ArticleCode from '#services/article_code'
import DashboardWidgets from '#services/dashboard_widgets'
import FactoryName from '#services/factory_name'
import ModelSetupService from '#services/model_setup_service'
import PasswordService from '#services/password_service'
import { extractInertiaPage, loginWith, sendReq } from '../support/http_helper.js'

test.group('Fase 4 Master Data, Setup CTQ & Settings Services', (group) => {
  group.each.setup(async () => {
    await db.beginGlobalTransaction()
    return () => db.rollbackGlobalTransaction()
  })

  test('FactoryName and ArticleCode normalize ERP values identically to Laravel', ({ assert }) => {
    assert.equal(FactoryName.key('F1'), 'f1')
    assert.equal(FactoryName.key('Factory 1'), 'f1')
    assert.equal(FactoryName.key('FACTORY-01'), 'f1')
    assert.equal(FactoryName.preferred(['F1', 'Factory 1', 'F1']), 'Factory 1')
    assert.equal(FactoryName.cellKey('F1 - 13'), 'f1-13')
    assert.equal(FactoryName.cellKey('F1_13'), 'f1-13')

    assert.equal(ArticleCode.normalize('  b75806  '), 'B75806')
    assert.isNull(ArticleCode.normalize('   '))
  })

  test('ModelSetupService duplicates processes and defects additively without overwriting', async ({
    assert,
  }) => {
    const source = await Model.create({ name: 'SOURCE MODEL', isActive: true })
    const target = await Model.create({ name: 'TARGET MODEL', isActive: true })
    const area = await Area.create({ name: 'Stitching Test' })
    const ctqType = await CtqType.create({ name: 'CTQ Visual Test' })

    const proc = await ModelProcess.create({
      modelId: source.id,
      areaId: area.id,
      ctqTypeId: ctqType.id,
      name: 'Backstay Stitch',
      qtyCheckDefault: 20,
      isUsp: true,
      sortOrder: 1,
      isActive: true,
    })

    await ProcessDefect.create({
      modelProcessId: proc.id,
      name: 'Skipped Stitch',
      sortOrder: 1,
      isActive: true,
    })

    const firstRun = await ModelSetupService.duplicate(source, target)
    assert.deepEqual(firstRun, {
      processes_created: 1,
      processes_skipped: 0,
      defects_created: 1,
      defects_skipped: 0,
    })

    // Duplikasi kedua harus idempoten (skip yang sudah ada)
    const secondRun = await ModelSetupService.duplicate(source, target)
    assert.deepEqual(secondRun, {
      processes_created: 0,
      processes_skipped: 1,
      defects_created: 0,
      defects_skipped: 1,
    })
  })

  test('DashboardSetting.stored and Setting.set persist cleanly on PostgreSQL', async ({
    assert,
  }) => {
    const dash = await DashboardSetting.stored()
    assert.equal(dash.dailyDefectThreshold, 20)
    assert.equal(dash.weeklyDefectThreshold, 5)
    assert.equal(dash.chartPointWidth, 32)
    assert.deepEqual(
      DashboardWidgets.normalize('summary', ['gauges', 'area_chart', 'trend']),
      ['master_pass_rate', 'daily_pass_rate']
    )

    await Setting.set('rqc_target_sessions', 2)
    assert.equal(await Setting.getValue('rqc_target_sessions', 0), 2)
  })

  test('UspGroupController syncs process_ids safely across create, update, cross-model guard, and delete', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    await User.create({
      nik: 'ADM-USP-4',
      name: 'Admin USP',
      email: 'adm-usp4@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const modelA = await Model.create({ name: 'USP MODEL A', isActive: true })
    const modelB = await Model.create({ name: 'USP MODEL B', isActive: true })
    const area = await Area.create({ name: 'Assembly USP' })
    const ctq = await CtqType.create({ name: 'Bonding USP' })

    const procA1 = await ModelProcess.create({
      modelId: modelA.id,
      areaId: area.id,
      ctqTypeId: ctq.id,
      name: 'Process A1',
      qtyCheckDefault: 20,
      isUsp: false,
      sortOrder: 1,
      isActive: true,
    })
    const procA2 = await ModelProcess.create({
      modelId: modelA.id,
      areaId: area.id,
      ctqTypeId: ctq.id,
      name: 'Process A2',
      qtyCheckDefault: 20,
      isUsp: false,
      sortOrder: 2,
      isActive: true,
    })
    const procB1 = await ModelProcess.create({
      modelId: modelB.id,
      areaId: area.id,
      ctqTypeId: ctq.id,
      name: 'Process B1',
      qtyCheckDefault: 20,
      isUsp: false,
      sortOrder: 1,
      isActive: true,
    })

    const { jar } = await loginWith('ADM-USP-4', 'secret1234')

    // 1. Create USP Group dengan procA1 + coba sisipkan procB1 (model lain -> harus diabaikan!)
    const storeRes = await sendReq(jar, 'POST', '/admin/usp-groups', {
      model_id: modelA.id,
      name: 'Shoes Weight USP',
      sort_order: 1,
      is_active: true,
      process_ids: [procA1.id, procB1.id],
      tqc_defects: [{ defect_name: 'Overweight', defect_code: 'OW1' }],
    })
    assert.equal(storeRes.status, 302)

    const group = await UspGroup.query().where('name', 'Shoes Weight USP').firstOrFail()
    await procA1.refresh()
    await procB1.refresh()
    assert.equal(Number(procA1.uspGroupId), Number(group.id))
    assert.isTrue(Boolean(procA1.isUsp))
    assert.isNull(procB1.uspGroupId)
    assert.isFalse(Boolean(procB1.isUsp))

    // 2. GET /admin/usp-groups mengirim props processes + process_ids
    const idxRes = await sendReq(jar, 'GET', '/admin/usp-groups')
    assert.equal(idxRes.status, 200)
    const page = extractInertiaPage(await idxRes.text())
    assert.isArray(page.props.processes)
    const renderedGroup = page.props.groups.data.find((g: { id: number }) => g.id === group.id)
    assert.deepEqual(renderedGroup.process_ids, [Number(procA1.id)])

    // 3. Update: lepas procA1, pasang procA2
    const updRes = await sendReq(jar, 'PUT', `/admin/usp-groups/${group.id}`, {
      model_id: modelA.id,
      name: 'Shoes Weight USP',
      sort_order: 1,
      is_active: true,
      process_ids: [procA2.id],
      tqc_defects: [],
    })
    assert.equal(updRes.status, 302)

    await procA1.refresh()
    await procA2.refresh()
    assert.isNull(procA1.uspGroupId)
    assert.isFalse(Boolean(procA1.isUsp))
    assert.equal(Number(procA2.uspGroupId), Number(group.id))
    assert.isTrue(Boolean(procA2.isUsp))

    // 4. Delete grup USP -> procA2 dilepas (usp_group_id = null, is_usp = false)
    const delRes = await sendReq(jar, 'DELETE', `/admin/usp-groups/${group.id}`)
    assert.equal(delRes.status, 302)

    await procA2.refresh()
    assert.isNull(procA2.uspGroupId)
    assert.isFalse(Boolean(procA2.isUsp))
  })

  test('ModelProcessController rejects missing or invalid area_id without 500 FK error', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    await User.create({
      nik: 'ADM-PROC-4',
      name: 'Admin Proc',
      email: 'adm-proc4@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const model = await Model.create({ name: 'DURAMO TEST PROC', isActive: true })
    const area = await Area.create({ name: 'Assembly Test' })
    const ctq = await CtqType.create({ name: 'Appearance Test' })

    const { jar } = await loginWith('ADM-PROC-4', 'secret1234')

    // 1. Tambah proses tanpa memilih area (area_id kosong '') -> 302 + error validasi, bukan 500
    const emptyAreaRes = await sendReq(jar, 'POST', '/admin/model-processes', {
      model_id: model.id,
      area_id: '',
      ctq_type_id: ctq.id,
      name: 'Cementing Tanpa Area',
      qty_check_default: 20,
      is_active: true,
    })
    assert.equal(emptyAreaRes.status, 302)

    const editPage1 = await sendReq(jar, 'GET', `/admin/models/${model.id}`)
    assert.equal(editPage1.status, 200)
    const page1 = extractInertiaPage(await editPage1.text())
    assert.isDefined(page1.props.errors?.area_id)

    const createdAfterEmpty = await ModelProcess.query()
      .where('model_id', model.id)
      .where('name', 'Cementing Tanpa Area')
      .first()
    assert.isNull(createdAfterEmpty)

    // 2. Tambah proses dengan area_id tidak ada di DB -> 302 + error validasi, bukan 500 FK
    const missingAreaRes = await sendReq(jar, 'POST', '/admin/model-processes', {
      model_id: model.id,
      area_id: 999999,
      ctq_type_id: ctq.id,
      name: 'Cementing Area Invalid',
      qty_check_default: 20,
      is_active: true,
    })
    assert.equal(missingAreaRes.status, 302)

    const editPage2 = await sendReq(jar, 'GET', `/admin/models/${model.id}`)
    const page2 = extractInertiaPage(await editPage2.text())
    assert.equal(page2.props.errors?.area_id, 'Area yang dipilih tidak ditemukan.')

    // 3. Tambah proses valid -> berhasil dibuat
    const validRes = await sendReq(jar, 'POST', '/admin/model-processes', {
      model_id: model.id,
      area_id: area.id,
      ctq_type_id: ctq.id,
      name: 'Cementing Valid',
      qty_check_default: 20,
      is_active: true,
    })
    assert.equal(validRes.status, 302)

    const proc = await ModelProcess.query()
      .where('model_id', model.id)
      .where('name', 'Cementing Valid')
      .firstOrFail()
    assert.equal(Number(proc.areaId), Number(area.id))

    // 4. Update proses dengan area_id kosong -> 302 + tidak mengubah area_id
    const invalidUpdRes = await sendReq(jar, 'PUT', `/admin/model-processes/${proc.id}`, {
      area_id: '',
      ctq_type_id: ctq.id,
      name: 'Cementing Valid',
      qty_check_default: 20,
      is_active: true,
    })
    assert.equal(invalidUpdRes.status, 302)
    await proc.refresh()
    assert.equal(Number(proc.areaId), Number(area.id))
  })

  test('ArticleController updates model mapping safely without article_model unique violation', async ({
    assert,
  }) => {
    await User.create({
      name: 'Admin Artikel Test',
      nik: 'ADM-ART-4',
      email: 'adm-art4@ctq.test',
      password: await PasswordService.hash('secret1234'),
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const modelA = await Model.create({ name: 'Model Artikel A', isActive: true })
    const modelB = await Model.create({ name: 'Model Artikel B', isActive: true })

    const article = await Article.create({
      code: 'IH8215',
      name: 'Artikel Uji',
      isActive: true,
    })
    await article.related('models').attach([modelA.id])

    const { jar } = await loginWith('ADM-ART-4', 'secret1234')

    // 1. Pindah artikel dari Model A ke Model B -> 302 (tidak 500 duplicate key)
    const moveRes = await sendReq(jar, 'PUT', `/admin/articles/${article.id}`, {
      code: 'IH8215',
      name: 'Artikel Uji Pindah',
      is_active: true,
      model_id: modelB.id,
    })
    assert.equal(moveRes.status, 302)
    await article.load('models')
    assert.deepEqual(
      article.models.map((m) => Number(m.id)),
      [Number(modelB.id)]
    )

    // 2. Simpan ulang dengan model yang sama -> 302 tetap aman
    const sameRes = await sendReq(jar, 'PUT', `/admin/articles/${article.id}`, {
      code: 'IH8215',
      name: 'Artikel Uji Tetap',
      is_active: true,
      model_id: modelB.id,
    })
    assert.equal(sameRes.status, 302)
    await article.load('models')
    assert.deepEqual(
      article.models.map((m) => Number(m.id)),
      [Number(modelB.id)]
    )

    // 3. Lepas pemetaan model (model_id null) -> 302
    const clearRes = await sendReq(jar, 'PUT', `/admin/articles/${article.id}`, {
      code: 'IH8215',
      name: 'Artikel Uji Tanpa Model',
      is_active: true,
      model_id: null,
    })
    assert.equal(clearRes.status, 302)
    await article.load('models')
    assert.equal(article.models.length, 0)

    // 4. Model ID tidak valid -> 302 + error validasi, bukan 500 FK
    const invalidModelRes = await sendReq(jar, 'PUT', `/admin/articles/${article.id}`, {
      code: 'IH8215',
      name: 'Artikel Uji Invalid Model',
      is_active: true,
      model_id: 999999,
    })
    assert.equal(invalidModelRes.status, 302)
    const listPage = await sendReq(jar, 'GET', '/admin/articles')
    const page = extractInertiaPage(await listPage.text())
    assert.equal(page.props.errors?.model_id, 'Model yang dipilih tidak ditemukan.')
  })

  test('PurchaseOrderController bulkDestroy deletes unused POs and skips referenced POs', async ({
    assert,
  }) => {
    const admin = await User.create({
      name: 'Admin PO Bulk',
      nik: 'ADM-PO-4',
      email: 'adm-po4@ctq.test',
      password: await PasswordService.hash('secret1234'),
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const model = await Model.create({ name: 'Model PO Bulk', isActive: true })
    const poFree1 = await PurchaseOrder.create({ poNumber: 'PO-BULK-FREE-1', modelId: model.id })
    const poFree2 = await PurchaseOrder.create({ poNumber: 'PO-BULK-FREE-2', modelId: model.id })
    const poUsed = await PurchaseOrder.create({ poNumber: 'PO-BULK-USED-1', modelId: model.id })

    // Pasang referensi TQC/RQC pada poUsed agar diblokir MasterDeletionService
    const cellRow = await db
      .table('cells')
      .insert({ name: 'F1-BULK-PO', factory: 'Factory 1' })
      .returning('id')
    const cellId = Number(cellRow[0].id)
    await db.table('rqc_inspections').insert({
      user_id: admin.id,
      model_id: model.id,
      cell_id: cellId,
      purchase_order_id: poUsed.id,
      inspected_date: '2026-12-10',
      checking_time: 'Pagi',
      created_at: new Date(),
      updated_at: new Date(),
    })

    const { jar } = await loginWith('ADM-PO-4', 'secret1234')

    // 1. Bulk delete campuran (2 bebas + 1 terpakai) -> 2 terhapus, 1 tetap ada
    const res = await sendReq(jar, 'POST', '/admin/purchase-orders/bulk-destroy', {
      ids: [poFree1.id, poFree2.id, poUsed.id],
    })
    assert.equal(res.status, 302)

    assert.isNull(await PurchaseOrder.find(poFree1.id))
    assert.isNull(await PurchaseOrder.find(poFree2.id))
    assert.isNotNull(await PurchaseOrder.find(poUsed.id))

    // 2. Bulk delete hanya PO terpakai -> tidak terhapus
    const resBlocked = await sendReq(jar, 'POST', '/admin/purchase-orders/bulk-destroy', {
      ids: [poUsed.id],
    })
    assert.equal(resBlocked.status, 302)
    assert.isNotNull(await PurchaseOrder.find(poUsed.id))
  })

  test('ArticleController bulkDestroy deletes unused articles and skips referenced articles', async ({
    assert,
  }) => {
    await User.create({
      name: 'Admin Artikel Bulk',
      nik: 'ADM-ART-BULK',
      email: 'adm-art-bulk@ctq.test',
      password: await PasswordService.hash('secret1234'),
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const model = await Model.create({ name: 'Model Art Bulk', isActive: true })
    const artFree1 = await Article.create({ code: 'ART-BULK-1', isActive: true })
    const artFree2 = await Article.create({ code: 'ART-BULK-2', isActive: true })
    const artUsed = await Article.create({ code: 'ART-BULK-USED', isActive: true })
    await artFree1.related('models').attach([model.id])
    await artUsed.related('models').attach([model.id])

    // Pasang referensi PO pada artUsed agar diblokir MasterDeletionService
    await PurchaseOrder.create({
      poNumber: 'PO-ART-BULK-1',
      modelId: model.id,
      articleId: artUsed.id,
      article: artUsed.code,
    })

    const { jar } = await loginWith('ADM-ART-BULK', 'secret1234')

    // 1. Bulk delete campuran (2 bebas + 1 terpakai) -> 2 terhapus, 1 tetap ada
    const res = await sendReq(jar, 'POST', '/admin/articles/bulk-destroy', {
      ids: [artFree1.id, artFree2.id, artUsed.id],
    })
    assert.equal(res.status, 302)

    assert.isNull(await Article.find(artFree1.id))
    assert.isNull(await Article.find(artFree2.id))
    assert.isNotNull(await Article.find(artUsed.id))

    // 2. Bulk delete hanya artikel terpakai -> tidak terhapus
    const resBlocked = await sendReq(jar, 'POST', '/admin/articles/bulk-destroy', {
      ids: [artUsed.id],
    })
    assert.equal(resBlocked.status, 302)
    assert.isNotNull(await Article.find(artUsed.id))
  })
})
