import { DateTime } from 'luxon'
import { BaseModel, column, hasMany, manyToMany } from '@adonisjs/lucid/orm'
import type { HasMany, ManyToMany } from '@adonisjs/lucid/types/relations'
import Model from '#models/model'
import RqcInspection from '#models/rqc_inspection'
import TqcImport from '#models/tqc_import'

export type UserRole = 'roving' | 'admin' | 'auditor' | 'document'

export default class User extends BaseModel {
  static table = 'users'

  @column({ isPrimary: true })
  declare id: number

  @column()
  declare nik: string

  @column()
  declare name: string

  @column()
  declare email: string

  @column.dateTime()
  declare emailVerifiedAt: DateTime | null

  @column({ serializeAs: null })
  declare password: string

  @column()
  declare role: UserRole

  @column()
  declare isActive: boolean

  @column()
  declare canAccessDashboard: boolean

  @column()
  declare canAccessDocuments: boolean

  @column({ serializeAs: null })
  declare rememberToken: string | null

  @column.dateTime({ autoCreate: true })
  declare createdAt: DateTime | null

  @column.dateTime({ autoCreate: true, autoUpdate: true })
  declare updatedAt: DateTime | null

  @manyToMany(() => Model, {
    pivotTable: 'model_user',
    localKey: 'id',
    pivotForeignKey: 'user_id',
    relatedKey: 'id',
    pivotRelatedForeignKey: 'model_id',
    pivotTimestamps: true,
  })
  declare assignedModels: ManyToMany<typeof Model>

  @hasMany(() => RqcInspection, { foreignKey: 'userId' })
  declare rqcInspections: HasMany<typeof RqcInspection>

  @hasMany(() => RqcInspection, { foreignKey: 'createdBy' })
  declare createdRqcInspections: HasMany<typeof RqcInspection>

  @hasMany(() => TqcImport, { foreignKey: 'userId' })
  declare tqcImports: HasMany<typeof TqcImport>

  isAdmin(): boolean {
    return this.role === 'admin'
  }

  isRoving(): boolean {
    return this.role === 'roving'
  }

  isAuditor(): boolean {
    return this.role === 'auditor'
  }

  isDocumentManager(): boolean {
    return this.role === 'admin' || this.role === 'document'
  }

  canViewDashboard(): boolean {
    if (this.role === 'admin') return true
    if (this.role === 'auditor') return Boolean(this.canAccessDashboard)
    return false
  }

  canViewDocuments(): boolean {
    if (this.role === 'admin' || this.role === 'document') return true
    if (this.role === 'auditor') return Boolean(this.canAccessDocuments)
    return false
  }
}
