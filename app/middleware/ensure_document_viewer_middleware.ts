import type { HttpContext } from '@adonisjs/core/http'
import type { NextFn } from '@adonisjs/core/types/http'

export default class EnsureDocumentViewerMiddleware {
  async handle({ auth, response }: HttpContext, next: NextFn) {
    const user = auth.user
    if (!user) {
      return response.redirect('/login')
    }
    if (!user.hasDocumentAccess()) {
      return response.forbidden('Akun ini tidak memiliki izin membuka portal CTQ Document.')
    }
    return next()
  }
}
