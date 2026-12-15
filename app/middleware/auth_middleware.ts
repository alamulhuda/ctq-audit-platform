import type { HttpContext } from '@adonisjs/core/http'
import type { NextFn } from '@adonisjs/core/types/http'
import type { Authenticators } from '@adonisjs/auth/types'

/**
 * Auth middleware is used authenticate HTTP requests and deny
 * access to unauthenticated users.
 */
export default class AuthMiddleware {
  /**
   * The URL to redirect to, when authentication fails
   */
  redirectTo = '/login'

  async handle(
    ctx: HttpContext,
    next: NextFn,
    options: {
      guards?: (keyof Authenticators)[]
    } = {}
  ) {
    const isAuthenticated = await ctx.auth.check()
    if (!isAuthenticated && ctx.request.method() === 'GET') {
      const intended = ctx.request.url(true)
      if (
        intended.startsWith('/') &&
        !intended.startsWith('//') &&
        intended !== '/login' &&
        intended !== '/logout'
      ) {
        ctx.session.put('intended_url', intended)
      }
    }

    await ctx.auth.authenticateUsing(options.guards, { loginRoute: this.redirectTo })
    return next()
  }
}