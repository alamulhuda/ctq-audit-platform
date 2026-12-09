import { DateTime } from 'luxon'
import db from '@adonisjs/lucid/services/db'
import Cell from '#models/cell'
import CtqType from '#models/ctq_type'
import DashboardSetting from '#models/dashboard_setting'
import Model from '#models/model'
import ModelCell from '#models/model_cell'
import ModelProcess from '#models/model_process'
import ProcessDefect from '#models/process_defect'
import PurchaseOrder from '#models/purchase_order'
import DashboardFilters, { type ResolvedDashboardPeriod } from '#services/dashboard_filters'
import DashboardPeriods from '#services/dashboard_periods'
import DashboardWidgets from '#services/dashboard_widgets'
import ModelCellVisibility from '#services/model_cell_visibility'
import StorageService from '#services/storage_service'

function toIsoDateString(val: unknown): string {
  if (val instanceof Date) {
    return DateTime.fromJSDate(val).toISODate()!
  }
  return String(val ?? '').slice(0, 10)
}

/**
 * Agregasi dashboard auditor (Vue) untuk PostgreSQL.
 *
 * Sampel = jumlah `rqc_items.qty_check` (snapshot setup CTQ per proses),
 * bukan jumlah sesi dikali angka tetap. Defect dan sampel dijumlahkan lebih
 * dulu sebelum dibagi; persentase tidak pernah dirata-ratakan.
 *
 * Hanya item milik proses aktif yang dihitung, sama seperti panel area/proses.
 */
