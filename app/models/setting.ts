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

  static async set(key: string, value: unknown): Promise<Setting> {
    return this.updateOrCreate({ key }, { value })
  }

  static async getValue<T = unknown>(key: string, fallback: T): Promise<T> {
    const row = await this.find(key)
    return row ? (row.value as T) : fallback
  }
}
