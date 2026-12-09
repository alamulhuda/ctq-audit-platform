import { DateTime } from 'luxon'
import type { HttpContext } from '@adonisjs/core/http'
import type { MultipartFile } from '@adonisjs/core/bodyparser'
import Area from '#models/area'
import Cell from '#models/cell'
import DashboardSetting from '#models/dashboard_setting'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import PurchaseOrder from '#models/purchase_order'
import RqcInspection from '#models/rqc_inspection'
import RqcItem from '#models/rqc_item'
import RqcItemDefect from '#models/rqc_item_defect'
import { formatPaginator } from '#services/pagination_helper'
import RqcInspectionService, {
  RqcValidationError,
  type RqcItemPayload,
} from '#services/rqc_inspection_service'
import RqcSetup from '#services/rqc_setup'
import StorageService from '#services/storage_service'

function isUploadFile(val: unknown): val is MultipartFile {
  return Boolean(val && typeof val === 'object' && 'move' in val && 'clientName' in val)
}

async function processUploadedDefectPhotos(
  rawItems: unknown,
  isUpdate: boolean
): Promise<RqcItemPayload[]> {
  if (!Array.isArray(rawItems)) return []
  const dirs = {
    photo: 'rqc/defect-photos',
    photo_action_plan: 'rqc/action-plan-photos',
  } as const

  const result: RqcItemPayload[] = []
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

    result.push({
      model_process_id: Number((item as { model_process_id?: unknown }).model_process_id),
      defects: defectsOut as unknown as RqcItemPayload['defects'],
    })
  }
  return result
}

export default class RqcInputController {
  async index({ auth, inertia }: HttpContext) {
    const user = auth.getUserOrFail()
    const today = DateTime.now().toISODate()!

    const [models, assignedCheck, todaySessions] = await Promise.all([
      Model.query()
        .where('is_active', true)
        .whereHas('assignedUsers', (q) => q.where('users.id', user.id))
        .whereHas('processes', (q) => q.where('is_active', true))
        .preload('purchaseOrders', (q) => q.select('id', 'model_id', 'po_number'))
        .withCount('purchaseOrders')
        .withCount('processes', (q) => q.where('is_active', true).as('active_processes_count'))
        .orderBy('name', 'asc'),
      user.related('assignedModels').query().first(),
      RqcInspection.query()
        .where('user_id', user.id)
        .whereRaw('inspected_date = ?', [today])
        .withAggregate('items', (q) => q.sum('qty_defect').as('items_sum_qty_defect'))
        .withAggregate('items', (q) => q.sum('qty_check').as('items_sum_qty_check')),
    ])

    const todayCount = todaySessions.length
    const todayDefect = todaySessions.reduce(
      (s, r) => s + Number(r.$extras.items_sum_qty_defect ?? 0),
      0
    )
    const todaySample = todaySessions.reduce(
      (s, r) => s + Number(r.$extras.items_sum_qty_check ?? 0),
      0
    )

    return inertia.render('Rqc/Index', {
      models: models.map((m) => ({
        id: m.id,
        name: m.name,
        processes_count: Number(m.$extras.active_processes_count ?? 0),
        purchase_orders_count: Number(m.$extras.purchaseOrders_count ?? 0),
        po_numbers: m.purchaseOrders.map((po) => po.poNumber),
      })),
      hasAssignments: Boolean(assignedCheck),
      todayCount,
      todaySummary: {
        sessions: todayCount,
        defect: todayDefect,
        models: new Set(todaySessions.map((s) => s.modelId)).size,
        pass_rate: todaySample > 0 ? Math.max(0, 1 - todayDefect / todaySample) : null,
      },
      dailySessionTarget: RqcInspectionService.DAILY_SESSION_TARGET,
      defaultSamplePerProcess: RqcInspectionService.DEFAULT_SAMPLE_PER_PROCESS,
    })
  }

