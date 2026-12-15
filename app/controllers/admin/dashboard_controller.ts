import { DateTime } from 'luxon'
import type { HttpContext } from '@adonisjs/core/http'
import db from '@adonisjs/lucid/services/db'
import ActivityLog from '#models/activity_log'
import Cell from '#models/cell'
import DashboardSetting from '#models/dashboard_setting'
import Model from '#models/model'
import TqcImport from '#models/tqc_import'
import User, { type UserRole } from '#models/user'
import DashboardFilters from '#services/dashboard_filters'
import RqcDashboardService from '#services/rqc_dashboard_service'

const ROLE_LABELS: Record<UserRole, string> = {
  admin: 'Admin',
  roving: 'Roving',
  auditor: 'Auditor',
  document: 'Document',
}

function parseDateParam(val: unknown): DateTime | null {
  if (typeof val !== 'string' || val.trim() === '') return null
  const trimmed = val.trim()
  let dt = DateTime.fromISO(trimmed)
  if (!dt.isValid) {
    dt = DateTime.fromSQL(trimmed)
  }
  return dt.isValid ? dt.startOf('day') : null
}

function toIsoDate(val: unknown): string {
  if (val instanceof Date) return DateTime.fromJSDate(val).toISODate()!
  return String(val ?? '').slice(0, 10)
}

function roundTo(val: number, decimals: number): number {
  const factor = 10 ** decimals
  return Math.round(val * factor) / factor
}

