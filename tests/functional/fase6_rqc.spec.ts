import { test } from '@japa/runner'
import db from '@adonisjs/lucid/services/db'
import Area from '#models/area'
import Cell from '#models/cell'
import CtqType from '#models/ctq_type'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import Notification from '#models/notification'
import ProcessDefect from '#models/process_defect'
import PurchaseOrder from '#models/purchase_order'
import RqcInspection from '#models/rqc_inspection'
import User from '#models/user'
import RqcExportBuilder from '#services/rqc_export_builder'
import RqcInspectionService, { RqcValidationError } from '#services/rqc_inspection_service'

test.group('Fase 6 RQC Domain Rules & Export', (group) => {
  group.each.setup(async () => {
    await db.beginGlobalTransaction()
    return () => db.rollbackGlobalTransaction()
  })

  test('enforces model_user, multi-area, defect details, unique slot, overflow warning, and admin notifications', async ({
    assert,
  }) => {
    const admin = await User.create({
      nik: 'ADM-RQC-1',
      name: 'Admin RQC',
      email: 'adm-rqc@example.com',
      password: 'x',
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const roving = await User.create({
      nik: 'ROV-RQC-1',
      name: 'Roving Satu',
      email: 'rov1@example.com',
      password: 'x',
      role: 'roving',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: false,
    })

    const roving2 = await User.create({
      nik: 'ROV-RQC-2',
      name: 'Roving Dua',
      email: 'rov2@example.com',
      password: 'x',
      role: 'roving',
      isActive: true,
      canAccessDashboard: false,
      canAccessDocuments: false,
    })

    const model = await Model.create({ name: 'RQC DOMAIN MODEL', isActive: true })
    const area1 = await Area.create({ name: 'Cutting RQC' })
    const area2 = await Area.create({ name: 'Stitching RQC' })
    const cell = await Cell.create({ name: 'F1-99', factory: 'Factory 1' })
    const ctqType = await CtqType.create({ name: 'Visual RQC' })
    const po = await PurchaseOrder.create({ poNumber: 'PO-RQC-01', modelId: model.id })

    const proc1 = await ModelProcess.create({
      modelId: model.id,
      areaId: area1.id,
      ctqTypeId: ctqType.id,
      name: 'Cutting Upper',
      qtyCheckDefault: 20,
      isUsp: false,
      sortOrder: 1,
      isActive: true,
    })
    const defect1 = await ProcessDefect.create({
      modelProcessId: proc1.id,
      name: 'Wrong Cut',
      sortOrder: 1,
      isActive: true,
    })

    await ModelProcess.create({
      modelId: model.id,
      areaId: area2.id,
      ctqTypeId: ctqType.id,
      name: 'Stitching Collar',
      qtyCheckDefault: 20,
      isUsp: false,
      sortOrder: 1,
      isActive: true,
    })

    // 1. Roving tanpa penugasan model ditolak
    await assert.rejects(
      () =>
        RqcInspectionService.create(
          {
            inspected_date: '2026-12-09',
            checking_time: 'MORNING',
            cell_id: cell.id,
            model_id: model.id,
            purchase_order_id: po.id,
            area_ids: [area1.id],
            items: [],
          },
          roving
        ),
      /belum ditugaskan/
    )

    // Tugaskan model ke roving & roving2
    await roving.related('assignedModels').attach([model.id])
    await roving2.related('assignedModels').attach([model.id])

    // 2. Defect qty > 0 tanpa action_plan / root_cause ditolak
    try {
      await RqcInspectionService.create(
        {
          inspected_date: '2026-12-09',
          checking_time: 'MORNING',
          cell_id: cell.id,
          model_id: model.id,
          purchase_order_id: po.id,
          area_ids: [area1.id],
          items: [
            {
              model_process_id: proc1.id,
              defects: [{ process_defect_id: defect1.id, qty: 2 }],
            },
          ],
        },
        roving
      )
      assert.fail('Should have rejected missing action_plan')
    } catch (err) {
      assert.instanceOf(err, RqcValidationError)
    }

    // 3. Multi-area create berhasil + detail per defect + mirror + notifikasi admin
    const insp1 = await RqcInspectionService.create(
      {
        inspected_date: '2026-12-09',
        checking_time: 'MORNING',
        cell_id: cell.id,
        model_id: model.id,
        purchase_order_id: po.id,
        area_ids: [area1.id, area2.id],
        items: [
          {
            model_process_id: proc1.id,
            defects: [
              {
                process_defect_id: defect1.id,
                qty: 2,
                root_cause: 'Pisau tumpul',
                action_plan: 'Ganti pisau',
                stop_line_duration: '10 menit',
              },
            ],
          },
        ],
      },
      roving
    )

    await insp1.load((l) => l.load('areas').load('items', (q) => q.preload('defects')))
    assert.lengthOf(insp1.areas, 2)
    assert.lengthOf(insp1.items, 2)
    const { sampleSize, totalDefect } = RqcInspectionService.computeMetrics(insp1.items)
    assert.equal(sampleSize, 40) // 2 proses x 20 pcs
    assert.equal(totalDefect, 2)

    const notifs = await Notification.query().where('notifiable_id', admin.id)
    assert.isAtLeast(notifs.length, 1)

    // 4. Slot duplikat ditolak
    await assert.rejects(
      () =>
        RqcInspectionService.create(
          {
            inspected_date: '2026-12-09',
            checking_time: 'MORNING',
            cell_id: cell.id,
            model_id: model.id,
            purchase_order_id: po.id,
            area_ids: [area1.id],
            items: [],
          },
          roving
        ),
      /sudah diinput/
    )

    // 5. Sesi ke-2 (Sore) aman, sesi ke-3 (roving2 Pagi) tetap tersimpan + overflowWarning
    const insp2 = await RqcInspectionService.create(
      {
        inspected_date: '2026-12-09',
        checking_time: 'AFTERNOON',
        cell_id: cell.id,
        model_id: model.id,
        purchase_order_id: po.id,
        area_ids: [area1.id],
        items: [],
      },
      roving
    )
    assert.isNull(await RqcInspectionService.overflowWarning(insp2))

    const insp3 = await RqcInspectionService.create(
      {
        inspected_date: '2026-12-09',
        checking_time: 'MORNING',
        cell_id: cell.id,
        model_id: model.id,
        purchase_order_id: po.id,
        area_ids: [area1.id],
        items: [],
      },
      roving2
    )
    const warning = await RqcInspectionService.overflowWarning(insp3)
    assert.isNotNull(warning)
    assert.include(warning!, '3 sesi')

    // 6. Koreksi roving: hapus area2 -> item area2 ikut terhapus, sampel jadi 20
    const updated = await RqcInspectionService.update(
      insp1,
      {
        area_ids: [area1.id],
        items: [
          {
            model_process_id: proc1.id,
            defects: [
              {
                process_defect_id: defect1.id,
                qty: 1,
                root_cause: 'Pisau tumpul',
                action_plan: 'Ganti pisau',
              },
            ],
          },
        ],
      },
      roving
    )
    assert.lengthOf(updated.areas, 1)
    assert.lengthOf(updated.items, 1)
    assert.equal(RqcInspectionService.computeMetrics(updated.items).sampleSize, 20)

    // 7. Ekspor XLSX menghasilkan buffer ZIP/XLSX valid (PK header)
    const fullInsp = await RqcInspection.query()
      .where('id', updated.id)
      .preload('user')
      .preload('creator')
      .preload('cell')
      .preload('model')
      .preload('areas')
      .preload('purchaseOrder')
      .preload('items', (q) =>
        q.preload('modelProcess').preload('ctqType').preload('defects', (d) => d.preload('processDefect'))
      )
    const xlsxBuf = await RqcExportBuilder.buildBuffer(fullInsp)
    assert.equal(xlsxBuf[0], 0x50)
    assert.equal(xlsxBuf[1], 0x4b)
  })
})
