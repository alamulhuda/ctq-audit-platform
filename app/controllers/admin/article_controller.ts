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
      session.flash('errors', { code: 'Kode artikel sudah terdaftar.' })
      return response.redirect().back()
    }

    const article = await Article.create({
      code: payload.code,
      name: payload.name || null,
      isActive: payload.is_active ?? true,
    })

    if (payload.model_id) {
      await article.related('models').sync([payload.model_id])
    }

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
      session.flash('errors', { code: 'Kode artikel sudah terdaftar.' })
      return response.redirect().back()
    }

    article.code = payload.code
    article.name = payload.name || null
    article.isActive = payload.is_active ?? true
    await article.save()

    await article.related('models').sync(payload.model_id ? [payload.model_id] : [])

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
}
