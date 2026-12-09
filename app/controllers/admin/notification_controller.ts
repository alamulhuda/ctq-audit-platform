import { DateTime } from 'luxon'
import type { HttpContext } from '@adonisjs/core/http'
import db from '@adonisjs/lucid/services/db'
import Notification from '#models/notification'

export default class NotificationController {
  async index({ auth, response }: HttpContext) {
    const user = auth.getUserOrFail()

    const [rows, unreadRow] = await Promise.all([
      Notification.query()
        .where('notifiable_id', user.id)
        .orderBy('created_at', 'desc')
        .limit(15),
      db
        .from('notifications')
        .where('notifiable_id', user.id)
        .whereNull('read_at')
        .count('* as total')
        .first(),
    ])

    const items = rows.map((n) => {
      let data: Record<string, unknown> = {}
      try {
        data = JSON.parse(n.data)
      } catch {
        data = {}
      }

      return {
        id: n.id,
        read: n.readAt !== null,
        severity: String(data.severity ?? 'info'),
        event: String(data.event ?? 'created'),
        title: String(data.title ?? 'Notifikasi RQC'),
        message: String(data.message ?? ''),
        inspection_id: data.inspection_id ?? null,
        has_stop_line: Boolean(data.has_stop_line ?? false),
        is_overflow: Boolean(data.is_overflow ?? false),
        created_at: n.createdAt ? n.createdAt.toFormat('dd LLL yyyy HH:mm') : null,
        relative: n.createdAt ? n.createdAt.toRelative({ locale: 'id' }) : null,
      }
    })

    return response.json({
      unread_count: Number(unreadRow?.total ?? 0),
      items,
    })
  }

  async markRead({ params, auth, response }: HttpContext) {
    const user = auth.getUserOrFail()
    const notif = await Notification.query()
      .where('id', params.notificationId)
      .where('notifiable_id', user.id)
      .first()

    if (notif && !notif.readAt) {
      notif.readAt = DateTime.now()
      await notif.save()
    }

    const unreadRow = await db
      .from('notifications')
      .where('notifiable_id', user.id)
      .whereNull('read_at')
      .count('* as total')
      .first()

    return response.json({ unread_count: Number(unreadRow?.total ?? 0) })
  }

  async markAllRead({ auth, response }: HttpContext) {
    const user = auth.getUserOrFail()
    await Notification.query()
      .where('notifiable_id', user.id)
      .whereNull('read_at')
      .update({ read_at: DateTime.now().toSQL() })

    return response.json({ unread_count: 0 })
  }
}
