import type { HttpContext } from '@adonisjs/core/http'
import { RqcValidationError, type RqcItemPayload } from '#services/rqc_inspection_service'
import StorageService from '#services/storage_service'

const DEFECT_PHOTO_DIRS = {
  photo: 'rqc/defect-photos',
  photo_action_plan: 'rqc/action-plan-photos',
} as const

const PHOTO_OPTIONS = {
  size: '8mb',
  extnames: ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'],
}

function isTruthyFlag(val: unknown): boolean {
  return val === true || val === 'true' || val === '1' || val === 1
}

/**
 * Membaca file foto defect (`photo`) dan foto action plan (`photo_action_plan`)
 * dari multipart request AdonisJS (`request.file('items.<i>.defects.<j>.<field>')`),
 * menyimpannya via StorageService, lalu mengembalikan array RqcItemPayload.
 *
 * Catatan: di AdonisJS v6, `request.all()` hanya memuat field teks; file upload
 * harus diambil lewat `request.file(...)`.
 */
export async function processRqcDefectPhotos(
  request: HttpContext['request'],
  rawItems: unknown,
  isUpdate: boolean
): Promise<RqcItemPayload[]> {
  if (!rawItems || typeof rawItems !== 'object') {
    return []
  }

  const itemEntries = Array.isArray(rawItems)
    ? rawItems.map((val, idx) => [String(idx), val] as const)
    : Object.entries(rawItems as Record<string, unknown>)

  const result: RqcItemPayload[] = []

  for (const [itemKey, item] of itemEntries) {
    if (!item || typeof item !== 'object') continue

    const rawDefects = (item as { defects?: unknown }).defects
    const defectEntries = Array.isArray(rawDefects)
      ? rawDefects.map((val, idx) => [String(idx), val] as const)
      : rawDefects && typeof rawDefects === 'object'
        ? Object.entries(rawDefects as Record<string, unknown>)
        : []

    const defectsOut: Record<string, unknown>[] = []

    for (const [defectKey, d] of defectEntries) {
      if (!d || typeof d !== 'object') continue
      const defectRecord = d as Record<string, unknown>
      const next: Record<string, unknown> = { ...defectRecord }

      for (const [field, dir] of Object.entries(DEFECT_PHOTO_DIRS)) {
        const fieldPath = `items.${itemKey}.defects.${defectKey}.${field}`
        const uploaded = request.file(fieldPath, PHOTO_OPTIONS)
        const removed = isTruthyFlag(defectRecord[`${field}_removed`])

        if (uploaded) {
          if (!uploaded.isValid) {
            const label = field === 'photo' ? 'Foto defect' : 'Foto action plan'
            throw new RqcValidationError({
              [fieldPath]: `${label} tidak valid: ${uploaded.errors[0]?.message ?? 'format atau ukuran file tidak didukung.'}`,
            })
          }
          next[field] = await StorageService.storeUpload(uploaded, dir)
        } else if (removed) {
          next[field] = null
        } else if (isUpdate) {
          delete next[field]
        } else {
          next[field] = null
        }

        delete next[`${field}_removed`]
      }

      defectsOut.push(next)
    }

    result.push({
      model_process_id: Number((item as { model_process_id?: unknown }).model_process_id),
      defects: defectsOut as unknown as RqcItemPayload['defects'],
    })
  }

  return result
}
