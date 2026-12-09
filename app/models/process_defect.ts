import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column, hasMany } from '@adonisjs/lucid/orm'
import type { BelongsTo, HasMany } from '@adonisjs/lucid/types/relations'
import ModelProcess from '#models/model_process'
import RqcItemDefect from '#models/rqc_item_defect'

export default class ProcessDefect extends BaseModel {
  static table = 'process_defects'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare modelProcessId: number

  @column()
  declare name: string

  @column()
  declare sortOrder: number

  @column()
  declare isActive: boolean

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => ModelProcess, { foreignKey: 'modelProcessId' })
  declare modelProcess: BelongsTo<typeof ModelProcess>

  @hasMany(() => RqcItemDefect, { foreignKey: 'processDefectId' })
  declare rqcItemDefects: HasMany<typeof RqcItemDefect>
}
