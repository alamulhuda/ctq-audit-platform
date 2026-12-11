import type { HttpContext } from '@adonisjs/core/http'
import vine, { errors as vineErrors, SimpleMessagesProvider } from '@vinejs/vine'
import Area from '#models/area'
import CtqType from '#models/ctq_type'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import ProcessDefect from '#models/process_defect'
import UspGroup from '#models/usp_group'
import ActivityLogService from '#services/activity_log_service'
import MasterDeletionService from '#services/master_deletion_service'
import { formatPaginator } from '#services/pagination_helper'

const processMessages = new SimpleMessagesProvider({
  'model_id.required': 'Model wajib dipilih.',
  'model_id.number': 'Model tidak valid.',
  'model_id.min': 'Model wajib dipilih.',
  'area_id.required': 'Area wajib dipilih terlebih dahulu.',
  'area_id.number': 'Area wajib dipilih terlebih dahulu.',
  'area_id.min': 'Area wajib dipilih terlebih dahulu.',
  'ctq_type_id.required': 'Tipe CTQ wajib dipilih.',
  'ctq_type_id.number': 'Tipe CTQ wajib dipilih.',
  'ctq_type_id.min': 'Tipe CTQ wajib dipilih.',
  'usp_group_id.number': 'Grup USP tidak valid.',
  'usp_group_id.min': 'Grup USP tidak valid.',
  'name.required': 'Nama proses wajib diisi.',
  'name.minLength': 'Nama proses wajib diisi.',
  'name.maxLength': 'Nama proses maksimal 150 karakter.',
  'qty_check_default.required': 'Qty check wajib diisi.',
  'qty_check_default.number': 'Qty check harus berupa angka.',
  'qty_check_default.min': 'Qty check minimal 1 pcs.',
  'qty_check_default.max': 'Qty check maksimal 500 pcs.',
  'sort_order.number': 'Urutan harus berupa angka.',
  'sort_order.min': 'Urutan minimal 0.',
})

function parseOptionalId(value: unknown): number | undefined {
  if (value === undefined || value === null || value === '') return undefined
  return Number(value)
}

const storeProcessValidator = vine.compile(
  vine.object({
    model_id: vine.number().min(1),
    area_id: vine.number().min(1),
    ctq_type_id: vine.number().min(1),
    usp_group_id: vine.number().min(1).nullable().optional(),
    name: vine.string().trim().minLength(1).maxLength(150),
    qty_check_default: vine.number().min(1).max(500),
    is_usp: vine.boolean().optional(),
    sort_order: vine.number().min(0).optional(),
    is_active: vine.boolean().optional(),
  })
)

const updateProcessValidator = vine.compile(
  vine.object({
    area_id: vine.number().min(1),
    ctq_type_id: vine.number().min(1),
    usp_group_id: vine.number().min(1).nullable().optional(),
    name: vine.string().trim().minLength(1).maxLength(150),
    qty_check_default: vine.number().min(1).max(500),
    is_usp: vine.boolean().optional(),
    sort_order: vine.number().min(0).optional(),
    is_active: vine.boolean().optional(),
  })
)

const defectValidator = vine.compile(
  vine.object({
    name: vine.string().trim().minLength(1).maxLength(150),
    sort_order: vine.number().min(0).optional(),
    is_active: vine.boolean().optional(),
  })
)

export default class ModelProcessController {
  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const modelId = Number(request.input('model_id')) || null
    const areaId = Number(request.input('area_id')) || null
    const status = String(request.input('status', '')).trim()
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = ModelProcess.query()
      .preload('model', (q) => q.select('id', 'name'))
      .preload('area', (q) => q.select('id', 'name'))
      .preload('ctqType', (q) => q.select('id', 'name'))
      .preload('uspGroup', (q) => q.select('id', 'name'))
      .withCount('defects')
      .orderBy('model_id', 'asc')
      .orderBy('area_id', 'asc')
      .orderBy('sort_order', 'asc')
      .orderBy('name', 'asc')

    if (search) query.whereILike('name', `%${search}%`)
    if (modelId) query.where('model_id', modelId)
    if (areaId) query.where('area_id', areaId)
    if (status === 'active') query.where('is_active', true)
    else if (status === 'inactive') query.where('is_active', false)

    const [paginator, models, areas, ctqTypes] = await Promise.all([
      query.paginate(page, 25),
      Model.query().select('id', 'name').orderBy('name', 'asc'),
      Area.query().select('id', 'name').orderBy('name', 'asc'),
      CtqType.query().select('id', 'name').orderBy('name', 'asc'),
    ])

