import type { HttpContext } from '@adonisjs/core/http'

/**
 * Helper URL untuk menghasilkan URL publik absolut agar QR Code bisa di-scan
 * langsung dari kamera ponsel maupun di balik reverse proxy (Nginx/Caddy/Cloudflare).
 */
export function requestOrigin(request: HttpContext['request']): string {
  const rawProto = request.header('x-forwarded-proto') ?? request.protocol()
  const proto = String(rawProto).split(',')[0].trim() || 'http'
  const rawHost = request.header('x-forwarded-host') ?? request.header('host') ?? request.host()
  const host = String(rawHost).split(',')[0].trim()
  return host ? `${proto}://${host}` : ''
}

export function absoluteUrl(request: HttpContext['request'], path: string): string {
  const origin = requestOrigin(request)
  const normalizedPath = path.startsWith('/') ? path : `/${path}`
  return origin ? `${origin}${normalizedPath}` : normalizedPath
}
