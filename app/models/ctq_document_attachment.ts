import crypto from 'node:crypto'
import path from 'node:path'
import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column } from '@adonisjs/lucid/orm'
import type { BelongsTo } from '@adonisjs/lucid/types/relations'
import CtqDocumentPoint from '#models/ctq_document_point'
import User from '#models/user'

export default class CtqDocumentAttachment extends BaseModel {
  static table = 'ctq_document_attachments'

  static generateToken(): string {
    return crypto.randomBytes(30).toString('base64url').replace(/[^a-zA-Z0-9]/g, '').slice(0, 40)
  }

  fileExtension(): string {
    const ext = path.extname(this.originalName || this.filePath || '').replace(/^\./, '')
    return ext ? ext.toUpperCase() : 'FILE'
  }

  humanFileSize(): string {
    const bytes = Number(this.fileSize || 0)
    if (bytes < 1024) return `${bytes} B`
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`
  }

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare ctqDocumentPointId: number

  @column()
  declare label: string

  @column()
  declare documentCode: string | null

  @column()
  declare description: string | null

  @column()
  declare filePath: string

  @column()
  declare originalName: string

  @column()
  declare mimeType: string | null

  @column()
  declare fileSize: number

  @column()
  declare isImage: boolean

  @column()
  declare publicToken: string

  @column()
  declare sortOrder: number

  @column()
  declare uploadedBy: number | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => CtqDocumentPoint, { foreignKey: 'ctqDocumentPointId' })
  declare point: BelongsTo<typeof CtqDocumentPoint>

  @belongsTo(() => User, { foreignKey: 'uploadedBy' })
  declare uploader: BelongsTo<typeof User>
}
