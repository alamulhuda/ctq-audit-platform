import { DateTime } from 'luxon'
import type { HttpContext } from '@adonisjs/core/http'
import type { MultipartFile } from '@adonisjs/core/bodyparser'
import db from '@adonisjs/lucid/services/db'
import Area from '#models/area'
import Cell from '#models/cell'
import DashboardSetting from '#models/dashboard_setting'
import Model from '#models/model'
import PurchaseOrder from '#models/purchase_order'
import RqcInspection from '#models/rqc_inspection'
import User from '#models/user'
import ActivityLogService from '#services/activity_log_service'
import { formatPaginator } from '#services/pagination_helper'
import RqcExportBuilder from '#services/rqc_export_builder'
import RqcInspectionService, {
  RqcValidationError,
  type RqcItemPayload,
} from '#services/rqc_inspection_service'
import RqcSetup from '#services/rqc_setup'
import StorageService from '#services/storage_service'

function isUploadFile(val: unknown): val is MultipartFile {
  return Boolean(val && typeof val === 'object' && 'move' in val && 'clientName' in val)
}

async function prepareDefectPhotos(rawItems: unknown, isUpdate: boolean): Promise<RqcItemPayload[]> {
  if (!Array.isArray(rawItems)) return []
  const dirs = {
    photo: 'rqc/defect-photos',
    photo_action_plan: 'rqc/action-plan-photos',
  } as const

  const out: RqcItemPayload[] = []
  for (const item of rawItems) {
    if (!item || typeof item !== 'object') continue
    const defectsIn = Array.isArray((item as { defects?: unknown }).defects)
      ? ((item as { defects: Record<string, unknown>[] }).defects)
      : []

    const defectsOut = []
    for (const d of defectsIn) {
      if (!d || typeof d !== 'object') continue
      const next: Record<string, unknown> = { ...d }
      for (const [key, dir] of Object.entries(dirs)) {
        const val = d[key]
        const removed =
          d[`${key}_removed`] === true ||
          d[`${key}_removed`] === 'true' ||
          d[`${key}_removed`] === '1' ||
          d[`${key}_removed`] === 1
        if (isUploadFile(val) && val.isValid) {
          next[key] = await StorageService.storeUpload(val, dir)
        } else if (removed) {
          next[key] = null
        } else if (isUpdate) {
          delete next[key]
        } else {
          next[key] = null
        }
        delete next[`${key}_removed`]
      }
      defectsOut.push(next)
    }

    out.push({
      model_process_id: Number((item as { model_process_id?: unknown }).model_process_id),
      defects: defectsOut as unknown as RqcItemPayload['defects'],
    })
  }
  return out
}

export default class RqcInspectionController {
  private extractFilters(request: HttpContext['request']) {
    return {
      model_id: Number(request.input('model_id')) || null,
      from: String(request.input('from', '')).trim() || null,
      to: String(request.input('to', '')).trim() || null,
      checking_time: String(request.input('checking_time', '')).trim() || null,
      cell_id: Number(request.input('cell_id')) || null,
      area_id: Number(request.input('area_id')) || null,
      user_id: Number(request.input('user_id')) || null,
    }
  }

  private filteredQuery(filters: ReturnType<RqcInspectionController['extractFilters']>) {
    const query = RqcInspection.query()
    if (filters.model_id) query.where('model_id', filters.model_id)
    if (filters.from) query.whereRaw('inspected_date >= ?', [filters.from])
    if (filters.to) query.whereRaw('inspected_date <= ?', [filters.to])
    if (filters.checking_time) query.where('checking_time', filters.checking_time)
    if (filters.cell_id) query.where('cell_id', filters.cell_id)
    if (filters.user_id) query.where('user_id', filters.user_id)
    if (filters.area_id) {
      query.whereHas('areas', (a) => a.where('areas.id', filters.area_id!))
    }
    return query
  }