export default class AdminDashboardController {
  async index({ request, inertia }: HttpContext) {
    const today = DateTime.now().startOf('day')
    let dateFrom = parseDateParam(request.input('from')) ?? today.minus({ days: 13 })
    let dateTo = parseDateParam(request.input('to')) ?? today

    if (dateFrom.toMillis() > dateTo.toMillis()) {
      ;[dateFrom, dateTo] = [dateTo, dateFrom]
    }

    const modelId = Number(request.input('model_id')) || null
    const cellId = Number(request.input('cell_id')) || null

    const filters = DashboardFilters.forDates(
      dateFrom,
      dateTo,
      DashboardFilters.DAILY,
      modelId,
      cellId
    )

    const dashboard = await DashboardSetting.current()
    const dailyThresholdPct = Math.max(0, Number(dashboard.dailyDefectThreshold))
    const dailyThreshold = dailyThresholdPct / 100

    // 1. Overview KPI + 7-day sparklines
    const rqcSummary = await RqcDashboardService.summary(filters)
    const rqcDefect = Number(rqcSummary.defect)
    const rqcSample = Number(rqcSummary.sample)
    const rqcRate = rqcSummary.defect_rate

    const [tqcDefectRow, tqcSampleRow] = await Promise.all([
      this.tqcDefectQuery(filters).sum('tqc_defects.qty as total').first(),
      this.tqcSampleQuery(filters).sum('qty_check as total').first(),
    ])
    const tqcDefect = Number(tqcDefectRow?.total ?? 0)
    const tqcSample = Number(tqcSampleRow?.total ?? 0)
    const tqcRate = tqcSample > 0 ? tqcDefect / tqcSample : null

    const monthStart = today.startOf('month')
    const recordedDaysRow = await this.tqcSampleQuery(filters, monthStart, today)
      .countDistinct('check_date as total')
      .first()
    const recordedDays = Number(recordedDaysRow?.total ?? 0)
    const workDays = this.workDaysSoFar(monthStart, today, DashboardSetting.WEEK_DAYS)
    const coverage = workDays > 0 ? recordedDays / workDays : null

    // 2. Daily trend series (RQC & TQC)
    const [rqcSeries, tqcTrend] = await Promise.all([
      RqcDashboardService.series(filters),
      this.tqcDailySeries(filters),
    ])

    const rqcChart = {
      labels: rqcSeries.map((b) => b.label),
      values: rqcSeries.map((b) =>
        b.defect_rate === null ? null : roundTo(b.defect_rate * 100, 2)
      ),
    }

    const tqcChart = {
      labels: tqcTrend.map((b) => b.label),
      values: tqcTrend.map((b) => b.rate),
    }

    const sparkFilters = filters.withDates(dateTo.minus({ days: 6 }), dateTo)
    const [sparkRqc, sparkTqc] = await Promise.all([
      RqcDashboardService.series(sparkFilters),
      this.tqcDailySeries(sparkFilters),
    ])

    // 3. Today roving input status
    const todayRovings = await this.todayRovingStatus(filters, today, dailyThreshold)
    const rovingsWithoutInput = todayRovings.filter((r) => r.sessions === 0).length

    // 4. Recent TQC imports
    const sevenDaysAgo = today.minus({ days: 7 }).toSQL()!
    const [recentImportModels, failedImportsRow] = await Promise.all([
      TqcImport.query()
        .preload('user', (q) => q.select(['id', 'name']))
        .orderBy('id', 'desc')
        .limit(6),
      TqcImport.query()
        .where('created_at', '>=', sevenDaysAgo)
        .where('rows_failed', '>', 0)
        .count('* as total')
        .first(),
    ])

    const recentImports = recentImportModels.map((imp) => ({
      id: Number(imp.id),
      file_name: imp.fileName,
      status: imp.status,
      rows_imported: Number(imp.rowsImported),
      rows_failed: Number(imp.rowsFailed),
      defect_qty: Number(imp.defectQty),
      uploader: imp.user?.name ?? 'Sistem',
      created_at: imp.createdAt ? imp.createdAt.toFormat('dd MMM yyyy HH:mm') : null,
    }))
    const failedImports7d = Number(failedImportsRow?.$extras.total ?? 0)

    // 5. Access summary + recent users
    const [adminCnt, rovingCnt, auditorCnt, inactiveCnt, recentUserModels] = await Promise.all([
      User.query().where('role', 'admin').where('is_active', true).count('* as total').first(),
      User.query().where('role', 'roving').where('is_active', true).count('* as total').first(),
      User.query().where('role', 'auditor').where('is_active', true).count('* as total').first(),
      User.query().where('is_active', false).count('* as total').first(),
      User.query()
        .orderBy('is_active', 'desc')
        .orderBy('name', 'asc')
        .limit(6)
        .select(['id', 'name', 'nik', 'email', 'role', 'is_active']),
    ])

    const accessSummary = {
      admin: Number(adminCnt?.$extras.total ?? 0),
      roving: Number(rovingCnt?.$extras.total ?? 0),
      auditor: Number(auditorCnt?.$extras.total ?? 0),
      inactive: Number(inactiveCnt?.$extras.total ?? 0),
    }

    const recentUsers = recentUserModels.map((u) => ({
      id: Number(u.id),
      name: u.name,
      nik: u.nik,
      email: u.email,
      role: u.role,
      role_label: ROLE_LABELS[u.role] ?? u.role,
      is_active: Boolean(u.isActive),
    }))

    // 6. Recent activity log
    const todayIso = today.toISODate()!
    const [activityRows, activitiesTodayRow, modelOptions, cellOptions] = await Promise.all([
      ActivityLog.query().orderBy('created_at', 'desc').limit(8),
      ActivityLog.query()
        .whereRaw('created_at::date = ?', [todayIso])
        .count('* as total')
        .first(),
      Model.query().orderBy('name', 'asc').select(['id', 'name', 'is_active']),
      Cell.query().orderBy('name', 'asc').select(['id', 'name', 'factory']),
    ])

    const causerIds = [...new Set(activityRows.map((a) => a.causerId).filter(Boolean))] as number[]
    const causers =
      causerIds.length > 0
        ? await User.query().whereIn('id', causerIds).select(['id', 'name'])
        : []
    const causerMap = new Map(causers.map((u) => [Number(u.id), u.name]))

    const recentActivities = activityRows.map((act) => ({
      id: Number(act.id),
      causer: act.causerId ? causerMap.get(Number(act.causerId)) ?? 'Sistem' : 'Sistem',
      action: this.actionLabel(act),
      tone: this.actionTone(act),
      subject: this.subjectLabel(act),
      changes: this.changesLabel(act),
      created_at: act.createdAt ? act.createdAt.toFormat('dd MMM yyyy HH:mm') : null,
      relative: act.createdAt ? act.createdAt.toRelative({ locale: 'id' }) : null,
    }))

    return inertia.render('Admin/Dashboard', {
      filters: {
        from: dateFrom.toISODate(),
        to: dateTo.toISODate(),
        model_id: modelId,
        cell_id: cellId,
        range_label: filters.rangeLabel(),
      },
      options: {
        models: modelOptions.map((m) => ({
          id: Number(m.id),
          name: m.name,
          is_active: Boolean(m.isActive),
        })),
        cells: cellOptions.map((c) => ({
          id: Number(c.id),
          name: c.name,
          factory: c.factory,
        })),
      },
      threshold: dailyThresholdPct,
      overview: {
        rqc_sessions: Number(rqcSummary.sessions),
        rqc_models: Number(rqcSummary.models),
        rqc_defect: rqcDefect,
        rqc_sample: rqcSample,
        rqc_rate: rqcRate === null ? null : roundTo(rqcRate * 100, 1),
        rqc_over_threshold: rqcRate !== null && rqcRate > dailyThreshold,
        tqc_defect: tqcDefect,
        tqc_sample: tqcSample,
        tqc_rate: tqcRate === null ? null : roundTo(tqcRate * 100, 1),
        tqc_over_threshold: tqcRate !== null && tqcRate > dailyThreshold,
        calendar_recorded: recordedDays,
        calendar_workdays: workDays,
        calendar_coverage: coverage === null ? null : roundTo(coverage * 100, 1),
        sparklines: {
          sessions: sparkRqc.map((b) => Number(b.sessions)),
          rqc_rate: sparkRqc.map((b) =>
            b.defect_rate === null ? 0 : roundTo(b.defect_rate * 100, 2)
          ),
          tqc_rate: sparkTqc.map((b) => b.rate ?? 0),
        },
      },
      charts: {
        rqc: rqcChart,
        tqc: tqcChart,
      },
      todayRovings: {
        rows: todayRovings,
        without_input: rovingsWithoutInput,
      },
      recentImports: {
        rows: recentImports,
        failed_7d: failedImports7d,
      },
      access: {
        summary: accessSummary,
        users: recentUsers,
      },
      activities: {
        rows: recentActivities,
        today: Number(activitiesTodayRow?.$extras.total ?? 0),
      },
    })
  }

