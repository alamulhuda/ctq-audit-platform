import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import db from '@adonisjs/lucid/services/db'
import Article from '#models/article'
import Model from '#models/model'
import PurchaseOrder from '#models/purchase_order'
import ActivityLogService from '#services/activity_log_service'
import MasterDeletionService from '#services/master_deletion_service'
import { formatPaginator } from '#services/pagination_helper'

const poValidator = vine.compile(
  vine.object({
    po_number: vine.string().trim().minLength(1).maxLength(100),
    model_id: vine.number().positive(),
    article_id: vine.number().positive().nullable().optional(),
    article: vine.string().trim().maxLength(100).nullable().optional(),
    pwi_no: vine.string().trim().maxLength(100).nullable().optional(),
    qty_order: vine.number().min(0).nullable().optional(),
    destination: vine.string().trim().maxLength(100).nullable().optional(),
  })
)

export default class PurchaseOrderController {
  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const modelId = Number(request.input('model_id')) || null
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = PurchaseOrder.query()
      .preload('model', (q) => q.select('id', 'name'))
      .preload('articleRecord', (q) => q.select('id', 'code', 'name'))
      .orderBy('id', 'desc')

    if (search) {
      query.where((sub) => {
        sub
          .whereILike('po_number', `%${search}%`)
          .orWhereILike('pwi_no', `%${search}%`)
          .orWhereILike('article', `%${search}%`)
          .orWhereILike('destination', `%${search}%`)
      })
    }
    if (modelId) {
      query.where('model_id', modelId)
    }

    const paginator = await query.paginate(page, 20)
    const orders = formatPaginator(paginator, request, (po) => ({
      id: po.id,
      po_number: po.poNumber,
      pwi_no: po.pwiNo,
      model_id: po.modelId,
      model_name: po.model?.name ?? null,
      article_id: po.articleId,
      article: po.articleRecord?.code ?? po.article,
      qty_order: po.qtyOrder,
      destination: po.destination,
    }))

    const [models, articles] = await Promise.all([
      Model.query().select('id', 'name', 'is_active').orderBy('name', 'asc'),
      Article.query().select('id', 'code', 'name').orderBy('code', 'asc'),
    ])

    return inertia.render('Admin/Master/PurchaseOrders', {
      orders,
      models: models.map((m) => ({ id: m.id, name: m.name, is_active: Boolean(m.isActive) })),
      articles: articles.map((a) => ({ id: a.id, code: a.code, name: a.name })),
      filters: { search, model_id: modelId },
    })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const raw = request.all()
    const data = await poValidator.validate({
      ...raw,
      model_id: Number(raw.model_id),
      article_id: raw.article_id ? Number(raw.article_id) : null,
      qty_order: raw.qty_order !== '' && raw.qty_order !== null && raw.qty_order !== undefined
        ? Number(raw.qty_order)
        : null,
    })

    const dup = await PurchaseOrder.query().where('po_number', data.po_number).first()
    if (dup) {
      session.flashErrors({ po_number: 'Nomor PO sudah terdaftar.' })
      return response.redirect().back()
    }

    const po = await PurchaseOrder.create({
      poNumber: data.po_number,
      modelId: data.model_id,
      articleId: data.article_id ?? null,
      article: data.article || null,
      pwiNo: data.pwi_no || null,
      qtyOrder: data.qty_order ?? null,
      destination: data.destination || null,
    })

