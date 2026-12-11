import type { HttpContext } from '@adonisjs/core/http'
import db from '@adonisjs/lucid/services/db'
import Cell from '#models/cell'
import TqcImport from '#models/tqc_import'
import ActivityLogService from '#services/activity_log_service'
import { formatPaginator } from '#services/pagination_helper'
import StorageService from '#services/storage_service'
import TqcCalendarSyncService from '#services/tqc_calendar_sync_service'
import TqcImportService, { TqcParseException } from '#services/tqc_import_service'

const ALLOWED_SORTS = [
  'created_at',
  'file_name',
  'status',
  'rows_imported',
  'defect_qty',
  'rows_failed',
] as const

export default class TqcImportController {
  async upload({ session, inertia }: HttpContext) {
    const [unmappedArticles, pendingCalendar] = await Promise.all([
      TqcCalendarSyncService.unmappedArticleCodes(10),
      TqcCalendarSyncService.pendingCount(),
    ])

    return inertia.render('Admin/Tqc/Import', {
      preview: session.flashMessages.get('tqc_import_preview') ?? null,
      result: session.flashMessages.get('tqc_import_result') ?? null,
      uploadedToken: session.flashMessages.get('tqc_import_token') ?? null,
      uploadedName: session.flashMessages.get('tqc_import_name') ?? null,
      unmappedArticles,
      pendingCalendar,
    })
  }

  async downloadTemplate({ response }: HttpContext) {
    const [factoryRows, cellRows] = await Promise.all([
      db.from('cells').whereNotNull('factory').distinct('factory').orderBy('factory', 'asc'),
      Cell.query().select('name').orderBy('name', 'asc'),
    ])

    const factories = factoryRows.map((r) => String(r.factory)).filter(Boolean)
    const cells = [...new Set(cellRows.map((c) => c.name).filter(Boolean))]
    const buffer = await TqcImportService.buildTemplateBuffer(factories, cells)

    response.header(
      'Content-Type',
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    )
    response.header('Content-Disposition', 'attachment; filename="template-impor-tqc.xlsx"')
    return response.send(buffer)
  }

  async preview({ request, response, session, inertia }: HttpContext) {
    const file = request.file('file', {
      size: '50mb',
      extnames: ['xlsx', 'xls', 'csv', 'txt'],
    })
    if (!file || !file.isValid) {
      session.flash('error', file?.errors[0]?.message ?? 'Unggah file CSV/XLSX TQC yang valid.')
      return response.redirect('/admin/tqc-import')
    }

    const relative = await StorageService.storeUpload(file, 'tqc-imports')
    const absolute = StorageService.resolveSafePath(relative)!

    try {
      const [preview, unmappedArticles, pendingCalendar] = await Promise.all([
        TqcImportService.preview(absolute),
        TqcCalendarSyncService.unmappedArticleCodes(10),
        TqcCalendarSyncService.pendingCount(),
      ])

      return inertia.render('Admin/Tqc/Import', {
        preview,
        result: null,
        uploadedToken: relative,
        uploadedName: file.clientName || 'tqc-import.xlsx',
        unmappedArticles,
        pendingCalendar,
      })
    } catch (err) {
      await StorageService.deleteIfExists(relative)
      session.flash(
        'error',
        err instanceof TqcParseException ? err.message : (err as Error).message
      )
      return response.redirect('/admin/tqc-import')
    }
  }

