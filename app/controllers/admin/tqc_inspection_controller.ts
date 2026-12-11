import { DateTime } from 'luxon'
import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import db from '@adonisjs/lucid/services/db'
import Cell from '#models/cell'
import Model from '#models/model'
import PurchaseOrder from '#models/purchase_order'
import TqcDefect from '#models/tqc_defect'
import TqcInspection from '#models/tqc_inspection'
import ActivityLogService from '#services/activity_log_service'
import { formatPaginator } from '#services/pagination_helper'

const storeManualDefectValidator = vine.compile(
  vine.object({
    inspected_date: vine.string().trim().minLength(1),
    time_start: vine.string().trim().minLength(1).maxLength(20),
    cell_id: vine.number().positive(),
    purchase_order_id: vine.number().positive(),
    seq: vine.number().min(0).optional(),
    category: vine.string().trim().maxLength(100).nullable().optional(),
    defect_name: vine.string().trim().minLength(1).maxLength(255),
    defect_code: vine.string().trim().maxLength(100).nullable().optional(),
    qty: vine.number().min(1),
  })
)

const updateDefectValidator = vine.compile(
  vine.object({
    defect_name: vine.string().trim().minLength(1).maxLength(255),
    defect_code: vine.string().trim().maxLength(100).nullable().optional(),
    qty: vine.number().min(1),
  })
)

const updateHeaderValidator = vine.compile(
  vine.object({
    inspected_date: vine.string().trim().minLength(1),
    time_start: vine.string().trim().minLength(1).maxLength(20),
    cell_id: vine.number().positive(),
    purchase_order_id: vine.number().positive(),
    seq: vine.number().min(0).optional(),
    category: vine.string().trim().maxLength(100).nullable().optional(),
  })
)

export default class TqcInspectionController {
  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const from = String(request.input('from', '')).trim() || null
    const to = String(request.input('to', '')).trim() || null
    const cellId = Number(request.input('cell_id')) || null
    const modelId = Number(request.input('model_id')) || null
    const category = String(request.input('category', '')).trim() || null
    const sort = String(request.input('sort', 'inspected_date'))
    const direction =
      String(request.input('direction', 'desc')).toLowerCase() === 'asc' ? 'asc' : 'desc'
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = TqcDefect.query()
      .preload('inspection', (iq) =>
        iq
          .preload('cell', (c) => c.select('id', 'name', 'factory'))
          .preload('purchaseOrder', (po) =>
            po.select('id', 'po_number', 'model_id', 'article', 'article_id').preload('model', (m) => m.select('id', 'name'))
          )
          .preload('articleRecord', (a) =>
            a.select('id', 'code').preload('models', (m) => m.select('id', 'name'))
          )
      )

    if (search) {
      query.where((sub) => {
        sub
          .whereILike('defect_name', `%${search}%`)
          .orWhereILike('defect_code', `%${search}%`)
          .orWhereHas('inspection', (iq) =>
            iq.whereHas('purchaseOrder', (po) => po.whereILike('po_number', `%${search}%`))
          )
      })
    }

    if (from) {
      query.whereHas('inspection', (iq) => iq.whereRaw('inspected_date >= ?', [from]))
    }
    if (to) {
      query.whereHas('inspection', (iq) => iq.whereRaw('inspected_date <= ?', [to]))
    }
    if (cellId) {
      query.whereHas('inspection', (iq) => iq.where('cell_id', cellId))
    }
    if (category) {
      query.whereHas('inspection', (iq) => iq.where('category', category))
    }
    if (modelId) {
      query.whereHas('inspection', (iq) =>
        iq.where((sub) => {
          sub
            .whereIn(
              'tqc_inspections.article_id',
              db.from('article_model').where('model_id', modelId).select('article_id')
            )
            .orWhere((fallback) => {
              fallback
                .whereNull('tqc_inspections.article_id')
                .whereIn(
                  'tqc_inspections.purchase_order_id',
                  db.from('purchase_orders').where('model_id', modelId).select('id')
                )
            })
        })
      )
    }

    if (sort === 'time_start') {
      query.orderByRaw(
        `(SELECT time_start FROM tqc_inspections WHERE tqc_inspections.id = tqc_defects.tqc_inspection_id LIMIT 1) ${direction}`
      )
    } else if (sort === 'cell') {
      query.orderByRaw(
        `(SELECT c.name FROM tqc_inspections i JOIN cells c ON c.id = i.cell_id WHERE i.id = tqc_defects.tqc_inspection_id LIMIT 1) ${direction}`
      )
    } else if (sort === 'po') {
      query.orderByRaw(
        `(SELECT po.po_number FROM tqc_inspections i JOIN purchase_orders po ON po.id = i.purchase_order_id WHERE i.id = tqc_defects.tqc_inspection_id LIMIT 1) ${direction}`
      )
    } else if (sort === 'category') {
      query.orderByRaw(
        `(SELECT category FROM tqc_inspections WHERE tqc_inspections.id = tqc_defects.tqc_inspection_id LIMIT 1) ${direction}`
      )
    } else if (sort === 'defect_name') {
      query.orderBy('defect_name', direction)
    } else if (sort === 'qty') {
      query.orderBy('qty', direction)
    } else {
      query.orderByRaw(
        `(SELECT inspected_date FROM tqc_inspections WHERE tqc_inspections.id = tqc_defects.tqc_inspection_id LIMIT 1) ${direction}`
      )
    }
    query.orderBy('id', 'desc')

