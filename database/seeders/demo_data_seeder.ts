import { BaseSeeder } from '@adonisjs/lucid/seeders'
import { DateTime } from 'luxon'
import Area from '#models/area'
import Article from '#models/article'
import Cell from '#models/cell'
import CtqDocument from '#models/ctq_document'
import CtqDocumentPoint from '#models/ctq_document_point'
import CtqType from '#models/ctq_type'
import Model from '#models/model'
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
import PasswordService from '#services/password_service'

function recentWeekdays(count: number): DateTime[] {
  const days: DateTime[] = []
  let cursor = DateTime.now().startOf('day')
  while (days.length < count) {
    if (cursor.weekday <= 5) {
      days.unshift(cursor)
    }
    cursor = cursor.minus({ days: 1 })
  }
  return days
}

export default class DemoDataSeeder extends BaseSeeder {
  async run() {
    const hash = await PasswordService.hash('password123')

    const admin = await User.firstOrCreate(
      { nik: 'ADMIN001' },
      {
        nik: 'ADMIN001',
        name: 'Admin CTQ',
        email: 'admin@ctq.local',
        password: hash,
        role: 'admin',
        isActive: true,
        canAccessDashboard: true,
        canAccessDocuments: true,
      }
    )

    const roving = await User.firstOrCreate(
      { nik: 'ROV001' },
      {
        nik: 'ROV001',
        name: 'Roving Line 1',
        email: 'roving@ctq.local',
        password: hash,
        role: 'roving',
        isActive: true,
        canAccessDashboard: false,
        canAccessDocuments: false,
      }
    )

    await User.firstOrCreate(
      { nik: 'AUD001' },
      {
        nik: 'AUD001',
        name: 'Auditor CTQ',
        email: 'auditor@ctq.local',
        password: hash,
        role: 'auditor',
        isActive: true,
        canAccessDashboard: true,
        canAccessDocuments: true,
      }
    )

    const model1 = await Model.firstOrCreate(
      { name: 'ULTRABOOST 5' },
      { name: 'ULTRABOOST 5', isActive: true }
    )
    const model2 = await Model.firstOrCreate(
      { name: 'SUPERSTAR II' },
      { name: 'SUPERSTAR II', isActive: true }
    )

    await roving.related('assignedModels').sync([model1.id, model2.id])

    const cutting = await Area.firstOrCreate({ name: 'Cutting' }, { name: 'Cutting' })
    const stitching = await Area.firstOrCreate({ name: 'Stitching' }, { name: 'Stitching' })
    const assembly = await Area.firstOrCreate({ name: 'Assembly' }, { name: 'Assembly' })

    const cell1 = await Cell.firstOrCreate(
      { name: 'F1-01' },
      { name: 'F1-01', factory: 'Factory 1' }
    )
    const cell2 = await Cell.firstOrCreate(
      { name: 'F1-02' },
      { name: 'F1-02', factory: 'Factory 1' }
    )

    const ctqVisual = await CtqType.firstOrCreate({ name: 'Visual' }, { name: 'Visual' })
    const ctqBonding = await CtqType.firstOrCreate({ name: 'Bonding' }, { name: 'Bonding' })

    const art1 = await Article.firstOrCreate({ code: 'ID8812' }, { code: 'ID8812', isActive: true })
    await art1.related('models').sync([model1.id], false)

    const art2 = await Article.firstOrCreate({ code: 'EG4958' }, { code: 'EG4958', isActive: true })
    await art2.related('models').sync([model2.id], false)

    const po1 = await PurchaseOrder.firstOrCreate(
      { poNumber: 'PO-DEMO-001' },
      {
        poNumber: 'PO-DEMO-001',
        modelId: model1.id,
        articleId: art1.id,
        article: art1.code,
        qtyOrder: 500,
      }
    )
    await PurchaseOrder.firstOrCreate(
      { poNumber: 'PO-DEMO-002' },
      {
        poNumber: 'PO-DEMO-002',
        modelId: model2.id,
        articleId: art2.id,
        article: art2.code,
        qtyOrder: 400,
      }
    )

    const uspGroup = await UspGroup.firstOrCreate(
      { modelId: model1.id, name: 'Critical Stitching & Bonding' },
      {
        modelId: model1.id,
        name: 'Critical Stitching & Bonding',
        sortOrder: 1,
        isActive: true,
      }
    )

    await UspGroupTqcDefect.firstOrCreate(
      { uspGroupId: uspGroup.id, defectName: 'Open Bond' },
      { uspGroupId: uspGroup.id, defectName: 'Open Bond', defectCode: 'OB01' }
    )

    const procCut = await ModelProcess.firstOrCreate(
      { modelId: model1.id, areaId: cutting.id, name: 'Cutting Upper' },
      {
        modelId: model1.id,
        areaId: cutting.id,
        ctqTypeId: ctqVisual.id,
        qtyCheckDefault: 20,
        isUsp: false,
        sortOrder: 1,
        isActive: true,
      }
    )
    const procStitch = await ModelProcess.firstOrCreate(
      { modelId: model1.id, areaId: stitching.id, name: 'Backseam Stitching' },
      {
        modelId: model1.id,
        areaId: stitching.id,
        ctqTypeId: ctqVisual.id,
        uspGroupId: uspGroup.id,
        qtyCheckDefault: 20,
        isUsp: true,
        sortOrder: 2,
        isActive: true,
      }
    )
    const procBond = await ModelProcess.firstOrCreate(
      { modelId: model1.id, areaId: assembly.id, name: 'Bottom Cementing' },
      {
        modelId: model1.id,
        areaId: assembly.id,
        ctqTypeId: ctqBonding.id,
        uspGroupId: uspGroup.id,
        qtyCheckDefault: 20,
        isUsp: true,
        sortOrder: 3,
        isActive: true,
      }
    )

    const procShelltoe = await ModelProcess.firstOrCreate(
      { modelId: model2.id, areaId: assembly.id, name: 'Shelltoe Bonding' },
      {
        modelId: model2.id,
        areaId: assembly.id,
        ctqTypeId: ctqBonding.id,
        qtyCheckDefault: 20,
        isUsp: false,
        sortOrder: 1,
        isActive: true,
      }
    )

    await ProcessDefect.firstOrCreate(
      { modelProcessId: procShelltoe.id, name: 'Open Shelltoe' },
      { modelProcessId: procShelltoe.id, name: 'Open Shelltoe', sortOrder: 1, isActive: true }
    )
    await ProcessDefect.firstOrCreate(
      { modelProcessId: procShelltoe.id, name: 'Glue Stain' },
      { modelProcessId: procShelltoe.id, name: 'Glue Stain', sortOrder: 2, isActive: true }
    )

    const defCut = await ProcessDefect.firstOrCreate(
      { modelProcessId: procCut.id, name: 'Rough Edge' },
      { modelProcessId: procCut.id, name: 'Rough Edge', sortOrder: 1, isActive: true }
    )
    const defStitch = await ProcessDefect.firstOrCreate(
      { modelProcessId: procStitch.id, name: 'Skip Stitch' },
      { modelProcessId: procStitch.id, name: 'Skip Stitch', sortOrder: 1, isActive: true }
    )
    const defBond = await ProcessDefect.firstOrCreate(
      { modelProcessId: procBond.id, name: 'Open Bond' },
      { modelProcessId: procBond.id, name: 'Open Bond', sortOrder: 1, isActive: true }
    )

    const weekdays = recentWeekdays(4)
    const plans: Array<{
      date: DateTime
      time: 'MORNING' | 'AFTERNOON'
      cellId: number
      defQtyStitch: number
      defQtyBond: number
    }> = [
      { date: weekdays[0], time: 'MORNING', cellId: cell1.id, defQtyStitch: 1, defQtyBond: 0 },
      { date: weekdays[1], time: 'AFTERNOON', cellId: cell1.id, defQtyStitch: 0, defQtyBond: 2 },
      { date: weekdays[2], time: 'MORNING', cellId: cell2.id, defQtyStitch: 2, defQtyBond: 1 },
      { date: weekdays[3], time: 'MORNING', cellId: cell1.id, defQtyStitch: 0, defQtyBond: 1 },
    ]

    for (const p of plans) {
      const dateStr = p.date.toISODate()!
      const exists = await RqcInspection.query()
        .where('user_id', roving.id)
        .whereRaw('inspected_date = ?', [dateStr])
        .where('checking_time', p.time)
        .where('cell_id', p.cellId)
        .first()
      if (exists) continue

      const insp = await RqcInspection.create({
        userId: roving.id,
        createdBy: admin.id,
        inspectedDate: p.date,
        checkingTime: p.time,
        cellId: p.cellId,
        modelId: model1.id,
        purchaseOrderId: po1.id,
        note: 'Demo RQC session',
      })
      await insp.related('areas').sync([cutting.id, stitching.id, assembly.id])

      await RqcItem.create({
        rqcInspectionId: insp.id,
        modelProcessId: procCut.id,
        ctqTypeId: procCut.ctqTypeId,
        qtyCheck: 20,
        qtyDefect: 0,
      })

      const stitchItem = await RqcItem.create({
        rqcInspectionId: insp.id,
        modelProcessId: procStitch.id,
        ctqTypeId: procStitch.ctqTypeId,
        qtyCheck: 20,
        qtyDefect: p.defQtyStitch,
        rootCause: p.defQtyStitch > 0 ? 'Tension benang longgar' : null,
        actionPlan: p.defQtyStitch > 0 ? 'Setel ulang tension mesin jahit' : null,
        stopLineDuration: p.defQtyStitch > 0 ? '5 menit' : null,
      })
      if (p.defQtyStitch > 0) {
        await RqcItemDefect.create({
          rqcItemId: stitchItem.id,
          processDefectId: defStitch.id,
          qty: p.defQtyStitch,
          rootCause: 'Tension benang longgar',
          actionPlan: 'Setel ulang tension mesin jahit',
          stopLineDuration: '5 menit',
        })
      }

      const bondItem = await RqcItem.create({
        rqcInspectionId: insp.id,
        modelProcessId: procBond.id,
        ctqTypeId: procBond.ctqTypeId,
        qtyCheck: 20,
        qtyDefect: p.defQtyBond,
        rootCause: p.defQtyBond > 0 ? 'Pressing kurang lama' : null,
        actionPlan: p.defQtyBond > 0 ? 'Cek timer heat press' : null,
      })
      if (p.defQtyBond > 0) {
        await RqcItemDefect.create({
          rqcItemId: bondItem.id,
          processDefectId: defBond.id,
          qty: p.defQtyBond,
          rootCause: 'Pressing kurang lama',
          actionPlan: 'Cek timer heat press',
        })
      }
    }

    // Pastikan defCut direferensikan (0 defect demo) agar linter tidak complain
    void defCut

    // Demo TQC Import + Inspections + Calendar
    let tqcImp = await TqcImport.query().where('file_name', 'demo-tqc-erp.xlsx').first()
    if (!tqcImp) {
      tqcImp = await TqcImport.create({
        userId: admin.id,
        fileName: 'demo-tqc-erp.xlsx',
        status: 'completed',
        rowsRead: 4,
        rowsImported: 4,
        rowsCreated: 4,
        rowsSkipped: 0,
        rowsFailed: 0,
        defectQty: 26,
      })
    }

    for (let i = 0; i < weekdays.length; i++) {
      const day = weekdays[i]
      const dayStr = day.toISODate()!
      const calExists = await TqcDailyCheck.query()
        .whereRaw('check_date = ?', [dayStr])
        .where('cell_id', cell1.id)
        .where('model_id', model1.id)
        .first()
      if (!calExists) {
        await TqcDailyCheck.create({
          checkDate: day,
          cellId: cell1.id,
          modelId: model1.id,
          targetPerHour: 120,
          hours: 8,
          qtyCheck: 960,
          origin: 'file',
        })
      }

      const tqcExists = await TqcInspection.query()
        .whereRaw('inspected_date = ?', [dayStr])
        .where('cell_id', cell1.id)
        .where('purchase_order_id', po1.id)
        .first()
      if (!tqcExists) {
        const tqcInsp = await TqcInspection.create({
          tqcImportId: tqcImp.id,
          inspectedDate: day,
          timeStart: 'A008',
          cellId: cell1.id,
          purchaseOrderId: po1.id,
          articleId: art1.id,
          seq: i + 1,
          category: 'Assembly',
        })
        await TqcDefect.create({
          tqcInspectionId: tqcInsp.id,
          defectName: i % 2 === 0 ? 'Open Bond' : 'Dirty Stain',
          defectCode: i % 2 === 0 ? 'OB01' : 'DS02',
          qty: 5 + i,
          origin: 'import',
        })
      }
    }

    // Demo CTQ Document
    const docExists = await CtqDocument.query().where('model_id', model1.id).first()
    if (!docExists) {
      const doc = await CtqDocument.create({
        modelId: model1.id,
        articles: ['ID8812'],
        developmentSeason: 'SS26',
        auditReferenceId: 'AUD-DEMO-001',
        overallStatus: 'PASSED',
        publicToken: CtqDocument.generateToken(),
      })
      await CtqDocumentPoint.create({
        ctqDocumentId: doc.id,
        pointNumber: 1,
        title: 'Heel Bond Strength Check',
        criteria: 'Minimal 3.5 kg/cm sesuai standar lab',
        result: 'YES',
        sortOrder: 1,
      })
    }
  }
}
