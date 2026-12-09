import ActivityLog from '#models/activity_log'
import type { TransactionClientContract } from '@adonisjs/lucid/types/database'

export interface ActivityLogInput {
  logName?: string
  description: string
  event?: 'created' | 'updated' | 'deleted' | string
  subjectType?: string | null
  subjectId?: number | null
  causerId?: number | null
  properties?: Record<string, unknown> | null
  batchUuid?: string | null
  client?: TransactionClientContract
}

/**
 * Pengganti spatie/laravel-activitylog di AdonisJS v6.
 * Menyimpan jejak aktivitas ke tabel `activity_log` dengan format properties
 * yang kompatibel (`{ old, attributes }`).
 */
export default class ActivityLogService {
  static async log(input: ActivityLogInput): Promise<ActivityLog> {
    const payload = {
      logName: input.logName ?? 'default',
      description: input.description,
      event: input.event ?? null,
      subjectType: input.subjectType ?? null,
      subjectId: input.subjectId ?? null,
      causerType: input.causerId ? 'App\\Models\\User' : null,
      causerId: input.causerId ?? null,
      properties: input.properties ?? null,
      batchUuid: input.batchUuid ?? null,
    }

    if (input.client) {
      return ActivityLog.create(payload, { client: input.client })
    }

    return ActivityLog.create(payload)
  }

  static diffAttributes(
    before: Record<string, unknown>,
    after: Record<string, unknown>,
    ignoreKeys: string[] = ['updatedAt', 'updated_at', 'password', 'rememberToken', 'remember_token']
  ): { old: Record<string, unknown>; attributes: Record<string, unknown> } {
    const ignore = new Set(ignoreKeys)
    const old: Record<string, unknown> = {}
    const attributes: Record<string, unknown> = {}

    const keys = new Set([...Object.keys(before), ...Object.keys(after)])
    for (const key of keys) {
      if (ignore.has(key)) continue
      const prev = before[key] ?? null
      const next = after[key] ?? null
      if (JSON.stringify(prev) !== JSON.stringify(next)) {
        old[key] = prev
        attributes[key] = next
      }
    }

    return { old, attributes }
  }
}
