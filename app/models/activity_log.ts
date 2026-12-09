import { DateTime } from 'luxon'
import { BaseModel, column } from '@adonisjs/lucid/orm'
import { jsonbColumn } from '#models/support/jsonb'

export default class ActivityLog extends BaseModel {
  static table = 'activity_log'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare logName: string | null

  @column()
  declare description: string

  @column()
  declare subjectType: string | null

  @column()
  declare subjectId: number | null

  @column()
  declare event: string | null

  @column()
  declare causerType: string | null

  @column()
  declare causerId: number | null

  @column(jsonbColumn)
  declare properties: Record<string, unknown> | null

  @column()
  declare batchUuid: string | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null
}
