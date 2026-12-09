import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column, hasMany } from '@adonisjs/lucid/orm'
import type { BelongsTo, HasMany } from '@adonisjs/lucid/types/relations'
import Area from '#models/area'
import CtqType from '#models/ctq_type'
import Model from '#models/model'
import ProcessDefect from '#models/process_defect'
import RqcItem from '#models/rqc_item'
import UspGroup from '#models/usp_group'

export default class ModelProcess extends BaseModel {
  static table = 'model_processes'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare modelId: number

  @column()
  declare areaId: number

  @column()
  declare ctqTypeId: number

  @column()
  declare name: string

  @column()
  declare qtyCheckDefault: number

  @column()
  declare isUsp: boolean

  @column()
  declare uspGroupId: number | null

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

  @belongsTo(() => Area, { foreignKey: 'areaId' })
  declare area: BelongsTo<typeof Area>

  @belongsTo(() => CtqType, { foreignKey: 'ctqTypeId' })
  declare ctqType: BelongsTo<typeof CtqType>

  @belongsTo(() => UspGroup, { foreignKey: 'uspGroupId' })
  declare uspGroup: BelongsTo<typeof UspGroup>

  @hasMany(() => ProcessDefect, { foreignKey: 'modelProcessId' })
  declare defects: HasMany<typeof ProcessDefect>

  @hasMany(() => RqcItem, { foreignKey: 'modelProcessId' })
  declare rqcItems: HasMany<typeof RqcItem>
}