    const [paginator, cells, models, orders, categoryRows] = await Promise.all([
      query.paginate(page, 50),
      Cell.query().select('id', 'name', 'factory').orderBy('name', 'asc'),
      Model.query().select('id', 'name').orderBy('name', 'asc'),
      PurchaseOrder.query()
        .preload('model', (m) => m.select('id', 'name'))
        .select('id', 'po_number', 'model_id', 'article', 'article_id')
        .orderBy('id', 'desc')
        .limit(250),
      db
        .from('tqc_inspections')
        .whereNotNull('category')
        .where('category', '!=', '')
        .distinct('category')
        .orderBy('category', 'asc'),
    ])

    const defects = formatPaginator(paginator, request, (d: TqcDefect) => {
      const insp = d.inspection
      const modelName =
        insp?.articleRecord?.models?.[0]?.name ?? insp?.purchaseOrder?.model?.name ?? null
      return {
        id: d.id,
        inspection_id: insp?.id ?? null,
        inspected_date: insp ? insp.inspectedDate.toISODate() : null,
        inspected_date_label: insp ? insp.inspectedDate.toFormat('dd LLL yyyy') : null,
        time_start: insp?.timeStart ?? null,
        hour_label: insp?.hourLabel() ?? insp?.timeStart ?? null,
        cell_id: insp?.cellId ?? null,
        cell_name: insp?.cell?.name ?? null,
        model_name: modelName,
        purchase_order_id: insp?.purchaseOrderId ?? null,
        po_number: insp?.purchaseOrder?.poNumber ?? null,
        article: insp?.articleRecord?.code ?? insp?.purchaseOrder?.article ?? null,
        seq: insp?.seq ?? null,
        category: insp?.category ?? null,
        defect_name: d.defectName,
        defect_code: d.defectCode,
        qty: Number(d.qty),
        origin: d.origin,
      }
    })