    await ActivityLogService.log({
      logName: 'master',
      description: `PO ${po.poNumber} ditambahkan`,
      event: 'created',
      subjectType: 'App\\Models\\PurchaseOrder',
      subjectId: po.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `PO ${po.poNumber} berhasil ditambahkan.`)
    return response.redirect().back()
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const po = await PurchaseOrder.findOrFail(params.purchaseOrder)
    const raw = request.all()
    const data = await poValidator.validate({
      ...raw,
      model_id: Number(raw.model_id),
      article_id: raw.article_id ? Number(raw.article_id) : null,
      qty_order: raw.qty_order !== '' && raw.qty_order !== null && raw.qty_order !== undefined
        ? Number(raw.qty_order)
        : null,
    })

    const dup = await PurchaseOrder.query()
      .where('po_number', data.po_number)
      .whereNot('id', po.id)
      .first()
    if (dup) {
      session.flashErrors({ po_number: 'Nomor PO sudah terdaftar.' })
      return response.redirect().back()
    }

    po.merge({
      poNumber: data.po_number,
      modelId: data.model_id,
      articleId: data.article_id ?? null,
      article: data.article || null,
      pwiNo: data.pwi_no || null,
      qtyOrder: data.qty_order ?? null,
      destination: data.destination || null,
    })
    await po.save()

    await ActivityLogService.log({
      logName: 'master',
      description: `PO ${po.poNumber} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\PurchaseOrder',
      subjectId: po.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `PO ${po.poNumber} berhasil diperbarui.`)
    return response.redirect().back()
  }

  async destroy({ params, response, session, auth }: HttpContext) {
    const po = await PurchaseOrder.findOrFail(params.purchaseOrder)
    const reason = await MasterDeletionService.reason('purchase_order', po.id)
    if (reason) {
      session.flash('error', reason)
      return response.redirect().back()
    }

    const number = po.poNumber
    const id = po.id
    await po.delete()

    await ActivityLogService.log({
      logName: 'master',
      description: `PO ${number} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\PurchaseOrder',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `PO ${number} dihapus.`)
    return response.redirect().back()
  }

  async bulkDestroy({ request, response, session, auth }: HttpContext) {
    const rawIds = request.input('ids', [])
    const ids = Array.isArray(rawIds)
      ? [...new Set(rawIds.map((v) => Number(v)).filter((n) => Number.isInteger(n) && n > 0))]
      : []

    if (ids.length === 0) {
      session.flash('error', 'Pilih minimal satu PO untuk dihapus.')
      return response.redirect().back()
    }

    const targets = await PurchaseOrder.query().whereIn('id', ids).select('id', 'po_number')
    if (targets.length === 0) {
      session.flash('error', 'Data PO yang dipilih tidak ditemukan.')
      return response.redirect().back()
    }

    const deletable: PurchaseOrder[] = []
    const blocked: { id: number; poNumber: string; reason: string }[] = []

    for (const po of targets) {
      const reason = await MasterDeletionService.reason('purchase_order', po.id)
      if (reason) {
        blocked.push({ id: Number(po.id), poNumber: po.poNumber, reason })
      } else {
        deletable.push(po)
      }
    }

    if (deletable.length === 0) {
      session.flash(
        'error',
        `Semua ${blocked.length} PO yang dipilih tidak bisa dihapus karena masih dipakai riwayat RQC/TQC.`
      )
      return response.redirect().back()
    }

    const deletableIds = deletable.map((po) => Number(po.id))
    const deletableNumbers = deletable.map((po) => po.poNumber)

    await db.transaction(async (trx) => {
      await PurchaseOrder.query({ client: trx }).whereIn('id', deletableIds).delete()
    })

    await ActivityLogService.log({
      logName: 'master',
      description: `${deletable.length} PO dihapus massal`,
      event: 'deleted',
      subjectType: 'App\\Models\\PurchaseOrder',
      subjectId: deletableIds[0] ?? null,
      causerId: auth.user?.id ?? null,
      properties: {
        deleted_ids: deletableIds,
        deleted_po_numbers: deletableNumbers,
        skipped_count: blocked.length,
      },
    })

    if (blocked.length > 0) {
      session.flash(
        'warning',
        `${deletable.length} PO dihapus. ${blocked.length} PO dilewati karena masih dipakai riwayat RQC/TQC.`
      )
    } else {
      session.flash('success', `${deletable.length} PO berhasil dihapus.`)
    }

    return response.redirect().back()
  }
}
