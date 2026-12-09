import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import db from '@adonisjs/lucid/services/db'
import Area from '#models/area'
import Article from '#models/article'
import Cell from '#models/cell'
import CtqType from '#models/ctq_type'
import Model from '#models/model'
import ModelCell from '#models/model_cell'
import ModelProcess from '#models/model_process'
import ActivityLogService from '#services/activity_log_service'
import MasterDeletionService from '#services/master_deletion_service'
import ModelSetupService from '#services/model_setup_service'
import StorageService from '#services/storage_service'

const storeModelValidator = vine.compile(
  vine.object({
    name: vine.string().trim().minLength(1).maxLength(150),
    is_active: vine.boolean().optional(),
  })
)

const updateModelValidator = vine.compile(
  vine.object({
    name: vine.string().trim().minLength(1).maxLength(150),
    is_active: vine.boolean().optional(),
    remove_photo: vine.boolean().optional(),
    article_ids: vine.array(vine.number().positive()).optional(),
  })
)

function photoUrl(model: Model): string | null {
  const base = StorageService.publicUrl(model.photoPath)
  if (!base) return null
  return model.updatedAt ? `${base}?v=${Math.floor(model.updatedAt.toSeconds())}` : base
}

export default class ModelController {
  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const status = String(request.input('status', '')).trim()

    const query = Model.query()
      .withCount('processes')
      .withCount('processes', (q) => q.where('is_active', true).as('active_processes_count'))
      .withCount('articles')
      .withCount('uspGroups')
      .withCount('modelCells', (q) => q.where('is_active', true).as('active_cells_count'))
      .orderBy('is_active', 'desc')
      .orderBy('name', 'asc')

    if (search) {
      query.whereILike('name', `%${search}%`)
    }
    if (status === 'active') {
      query.where('is_active', true)
    } else if (status === 'inactive') {
      query.where('is_active', false)
    }

    const [rows, allModels, countRows] = await Promise.all([
      query,
      Model.query().select('id', 'name').orderBy('name', 'asc'),
      db
        .from('models')
        .select(
          db.raw('COUNT(*)::int AS all'),
          db.raw('COUNT(*) FILTER (WHERE is_active = true)::int AS active'),
          db.raw('COUNT(*) FILTER (WHERE is_active = false)::int AS inactive')
        )
        .first(),
    ])

    return inertia.render('Admin/Models/Index', {
      models: rows.map((m) => ({
        id: m.id,
        name: m.name,
        is_active: Boolean(m.isActive),
        photo_url: photoUrl(m),
        processes_count: Number(m.$extras.processes_count ?? 0),
        active_processes_count: Number(m.$extras.active_processes_count ?? 0),
        articles_count: Number(m.$extras.articles_count ?? 0),
        usp_groups_count: Number(m.$extras.uspGroups_count ?? 0),
        active_cells_count: Number(m.$extras.active_cells_count ?? 0),
      })),
      allModels: allModels.map((m) => ({ id: m.id, name: m.name })),
      counts: {
        all: Number(countRows?.all ?? 0),
        active: Number(countRows?.active ?? 0),
        inactive: Number(countRows?.inactive ?? 0),
      },
      filters: { search, status },
    })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const data = await request.validateUsing(storeModelValidator)
    const dup = await Model.query().where('name', data.name).first()
    if (dup) {
      session.flash('errors', { name: 'Nama model sudah terdaftar.' })
      return response.redirect().back()
    }

    let photoPath: string | null = null
    const photo = request.file('photo', {
      size: '4mb',
      extnames: ['jpg', 'jpeg', 'png', 'webp'],
    })
    if (photo) {
      if (!photo.isValid) {
        session.flash('errors', { photo: photo.errors[0]?.message ?? 'Foto tidak valid.' })
        return response.redirect().back()
      }
      photoPath = await StorageService.storeUpload(photo, 'model-images')
    }

    const model = await Model.create({
      name: data.name,
      isActive: data.is_active ?? true,
      photoPath,
    })

