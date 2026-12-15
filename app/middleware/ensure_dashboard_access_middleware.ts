import type { HttpContext } from '@adonisjs/core/http'
import type { NextFn } from '@adonisjs/core/types/http'
import { renderForbidden } from '#services/forbidden_response'

export default class EnsureDashboardAccessMiddleware {
  async handle(ctx: HttpContext, next: NextFn) {
    const { auth, request, response } = ctx
    const user = auth.user
    if (!user) {
      return response.redirect('/login')
    }
    if (!user.hasDashboardAccess()) {
      const home = user.homePath()
      if (home === request.url()) {
        return renderForbidden(ctx, 'Akun tidak aktif.')
      }
      return response.redirect(home)
    }
    return next()
  }
}
