import path from 'node:path'
import { PassThrough } from 'node:stream'
import type { HttpContext } from '@adonisjs/core/http'
import type { Archiver } from 'archiver'
import CtqDocument from '#models/ctq_document'
import CtqDocumentAttachment from '#models/ctq_document_attachment'
import StorageService from '#services/storage_service'
import { renderForbidden, renderNotFound } from '#services/forbidden_response'
import { absoluteUrl } from '#services/url_helper'

async function buildZipBuffer(populate: (archive: Archiver) => void): Promise<Buffer> {
  const mod = (await import('archiver')) as unknown as {
    ZipArchive: new (options?: { zlib?: { level?: number } }) => Archiver
  }

  return new Promise((resolve, reject) => {
    const chunks: Buffer[] = []
    const pass = new PassThrough()
    pass.on('data', (chunk: Buffer) => chunks.push(chunk))
    pass.on('end', () => resolve(Buffer.concat(chunks)))
    pass.on('error', reject)

    const archive = new mod.ZipArchive({ zlib: { level: 6 } })
    archive.on('error', reject)
    archive.pipe(pass)
    populate(archive)
    void archive.finalize()
  })
}

function slugify(input: string): string {
  return input
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
}

function uniqueEntryName(
  used: Map<string, number>,
  prefix: string,
  baseName: string
): string {
  const full = prefix ? `${prefix}/${baseName}` : baseName
  const count = used.get(full)
  if (count === undefined) {
    used.set(full, 1)
    return full
  }
  const next = count + 1
  used.set(full, next)
  const ext = path.extname(baseName)
  const stem = ext ? baseName.slice(0, -ext.length) : baseName
  return prefix ? `${prefix}/${stem}-${next}${ext}` : `${stem}-${next}${ext}`
}

export default class PublicCtqDocumentController {
  async downloadFile(ctx: HttpContext) {
    const { params, auth, response } = ctx
    const user = auth.getUserOrFail()
    const attachment = await CtqDocumentAttachment.query()
      .where('public_token', params.token)
      .preload('point', (p) => p.preload('ctqDocument', (d) => d.select('id', 'model_id')))
      .first()

    if (!attachment) {
      return renderNotFound(ctx, 'File dokumen tidak ditemukan atau QR Code sudah tidak berlaku.')
    }

    const doc = attachment.point?.ctqDocument
    if (doc && !(await user.canViewModel(Number(doc.modelId)))) {
      return renderForbidden(ctx, 'Akun ini tidak memiliki akses ke dokumen model tersebut.')
    }

    const resolved = StorageService.resolveSafePath(attachment.filePath)
    if (!resolved || !(await StorageService.exists(attachment.filePath))) {
      return renderNotFound(ctx, 'File dokumen tidak ditemukan di penyimpanan.')
    }

    const downloadName = attachment.originalName || path.basename(attachment.filePath)
    return response.attachment(resolved, downloadName)
  }