    await ActivityLogService.log({
      logName: 'setup',
      description: `Model ${model.name} dibuat`,
      event: 'created',
      subjectType: 'App\\Models\\Model',
      subjectId: model.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Model ${model.name} berhasil dibuat. Lengkapi setup CTQ di sini.`)
    return response.redirect(`/admin/models/${model.id}`)
  }

  async edit({ params, inertia }: HttpContext) {
    const model = await Model.query()
      .where('id', params.model)
      .preload('articles', (q) => q.select('id', 'code', 'name'))
      .preload('processes', (q) =>
        q
          .preload('area', (a) => a.select('id', 'name'))
          .preload('ctqType', (c) => c.select('id', 'name'))
          .preload('uspGroup', (u) => u.select('id', 'name'))
          .preload('defects', (d) => d.orderBy('sort_order', 'asc').orderBy('name', 'asc'))
          .orderBy('area_id', 'asc')
          .orderBy('sort_order', 'asc')
          .orderBy('name', 'asc')
      )
      .preload('uspGroups', (q) =>
        q.preload('tqcDefects').orderBy('sort_order', 'asc').orderBy('name', 'asc')
      )
      .preload('modelCells')
      .firstOrFail()

    const cellMap = new Map(model.modelCells.map((mc) => [mc.cellId, mc]))

    const [allCells, allArticles, areas, ctqTypes, otherModels] = await Promise.all([
      Cell.query().orderBy('factory', 'asc').orderBy('name', 'asc'),
      Article.query()
        .preload('models', (m) => m.select('id', 'name'))
        .orderBy('code', 'asc'),
      Area.query().select('id', 'name').orderBy('name', 'asc'),
      CtqType.query().select('id', 'name').orderBy('name', 'asc'),
      Model.query().whereNot('id', model.id).select('id', 'name').orderBy('name', 'asc'),
    ])

    return inertia.render('Admin/Models/Edit', {
      model: {
        id: model.id,
        name: model.name,
        is_active: Boolean(model.isActive),
        photo_url: photoUrl(model),
        article_ids: model.articles.map((a) => a.id),
      },
      processes: model.processes.map((p) => ({
        id: p.id,
        area_id: p.areaId,
        area_name: p.area?.name ?? 'Tanpa Area',
        ctq_type_id: p.ctqTypeId,
        ctq_type_name: p.ctqType?.name ?? '—',
        usp_group_id: p.uspGroupId,
        usp_group_name: p.uspGroup?.name ?? null,
        name: p.name,
        qty_check_default: Number(p.qtyCheckDefault),
        is_usp: Boolean(p.isUsp),
        sort_order: Number(p.sortOrder),
        is_active: Boolean(p.isActive),
        defects: p.defects.map((d) => ({
          id: d.id,
          name: d.name,
          sort_order: Number(d.sortOrder),
          is_active: Boolean(d.isActive),
        })),
      })),
      cells: allCells.map((cell) => {
        const assigned = cellMap.get(cell.id)
        return {
          id: cell.id,
          name: cell.name,
          factory: cell.factory || 'Lainnya',
          assigned: assigned !== undefined,
          is_active: assigned ? Boolean(assigned.isActive) : false,
        }
      }),
      articles: allArticles.map((a) => {
        const owner = a.models[0] ?? null
        return {
          id: a.id,
          code: a.code,
          name: a.name,
          owner_model_id: owner ? owner.id : null,
          owner_model_name: owner ? owner.name : null,
          available: owner === null || owner.id === model.id,
        }
      }),
      uspGroups: model.uspGroups.map((g) => ({
        id: g.id,
        name: g.name,
        sort_order: Number(g.sortOrder),
        is_active: Boolean(g.isActive),
        tqc_defects_count: g.tqcDefects.length,
      })),
      options: {
        areas: areas.map((a) => ({ id: a.id, name: a.name })),
        ctqTypes: ctqTypes.map((c) => ({ id: c.id, name: c.name })),
        otherModels: otherModels.map((m) => ({ id: m.id, name: m.name })),
      },
    })
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const model = await Model.findOrFail(params.model)
    const raw = request.all()
    const hasArticleIds = Object.prototype.hasOwnProperty.call(raw, 'article_ids')
    const data = await updateModelValidator.validate({
      ...raw,
      article_ids: Array.isArray(raw.article_ids)
        ? raw.article_ids.map((id: unknown) => Number(id)).filter((n: number) => n > 0)
        : undefined,
    })

    const dup = await Model.query().where('name', data.name).whereNot('id', model.id).first()
    if (dup) {
      session.flash('errors', { name: 'Nama model sudah terdaftar.' })
      return response.redirect().back()
    }

    let nextPhotoPath = model.photoPath
    if (data.remove_photo && nextPhotoPath) {
      await StorageService.deleteIfExists(nextPhotoPath)
      nextPhotoPath = null
    }

    const photo = request.file('photo', {
      size: '4mb',
      extnames: ['jpg', 'jpeg', 'png', 'webp'],
    })
    if (photo) {
      if (!photo.isValid) {
        session.flash('errors', { photo: photo.errors[0]?.message ?? 'Foto tidak valid.' })
        return response.redirect().back()
      }
      if (nextPhotoPath) {
        await StorageService.deleteIfExists(nextPhotoPath)
      }
      nextPhotoPath = await StorageService.storeUpload(photo, 'model-images')
    }

    const before = { name: model.name, is_active: model.isActive }
    model.name = data.name
    model.isActive = data.is_active ?? true
    model.photoPath = nextPhotoPath
    await model.save()

    if (hasArticleIds) {
      const articleIds = [...new Set(data.article_ids ?? [])]
      await db.transaction(async (trx) => {
        if (articleIds.length > 0) {
          await trx
            .from('article_model')
            .whereIn('article_id', articleIds)
            .whereNot('model_id', model.id)
            .delete()
        }
        model.useTransaction(trx)
        await model.related('articles').sync(articleIds)
      })
    }

    await ActivityLogService.log({
      logName: 'setup',
      description: `Model ${model.name} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\Model',
      subjectId: model.id,
      causerId: auth.user?.id ?? null,
      properties: ActivityLogService.diffAttributes(before, {
        name: model.name,
        is_active: model.isActive,
      }),
    })

