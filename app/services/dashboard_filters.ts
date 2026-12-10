import { DateTime } from 'luxon'
import db from '@adonisjs/lucid/services/db'
import DashboardSetting from '#models/dashboard_setting'

export type DashboardPeriod = 'auto' | 'daily' | 'weekly' | 'monthly'
export type ResolvedDashboardPeriod = 'daily' | 'weekly' | 'monthly'

/**
 * Filter bersama dashboard RQC/TQC. Nilai disimpan di URL supaya tautan
 * bisa dibagikan; nilai yang tidak valid jatuh ke bawaan, bukan error.
 */
export default class DashboardFilters {
  static readonly AUTO: DashboardPeriod = 'auto'
  static readonly DAILY: ResolvedDashboardPeriod = 'daily'
  static readonly WEEKLY: ResolvedDashboardPeriod = 'weekly'
  static readonly MONTHLY: ResolvedDashboardPeriod = 'monthly'
  static readonly RANGE_ALL = 'all'

  static readonly PERIODS: Record<DashboardPeriod, string> = {
    auto: 'Otomatis',
    daily: 'Harian',
    weekly: 'Mingguan',
    monthly: 'Bulanan',
  }

  private static readonly AUTO_DAILY_MAX_DAYS = 31
  private static readonly AUTO_WEEKLY_MAX_DAYS = 120

  constructor(
    readonly dateFrom: DateTime,
    readonly dateTo: DateTime,
    readonly period: DashboardPeriod,
    readonly modelId: number | null = null,
    readonly cellId: number | null = null,
    readonly purchaseOrderId: number | null = null,
    readonly processId: number | null = null,
    readonly defectId: number | null = null,
    readonly areaId: number | null = null,
    readonly checkingTime: string | null = null,
    readonly ctqTypeId: number | null = null,
    readonly uspGroupId: number | null = null,
    readonly allDates: boolean = false
  ) {}

  static async fromQuery(query: Record<string, unknown>): Promise<DashboardFilters> {
    const explicitFrom = this.parseDate(query.date_from)
    const explicitTo = this.parseDate(query.date_to)
    const rangeParam = query.range === this.RANGE_ALL ? this.RANGE_ALL : null

    const allDates =
      rangeParam === this.RANGE_ALL ||
      (rangeParam === null && explicitFrom === null && explicitTo === null)

    let dateTo = explicitTo ?? DateTime.now().startOf('day')
    let dateFrom =
      explicitFrom ??
      (await this.earliestDate()) ??
      dateTo.minus({ days: DashboardSetting.FALLBACK_RANGE_DAYS - 1 })

    if (dateFrom.toMillis() > dateTo.toMillis()) {
      ;[dateFrom, dateTo] = [dateTo, dateFrom]
    }

    const rawPeriod = String(query.period ?? this.AUTO)
    const period: DashboardPeriod = Object.prototype.hasOwnProperty.call(this.PERIODS, rawPeriod)
      ? (rawPeriod as DashboardPeriod)
      : this.AUTO

    const rawCheckingTime = String(query.checking_time ?? '')
    const checkingTime = Object.prototype.hasOwnProperty.call(this.checkingTimes(), rawCheckingTime)
      ? rawCheckingTime
      : null

    return new DashboardFilters(
      dateFrom.startOf('day'),
      dateTo.startOf('day'),
      period,
      this.intOrNull(query.model_id),
      this.intOrNull(query.cell_id),
      this.intOrNull(query.purchase_order_id),
      this.intOrNull(query.process_id),
      this.intOrNull(query.defect_id),
      this.intOrNull(query.area_id),
      checkingTime,
      this.intOrNull(query.ctq_type_id),
      this.intOrNull(query.usp_group),
      allDates
    )
  }

  private static async earliestDate(): Promise<DateTime | null> {
    const [rqcRow, tqcRow] = await Promise.all([
      db.from('rqc_inspections').min('inspected_date as min_date').first(),
      db.from('tqc_daily_checks').min('check_date as min_date').first(),
    ])

    const candidates = [rqcRow?.min_date, tqcRow?.min_date]
      .filter((v): v is string | Date => Boolean(v))
      .map((v) =>
        v instanceof Date ? DateTime.fromJSDate(v).toISODate()! : String(v).slice(0, 10)
      )
      .sort()

    if (candidates.length === 0) {
      return null
    }

    return this.parseDate(candidates[0])
  }

  static checkingTimes(): Record<string, string> {
    return {
      MORNING: 'Morning',
      AFTERNOON: 'Afternoon',
    }
  }

  static forDates(
    dateFrom: DateTime,
    dateTo: DateTime,
    period: DashboardPeriod = 'daily',
    modelId: number | null = null,
    cellId: number | null = null,
    purchaseOrderId: number | null = null
  ): DashboardFilters {
    let from = dateFrom.startOf('day')
    let to = dateTo.startOf('day')
    if (from.toMillis() > to.toMillis()) {
      ;[from, to] = [to, from]
    }
    const validPeriod: DashboardPeriod = Object.prototype.hasOwnProperty.call(this.PERIODS, period)
      ? period
      : this.AUTO

    return new DashboardFilters(from, to, validPeriod, modelId, cellId, purchaseOrderId)
  }

  withArea(areaId: number | null): DashboardFilters {
    return new DashboardFilters(
      this.dateFrom,
      this.dateTo,
      this.period,
      this.modelId,
      this.cellId,
      this.purchaseOrderId,
      this.processId,
      this.defectId,
      areaId,
      this.checkingTime,
      this.ctqTypeId,
      this.uspGroupId,
      this.allDates
    )
  }

