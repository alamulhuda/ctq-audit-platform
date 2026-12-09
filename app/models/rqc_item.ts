import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column, hasMany } from '@adonisjs/lucid/orm'
import type { BelongsTo, HasMany } from '@adonisjs/lucid/types/relations'
import CtqType from '#models/ctq_type'
import ModelProcess from '#models/model_process'
import RqcInspection from '#models/rqc_inspection'
import RqcItemDefect from '#models/rqc_item_defect'

export default class RqcItem extends BaseModel {
  static table = 'rqc_items'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare rqcInspectionId: number

  @column()
  declare modelProcessId: number

  @column()
  declare ctqTypeId: number

  @column()
  declare qtyCheck: number

  @column()
  declare qtyDefect: number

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

  @belongsTo(() => RqcInspection, { foreignKey: 'rqcInspectionId' })
  declare inspection: BelongsTo<typeof RqcInspection>

  @belongsTo(() => ModelProcess, { foreignKey: 'modelProcessId' })
  declare modelProcess: BelongsTo<typeof ModelProcess>

  @belongsTo(() => CtqType, { foreignKey: 'ctqTypeId' })
  declare ctqType: BelongsTo<typeof CtqType>

  @hasMany(() => RqcItemDefect, { foreignKey: 'rqcItemId' })
  declare defects: HasMany<typeof RqcItemDefect>
}
