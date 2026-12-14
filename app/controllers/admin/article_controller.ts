import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import db from '@adonisjs/lucid/services/db'
import Article from '#models/article'
import Model from '#models/model'
import ActivityLogService from '#services/activity_log_service'
import ArticleCode from '#services/article_code'
import MasterDeletionService from '#services/master_deletion_service'
import { formatPaginator } from '#services/pagination_helper'

const articleValidator = vine.compile(
  vine.object({
    code: vine.string().trim().minLength(1).maxLength(60),
    name: vine.string().trim().maxLength(255).nullable().optional(),
    is_active: vine.boolean().optional(),
    model_id: vine.number().positive().nullable().optional(),
  })
)

export default class ArticleController {
  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const mapping = String(request.input('mapping', '')).trim()
    const modelId = Number(request.input('model_id')) || null
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = Article.query()
      .preload('models', (m) => m.select('id', 'name'))
      .withCount('tqcInspections')
      .orderBy('code', 'asc')

    if (search) {
      query.where((sub) => {
        sub.whereILike('code', `%${search}%`).orWhereILike('name', `%${search}%`)
      })
    }
    if (mapping === 'mapped') {
      query.whereHas('models', () => {})
    } else if (mapping === 'unmapped') {
      query.whereDoesntHave('models', () => {})
    }
    if (modelId) {
      query.whereHas('models', (m) => m.where('models.id', modelId))
    }

    const paginator = await query.paginate(page, 20)
    const articles = formatPaginator(paginator, request, (article) => {
      const model = article.models[0] ?? null
      return {
        id: article.id,
        code: article.code,
        name: article.name,
        is_active: Boolean(article.isActive),
        model_id: model ? model.id : null,
        model_name: model ? model.name : null,
        tqc_count: Number(article.$extras.tqcInspections_count ?? 0),
      }
    })

    const [allCount, mappedCount] = await Promise.all([
      db.from('articles').count('* as total').first(),
      db.from('article_model').countDistinct('article_id as total').first(),
    ])
    const totalAll = Number(allCount?.total ?? 0)
    const totalMapped = Number(mappedCount?.total ?? 0)

    const models = await Model.query()
      .select('id', 'name', 'is_active')
      .orderBy('name', 'asc')

    return inertia.render('Admin/Master/Articles', {
      articles,
      counts: {
        all: totalAll,
        mapped: totalMapped,
        unmapped: Math.max(0, totalAll - totalMapped),
      },
      models: models.map((m) => ({ id: m.id, name: m.name, is_active: Boolean(m.isActive) })),
      filters: { search, mapping, model_id: modelId },
    })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const rawCode = ArticleCode.normalize(request.input('code'))
    const payload = await articleValidator.validate({
      ...request.all(),
      code: rawCode ?? '',
      model_id: request.input('model_id') ? Number(request.input('model_id')) : null,
    })

    const dup = await Article.query().where('code', payload.code).first()
    if (dup) {
      session.flashErrors({ code: 'Kode artikel sudah terdaftar.' })
      return response.redirect().back()
    }

    if (payload.model_id) {
      const targetModel = await Model.find(payload.model_id)
      if (!targetModel) {
        session.flashErrors({ model_id: 'Model yang dipilih tidak ditemukan.' })
        return response.redirect().back()
      }
    }

    const article = await db.transaction(async (trx) => {
      const created = await Article.create(
        {
          code: payload.code,
          name: payload.name || null,
          isActive: payload.is_active ?? true,
        },
        { client: trx }
      )

      if (payload.model_id) {
        created.useTransaction(trx)
        await created.related('models').attach([payload.model_id])
      }

      return created
    })

