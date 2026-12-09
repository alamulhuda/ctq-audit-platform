import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import db from '@adonisjs/lucid/services/db'
import Cell from '#models/cell'
import Model from '#models/model'
import TqcDailyCheck from '#models/tqc_daily_check'
import TqcDefect from '#models/tqc_defect'
import TqcInspection from '#models/tqc_inspection'
import ActivityLogService from '#services/activity_log_service'
import { formatPaginator } from '#services/pagination_helper'
import TqcCalendarSyncService from '#services/tqc_calendar_sync_service'

const updateCalendarValidator = vine.compile(
  vine.object({
    target_per_hour: vine.number().min(1).max(2000),
    hours: vine.number().min(1).max(24),
  })
)

export default class TqcDailyCheckController {
  async index({ request, inertia }: HttpContext) {
    const from = String(request.input('from', '')).trim() || null
    const to = String(request.input('to', '')).trim() || null
    const cellId = Number(request.input('cell_id')) || null
    const modelId = Number(request.input('model_id')) || null
    const sort = String(request.input('sort', 'check_date'))
    const direction =
      String(request.input('direction', 'desc')).toLowerCase() === 'asc' ? 'asc' : 'desc'
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = TqcDailyCheck.query()
      .preload('cell', (c) => c.select('id', 'name', 'factory'))
      .preload('model', (m) => m.select('id', 'name'))

    if (from) query.whereRaw('check_date >= ?', [from])
    if (to) query.whereRaw('check_date <= ?', [to])
    if (cellId) query.where('cell_id', cellId)
    if (modelId) query.where('model_id', modelId)

    if (sort === 'cell') {
      query.orderByRaw(
        `(SELECT name FROM cells WHERE cells.id = tqc_daily_checks.cell_id LIMIT 1) ${direction}`
      )
    } else if (sort === 'model') {
      query.orderByRaw(
        `(SELECT name FROM models WHERE models.id = tqc_daily_checks.model_id LIMIT 1) ${direction}`
      )
    } else if (sort === 'qty_check') {
      query.orderByRaw(`(target_per_hour * hours) ${direction}`)
    } else if (sort === 'origin') {
      query.orderBy('origin', direction)
    } else {
      query.orderBy('check_date', direction)
    }
    query.orderBy('cell_id', 'asc')

    const [paginator, pending, unmappedCount, unmappedCodes, cells, models] = await Promise.all([
      query.paginate(page, 25),
      TqcCalendarSyncService.pendingCount(),
      TqcCalendarSyncService.unmappedArticleCount(),
      TqcCalendarSyncService.unmappedArticleCodes(10),
      Cell.query().select('id', 'name', 'factory').orderBy('name', 'asc'),
      Model.query().select('id', 'name').orderBy('name', 'asc'),
    ])

    const originLabels = TqcDailyCheck.originOptions()
    const checks = formatPaginator(paginator, request, (c: TqcDailyCheck) => ({
      id: c.id,
      check_date: c.checkDate.toISODate(),
      check_date_label: c.checkDate.toFormat('dd LLL yyyy'),
      cell_name: c.cell?.name ?? null,
      factory: c.cell?.factory ?? null,
      model_name: c.model?.name ?? null,
      target_per_hour: Number(c.targetPerHour),
      hours: Number(c.hours),
      qty_check: Number(c.qtyCheck),
      origin: c.origin,
      origin_label: originLabels[c.origin] ?? c.origin,
    }))

    return inertia.render('Admin/Tqc/CalendarIndex', {
      checks,
      syncStatus: {
        pending,
        unmapped_count: unmappedCount,
        unmapped_codes: unmappedCodes,
      },
      filters: {
        from: from ?? '',
        to: to ?? '',
        cell_id: cellId,
        model_id: modelId,
        sort,
        direction,
      },
      options: {
        cells: cells.map((c) => ({ id: c.id, name: c.name, factory: c.factory })),
        models: models.map((m) => ({ id: m.id, name: m.name })),
      },
    })
  }

  async sync({ auth, response, session }: HttpContext) {
    const summary = await TqcCalendarSyncService.sync()
    if (summary.skipped_unmapped) {
      session.flash(
        'warning',
        'Belum ada artikel TQC yang dipetakan ke model. Petakan artikel dulu di Master → Artikel.'
      )
      return response.redirect().back()
    }

    await ActivityLogService.log({
      logName: 'tqc',
      description: 'Sinkronisasi kalender TQC dijalankan',
      event: 'updated',
      causerId: auth.user?.id ?? null,
      properties: { ...summary },
    })

    session.flash(
      'success',
      `Sinkronisasi selesai: ${summary.created} dibuat, ${summary.updated} diperbarui, ${summary.deleted} dibersihkan (${summary.skipped_manual} baris manual dipertahankan).`
    )
    return response.redirect().back()
  }

