import crypto from 'node:crypto'
import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column, hasMany } from '@adonisjs/lucid/orm'
import type { BelongsTo, HasMany } from '@adonisjs/lucid/types/relations'
import CtqDocumentPoint from '#models/ctq_document_point'
import Model from '#models/model'
import { jsonbColumn } from '#models/support/jsonb'
import User from '#models/user'

export default class CtqDocument extends BaseModel {
  static table = 'ctq_documents'
  static readonly STATUS_DRAFT = 'DRAFT'
  static readonly STATUS_PASSED = 'PASSED'
  static readonly STATUS_FAILED = 'FAILED'

  static generateToken(): string {
    return crypto.randomBytes(30).toString('base64url').replace(/[^a-zA-Z0-9]/g, '').slice(0, 40)
  }

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare modelId: number

  @column(jsonbColumn)
  declare articles: string[] | null

  @column()
  declare developmentSeason: string | null

  @column()
  declare auditReferenceId: string | null

  @column()
  declare standardCode: string | null

  @column()
  declare auditGate: string | null

  @column()
  declare overallStatus: string

  @column()
  declare publicToken: string

  @column()
  declare createdBy: number | null

  @column()
  declare updatedBy: number | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => Model, { foreignKey: 'modelId' })
  declare model: BelongsTo<typeof Model>

  @belongsTo(() => User, { foreignKey: 'createdBy' })
  declare creator: BelongsTo<typeof User>

  @belongsTo(() => User, { foreignKey: 'updatedBy' })
  declare updater: BelongsTo<typeof User>

  @hasMany(() => CtqDocumentPoint, { foreignKey: 'ctqDocumentId' })
  declare points: HasMany<typeof CtqDocumentPoint>
}
