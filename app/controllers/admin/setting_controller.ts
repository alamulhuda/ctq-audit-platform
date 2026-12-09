import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import Setting from '#models/setting'
import ActivityLogService from '#services/activity_log_service'

const storeSettingValidator = vine.compile(
  vine.object({
    key: vine
      .string()
      .trim()
      .minLength(1)
      .maxLength(100)
      .regex(/^[a-z0-9_.-]+$/i),
    value: vine.string().maxLength(2000),
  })
)

const updateSettingValidator = vine.compile(
  vine.object({
    value: vine.string().maxLength(2000),
  })
)

function parseValue(raw: string): unknown {
  const trimmed = raw.trim()
  if (/^-?\d+(\.\d+)?$/.test(trimmed)) {
    return trimmed.includes('.') ? Number.parseFloat(trimmed) : Number.parseInt(trimmed, 10)
  }
  if (trimmed === 'true') return true
  if (trimmed === 'false') return false
  if (
    (trimmed.startsWith('[') && trimmed.endsWith(']')) ||
    (trimmed.startsWith('{') && trimmed.endsWith('}'))
  ) {
    try {
      return JSON.parse(trimmed)
    } catch {
      return trimmed
    }
  }
  return trimmed
}

export default class SettingController {
  async index({ inertia }: HttpContext) {
    const rows = await Setting.query().orderBy('key', 'asc')
    const settings = rows.map((s) => ({
      key: s.key,
      value: s.value,
      display_value:
        typeof s.value === 'object' && s.value !== null
          ? JSON.stringify(s.value)
          : String(s.value ?? ''),
      updated_at: s.updatedAt ? s.updatedAt.toFormat('dd LLL yyyy HH:mm') : null,
    }))

    return inertia.render('Admin/Settings/Index', { settings })
  }

  async store({ request, response, session, auth }: HttpContext) {
    const data = await request.validateUsing(storeSettingValidator)
    await Setting.set(data.key, parseValue(data.value))

    await ActivityLogService.log({
      logName: 'settings',
      description: `Pengaturan ${data.key} disimpan`,
      event: 'updated',
      causerId: auth.user?.id ?? null,
      properties: { key: data.key },
    })

    session.flash('success', `Pengaturan ${data.key} berhasil disimpan.`)
    return response.redirect().back()
  }

  async update({ params, request, response, session, auth }: HttpContext) {
    const setting = await Setting.findOrFail(params.setting)
    const data = await request.validateUsing(updateSettingValidator)
    setting.value = parseValue(data.value)
    await setting.save()

    await ActivityLogService.log({
      logName: 'settings',
      description: `Pengaturan ${setting.key} diperbarui`,
      event: 'updated',
      causerId: auth.user?.id ?? null,
      properties: { key: setting.key },
    })

    session.flash('success', `Pengaturan ${setting.key} berhasil diperbarui.`)
    return response.redirect().back()
  }
}
