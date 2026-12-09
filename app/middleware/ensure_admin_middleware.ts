import type { HttpContext } from '@adonisjs/core/http'
import type { NextFn } from '@adonisjs/core/types/http'

export default class EnsureAdminMiddleware {
  async handle({ auth, response }: HttpContext, next: NextFn) {
    const user = auth.user
    if (!user) {
      return response.redirect('/login')
    }
    if (!user.isActive || !user.isAdmin()) {
      return response.forbidden('Akses panel admin hanya untuk akun admin aktif.')
    }
    return next()
  }
}