  withProcess(processId: number | null): DashboardFilters {
    return new DashboardFilters(
      this.dateFrom,
      this.dateTo,
      this.period,
      this.modelId,
      this.cellId,
      this.purchaseOrderId,
      processId,
      this.defectId,
      this.areaId,
      this.checkingTime,
      this.ctqTypeId,
      this.uspGroupId,
      this.allDates
    )
  }

  withCheckingTime(checkingTime: string | null): DashboardFilters {
    return new DashboardFilters(
      this.dateFrom,
      this.dateTo,
      this.period,
      this.modelId,
      this.cellId,
      this.purchaseOrderId,
      this.processId,
      this.defectId,
      this.areaId,
      checkingTime,
      this.ctqTypeId,
      this.uspGroupId,
      this.allDates
    )
  }

  withCtqType(ctqTypeId: number | null): DashboardFilters {
    return new DashboardFilters(
      this.dateFrom,
      this.dateTo,
      this.period,
      this.modelId,
      this.cellId,
      this.purchaseOrderId,
      this.processId,
      this.defectId,
      this.areaId,
      this.checkingTime,
      ctqTypeId,
      this.uspGroupId,
      this.allDates
    )
  }

  withPeriod(period: DashboardPeriod): DashboardFilters {
    const valid: DashboardPeriod = Object.prototype.hasOwnProperty.call(
      DashboardFilters.PERIODS,
      period
    )
      ? period
      : DashboardFilters.AUTO
    return new DashboardFilters(
      this.dateFrom,
      this.dateTo,
      valid,
      this.modelId,
      this.cellId,
      this.purchaseOrderId,
      this.processId,
      this.defectId,
      this.areaId,
      this.checkingTime,
      this.ctqTypeId,
      this.uspGroupId,
      this.allDates
    )
  }

  withModel(modelId: number): DashboardFilters {
    return new DashboardFilters(
      this.dateFrom,
      this.dateTo,
      this.period,
      modelId,
      this.cellId,
      this.purchaseOrderId,
      this.processId,
      this.defectId,
      this.areaId,
      this.checkingTime,
      this.ctqTypeId,
      this.uspGroupId,
      this.allDates
    )
  }

  withDates(dateFrom: DateTime, dateTo: DateTime): DashboardFilters {
    return new DashboardFilters(
      dateFrom.startOf('day'),
      dateTo.startOf('day'),
      this.period,
      this.modelId,
      this.cellId,
      this.purchaseOrderId,
      this.processId,
      this.defectId,
      this.areaId,
      this.checkingTime,
      this.ctqTypeId,
      this.uspGroupId,
      false
    )
  }

  rangeLabel(): string {
    if (this.allDates) {
      return 'Semua tanggal'
    }
    if (this.dateFrom.hasSame(this.dateTo, 'day')) {
      return this.dateFrom.toFormat('dd MMM yyyy')
    }
    return `${this.dateFrom.toFormat('dd MMM yyyy')} – ${this.dateTo.toFormat('dd MMM yyyy')}`
  }

  resolvedPeriod(): ResolvedDashboardPeriod {
    if (this.period !== DashboardFilters.AUTO) {
      return this.period as ResolvedDashboardPeriod
    }
    const span = this.days()
    if (span <= DashboardFilters.AUTO_DAILY_MAX_DAYS) {
      return DashboardFilters.DAILY
    }
    if (span <= DashboardFilters.AUTO_WEEKLY_MAX_DAYS) {
      return DashboardFilters.WEEKLY
    }
    return DashboardFilters.MONTHLY
  }

  days(): number {
    return Math.round(this.dateTo.startOf('day').diff(this.dateFrom.startOf('day'), 'days').days) + 1
  }

  async threshold(): Promise<number> {
    const dashboard = await DashboardSetting.current()
    const percent =
      this.resolvedPeriod() === DashboardFilters.DAILY
        ? dashboard.dailyDefectThreshold
        : dashboard.weeklyDefectThreshold
    return Math.max(0, Number(percent)) / 100
  }

  /**
   * Index weekday (Senin=0 ... Minggu=6), konsisten dengan
   * PostgreSQL `(EXTRACT(ISODOW FROM col::date)::int - 1)`.
   */
  weekdayIndexes(): number[] {
    return DashboardSetting.WEEK_DAYS.map((day) => day - 1)
  }

  toArray() {
    return {
      date_from: this.dateFrom.toISODate(),
      date_to: this.dateTo.toISODate(),
      period: this.period,
      resolved_period: this.resolvedPeriod(),
      model_id: this.modelId,
      cell_id: this.cellId,
      purchase_order_id: this.purchaseOrderId,
      process_id: this.processId,
      defect_id: this.defectId,
      area_id: this.areaId,
      checking_time: this.checkingTime,
      ctq_type_id: this.ctqTypeId,
      usp_group: this.uspGroupId,
      range: this.allDates ? DashboardFilters.RANGE_ALL : null,
    }
  }

  private static parseDate(value: unknown): DateTime | null {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
      return null
    }
    const dt = DateTime.fromISO(value)
    return dt.isValid ? dt.startOf('day') : null
  }

  private static intOrNull(value: unknown): number | null {
    if (value === null || value === undefined || value === '') {
      return null
    }
    const num = Number(value)
    return Number.isFinite(num) && Number.isInteger(num) && num > 0 ? num : null
  }
}
