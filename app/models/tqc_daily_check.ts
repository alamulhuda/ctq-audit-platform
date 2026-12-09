import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column } from '@adonisjs/lucid/orm'
import type { BelongsTo } from '@adonisjs/lucid/types/relations'
import Cell from '#models/cell'
import Model from '#models/model'

export default class TqcDailyCheck extends BaseModel {
  static table = 'tqc_daily_checks'
  static readonly ORIGIN_FILE = 'file'
  static readonly ORIGIN_MANUAL = 'manual'

  static originOptions(): Record<string, string> {
    return {
      file: 'File TQC',
      manual: 'Manual',
    }
  }

  @column({ isPrimary: true })
  declare id: number

  @column.date()
  declare checkDate: DateTime

  @column()
  declare cellId: number

  @column()
  declare modelId: number

  @column()
  declare targetPerHour: number

  @column()
  declare hours: number

  @column()
  declare qtyCheck: number

  @column()
  declare origin: string

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => Cell, { foreignKey: 'cellId' })
  declare cell: BelongsTo<typeof Cell>

  @belongsTo(() => Model, { foreignKey: 'modelId' })
  declare model: BelongsTo<typeof Model>
}
