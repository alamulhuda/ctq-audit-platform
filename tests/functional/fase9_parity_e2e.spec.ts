import { test } from '@japa/runner'
import db from '@adonisjs/lucid/services/db'
import fs from 'node:fs/promises'
import path from 'node:path'
import os from 'node:os'
import Area from '#models/area'
import Article from '#models/article'
import Cell from '#models/cell'
import CtqType from '#models/ctq_type'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import ProcessDefect from '#models/process_defect'
import PurchaseOrder from '#models/purchase_order'
import RqcInspection from '#models/rqc_inspection'
import RqcItemDefect from '#models/rqc_item_defect'
import TqcDailyCheck from '#models/tqc_daily_check'
import TqcDefect from '#models/tqc_defect'
import User from '#models/user'
import AuditDashboardService from '#services/audit_dashboard_service'
import PasswordService from '#services/password_service'
import RqcImportService from '#services/rqc_import_service'
import StorageService from '#services/storage_service'
import { baseUrl, extractInertiaPage, loginWith, sendReq } from '../support/http_helper.js'

test.group('Fase 9 End-to-End Workflows & Mathematical Parity', (group) => {
  group.each.setup(async () => {
    await db.beginGlobalTransaction()
    return () => db.rollbackGlobalTransaction()
  })

  test('RQC HTTP input, edit, admin on-behalf creation, XLSX export, and RqcImportService parity', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    const admin = await User.create({
      nik: 'ADM-E2E-9',
      name: 'Admin E2E',
      email: 'adm-e2e9@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })
    const roving = await User.create({
      nik: 'ROV-E2E-9',
      name: 'Roving E2E',
      email: 'rov-e2e9@example.com',
      password: hash,
      role: 'roving',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: false,
    })

    const model = await Model.create({ name: 'SAMBA PARITY 9', isActive: true })
    await roving.related('assignedModels').attach([model.id])

    const area1 = await Area.create({ name: 'Cutting E2E' })
    const area2 = await Area.create({ name: 'Stitching E2E' })
    const cell = await Cell.create({ name: 'F1-E2E', factory: 'Factory 1' })
    const ctq = await CtqType.create({ name: 'Visual E2E' })
    const po = await PurchaseOrder.create({ poNumber: 'PO-E2E-09', modelId: model.id })

    const proc1 = await ModelProcess.create({
      modelId: model.id,
      areaId: area1.id,
      ctqTypeId: ctq.id,
      name: 'Cutting Toe',
      qtyCheckDefault: 20,
      isUsp: true,
      sortOrder: 1,
      isActive: true,
    })
    const proc2 = await ModelProcess.create({
      modelId: model.id,
      areaId: area2.id,
      ctqTypeId: ctq.id,
      name: 'Stitching Quarter',
      qtyCheckDefault: 20,
      isUsp: false,
      sortOrder: 1,
      isActive: true,
    })
    const def1 = await ProcessDefect.create({
      modelProcessId: proc1.id,
      name: 'Ragged Edge',
      sortOrder: 1,
      isActive: true,
    })

    // 1. Roving HTTP flow: GET /rqc, cek-sesi, POST /rqc/input/:model, PUT /rqc/riwayat/:id
    const rovJar = (await loginWith('ROV-E2E-9', 'secret1234')).jar
    assert.equal((await sendReq(rovJar, 'GET', '/rqc')).status, 200)
    assert.equal((await sendReq(rovJar, 'GET', `/rqc/input/${model.id}`)).status, 200)

    const cekBefore = await sendReq(
      rovJar,
      'GET',
      `/rqc/input/cek-sesi?inspected_date=2026-12-08&checking_time=MORNING&cell_id=${cell.id}`
    )
    assert.equal(cekBefore.status, 200)
    assert.isFalse(((await cekBefore.json()) as { exists: boolean }).exists)

    const storeRes = await sendReq(rovJar, 'POST', `/rqc/input/${model.id}`, {
      inspected_date: '2026-12-08',
      checking_time: 'MORNING',
      cell_id: cell.id,
      purchase_order_id: po.id,
      area_ids: [area1.id, area2.id],
      items: [
        {
          model_process_id: proc1.id,
          defects: [
            {
              process_defect_id: def1.id,
              qty: 3,
              root_cause: 'Pisau tumpul',
              action_plan: 'Asah pisau',
              stop_line_duration: '5 menit',
            },
          ],
        },
        { model_process_id: proc2.id, defects: [] },
      ],
    })
    assert.equal(storeRes.status, 302)
    assert.equal(storeRes.headers.get('location'), '/rqc/riwayat')

    const createdInsp = await RqcInspection.query()
      .where('user_id', roving.id)
      .where('cell_id', cell.id)
      .firstOrFail()

    // Roving koreksi sesi: ubah checking_time ke AFTERNOON & hapus area2
    const updateRes = await sendReq(rovJar, 'PUT', `/rqc/riwayat/${createdInsp.id}`, {
      checking_time: 'AFTERNOON',
      cell_id: cell.id,
      purchase_order_id: po.id,
      area_ids: [area1.id],
      items: [
        {
          model_process_id: proc1.id,
          defects: [
            {
              process_defect_id: def1.id,
              qty: 2,
              root_cause: 'Pisau tumpul',
              action_plan: 'Asah pisau',
            },
          ],
        },
      ],
    })
    assert.equal(updateRes.status, 302)
    await createdInsp.refresh()
    assert.equal(createdInsp.checkingTime, 'AFTERNOON')

    // 2. Admin input atas nama roving + XLSX export
    const admJar = (await loginWith('ADM-E2E-9', 'secret1234')).jar
    const adminStore = await sendReq(admJar, 'POST', '/admin/rqc-inspections', {
      user_id: roving.id,
      inspected_date: '2026-12-08',
      checking_time: 'MORNING',
      cell_id: cell.id,
      model_id: model.id,
      purchase_order_id: po.id,
      area_ids: [area1.id],
      items: [
        {
          model_process_id: proc1.id,
          defects: [],
        },
      ],
    })
    assert.equal(adminStore.status, 302)

    const adminCreated = await RqcInspection.query()
      .where('user_id', roving.id)
      .where('checking_time', 'MORNING')
      .firstOrFail()
    assert.equal(Number(adminCreated.createdBy), Number(admin.id))

    const exportRes = await sendReq(admJar, 'GET', '/admin/rqc-inspections/export-xlsx')
    assert.equal(exportRes.status, 200)
    const xlsxBuf = Buffer.from(await exportRes.arrayBuffer())
    assert.equal(xlsxBuf[0], 0x50) // 'P'
    assert.equal(xlsxBuf[1], 0x4b) // 'K'

    // 3. RqcImportService idempotent CSV import
    const tmpCsv = path.join(os.tmpdir(), `rqc-e2e-${Date.now()}.csv`)
    await fs.writeFile(
      tmpCsv,
      [
        'Tanggal,Waktu,Cell,Model,Area,PO,Article,Qty Order,Roving (NIK/Nama),Catatan,Proses,Defect,Qty Defect,Root Cause,Action Plan,Stop Line,Corrective',
        '2026-12-09,Pagi,F1-E2E,SAMBA PARITY 9,Cutting E2E,PO-E2E-09,ART-9,100,ROV-E2E-9,,Cutting Toe,Ragged Edge,1,Material keras,Ganti mata pisau,,',
      ].join('\n'),
      'utf8'
    )
    try {
      const preview1 = await RqcImportService.preview(tmpCsv)
      assert.equal(preview1.sessions_ready, 1)
      assert.equal(preview1.defect_qty, 1)

      const import1 = await RqcImportService.import(tmpCsv, 'rqc-e2e.csv', admin)
      assert.equal(import1.sessions_created, 1)

      // Impor ulang file sama -> skipped (idempoten)
      const import2 = await RqcImportService.import(tmpCsv, 'rqc-e2e.csv', admin)
      assert.equal(import2.sessions_created, 0)
      assert.equal(import2.sessions_skipped, 1)
    } finally {
      await fs.unlink(tmpCsv).catch(() => {})
    }
  })

  test('TQC HTTP manual defect + calendar sync + Dashboard Master 50:50 & Combined mathematical parity', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    await User.create({
      nik: 'ADM-PAR-9',
      name: 'Admin Parity',
      email: 'adm-par9@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })
    const restrictedAuditor = await User.create({
      nik: 'AUD-RES-9',
      name: 'Auditor Restricted',
      email: 'aud-res9@example.com',
      password: hash,
      role: 'auditor',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })
    const roving = await User.create({
      nik: 'ROV-PAR-9',
      name: 'Roving Parity',
      email: 'rov-par9@example.com',
      password: hash,
      role: 'roving',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: false,
    })

    const modelA = await Model.create({ name: 'PARITY ALPHA', isActive: true })
    const modelB = await Model.create({ name: 'PARITY BETA', isActive: true })
    await roving.related('assignedModels').attach([modelA.id])
    await restrictedAuditor.related('assignedModels').attach([modelA.id])

    const area = await Area.create({ name: 'Assembly Parity' })
    const cell = await Cell.create({ name: 'F1-PAR', factory: 'Factory 1' })
    const ctq = await CtqType.create({ name: 'Bond Parity' })
    const article = await Article.create({ code: 'ART-PAR9', isActive: true })
    await article.related('models').attach([modelA.id])
    const po = await PurchaseOrder.create({
      poNumber: 'PO-PAR-9',
      modelId: modelA.id,
      articleId: article.id,
    })

    const proc = await ModelProcess.create({
      modelId: modelA.id,
      areaId: area.id,
      ctqTypeId: ctq.id,
      name: 'Cementing Sole',
      qtyCheckDefault: 20,
      isUsp: true,
      sortOrder: 1,
      isActive: true,
    })
    const def = await ProcessDefect.create({
      modelProcessId: proc.id,
      name: 'Open Bond',
      sortOrder: 1,
      isActive: true,
    })

    const admJar = (await loginWith('ADM-PAR-9', 'secret1234')).jar

    // 1. Input 2 sesi RQC pada 2 hari kerja berbeda (Senin 2026-12-07 & Selasa 2026-12-08):
    // Sesi 1: 20 sample, 2 defect (10% daily -> pass 90%)
    // Sesi 2: 20 sample, 4 defect (20% daily -> pass 80%)
    // Total RQC = 40 sample, 6 defect => defect_rate = 6/40 = 0.15, pass_rate = 0.85
    await sendReq(admJar, 'POST', '/admin/rqc-inspections', {
      user_id: roving.id,
      inspected_date: '2026-12-07',
      checking_time: 'MORNING',
      cell_id: cell.id,
      model_id: modelA.id,
      purchase_order_id: po.id,
      area_ids: [area.id],
      items: [
        {
          model_process_id: proc.id,
          defects: [
            {
              process_defect_id: def.id,
              qty: 2,
              root_cause: 'Suhu rendah',
              action_plan: 'Naikkan suhu',
            },
          ],
        },
      ],
    })
    await sendReq(admJar, 'POST', '/admin/rqc-inspections', {
      user_id: roving.id,
      inspected_date: '2026-12-08',
      checking_time: 'MORNING',
      cell_id: cell.id,
      model_id: modelA.id,
      purchase_order_id: po.id,
      area_ids: [area.id],
      items: [
        {
          model_process_id: proc.id,
          defects: [
            {
              process_defect_id: def.id,
              qty: 4,
              root_cause: 'Lem tipis',
              action_plan: 'Cek nozzle',
            },
          ],
        },
      ],
    })

    // 2. Tambah defect TQC manual via HTTP POST /admin/tqc-inspections pada 2026-12-07 (24 defect)
    // lalu sync kalender -> 1 hari kalender = 960 sample => TQC pass_rate = 1 - 24/960 = 0.975
    const tqcCreate = await sendReq(admJar, 'POST', '/admin/tqc-inspections', {
      inspected_date: '2026-12-07',
      time_start: 'A008',
      cell_id: cell.id,
      purchase_order_id: po.id,
      seq: 1,
      category: 'Assembly',
      defect_name: 'Dirty Upper',
      defect_code: 'DU1',
      qty: 20,
    })
    assert.equal(tqcCreate.status, 302)

    const tqcDefectRow = await TqcDefect.query().where('defect_name', 'Dirty Upper').firstOrFail()
    assert.equal(tqcDefectRow.origin, 'manual')

    // Ubah defect qty dari 20 -> 24 via PUT /admin/tqc-defects/:id
    const tqcUpdate = await sendReq(admJar, 'PUT', `/admin/tqc-defects/${tqcDefectRow.id}`, {
      defect_name: 'Dirty Upper',
      defect_code: 'DU1',
      qty: 24,
    })
    assert.equal(tqcUpdate.status, 302)

    // Sinkronkan kalender TQC via POST /admin/tqc-daily-checks/sync
    const syncRes = await sendReq(admJar, 'POST', '/admin/tqc-daily-checks/sync', {})
    assert.equal(syncRes.status, 302)
    const calRow = await TqcDailyCheck.query()
      .where('cell_id', cell.id)
      .where('model_id', modelA.id)
      .firstOrFail()
    assert.equal(Number(calRow.qtyCheck), 960)

    // 3. Cek prop Inertia pada GET /dashboard untuk paritas matematis:
    const dashRes = await sendReq(
      admJar,
      'GET',
      `/dashboard?model_id=${modelA.id}&date_from=2026-12-07&date_to=2026-12-08`
    )
    assert.equal(dashRes.status, 200)
    const page = extractInertiaPage(await dashRes.text())
    assert.equal(page.component, 'Dashboard')

    const rqc = page.props.rqc
    const tqc = page.props.tqc
    assert.equal(rqc.sample, 40)
    assert.equal(rqc.defect, 6)
    assert.approximately(rqc.pass_rate, 0.85, 0.0001)

    assert.equal(tqc.sample, 960)
    assert.equal(tqc.defect, 24)
    assert.approximately(tqc.pass_rate, 0.975, 0.0001)

    // Master Pass Rate (50:50) = (0.85 + 0.975) / 2 = 0.9125
    assert.approximately(page.props.totalPassRate, (0.85 + 0.975) / 2, 0.0001)

    // Combined pooled pass rate pada 2026-12-07:
    // RQC (20 samp, 2 def) + TQC (960 samp, 24 def) => 980 samp, 26 def => 1 - 26/980
    const dec07 = page.props.dailySeries.find((b: { key: string }) => b.key === '2026-12-07')
    assert.isDefined(dec07)
    assert.equal(dec07.combined_sample, 980)
    assert.equal(dec07.combined_defect, 26)
    assert.approximately(dec07.combined_pass_rate, 1 - 26 / 980, 0.0001)

    // 4. Update dashboard settings via HTTP PUT /admin/dashboard-settings
    const updSettings = await sendReq(admJar, 'PUT', '/admin/dashboard-settings', {
      daily_defect_threshold: 15,
      weekly_defect_threshold: 4,
      chart_point_width: 40,
      top_defect_limit: 8,
      findings_limit: 25,
      panel_row_limit: 5,
      summary_widgets: ['master_pass_rate', 'daily_pass_rate'],
      rqc_widgets: ['consistency', 'process_chart'],
    })
    assert.equal(updSettings.status, 302)
    const updatedSettings = await AuditDashboardService.settings()
    assert.approximately(updatedSettings.daily_threshold, 0.15, 0.0001)
    assert.equal(updatedSettings.chart_point_width, 40)

    // 5. Restricted auditor hanya boleh melihat modelA dan ditolak 403 saat membuka modelB
    const audJar = (await loginWith('AUD-RES-9', 'secret1234')).jar
    const allowedRes = await sendReq(audJar, 'GET', `/dashboard?model_id=${modelA.id}`)
    assert.equal(allowedRes.status, 200)

    const forbiddenRes = await sendReq(audJar, 'GET', `/dashboard?model_id=${modelB.id}`)
    assert.equal(forbiddenRes.status, 403)
  })

  test('RQC multipart FormData persists defect photo & action plan photo on create and update (_method=put)', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    const roving = await User.create({
      nik: 'ROV-PHOTO-9',
      name: 'Roving Photo',
      email: 'rov-photo9@example.com',
      password: hash,
      role: 'roving',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: false,
    })

    const model = await Model.create({ name: 'PHOTO TEST MODEL 9', isActive: true })
    await roving.related('assignedModels').attach([model.id])
    const area = await Area.create({ name: 'Cutting Photo 9' })
    const cell = await Cell.create({ name: 'F1-PH9', factory: 'Factory 1' })
    const ctq = await CtqType.create({ name: 'Visual Photo 9' })
    const po = await PurchaseOrder.create({ poNumber: 'PO-PHOTO-9', modelId: model.id })
    const proc = await ModelProcess.create({
      modelId: model.id,
      areaId: area.id,
      ctqTypeId: ctq.id,
      name: 'Skiving Photo 9',
      qtyCheckDefault: 20,
      isUsp: false,
      sortOrder: 1,
      isActive: true,
    })
    const def = await ProcessDefect.create({
      modelProcessId: proc.id,
      name: 'Scratch Photo 9',
      sortOrder: 1,
      isActive: true,
    })

    const rovJar = (await loginWith('ROV-PHOTO-9', 'secret1234')).jar

    // Minimal valid 1x1 PNG binary
    const pngBytes = Buffer.from(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
      'base64'
    )

    const createForm = new FormData()
    createForm.append('inspected_date', '2026-12-09')
    createForm.append('checking_time', 'MORNING')
    createForm.append('cell_id', String(cell.id))
    createForm.append('purchase_order_id', String(po.id))
    createForm.append('area_ids[0]', String(area.id))
    createForm.append('items[0][model_process_id]', String(proc.id))
    createForm.append('items[0][defects][0][process_defect_id]', String(def.id))
    createForm.append('items[0][defects][0][qty]', '2')
    createForm.append('items[0][defects][0][root_cause]', 'Material tergores')
    createForm.append('items[0][defects][0][action_plan]', 'Ganti material')
    createForm.append(
      'items[0][defects][0][photo]',
      new Blob([pngBytes], { type: 'image/png' }),
      'defect.png'
    )
    createForm.append(
      'items[0][defects][0][photo_action_plan]',
      new Blob([pngBytes], { type: 'image/png' }),
      'action.png'
    )

    const createHeaders: Record<string, string> = { cookie: rovJar.header() }
    const xsrf = rovJar.xsrfToken()
    if (xsrf) createHeaders['x-xsrf-token'] = xsrf

    const createRes = await fetch(`${baseUrl}/rqc/input/${model.id}`, {
      method: 'POST',
      headers: createHeaders,
      body: createForm,
      redirect: 'manual',
    })
    rovJar.capture(createRes)
    assert.equal(createRes.status, 302)
    assert.equal(createRes.headers.get('location'), '/rqc/riwayat')

    const insp = await RqcInspection.query()
      .where('user_id', roving.id)
      .preload('items', (q) => q.preload('defects'))
      .firstOrFail()

    const savedDefect = insp.items[0].defects[0]
    assert.isNotNull(savedDefect.photo)
    assert.isNotNull(savedDefect.photoActionPlan)
    assert.include(savedDefect.photo!, 'rqc/defect-photos/')
    assert.include(savedDefect.photoActionPlan!, 'rqc/action-plan-photos/')

    const photoPath = savedDefect.photo!
    const actionPhotoPath = savedDefect.photoActionPlan!

    try {
      // Tanpa login harus ditolak 401; dengan sesi login file dapat diakses lewat /storage/*
      const unauthDefect = await fetch(`${baseUrl}${StorageService.publicUrl(photoPath)}`)
      assert.equal(unauthDefect.status, 401)
      const servedDefect = await fetch(`${baseUrl}${StorageService.publicUrl(photoPath)}`, {
        headers: { cookie: rovJar.header() },
      })
      assert.equal(servedDefect.status, 200)
      const servedAction = await fetch(`${baseUrl}${StorageService.publicUrl(actionPhotoPath)}`, {
        headers: { cookie: rovJar.header() },
      })
      assert.equal(servedAction.status, 200)

      // Edit via POST /rqc/riwayat/:id dengan _method=put: pertahankan photo, hapus photo_action_plan
      const editForm = new FormData()
      editForm.append('_method', 'put')
      editForm.append('checking_time', 'MORNING')
      editForm.append('cell_id', String(cell.id))
      editForm.append('purchase_order_id', String(po.id))
      editForm.append('area_ids[0]', String(area.id))
      editForm.append('items[0][model_process_id]', String(proc.id))
      editForm.append('items[0][defects][0][process_defect_id]', String(def.id))
      editForm.append('items[0][defects][0][qty]', '2')
      editForm.append('items[0][defects][0][root_cause]', 'Material tergores')
      editForm.append('items[0][defects][0][action_plan]', 'Ganti material')
      editForm.append('items[0][defects][0][photo_action_plan_removed]', '1')

      const editHeaders: Record<string, string> = { cookie: rovJar.header() }
      const xsrf2 = rovJar.xsrfToken()
      if (xsrf2) editHeaders['x-xsrf-token'] = xsrf2

      const editRes = await fetch(`${baseUrl}/rqc/riwayat/${insp.id}`, {
        method: 'POST',
        headers: editHeaders,
        body: editForm,
        redirect: 'manual',
      })
      assert.equal(editRes.status, 302)

      const refreshedDefect = await RqcItemDefect.findOrFail(savedDefect.id)
      assert.equal(refreshedDefect.photo, photoPath)
      assert.isNull(refreshedDefect.photoActionPlan)
    } finally {
      await StorageService.deleteIfExists(photoPath)
      await StorageService.deleteIfExists(actionPhotoPath)
    }
  })
})