    const processes = formatPaginator(paginator, request, (p) => ({
      id: p.id,
      model_id: p.modelId,
      model_name: p.model?.name ?? null,
      area_id: p.areaId,
      area_name: p.area?.name ?? null,
      ctq_type_id: p.ctqTypeId,
      ctq_type_name: p.ctqType?.name ?? null,
      usp_group_name: p.uspGroup?.name ?? null,
      name: p.name,
      qty_check_default: Number(p.qtyCheckDefault),
      is_usp: Boolean(p.isUsp),
      is_active: Boolean(p.isActive),
      defects_count: Number(p.$extras.defects_count ?? 0),
    }))

    return inertia.render('Admin/Setup/Processes', {
      processes,
      options: {
        models: models.map((m) => ({ id: m.id, name: m.name })),
        areas: areas.map((a) => ({ id: a.id, name: a.name })),
        ctqTypes: ctqTypes.map((c) => ({ id: c.id, name: c.name })),
      },
      filters: { search, model_id: modelId, area_id: areaId, status },
    })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const raw = request.all()
    let data: Awaited<ReturnType<typeof storeProcessValidator.validate>>
    try {
      data = await storeProcessValidator.validate(
        {
          ...raw,
          model_id: parseOptionalId(raw.model_id),
          area_id: parseOptionalId(raw.area_id),
          ctq_type_id: parseOptionalId(raw.ctq_type_id),
          usp_group_id: raw.usp_group_id ? Number(raw.usp_group_id) : null,
          qty_check_default:
            raw.qty_check_default !== undefined && raw.qty_check_default !== ''
              ? Number(raw.qty_check_default)
              : 20,
          sort_order:
            raw.sort_order !== undefined && raw.sort_order !== '' ? Number(raw.sort_order) : 0,
        },
        { messagesProvider: processMessages }
      )
    } catch (error) {
      if (error instanceof vineErrors.E_VALIDATION_ERROR) {
        session.flashValidationErrors(error)
        return response.redirect().back()
      }
      throw error
    }

    const [model, area, ctqType, uspGroup] = await Promise.all([
      Model.find(data.model_id),
      Area.find(data.area_id),
      CtqType.find(data.ctq_type_id),
      data.usp_group_id ? UspGroup.find(data.usp_group_id) : Promise.resolve(null),
    ])

    const refErrors: Record<string, string> = {}
    if (!model) refErrors.model_id = 'Model yang dipilih tidak ditemukan.'
    if (!area) refErrors.area_id = 'Area yang dipilih tidak ditemukan.'
    if (!ctqType) refErrors.ctq_type_id = 'Tipe CTQ yang dipilih tidak ditemukan.'
    if (data.usp_group_id && !uspGroup) {
      refErrors.usp_group_id = 'Grup USP yang dipilih tidak ditemukan.'
    }
    if (Object.keys(refErrors).length > 0) {
      session.flashErrors(refErrors)
      return response.redirect().back()
    }

    const proc = await ModelProcess.create({
      modelId: data.model_id,
      areaId: data.area_id,
      ctqTypeId: data.ctq_type_id,
      uspGroupId: data.usp_group_id ?? null,
      name: data.name,
      qtyCheckDefault: data.qty_check_default,
      isUsp: data.is_usp ?? false,
      sortOrder: data.sort_order ?? 0,
      isActive: data.is_active ?? true,
    })

