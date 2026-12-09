import type { HttpContext } from '@adonisjs/core/http'
import db from '@adonisjs/lucid/services/db'
import type { UserRole } from '#models/user'

const ROLE_META: {
  value: UserRole
  label: string
  description: string
  access: string[]
}[] = [
  {
    value: 'roving',
    label: 'Roving',
    description:
      'Mengisi input RQC dan mengoreksi riwayat sesinya sendiri melalui antarmuka mobile /rqc.',
    access: ['Input & Riwayat RQC (/rqc)'],
  },
  {
    value: 'admin',
    label: 'Admin',
    description:
      'Mengelola setup CTQ, master data, input RQC atas nama roving, impor TQC, CTQ Document, dan akses pengguna.',
    access: [
      'Panel Admin (/admin)',
      'Kelola CTQ Document (/admin/ctq-documents)',
      'Dashboard Auditor (/)',
      'Portal CTQ Document (/ctq-documents)',
    ],
  },
  {
    value: 'auditor',
    label: 'Auditor',
    description:
      'Membaca dashboard CTQ dan/atau portal CTQ Document secara hanya-baca sesuai pembatasan modul & model.',
    access: ['Dashboard Auditor (/)', 'Portal CTQ Document (/ctq-documents)'],
  },
  {
    value: 'document',
    label: 'Document',
    description:
      'Mengelola CTQ Document (Assessment Point, Result, dan upload bukti dokumen), melihat portal CTQ Document, serta membaca Dashboard CTQ secara hanya-baca.',
    access: [
      'Kelola CTQ Document (/admin/ctq-documents)',
      'Dashboard Auditor (/)',
      'Portal CTQ Document (/ctq-documents)',
    ],
  },
]

export default class RoleController {
  async index({ inertia }: HttpContext) {
    const stats = await db
      .from('users')
      .select('role')
      .count('* as total')
      .select(db.raw('COUNT(*) FILTER (WHERE is_active = true)::int AS active'))
      .groupBy('role')

    const map = new Map(
      stats.map((row) => [
        String(row.role),
        { total: Number(row.total ?? 0), active: Number(row.active ?? 0) },
      ])
    )

    const roles = ROLE_META.map((meta) => ({
      ...meta,
      users_total: map.get(meta.value)?.total ?? 0,
      users_active: map.get(meta.value)?.active ?? 0,
    }))

    return inertia.render('Admin/Roles/Index', { roles })
  }
}
