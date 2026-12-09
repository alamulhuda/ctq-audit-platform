import db from '@adonisjs/lucid/services/db'
import DashboardSetting from '#models/dashboard_setting'
import DashboardFilters, { type ResolvedDashboardPeriod } from '#services/dashboard_filters'
import DashboardPeriods from '#services/dashboard_periods'
import ModelCellVisibility from '#services/model_cell_visibility'

function normalizeDefectName(value: string | null | undefined): string {
  return String(value ?? '')
    .trim()
    .replace(/\s+/g, ' ')
    .toLowerCase()
}

/**
 * Agregasi TQC untuk dashboard auditor (PostgreSQL).
 *
 * Penyebut selalu dari kalender produksi (`tqc_daily_checks`), bukan kolom
 * qty_check file impor. Defect dan sampel dijumlahkan dulu sebelum dibagi.
 */
export default class TqcDashboardService {
  static async summary(filters: DashboardFilters) {
    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const [sampleRow, defectRow] = await Promise.all([
      this.buildSampleQuery(filters, visibleCells).sum('qty_check as total').first(),
      this.buildDefectQuery(filters, visibleCells).sum('tqc_defects.qty as total').first(),
    ])

    const sample = Number(sampleRow?.total ?? 0)
    const defect = Number(defectRow?.total ?? 0)

    return {
      sample,
      defect,
      defect_rate: sample > 0 ? defect / sample : null,
      pass_rate: sample > 0 ? 1 - defect / sample : null,
      available: sample > 0,
    }
  }

  static async summaryForDefects(
    filters: DashboardFilters,
    names: string[],
    codes: string[] = []
  ) {
    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const sampleRow = await this.buildSampleQuery(filters, visibleCells)
      .sum('qty_check as total')
      .first()
    const sample = Number(sampleRow?.total ?? 0)
    const [normNames, normCodes] = this.normalizeMapping(names, codes)

    if (normNames.length === 0 && normCodes.length === 0) {
      return {
        sample,
        defect: 0,
        defect_rate: null,
        pass_rate: null,
        available: sample > 0,
        mapped: false,
      }
    }

    const q = this.buildDefectQuery(filters, visibleCells)
    this.applyDefectMapping(q, normNames, normCodes)
    const defectRow = await q.sum('tqc_defects.qty as total').first()
    const defect = Number(defectRow?.total ?? 0)

    return {
      sample,
      defect,
      defect_rate: sample > 0 ? defect / sample : null,
      pass_rate: sample > 0 ? 1 - defect / sample : null,
      available: sample > 0,
      mapped: true,
    }
  }

  static async defectRatesForNames(
    filters: DashboardFilters,
    names: string[],
    codes: string[] = [],
    limit = 10
  ) {
    const [normNames, normCodes] = this.normalizeMapping(names, codes)
    if (normNames.length === 0 && normCodes.length === 0) {
      return []
    }

    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const sampleRow = await this.buildSampleQuery(filters, visibleCells)
      .sum('qty_check as total')
      .first()
    const sample = Number(sampleRow?.total ?? 0)

    const q = this.buildDefectQuery(filters, visibleCells)
    this.applyDefectMapping(q, normNames, normCodes)

    const rows = await q
      .select('tqc_defects.defect_name as name')
      .select(db.raw('SUM(tqc_defects.qty) as qty'))
      .groupBy('tqc_defects.defect_name')
      .orderBy('qty', 'desc')
      .orderBy('tqc_defects.defect_name', 'asc')
      .limit(limit)

    return rows.map((row) => {
      const qty = Number(row.qty ?? 0)
      return {
        name: String(row.name),
        qty,
        rate: sample > 0 ? qty / sample : null,
      }
    })
  }

  private static normalizeMapping(names: string[], codes: string[]): [string[], string[]] {
    const normNames = [...new Set(names.map((n) => normalizeDefectName(n)).filter(Boolean))]
    const normCodes = [...new Set(codes.map((c) => c.trim()).filter(Boolean))]
    return [normNames, normCodes]
  }

  private static applyDefectMapping(
    query: ReturnType<typeof db.from>,
    names: string[],
    codes: string[]
  ) {
    return query.where((sub) => {
      if (names.length > 0 && codes.length > 0) {
        sub
          .whereIn(db.raw('LOWER(TRIM(tqc_defects.defect_name))'), names)
          .orWhereIn('tqc_defects.defect_code', codes)
      } else if (names.length > 0) {
        sub.whereIn(db.raw('LOWER(TRIM(tqc_defects.defect_name))'), names)
      } else if (codes.length > 0) {
        sub.whereIn('tqc_defects.defect_code', codes)
      }
    })
  }

  static async series(
    filters: DashboardFilters,
    period: ResolvedDashboardPeriod = DashboardFilters.DAILY
  ) {
    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const defectExpr = DashboardPeriods.expression(period, 'tqc_inspections.inspected_date')
    const sampleExpr = DashboardPeriods.expression(period, 'check_date')

    const [defectRows, sampleRows] = await Promise.all([
      this.buildDefectQuery(filters, visibleCells, period)
        .select(db.raw(`${defectExpr} as bucket`))
        .select(db.raw('SUM(tqc_defects.qty) as total'))
        .groupByRaw(defectExpr),
      this.buildSampleQuery(filters, visibleCells, period)
        .select(db.raw(`${sampleExpr} as bucket`))
        .select(db.raw('SUM(qty_check) as total'))
        .groupByRaw(sampleExpr),
    ])

    const defectsByBucket = new Map(defectRows.map((r) => [String(r.bucket), Number(r.total ?? 0)]))
    const samplesByBucket = new Map(sampleRows.map((r) => [String(r.bucket), Number(r.total ?? 0)]))

    return DashboardPeriods.keys(filters, period).map((bucket) => {
      const sample = samplesByBucket.get(bucket.key) ?? 0
      const defect = defectsByBucket.get(bucket.key) ?? 0

      return {
        key: bucket.key,
        label: bucket.label,
        month: bucket.month ?? null,
        year: bucket.year,
        start: bucket.start,
        end: bucket.end,
        sample,
        defect,
        defect_rate: sample > 0 ? defect / sample : null,
        pass_rate: sample > 0 ? 1 - defect / sample : null,
      }
    })
  }

