import type { HttpContext } from '@adonisjs/core/http'
import type { NextFn } from '@adonisjs/core/types/http'
import { renderForbidden } from '#services/forbidden_response'

export default class EnsureDocumentManagerMiddleware {
  async handle(ctx: HttpContext, next: NextFn) {
    const { auth, response } = ctx
    const user = auth.user
    if (!user) {
      return response.redirect('/login')
    }
    if (!user.canManageDocuments()) {
      return renderForbidden(
        ctx,
        'Akses pengelolaan CTQ Document hanya untuk admin atau role Document.'
      )
    }
    return next()
  }
}