    await ActivityLogService.log({
      logName: 'setup',
      description: `Proses ${proc.name} ditambahkan`,
      event: 'created',
      subjectType: 'App\\Models\\ModelProcess',
      subjectId: proc.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Proses ${proc.name} berhasil ditambahkan.`)
    return response.redirect().back()
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const proc = await ModelProcess.findOrFail(params.modelProcess)
    const raw = request.all()
    let data: Awaited<ReturnType<typeof updateProcessValidator.validate>>
    try {
      data = await updateProcessValidator.validate(
        {
          ...raw,
          area_id: parseOptionalId(raw.area_id),
          ctq_type_id: parseOptionalId(raw.ctq_type_id),
          usp_group_id: raw.usp_group_id ? Number(raw.usp_group_id) : null,
          qty_check_default:
            raw.qty_check_default !== undefined && raw.qty_check_default !== ''
              ? Number(raw.qty_check_default)
              : proc.qtyCheckDefault,
          sort_order:
            raw.sort_order !== undefined && raw.sort_order !== '' ? Number(raw.sort_order) : 0,
        },
        { messagesProvider: processMessages }
      )
    } catch (error) {
      if (error instanceof vineErrors.E_VALIDATION_ERROR) {
        session.flashValidationErrors(error)
        return response.redirect().back()
      }
      throw error
    }

    const [area, ctqType, uspGroup] = await Promise.all([
      Area.find(data.area_id),
      CtqType.find(data.ctq_type_id),
      data.usp_group_id ? UspGroup.find(data.usp_group_id) : Promise.resolve(null),
    ])

    const refErrors: Record<string, string> = {}
    if (!area) refErrors.area_id = 'Area yang dipilih tidak ditemukan.'
    if (!ctqType) refErrors.ctq_type_id = 'Tipe CTQ yang dipilih tidak ditemukan.'
    if (data.usp_group_id && !uspGroup) {
      refErrors.usp_group_id = 'Grup USP yang dipilih tidak ditemukan.'
    }
    if (Object.keys(refErrors).length > 0) {
      session.flashErrors(refErrors)
      return response.redirect().back()
    }

    proc.merge({
      areaId: data.area_id,
      ctqTypeId: data.ctq_type_id,
      uspGroupId: data.usp_group_id ?? null,
      name: data.name,
      qtyCheckDefault: data.qty_check_default,
      isUsp: data.is_usp ?? false,
      sortOrder: data.sort_order ?? 0,
      isActive: data.is_active ?? true,
    })
    await proc.save()

    await ActivityLogService.log({
      logName: 'setup',
      description: `Proses ${proc.name} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\ModelProcess',
      subjectId: proc.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Proses ${proc.name} berhasil diperbarui.`)
    return response.redirect().back()
  }

  async destroy({ params, response, session, auth }: HttpContext) {
    const proc = await ModelProcess.findOrFail(params.modelProcess)
    const reason = await MasterDeletionService.reason('model_process', proc.id)
    if (reason) {
      session.flash('error', reason)
      return response.redirect().back()
    }

    const name = proc.name
    const id = proc.id
    await proc.delete()

    await ActivityLogService.log({
      logName: 'setup',
      description: `Proses ${name} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\ModelProcess',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Proses ${name} dihapus.`)
    return response.redirect().back()
  }

  async bulkStatus({ request, response, session, auth }: HttpContext) {
    const ids = (Array.isArray(request.input('ids')) ? request.input('ids') : [])
      .map((id: unknown) => Number(id))
      .filter((n: number) => n > 0)
    if (ids.length === 0) {
      session.flash('error', 'Pilih minimal satu proses.')
      return response.redirect().back()
    }

    const isActive = Boolean(request.input('is_active'))
    const updated = await ModelProcess.query().whereIn('id', ids).update({ is_active: isActive })
    const count = Array.isArray(updated) ? updated.length : Number(updated)
    const label = isActive ? 'diaktifkan' : 'dinonaktifkan'

    await ActivityLogService.log({
      logName: 'setup',
      description: `${count} proses ${label}`,
      event: 'updated',
      causerId: auth.user?.id ?? null,
      properties: { ids, is_active: isActive },
    })

    session.flash('success', `${count} proses berhasil ${label}.`)
    return response.redirect().back()
  }

  async storeDefect({ params, request, response, session, auth }: HttpContext) {
    const proc = await ModelProcess.findOrFail(params.modelProcess)
    const raw = request.all()
    const data = await defectValidator.validate({
      ...raw,
      sort_order: raw.sort_order !== undefined && raw.sort_order !== '' ? Number(raw.sort_order) : 0,
    })

    const defect = await ProcessDefect.create({
      modelProcessId: proc.id,
      name: data.name,
      sortOrder: data.sort_order ?? 0,
      isActive: data.is_active ?? true,
    })

    await ActivityLogService.log({
      logName: 'setup',
      description: `Defect ${defect.name} ditambahkan ke proses ${proc.name}`,
      event: 'created',
      subjectType: 'App\\Models\\ProcessDefect',
      subjectId: defect.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Defect ${defect.name} ditambahkan ke proses ${proc.name}.`)
    return response.redirect().back()
  }

  async updateDefect({ params, request, response, session, auth }: HttpContext) {
    const defect = await ProcessDefect.findOrFail(params.processDefect)
    const raw = request.all()
    const data = await defectValidator.validate({
      ...raw,
      sort_order: raw.sort_order !== undefined && raw.sort_order !== '' ? Number(raw.sort_order) : 0,
    })

    defect.merge({
      name: data.name,
      sortOrder: data.sort_order ?? 0,
      isActive: data.is_active ?? true,
    })
    await defect.save()

    await ActivityLogService.log({
      logName: 'setup',
      description: `Defect ${defect.name} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\ProcessDefect',
      subjectId: defect.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Defect ${defect.name} diperbarui.`)
    return response.redirect().back()
  }

  async destroyDefect({ params, response, session, auth }: HttpContext) {
    const defect = await ProcessDefect.findOrFail(params.processDefect)
    const reason = await MasterDeletionService.reason('process_defect', defect.id)
    if (reason) {
      session.flash('error', reason)
      return response.redirect().back()
    }

    const name = defect.name
    const id = defect.id
    await defect.delete()

    await ActivityLogService.log({
      logName: 'setup',
      description: `Defect ${name} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\ProcessDefect',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Defect ${name} dihapus.`)
    return response.redirect().back()
  }
}
