import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column, hasMany } from '@adonisjs/lucid/orm'
import type { BelongsTo, HasMany } from '@adonisjs/lucid/types/relations'
import Article from '#models/article'
import Model from '#models/model'
import RqcInspection from '#models/rqc_inspection'
import TqcInspection from '#models/tqc_inspection'

export default class PurchaseOrder extends BaseModel {
  static table = 'purchase_orders'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare poNumber: string

  @column()
  declare pwiNo: string | null

  @column()
  declare modelId: number

  @column()
  declare articleId: number | null

  @column()
  declare article: string | null

  @column()
  declare qtyOrder: number | null

  @column()
  declare destination: string | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => Model, { foreignKey: 'modelId' })
  declare model: BelongsTo<typeof Model>

  @belongsTo(() => Article, { foreignKey: 'articleId' })
  declare articleRecord: BelongsTo<typeof Article>

  @hasMany(() => RqcInspection, { foreignKey: 'purchaseOrderId' })
  declare rqcInspections: HasMany<typeof RqcInspection>

  @hasMany(() => TqcInspection, { foreignKey: 'purchaseOrderId' })
  declare tqcInspections: HasMany<typeof TqcInspection>
}