export default class AuditDashboardService {
  static async summary(filters: DashboardFilters) {
    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const period = filters.resolvedPeriod()

    const [row, modelsRow, threshold] = await Promise.all([
      this.buildItemQuery(filters, period, visibleCells)
        .select(db.raw('COUNT(DISTINCT rqc_inspections.id) as sessions'))
        .select(db.raw('COALESCE(SUM(rqc_items.qty_check), 0) as sample'))
        .select(db.raw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect'))
        .first(),
      this.buildItemQuery(filters, period, visibleCells)
        .countDistinct('rqc_inspections.model_id as total')
        .first(),
      filters.threshold(),
    ])

    const sessions = Number(row?.sessions ?? 0)
    const sample = Number(row?.sample ?? 0)
    const defect = Number(row?.defect ?? 0)

    return {
      sessions,
      sample,
      defect,
      defect_rate: sample > 0 ? defect / sample : null,
      pass_rate: sample > 0 ? 1 - defect / sample : null,
      threshold,
      models: Number(modelsRow?.total ?? 0),
    }
  }

  static async series(filters: DashboardFilters, period?: ResolvedDashboardPeriod) {
    const resolvedPeriod = period ?? filters.resolvedPeriod()
    const expression = DashboardPeriods.expression(resolvedPeriod, 'rqc_inspections.inspected_date')
    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)

    const [rows, threshold] = await Promise.all([
      this.buildItemQuery(filters, resolvedPeriod, visibleCells)
        .select(db.raw(`${expression} as bucket`))
        .select(db.raw('COUNT(DISTINCT rqc_inspections.id) as sessions'))
        .select(db.raw('COALESCE(SUM(rqc_items.qty_check), 0) as sample'))
        .select(db.raw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect'))
        .groupByRaw(expression)
        .orderBy('bucket', 'asc'),
      this.thresholdFor(resolvedPeriod),
    ])

    const rowsByBucket = new Map(rows.map((r) => [String(r.bucket), r]))

    return DashboardPeriods.keys(filters, resolvedPeriod).map((bucket) => {
      const row = rowsByBucket.get(bucket.key)
      const sample = Number(row?.sample ?? 0)
      const defect = Number(row?.defect ?? 0)

      return {
        key: bucket.key,
        label: bucket.label,
        month: bucket.month ?? null,
        year: bucket.year,
        start: bucket.start,
        end: bucket.end,
        sessions: Number(row?.sessions ?? 0),
        sample,
        defect,
        defect_rate: sample > 0 ? defect / sample : null,
        pass_rate: sample > 0 ? 1 - defect / sample : null,
        threshold,
      }
    })
  }

  static async areaSummaries(filters: DashboardFilters, modelId: number) {
    const modelFilters = filters.withModel(modelId)

    const processes = await ModelProcess.query()
      .where('is_active', true)
      .where('model_id', modelId)
      .preload('area', (q) => q.select(['id', 'name']))
      .orderBy('sort_order', 'asc')
      .orderBy('name', 'asc')

    const byArea = new Map<number, ModelProcess[]>()
    for (const proc of processes) {
      const areaId = Number(proc.areaId)
      if (!byArea.has(areaId)) byArea.set(areaId, [])
      byArea.get(areaId)!.push(proc)
    }

    const result = await Promise.all(
      [...byArea.entries()].map(async ([areaId, group]) => {
        const s = await this.summary(modelFilters.withArea(areaId))
        return {
          id: areaId,
          name: group[0]?.area?.name ?? 'Area',
          defect_rate: s.defect_rate,
          pass_rate: s.pass_rate,
          sample: s.sample,
          defect: s.defect,
          sessions: s.sessions,
          process_count: group.length,
        }
      })
    )

    result.sort((a, b) => a.name.localeCompare(b.name))
    return result
  }

  static async processRates(filters: DashboardFilters, modelId: number, areaId: number) {
    const scopedFilters = filters.withModel(modelId).withArea(areaId).withProcess(null)
    const visibleCells = await ModelCellVisibility.forModel(scopedFilters.modelId)

    const [rows, processes] = await Promise.all([
      this.buildItemQuery(scopedFilters, scopedFilters.resolvedPeriod(), visibleCells)
        .select('model_processes.id as process_id')
        .select('model_processes.name as process_name')
        .select(db.raw('COALESCE(SUM(rqc_items.qty_check), 0) as sample'))
        .select(db.raw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect'))
        .groupBy('model_processes.id', 'model_processes.name'),
      ModelProcess.query()
        .where('is_active', true)
        .where('model_id', modelId)
        .where('area_id', areaId)
        .orderBy('sort_order', 'asc')
        .orderBy('name', 'asc'),
    ])

    const rowsByProcess = new Map(rows.map((r) => [Number(r.process_id), r]))

    return processes.map((process) => {
      const row = rowsByProcess.get(Number(process.id))
      const sample = Number(row?.sample ?? 0)
      const defect = Number(row?.defect ?? 0)

      return {
        id: Number(process.id),
        name: process.name,
        sample,
        defect,
        defect_rate: sample > 0 ? defect / sample : null,
      }
    })
  }

  static async uspGroupSummary(filters: DashboardFilters, processIds: number[]) {
    if (processIds.length === 0) {
      return {
        sessions: 0,
        sample: 0,
        defect: 0,
        defect_rate: null,
        pass_rate: null,
      }
    }

    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const row = await this.buildItemQuery(filters, filters.resolvedPeriod(), visibleCells, processIds)
      .select(db.raw('COUNT(DISTINCT rqc_inspections.id) as sessions'))
      .select(db.raw('COALESCE(SUM(rqc_items.qty_check), 0) as sample'))
      .select(db.raw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect'))
      .first()

    const sample = Number(row?.sample ?? 0)
    const defect = Number(row?.defect ?? 0)

    return {
      sessions: Number(row?.sessions ?? 0),
      sample,
      defect,
      defect_rate: sample > 0 ? defect / sample : null,
      pass_rate: sample > 0 ? 1 - defect / sample : null,
    }
  }

  static async uspProcessRates(filters: DashboardFilters, processIds: number[]) {
    if (processIds.length === 0) {
      return []
    }

    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const [rows, processes] = await Promise.all([
      this.buildItemQuery(filters, filters.resolvedPeriod(), visibleCells, processIds)
        .select('model_processes.id as process_id')
        .select(db.raw('COALESCE(SUM(rqc_items.qty_check), 0) as sample'))
        .select(db.raw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect'))
        .groupBy('model_processes.id'),
      ModelProcess.query()
        .where('is_active', true)
        .whereIn('id', processIds)
        .orderBy('sort_order', 'asc')
        .orderBy('name', 'asc'),
    ])

    const rowsByProcess = new Map(rows.map((r) => [Number(r.process_id), r]))

    return processes.map((process) => {
      const row = rowsByProcess.get(Number(process.id))
      const sample = Number(row?.sample ?? 0)
      const defect = Number(row?.defect ?? 0)

      return {
        id: Number(process.id),
        name: process.name,
        sample,
        defect,
        defect_rate: sample > 0 ? defect / sample : null,
      }
    })
  }

  static async uspDefectRates(filters: DashboardFilters, processIds: number[], limit = 10) {
    if (processIds.length === 0) {
      return []
    }

    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const rawRows = await this.buildItemQuery(
      filters,
      filters.resolvedPeriod(),
      visibleCells,
      processIds
    )
      .join('rqc_item_defects', 'rqc_item_defects.rqc_item_id', 'rqc_items.id')
      .join('process_defects', 'process_defects.id', 'rqc_item_defects.process_defect_id')
      .select(db.raw('MIN(process_defects.id) as defect_id'))
      .select('process_defects.name as name')
      .select(db.raw('SUM(rqc_item_defects.qty) as qty'))
      .groupBy('process_defects.name')
      .orderBy('qty', 'desc')
      .orderBy('process_defects.name', 'asc')
      .limit(limit)

    const rows: Array<{ id: number | null; name: string; qty: number; rate: null }> = rawRows.map(
      (row) => ({
        id: Number(row.defect_id),
        name: String(row.name),
        qty: Number(row.qty ?? 0),
        rate: null,
      })
    )

    const hasNoDefect = rows.some((r) => r.name.trim().toLowerCase() === 'no defect')
    if (!hasNoDefect) {
      rows.push({
        id: null,
        name: 'NO DEFECT',
        qty: 0,
        rate: null,
      })
    }

    return rows
  }

  static async ctqTypeBreakdown(filters: DashboardFilters, modelId: number) {
    const scopedFilters = filters
      .withModel(modelId)
      .withCtqType(null)
      .withArea(null)
      .withProcess(null)

    const visibleCells = await ModelCellVisibility.forModel(scopedFilters.modelId)
    const [rows, processes] = await Promise.all([
      this.buildItemQuery(scopedFilters, scopedFilters.resolvedPeriod(), visibleCells)
        .select('model_processes.id as process_id')
        .select(db.raw('COALESCE(SUM(rqc_items.qty_check), 0) as sample'))
        .select(db.raw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect'))
        .groupBy('model_processes.id'),
      ModelProcess.query()
        .where('is_active', true)
        .where('model_id', modelId)
        .preload('area', (q) => q.select(['id', 'name']))
        .preload('ctqType', (q) => q.select(['id', 'name']))
        .orderBy('sort_order', 'asc')
        .orderBy('name', 'asc'),
    ])

    const rowsByProcess = new Map(rows.map((r) => [Number(r.process_id), r]))
    const byType = new Map<number, ModelProcess[]>()
    for (const proc of processes) {
      if (!proc.ctqTypeId || !proc.ctqType) continue
      const typeId = Number(proc.ctqTypeId)
      if (!byType.has(typeId)) byType.set(typeId, [])
      byType.get(typeId)!.push(proc)
    }

    const result = [...byType.entries()].map(([ctqTypeId, group]) => {
      const byArea = new Map<number, ModelProcess[]>()
      for (const proc of group) {
        const areaId = Number(proc.areaId)
        if (!byArea.has(areaId)) byArea.set(areaId, [])
        byArea.get(areaId)!.push(proc)
      }

      const areas = [...byArea.entries()]
        .map(([areaId, areaProcesses]) => {
          const procPayloads = areaProcesses.map((proc) => {
            const r = rowsByProcess.get(Number(proc.id))
            const sample = Number(r?.sample ?? 0)
            const defect = Number(r?.defect ?? 0)
            return {
              id: Number(proc.id),
              name: proc.name,
              sample,
              defect,
              pass_rate: sample > 0 ? 1 - defect / sample : null,
              defect_rate: sample > 0 ? defect / sample : null,
            }
          })

          const sample = procPayloads.reduce((s, p) => s + p.sample, 0)
          const defect = procPayloads.reduce((s, p) => s + p.defect, 0)

          return {
            id: areaId,
            name: areaProcesses[0]?.area?.name ?? 'Area',
            sample,
            defect,
            pass_rate: sample > 0 ? 1 - defect / sample : null,
            defect_rate: sample > 0 ? defect / sample : null,
            processes: procPayloads,
          }
        })
        .sort((a, b) => a.name.localeCompare(b.name))

      const sample = areas.reduce((s, a) => s + a.sample, 0)
      const defect = areas.reduce((s, a) => s + a.defect, 0)

      return {
        id: ctqTypeId,
        name: group[0]?.ctqType?.name ?? 'CTQ',
        sample,
        defect,
        pass_rate: sample > 0 ? 1 - defect / sample : null,
        defect_rate: sample > 0 ? defect / sample : null,
        areas,
      }
    })

    result.sort((a, b) => a.name.localeCompare(b.name))
    return result
  }

  static async defectRates(
    filters: DashboardFilters,
    modelId: number,
    areaId: number,
    limit?: number | null
  ) {
    const scopedFilters = filters.withModel(modelId).withArea(areaId)
    const effectiveLimit =
      limit ?? Math.max(1, Number((await DashboardSetting.current()).topDefectLimit))
    const { sample } = await this.summary(scopedFilters)

    if (sample <= 0) {
      return []
    }

    const visibleCells = await ModelCellVisibility.forModel(scopedFilters.modelId)
    const rows = await this.buildItemQuery(
      scopedFilters,
      scopedFilters.resolvedPeriod(),
      visibleCells
    )
      .join('rqc_item_defects', 'rqc_item_defects.rqc_item_id', 'rqc_items.id')
      .join('process_defects', 'process_defects.id', 'rqc_item_defects.process_defect_id')
      .select('process_defects.id as defect_id')
      .select('process_defects.name as name')
      .select(db.raw('SUM(rqc_item_defects.qty) as qty'))
      .groupBy('process_defects.id', 'process_defects.name')
      .orderBy('qty', 'desc')
      .orderBy('process_defects.name', 'asc')
      .limit(effectiveLimit)

    return rows.map((row) => {
      const qty = Number(row.qty ?? 0)
      return {
        id: Number(row.defect_id),
        name: String(row.name),
        qty,
        rate: qty / sample,
      }
    })
  }

  static async checkingTimeBreakdown(
    filters: DashboardFilters,
    modelId: number,
    areaId: number
  ) {
    const scopedFilters = filters.withModel(modelId).withArea(areaId)
    const visibleCells = await ModelCellVisibility.forModel(scopedFilters.modelId)

    const rows = await this.buildItemQuery(
      scopedFilters,
      scopedFilters.resolvedPeriod(),
      visibleCells
    )
      .select('rqc_inspections.checking_time as checking_time')
      .select(db.raw('COALESCE(SUM(rqc_items.qty_check), 0) as sample'))
      .select(db.raw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect'))
      .groupBy('rqc_inspections.checking_time')

    const rowsByTime = new Map(rows.map((r) => [String(r.checking_time), r]))

    return Object.entries(DashboardFilters.checkingTimes()).map(([value, label]) => {
      const row = rowsByTime.get(value)
      const sample = Number(row?.sample ?? 0)
      const defect = Number(row?.defect ?? 0)

      return {
        value,
        label,
        sample,
        defect,
        defect_rate: sample > 0 ? defect / sample : null,
      }
    })
  }

  static async findingRows(filters: DashboardFilters, limit = 500) {
    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const query = this.buildItemQuery(filters, filters.resolvedPeriod(), visibleCells)

    query
      .join('rqc_item_defects', 'rqc_item_defects.rqc_item_id', 'rqc_items.id')
      .join('process_defects', 'process_defects.id', 'rqc_item_defects.process_defect_id')
      .where('rqc_item_defects.qty', '>', 0)

    if (filters.defectId) {
      query.where('rqc_item_defects.process_defect_id', filters.defectId)
    }

    const rows = await query
      .orderBy('rqc_inspections.inspected_date', 'desc')
      .orderBy('rqc_inspections.id', 'desc')
      .orderBy('rqc_item_defects.id', 'desc')
      .limit(limit)
      .select([
        'rqc_item_defects.id as id',
        'rqc_inspections.inspected_date as inspected_date',
        'rqc_inspections.checking_time as checking_time',
        'process_defects.name as defect_name',
        'rqc_item_defects.photo as photo',
        'rqc_item_defects.action_plan as action_plan',
        'rqc_item_defects.photo_action_plan as photo_action_plan',
        'rqc_item_defects.root_cause as root_cause',
        'rqc_item_defects.corrective as corrective',
        'rqc_item_defects.stop_line_duration as stop_line_duration',
        'model_processes.name as process_name',
        'rqc_items.qty_check as qty_check',
        'rqc_item_defects.qty as qty_defect',
        'rqc_items.photo as item_photo',
        'rqc_items.action_plan as item_action_plan',
        'rqc_items.photo_action_plan as item_photo_action_plan',
      ])

    return rows.map((row) => {
      const qtyCheck = Number(row.qty_check ?? 0)
      const qtyDefect = Number(row.qty_defect ?? 0)
      const photo = (row.photo as string | null) || (row.item_photo as string | null)
      const photoActionPlan =
        (row.photo_action_plan as string | null) || (row.item_photo_action_plan as string | null)

      return {
        id: Number(row.id),
        inspected_date: toIsoDateString(row.inspected_date),
        checking_time: row.checking_time,
        defect: row.defect_name,
        photo_url: StorageService.publicUrl(photo),
        process: row.process_name,
        qty_check: qtyCheck,
        qty_defect: qtyDefect,
        defect_rate: qtyCheck > 0 ? qtyDefect / qtyCheck : null,
        action_plan: (row.action_plan as string | null) || (row.item_action_plan as string | null),
        photo_action_plan_url: StorageService.publicUrl(photoActionPlan),
        root_cause: row.root_cause ?? null,
        corrective: row.corrective ?? null,
        stop_line_duration: row.stop_line_duration ?? null,
      }
    })
  }

  static async focusLabels(filters: DashboardFilters) {
    const [process, defect] = await Promise.all([
      filters.processId
        ? ModelProcess.query().where('id', filters.processId).select(['id', 'name']).first()
        : Promise.resolve(null),
      filters.defectId
        ? ProcessDefect.query().where('id', filters.defectId).select(['id', 'name']).first()
        : Promise.resolve(null),
    ])

    return {
      process: process ? { id: Number(process.id), name: process.name } : null,
      defect: defect ? { id: Number(defect.id), name: defect.name } : null,
    }
  }

  static async filterOptions(filters: DashboardFilters, allowedModelIds: number[] | null = null) {
    const modelsQuery = Model.query().where('is_active', true).orderBy('name', 'asc')
    if (allowedModelIds !== null) {
      if (allowedModelIds.length === 0) {
        modelsQuery.whereRaw('1 = 0')
      } else {
        modelsQuery.whereIn('id', allowedModelIds)
      }
    }
    const modelRows = await modelsQuery.select(['id', 'name'])
    const models = modelRows.map((m) => ({ id: Number(m.id), name: m.name }))

    const assignedCells = filters.modelId
      ? await ModelCell.query().where('model_id', filters.modelId).select(['cell_id', 'is_active'])
      : []

    let cells: Array<{ id: number; name: string; factory: string | null }> = []
    if (filters.modelId) {
      const modelId = filters.modelId
      if (assignedCells.length > 0) {
        const activeCellIds = assignedCells.filter((a) => a.isActive).map((a) => Number(a.cellId))
        if (activeCellIds.length > 0) {
          const cellRows = await Cell.query()
            .whereIn('id', activeCellIds)
            .orderBy('factory', 'asc')
            .orderBy('name', 'asc')
            .select(['id', 'name', 'factory'])
          cells = cellRows.map((c) => ({ id: Number(c.id), name: c.name, factory: c.factory }))
        }
      } else {
        const [rqcCellRows, tqcCellRows] = await Promise.all([
          db.from('rqc_inspections').where('model_id', modelId).distinct('cell_id'),
          db
            .from('tqc_inspections')
            .leftJoin('article_model', 'article_model.article_id', 'tqc_inspections.article_id')
            .leftJoin('purchase_orders', 'purchase_orders.id', 'tqc_inspections.purchase_order_id')
            .where((sub) => {
              sub.where('article_model.model_id', modelId).orWhere((fb) => {
                fb.whereNull('tqc_inspections.article_id').where('purchase_orders.model_id', modelId)
              })
            })
            .distinct('tqc_inspections.cell_id as cell_id'),
        ])

        const unionIds = [
          ...new Set([
            ...rqcCellRows.map((r) => Number(r.cell_id)),
            ...tqcCellRows.map((r) => Number(r.cell_id)),
          ]),
        ].filter((id) => Number.isFinite(id) && id > 0)

        if (unionIds.length > 0) {
          const cellRows = await Cell.query()
            .whereIn('id', unionIds)
            .orderBy('factory', 'asc')
            .orderBy('name', 'asc')
            .select(['id', 'name', 'factory'])
          cells = cellRows.map((c) => ({ id: Number(c.id), name: c.name, factory: c.factory }))
        } else {
          const cellRows = await Cell.query()
            .orderBy('factory', 'asc')
            .orderBy('name', 'asc')
            .select(['id', 'name', 'factory'])
          cells = cellRows.map((c) => ({ id: Number(c.id), name: c.name, factory: c.factory }))
        }
      }
    } else {
      const cellRows = await Cell.query()
        .orderBy('factory', 'asc')
        .orderBy('name', 'asc')
        .select(['id', 'name', 'factory'])
      cells = cellRows.map((c) => ({ id: Number(c.id), name: c.name, factory: c.factory }))
    }

    const poQuery = PurchaseOrder.query().orderBy('po_number', 'asc')
    if (filters.modelId) {
      poQuery.where('model_id', filters.modelId)
    }
    const purchaseOrders = (await poQuery.select(['id', 'po_number', 'article', 'model_id'])).map(
      (po) => ({
        id: Number(po.id),
        po_number: po.poNumber,
        article: po.article,
        model_id: Number(po.modelId),
      })
    )

    let ctqTypes: Array<{ id: number; name: string }> = []
    if (filters.modelId) {
      const ctqRows = await ModelProcess.query()
        .where('is_active', true)
        .where('model_id', filters.modelId)
        .whereNotNull('ctq_type_id')
        .distinct('ctq_type_id')
      const ctqTypeIds = ctqRows.map((r) => Number(r.ctqTypeId)).filter((id) => id > 0)
      if (ctqTypeIds.length > 0) {
        const typeRows = await CtqType.query()
          .whereIn('id', ctqTypeIds)
          .orderBy('name', 'asc')
          .select(['id', 'name'])
        ctqTypes = typeRows.map((t) => ({ id: Number(t.id), name: t.name }))
      }
    }

    const defectQuery = ProcessDefect.query().where('is_active', true).orderBy('name', 'asc')
    if (filters.modelId) {
      const modelId = filters.modelId
      defectQuery.whereIn(
        'model_process_id',
        db.from('model_processes').where('model_id', modelId).select('id')
      )
    }
    if (filters.areaId) {
      const areaId = filters.areaId
      defectQuery.whereIn(
        'model_process_id',
        db.from('model_processes').where('area_id', areaId).select('id')
      )
    }
    const defects = (await defectQuery.select(['id', 'name'])).map((d) => ({
      id: Number(d.id),
      name: d.name,
    }))

    return {
      models,
      cells,
      ctq_types: ctqTypes,
      defects,
      purchase_orders: purchaseOrders,
      periods: Object.entries(DashboardFilters.PERIODS).map(([value, label]) => ({
        value,
        label,
      })),
      checking_times: Object.entries(DashboardFilters.checkingTimes()).map(([value, label]) => ({
        value,
        label,
      })),
    }
  }

  static async resolveModel(filters: DashboardFilters, allowedModelIds: number[] | null = null) {
    if (filters.modelId) {
      if (allowedModelIds !== null && !allowedModelIds.includes(filters.modelId)) {
        return null
      }
      const model = await Model.find(filters.modelId)
      return model
        ? {
            id: Number(model.id),
            name: model.name,
            photo_path: model.photoPath,
            updated_at: model.updatedAt ? Math.floor(model.updatedAt.toSeconds()) : null,
          }
        : null
    }

    const inspQuery = db
      .from('rqc_inspections')
      .whereBetween('inspected_date', [
        filters.dateFrom.toISODate()!,
        filters.dateTo.toISODate()!,
      ])
    if (allowedModelIds !== null) {
      if (allowedModelIds.length === 0) {
        inspQuery.whereRaw('1 = 0')
      } else {
        inspQuery.whereIn('model_id', allowedModelIds)
      }
    }
    const inspRow = await inspQuery
      .orderBy('inspected_date', 'desc')
      .orderBy('id', 'desc')
      .select('model_id')
      .first()

    let modelId: number | null = inspRow ? Number(inspRow.model_id) : null

    if (!modelId) {
      const procQuery = ModelProcess.query().where('is_active', true).orderBy('model_id', 'asc')
      if (allowedModelIds !== null) {
        if (allowedModelIds.length === 0) {
          procQuery.whereRaw('1 = 0')
        } else {
          procQuery.whereIn('model_id', allowedModelIds)
        }
      }
      const procRow = await procQuery.select('model_id').first()
      modelId = procRow ? Number(procRow.modelId) : null
    }

    if (!modelId && allowedModelIds !== null && allowedModelIds.length > 0) {
      const fallbackModel = await Model.query()
        .where('is_active', true)
        .whereIn('id', allowedModelIds)
        .orderBy('name', 'asc')
        .select('id')
        .first()
      modelId = fallbackModel ? Number(fallbackModel.id) : null
    }

    if (!modelId) {
      return null
    }

    const model = await Model.find(modelId)
    return model
      ? {
          id: Number(model.id),
          name: model.name,
          photo_path: model.photoPath,
          updated_at: model.updatedAt ? Math.floor(model.updatedAt.toSeconds()) : null,
        }
      : null
  }

  static async settings() {
    const dashboard = await DashboardSetting.current()

    return {
      daily_threshold: Math.max(0, Number(dashboard.dailyDefectThreshold)) / 100,
      weekly_threshold: Math.max(0, Number(dashboard.weeklyDefectThreshold)) / 100,
      chart_point_width: Math.min(
        Math.max(Number(dashboard.chartPointWidth), DashboardSetting.CHART_POINT_WIDTH_MIN),
        DashboardSetting.CHART_POINT_WIDTH_MAX
      ),
      top_defect_limit: Math.max(1, Number(dashboard.topDefectLimit)),
      findings_limit: Math.max(1, Number(dashboard.findingsLimit)),
      panel_row_limit: Math.max(1, Number(dashboard.panelRowLimit)),
      summary_widgets: DashboardWidgets.normalize('summary', dashboard.summaryWidgets),
      rqc_widgets: DashboardWidgets.normalize('rqc', dashboard.rqcWidgets),
    }
  }

  private static async thresholdFor(period: ResolvedDashboardPeriod): Promise<number> {
    const dashboard = await DashboardSetting.current()
    const percent =
      period === DashboardFilters.DAILY
        ? dashboard.dailyDefectThreshold
        : dashboard.weeklyDefectThreshold
    return Math.max(0, Number(percent)) / 100
  }

  private static buildItemQuery(
    filters: DashboardFilters,
    period: ResolvedDashboardPeriod,
    visibleCells: number[] | null,
    processIds: number[] | null = null
  ) {
    const query = db
      .from('rqc_items')
      .join('rqc_inspections', 'rqc_inspections.id', 'rqc_items.rqc_inspection_id')
      .join('model_processes', 'model_processes.id', 'rqc_items.model_process_id')
      .where('model_processes.is_active', true)
      .whereBetween('rqc_inspections.inspected_date', [
        filters.dateFrom.toISODate()!,
        filters.dateTo.toISODate()!,
      ])

    if (filters.modelId) {
      query.where('rqc_inspections.model_id', filters.modelId)
    }
    if (visibleCells !== null) {
      if (visibleCells.length === 0) {
        query.whereRaw('1 = 0')
      } else {
        query.whereIn('rqc_inspections.cell_id', visibleCells)
      }
    }
    if (filters.cellId) {
      query.where('rqc_inspections.cell_id', filters.cellId)
    }
    if (filters.purchaseOrderId) {
      query.where('rqc_inspections.purchase_order_id', filters.purchaseOrderId)
    }
    if (filters.areaId) {
      query.where('model_processes.area_id', filters.areaId)
    }
    if (filters.checkingTime) {
      query.where('rqc_inspections.checking_time', filters.checkingTime)
    }
    if (filters.ctqTypeId) {
      query.where('rqc_items.ctq_type_id', filters.ctqTypeId)
    }
    if (filters.processId) {
      query.where('rqc_items.model_process_id', filters.processId)
    }
    if (processIds !== null) {
      if (processIds.length === 0) {
        query.whereRaw('1 = 0')
      } else {
        query.whereIn('model_processes.id', processIds)
      }
    }
    if (filters.defectId) {
      const defectId = filters.defectId
      query.whereIn(
        'rqc_items.id',
        db
          .from('rqc_item_defects')
          .where('process_defect_id', defectId)
          .where('qty', '>', 0)
          .select('rqc_item_id')
      )
    }

    if (period === DashboardFilters.WEEKLY) {
      query.whereIn(
        db.raw(DashboardPeriods.weekdayExpression('rqc_inspections.inspected_date')),
        filters.weekdayIndexes()
      )
    }

    return query
  }
}