  async create({ params, auth, response, inertia }: HttpContext) {
    const user = auth.getUserOrFail()
    const model = await Model.findOrFail(params.model)
    if (!model.isActive) {
      return response.notFound('Model ini sudah dinonaktifkan.')
    }
    if (!(await user.hasModel(model.id))) {
      return response.forbidden('Model ini bukan bagian tugas Anda.')
    }

    const activeProcs = await ModelProcess.query()
      .where('model_id', model.id)
      .where('is_active', true)
      .select('area_id')
    if (activeProcs.length === 0) {
      return response.notFound('Model ini belum punya setup CTQ aktif.')
    }

    const areaIds = [...new Set(activeProcs.map((p) => Number(p.areaId)))]
    const today = DateTime.now().toISODate()!

    const [areas, cells, purchaseOrders, doneToday, dashSetting] = await Promise.all([
      Area.query()
        .whereIn('id', areaIds)
        .withCount('modelProcesses', (q) =>
          q.where('model_id', model.id).where('is_active', true).as('active_count')
        )
        .orderBy('name', 'asc'),
      Cell.query().orderBy('factory', 'asc').orderBy('name', 'asc'),
      PurchaseOrder.query().where('model_id', model.id).orderBy('po_number', 'asc'),
      RqcInspection.query()
        .where('user_id', user.id)
        .whereRaw('inspected_date = ?', [today])
        .select('id', 'inspected_date', 'checking_time', 'cell_id'),
      DashboardSetting.current(),
    ])

    return inertia.render('Rqc/Input', {
      model: { id: model.id, name: model.name },
      areas: areas.map((a) => ({
        id: a.id,
        name: a.name,
        processes_count: Number(a.$extras.active_count ?? 0),
      })),
      cells: cells.map((c) => ({ id: c.id, name: c.name, factory: c.factory })),
      purchaseOrders: purchaseOrders.map((po) => ({
        id: po.id,
        po_number: po.poNumber,
        article: po.article,
        qty_order: Number(po.qtyOrder ?? 0),
        destination: po.destination,
      })),
      checkingTimes: RqcInspectionService.checkingTimeOptions(),
      today,
      defaultSamplePerProcess: RqcInspectionService.DEFAULT_SAMPLE_PER_PROCESS,
      dailyThreshold: Number(dashSetting.dailyDefectThreshold),
      doneToday: doneToday.map((i) => ({
        id: i.id,
        inspected_date: i.inspectedDate.toISODate(),
        checking_time: i.checkingTime,
        cell_id: i.cellId,
      })),
    })
  }

  async setup({ params, request, auth, response }: HttpContext) {
    const user = auth.getUserOrFail()
    const model = await Model.findOrFail(params.model)
    if (!model.isActive) return response.notFound({ message: 'Model ini sudah dinonaktifkan.' })
    if (!(await user.hasModel(model.id))) {
      return response.forbidden({ message: 'Model ini bukan bagian tugas Anda.' })
    }

    const areaIds = RqcSetup.normalizeAreaIds(request.input('area_ids'))
    if (areaIds.length === 0) {
      return response.unprocessableEntity({
        errors: { area_ids: ['Pilih minimal satu area.'] },
      })
    }

    const processes = await RqcSetup.processes(model.id, areaIds)
    return response.json({
      processes: processes.map((p) => ({
        id: p.id,
        name: p.name,
        area_id: Number(p.areaId),
        area_name: p.area?.name ?? null,
        ctq_type: p.ctqType?.name ?? null,
        qty_check: Number(p.qtyCheckDefault),
        is_usp: Boolean(p.isUsp),
        defects: p.defects.map((d) => ({ id: d.id, name: d.name })),
      })),
    })
  }

