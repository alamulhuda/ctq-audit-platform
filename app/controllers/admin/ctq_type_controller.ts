import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import CtqType from '#models/ctq_type'
import ActivityLogService from '#services/activity_log_service'
import MasterDeletionService from '#services/master_deletion_service'
import { formatPaginator } from '#services/pagination_helper'

const ctqTypeValidator = vine.compile(
  vine.object({
    name: vine.string().trim().minLength(1).maxLength(100),
  })
)

export default class CtqTypeController {
  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = CtqType.query().withCount('modelProcesses').orderBy('name', 'asc')
    if (search) {
      query.whereILike('name', `%${search}%`)
    }

    const paginator = await query.paginate(page, 20)
    const ctqTypes = formatPaginator(paginator, request, (type) => ({
      id: type.id,
      name: type.name,
      processes_count: Number(type.$extras.modelProcesses_count ?? 0),
      updated_at: type.updatedAt ? type.updatedAt.toFormat('dd LLL yyyy') : null,
    }))

    return inertia.render('Admin/Master/CtqTypes', {
      ctqTypes,
      filters: { search },
    })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const { name } = await request.validateUsing(ctqTypeValidator)
    const dup = await CtqType.query().where('name', name).first()
    if (dup) {
      session.flash('errors', { name: 'Nama tipe CTQ sudah terdaftar.' })
      return response.redirect().back()
    }

    const type = await CtqType.create({ name })
    await ActivityLogService.log({
      logName: 'master',
      description: `Tipe CTQ ${type.name} ditambahkan`,
      event: 'created',
      subjectType: 'App\\Models\\CtqType',
      subjectId: type.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Tipe CTQ ${type.name} berhasil ditambahkan.`)
    return response.redirect().back()
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const type = await CtqType.findOrFail(params.ctqType)
    const { name } = await request.validateUsing(ctqTypeValidator)
    const dup = await CtqType.query().where('name', name).whereNot('id', type.id).first()
    if (dup) {
      session.flash('errors', { name: 'Nama tipe CTQ sudah terdaftar.' })
      return response.redirect().back()
    }

    const oldName = type.name
    type.name = name
    await type.save()

    await ActivityLogService.log({
      logName: 'master',
      description: `Tipe CTQ ${type.name} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\CtqType',
      subjectId: type.id,
      causerId: auth.user?.id ?? null,
      properties: { old: { name: oldName }, attributes: { name: type.name } },
    })

    session.flash('success', `Tipe CTQ ${type.name} berhasil diperbarui.`)
    return response.redirect().back()
  }

  async destroy({ params, response, session, auth }: HttpContext) {
    const type = await CtqType.findOrFail(params.ctqType)
    const reason = await MasterDeletionService.reason('ctq_type', type.id)
    if (reason) {
      session.flash('error', reason)
      return response.redirect().back()
    }

    const name = type.name
    const id = type.id
    await type.delete()

    await ActivityLogService.log({
      logName: 'master',
      description: `Tipe CTQ ${name} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\CtqType',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Tipe CTQ ${name} dihapus.`)
    return response.redirect().back()
  }
}