    session.flash('success', `Profil model ${model.name} berhasil disimpan.`)
    return response.redirect().back()
  }

  async destroy({ params, response, session, auth }: HttpContext) {
    const model = await Model.findOrFail(params.model)
    const reason = await MasterDeletionService.reason('model', model.id)
    if (reason) {
      session.flash('error', reason)
      return response.redirect().back()
    }

    const name = model.name
    const id = model.id
    if (model.photoPath) {
      await StorageService.deleteIfExists(model.photoPath)
    }
    await model.delete()

    await ActivityLogService.log({
      logName: 'setup',
      description: `Model ${name} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\Model',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Model ${name} dihapus.`)
    return response.redirect('/admin/models')
  }

  async duplicate({ params, request, response, session, auth }: HttpContext) {
    const target = await Model.findOrFail(params.model)
    const sourceId = Number(request.input('source_model_id'))
    if (!sourceId || sourceId === target.id) {
      session.flash('error', 'Model sumber dan tujuan tidak boleh sama.')
      return response.redirect().back()
    }

    const source = await Model.findOrFail(sourceId)
    const stats = await ModelSetupService.duplicate(source, target)

    await ActivityLogService.log({
      logName: 'setup',
      description: `Setup disalin dari ${source.name} ke ${target.name}`,
      event: 'updated',
      subjectType: 'App\\Models\\Model',
      subjectId: target.id,
      causerId: auth.user?.id ?? null,
      properties: { source_model_id: source.id, ...stats },
    })

    session.flash(
      'success',
      `Setup disalin dari ${source.name}: ${stats.processes_created} proses baru, ${stats.defects_created} defect baru (${stats.processes_skipped} proses dilewati).`
    )
    return response.redirect().back()
  }

  async toggleAreaProcesses({ params, request, response, session, auth }: HttpContext) {
    const model = await Model.findOrFail(params.model)
    const areaId = Number(request.input('area_id'))
    const isActive = Boolean(request.input('is_active'))

    const updated = await ModelProcess.query()
      .where('model_id', model.id)
      .where('area_id', areaId)
      .update({ is_active: isActive })

    const count = Array.isArray(updated) ? updated.length : Number(updated)
    const label = isActive ? 'diaktifkan' : 'dinonaktifkan'

    await ActivityLogService.log({
      logName: 'setup',
      description: `Status proses area pada model ${model.name} ${label}`,
      event: 'updated',
      subjectType: 'App\\Models\\Model',
      subjectId: model.id,
      causerId: auth.user?.id ?? null,
      properties: { area_id: areaId, is_active: isActive, count },
    })

    session.flash('success', `${count} proses pada area tersebut ${label}.`)
    return response.redirect().back()
  }

  async syncCells({ params, request, response, session, auth }: HttpContext) {
    const model = await Model.findOrFail(params.model)
    const cells = request.input('cells', [])
    if (!Array.isArray(cells)) {
      session.flash('error', 'Daftar cell tidak valid.')
      return response.redirect().back()
    }

    await db.transaction(async (trx) => {
      for (const entry of cells) {
        const cellId = Number(entry?.cell_id)
        if (!cellId) continue
        await ModelCell.updateOrCreate(
          { modelId: model.id, cellId },
          { isActive: Boolean(entry?.is_active) },
          { client: trx }
        )
      }
    })

    await ActivityLogService.log({
      logName: 'setup',
      description: `Visibilitas cell dashboard model ${model.name} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\Model',
      subjectId: model.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', 'Visibilitas cell dashboard untuk model ini berhasil diperbarui.')
    return response.redirect().back()
  }

  async bulkStatus({ request, response, session, auth }: HttpContext) {
    const ids = (Array.isArray(request.input('ids')) ? request.input('ids') : [])
      .map((id: unknown) => Number(id))
      .filter((n: number) => n > 0)
    if (ids.length === 0) {
      session.flash('error', 'Pilih minimal satu model.')
      return response.redirect().back()
    }

    const isActive = Boolean(request.input('is_active'))
    await Model.query().whereIn('id', ids).update({ is_active: isActive })

    const label = isActive ? 'diaktifkan' : 'dinonaktifkan'
    await ActivityLogService.log({
      logName: 'setup',
      description: `${ids.length} model ${label}`,
      event: 'updated',
      causerId: auth.user?.id ?? null,
      properties: { ids, is_active: isActive },
    })

    session.flash('success', `${ids.length} model terpilih berhasil ${label}.`)
    return response.redirect().back()
  }
}
