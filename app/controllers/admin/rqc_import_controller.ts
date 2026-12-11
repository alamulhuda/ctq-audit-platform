import { DateTime } from 'luxon'
import type { HttpContext } from '@adonisjs/core/http'
import Area from '#models/area'
import Cell from '#models/cell'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import User from '#models/user'
import RqcImportService, {
  RqcParseException,
  type RqcTemplateReference,
} from '#services/rqc_import_service'
import StorageService from '#services/storage_service'

export default class RqcImportController {
  async index({ session, inertia }: HttpContext) {
    const models = await Model.query()
      .where('is_active', true)
      .whereHas('processes', (p) => p.where('is_active', true))
      .withCount('processes', (p) => p.where('is_active', true).as('active_processes_count'))
      .orderBy('name', 'asc')

    return inertia.render('Admin/Rqc/Import', {
      preview: session.flashMessages.get('rqc_import_preview') ?? null,
      result: session.flashMessages.get('rqc_import_result') ?? null,
      uploadedToken: session.flashMessages.get('rqc_import_token') ?? null,
      uploadedName: session.flashMessages.get('rqc_import_name') ?? null,
      models: models.map((m) => ({
        id: Number(m.id),
        name: m.name,
        processes_count: Number(m.$extras.active_processes_count ?? 0),
      })),
    })
  }

  async downloadTemplate({ request, response }: HttpContext) {
    const rawModelId = Number(request.input('model_id') || 0)
    const modelId = Number.isFinite(rawModelId) && rawModelId > 0 ? rawModelId : null

    const { exampleRows, reference, selectedModelName } = await this.buildTemplateData(modelId)
    const buffer = await RqcImportService.buildTemplateBuffer(exampleRows, reference)

    const slug = selectedModelName
      ? `-${selectedModelName
          .toLowerCase()
          .replace(/[^a-z0-9]+/g, '-')
          .replace(/^-+|-+$/g, '')}`
      : ''

    response.header(
      'Content-Type',
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    )
    response.header(
      'Content-Disposition',
      `attachment; filename="template-impor-rqc${slug}.xlsx"`
    )
    return response.send(buffer)
  }

  async preview({ request, response, session, inertia }: HttpContext) {
    const file = request.file('file', {
      size: '50mb',
      extnames: ['xlsx', 'xls', 'csv', 'txt'],
    })
    if (!file || !file.isValid) {
      session.flash('error', file?.errors[0]?.message ?? 'Unggah file XLSX/XLS/CSV yang valid.')
      return response.redirect('/admin/rqc-import')
    }

    const relative = await StorageService.storeUpload(file, 'rqc-imports')
    const absolute = StorageService.resolveSafePath(relative)!

    try {
      const [preview, models] = await Promise.all([
        RqcImportService.preview(absolute),
        Model.query()
          .where('is_active', true)
          .whereHas('processes', (p) => p.where('is_active', true))
          .withCount('processes', (p) => p.where('is_active', true).as('active_processes_count'))
          .orderBy('name', 'asc'),
      ])

      return inertia.render('Admin/Rqc/Import', {
        preview,
        result: null,
        uploadedToken: relative,
        uploadedName: file.clientName || 'rqc-import.xlsx',
        models: models.map((m) => ({
          id: Number(m.id),
          name: m.name,
          processes_count: Number(m.$extras.active_processes_count ?? 0),
        })),
      })
    } catch (err) {
      await StorageService.deleteIfExists(relative)
      session.flash(
        'error',
        err instanceof RqcParseException ? err.message : (err as Error).message
      )
      return response.redirect('/admin/rqc-import')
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
      return response.redirect('/admin/rqc-import')
    }

    const absolute = StorageService.resolveSafePath(relative)!
    try {
      const summary = await RqcImportService.import(absolute, originalName, actor)
      session.flash('rqc_import_result', summary)
      session.flash(
        'success',
        `Impor RQC selesai: ${summary.sessions_created} sesi baru, ${summary.sessions_skipped} dilewati, ${summary.pos_created} PO baru dibuat.`
      )
      return response.redirect('/admin/rqc-import')
    } catch (err) {
      session.flash(
        'error',
        err instanceof RqcParseException ? err.message : (err as Error).message
      )
      return response.redirect('/admin/rqc-import')
    } finally {
      await StorageService.deleteIfExists(relative)
    }
  }

