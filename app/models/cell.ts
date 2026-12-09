import { DateTime } from 'luxon'
import { BaseModel, column, hasMany, manyToMany } from '@adonisjs/lucid/orm'
import type { HasMany, ManyToMany } from '@adonisjs/lucid/types/relations'
import Model from '#models/model'
import ModelCell from '#models/model_cell'
import RqcInspection from '#models/rqc_inspection'
import TqcDailyCheck from '#models/tqc_daily_check'
import TqcInspection from '#models/tqc_inspection'

export default class Cell extends BaseModel {
  static table = 'cells'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare name: string

  @column()
  declare factory: string

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @hasMany(() => RqcInspection, { foreignKey: 'cellId' })
  declare rqcInspections: HasMany<typeof RqcInspection>

  @hasMany(() => TqcInspection, { foreignKey: 'cellId' })
  declare tqcInspections: HasMany<typeof TqcInspection>

  @hasMany(() => TqcDailyCheck, { foreignKey: 'cellId' })
  declare tqcDailyChecks: HasMany<typeof TqcDailyCheck>

  @hasMany(() => ModelCell, { foreignKey: 'cellId' })
  declare modelCells: HasMany<typeof ModelCell>

  @manyToMany(() => Model, {
    pivotTable: 'model_cell',
    localKey: 'id',
    pivotForeignKey: 'cell_id',
    relatedKey: 'id',
    pivotRelatedForeignKey: 'model_id',
    pivotColumns: ['is_active'],
    pivotTimestamps: true,
  })
  declare models: ManyToMany<typeof Model>
}
