import type { HttpContext } from '@adonisjs/core/http'
import vine, { errors as vineErrors, SimpleMessagesProvider } from '@vinejs/vine'
import User from '#models/user'
import PasswordService from '#services/password_service'

const loginValidator = vine.compile(
  vine.object({
    email: vine.string().trim().minLength(1).maxLength(255),
    password: vine.string().minLength(1),
    remember: vine.boolean().optional(),
  })
)

const loginMessages = new SimpleMessagesProvider({
  'email.required': 'NIK/email wajib diisi.',
  'email.minLength': 'NIK/email wajib diisi.',
  'password.required': 'Kata sandi wajib diisi.',
  'password.minLength': 'Kata sandi wajib diisi.',
})

const updatePasswordValidator = vine.compile(
  vine.object({
    current_password: vine.string().minLength(1),
    password: vine.string().minLength(8).confirmed(),
  })
)

const updateProfileValidator = vine.compile(
  vine.object({
    name: vine.string().trim().minLength(1).maxLength(255),
    email: vine.string().trim().email().maxLength(255),
  })
)

// Simple in-memory login throttle: 5 attempts per 60 seconds per identifier+ip
const loginAttempts = new Map<string, { count: number; resetAt: number }>()

function checkRateLimit(key: string): number | null {
  const now = Date.now()
  const entry = loginAttempts.get(key)
  if (!entry || entry.resetAt <= now) {
    return null
  }
  if (entry.count >= 5) {
    return Math.ceil((entry.resetAt - now) / 1000)
  }
  return null
}

function recordFailure(key: string) {
  const now = Date.now()
  const entry = loginAttempts.get(key)
  if (!entry || entry.resetAt <= now) {
    loginAttempts.set(key, { count: 1, resetAt: now + 60_000 })
  } else {
    entry.count += 1
  }
}

function clearRateLimit(key: string) {
  loginAttempts.delete(key)
}

export default class AuthController {
  async showLogin({ inertia, session }: HttpContext) {
    return inertia.render('Auth/Login', {
      canResetPassword: false,
      status: session.flashMessages.get('status') ?? null,
    })
  }

  async login({ request, response, auth, session, inertia }: HttpContext) {
    let payload: { email: string; password: string; remember?: boolean }
    try {
      payload = await request.validateUsing(loginValidator, {
        messagesProvider: loginMessages,
      })
    } catch (error) {
      if (error instanceof vineErrors.E_VALIDATION_ERROR) {
        session.flashValidationErrors(error)
        return response.redirect().back()
      }
      throw error
    }

    const identifier = payload.email.trim()
    const throttleKey = `${identifier.toLowerCase()}|${request.ip()}`

    const waitSeconds = checkRateLimit(throttleKey)
    if (waitSeconds !== null) {
      session.flashErrors({
        email: `Terlalu banyak percobaan masuk. Coba lagi dalam ${waitSeconds} detik.`,
      })
      return response.redirect().back()
    }

    const isEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(identifier)
    const user = await User.query()
      .where(isEmail ? 'email' : 'nik', identifier)
      .first()

    const validPassword = user
      ? await PasswordService.verify(payload.password, user.password)
      : false

    if (!user || !user.isActive || !validPassword) {
      recordFailure(throttleKey)
      session.flashErrors({
        email: 'NIK/email atau kata sandi salah, atau akun tidak aktif.',
      })
      return response.redirect().back()
    }

    clearRateLimit(throttleKey)
    await auth.use('web').login(user)

    const intended = session.pull('intended_url')
    if (
      typeof intended === 'string' &&
      intended.startsWith('/') &&
      !intended.startsWith('//') &&
      intended !== '/login' &&
      intended !== '/logout'
    ) {
      const isDownloadUrl = intended.startsWith('/d/f/') || intended.endsWith('/zip')
      if (isDownloadUrl && request.header('x-inertia')) {
        return inertia.location(intended)
      }
      return response.redirect(intended)
    }

    return response.redirect(user.homePath())
  }

  async logout({ auth, response }: HttpContext) {
    await auth.use('web').logout()
    return response.redirect('/login')
  }

  async updatePassword({ request, response, auth, session }: HttpContext) {
    const user = auth.getUserOrFail()
    if (!user.isAdmin()) {
      return response.forbidden('Hanya admin yang dapat mengubah kata sandi.')
    }

    const payload = await request.validateUsing(updatePasswordValidator)

    const validCurrent = await PasswordService.verify(payload.current_password, user.password)
    if (!validCurrent) {
      session.flashErrors({
        current_password: 'Kata sandi saat ini tidak sesuai.',
      })
      return response.redirect().back()
    }

    user.password = await PasswordService.hash(payload.password)
    await user.save()

    session.flash('success', 'Kata sandi berhasil diperbarui.')
    return response.redirect().back()
  }

  async editProfile({ inertia, session }: HttpContext) {
    return inertia.render('Profile/Edit', {
      mustVerifyEmail: false,
      status: session.flashMessages.get('status') ?? null,
    })
  }

  async updateProfile({ request, response, auth, session }: HttpContext) {
    const user = auth.getUserOrFail()
    const payload = await request.validateUsing(updateProfileValidator)

    const duplicate = await User.query()
      .where('email', payload.email)
      .whereNot('id', user.id)
      .first()
    if (duplicate) {
      session.flashErrors({ email: 'Email sudah digunakan oleh akun lain.' })
      return response.redirect().back()
    }

    user.name = payload.name
    if (user.email !== payload.email) {
      user.email = payload.email
      user.emailVerifiedAt = null
    }
    await user.save()

    session.flash('success', 'Profil berhasil diperbarui.')
    return response.redirect('/profile')
  }

  async destroyProfile({ request, response, auth, session }: HttpContext) {
    const user = auth.getUserOrFail()
    const password = String(request.input('password', ''))
    const valid = await PasswordService.verify(password, user.password)
    if (!valid) {
      session.flashErrors({ password: 'Kata sandi tidak sesuai.' })
      return response.redirect().back()
    }

    await auth.use('web').logout()
    await user.delete()
    return response.redirect('/login')
  }
}