  private tqcDefectQuery(filters: DashboardFilters) {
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
          .orWhere((fb) => {
            fb.whereNull('tqc_inspections.article_id').whereIn(
              'tqc_inspections.purchase_order_id',
              db.from('purchase_orders').where('model_id', modelId).select('id')
            )
          })
      })
    }

    return query
  }

  private tqcSampleQuery(
    filters: DashboardFilters,
    from: DateTime | null = null,
    to: DateTime | null = null
  ) {
    const query = db.from('tqc_daily_checks').whereBetween('check_date', [
      (from ?? filters.dateFrom).toISODate()!,
      (to ?? filters.dateTo).toISODate()!,
    ])

    if (filters.cellId) query.where('cell_id', filters.cellId)
    if (filters.modelId) query.where('model_id', filters.modelId)

    return query
  }

  private async tqcDailySeries(filters: DashboardFilters) {
    const [defectRows, sampleRows] = await Promise.all([
      this.tqcDefectQuery(filters)
        .select('tqc_inspections.inspected_date as day')
        .select(db.raw('SUM(tqc_defects.qty) as total'))
        .groupBy('tqc_inspections.inspected_date'),
      this.tqcSampleQuery(filters)
        .select('check_date as day')
        .select(db.raw('SUM(qty_check) as total'))
        .groupBy('check_date'),
    ])

    const defects = new Map(defectRows.map((r) => [toIsoDate(r.day), Number(r.total ?? 0)]))
    const samples = new Map(sampleRows.map((r) => [toIsoDate(r.day), Number(r.total ?? 0)]))

    const series: Array<{ date: string; label: string; rate: number | null }> = []
    for (
      let date = filters.dateFrom.startOf('day');
      date.toMillis() <= filters.dateTo.startOf('day').toMillis();
      date = date.plus({ days: 1 })
    ) {
      const key = date.toISODate()!
      const sample = samples.get(key) ?? 0
      const defect = defects.get(key) ?? 0

      series.push({
        date: key,
        label: date.toFormat('dd MMM'),
        rate: sample > 0 ? roundTo((defect / sample) * 100, 2) : null,
      })
    }

    return series
  }

  private async todayRovingStatus(filters: DashboardFilters, today: DateTime, threshold: number) {
    const todayStr = today.toISODate()!

    const query = db
      .from('users')
      .leftJoin('rqc_inspections', (join) => {
        join
          .on('rqc_inspections.user_id', '=', 'users.id')
          .andOnVal('rqc_inspections.inspected_date', '=', todayStr)
        if (filters.modelId) {
          join.andOnVal('rqc_inspections.model_id', '=', filters.modelId)
        }
        if (filters.cellId) {
          join.andOnVal('rqc_inspections.cell_id', '=', filters.cellId)
        }
      })
      .leftJoin('rqc_items', 'rqc_items.rqc_inspection_id', 'rqc_inspections.id')
      .where('users.role', 'roving')
      .where('users.is_active', true)
      .groupBy('users.id', 'users.name', 'users.nik')
      .select('users.id', 'users.name', 'users.nik')
      .select(db.raw('COUNT(DISTINCT rqc_inspections.id) as sessions'))
      .select(db.raw('COALESCE(SUM(rqc_items.qty_check), 0) as sample'))
      .select(db.raw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect'))
      .orderBy('sessions', 'asc')
      .orderBy('users.name', 'asc')

    const rows = await query
    return rows.map((row) => {
      const sessions = Number(row.sessions ?? 0)
      const sample = Number(row.sample ?? 0)
      const defect = Number(row.defect ?? 0)
      const rate = sample > 0 ? defect / sample : null

      return {
        id: Number(row.id),
        name: String(row.name),
        nik: row.nik ? String(row.nik) : null,
        sessions,
        sample,
        defect,
        defect_rate: rate === null ? null : roundTo(rate * 100, 1),
        over_threshold: rate !== null && rate > threshold,
        status: sessions === 0 ? 'Belum input' : sessions >= 2 ? 'Lengkap' : 'Sebagian',
      }
    })
  }

  private workDaysSoFar(start: DateTime, end: DateTime, weekDays: number[]): number {
    let count = 0
    for (
      let date = start.startOf('day');
      date.toMillis() <= end.startOf('day').toMillis();
      date = date.plus({ days: 1 })
    ) {
      if (weekDays.includes(date.weekday)) {
        count++
      }
    }
    return count
  }

  private actionLabel(record: ActivityLog): string {
    if (record.event === 'created') return 'Dibuat'
    if (record.event === 'updated') return 'Diubah'
    if (record.event === 'deleted') return 'Dihapus'
    return String(record.description || 'Aktivitas')
  }

  private actionTone(record: ActivityLog): string {
    if (record.event === 'created') return 'success'
    if (record.event === 'updated') return 'warning'
    if (record.event === 'deleted') return 'destructive'
    return record.logName === 'rqc' ? 'default' : 'secondary'
  }

  private subjectLabel(record: ActivityLog): string {
    const rawType = String(record.subjectType ?? '')
    const parts = rawType.split('\\')
    const base = parts[parts.length - 1] || rawType

    const labels: Record<string, string> = {
      Model: 'Model',
      Area: 'Area',
      Cell: 'Cell',
      CtqType: 'Tipe CTQ',
      PurchaseOrder: 'PO',
      ModelProcess: 'Proses model',
      ProcessDefect: 'Defect proses',
      TqcDailyCheck: 'Kalender TQC',
      TqcInspection: 'Pemeriksaan TQC',
      TqcDefect: 'Defect TQC',
      RqcInspection: 'Sesi RQC',
      User: 'Pengguna',
    }
    const label = labels[base] ?? (base || 'Sistem')
    return record.subjectId ? `${label} · #${record.subjectId}` : label
  }

  private changesLabel(record: ActivityLog): string | null {
    if (record.event === 'deleted') {
      return 'Data dihapus'
    }

    const props = (record.properties ?? {}) as Record<string, Record<string, unknown>>
    const source = props.attributes ?? props.changes ?? {}
    const keys = Object.keys(source).filter((k) => k !== 'created_at' && k !== 'updated_at')

    if (keys.length === 0) {
      return record.event === 'created' ? 'Data baru' : null
    }

    const human = keys.map((k) => k.replace(/_/g, ' '))
    if (human.length > 3) {
      return `${human.slice(0, 3).join(', ')} +${human.length - 3}`
    }
    return human.join(', ')
  }
}