    return inertia.render('Admin/Tqc/InspectionsIndex', {
      defects,
      filters: {
        search,
        from: from ?? '',
        to: to ?? '',
        cell_id: cellId,
        model_id: modelId,
        category: category ?? '',
        sort,
        direction,
      },
      options: {
        cells: cells.map((c) => ({ id: c.id, name: c.name, factory: c.factory })),
        models: models.map((m) => ({ id: m.id, name: m.name })),
        orders: orders.map((po) => ({
          id: po.id,
          po_number: po.poNumber,
          model_id: po.modelId,
          article: po.article,
          article_id: po.articleId,
          model: po.model ? { id: po.model.id, name: po.model.name } : null,
        })),
        categories: categoryRows.map((r) => String(r.category)),
      },
    })
  }

  async store({ request, auth, response, session }: HttpContext) {
    const raw = request.all()
    const data = await storeManualDefectValidator.validate({
      ...raw,
      cell_id: Number(raw.cell_id),
      purchase_order_id: Number(raw.purchase_order_id),
      seq: raw.seq !== undefined && raw.seq !== '' ? Number(raw.seq) : 1,
      qty: Number(raw.qty),
    })

    const po = await PurchaseOrder.findOrFail(data.purchase_order_id)
    const seq = data.seq ?? 1
    const timeStart = data.time_start.slice(0, 8)

    const inspQuery = TqcInspection.query()
      .whereRaw('inspected_date = ?', [data.inspected_date])
      .where('time_start', timeStart)
      .where('cell_id', data.cell_id)
      .where('purchase_order_id', po.id)
      .where('seq', seq)

    if (po.articleId) {
      inspQuery.where('article_id', po.articleId)
    } else {
      inspQuery.whereNull('article_id')
    }

    let insp = await inspQuery.first()
    if (!insp) {
      insp = await TqcInspection.create({
        tqcImportId: null,
        inspectedDate: DateTime.fromISO(data.inspected_date),
        timeStart,
        cellId: data.cell_id,
        purchaseOrderId: po.id,
        articleId: po.articleId,
        seq,
        category: data.category || null,
      })
    }

    const existing = await TqcDefect.query()
      .where('tqc_inspection_id', insp.id)
      .where('defect_name', data.defect_name)
      .first()

    if (existing) {
      existing.qty = Number(existing.qty) + data.qty
      if (data.defect_code) existing.defectCode = data.defect_code
      await existing.save()
    } else {
      await TqcDefect.create({
        tqcInspectionId: insp.id,
        defectName: data.defect_name,
        defectCode: data.defect_code || null,
        qty: data.qty,
        origin: TqcDefect.ORIGIN_MANUAL,
      })
    }

    await ActivityLogService.log({
      logName: 'tqc',
      description: `Defect TQC manual ${data.defect_name} ditambahkan`,
      event: 'created',
      subjectType: 'App\\Models\\TqcInspection',
      subjectId: insp.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', 'Defect TQC manual berhasil ditambahkan.')
    return response.redirect().back()
  }

  async updateDefect({ params, request, auth, response, session }: HttpContext) {
    const defect = await TqcDefect.findOrFail(params.tqcDefect)
    const raw = request.all()
    const data = await updateDefectValidator.validate({
      ...raw,
      qty: Number(raw.qty),
    })

    const before = {
      defect_name: defect.defectName,
      defect_code: defect.defectCode,
      qty: defect.qty,
    }

    defect.merge({
      defectName: data.defect_name,
      defectCode: data.defect_code || null,
      qty: data.qty,
    })
    await defect.save()

    await ActivityLogService.log({
      logName: 'tqc',
      description: `Defect TQC #${defect.id} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\TqcDefect',
      subjectId: defect.id,
      causerId: auth.user?.id ?? null,
      properties: ActivityLogService.diffAttributes(before, {
        defect_name: defect.defectName,
        defect_code: defect.defectCode,
        qty: defect.qty,
      }),
    })

    session.flash('success', 'Data defect TQC berhasil diperbarui.')
    return response.redirect().back()
  }

  async updateHeader({ params, request, auth, response, session }: HttpContext) {
    const insp = await TqcInspection.findOrFail(params.tqcInspection)
    const raw = request.all()
    const data = await updateHeaderValidator.validate({
      ...raw,
      cell_id: Number(raw.cell_id),
      purchase_order_id: Number(raw.purchase_order_id),
      seq: raw.seq !== undefined && raw.seq !== '' ? Number(raw.seq) : 1,
    })

    const po = await PurchaseOrder.findOrFail(data.purchase_order_id)
    insp.merge({
      inspectedDate: DateTime.fromISO(data.inspected_date),
      timeStart: data.time_start.slice(0, 8),
      cellId: data.cell_id,
      purchaseOrderId: po.id,
      articleId: po.articleId,
      seq: data.seq ?? 1,
      category: data.category || null,
    })
    await insp.save()

    await ActivityLogService.log({
      logName: 'tqc',
      description: `Header pemeriksaan TQC #${insp.id} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\TqcInspection',
      subjectId: insp.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', 'Header pemeriksaan TQC berhasil diperbarui.')
    return response.redirect().back()
  }

  async destroyDefect({ params, auth, response, session }: HttpContext) {
    const defect = await TqcDefect.findOrFail(params.tqcDefect)
    const inspId = defect.tqcInspectionId
    const id = defect.id
    await defect.delete()

    const remaining = await db
      .from('tqc_defects')
      .where('tqc_inspection_id', inspId)
      .count('* as total')
      .first()
    if (Number(remaining?.total ?? 0) === 0) {
      await TqcInspection.query().where('id', inspId).delete()
    }

    await ActivityLogService.log({
      logName: 'tqc',
      description: `Baris defect TQC #${id} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\TqcDefect',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', 'Baris defect TQC dihapus.')
    return response.redirect().back()
  }

  async bulkDestroyDefects({ request, auth, response, session }: HttpContext) {
    const rawIds = request.input('ids', [])
    const ids = Array.isArray(rawIds)
      ? [...new Set(rawIds.map((v) => Number(v)).filter((n) => Number.isInteger(n) && n > 0))]
      : []

    if (ids.length === 0) {
      session.flash('error', 'Pilih minimal satu baris defect TQC untuk dihapus.')
      return response.redirect().back()
    }

    const targets = await TqcDefect.query().whereIn('id', ids).select('id', 'tqc_inspection_id')
    if (targets.length === 0) {
      session.flash('error', 'Baris defect TQC yang dipilih tidak ditemukan.')
      return response.redirect().back()
    }

    const targetIds = targets.map((d) => Number(d.id))
    const affectedInspectionIds = [...new Set(targets.map((d) => Number(d.tqcInspectionId)))]

    await db.transaction(async (trx) => {
      await TqcDefect.query({ client: trx }).whereIn('id', targetIds).delete()

      if (affectedInspectionIds.length > 0) {
        const remainingRows = await trx
          .from('tqc_defects')
          .whereIn('tqc_inspection_id', affectedInspectionIds)
          .groupBy('tqc_inspection_id')
          .select('tqc_inspection_id')

        const stillHasDefects = new Set(remainingRows.map((r) => Number(r.tqc_inspection_id)))
        const emptyInspectionIds = affectedInspectionIds.filter((id) => !stillHasDefects.has(id))

        if (emptyInspectionIds.length > 0) {
          await TqcInspection.query({ client: trx }).whereIn('id', emptyInspectionIds).delete()
        }
      }
    })

    await ActivityLogService.log({
      logName: 'tqc',
      description: `${targetIds.length} baris defect TQC dihapus massal`,
      event: 'deleted',
      subjectType: 'App\\Models\\TqcDefect',
      subjectId: targetIds[0],
      causerId: auth.user?.id ?? null,
      properties: { ids: targetIds, count: targetIds.length },
    })

    session.flash('success', `${targetIds.length} baris defect TQC berhasil dihapus.`)
    return response.redirect().back()
  }
}
