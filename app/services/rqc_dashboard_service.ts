import { DateTime } from 'luxon'
import db from '@adonisjs/lucid/services/db'
import Setting from '#models/setting'
import DashboardFilters from '#services/dashboard_filters'
import DashboardPeriods from '#services/dashboard_periods'

/**
 * Agregasi RQC untuk dashboard panel admin (Admin/Dashboard).
 */
export default class RqcDashboardService {
  private static async sampleSize(): Promise<number> {
    return Math.max(1, Number(await Setting.getValue('rqc_sample_size', 20)))
  }

  static async summary(filters: DashboardFilters) {
    const sampleSize = await this.sampleSize()
    const [sessionRow, defectRow, modelsRow] = await Promise.all([
      this.inspectionQuery(filters).count('* as total').first(),
      this.itemQuery(filters).sum('rqc_items.qty_defect as total').first(),
      this.inspectionQuery(filters).countDistinct('model_id as total').first(),
    ])

    const sessions = Number(sessionRow?.total ?? 0)
    const defect = Number(defectRow?.total ?? 0)
    const sample = sessions * sampleSize

    return {
      sessions,
      sample,
      sample_size: sampleSize,
      defect,
      defect_rate: sample > 0 ? defect / sample : null,
      pass_rate: sample > 0 ? 1 - defect / sample : null,
      threshold: await filters.threshold(),
      models: Number(modelsRow?.total ?? 0),
    }
  }

  static async series(filters: DashboardFilters) {
    const period = filters.resolvedPeriod()
    const expr = this.bucketExpression(period)

    const rows = await this.inspectionQuery(filters)
      .leftJoin('rqc_items', 'rqc_items.rqc_inspection_id', 'rqc_inspections.id')
      .select(db.raw(`${expr} as bucket`))
      .select(db.raw('COUNT(DISTINCT rqc_inspections.id) as sessions'))
      .select(db.raw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect'))
      .groupByRaw(expr)
      .orderBy('bucket', 'asc')

    const rowsByBucket = new Map(rows.map((r) => [String(r.bucket), r]))
    const sampleSize = await this.sampleSize()
    const threshold = await filters.threshold()

    return this.bucketKeys(filters).map((bucket) => {
      const row = rowsByBucket.get(bucket.key)
      const sessions = Number(row?.sessions ?? 0)
      const defect = Number(row?.defect ?? 0)
      const sample = sessions * sampleSize

      return {
        key: bucket.key,
        label: bucket.label,
        start: bucket.start,
        end: bucket.end,
        sessions,
        sample,
        defect,
        defect_rate: sample > 0 ? defect / sample : null,
        pass_rate: sample > 0 ? 1 - defect / sample : null,
        threshold,
      }
    })
  }

  private static inspectionQuery(filters: DashboardFilters) {
    const query = db.from('rqc_inspections').whereBetween('rqc_inspections.inspected_date', [
      filters.dateFrom.toISODate()!,
      filters.dateTo.toISODate()!,
    ])

    if (filters.modelId) query.where('rqc_inspections.model_id', filters.modelId)
    if (filters.cellId) query.where('rqc_inspections.cell_id', filters.cellId)
    if (filters.purchaseOrderId) {
      query.where('rqc_inspections.purchase_order_id', filters.purchaseOrderId)
    }

    if (filters.resolvedPeriod() === DashboardFilters.WEEKLY) {
      query.whereIn(
        db.raw(DashboardPeriods.weekdayExpression('rqc_inspections.inspected_date')),
        filters.weekdayIndexes()
      )
    }

    return query
  }

  private static itemQuery(filters: DashboardFilters) {
    const query = db
      .from('rqc_items')
      .join('rqc_inspections', 'rqc_inspections.id', 'rqc_items.rqc_inspection_id')
      .whereBetween('rqc_inspections.inspected_date', [
        filters.dateFrom.toISODate()!,
        filters.dateTo.toISODate()!,
      ])

    if (filters.modelId) query.where('rqc_inspections.model_id', filters.modelId)
    if (filters.cellId) query.where('rqc_inspections.cell_id', filters.cellId)
    if (filters.purchaseOrderId) {
      query.where('rqc_inspections.purchase_order_id', filters.purchaseOrderId)
    }

    if (filters.resolvedPeriod() === DashboardFilters.WEEKLY) {
      query.whereIn(
        db.raw(DashboardPeriods.weekdayExpression('rqc_inspections.inspected_date')),
        filters.weekdayIndexes()
      )
    }

    return query
  }

  private static bucketExpression(period: string): string {
    if (period === DashboardFilters.WEEKLY) {
      return "TO_CHAR(DATE_TRUNC('week', rqc_inspections.inspected_date)::date, 'YYYY-MM-DD')"
    }
    if (period === DashboardFilters.MONTHLY) {
      return "TO_CHAR(rqc_inspections.inspected_date::date, 'YYYY-MM-01')"
    }
    return "TO_CHAR(rqc_inspections.inspected_date::date, 'YYYY-MM-DD')"
  }

  private static bucketKeys(filters: DashboardFilters) {
    const period = filters.resolvedPeriod()
    const buckets: Array<{ key: string; label: string; start: string; end: string }> = []

    if (period === DashboardFilters.DAILY) {
      for (
        let date = filters.dateFrom.startOf('day');
        date.toMillis() <= filters.dateTo.startOf('day').toMillis();
        date = date.plus({ days: 1 })
      ) {
        const iso = date.toISODate()!
        buckets.push({
          key: iso,
          label: DashboardPeriods.dailyLabel(date),
          start: iso,
          end: iso,
        })
      }
      return buckets
    }

    if (period === DashboardFilters.WEEKLY) {
      let week = filters.dateFrom.startOf('week')
      while (week.toMillis() <= filters.dateTo.startOf('day').toMillis()) {
        buckets.push({
          key: week.toISODate()!,
          label: `Minggu ${DashboardPeriods.dailyLabel(week)}`,
          start: week.toISODate()!,
          end: week.plus({ days: 4 }).toISODate()!,
        })
        week = week.plus({ weeks: 1 })
      }
      return buckets
    }

    for (
      let month = filters.dateFrom.startOf('month');
      month.toMillis() <= filters.dateTo.startOf('day').toMillis();
      month = month.plus({ months: 1 })
    ) {
      buckets.push({
        key: month.toISODate()!,
        label: `${DashboardPeriods.MONTHS_SHORT[month.month]} ${month.year}`,
        start: month.toISODate()!,
        end: month.endOf('month').toISODate()!,
      })
    }

    return buckets
  }

  static toDateStr(val: unknown): string {
    if (val instanceof Date) return DateTime.fromJSDate(val).toISODate()!
    return String(val ?? '').slice(0, 10)
  }
}
