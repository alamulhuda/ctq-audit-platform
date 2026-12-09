import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import db from '@adonisjs/lucid/services/db'
import Model from '#models/model'
import User, { type UserRole } from '#models/user'
import ActivityLogService from '#services/activity_log_service'
import MasterDeletionService from '#services/master_deletion_service'
import { formatPaginator } from '#services/pagination_helper'
import PasswordService from '#services/password_service'

const ALL_ROLES: { value: UserRole; label: string }[] = [
  { value: 'roving', label: 'Roving' },
  { value: 'admin', label: 'Admin' },
  { value: 'auditor', label: 'Auditor' },
  { value: 'document', label: 'Document' },
]

const ROLE_LABELS: Record<UserRole, string> = {
  roving: 'Roving',
  admin: 'Admin',
  auditor: 'Auditor',
  document: 'Document',
}

const storeUserValidator = vine.compile(
  vine.object({
    name: vine.string().trim().minLength(1).maxLength(255),
    nik: vine.string().trim().minLength(1).maxLength(32),
    email: vine.string().trim().email().maxLength(255),
    password: vine.string().minLength(6).maxLength(255),
    role: vine.enum(['roving', 'admin', 'auditor', 'document'] as const),
    is_active: vine.boolean().optional(),
    can_access_dashboard: vine.boolean().optional(),
    can_access_documents: vine.boolean().optional(),
    model_ids: vine.array(vine.number().positive()).optional(),
  })
)

const updateUserValidator = vine.compile(
  vine.object({
    name: vine.string().trim().minLength(1).maxLength(255),
    nik: vine.string().trim().minLength(1).maxLength(32),
    email: vine.string().trim().email().maxLength(255),
    password: vine.string().minLength(6).maxLength(255).nullable().optional(),
    role: vine.enum(['roving', 'admin', 'auditor', 'document'] as const),
    is_active: vine.boolean().optional(),
    can_access_dashboard: vine.boolean().optional(),
    can_access_documents: vine.boolean().optional(),
    model_ids: vine.array(vine.number().positive()).optional(),
  })
)

