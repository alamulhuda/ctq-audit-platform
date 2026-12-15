import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import db from '@adonisjs/lucid/services/db'
import CtqDocument from '#models/ctq_document'
import CtqDocumentAttachment from '#models/ctq_document_attachment'
import CtqDocumentPoint from '#models/ctq_document_point'
import Model from '#models/model'
import ActivityLogService from '#services/activity_log_service'
import { formatPaginator } from '#services/pagination_helper'
import StorageService from '#services/storage_service'
import { absoluteUrl } from '#services/url_helper'

const storeDocValidator = vine.compile(
  vine.object({
    model_id: vine.number().positive(),
    articles: vine.array(vine.string()).optional(),
    development_season: vine.string().trim().maxLength(100).nullable().optional(),
    audit_reference_id: vine.string().trim().maxLength(100).nullable().optional(),
    overall_status: vine.enum(['DRAFT', 'PASSED', 'FAILED'] as const),
  })
)

const updateDocValidator = vine.compile(
  vine.object({
    articles: vine.array(vine.string()).optional(),
    development_season: vine.string().trim().maxLength(100).nullable().optional(),
    audit_reference_id: vine.string().trim().maxLength(100).nullable().optional(),
    overall_status: vine.enum(['DRAFT', 'PASSED', 'FAILED'] as const),
  })
)

const pointValidator = vine.compile(
  vine.object({
    point_number: vine.number().min(1),
    title: vine.string().trim().minLength(1).maxLength(255),
    criteria: vine.string().trim().maxLength(5000).nullable().optional(),
    result: vine.enum(['YES', 'NO', 'NA', 'PENDING'] as const),
    sort_order: vine.number().min(0).optional(),
  })
)

const attachmentMetaValidator = vine.compile(
  vine.object({
    label: vine.string().trim().minLength(1).maxLength(255),
    document_code: vine.string().trim().maxLength(100).nullable().optional(),
    description: vine.string().trim().maxLength(1000).nullable().optional(),
  })
)

const labelGroupValidator = vine.compile(
  vine.object({
    old_label: vine.string().trim().minLength(1).maxLength(255),
    label: vine.string().trim().minLength(1).maxLength(255),
    document_code: vine.string().trim().maxLength(100).nullable().optional(),
    description: vine.string().trim().maxLength(1000).nullable().optional(),
  })
)

function normalizeArticles(raw: unknown): string[] {
  if (!Array.isArray(raw)) return []
  const seen = new Set<string>()
  const out: string[] = []
  for (const item of raw) {
    const clean = String(item ?? '').trim()
    const key = clean.toLowerCase()
    if (!clean || seen.has(key)) continue
    seen.add(key)
    out.push(clean)
  }
  return out
}