  async index({ request, inertia }: HttpContext) {
    const filters = this.extractFilters(request)
    const sort = String(request.input('sort', 'inspected_date'))
    const direction = String(request.input('direction', 'desc')).toLowerCase() === 'asc' ? 'asc' : 'desc'
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const dashSetting = await DashboardSetting.current()
    const dailyThreshold = Math.max(0, Number(dashSetting.dailyDefectThreshold)) / 100

    const query = this.filteredQuery(filters)
      .preload('user', (q) => q.select('id', 'name', 'nik'))
      .preload('cell', (q) => q.select('id', 'name'))
      .preload('model', (q) => q.select('id', 'name'))
      .preload('areas', (q) => q.select('id', 'name'))
      .preload('purchaseOrder', (q) =>
        q.select('id', 'po_number', 'article', 'article_id').preload('articleRecord', (a) => a.select('id', 'code'))
      )
      .withCount('items')
      .withAggregate('items', (q) => q.sum('qty_check').as('items_sum_qty_check'))
      .withAggregate('items', (q) => q.sum('qty_defect').as('items_sum_qty_defect'))

    if (sort === 'checking_time') {
      query.orderBy('checking_time', direction).orderBy('inspected_date', 'desc')
    } else if (sort === 'defect') {
      query.orderByRaw(
        `(SELECT COALESCE(SUM(qty_defect), 0) FROM rqc_items WHERE rqc_items.rqc_inspection_id = rqc_inspections.id) ${direction}`
      )
    } else {
      query.orderBy('inspected_date', direction)
    }
    query.orderBy('id', 'desc')

    const [paginator, modelTabs, cells, areas, rovings] = await Promise.all([
      query.paginate(page, 20),
      Model.query()
        .where('is_active', true)
        .whereIn('id', db.from('rqc_inspections').distinct('model_id').select('model_id'))
        .select('id', 'name')
        .orderBy('name', 'asc'),
      Cell.query().select('id', 'name').orderBy('name', 'asc'),
      Area.query().select('id', 'name').orderBy('name', 'asc'),
      User.query().where('role', 'roving').select('id', 'name', 'nik').orderBy('name', 'asc'),
    ])

    const timeLabels = RqcInspectionService.checkingTimeOptions()
    const inspections = formatPaginator(paginator, request, (r: RqcInspection) => {
      const sample = Number(r.$extras.items_sum_qty_check ?? 0)
      const defect = Number(r.$extras.items_sum_qty_defect ?? 0)
      const rate = sample > 0 ? defect / sample : 0
      return {
        id: r.id,
        inspected_date: r.inspectedDate.toFormat('dd LLL yyyy'),
        checking_time: r.checkingTime,
        checking_time_label: timeLabels[r.checkingTime] ?? r.checkingTime,
        cell_name: r.cell?.name ?? null,
        model_name: r.model?.name ?? null,
        areas: r.areas.map((a) => a.name),
        po_number: r.purchaseOrder?.poNumber ?? null,
        article: r.purchaseOrder?.articleRecord?.code ?? r.purchaseOrder?.article ?? null,
        roving_name: r.user?.name ?? null,
        items_count: Number(r.$extras.items_count ?? 0),
        sample_size: sample,
        total_defect: defect,
        defect_rate: Number((rate * 100).toFixed(1)),
        over_threshold: rate > dailyThreshold,
      }
    })

    return inertia.render('Admin/Rqc/Index', {
      inspections,
      modelTabs: modelTabs.map((m) => ({ id: m.id, name: m.name })),
      filters: { ...filters, sort, direction },
      options: {
        cells: cells.map((c) => ({ id: c.id, name: c.name })),
        areas: areas.map((a) => ({ id: a.id, name: a.name })),
        rovings: rovings.map((u) => ({ id: u.id, name: u.name, nik: u.nik })),
        checkingTimes: timeLabels,
      },
    })
  }

  async exportXlsx({ request, response }: HttpContext) {
    const filters = this.extractFilters(request)
    const inspections = await this.filteredQuery(filters)
      .preload('user')
      .preload('creator')
      .preload('cell')
      .preload('model')
      .preload('areas', (q) => q.select('id', 'name'))
      .preload('purchaseOrder')
      .preload('items', (iq) =>
        iq
          .orderBy('id', 'asc')
          .preload('modelProcess')
          .preload('ctqType')
          .preload('defects', (dq) => dq.preload('processDefect'))
      )
      .orderBy('inspected_date', 'asc')
      .orderBy('id', 'asc')

    const buffer = await RqcExportBuilder.buildBuffer(inspections)
    const fileName = `rqc-${DateTime.now().toFormat('yyyyMMdd-HHmmss')}.xlsx`
    response.header(
      'Content-Type',
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    )
    response.header('Content-Disposition', `attachment; filename="${fileName}"`)
    return response.send(buffer)
  }