  async show({ params, inertia }: HttpContext) {
    const check = await TqcDailyCheck.query()
      .where('id', params.tqcDailyCheck)
      .preload('cell', (c) => c.select('id', 'name', 'factory'))
      .preload('model', (m) => m.select('id', 'name'))
      .firstOrFail()

    const dateStr = check.checkDate.toISODate()!
    const articleSub = db
      .from('article_model')
      .where('model_id', check.modelId)
      .select('article_id')

    const [inspections, defectRows] = await Promise.all([
      TqcInspection.query()
        .whereRaw('inspected_date = ?', [dateStr])
        .where('cell_id', check.cellId)
        .whereIn('article_id', articleSub)
        .preload('purchaseOrder', (po) => po.select('id', 'po_number'))
        .preload('articleRecord', (a) => a.select('id', 'code'))
        .withAggregate('defects', (q) => q.sum('qty').as('defects_qty'))
        .orderBy('time_start', 'asc'),
      TqcDefect.query()
        .whereHas('inspection', (iq) =>
          iq
            .whereRaw('inspected_date = ?', [dateStr])
            .where('cell_id', check.cellId)
            .whereIn('article_id', articleSub)
        )
        .preload('inspection', (iq) =>
          iq.preload('purchaseOrder', (po) => po.select('id', 'po_number'))
        )
        .orderBy('id', 'desc'),
    ])

    const defects = defectRows.map((d) => ({
      id: d.id,
      hour_label: d.inspection?.hourLabel() ?? d.inspection?.timeStart ?? null,
      po_number: d.inspection?.purchaseOrder?.poNumber ?? null,
      category: d.inspection?.category ?? null,
      defect_name: d.defectName,
      defect_code: d.defectCode,
      qty: Number(d.qty),
      origin: d.origin,
    }))

    const totalDefect = defects.reduce((s, d) => s + d.qty, 0)
    const qtyCheck = Number(check.qtyCheck)
    const rate = qtyCheck > 0 ? Number(((totalDefect / qtyCheck) * 100).toFixed(2)) : 0
    const originLabels = TqcDailyCheck.originOptions()

    return inertia.render('Admin/Tqc/CalendarShow', {
      check: {
        id: check.id,
        check_date_label: check.checkDate.toFormat('dd LLL yyyy'),
        cell_name: check.cell?.name ?? null,
        factory: check.cell?.factory ?? null,
        model_name: check.model?.name ?? null,
        target_per_hour: Number(check.targetPerHour),
        hours: Number(check.hours),
        qty_check: qtyCheck,
        origin: check.origin,
        origin_label: originLabels[check.origin] ?? check.origin,
        total_defect: totalDefect,
        defect_rate: rate,
      },
      inspections: inspections.map((i) => ({
        id: i.id,
        hour_label: i.hourLabel() ?? i.timeStart,
        time_start: i.timeStart,
        po_number: i.purchaseOrder?.poNumber ?? null,
        article: i.articleRecord?.code ?? null,
        seq: Number(i.seq),
        category: i.category,
        defects_qty: Number(i.$extras.defects_qty ?? 0),
      })),
      defects,
    })
  }

  async update({ params, request, auth, response, session }: HttpContext) {
    const check = await TqcDailyCheck.findOrFail(params.tqcDailyCheck)
    const raw = request.all()
    const data = await updateCalendarValidator.validate({
      target_per_hour: Number(raw.target_per_hour),
      hours: Number(raw.hours),
    })

    const qtyCheck = data.target_per_hour * data.hours
    check.merge({
      targetPerHour: data.target_per_hour,
      hours: data.hours,
      qtyCheck,
      origin: TqcDailyCheck.ORIGIN_MANUAL,
    })
    await check.save()

    await ActivityLogService.log({
      logName: 'tqc',
      description: `Kalender TQC #${check.id} diperbarui menjadi ${qtyCheck} pcs`,
      event: 'updated',
      subjectType: 'App\\Models\\TqcDailyCheck',
      subjectId: check.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash(
      'success',
      `Target kalender diperbarui menjadi ${qtyCheck} pcs (ditandai manual).`
    )
    return response.redirect().back()
  }

  async destroy({ params, auth, response, session }: HttpContext) {
    const check = await TqcDailyCheck.findOrFail(params.tqcDailyCheck)
    const id = check.id
    await check.delete()

    await ActivityLogService.log({
      logName: 'tqc',
      description: `Baris kalender produksi TQC #${id} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\TqcDailyCheck',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', 'Baris kalender produksi TQC dihapus.')
    return response.redirect('/admin/tqc-daily-checks')
  }
}
