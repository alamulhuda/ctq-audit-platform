import { DateTime } from 'luxon'
import { BaseModel, belongsTo, column, hasMany } from '@adonisjs/lucid/orm'
import type { BelongsTo, HasMany } from '@adonisjs/lucid/types/relations'
import Article from '#models/article'
import Cell from '#models/cell'
import PurchaseOrder from '#models/purchase_order'
import TqcDefect from '#models/tqc_defect'
import TqcImport from '#models/tqc_import'

export default class TqcInspection extends BaseModel {
  static table = 'tqc_inspections'

  static hourFrom(code: string | null | undefined): string | null {
    const clean = String(code ?? '').trim().toUpperCase()
    if (!clean) return null

    const colonMatch = clean.match(/(\d{1,2})[:.](\d{2})/)
    if (colonMatch) {
      const h = Number.parseInt(colonMatch[1], 10) % 24
      return `${String(h).padStart(2, '0')}:${colonMatch[2]}`
    }

    const digits = clean.replace(/\D/g, '')
    if (!digits) return null
    if (digits.length >= 4) {
      const h = Number.parseInt(digits.slice(0, 2), 10) % 24
      return `${String(h).padStart(2, '0')}:${digits.slice(2, 4)}`
    }
    const h = Number.parseInt(digits, 10) % 24
    return `${String(h).padStart(2, '0')}:00`
  }

  hourLabel(): string | null {
    return TqcInspection.hourFrom(this.timeStart)
  }

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare tqcImportId: number | null

  @column.date()
  declare inspectedDate: DateTime

  @column()
  declare timeStart: string

  @column()
  declare timeEnd: string | null

  @column()
  declare cellId: number

  @column()
  declare purchaseOrderId: number

  @column()
  declare articleId: number | null

  @column()
  declare seq: number

  @column()
  declare category: string | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @belongsTo(() => TqcImport, { foreignKey: 'tqcImportId' })
  declare tqcImport: BelongsTo<typeof TqcImport>

  @belongsTo(() => Cell, { foreignKey: 'cellId' })
  declare cell: BelongsTo<typeof Cell>

  @belongsTo(() => PurchaseOrder, { foreignKey: 'purchaseOrderId' })
  declare purchaseOrder: BelongsTo<typeof PurchaseOrder>

  @belongsTo(() => Article, { foreignKey: 'articleId' })
  declare articleRecord: BelongsTo<typeof Article>

  @hasMany(() => TqcDefect, { foreignKey: 'tqcInspectionId' })
  declare defects: HasMany<typeof TqcDefect>
}
