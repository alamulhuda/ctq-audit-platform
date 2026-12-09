import { DateTime } from 'luxon'
import { BaseModel, column, hasMany, hasOne, manyToMany } from '@adonisjs/lucid/orm'
import type { HasMany, HasOne, ManyToMany } from '@adonisjs/lucid/types/relations'
import Article from '#models/article'
import Cell from '#models/cell'
import CtqDocument from '#models/ctq_document'
import ModelCell from '#models/model_cell'
import ModelProcess from '#models/model_process'
import PurchaseOrder from '#models/purchase_order'
import RqcInspection from '#models/rqc_inspection'
import TqcDailyCheck from '#models/tqc_daily_check'
import User from '#models/user'
import UspGroup from '#models/usp_group'

export default class Model extends BaseModel {
  static table = 'models'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare name: string

  @column()
  declare photoPath: string | null

  @column()
  declare isActive: boolean

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @hasMany(() => ModelProcess, { foreignKey: 'modelId' })
  declare processes: HasMany<typeof ModelProcess>

  @hasMany(() => UspGroup, { foreignKey: 'modelId' })
  declare uspGroups: HasMany<typeof UspGroup>

  @hasMany(() => PurchaseOrder, { foreignKey: 'modelId' })
  declare purchaseOrders: HasMany<typeof PurchaseOrder>

  @hasMany(() => RqcInspection, { foreignKey: 'modelId' })
  declare rqcInspections: HasMany<typeof RqcInspection>

  @hasMany(() => TqcDailyCheck, { foreignKey: 'modelId' })
  declare tqcDailyChecks: HasMany<typeof TqcDailyCheck>

  @hasMany(() => ModelCell, { foreignKey: 'modelId' })
  declare modelCells: HasMany<typeof ModelCell>

  @hasOne(() => CtqDocument, { foreignKey: 'modelId' })
  declare ctqDocument: HasOne<typeof CtqDocument>

  @manyToMany(() => Cell, {
    pivotTable: 'model_cell',
    localKey: 'id',
    pivotForeignKey: 'model_id',
    relatedKey: 'id',
    pivotRelatedForeignKey: 'cell_id',
    pivotColumns: ['is_active'],
    pivotTimestamps: true,
  })
  declare cells: ManyToMany<typeof Cell>

  @manyToMany(() => User, {
    pivotTable: 'model_user',
    localKey: 'id',
    pivotForeignKey: 'model_id',
    relatedKey: 'id',
    pivotRelatedForeignKey: 'user_id',
    pivotTimestamps: true,
  })
  declare assignedUsers: ManyToMany<typeof User>

  @manyToMany(() => Article, {
    pivotTable: 'article_model',
    localKey: 'id',
    pivotForeignKey: 'model_id',
    relatedKey: 'id',
    pivotRelatedForeignKey: 'article_id',
    pivotTimestamps: true,
  })
  declare articles: ManyToMany<typeof Article>
}
