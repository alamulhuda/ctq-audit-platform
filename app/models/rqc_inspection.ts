import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column, hasMany, manyToMany } from '@adonisjs/lucid/orm'
import type { BelongsTo, HasMany, ManyToMany } from '@adonisjs/lucid/types/relations'
import Area from '#models/area'
import Cell from '#models/cell'
import Model from '#models/model'
import PurchaseOrder from '#models/purchase_order'
import RqcItem from '#models/rqc_item'
import User from '#models/user'

export default class RqcInspection extends BaseModel {
  static table = 'rqc_inspections'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare userId: number

  @column()
  declare createdBy: number | null

  @column.date()
  declare inspectedDate: DateTime

  @column()
  declare checkingTime: string

  @column()
  declare cellId: number

  @column()
  declare modelId: number

  @column()
  declare purchaseOrderId: number

  @column()
  declare areaId: number | null

  @column()
  declare note: string | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => User, { foreignKey: 'userId' })
  declare user: BelongsTo<typeof User>

  @belongsTo(() => User, { foreignKey: 'createdBy' })
  declare creator: BelongsTo<typeof User>

  @belongsTo(() => Cell, { foreignKey: 'cellId' })
  declare cell: BelongsTo<typeof Cell>

  @belongsTo(() => Model, { foreignKey: 'modelId' })
  declare model: BelongsTo<typeof Model>

  @belongsTo(() => PurchaseOrder, { foreignKey: 'purchaseOrderId' })
  declare purchaseOrder: BelongsTo<typeof PurchaseOrder>

  @belongsTo(() => Area, { foreignKey: 'areaId' })
  declare legacyArea: BelongsTo<typeof Area>

  @manyToMany(() => Area, {
    pivotTable: 'rqc_inspection_areas',
    localKey: 'id',
    pivotForeignKey: 'rqc_inspection_id',
    relatedKey: 'id',
    pivotRelatedForeignKey: 'area_id',
    pivotTimestamps: true,
  })
  declare areas: ManyToMany<typeof Area>

  @hasMany(() => RqcItem, { foreignKey: 'rqcInspectionId' })
  declare items: HasMany<typeof RqcItem>
}
