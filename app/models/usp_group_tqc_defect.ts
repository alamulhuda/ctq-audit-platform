import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column } from '@adonisjs/lucid/orm'
import type { BelongsTo } from '@adonisjs/lucid/types/relations'
import UspGroup from '#models/usp_group'

export default class UspGroupTqcDefect extends BaseModel {
  static table = 'usp_group_tqc_defects'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare uspGroupId: number

  @column()
  declare defectName: string

  @column()
  declare defectCode: string | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => UspGroup, { foreignKey: 'uspGroupId' })
  declare uspGroup: BelongsTo<typeof UspGroup>
}
