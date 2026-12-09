import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column, hasMany } from '@adonisjs/lucid/orm'
import type { BelongsTo, HasMany } from '@adonisjs/lucid/types/relations'
import CtqDocument from '#models/ctq_document'
import CtqDocumentAttachment from '#models/ctq_document_attachment'

export default class CtqDocumentPoint extends BaseModel {
  static table = 'ctq_document_points'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare ctqDocumentId: number

  @column()
  declare pointNumber: number

  @column()
  declare title: string

  @column()
  declare criteria: string | null

  @column()
  declare result: string

  @column()
  declare sortOrder: number

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => CtqDocument, { foreignKey: 'ctqDocumentId' })
  declare ctqDocument: BelongsTo<typeof CtqDocument>

  @hasMany(() => CtqDocumentAttachment, { foreignKey: 'ctqDocumentPointId' })
  declare attachments: HasMany<typeof CtqDocumentAttachment>
}
