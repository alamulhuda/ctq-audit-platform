import type { HttpContext } from '@adonisjs/core/http'
import type { NextFn } from '@adonisjs/core/types/http'
import { renderForbidden } from '#services/forbidden_response'

export default class EnsureAdminMiddleware {
  async handle(ctx: HttpContext, next: NextFn) {
    const { auth, response } = ctx
    const user = auth.user
    if (!user) {
      return response.redirect('/login')
    }
    if (!user.isActive || !user.isAdmin()) {
      return renderForbidden(ctx, 'Akses panel admin hanya untuk akun admin aktif.')
    }
    return next()
  }
}
