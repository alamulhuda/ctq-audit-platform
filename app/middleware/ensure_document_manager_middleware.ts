import type { HttpContext } from '@adonisjs/core/http'
import type { NextFn } from '@adonisjs/core/types/http'

export default class EnsureDocumentManagerMiddleware {
  async handle({ auth, response }: HttpContext, next: NextFn) {
    const user = auth.user
    if (!user) {
      return response.redirect('/login')
    }
    if (!user.canManageDocuments()) {
      return response.forbidden(
        'Akses pengelolaan CTQ Document hanya untuk admin atau role Document.'
      )
    }
    return next()
  }
}
