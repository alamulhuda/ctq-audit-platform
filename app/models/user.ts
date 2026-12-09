import { DateTime } from 'luxon'
import { BaseModel, column, hasMany, manyToMany } from '@adonisjs/lucid/orm'
import type { HasMany, ManyToMany } from '@adonisjs/lucid/types/relations'
import db from '@adonisjs/lucid/services/db'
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
    return this.role === 'document'
  }

  canAccessPanel(): boolean {
    return Boolean(this.isActive) && this.isAdmin()
  }

  hasDashboardAccess(): boolean {
    if (!this.isActive) return false
    if (this.isAdmin() || this.isDocumentManager()) return true
    if (this.isAuditor()) return Boolean(this.canAccessDashboard ?? true)
    return false
  }

  hasDocumentAccess(): boolean {
    if (!this.isActive) return false
    if (this.isAdmin() || this.isDocumentManager()) return true
    if (this.isAuditor()) return Boolean(this.canAccessDocuments ?? true)
    return false
  }

  canManageDocuments(): boolean {
    return Boolean(this.isActive) && (this.isAdmin() || this.isDocumentManager())
  }

  homePath(): string {
    if (this.isAuditor()) {
      if (!this.hasDashboardAccess() && this.hasDocumentAccess()) {
        return '/ctq-documents'
      }
      return '/dashboard'
    }
    switch (this.role) {
      case 'roving':
        return '/rqc'
      case 'admin':
        return '/dashboard'
      case 'document':
        return '/admin/ctq-documents'
      default:
        return '/dashboard'
    }
  }

  async hasModel(modelId: number): Promise<boolean> {
    const row = await db
      .from('model_user')
      .where('user_id', this.id)
      .where('model_id', modelId)
      .first()
    return Boolean(row)
  }

  async restrictedModelIds(): Promise<number[] | null> {
    if (!this.isAuditor()) {
      return null
    }
    const rows = await db.from('model_user').where('user_id', this.id).select('model_id')
    if (rows.length === 0) {
      return null
    }
    return rows.map((r) => Number(r.model_id))
  }

  async canViewModel(modelId: number): Promise<boolean> {
    const restricted = await this.restrictedModelIds()
    return restricted === null || restricted.includes(modelId)
  }

  toInertiaUser() {
    return {
      id: this.id,
      name: this.name,
      email: this.email,
      role: this.role,
      is_admin: this.isAdmin(),
      can_access_dashboard: this.hasDashboardAccess(),
      can_access_documents: this.hasDocumentAccess(),
      can_manage_documents: this.canManageDocuments(),
    }
  }
}
