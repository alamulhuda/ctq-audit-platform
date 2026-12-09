import { DateTime } from 'luxon'
import { BaseModel, column, hasMany, manyToMany } from '@adonisjs/lucid/orm'
import type { HasMany, ManyToMany } from '@adonisjs/lucid/types/relations'
import Model from '#models/model'
import PurchaseOrder from '#models/purchase_order'
import TqcInspection from '#models/tqc_inspection'

export default class Article extends BaseModel {
  static table = 'articles'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare code: string

  @column()
  declare name: string | null

  @column()
  declare isActive: boolean

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @manyToMany(() => Model, {
    pivotTable: 'article_model',
    localKey: 'id',
    pivotForeignKey: 'article_id',
    relatedKey: 'id',
    pivotRelatedForeignKey: 'model_id',
    pivotTimestamps: true,
  })
  declare models: ManyToMany<typeof Model>

  @hasMany(() => PurchaseOrder, { foreignKey: 'articleId' })
  declare purchaseOrders: HasMany<typeof PurchaseOrder>

  @hasMany(() => TqcInspection, { foreignKey: 'articleId' })
  declare tqcInspections: HasMany<typeof TqcInspection>
}