  async show({ params, inertia }: HttpContext) {
    const r = await RqcInspection.query()
      .where('id', params.rqcInspection)
      .preload('user', (q) => q.select('id', 'name', 'nik'))
      .preload('creator', (q) => q.select('id', 'name'))
      .preload('cell', (q) => q.select('id', 'name', 'factory'))
      .preload('model', (q) => q.select('id', 'name'))
      .preload('areas', (q) => q.select('id', 'name'))
      .preload('purchaseOrder', (q) => q.select('id', 'po_number', 'article', 'qty_order'))
      .preload('items', (iq) =>
        iq
          .orderBy('id', 'asc')
          .preload('modelProcess', (p) => p.preload('area', (a) => a.select('id', 'name')))
          .preload('ctqType', (c) => c.select('id', 'name'))
          .preload('defects', (dq) => dq.preload('processDefect', (pd) => pd.select('id', 'name')))
      )
      .firstOrFail()

    const { sampleSize, totalDefect, defectRate, passRate } = RqcInspectionService.computeMetrics(
      r.items
    )
    const timeLabels = RqcInspectionService.checkingTimeOptions()

    return inertia.render('Admin/Rqc/Show', {
      inspection: {
        id: r.id,
        inspected_date: r.inspectedDate.toFormat('dd LLL yyyy'),
        checking_time: r.checkingTime,
        checking_time_label: timeLabels[r.checkingTime] ?? r.checkingTime,
        cell_name: r.cell?.name ?? null,
        model_name: r.model?.name ?? null,
        areas: r.areas.map((a) => a.name),
        po_number: r.purchaseOrder?.poNumber ?? null,
        article: r.purchaseOrder?.article ?? null,
        qty_order: r.purchaseOrder?.qtyOrder ?? null,
        roving_name: r.user?.name ?? null,
        roving_nik: r.user?.nik ?? null,
        created_by_name: r.creator?.name ?? null,
        note: r.note,
        sample_size: sampleSize,
        total_defect: totalDefect,
        defect_rate: Number((defectRate * 100).toFixed(2)),
        pass_rate: Number((passRate * 100).toFixed(2)),
        items: r.items.map((item) => ({
          id: item.id,
          area_name: item.modelProcess?.area?.name ?? 'Lainnya',
          process_name: item.modelProcess?.name ?? '—',
          ctq_type_name: item.ctqType?.name ?? '—',
          qty_check: Number(item.qtyCheck),
          qty_defect: Number(item.qtyDefect),
          defects: item.defects.map((d) => ({
            id: d.id,
            name: d.processDefect?.name ?? '—',
            qty: Number(d.qty),
            root_cause: d.rootCause,
            action_plan: d.actionPlan,
            stop_line_duration: d.stopLineDuration,
            corrective: d.corrective,
            photo_url: StorageService.publicUrl(d.photo || item.photo),
            photo_action_plan_url: StorageService.publicUrl(
              d.photoActionPlan || item.photoActionPlan
            ),
          })),
        })),
      },
    })
  }

  async create({ inertia }: HttpContext) {
    const [rovings, cells] = await Promise.all([
      User.query()
        .where('role', 'roving')
        .where('is_active', true)
        .preload('assignedModels', (m) =>
          m
            .where('models.is_active', true)
            .whereHas('processes', (p) => p.where('is_active', true))
            .orderBy('name', 'asc')
        )
        .orderBy('name', 'asc'),
      Cell.query().select('id', 'name', 'factory').orderBy('name', 'asc'),
    ])

    return inertia.render('Admin/Rqc/Create', {
      today: DateTime.now().toISODate(),
      rovings: rovings.map((u) => ({
        id: u.id,
        name: u.name,
        nik: u.nik,
        models: u.assignedModels.map((m) => ({ id: m.id, name: m.name })),
      })),
      cells: cells.map((c) => ({ id: c.id, name: c.name, factory: c.factory })),
      checkingTimes: RqcInspectionService.checkingTimeOptions(),
    })
  }

