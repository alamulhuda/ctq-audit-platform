import { DateTime } from 'luxon'
import { BaseModel, column } from '@adonisjs/lucid/orm'
import { jsonbColumn } from '#models/support/jsonb'
import DashboardWidgets from '#services/dashboard_widgets'

export default class DashboardSetting extends BaseModel {
  static table = 'dashboard_settings'
  static readonly CHART_POINT_WIDTH_MIN = 16
  static readonly CHART_POINT_WIDTH_MAX = 96

  static defaults() {
    return {
      dailyDefectThreshold: 20,
      weeklyDefectThreshold: 5,
      chartPointWidth: 32,
      topDefectLimit: 10,
      findingsLimit: 20,
      panelRowLimit: 6,
      summaryWidgets: DashboardWidgets.defaults('summary'),
      rqcWidgets: DashboardWidgets.defaults('rqc'),
    }
  }

  static async stored(): Promise<DashboardSetting> {
    const existing = await this.query().orderBy('id', 'asc').first()
    if (existing) return existing
    return this.create(this.defaults())
  }

  static async current(): Promise<DashboardSetting> {
    const existing = await this.query().orderBy('id', 'asc').first()
    if (existing) return existing
    const fallback = new DashboardSetting()
    fallback.fill(this.defaults())
    return fallback
  }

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
