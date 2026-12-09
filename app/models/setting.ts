import { DateTime } from 'luxon'
import { BaseModel, column } from '@adonisjs/lucid/orm'
import { jsonbColumn } from '#models/support/jsonb'

export default class Setting extends BaseModel {
  static table = 'settings'
  static selfAssignPrimaryKey = true

  @column({ isPrimary: true })
  declare key: string

  @column(jsonbColumn)
  declare value: unknown

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null
}
