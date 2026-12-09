import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import Area from '#models/area'
import ActivityLogService from '#services/activity_log_service'
import MasterDeletionService from '#services/master_deletion_service'
import { formatPaginator } from '#services/pagination_helper'

const areaValidator = vine.compile(
  vine.object({
    name: vine.string().trim().minLength(1).maxLength(100),
  })
)

export default class AreaController {
  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = Area.query().withCount('modelProcesses').orderBy('name', 'asc')
    if (search) {
      query.whereILike('name', `%${search}%`)
    }

    const paginator = await query.paginate(page, 20)
    const areas = formatPaginator(paginator, request, (area) => ({
      id: area.id,
      name: area.name,
      processes_count: Number(area.$extras.modelProcesses_count ?? 0),
      updated_at: area.updatedAt ? area.updatedAt.toFormat('dd LLL yyyy') : null,
    }))

    return inertia.render('Admin/Master/Areas', {
      areas,
      filters: { search },
    })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const { name } = await request.validateUsing(areaValidator)
    const dup = await Area.query().where('name', name).first()
    if (dup) {
      session.flash('errors', { name: 'Nama area sudah terdaftar.' })
      return response.redirect().back()
    }

    const area = await Area.create({ name })
    await ActivityLogService.log({
      logName: 'master',
      description: `Area ${area.name} ditambahkan`,
      event: 'created',
      subjectType: 'App\\Models\\Area',
      subjectId: area.id,
      causerId: auth.user?.id ?? null,
      properties: { attributes: { name: area.name } },
    })

    session.flash('success', `Area ${area.name} berhasil ditambahkan.`)
    return response.redirect().back()
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const area = await Area.findOrFail(params.area)
    const { name } = await request.validateUsing(areaValidator)
    const dup = await Area.query().where('name', name).whereNot('id', area.id).first()
    if (dup) {
      session.flash('errors', { name: 'Nama area sudah terdaftar.' })
      return response.redirect().back()
    }

    const oldName = area.name
    area.name = name
    await area.save()

    await ActivityLogService.log({
      logName: 'master',
      description: `Area ${area.name} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\Area',
      subjectId: area.id,
      causerId: auth.user?.id ?? null,
      properties: { old: { name: oldName }, attributes: { name: area.name } },
    })

    session.flash('success', `Area ${area.name} berhasil diperbarui.`)
    return response.redirect().back()
  }

  async destroy({ params, response, session, auth }: HttpContext) {
    const area = await Area.findOrFail(params.area)
    const reason = await MasterDeletionService.reason('area', area.id)
    if (reason) {
      session.flash('error', reason)
      return response.redirect().back()
    }

    const name = area.name
    const id = area.id
    await area.delete()

    await ActivityLogService.log({
      logName: 'master',
      description: `Area ${name} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\Area',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Area ${name} dihapus.`)
    return response.redirect().back()
  }
}
