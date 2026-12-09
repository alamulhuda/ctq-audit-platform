import type { HttpContext } from '@adonisjs/core/http'
import type { TransactionClientContract } from '@adonisjs/lucid/types/database'
import vine from '@vinejs/vine'
import db from '@adonisjs/lucid/services/db'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import UspGroup from '#models/usp_group'
import UspGroupTqcDefect from '#models/usp_group_tqc_defect'
import ActivityLogService from '#services/activity_log_service'
import { formatPaginator } from '#services/pagination_helper'

const uspGroupValidator = vine.compile(
  vine.object({
    model_id: vine.number().positive(),
    name: vine.string().trim().minLength(1).maxLength(150),
    sort_order: vine.number().min(0).optional(),
    is_active: vine.boolean().optional(),
    tqc_defects: vine
      .array(
        vine.object({
          defect_name: vine.string().trim().minLength(1).maxLength(255),
          defect_code: vine.string().trim().maxLength(100).nullable().optional(),
        })
      )
      .optional(),
  })
)

export default class UspGroupController {
  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const modelId = Number(request.input('model_id')) || null
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = UspGroup.query()
      .preload('model', (q) => q.select('id', 'name'))
      .preload('tqcDefects', (q) => q.select('id', 'usp_group_id', 'defect_name', 'defect_code'))
      .withCount('processes')
      .orderBy('model_id', 'asc')
      .orderBy('sort_order', 'asc')
      .orderBy('name', 'asc')

    if (search) {
      query.whereILike('name', `%${search}%`)
    }
    if (modelId) {
      query.where('model_id', modelId)
    }

    const paginator = await query.paginate(page, 20)
    const groups = formatPaginator(paginator, request, (g: UspGroup) => ({
      id: g.id,
      model_id: g.modelId,
      model_name: g.model?.name ?? null,
      name: g.name,
      sort_order: Number(g.sortOrder),
      is_active: Boolean(g.isActive),
      processes_count: Number(g.$extras.processes_count ?? 0),
      tqc_defects: g.tqcDefects.map((d) => ({
        defect_name: d.defectName,
        defect_code: d.defectCode,
      })),
    }))

    const suggestionRows = await db
      .from('tqc_defects')
      .select('defect_name')
      .max('defect_code as defect_code')
      .groupBy('defect_name')
      .orderBy('defect_name', 'asc')
      .limit(200)

    const models = await Model.query()
      .select('id', 'name', 'is_active')
      .orderBy('name', 'asc')

    return inertia.render('Admin/Setup/UspGroups', {
      groups,
      models: models.map((m) => ({ id: m.id, name: m.name, is_active: Boolean(m.isActive) })),
      tqcDefectSuggestions: suggestionRows.map((d) => ({
        defect_name: String(d.defect_name),
        defect_code: d.defect_code ? String(d.defect_code) : null,
      })),
      filters: { search, model_id: modelId },
    })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const raw = request.all()
    const data = await uspGroupValidator.validate({
      ...raw,
      model_id: Number(raw.model_id),
      sort_order: raw.sort_order !== undefined && raw.sort_order !== '' ? Number(raw.sort_order) : 0,
    })

    const group = await db.transaction(async (trx) => {
      const created = await UspGroup.create(
        {
          modelId: data.model_id,
          name: data.name,
          sortOrder: data.sort_order ?? 0,
          isActive: data.is_active ?? true,
        },
        { client: trx }
      )
      await this.syncTqcDefects(created.id, data.tqc_defects ?? [], trx)
      return created
    })

    await ActivityLogService.log({
      logName: 'setup',
      description: `Grup USP ${group.name} ditambahkan`,
      event: 'created',
      subjectType: 'App\\Models\\UspGroup',
      subjectId: group.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Grup USP ${group.name} berhasil ditambahkan.`)
    return response.redirect().back()
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const group = await UspGroup.findOrFail(params.uspGroup)
    const raw = request.all()
    const data = await uspGroupValidator.validate({
      ...raw,
      model_id: Number(raw.model_id),
      sort_order: raw.sort_order !== undefined && raw.sort_order !== '' ? Number(raw.sort_order) : 0,
    })

    await db.transaction(async (trx) => {
      group.useTransaction(trx)
      group.merge({
        modelId: data.model_id,
        name: data.name,
        sortOrder: data.sort_order ?? 0,
        isActive: data.is_active ?? true,
      })
      await group.save()
      await this.syncTqcDefects(group.id, data.tqc_defects ?? [], trx)
    })

    await ActivityLogService.log({
      logName: 'setup',
      description: `Grup USP ${group.name} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\UspGroup',
      subjectId: group.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Grup USP ${group.name} berhasil diperbarui.`)
    return response.redirect().back()
  }

  async destroy({ params, response, session, auth }: HttpContext) {
    const group = await UspGroup.findOrFail(params.uspGroup)
    const name = group.name
    const id = group.id

    await db.transaction(async (trx) => {
      await ModelProcess.query({ client: trx })
        .where('usp_group_id', group.id)
        .update({ usp_group_id: null })
      await UspGroupTqcDefect.query({ client: trx }).where('usp_group_id', group.id).delete()
      group.useTransaction(trx)
      await group.delete()
    })

    await ActivityLogService.log({
      logName: 'setup',
      description: `Grup USP ${name} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\UspGroup',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Grup USP ${name} dihapus.`)
    return response.redirect().back()
  }

  private async syncTqcDefects(
    uspGroupId: number,
    rows: Array<{ defect_name: string; defect_code?: string | null }>,
    trx: TransactionClientContract
  ) {
    await UspGroupTqcDefect.query({ client: trx }).where('usp_group_id', uspGroupId).delete()

    const seen = new Set<string>()
    for (const row of rows) {
      const name = String(row.defect_name ?? '').trim()
      const key = name.toLowerCase()
      if (!name || seen.has(key)) continue
      seen.add(key)

      await UspGroupTqcDefect.create(
        {
          uspGroupId,
          defectName: name,
          defectCode: row.defect_code?.trim() || null,
        },
        { client: trx }
      )
    }
  }
}