  async showBundle(ctx: HttpContext) {
    const { params, auth, request, inertia } = ctx
    const user = auth.getUserOrFail()
    const doc = await CtqDocument.query()
      .where('public_token', params.token)
      .preload('model', (m) => m.select('id', 'name'))
      .preload('points', (p) =>
        p
          .orderBy('sort_order', 'asc')
          .orderBy('point_number', 'asc')
          .preload('attachments', (a) => a.orderBy('sort_order', 'asc').orderBy('id', 'asc'))
      )
      .first()

    if (!doc) {
      return renderNotFound(
        ctx,
        'Dokumen CTQ tidak ditemukan. QR Code mungkin sudah diperbarui atau dokumen telah dihapus.'
      )
    }

    if (!(await user.canViewModel(Number(doc.modelId)))) {
      return renderForbidden(ctx, 'Akun ini tidak memiliki akses ke dokumen model tersebut.')
    }

    const totalFiles = doc.points.reduce((sum, p) => sum + p.attachments.length, 0)
    const articles = Array.isArray(doc.articles) ? doc.articles : []

    return inertia.render('CtqDocuments/PublicBundle', {
      document: {
        model_name: (doc.model?.name ?? '—').trim(),
        articles,
        article_label: articles.length > 0 ? articles.join(', ') : '—',
        development_season: doc.developmentSeason || '—',
        audit_reference_id: doc.auditReferenceId || '—',
        overall_status: doc.overallStatus,
        total_files: totalFiles,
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
            label_zip_url: absoluteUrl(request, `/d/l/${att.publicToken}/zip`),
          })),
        })),
      },
    })
  }

  async downloadBundleZip(ctx: HttpContext) {
    const { params, auth, response } = ctx
    const user = auth.getUserOrFail()
    const doc = await CtqDocument.query()
      .where('public_token', params.token)
      .preload('model', (m) => m.select('id', 'name'))
      .preload('points', (p) =>
        p
          .orderBy('sort_order', 'asc')
          .orderBy('point_number', 'asc')
          .preload('attachments', (a) => a.orderBy('sort_order', 'asc').orderBy('id', 'asc'))
      )
      .first()

    if (!doc) {
      return renderNotFound(
        ctx,
        'Dokumen CTQ tidak ditemukan. QR Code mungkin sudah diperbarui atau dokumen telah dihapus.'
      )
    }

    if (!(await user.canViewModel(Number(doc.modelId)))) {
      return renderForbidden(ctx, 'Akun ini tidak memiliki akses ke dokumen model tersebut.')
    }

    const modelSlug = slugify(doc.model?.name ?? 'ctq-document') || 'ctq-document'
    const zipFileName = `CTQ-Document-${modelSlug}.zip`

    const entries: Array<{ filePath: string; entryName: string }> = []
    const usedNames = new Map<string, number>()

    for (const point of doc.points) {
      const pointSlug = (slugify(point.title) || 'assessment').slice(0, 40)
      const num = String(point.pointNumber).padStart(2, '0')
      const pointPrefix = `Point-${num}-${pointSlug}`

      for (const att of point.attachments) {
        const resolved = StorageService.resolveSafePath(att.filePath)
        if (!resolved || !(await StorageService.exists(att.filePath))) continue
        const baseName = att.originalName || path.basename(att.filePath)
        entries.push({ filePath: resolved, entryName: uniqueEntryName(usedNames, pointPrefix, baseName) })
      }
    }

    const zipBuffer = await buildZipBuffer((archive) => {
      if (entries.length === 0) {
        archive.append('Belum ada dokumen yang diunggah pada CTQ Document ini.', {
          name: 'README.txt',
        })
      } else {
        for (const item of entries) {
          archive.file(item.filePath, { name: item.entryName })
        }
      }
    })

    response.header('Content-Type', 'application/zip')
    response.header('Content-Disposition', `attachment; filename="${zipFileName}"`)
    return response.send(zipBuffer)
  }

  async showLabelBundle(ctx: HttpContext) {
    const { params, auth, request, inertia } = ctx
    const user = auth.getUserOrFail()
    const resolved = await this.resolveLabelGroup(params.token)
    if (!resolved) {
      return renderNotFound(
        ctx,
        'Dokumen label tidak ditemukan. QR Code mungkin sudah diperbarui atau file telah dihapus.'
      )
    }

    const { doc, point, label, attachments } = resolved
    if (!(await user.canViewModel(Number(doc.modelId)))) {
      return renderForbidden(ctx, 'Akun ini tidak memiliki akses ke dokumen model tersebut.')
    }
    const articles = Array.isArray(doc.articles) ? doc.articles : []

    return inertia.render('CtqDocuments/PublicBundle', {
      document: {
        model_name: `${(doc.model?.name ?? '—').trim()} — ${label}`,
        articles,
        article_label: articles.length > 0 ? articles.join(', ') : '—',
        development_season: doc.developmentSeason || '—',
        audit_reference_id: doc.auditReferenceId || '—',
        overall_status: doc.overallStatus,
        total_files: attachments.length,
        zip_url: absoluteUrl(request, `/d/l/${params.token}/zip`),
        points: [
          {
            id: point.id,
            point_number: Number(point.pointNumber),
            title: `${point.title} (${label})`,
            criteria: point.criteria ?? '',
            result: point.result,
            attachments: attachments.map((att) => ({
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
              label_zip_url: absoluteUrl(request, `/d/l/${att.publicToken}/zip`),
            })),
          },
        ],
      },
    })
  }

  async downloadLabelZip(ctx: HttpContext) {
    const { params, auth, response } = ctx
    const user = auth.getUserOrFail()
    const resolved = await this.resolveLabelGroup(params.token)
    if (!resolved) {
      return renderNotFound(
        ctx,
        'Dokumen label tidak ditemukan. QR Code mungkin sudah diperbarui atau file telah dihapus.'
      )
    }

    const { doc, label, attachments } = resolved
    if (!(await user.canViewModel(Number(doc.modelId)))) {
      return renderForbidden(ctx, 'Akun ini tidak memiliki akses ke dokumen model tersebut.')
    }
    const modelSlug = slugify(doc.model?.name ?? 'ctq') || 'ctq'
    const labelSlug = slugify(label) || 'dokumen'
    const zipFileName = `CTQ-${modelSlug}-${labelSlug}.zip`

    const entries: Array<{ filePath: string; entryName: string }> = []
    const usedNames = new Map<string, number>()

    for (const att of attachments) {
      const filePath = StorageService.resolveSafePath(att.filePath)
      if (!filePath || !(await StorageService.exists(att.filePath))) continue
      const baseName = att.originalName || path.basename(att.filePath)
      entries.push({ filePath, entryName: uniqueEntryName(usedNames, '', baseName) })
    }

    const zipBuffer = await buildZipBuffer((archive) => {
      if (entries.length === 0) {
        archive.append('Belum ada dokumen yang tersedia pada label ini.', {
          name: 'README.txt',
        })
      } else {
        for (const item of entries) {
          archive.file(item.filePath, { name: item.entryName })
        }
      }
    })

    response.header('Content-Type', 'application/zip')
    response.header('Content-Disposition', `attachment; filename="${zipFileName}"`)
    return response.send(zipBuffer)
  }

  private async resolveLabelGroup(token: string) {
    const anchor = await CtqDocumentAttachment.query()
      .where('public_token', token)
      .preload('point', (p) =>
        p
          .preload('ctqDocument', (d) => d.preload('model', (m) => m.select('id', 'name')))
          .preload('attachments', (a) => a.orderBy('sort_order', 'asc').orderBy('id', 'asc'))
      )
      .first()

    if (!anchor || !anchor.point || !anchor.point.ctqDocument) {
      return null
    }

    const point = anchor.point
    const doc = point.ctqDocument
    const key = anchor.label.trim().toLowerCase()
    const attachments = point.attachments.filter((att) => att.label.trim().toLowerCase() === key)

    return { doc, point, label: anchor.label, attachments }
  }
}
