import type { HttpContext } from '@adonisjs/core/http'
import type { NextFn } from '@adonisjs/core/types/http'

export default class EnsureRovingMiddleware {
  async handle({ auth, response }: HttpContext, next: NextFn) {
    const user = auth.user
    if (!user) {
      return response.redirect('/login')
    }
    if (!user.isActive || !user.isRoving()) {
      return response.redirect(user.homePath())
    }
    return next()
  }
}
