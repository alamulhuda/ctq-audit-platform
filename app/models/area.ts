import { DateTime } from 'luxon'
import { BaseModel, column, hasMany, manyToMany } from '@adonisjs/lucid/orm'
import type { HasMany, ManyToMany } from '@adonisjs/lucid/types/relations'
import ModelProcess from '#models/model_process'
import RqcInspection from '#models/rqc_inspection'

export default class Area extends BaseModel {
  static table = 'areas'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare name: string

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @hasMany(() => ModelProcess, { foreignKey: 'areaId' })
  declare modelProcesses: HasMany<typeof ModelProcess>

  @manyToMany(() => RqcInspection, {
    pivotTable: 'rqc_inspection_areas',
    localKey: 'id',
    pivotForeignKey: 'area_id',
    relatedKey: 'id',
    pivotRelatedForeignKey: 'rqc_inspection_id',
    pivotTimestamps: true,
  })
  declare rqcInspections: ManyToMany<typeof RqcInspection>
}
