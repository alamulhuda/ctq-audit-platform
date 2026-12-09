import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import db from '@adonisjs/lucid/services/db'
import Cell from '#models/cell'
import ActivityLogService from '#services/activity_log_service'
import FactoryName from '#services/factory_name'
import MasterDeletionService from '#services/master_deletion_service'
import { formatPaginator } from '#services/pagination_helper'

const cellValidator = vine.compile(
  vine.object({
    name: vine.string().trim().minLength(1).maxLength(100),
    factory: vine.string().trim().maxLength(100).nullable().optional(),
  })
)

export default class CellController {
  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const factory = String(request.input('factory', '')).trim()
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = Cell.query().orderBy('factory', 'asc').orderBy('name', 'asc')
    if (search) {
      query.where((sub) => {
        sub.whereILike('name', `%${search}%`).orWhereILike('factory', `%${search}%`)
      })
    }
    if (factory) {
      query.where('factory', factory)
    }

    const paginator = await query.paginate(page, 20)
    const cells = formatPaginator(paginator, request, (cell) => ({
      id: cell.id,
      name: cell.name,
      factory: cell.factory,
      updated_at: cell.updatedAt ? cell.updatedAt.toFormat('dd LLL yyyy') : null,
    }))

    const factoryRows = await db
      .from('cells')
      .whereNotNull('factory')
      .where('factory', '!=', '')
      .distinct('factory')
      .orderBy('factory', 'asc')

    return inertia.render('Admin/Master/Cells', {
      cells,
      factories: factoryRows.map((r) => String(r.factory)),
      filters: { search, factory },
    })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const data = await request.validateUsing(cellValidator)
    const factory = (await this.normalizeFactory(data.factory ?? null)) ?? ''

    const dup = await Cell.query().where('name', data.name).where('factory', factory).first()
    if (dup) {
      session.flash('errors', { name: 'Nama cell pada factory tersebut sudah terdaftar.' })
      return response.redirect().back()
    }

    const cell = await Cell.create({ name: data.name, factory })
    await ActivityLogService.log({
      logName: 'master',
      description: `Cell ${cell.name} ditambahkan`,
      event: 'created',
      subjectType: 'App\\Models\\Cell',
      subjectId: cell.id,
      causerId: auth.user?.id ?? null,
      properties: { attributes: { name: cell.name, factory: cell.factory } },
    })

    session.flash('success', `Cell ${cell.name} berhasil ditambahkan.`)
    return response.redirect().back()
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const cell = await Cell.findOrFail(params.cell)
    const data = await request.validateUsing(cellValidator)
    const factory = (await this.normalizeFactory(data.factory ?? null)) ?? ''

    const dup = await Cell.query()
      .where('name', data.name)
      .where('factory', factory)
      .whereNot('id', cell.id)
      .first()
    if (dup) {
      session.flash('errors', { name: 'Nama cell pada factory tersebut sudah terdaftar.' })
      return response.redirect().back()
    }

    const before = { name: cell.name, factory: cell.factory }
    cell.name = data.name
    cell.factory = factory
    await cell.save()

    await ActivityLogService.log({
      logName: 'master',
      description: `Cell ${cell.name} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\Cell',
      subjectId: cell.id,
      causerId: auth.user?.id ?? null,
      properties: ActivityLogService.diffAttributes(before, {
        name: cell.name,
        factory: cell.factory,
      }),
    })

    session.flash('success', `Cell ${cell.name} berhasil diperbarui.`)
    return response.redirect().back()
  }

  async destroy({ params, response, session, auth }: HttpContext) {
    const cell = await Cell.findOrFail(params.cell)
    const reason = await MasterDeletionService.reason('cell', cell.id)
    if (reason) {
      session.flash('error', reason)
      return response.redirect().back()
    }

    const name = cell.name
    const id = cell.id
    await cell.delete()

    await ActivityLogService.log({
      logName: 'master',
      description: `Cell ${name} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\Cell',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Cell ${name} dihapus.`)
    return response.redirect().back()
  }

  private async normalizeFactory(raw: string | null): Promise<string | null> {
    const clean = String(raw ?? '').trim()
    if (!clean) return null

    const key = FactoryName.key(clean)
    const rows = await db.from('cells').whereNotNull('factory').select('factory')
    const matching = rows
      .map((r) => String(r.factory))
      .filter((existing) => FactoryName.key(existing) === key)
    matching.push(clean)

    return FactoryName.preferred(matching) ?? clean
  }
}
