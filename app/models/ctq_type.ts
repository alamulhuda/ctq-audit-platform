import { DateTime } from 'luxon'
import { BaseModel, column, hasMany } from '@adonisjs/lucid/orm'
import type { HasMany } from '@adonisjs/lucid/types/relations'
import ModelProcess from '#models/model_process'
import RqcItem from '#models/rqc_item'

export default class CtqType extends BaseModel {
  static table = 'ctq_types'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare name: string

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @hasMany(() => ModelProcess, { foreignKey: 'ctqTypeId' })
  declare modelProcesses: HasMany<typeof ModelProcess>

  @hasMany(() => RqcItem, { foreignKey: 'ctqTypeId' })
  declare rqcItems: HasMany<typeof RqcItem>
}
