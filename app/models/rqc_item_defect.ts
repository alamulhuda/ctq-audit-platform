import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column } from '@adonisjs/lucid/orm'
import type { BelongsTo } from '@adonisjs/lucid/types/relations'
import ProcessDefect from '#models/process_defect'
import RqcItem from '#models/rqc_item'

export default class RqcItemDefect extends BaseModel {
  static table = 'rqc_item_defects'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare rqcItemId: number

  @column()
  declare processDefectId: number

  @column()
  declare qty: number

  @column()
  declare photo: string | null

  @column()
  declare actionPlan: string | null

  @column()
  declare photoActionPlan: string | null

  @column()
  declare stopLineDuration: string | null

  @column()
  declare rootCause: string | null

  @column()
  declare corrective: string | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => RqcItem, { foreignKey: 'rqcItemId' })
  declare rqcItem: BelongsTo<typeof RqcItem>

  @belongsTo(() => ProcessDefect, { foreignKey: 'processDefectId' })
  declare processDefect: BelongsTo<typeof ProcessDefect>
}