  async checkSession({ request, auth, response }: HttpContext) {
    const user = auth.getUserOrFail()
    const inspectedDate = String(request.input('inspected_date', '')).trim()
    const checkingTime = String(request.input('checking_time', '')).trim()
    const cellId = Number(request.input('cell_id', 0))

    if (!inspectedDate || !checkingTime || !cellId) {
      return response.json({ exists: false, inspection_id: null, areas: [], message: null })
    }

    const inspection = await RqcInspection.query()
      .where('user_id', user.id)
      .whereRaw('inspected_date = ?', [inspectedDate])
      .where('checking_time', checkingTime)
      .where('cell_id', cellId)
      .preload('areas', (q) => q.select('id', 'name'))
      .first()

    return response.json({
      exists: inspection !== null,
      inspection_id: inspection?.id ?? null,
      areas: inspection ? inspection.areas.map((a) => ({ id: a.id, name: a.name })) : [],
      message: inspection
        ? 'Sesi ini sudah diinput untuk tanggal, waktu, dan cell yang sama. Buka sesi tersebut untuk menambah area.'
        : null,
    })
  }

  async store({ params, request, auth, response, session }: HttpContext) {
    const user = auth.getUserOrFail()
    const model = await Model.findOrFail(params.model)
    if (!model.isActive) return response.notFound('Model ini sudah dinonaktifkan.')
    if (!(await user.hasModel(model.id))) {
      return response.forbidden('Model ini bukan bagian tugas Anda.')
    }

    const raw = request.all()
    const items = await processUploadedDefectPhotos(raw.items, false)

    try {
      const inspection = await RqcInspectionService.create(
        {
          inspected_date: raw.inspected_date,
          checking_time: raw.checking_time,
          cell_id: Number(raw.cell_id),
          model_id: model.id,
          purchase_order_id: Number(raw.purchase_order_id),
          area_ids: RqcSetup.normalizeAreaIds(raw.area_ids),
          note: raw.note ?? null,
          items,
        },
        user
      )

      const warning = await RqcInspectionService.overflowWarning(inspection)
      session.flash('success', 'Sesi RQC tersimpan.')
      if (warning) session.flash('warning', warning)
      return response.redirect('/rqc/riwayat')
    } catch (err) {
      if (err instanceof RqcValidationError) {
        session.flash('errors', err.messages)
        return response.redirect().back()
      }
      throw err
    }
  }

  async profile({ auth, inertia }: HttpContext) {
    const user = auth.getUserOrFail()
    const models = await user
      .related('assignedModels')
      .query()
      .withCount('processes', (q) => q.where('is_active', true).as('active_count'))
      .orderBy('name', 'asc')

    return inertia.render('Rqc/Profile', {
      profile: {
        name: user.name,
        nik: user.nik,
        email: user.email,
        role: 'Roving',
        is_active: Boolean(user.isActive),
        joined_at: user.createdAt ? user.createdAt.toISODate() : null,
      },
      models: models.map((m) => ({
        id: m.id,
        name: m.name,
        is_active: Boolean(m.isActive),
        processes_count: Number(m.$extras.active_count ?? 0),
      })),
    })
  }

