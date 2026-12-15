import type { HttpContext } from '@adonisjs/core/http'
import type { NextFn } from '@adonisjs/core/types/http'
import { renderForbidden } from '#services/forbidden_response'

export default class EnsureDocumentViewerMiddleware {
  async handle(ctx: HttpContext, next: NextFn) {
    const { auth, response } = ctx
    const user = auth.user
    if (!user) {
      return response.redirect('/login')
    }
    if (!user.hasDocumentAccess()) {
      return renderForbidden(ctx, 'Akun ini tidak memiliki izin membuka portal CTQ Document.')
    }
    return next()
  }
}