  static async areaBreakdown(filters: DashboardFilters, limit?: number | null) {
    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const effectiveLimit =
      limit ?? Math.max(1, Number((await DashboardSetting.current()).panelRowLimit))
    const { sample } = await this.summary(filters)
    const categoryExpr = "COALESCE(NULLIF(tqc_inspections.category, ''), 'Tanpa kategori')"

    const rows = await this.buildDefectQuery(filters, visibleCells)
      .select(db.raw(`${categoryExpr} as category`))
      .select('tqc_defects.defect_name as name')
      .select(db.raw('SUM(tqc_defects.qty) as qty'))
      .groupByRaw(`${categoryExpr}, tqc_defects.defect_name`)
      .orderBy('qty', 'desc')

    const grouped = new Map<string, Array<{ name: string; qty: number }>>()
    for (const row of rows) {
      const cat = String(row.category)
      if (!grouped.has(cat)) grouped.set(cat, [])
      grouped.get(cat)!.push({ name: String(row.name), qty: Number(row.qty ?? 0) })
    }

    const result = [...grouped.entries()].map(([name, list]) => {
      list.sort((a, b) => b.qty - a.qty)
      const defect = list.reduce((s, r) => s + r.qty, 0)
      const top = list.slice(0, effectiveLimit)
      const rest = list.slice(effectiveLimit)
      const restQty = rest.reduce((s, r) => s + r.qty, 0)

      return {
        name,
        defect,
        sample,
        defect_rate: sample > 0 ? defect / sample : null,
        top_defects: top.map((r) => ({
          name: r.name,
          qty: r.qty,
          rate: sample > 0 ? r.qty / sample : null,
        })),
        other:
          rest.length === 0
            ? null
            : {
                qty: restQty,
                rate: sample > 0 ? restQty / sample : null,
                count: rest.length,
              },
      }
    })

    result.sort((a, b) => b.defect - a.defect)
    return result
  }

  static async defectRates(filters: DashboardFilters, limit?: number | null) {
    const visibleCells = await ModelCellVisibility.forModel(filters.modelId)
    const effectiveLimit =
      limit ?? Math.max(1, Number((await DashboardSetting.current()).topDefectLimit))
    const { sample } = await this.summary(filters)

    if (sample <= 0) {
      return []
    }

    const rows = await this.buildDefectQuery(filters, visibleCells)
      .select('tqc_defects.defect_name as name')
      .select(db.raw('SUM(tqc_defects.qty) as qty'))
      .groupBy('tqc_defects.defect_name')
      .orderBy('qty', 'desc')
      .orderBy('tqc_defects.defect_name', 'asc')
      .limit(effectiveLimit)

    return rows.map((row) => {
      const qty = Number(row.qty ?? 0)
      return {
        name: String(row.name),
        qty,
        rate: qty / sample,
      }
    })
  }

  private static buildDefectQuery(
    filters: DashboardFilters,
    visibleCells: number[] | null,
    period?: ResolvedDashboardPeriod
  ) {
    const query = db
      .from('tqc_defects')
      .join('tqc_inspections', 'tqc_inspections.id', 'tqc_defects.tqc_inspection_id')
      .whereBetween('tqc_inspections.inspected_date', [
        filters.dateFrom.toISODate()!,
        filters.dateTo.toISODate()!,
      ])

    if (filters.cellId) {
      query.where('tqc_inspections.cell_id', filters.cellId)
    }

    if (filters.modelId) {
      const modelId = filters.modelId
      query.where((sub) => {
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
    }

    if (visibleCells !== null) {
      if (visibleCells.length === 0) {
        query.whereRaw('1 = 0')
      } else {
        query.whereIn('tqc_inspections.cell_id', visibleCells)
      }
    }

    if ((period ?? filters.resolvedPeriod()) === DashboardFilters.WEEKLY) {
      query.whereIn(
        db.raw(DashboardPeriods.weekdayExpression('tqc_inspections.inspected_date')),
        filters.weekdayIndexes()
      )
    }

    return query
  }

  private static buildSampleQuery(
    filters: DashboardFilters,
    visibleCells: number[] | null,
    period?: ResolvedDashboardPeriod
  ) {
    const query = db.from('tqc_daily_checks').whereBetween('check_date', [
      filters.dateFrom.toISODate()!,
      filters.dateTo.toISODate()!,
    ])

    if (filters.cellId) {
      query.where('cell_id', filters.cellId)
    }
    if (filters.modelId) {
      query.where('model_id', filters.modelId)
    }
    if (visibleCells !== null) {
      if (visibleCells.length === 0) {
        query.whereRaw('1 = 0')
      } else {
        query.whereIn('cell_id', visibleCells)
      }
    }

    if ((period ?? filters.resolvedPeriod()) === DashboardFilters.WEEKLY) {
      query.whereIn(
        db.raw(DashboardPeriods.weekdayExpression('check_date')),
        filters.weekdayIndexes()
      )
    }

    return query
  }
}
