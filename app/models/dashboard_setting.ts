import { DateTime } from 'luxon'
import { BaseModel, column } from '@adonisjs/lucid/orm'
import { jsonbColumn } from '#models/support/jsonb'

export default class DashboardSetting extends BaseModel {
  static table = 'dashboard_settings'

  @column({ isPrimary: true })
  declare id: number

  @column({
    consume: (value: unknown) => Number(value ?? 20),
  })
  declare dailyDefectThreshold: number

  @column({
    consume: (value: unknown) => Number(value ?? 5),
  })
  declare weeklyDefectThreshold: number

  @column()
  declare chartPointWidth: number

  @column()
  declare topDefectLimit: number

  @column()
  declare findingsLimit: number

  @column()
  declare panelRowLimit: number

  @column(jsonbColumn)
  declare summaryWidgets: string[] | null

  @column(jsonbColumn)
  declare rqcWidgets: string[] | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null
}
