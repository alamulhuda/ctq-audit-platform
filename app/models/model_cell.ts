import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column } from '@adonisjs/lucid/orm'
import type { BelongsTo } from '@adonisjs/lucid/types/relations'
import Cell from '#models/cell'
import Model from '#models/model'

export default class ModelCell extends BaseModel {
  static table = 'model_cell'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare modelId: number

  @column()
  declare cellId: number

  @column()
  declare isActive: boolean

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => Model, { foreignKey: 'modelId' })
  declare model: BelongsTo<typeof Model>

  @belongsTo(() => Cell, { foreignKey: 'cellId' })
  declare cell: BelongsTo<typeof Cell>
}