  async history({ request, auth, inertia }: HttpContext) {
    const user = auth.getUserOrFail()
    const rawPeriod = String(request.input('period', 'all'))
    let period = ['all', 'today', 'week', 'month', 'date'].includes(rawPeriod) ? rawPeriod : 'all'
    let dateStr: string | null = null
    if (period === 'date') {
      const parsed = DateTime.fromISO(String(request.input('date', '')))
      if (parsed.isValid) {
        dateStr = parsed.toISODate()
      } else {
        period = 'all'
      }
    }

    const page = Math.max(1, Number(request.input('page', 1)) || 1)
    const now = DateTime.now()

    const query = RqcInspection.query()
      .where('user_id', user.id)
      .preload('model', (q) => q.select('id', 'name'))
      .preload('areas', (q) => q.select('id', 'name'))
      .preload('cell', (q) => q.select('id', 'name'))
      .preload('purchaseOrder', (q) => q.select('id', 'po_number', 'article'))
      .preload('items', (q) => q.select('id', 'rqc_inspection_id', 'qty_check', 'qty_defect'))
      .orderBy('inspected_date', 'desc')
      .orderBy('id', 'desc')

    if (period === 'today') {
      query.whereRaw('inspected_date = ?', [now.toISODate()!])
    } else if (period === 'week') {
      query.whereBetween('inspected_date', [
        now.startOf('week').toISODate()!,
        now.endOf('week').toISODate()!,
      ])
    } else if (period === 'month') {
      query.whereRaw('EXTRACT(YEAR FROM inspected_date) = ? AND EXTRACT(MONTH FROM inspected_date) = ?', [
        now.year,
        now.month,
      ])
    } else if (period === 'date' && dateStr) {
      query.whereRaw('inspected_date = ?', [dateStr])
    }

    const paginator = await query.paginate(page, 15)
    const sessions = formatPaginator(paginator, request, (insp: RqcInspection) => {
      const { totalDefect, defectRate, passRate } = RqcInspectionService.computeMetrics(insp.items)
      return {
        id: insp.id,
        inspected_date: insp.inspectedDate.toISODate(),
        checking_time: insp.checkingTime,
        model: insp.model?.name ?? null,
        areas: insp.areas.map((a) => a.name),
        cell: insp.cell?.name ?? null,
        po_number: insp.purchaseOrder?.poNumber ?? null,
        article: insp.purchaseOrder?.article ?? null,
        processes_count: insp.items.length,
        total_defect: totalDefect,
        defect_rate: defectRate,
        pass_rate: passRate,
      }
    })

    return inertia.render('Rqc/History', {
      sessions,
      filters: { period, date: dateStr },
    })
  }

  async show({ params, auth, response, inertia }: HttpContext) {
    const user = auth.getUserOrFail()
    const insp = await RqcInspection.query()
      .where('id', params.inspection)
      .preload('model', (q) => q.select('id', 'name'))
      .preload('areas', (q) => q.select('id', 'name'))
      .preload('cell', (q) => q.select('id', 'name'))
      .preload('purchaseOrder', (q) => q.select('id', 'po_number', 'article'))
      .preload('items', (q) =>
        q
          .orderBy('id', 'asc')
          .preload('modelProcess', (p) => p.preload('area', (a) => a.select('id', 'name')))
          .preload('ctqType', (c) => c.select('id', 'name'))
          .preload('defects', (d) => d.preload('processDefect', (pd) => pd.select('id', 'name')))
      )
      .firstOrFail()

    if (Number(insp.userId) !== Number(user.id)) {
      return response.forbidden('Sesi ini bukan milik Anda.')
    }

    const { totalDefect, defectRate, passRate } = RqcInspectionService.computeMetrics(insp.items)

    return inertia.render('Rqc/Show', {
      session: {
        id: insp.id,
        inspected_date: insp.inspectedDate.toISODate(),
        checking_time: insp.checkingTime,
        model: insp.model?.name ?? null,
        areas: insp.areas.map((a) => ({ id: a.id, name: a.name })),
        cell: insp.cell?.name ?? null,
        po_number: insp.purchaseOrder?.poNumber ?? null,
        article: insp.purchaseOrder?.article ?? null,
        note: insp.note,
        total_defect: totalDefect,
        defect_rate: defectRate,
        pass_rate: passRate,
        items: insp.items.map((item) => ({
          id: item.id,
          process: item.modelProcess?.name ?? null,
          area_id: Number(item.modelProcess?.areaId ?? 0),
          area_name: item.modelProcess?.area?.name ?? null,
          is_usp: Boolean(item.modelProcess?.isUsp),
          ctq_type: item.ctqType?.name ?? null,
          qty_check: Number(item.qtyCheck),
          qty_defect: Number(item.qtyDefect),
          photo: StorageService.publicUrl(item.photo),
          photo_action_plan: StorageService.publicUrl(item.photoActionPlan),
          action_plan: item.actionPlan,
          stop_line_duration: item.stopLineDuration,
          root_cause: item.rootCause,
          corrective: item.corrective,
          defects: item.defects
            .filter((d) => Number(d.qty) > 0)
            .map((d) => ({
              id: d.id,
              process_defect_id: Number(d.processDefectId),
              name: d.processDefect?.name ?? null,
              qty: Number(d.qty),
              photo: StorageService.publicUrl(d.photo),
              photo_action_plan: StorageService.publicUrl(d.photoActionPlan),
              action_plan: d.actionPlan,
              stop_line_duration: d.stopLineDuration,
              root_cause: d.rootCause,
              corrective: d.corrective,
            })),
        })),
      },
    })
  }

