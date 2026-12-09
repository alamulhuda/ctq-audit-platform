import type { HttpContext } from '@adonisjs/core/http'
import type { NextFn } from '@adonisjs/core/types/http'

export default class EnsureDashboardAccessMiddleware {
  async handle({ auth, request, response }: HttpContext, next: NextFn) {
    const user = auth.user
    if (!user) {
      return response.redirect('/login')
    }
    if (!user.hasDashboardAccess()) {
      const home = user.homePath()
      if (home === request.url()) {
        return response.forbidden('Akun tidak aktif.')
      }
      return response.redirect(home)
    }
    return next()
  }
}
