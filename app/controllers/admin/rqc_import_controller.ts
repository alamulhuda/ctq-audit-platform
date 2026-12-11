import { DateTime } from 'luxon'
import type { HttpContext } from '@adonisjs/core/http'
import Cell from '#models/cell'
import ModelProcess from '#models/model_process'
import User from '#models/user'
import RqcImportService, { RqcParseException } from '#services/rqc_import_service'
import StorageService from '#services/storage_service'

export default class RqcImportController {
  async index({ session, inertia }: HttpContext) {
    return inertia.render('Admin/Rqc/Import', {
      preview: session.flashMessages.get('rqc_import_preview') ?? null,
      result: session.flashMessages.get('rqc_import_result') ?? null,
      uploadedToken: session.flashMessages.get('rqc_import_token') ?? null,
      uploadedName: session.flashMessages.get('rqc_import_name') ?? null,
    })
  }

  async downloadTemplate({ response }: HttpContext) {
    const exampleRows = await this.buildExampleRows()
    const buffer = await RqcImportService.buildTemplateBuffer(exampleRows)
    response.header(
      'Content-Type',
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    )
    response.header('Content-Disposition', 'attachment; filename="template-impor-rqc.xlsx"')
    return response.send(buffer)
  }

  async preview({ request, response, session }: HttpContext) {
    const file = request.file('file', {
      size: '50mb',
      extnames: ['xlsx', 'xls', 'csv', 'txt'],
    })
    if (!file || !file.isValid) {
      session.flash('error', file?.errors[0]?.message ?? 'Unggah file XLSX/XLS/CSV yang valid.')
      return response.redirect().back()
    }

    const relative = await StorageService.storeUpload(file, 'rqc-imports')
    const absolute = StorageService.resolveSafePath(relative)!

    try {
      const preview = await RqcImportService.preview(absolute)
      session.flash('rqc_import_preview', preview)
      session.flash('rqc_import_token', relative)
      session.flash('rqc_import_name', file.clientName || 'rqc-import.xlsx')
      return response.redirect().back()
    } catch (err) {
      await StorageService.deleteIfExists(relative)
      session.flash(
        'error',
        err instanceof RqcParseException ? err.message : (err as Error).message
      )
      return response.redirect().back()
    }
  }

  async import({ request, auth, response, session }: HttpContext) {
    const actor = auth.getUserOrFail()
    let relative: string | null = null
    let originalName = 'rqc-import.xlsx'

    const file = request.file('file', {
      size: '50mb',
      extnames: ['xlsx', 'xls', 'csv', 'txt'],
    })
    if (file && file.isValid) {
      relative = await StorageService.storeUpload(file, 'rqc-imports')
      originalName = file.clientName || originalName
    } else {
      const token = String(request.input('token', '')).trim()
      if (token.startsWith('rqc-imports/') && (await StorageService.exists(token))) {
        relative = token
        originalName = String(request.input('file_name', '')).trim() || originalName
      }
    }

    if (!relative) {
      session.flash('error', 'Unggah file XLSX/XLS/CSV terlebih dahulu.')
      return response.redirect().back()
    }

    const absolute = StorageService.resolveSafePath(relative)!
    try {
      const summary = await RqcImportService.import(absolute, originalName, actor)
      session.flash('rqc_import_result', summary)
      session.flash(
        'success',
        `Impor RQC selesai: ${summary.sessions_created} sesi baru, ${summary.sessions_skipped} dilewati, ${summary.pos_created} PO baru dibuat.`
      )
      return response.redirect().back()
    } catch (err) {
      session.flash(
        'error',
        err instanceof RqcParseException ? err.message : (err as Error).message
      )
      return response.redirect().back()
    } finally {
      await StorageService.deleteIfExists(relative)
    }
  }

  private async buildExampleRows(): Promise<string[][] | null> {
    const cell = await Cell.query().orderBy('name', 'asc').first()
    const roving = await User.query()
      .where('role', 'roving')
      .where('is_active', true)
      .whereHas('assignedModels', (m) =>
        m
          .where('models.is_active', true)
          .whereHas('processes', (p) => p.where('is_active', true))
      )
      .preload('assignedModels', (m) =>
        m
          .where('models.is_active', true)
          .whereHas('processes', (p) => p.where('is_active', true))
          .orderBy('name', 'asc')
      )
      .first()

    const model = roving?.assignedModels[0]
    if (!cell || !roving || !model) return null

    const firstProcess = await ModelProcess.query()
      .where('model_id', model.id)
      .where('is_active', true)
      .preload('area')
      .preload('defects', (q) => q.where('is_active', true).orderBy('name', 'asc'))
      .orderBy('area_id', 'asc')
      .orderBy('sort_order', 'asc')
      .first()

    if (!firstProcess || !firstProcess.area) return null

    const areaProcesses = await ModelProcess.query()
      .where('model_id', model.id)
      .where('area_id', firstProcess.areaId)
      .where('is_active', true)
      .preload('defects', (q) => q.where('is_active', true).orderBy('name', 'asc'))
      .orderBy('sort_order', 'asc')
      .orderBy('name', 'asc')

    const rovingCode = roving.nik || roving.name
    const date = DateTime.now().toISODate()!
    const rows: string[][] = []
    let hasSample = false

    for (const proc of areaProcesses) {
      const defect = proc.defects[0]
      if (!hasSample && defect) {
        rows.push([
          date,
          'Morning',
          cell.name,
          model.name,
          firstProcess.area.name,
          'PO-CONTOH-001',
          'ART-001',
          rovingCode,
          'Contoh catatan sesi',
          proc.name,
          defect.name,
          '1',
          'Contoh akar masalah',
          'Contoh rencana aksi perbaikan',
          '5 menit',
          'Contoh tindakan korektif',
        ])
        hasSample = true
      } else {
        rows.push([
          date,
          'Morning',
          cell.name,
          model.name,
          firstProcess.area.name,
          'PO-CONTOH-001',
          'ART-001',
          rovingCode,
          '',
          proc.name,
          '',
          '0',
          '',
          '',
          '',
          '',
        ])
      }
    }

    return rows.length > 0 ? rows : null
  }
}
