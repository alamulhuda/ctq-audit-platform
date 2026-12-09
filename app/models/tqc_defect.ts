import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column } from '@adonisjs/lucid/orm'
import type { BelongsTo } from '@adonisjs/lucid/types/relations'
import TqcInspection from '#models/tqc_inspection'

export default class TqcDefect extends BaseModel {
  static table = 'tqc_defects'
  static readonly ORIGIN_IMPORT = 'import'
  static readonly ORIGIN_MANUAL = 'manual'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare tqcInspectionId: number

  @column()
  declare defectName: string

  @column()
  declare defectCode: string | null

  @column()
  declare qty: number

  @column()
  declare origin: string

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => TqcInspection, { foreignKey: 'tqcInspectionId' })
  declare inspection: BelongsTo<typeof TqcInspection>
}