  async modelSetup({ params, response }: HttpContext) {
    const model = await Model.findOrFail(params.model)
    const areas = await RqcSetup.areas(model.id)
    const [processes, orders] = await Promise.all([
      RqcSetup.processes(
        model.id,
        areas.map((a) => a.id)
      ),
      PurchaseOrder.query()
        .where('model_id', model.id)
        .select('id', 'po_number', 'article', 'qty_order')
        .orderBy('id', 'desc')
        .limit(200),
    ])

    return response.json({
      orders: orders.map((po) => ({
        id: po.id,
        po_number: po.poNumber,
        article: po.article,
        qty_order: po.qtyOrder,
      })),
      areas: areas.map((a) => ({ id: a.id, name: a.name })),
      processes: processes.map((p) => ({
        id: p.id,
        area_id: p.areaId,
        area_name: p.area?.name ?? '',
        name: p.name,
        ctq_type_name: p.ctqType?.name ?? '—',
        qty_check_default: Number(p.qtyCheckDefault),
        is_usp: Boolean(p.isUsp),
        defects: p.defects.map((d) => ({ id: d.id, name: d.name })),
      })),
    })
  }

  async store({ request, auth, response, session }: HttpContext) {
    const actor = auth.getUserOrFail()
    const raw = request.all()
    const items = await prepareDefectPhotos(raw.items, false)

    try {
      const inspection = await RqcInspectionService.create(
        {
          user_id: Number(raw.user_id),
          inspected_date: raw.inspected_date,
          checking_time: raw.checking_time,
          cell_id: Number(raw.cell_id),
          model_id: Number(raw.model_id),
          purchase_order_id: Number(raw.purchase_order_id),
          area_ids: RqcSetup.normalizeAreaIds(raw.area_ids),
          note: raw.note ?? null,
          items,
        },
        actor
      )

      const warning = await RqcInspectionService.overflowWarning(inspection)
      session.flash('success', 'Input RQC berhasil disimpan.')
      if (warning) session.flash('warning', warning)
      return response.redirect(`/admin/rqc-inspections/${inspection.id}`)
    } catch (err) {
      if (err instanceof RqcValidationError) {
        session.flash('errors', err.messages)
        return response.redirect().back()
      }
      throw err
    }
  }

  async edit({ params, inertia }: HttpContext) {
    const r = await RqcInspection.query()
      .where('id', params.rqcInspection)
      .preload('user', (q) => q.select('id', 'name', 'nik'))
      .preload('model', (q) => q.select('id', 'name'))
      .preload('areas', (q) => q.select('id', 'name'))
      .preload('items', (iq) =>
        iq
          .orderBy('id', 'asc')
          .preload('modelProcess', (p) => p.preload('area', (a) => a.select('id', 'name')).preload('defects'))
          .preload('ctqType', (c) => c.select('id', 'name'))
          .preload('defects', (dq) => dq.preload('processDefect', (pd) => pd.select('id', 'name')))
      )
      .firstOrFail()

    const modelId = Number(r.modelId)
    const areas = await RqcSetup.areas(modelId, r.areas.map((a) => Number(a.id)))
    const [areaProcesses, rovings, cells, orders] = await Promise.all([
      RqcSetup.processes(
        modelId,
        areas.map((a) => a.id)
      ),
      User.query()
        .where('role', 'roving')
        .where((q) => q.where('is_active', true).orWhere('id', r.userId))
        .select('id', 'name', 'nik')
        .orderBy('name', 'asc'),
      Cell.query().select('id', 'name', 'factory').orderBy('name', 'asc'),
      PurchaseOrder.query()
        .where('model_id', modelId)
        .select('id', 'po_number', 'article')
        .orderBy('id', 'desc')
        .limit(200),
    ])

    const existingItems = new Map(r.items.map((i) => [Number(i.modelProcessId), i]))
    const allProcesses = areaProcesses.map((p) => {
      const existing = existingItems.get(Number(p.id))
      return {
        id: p.id,
        area_id: p.areaId,
        area_name: p.area?.name ?? '',
        name: p.name,
        ctq_type_name: existing?.ctqType?.name ?? p.ctqType?.name ?? '—',
        qty_check: existing ? Number(existing.qtyCheck) : Number(p.qtyCheckDefault),
        is_usp: Boolean(p.isUsp),
        defects: p.defects.map((d) => ({ id: d.id, name: d.name })),
      }
    })

    const initialDefects: Record<number, Record<number, Record<string, unknown>>> = {}
    for (const item of r.items) {
      for (const d of item.defects) {
        if (!initialDefects[item.modelProcessId]) initialDefects[item.modelProcessId] = {}
        initialDefects[item.modelProcessId][d.processDefectId] = {
          qty: Number(d.qty),
          root_cause: d.rootCause ?? '',
          action_plan: d.actionPlan ?? '',
          stop_line_duration: d.stopLineDuration ?? '',
          corrective: d.corrective ?? '',
          photo_url: StorageService.publicUrl(d.photo || item.photo),
          photo_action_plan_url: StorageService.publicUrl(
            d.photoActionPlan || item.photoActionPlan
          ),
        }
      }
    }

    return inertia.render('Admin/Rqc/Edit', {
      inspection: {
        id: r.id,
        user_id: r.userId,
        inspected_date: r.inspectedDate.toISODate(),
        checking_time: r.checkingTime,
        cell_id: r.cellId,
        model_id: r.modelId,
        model_name: r.model?.name ?? null,
        purchase_order_id: r.purchaseOrderId,
        area_ids: r.areas.map((a) => a.id),
        note: r.note ?? '',
        defects: initialDefects,
      },
      options: {
        rovings: rovings.map((u) => ({ id: u.id, name: u.name, nik: u.nik })),
        cells: cells.map((c) => ({ id: c.id, name: c.name, factory: c.factory })),
        orders: orders.map((po) => ({
          id: po.id,
          po_number: po.poNumber,
          article: po.article,
        })),
        areas: areas.map((a) => ({ id: a.id, name: a.name })),
        processes: allProcesses,
        checkingTimes: RqcInspectionService.checkingTimeOptions(),
      },
    })
  }

