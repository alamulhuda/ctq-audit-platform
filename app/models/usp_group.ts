import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column, hasMany } from '@adonisjs/lucid/orm'
import type { BelongsTo, HasMany } from '@adonisjs/lucid/types/relations'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import UspGroupTqcDefect from '#models/usp_group_tqc_defect'

export default class UspGroup extends BaseModel {
  static table = 'usp_groups'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare modelId: number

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

  @belongsTo(() => Model, { foreignKey: 'modelId' })
  declare model: BelongsTo<typeof Model>

  @hasMany(() => ModelProcess, { foreignKey: 'uspGroupId' })
  declare processes: HasMany<typeof ModelProcess>

  @hasMany(() => UspGroupTqcDefect, { foreignKey: 'uspGroupId' })
  declare tqcDefects: HasMany<typeof UspGroupTqcDefect>
}
