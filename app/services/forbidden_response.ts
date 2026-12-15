import type { HttpContext } from '@adonisjs/core/http'

export async function renderForbidden(ctx: HttpContext, message: string) {
  const { auth, request, response, inertia } = ctx
  const isInertia = Boolean(request.header('x-inertia'))

  if (!isInertia && request.accepts(['html', 'json']) === 'json') {
    return response.forbidden({ message })
  }

  const user = auth.user
  const rendered = await inertia.render('Errors/Forbidden', {
    status: 403,
    title: 'Akses Ditolak',
    message,
    home_url: user ? user.homePath() : '/login',
    user: user
      ? {
          name: user.name,
          nik: user.nik,
          role: user.role,
        }
      : null,
  })

  return response.status(403).send(rendered)
}

export async function renderNotFound(
  ctx: HttpContext,
  message = 'Halaman atau dokumen yang Anda cari tidak ditemukan. QR Code mungkin sudah diperbarui atau data telah dihapus.'
) {
  const { auth, request, response, inertia } = ctx
  const isInertia = Boolean(request.header('x-inertia'))

  if (!isInertia && request.accepts(['html', 'json']) === 'json') {
    return response.notFound({ message })
  }

  const user = auth.user
  const rendered = await inertia.render('Errors/NotFound', {
    status: 404,
    title: 'Dokumen Tidak Ditemukan',
    message,
    home_url: user ? user.homePath() : '/login',
  })

  return response.status(404).send(rendered)
}
