import fs from 'node:fs'
import type { HttpContext } from '@adonisjs/core/http'
import app from '@adonisjs/core/services/app'
import CtqDocument from '#models/ctq_document'
import StorageService from '#services/storage_service'
import { renderForbidden } from '#services/forbidden_response'
import { absoluteUrl } from '#services/url_helper'

function slugify(input: string): string {
  return input
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
}

async function resolveModelImageUrl(
  name: string,
  photoPath: string | null,
  version: number | null
): Promise<string | null> {
  if (photoPath && (await StorageService.exists(photoPath))) {
    const url = StorageService.publicUrl(photoPath)!
    return version ? `${url}?v=${version}` : url
  }

  const slug = slugify(name)
  for (const ext of ['png', 'jpg', 'jpeg', 'webp']) {
    const relative = `images/models/${slug}.${ext}`
    if (fs.existsSync(app.publicPath(relative))) {
      return `/${relative}`
    }
  }

  return null
}

export default class CtqDocumentPortalController {
  async index({ auth, request, inertia }: HttpContext) {
    const user = auth.getUserOrFail()
    const allowedModelIds = await user.restrictedModelIds()

    const docs = await CtqDocument.query()
      .whereHas('model', (q) => {
        q.where('is_active', true)
        if (allowedModelIds !== null) {
          q.whereIn('id', allowedModelIds)
        }
      })
      .preload('model', (m) => m.select('id', 'name', 'photo_path', 'updated_at'))
      .preload('points', (p) =>
        p.preload('attachments', (a) => a.select('id', 'ctq_document_point_id'))
      )

    docs.sort((a, b) => (a.model?.name ?? '').toLowerCase().localeCompare((b.model?.name ?? '').toLowerCase()))

    const documents = await Promise.all(
      docs.map(async (doc) => {
        const model = doc.model
        const pointsCount = doc.points.length
        const attachmentsCount = doc.points.reduce((sum, p) => sum + p.attachments.length, 0)
        const compliantCount = doc.points.filter((p) => p.result === 'YES').length
        const version = model?.updatedAt ? Math.floor(model.updatedAt.toSeconds()) : null

        return {
          id: doc.id,
          model_id: doc.modelId,
          model_name: (model?.name ?? '—').trim(),
          image_url: model ? await resolveModelImageUrl(model.name, model.photoPath, version) : null,
          development_season: doc.developmentSeason,
          audit_reference_id: doc.auditReferenceId,
          overall_status: doc.overallStatus,
          points_count: pointsCount,
          compliant_count: compliantCount,
          attachments_count: attachmentsCount,
          public_url: absoluteUrl(request, `/d/m/${doc.publicToken}`),
          zip_url: absoluteUrl(request, `/d/m/${doc.publicToken}/zip`),
          updated_at: doc.updatedAt ? doc.updatedAt.toFormat('dd LLL yyyy') : null,
        }
      })
    )

    return inertia.render('CtqDocuments/Index', { documents })
  }

  async show(ctx: HttpContext) {
    const { params, auth, request, inertia } = ctx
    const user = auth.getUserOrFail()

    const doc = await CtqDocument.query()
      .where('id', params.ctqDocument)
      .preload('model', (m) => m.select('id', 'name', 'photo_path', 'updated_at'))
      .preload('points', (p) =>
        p
          .orderBy('sort_order', 'asc')
          .orderBy('point_number', 'asc')
          .preload('attachments', (a) => a.orderBy('sort_order', 'asc').orderBy('id', 'asc'))
      )
      .firstOrFail()

    if (!(await user.canViewModel(Number(doc.modelId)))) {
      return renderForbidden(ctx, 'Akun ini tidak memiliki akses ke dokumen model tersebut.')
    }

    const model = doc.model
    const modelName = model ? model.name.trim() : '—'
    const articles = Array.isArray(doc.articles) ? doc.articles : []
    const version = model?.updatedAt ? Math.floor(model.updatedAt.toSeconds()) : null

    return inertia.render('CtqDocuments/Show', {
      document: {
        id: doc.id,
        model_id: Number(doc.modelId),
        model_name: modelName,
        articles,
        article_label: articles.length > 0 ? articles.join(', ') : '—',
        image_url: model ? await resolveModelImageUrl(model.name, model.photoPath, version) : null,
        development_season: doc.developmentSeason || '—',
        audit_reference_id: doc.auditReferenceId || '—',
        overall_status: doc.overallStatus,
        public_url: absoluteUrl(request, `/d/m/${doc.publicToken}`),
        zip_url: absoluteUrl(request, `/d/m/${doc.publicToken}/zip`),
        points: doc.points.map((point) => ({
          id: point.id,
          point_number: Number(point.pointNumber),
          title: point.title,
          criteria: point.criteria ?? '',
          result: point.result,
          attachments: point.attachments.map((att) => ({
            id: att.id,
            label: att.label,
            document_code: att.documentCode,
            description: att.description,
            original_name: att.originalName,
            extension: att.fileExtension(),
            human_size: att.humanFileSize(),
            is_image: Boolean(att.isImage),
            preview_url: att.isImage ? StorageService.publicUrl(att.filePath) : null,
            download_url: absoluteUrl(request, `/d/f/${att.publicToken}`),
            label_url: absoluteUrl(request, `/d/l/${att.publicToken}`),
            label_zip_url: absoluteUrl(request, `/d/l/${att.publicToken}/zip`),
          })),
        })),
      },
    })
  }
}
