import { defineConfig } from '@adonisjs/inertia'
import type { InferSharedProps } from '@adonisjs/inertia/types'
import db from '@adonisjs/lucid/services/db'

const inertiaConfig = defineConfig({
  rootView: 'inertia_layout',

  sharedData: {
    auth: (ctx) => ({
      user: ctx.auth?.user ? ctx.auth.user.toInertiaUser() : null,
    }),
    flash: (ctx) => ({
      success: ctx.session?.flashMessages.get('success') ?? null,
      warning: ctx.session?.flashMessages.get('warning') ?? null,
      error: ctx.session?.flashMessages.get('error') ?? null,
    }),
    errors: (ctx) => ctx.session?.flashMessages.get('errors') ?? {},
    unread_notifications_count: async (ctx) => {
      const user = ctx.auth?.user
      if (!user || !user.isAdmin()) return 0
      const row = await db
        .from('notifications')
        .where('notifiable_id', user.id)
        .whereNull('read_at')
        .count('* as total')
        .first()
      return Number(row?.total ?? 0)
    },
  },

  ssr: {
    enabled: false,
    entrypoint: 'inertia/app/ssr.ts',
  },
})

export default inertiaConfig

declare module '@adonisjs/inertia/types' {
  export interface SharedProps extends InferSharedProps<typeof inertiaConfig> {}
}