  async edit({ params, auth, response, inertia }: HttpContext) {
    const user = auth.getUserOrFail()
    const insp = await RqcInspection.query()
      .where('id', params.inspection)
      .preload('model', (q) => q.select('id', 'name'))
      .preload('areas', (q) => q.select('id', 'name'))
      .preload('cell', (q) => q.select('id', 'name'))
      .preload('purchaseOrder', (q) => q.select('id', 'po_number', 'article'))
      .preload('items', (q) =>
        q
          .orderBy('id', 'asc')
          .preload('modelProcess', (p) =>
            p.preload('area', (a) => a.select('id', 'name')).preload('defects')
          )
          .preload('ctqType', (c) => c.select('id', 'name'))
          .preload('defects', (d) => d.preload('processDefect', (pd) => pd.select('id', 'name')))
      )
      .firstOrFail()

    if (Number(insp.userId) !== Number(user.id)) {
      return response.forbidden('Sesi ini bukan milik Anda.')
    }

    const selectedAreaIds = insp.areas.map((a) => Number(a.id))
    const availableAreas = await RqcSetup.areas(Number(insp.modelId), selectedAreaIds)
    const availableProcs = await RqcSetup.processes(
      Number(insp.modelId),
      availableAreas.map((a) => a.id)
    )
    const procsByArea = new Map<number, ModelProcess[]>()
    for (const p of availableProcs) {
      const list = procsByArea.get(Number(p.areaId)) ?? []
      list.push(p)
      procsByArea.set(Number(p.areaId), list)
    }

    const [cells, purchaseOrders] = await Promise.all([
      Cell.query().orderBy('factory', 'asc').orderBy('name', 'asc'),
      PurchaseOrder.query().where('model_id', insp.modelId).orderBy('po_number', 'asc'),
    ])

    const { sampleSize, totalDefect, defectRate, passRate } = RqcInspectionService.computeMetrics(
      insp.items
    )

    const buildDefectOptions = (item: RqcItem) => {
      const existingById = new Map<number, RqcItemDefect>(
        item.defects.map((d) => [Number(d.processDefectId), d])
      )
      const setupDefects = item.modelProcess?.defects ?? []
      const setupIds = new Set(setupDefects.map((d) => Number(d.id)))
      const detailPayload = (d?: RqcItemDefect) => ({
        qty: Number(d?.qty ?? 0),
        photo_url: StorageService.publicUrl(d?.photo),
        photo_action_plan_url: StorageService.publicUrl(d?.photoActionPlan),
        action_plan: d?.actionPlan ?? '',
        stop_line_duration: d?.stopLineDuration ?? '',
        root_cause: d?.rootCause ?? '',
        corrective: d?.corrective ?? '',
      })

      const opts = setupDefects.map((d) => ({
        process_defect_id: Number(d.id),
        name: d.name,
        ...detailPayload(existingById.get(Number(d.id))),
      }))
      for (const d of item.defects) {
        if (!setupIds.has(Number(d.processDefectId))) {
          opts.push({
            process_defect_id: Number(d.processDefectId),
            name: d.processDefect?.name ?? 'Defect lama',
            ...detailPayload(d),
          })
        }
      }
      return opts
    }

    return inertia.render('Rqc/Edit', {
      cells: cells.map((c) => ({ id: c.id, name: c.name, factory: c.factory })),
      purchaseOrders: purchaseOrders.map((po) => ({
        id: po.id,
        po_number: po.poNumber,
        article: po.article,
        qty_order: Number(po.qtyOrder ?? 0),
        destination: po.destination,
      })),
      checkingTimes: RqcInspectionService.checkingTimeOptions(),
      session: {
        id: insp.id,
        inspected_date: insp.inspectedDate.toISODate(),
        checking_time: insp.checkingTime,
        cell_id: insp.cellId,
        purchase_order_id: insp.purchaseOrderId,
        model: insp.model?.name ?? null,
        area_ids: selectedAreaIds,
        areas: insp.areas.map((a) => ({ id: a.id, name: a.name })),
        available_areas: availableAreas.map((a) => {
          const areaProcs = procsByArea.get(Number(a.id)) ?? []
          return {
            id: a.id,
            name: a.name,
            processes_count: areaProcs.length,
            selected: selectedAreaIds.includes(Number(a.id)),
            processes: areaProcs.map((p) => ({
              id: p.id,
              name: p.name,
              area_id: Number(p.areaId),
              area_name: p.area?.name ?? null,
              ctq_type: p.ctqType?.name ?? null,
              qty_check: Number(p.qtyCheckDefault),
              is_usp: Boolean(p.isUsp),
              defects: p.defects.map((d) => ({ id: d.id, name: d.name })),
            })),
          }
        }),
        cell: insp.cell?.name ?? null,
        po_number: insp.purchaseOrder?.poNumber ?? null,
        article: insp.purchaseOrder?.article ?? null,
        note: insp.note,
        total_defect: totalDefect,
        defect_rate: defectRate,
        pass_rate: passRate,
        sample_size: sampleSize,
        items: insp.items.map((item) => ({
          id: item.id,
          model_process_id: item.modelProcessId,
          process: item.modelProcess?.name ?? null,
          area_id: Number(item.modelProcess?.areaId ?? 0),
          area_name: item.modelProcess?.area?.name ?? null,
          is_usp: Boolean(item.modelProcess?.isUsp),
          ctq_type: item.ctqType?.name ?? null,
          qty_check: Number(item.qtyCheck),
          qty_defect: Number(item.qtyDefect),
          photo: StorageService.publicUrl(item.photo),
          photo_action_plan: StorageService.publicUrl(item.photoActionPlan),
          action_plan: item.actionPlan,
          stop_line_duration: item.stopLineDuration,
          root_cause: item.rootCause,
          corrective: item.corrective,
          defects: buildDefectOptions(item),
        })),
      },
    })
  }

  async update({ params, request, auth, response, session }: HttpContext) {
    const user = auth.getUserOrFail()
    const insp = await RqcInspection.findOrFail(params.inspection)
    if (Number(insp.userId) !== Number(user.id)) {
      return response.forbidden('Sesi ini bukan milik Anda.')
    }

    const raw = request.all()
    const items = await processUploadedDefectPhotos(raw.items, true)

    try {
      await RqcInspectionService.update(
        insp,
        {
          checking_time: raw.checking_time,
          cell_id: raw.cell_id ? Number(raw.cell_id) : undefined,
          purchase_order_id: raw.purchase_order_id ? Number(raw.purchase_order_id) : undefined,
          area_ids: raw.area_ids ? RqcSetup.normalizeAreaIds(raw.area_ids) : undefined,
          items,
        },
        user
      )

      session.flash('success', 'Perubahan sesi RQC tersimpan.')
      return response.redirect(`/rqc/riwayat/${insp.id}`)
    } catch (err) {
      if (err instanceof RqcValidationError) {
        session.flash('errors', err.messages)
        return response.redirect().back()
      }
      throw err
    }
  }
}