  private async buildTemplateData(requestedModelId: number | null): Promise<{
    exampleRows: string[][] | null
    reference: RqcTemplateReference
    selectedModelName: string | null
  }> {
    const [cells, activeModels, allAreas, rovings] = await Promise.all([
      Cell.query().orderBy('name', 'asc'),
      Model.query()
        .where('is_active', true)
        .whereHas('processes', (p) => p.where('is_active', true))
        .orderBy('name', 'asc'),
      Area.query().orderBy('name', 'asc'),
      User.query()
        .where('role', 'roving')
        .where('is_active', true)
        .preload('assignedModels', (m) => m.select('id'))
        .orderBy('name', 'asc'),
    ])

    const selectedModel =
      (requestedModelId
        ? activeModels.find((m) => Number(m.id) === requestedModelId)
        : null) ??
      activeModels[0] ??
      null

    const processQuery = ModelProcess.query()
      .where('is_active', true)
      .preload('area')
      .preload('defects', (q) => q.where('is_active', true).orderBy('sort_order', 'asc').orderBy('name', 'asc'))
      .orderBy('area_id', 'asc')
      .orderBy('sort_order', 'asc')
      .orderBy('name', 'asc')

    if (selectedModel) {
      processQuery.where('model_id', selectedModel.id)
    }
    const modelProcesses = await processQuery

    const assignedRovings = selectedModel
      ? rovings.filter((r) =>
          r.assignedModels.some((m) => Number(m.id) === Number(selectedModel.id))
        )
      : rovings

    const reference: RqcTemplateReference = {
      cells: cells.map((c) => c.name),
      models: activeModels.map((m) => m.name),
      areas:
        selectedModel && modelProcesses.length > 0
          ? [...new Set(modelProcesses.map((p) => p.area?.name ?? '').filter(Boolean))]
          : allAreas.map((a) => a.name),
      rovings: (assignedRovings.length > 0 ? assignedRovings : rovings).map(
        (r) => r.nik || r.name
      ),
      processes: [...new Set(modelProcesses.map((p) => p.name))],
      defects: [
        ...new Set(modelProcesses.flatMap((p) => p.defects.map((d) => d.name))),
      ],
    }

    if (!selectedModel || modelProcesses.length === 0) {
      return {
        exampleRows: null,
        reference,
        selectedModelName: null,
      }
    }

    const cellName = cells[0]?.name ?? 'F1-01'
    const rovingCode =
      assignedRovings[0]?.nik ||
      assignedRovings[0]?.name ||
      rovings[0]?.nik ||
      rovings[0]?.name ||
      'ISI-NIK-ROVING'
    const date = DateTime.now().toISODate()!

    const rows: string[][] = []
    let hasSampleDefect = false

    modelProcesses.forEach((proc, index) => {
      const isFirst = index === 0
      const defect = proc.defects[0]
      const areaName = proc.area?.name ?? ''

      if (!hasSampleDefect && defect) {
        rows.push([
          isFirst ? date : '',
          isFirst ? 'Morning' : '',
          isFirst ? cellName : '',
          isFirst ? selectedModel.name : '',
          areaName,
          isFirst ? 'PO-CONTOH-001' : '',
          isFirst ? 'ART-001' : '',
          isFirst ? rovingCode : '',
          isFirst ? 'Contoh catatan sesi' : '',
          proc.name,
          defect.name,
          '1',
          'Contoh akar masalah',
          'Contoh rencana aksi perbaikan',
          '5 menit',
          'Contoh tindakan korektif',
        ])
        hasSampleDefect = true
      } else {
        rows.push([
          isFirst ? date : '',
          isFirst ? 'Morning' : '',
          isFirst ? cellName : '',
          isFirst ? selectedModel.name : '',
          areaName,
          isFirst ? 'PO-CONTOH-001' : '',
          isFirst ? 'ART-001' : '',
          isFirst ? rovingCode : '',
          isFirst ? 'Contoh catatan sesi' : '',
          proc.name,
          '',
          '0',
          '',
          '',
          '',
          '',
        ])
      }
    })

    return {
      exampleRows: rows.length > 0 ? rows : null,
      reference,
      selectedModelName: requestedModelId ? selectedModel.name : null,
    }
  }
}