export default class CtqDocumentController {
  async index({ request, inertia }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const status = String(request.input('status', '')).trim()
    const page = Math.max(1, Number(request.input('page', 1)) || 1)

    const query = CtqDocument.query()
      .preload('model', (m) => m.select('id', 'name', 'photo_path', 'is_active'))
      .preload('updater', (u) => u.select('id', 'name'))
      .withCount('points')
      .orderBy('updated_at', 'desc')

    if (search) {
      query.where((sub) => {
        sub
          .whereILike('development_season', `%${search}%`)
          .orWhereILike('audit_reference_id', `%${search}%`)
          .orWhereHas('model', (m) => m.whereILike('name', `%${search}%`))
      })
    }
    if (['DRAFT', 'PASSED', 'FAILED'].includes(status)) {
      query.where('overall_status', status)
    }

    const [paginator, availableModels] = await Promise.all([
      query.paginate(page, 15),
      Model.query().where('is_active', true).select('id', 'name').orderBy('name', 'asc'),
    ])

    const docIds = paginator.all().map((d) => d.id)
    const attachmentCounts = new Map<number, number>()
    if (docIds.length > 0) {
      const rows = await db
        .from('ctq_document_points as p')
        .join('ctq_document_attachments as a', 'a.ctq_document_point_id', 'p.id')
        .whereIn('p.ctq_document_id', docIds)
        .groupBy('p.ctq_document_id')
        .select('p.ctq_document_id')
        .count('a.id as total')
      for (const r of rows) {
        attachmentCounts.set(Number(r.ctq_document_id), Number(r.total ?? 0))
      }
    }

    const documents = formatPaginator(paginator, request, (doc: CtqDocument) => ({
      id: doc.id,
      model_id: doc.modelId,
      model_name: doc.model?.name ?? '—',
      model_is_active: Boolean(doc.model?.isActive ?? false),
      development_season: doc.developmentSeason,
      audit_reference_id: doc.auditReferenceId,
      overall_status: doc.overallStatus,
      points_count: Number(doc.$extras.points_count ?? 0),
      attachments_count: attachmentCounts.get(doc.id) ?? 0,
      updated_by_name: doc.updater?.name ?? null,
      updated_at: doc.updatedAt ? doc.updatedAt.toFormat('dd LLL yyyy HH:mm') : null,
      public_url: absoluteUrl(request, `/d/m/${doc.publicToken}`),
    }))

    return inertia.render('Admin/CtqDocuments/Index', {
      documents,
      availableModels: availableModels.map((m) => ({ id: m.id, name: m.name })),
      filters: { search, status },
    })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const raw = request.all()
    const data = await storeDocValidator.validate({
      ...raw,
      model_id: Number(raw.model_id),
      articles: Array.isArray(raw.articles) ? raw.articles : [],
    })

    const doc = await CtqDocument.create({
      modelId: data.model_id,
      articles: normalizeArticles(data.articles),
      developmentSeason: data.development_season || null,
      auditReferenceId: data.audit_reference_id || null,
      overallStatus: data.overall_status,
      publicToken: CtqDocument.generateToken(),
      createdBy: auth.user?.id ?? null,
      updatedBy: auth.user?.id ?? null,
    })

    await ActivityLogService.log({
      logName: 'ctq_document',
      description: `CTQ Document #${doc.id} dibuat`,
      event: 'created',
      subjectType: 'App\\Models\\CtqDocument',
      subjectId: doc.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash(
      'success',
      'CTQ Document berhasil dibuat. Silakan tambahkan Assessment Point dan bukti dokumen.'
    )
    return response.redirect(`/admin/ctq-documents/${doc.id}/edit`)
  }

  async edit({ params, request, inertia }: HttpContext) {
    const doc = await CtqDocument.query()
      .where('id', params.ctqDocument)
      .preload('model', (m) => m.select('id', 'name', 'photo_path', 'is_active'))
      .preload('points', (p) =>
        p
          .orderBy('sort_order', 'asc')
          .orderBy('point_number', 'asc')
          .preload('attachments', (a) => a.orderBy('sort_order', 'asc').orderBy('id', 'asc'))
      )
      .firstOrFail()

    const maxPoint = doc.points.reduce((acc, p) => Math.max(acc, Number(p.pointNumber)), 0)

    return inertia.render('Admin/CtqDocuments/Edit', {
      document: {
        id: doc.id,
        model_id: doc.modelId,
        model_name: doc.model?.name ?? '—',
        articles: Array.isArray(doc.articles) ? doc.articles : [],
        development_season: doc.developmentSeason ?? '',
        audit_reference_id: doc.auditReferenceId ?? '',
        overall_status: doc.overallStatus,
        public_token: doc.publicToken,
        public_url: absoluteUrl(request, `/d/m/${doc.publicToken}`),
        zip_url: absoluteUrl(request, `/d/m/${doc.publicToken}/zip`),
        portal_url: `/ctq-documents/${doc.id}`,
        next_point_number: maxPoint + 1,
        points: doc.points.map((point) => ({
          id: point.id,
          point_number: Number(point.pointNumber),
          title: point.title,
          criteria: point.criteria ?? '',
          result: point.result,
          sort_order: Number(point.sortOrder),
          attachments: point.attachments.map((att) => ({
            id: att.id,
            label: att.label,
            document_code: att.documentCode ?? '',
            description: att.description ?? '',
            original_name: att.originalName,
            mime_type: att.mimeType,
            extension: att.fileExtension(),
            human_size: att.humanFileSize(),
            is_image: Boolean(att.isImage),
            preview_url: att.isImage ? StorageService.publicUrl(att.filePath) : null,
            download_url: absoluteUrl(request, `/d/f/${att.publicToken}`),
            public_token: att.publicToken,
          })),
        })),
      },
    })
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const doc = await CtqDocument.findOrFail(params.ctqDocument)
    const raw = request.all()
    const data = await updateDocValidator.validate({
      ...raw,
      articles: Array.isArray(raw.articles) ? raw.articles : [],
    })

    doc.merge({
      articles: normalizeArticles(data.articles),
      developmentSeason: data.development_season || null,
      auditReferenceId: data.audit_reference_id || null,
      overallStatus: data.overall_status,
      updatedBy: auth.user?.id ?? null,
    })
    await doc.save()

    session.flash('success', 'Informasi CTQ Document berhasil diperbarui.')
    return response.redirect().back()
  }

  async regenerateToken({ params, response, session, auth }: HttpContext) {
    const doc = await CtqDocument.findOrFail(params.ctqDocument)
    doc.publicToken = CtqDocument.generateToken()
    doc.updatedBy = auth.user?.id ?? null
    await doc.save()

    session.flash('success', 'Token QR Global berhasil diperbarui. Link QR lama tidak lagi berlaku.')
    return response.redirect().back()
  }

  async destroy({ params, response, session, auth }: HttpContext) {
    const doc = await CtqDocument.query()
      .where('id', params.ctqDocument)
      .preload('model', (m) => m.select('id', 'name'))
      .preload('points', (p) => p.preload('attachments'))
      .firstOrFail()

    for (const point of doc.points) {
      for (const att of point.attachments) {
        await StorageService.deleteIfExists(att.filePath)
      }
    }

    const modelName = doc.model?.name ?? 'Model'
    const id = doc.id
    await doc.delete()

    await ActivityLogService.log({
      logName: 'ctq_document',
      description: `CTQ Document untuk ${modelName} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\CtqDocument',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `CTQ Document untuk ${modelName} berhasil dihapus.`)
    return response.redirect('/admin/ctq-documents')
  }

  async storePoint({ params, request, response, session, auth }: HttpContext) {
    const doc = await CtqDocument.findOrFail(params.ctqDocument)
    const raw = request.all()
    const data = await pointValidator.validate({
      ...raw,
      point_number: Number(raw.point_number),
      sort_order:
        raw.sort_order !== undefined && raw.sort_order !== ''
          ? Number(raw.sort_order)
          : Number(raw.point_number),
    })

    await CtqDocumentPoint.create({
      ctqDocumentId: doc.id,
      pointNumber: data.point_number,
      title: data.title,
      criteria: data.criteria || null,
      result: data.result,
      sortOrder: data.sort_order ?? data.point_number,
    })

    doc.updatedBy = auth.user?.id ?? null
    await doc.save()

    session.flash('success', 'Assessment Point berhasil ditambahkan.')
    return response.redirect().back()
  }

  async updatePoint({ params, request, response, session, auth }: HttpContext) {
    const point = await CtqDocumentPoint.query()
      .where('id', params.point)
      .preload('ctqDocument')
      .firstOrFail()

    const raw = request.all()
    const data = await pointValidator.validate({
      ...raw,
      point_number: Number(raw.point_number),
      sort_order:
        raw.sort_order !== undefined && raw.sort_order !== ''
          ? Number(raw.sort_order)
          : Number(raw.point_number),
    })

    point.merge({
      pointNumber: data.point_number,
      title: data.title,
      criteria: data.criteria || null,
      result: data.result,
      sortOrder: data.sort_order ?? data.point_number,
    })
    await point.save()

    if (point.ctqDocument) {
      point.ctqDocument.updatedBy = auth.user?.id ?? null
      await point.ctqDocument.save()
    }

    session.flash('success', 'Assessment Point berhasil diperbarui.')
    return response.redirect().back()
  }

  async destroyPoint({ params, response, session, auth }: HttpContext) {
    const point = await CtqDocumentPoint.query()
      .where('id', params.point)
      .preload('attachments')
      .preload('ctqDocument')
      .firstOrFail()

    for (const att of point.attachments) {
      await StorageService.deleteIfExists(att.filePath)
    }

    const doc = point.ctqDocument
    await point.delete()

    if (doc) {
      doc.updatedBy = auth.user?.id ?? null
      await doc.save()
    }

    session.flash('success', 'Assessment Point beserta lampirannya berhasil dihapus.')
    return response.redirect().back()
  }

  async storeAttachment({ params, request, response, session, auth }: HttpContext) {
    const point = await CtqDocumentPoint.query()
      .where('id', params.point)
      .preload('ctqDocument')
      .firstOrFail()

    const data = await request.validateUsing(attachmentMetaValidator)

    const allowedAttachmentExts = [
      'pdf',
      'xlsx',
      'xls',
      'csv',
      'doc',
      'docx',
      'ppt',
      'pptx',
      'txt',
      'png',
      'jpg',
      'jpeg',
      'webp',
      'gif',
    ]
    const safeImageExts = new Set(['png', 'jpg', 'jpeg', 'webp', 'gif'])

    let uploadedFiles = request.files('files', { size: '25mb', extnames: allowedAttachmentExts })
    if (uploadedFiles.length === 0) {
      const single = request.file('file', { size: '25mb', extnames: allowedAttachmentExts })
      if (single) uploadedFiles = [single]
    }
    if (uploadedFiles.length === 0) {
      session.flashErrors({ files: 'Pilih minimal satu file untuk diunggah.' })
      return response.redirect().back()
    }

    for (const f of uploadedFiles) {
      if (!f.isValid) {
        session.flashErrors({ files: f.errors[0]?.message ?? 'File tidak valid.' })
        return response.redirect().back()
      }
    }

    const maxRow = await db
      .from('ctq_document_attachments')
      .where('ctq_document_point_id', point.id)
      .max('sort_order as max_order')
      .first()
    let nextOrder = Number(maxRow?.max_order ?? 0) + 1

    for (const file of uploadedFiles) {
      const storedPath = await StorageService.storeUpload(
        file,
        `ctq-documents/${point.ctqDocumentId}`
      )
      const mime = file.type && file.subtype ? `${file.type}/${file.subtype}` : null
      const ext = (file.extname || '').toLowerCase()
      const isImage = Boolean(mime && mime.startsWith('image/') && safeImageExts.has(ext))

      await CtqDocumentAttachment.create({
        ctqDocumentPointId: point.id,
        label: data.label,
        documentCode: data.document_code || null,
        description: data.description || null,
        filePath: storedPath,
        originalName: file.clientName || 'document',
        mimeType: mime,
        fileSize: Number(file.size ?? 0),
        isImage,
        publicToken: CtqDocumentAttachment.generateToken(),
        sortOrder: nextOrder++,
        uploadedBy: auth.user?.id ?? null,
      })
    }

    if (point.ctqDocument) {
      point.ctqDocument.updatedBy = auth.user?.id ?? null
      await point.ctqDocument.save()
    }

    const count = uploadedFiles.length
    session.flash(
      'success',
      count > 1
        ? `${count} dokumen berhasil diunggah ke label "${data.label}".`
        : 'Dokumen berhasil diunggah.'
    )
    return response.redirect().back()
  }

  async updateAttachment({ params, request, response, session, auth }: HttpContext) {
    const att = await CtqDocumentAttachment.query()
      .where('id', params.attachment)
      .preload('point', (p) => p.preload('ctqDocument'))
      .firstOrFail()

    const data = await request.validateUsing(attachmentMetaValidator)
    att.merge({
      label: data.label,
      documentCode: data.document_code || null,
      description: data.description || null,
    })
    await att.save()

    if (att.point?.ctqDocument) {
      att.point.ctqDocument.updatedBy = auth.user?.id ?? null
      await att.point.ctqDocument.save()
    }

    session.flash('success', 'Label dokumen berhasil diperbarui.')
    return response.redirect().back()
  }

  async updateLabelGroup({ params, request, response, session, auth }: HttpContext) {
    const point = await CtqDocumentPoint.query()
      .where('id', params.point)
      .preload('attachments')
      .preload('ctqDocument')
      .firstOrFail()

    const data = await request.validateUsing(labelGroupValidator)
    const oldKey = data.old_label.toLowerCase()

    for (const att of point.attachments) {
      if (att.label.trim().toLowerCase() === oldKey) {
        att.merge({
          label: data.label,
          documentCode: data.document_code || null,
          description: data.description || null,
        })
        await att.save()
      }
    }

    if (point.ctqDocument) {
      point.ctqDocument.updatedBy = auth.user?.id ?? null
      await point.ctqDocument.save()
    }

    session.flash('success', `Label dokumen berhasil diubah menjadi "${data.label}".`)
    return response.redirect().back()
  }

  async destroyAttachment({ params, response, session, auth }: HttpContext) {
    const att = await CtqDocumentAttachment.query()
      .where('id', params.attachment)
      .preload('point', (p) => p.preload('ctqDocument'))
      .firstOrFail()

    await StorageService.deleteIfExists(att.filePath)
    const doc = att.point?.ctqDocument ?? null
    await att.delete()

    if (doc) {
      doc.updatedBy = auth.user?.id ?? null
      await doc.save()
    }

    session.flash('success', 'Dokumen berhasil dihapus.')
    return response.redirect().back()
  }
}