  async store({ request, auth, response, session }: HttpContext) {
    const user = auth.getUserOrFail()
    let relative: string | null = null
    let originalName = 'tqc-import.xlsx'

    const file = request.file('file', {
      size: '50mb',
      extnames: ['xlsx', 'xls', 'csv', 'txt'],
    })
    if (file && file.isValid) {
      relative = await StorageService.storeUpload(file, 'tqc-imports')
      originalName = file.clientName || originalName
    } else {
      const token = String(request.input('token', '')).trim()
      if (token.startsWith('tqc-imports/') && (await StorageService.exists(token))) {
        relative = token
        originalName = String(request.input('file_name', '')).trim() || originalName
      }
    }

    if (!relative) {
      session.flash('error', 'Unggah file CSV/XLSX TQC terlebih dahulu.')
      return response.redirect('/admin/tqc-import')
    }

    const absolute = StorageService.resolveSafePath(relative)!
    try {
      const imp = await TqcImportService.import(absolute, originalName, user)
      const [unmappedArticles, pendingCalendar] = await Promise.all([
        TqcCalendarSyncService.unmappedArticleCodes(10),
        TqcCalendarSyncService.pendingCount(),
      ])

      session.flash('tqc_import_result', {
        id: imp.id,
        file_name: imp.fileName,
        rows_read: Number(imp.rowsRead),
        rows_imported: Number(imp.rowsImported),
        rows_created: Number(imp.rowsCreated),
        rows_skipped: Number(imp.rowsSkipped),
        rows_failed: Number(imp.rowsFailed),
        defect_qty: Number(imp.defectQty),
        unmapped_articles: unmappedArticles,
        pending_calendar: pendingCalendar,
      })
      session.flash(
        'success',
        `Impor TQC selesai: ${imp.rowsImported} baris diproses, ${imp.rowsCreated} pemeriksaan baru.`
      )
      return response.redirect('/admin/tqc-import')
    } catch (err) {
      session.flash(
        'error',
        err instanceof TqcParseException ? err.message : (err as Error).message
      )
      return response.redirect('/admin/tqc-import')
    } finally {
      await StorageService.deleteIfExists(relative)
    }
  }

  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const rawSort = String(request.input('sort', 'created_at'))
    const sortColumn = (ALLOWED_SORTS as readonly string[]).includes(rawSort)
      ? rawSort
      : 'created_at'
    const direction =
      String(request.input('direction', 'desc')).toLowerCase() === 'asc' ? 'asc' : 'desc'
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = TqcImport.query()
      .preload('user', (u) => u.select('id', 'name'))
      .orderBy(sortColumn, direction)
      .orderBy('id', 'desc')

    if (search) {
      query.whereILike('file_name', `%${search}%`)
    }

    const paginator = await query.paginate(page, 20)
    const imports = formatPaginator(paginator, request, (imp: TqcImport) => ({
      id: imp.id,
      file_name: imp.fileName,
      status: imp.status,
      rows_read: Number(imp.rowsRead),
      rows_imported: Number(imp.rowsImported),
      rows_created: Number(imp.rowsCreated),
      rows_skipped: Number(imp.rowsSkipped),
      rows_failed: Number(imp.rowsFailed),
      defect_qty: Number(imp.defectQty),
      uploader: imp.user?.name ?? 'Sistem',
      created_at: imp.createdAt ? imp.createdAt.toFormat('dd LLL yyyy HH:mm') : null,
    }))

    return inertia.render('Admin/Tqc/ImportsIndex', {
      imports,
      filters: { search, sort: sortColumn, direction },
    })
  }

  async show({ params, inertia }: HttpContext) {
    const imp = await TqcImport.query()
      .where('id', params.tqcImport)
      .preload('user', (u) => u.select('id', 'name'))
      .firstOrFail()

    return inertia.render('Admin/Tqc/ImportsShow', {
      import: {
        id: imp.id,
        file_name: imp.fileName,
        status: imp.status,
        rows_read: Number(imp.rowsRead),
        rows_imported: Number(imp.rowsImported),
        rows_created: Number(imp.rowsCreated),
        rows_skipped: Number(imp.rowsSkipped),
        rows_failed: Number(imp.rowsFailed),
        defect_qty: Number(imp.defectQty),
        uploader: imp.user?.name ?? 'Sistem',
        created_at: imp.createdAt ? imp.createdAt.toFormat('dd LLL yyyy HH:mm') : null,
        failed_rows: Array.isArray(imp.failedRows) ? imp.failedRows : [],
      },
    })
  }

  async destroy({ params, auth, response, session }: HttpContext) {
    const imp = await TqcImport.findOrFail(params.tqcImport)
    const fileName = imp.fileName
    const id = imp.id

    await imp.delete()
    const cleaned = await TqcCalendarSyncService.cleanupOrphanedFileChecks()

    await ActivityLogService.log({
      logName: 'tqc',
      description: `Riwayat unggah TQC ${fileName} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\TqcImport',
      subjectId: id,
      causerId: auth.user?.id ?? null,
      properties: { file_name: fileName, cleaned_calendar_rows: cleaned },
    })

    session.flash(
      'success',
      `Riwayat unggah ${fileName} beserta pemeriksaan & kalender terkait telah dihapus.`
    )
    return response.redirect('/admin/tqc-imports')
  }
}