  async update({ params, request, auth, response, session }: HttpContext) {
    const actor = auth.getUserOrFail()
    const r = await RqcInspection.findOrFail(params.rqcInspection)
    const raw = request.all()
    const items = await prepareDefectPhotos(raw.items, true)

    try {
      await RqcInspectionService.update(
        r,
        {
          user_id: Number(raw.user_id),
          inspected_date: raw.inspected_date,
          checking_time: raw.checking_time,
          cell_id: Number(raw.cell_id),
          model_id: Number(raw.model_id),
          purchase_order_id: Number(raw.purchase_order_id),
          area_ids: RqcSetup.normalizeAreaIds(raw.area_ids),
          note: raw.note ?? null,
          items,
          sync_items: true,
        },
        actor
      )

      session.flash('success', 'Koreksi sesi RQC berhasil disimpan.')
      return response.redirect(`/admin/rqc-inspections/${r.id}`)
    } catch (err) {
      if (err instanceof RqcValidationError) {
        session.flash('errors', err.messages)
        return response.redirect().back()
      }
      throw err
    }
  }

  async destroy({ params, auth, response, session }: HttpContext) {
    const r = await RqcInspection.findOrFail(params.rqcInspection)
    const id = r.id
    await r.delete()

    await ActivityLogService.log({
      logName: 'rqc',
      description: `Sesi RQC #${id} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\RqcInspection',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', 'Sesi RQC dihapus.')
    return response.redirect('/admin/rqc-inspections')
  }

  async bulkDestroy({ request, auth, response, session }: HttpContext) {
    const rawIds = request.input('ids', [])
    const ids = (Array.isArray(rawIds) ? rawIds : [])
      .map((id: unknown) => Number(id))
      .filter((n: number) => n > 0)

    if (ids.length === 0) {
      session.flash('error', 'Pilih minimal satu sesi RQC.')
      return response.redirect().back()
    }

    const deleted = await RqcInspection.query().whereIn('id', ids).delete()
    const count = Array.isArray(deleted) ? deleted.length : Number(deleted)

    await ActivityLogService.log({
      logName: 'rqc',
      description: `${count} sesi RQC dihapus massal`,
      event: 'deleted',
      causerId: auth.user?.id ?? null,
      properties: { ids },
    })

    session.flash('success', `${count} sesi RQC terpilih berhasil dihapus.`)
    return response.redirect().back()
  }
}