    await ActivityLogService.log({
      logName: 'master',
      description: `Artikel ${article.code} ditambahkan`,
      event: 'created',
      subjectType: 'App\\Models\\Article',
      subjectId: article.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Artikel ${article.code} berhasil ditambahkan.`)
    return response.redirect().back()
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const article = await Article.findOrFail(params.article)
    const rawCode = ArticleCode.normalize(request.input('code'))
    const payload = await articleValidator.validate({
      ...request.all(),
      code: rawCode ?? '',
      model_id: request.input('model_id') ? Number(request.input('model_id')) : null,
    })

    const dup = await Article.query()
      .where('code', payload.code)
      .whereNot('id', article.id)
      .first()
    if (dup) {
      session.flashErrors({ code: 'Kode artikel sudah terdaftar.' })
      return response.redirect().back()
    }

    if (payload.model_id) {
      const targetModel = await Model.find(payload.model_id)
      if (!targetModel) {
        session.flashErrors({ model_id: 'Model yang dipilih tidak ditemukan.' })
        return response.redirect().back()
      }
    }

    await db.transaction(async (trx) => {
      article.useTransaction(trx)
      article.code = payload.code
      article.name = payload.name || null
      article.isActive = payload.is_active ?? true
      await article.save()

      // Detach dulu sebelum attach karena article_model memiliki unique(article_id)
      await article.related('models').detach()
      if (payload.model_id) {
        await article.related('models').attach([payload.model_id])
      }
    })

    await ActivityLogService.log({
      logName: 'master',
      description: `Artikel ${article.code} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\Article',
      subjectId: article.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Artikel ${article.code} berhasil diperbarui.`)
    return response.redirect().back()
  }

  async destroy({ params, response, session, auth }: HttpContext) {
    const article = await Article.findOrFail(params.article)
    const reason = await MasterDeletionService.reason('article', article.id)
    if (reason) {
      session.flash('error', reason)
      return response.redirect().back()
    }

    const code = article.code
    const id = article.id
    await article.related('models').detach()
    await article.delete()

    await ActivityLogService.log({
      logName: 'master',
      description: `Artikel ${code} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\Article',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Artikel ${code} dihapus.`)
    return response.redirect().back()
  }

  async bulkDestroy({ request, response, session, auth }: HttpContext) {
    const rawIds = request.input('ids', [])
    const ids = Array.isArray(rawIds)
      ? [...new Set(rawIds.map((v) => Number(v)).filter((n) => Number.isInteger(n) && n > 0))]
      : []

    if (ids.length === 0) {
      session.flash('error', 'Pilih minimal satu artikel untuk dihapus.')
      return response.redirect().back()
    }

    const targets = await Article.query().whereIn('id', ids).select('id', 'code')
    if (targets.length === 0) {
      session.flash('error', 'Data artikel yang dipilih tidak ditemukan.')
      return response.redirect().back()
    }

    const deletable: Article[] = []
    const blocked: { id: number; code: string; reason: string }[] = []

    for (const article of targets) {
      const reason = await MasterDeletionService.reason('article', article.id)
      if (reason) {
        blocked.push({ id: Number(article.id), code: article.code, reason })
      } else {
        deletable.push(article)
      }
    }

    if (deletable.length === 0) {
      session.flash(
        'error',
        `Semua ${blocked.length} artikel yang dipilih tidak bisa dihapus karena masih dipakai PO atau data TQC.`
      )
      return response.redirect().back()
    }

    const deletableIds = deletable.map((a) => Number(a.id))
    const deletableCodes = deletable.map((a) => a.code)

    await db.transaction(async (trx) => {
      await trx.from('article_model').whereIn('article_id', deletableIds).delete()
      await Article.query({ client: trx }).whereIn('id', deletableIds).delete()
    })

    await ActivityLogService.log({
      logName: 'master',
      description: `${deletable.length} artikel dihapus massal`,
      event: 'deleted',
      subjectType: 'App\\Models\\Article',
      subjectId: deletableIds[0] ?? null,
      causerId: auth.user?.id ?? null,
      properties: {
        deleted_ids: deletableIds,
        deleted_codes: deletableCodes,
        skipped_count: blocked.length,
      },
    })

    if (blocked.length > 0) {
      session.flash(
        'warning',
        `${deletable.length} artikel dihapus. ${blocked.length} artikel dilewati karena masih dipakai PO atau data TQC.`
      )
    } else {
      session.flash('success', `${deletable.length} artikel berhasil dihapus.`)
    }

    return response.redirect().back()
  }
}
