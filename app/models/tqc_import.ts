import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column, hasMany } from '@adonisjs/lucid/orm'
import type { BelongsTo, HasMany } from '@adonisjs/lucid/types/relations'
import { jsonbColumn } from '#models/support/jsonb'
import TqcInspection from '#models/tqc_inspection'
import User from '#models/user'

export default class TqcImport extends BaseModel {
  static table = 'tqc_imports'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare userId: number

  @column()
  declare fileName: string

  @column()
  declare status: string

  @column()
  declare rowsRead: number

  @column()
  declare rowsImported: number

  @column()
  declare rowsCreated: number

  @column()
  declare rowsSkipped: number

  @column()
  declare rowsFailed: number

  @column()
  declare defectQty: number

  @column(jsonbColumn)
  declare header: string[] | null

  @column(jsonbColumn)
  declare mapping: Record<string, unknown> | null

  @column(jsonbColumn)
  declare failedRows: Record<string, unknown>[] | null

  @column.dateTime()
  declare importedAt: DateTime | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => User, { foreignKey: 'userId' })
  declare user: BelongsTo<typeof User>

  @hasMany(() => TqcInspection, { foreignKey: 'tqcImportId' })
  declare inspections: HasMany<typeof TqcInspection>
}
