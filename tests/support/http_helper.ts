import env from '#start/env'

export const baseUrl = `http://${env.get('HOST')}:${env.get('PORT')}`

export class CookieJar {
  private cookies = new Map<string, string>()

  capture(res: Response) {
    const rawList =
      typeof res.headers.getSetCookie === 'function' ? res.headers.getSetCookie() : []
    for (const raw of rawList) {
      const [pair] = raw.split(';')
      const eqIdx = pair.indexOf('=')
      if (eqIdx === -1) continue
      const name = pair.slice(0, eqIdx).trim()
      const value = pair.slice(eqIdx + 1).trim()
      if (value === '' || value === 'deleted') {
        this.cookies.delete(name)
      } else {
        this.cookies.set(name, value)
      }
    }
  }

  header(): string {
    return [...this.cookies.entries()].map(([k, v]) => `${k}=${v}`).join('; ')
  }

  xsrfToken(): string | null {
    const raw = this.cookies.get('XSRF-TOKEN')
    return raw ? decodeURIComponent(raw) : null
  }
}

export async function loginWith(identifier: string, password: string) {
  const jar = new CookieJar()
  const getLogin = await fetch(`${baseUrl}/login`)
  jar.capture(getLogin)

  const headers: Record<string, string> = {
    'content-type': 'application/json',
    accept: 'application/json',
    cookie: jar.header(),
  }
  const xsrf = jar.xsrfToken()
  if (xsrf) headers['x-xsrf-token'] = xsrf

  const res = await fetch(`${baseUrl}/login`, {
    method: 'POST',
    headers,
    body: JSON.stringify({ email: identifier, password }),
    redirect: 'manual',
  })
  jar.capture(res)
  return { jar, res }
}

export async function sendReq(
  jar: CookieJar,
  method: string,
  path: string,
  body?: Record<string, unknown>
) {
  const headers: Record<string, string> = {
    accept: 'application/json',
    cookie: jar.header(),
  }
  const xsrf = jar.xsrfToken()
  if (xsrf && method !== 'GET') headers['x-xsrf-token'] = xsrf
  if (body !== undefined) headers['content-type'] = 'application/json'

  const res = await fetch(`${baseUrl}${path}`, {
    method,
    headers,
    body: body !== undefined ? JSON.stringify(body) : undefined,
    redirect: 'manual',
  })
  jar.capture(res)
  return res
}

export function extractInertiaPage(html: string): {
  component: string
  props: Record<string, any>
} {
  const match = html.match(/data-page="([^"]+)"/)
  if (!match) {
    throw new Error('Could not find data-page attribute in Inertia HTML response')
  }
  const decoded = match[1]
    .replace(/&quot;/g, '"')
    .replace(/&#x27;/g, "'")
    .replace(/&#39;/g, "'")
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&amp;/g, '&')
  return JSON.parse(decoded)
}