export default class UserController {
  async index({ request, inertia, auth }: HttpContext) {
    const search = String(request.input('search', '')).trim()
    const role = String(request.input('role', '')).trim()
    const modelId = Number(request.input('model_id')) || null
    const page = Math.max(1, Number(request.input('page', 1)) || 1)
    const currentUserId = auth.user?.id ?? null

    const query = User.query()
      .preload('assignedModels', (m) => m.select('id', 'name'))
      .orderBy('is_active', 'desc')
      .orderBy('name', 'asc')

    if (search) {
      query.where((sub) => {
        sub
          .whereILike('name', `%${search}%`)
          .orWhereILike('nik', `%${search}%`)
          .orWhereILike('email', `%${search}%`)
      })
    }
    if (['roving', 'admin', 'auditor', 'document'].includes(role)) {
      query.where('role', role)
    }
    if (modelId) {
      query.whereHas('assignedModels', (m) => m.where('models.id', modelId))
    }

    const [paginator, countRow, models] = await Promise.all([
      query.paginate(page, 15),
      db
        .from('users')
        .select(
          db.raw('COUNT(*)::int AS all'),
          db.raw("COUNT(*) FILTER (WHERE role = 'admin')::int AS admin"),
          db.raw("COUNT(*) FILTER (WHERE role = 'roving')::int AS roving"),
          db.raw("COUNT(*) FILTER (WHERE role = 'auditor')::int AS auditor"),
          db.raw("COUNT(*) FILTER (WHERE role = 'document')::int AS document")
        )
        .first(),
      Model.query().where('is_active', true).select('id', 'name').orderBy('name', 'asc'),
    ])

    const users = formatPaginator(paginator, request, (user: User) => ({
      id: user.id,
      name: user.name,
      nik: user.nik,
      email: user.email,
      role: user.role,
      role_label: ROLE_LABELS[user.role] ?? user.role,
      is_active: Boolean(user.isActive),
      can_access_dashboard: Boolean(user.canAccessDashboard ?? true),
      can_access_documents: Boolean(user.canAccessDocuments ?? true),
      is_self: user.id === currentUserId,
      model_ids: user.assignedModels.map((m) => m.id),
      models: user.assignedModels.map((m) => ({ id: m.id, name: m.name })),
    }))

    return inertia.render('Admin/Users/Index', {
      users,
      counts: {
        all: Number(countRow?.all ?? 0),
        admin: Number(countRow?.admin ?? 0),
        roving: Number(countRow?.roving ?? 0),
        auditor: Number(countRow?.auditor ?? 0),
        document: Number(countRow?.document ?? 0),
      },
      filters: { search, role, model_id: modelId },
      roles: ALL_ROLES,
      models: models.map((m) => ({ id: m.id, name: m.name })),
    })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const raw = request.all()
    const data = await storeUserValidator.validate({
      ...raw,
      model_ids: Array.isArray(raw.model_ids)
        ? raw.model_ids.map((id: unknown) => Number(id)).filter((n: number) => n > 0)
        : [],
    })

    const [dupNik, dupEmail] = await Promise.all([
      User.query().where('nik', data.nik).first(),
      User.query().where('email', data.email).first(),
    ])
    if (dupNik) {
      session.flash('errors', { nik: 'NIK sudah digunakan oleh akun lain.' })
      return response.redirect().back()
    }
    if (dupEmail) {
      session.flash('errors', { email: 'Email sudah digunakan oleh akun lain.' })
      return response.redirect().back()
    }

    const user = await User.create({
      name: data.name,
      nik: data.nik,
      email: data.email,
      password: await PasswordService.hash(data.password),
      role: data.role,
      isActive: data.is_active ?? true,
      canAccessDashboard: data.can_access_dashboard ?? true,
      canAccessDocuments: data.can_access_documents ?? true,
    })

    if (user.role === 'roving' || user.role === 'auditor') {
      await user.related('assignedModels').sync(data.model_ids ?? [])
    }

    await ActivityLogService.log({
      logName: 'access',
      description: `Pengguna ${user.name} (${user.role}) ditambahkan`,
      event: 'created',
      subjectType: 'App\\Models\\User',
      subjectId: user.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Pengguna ${user.name} berhasil ditambahkan.`)
    return response.redirect().back()
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const user = await User.findOrFail(params.user)
    const raw = request.all()
    const data = await updateUserValidator.validate({
      ...raw,
      password: raw.password ? String(raw.password) : null,
      model_ids: Array.isArray(raw.model_ids)
        ? raw.model_ids.map((id: unknown) => Number(id)).filter((n: number) => n > 0)
        : [],
    })

    const isSelf = user.id === auth.user?.id
    if (isSelf && data.role !== 'admin') {
      session.flash('error', 'Peran akun sendiri tidak bisa diturunkan.')
      return response.redirect().back()
    }
    if (isSelf && !(data.is_active ?? true)) {
      session.flash('error', 'Akun sendiri tidak bisa dinonaktifkan.')
      return response.redirect().back()
    }

    const [dupNik, dupEmail] = await Promise.all([
      User.query().where('nik', data.nik).whereNot('id', user.id).first(),
      User.query().where('email', data.email).whereNot('id', user.id).first(),
    ])
    if (dupNik) {
      session.flash('errors', { nik: 'NIK sudah digunakan oleh akun lain.' })
      return response.redirect().back()
    }
    if (dupEmail) {
      session.flash('errors', { email: 'Email sudah digunakan oleh akun lain.' })
      return response.redirect().back()
    }

    const before = {
      name: user.name,
      nik: user.nik,
      email: user.email,
      role: user.role,
      is_active: user.isActive,
    }

    user.merge({
      name: data.name,
      nik: data.nik,
      email: data.email,
      role: data.role,
      isActive: data.is_active ?? true,
      canAccessDashboard: data.can_access_dashboard ?? true,
      canAccessDocuments: data.can_access_documents ?? true,
    })

    if (data.password) {
      user.password = await PasswordService.hash(data.password)
    }

    await user.save()

    if (user.role === 'roving' || user.role === 'auditor') {
      await user.related('assignedModels').sync(data.model_ids ?? [])
    } else {
      await user.related('assignedModels').detach()
    }

    await ActivityLogService.log({
      logName: 'access',
      description: `Pengguna ${user.name} diperbarui`,
      event: 'updated',
      subjectType: 'App\\Models\\User',
      subjectId: user.id,
      causerId: auth.user?.id ?? null,
      properties: ActivityLogService.diffAttributes(before, {
        name: user.name,
        nik: user.nik,
        email: user.email,
        role: user.role,
        is_active: user.isActive,
      }),
    })

    session.flash('success', `Pengguna ${user.name} berhasil diperbarui.`)
    return response.redirect().back()
  }

  async destroy({ params, response, session, auth }: HttpContext) {
    const user = await User.findOrFail(params.user)
    if (user.id === auth.user?.id) {
      session.flash('error', 'Akun sendiri tidak bisa dihapus.')
      return response.redirect().back()
    }

    const reason = await MasterDeletionService.reason('user', user.id)
    if (reason) {
      session.flash('error', `${reason} Nonaktifkan akun ini sebagai gantinya.`)
      return response.redirect().back()
    }

    const name = user.name
    const id = user.id
    await user.related('assignedModels').detach()
    await user.delete()

    await ActivityLogService.log({
      logName: 'access',
      description: `Pengguna ${name} dihapus`,
      event: 'deleted',
      subjectType: 'App\\Models\\User',
      subjectId: id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', `Pengguna ${name} dihapus.`)
    return response.redirect().back()
  }
}
