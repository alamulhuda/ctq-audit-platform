import { test } from '@japa/runner'
import env from '#start/env'

const baseUrl = `http://${env.get('HOST')}:${env.get('PORT')}`

test.group('PWA Support for /rqc', () => {
  test('GET /manifest.webmanifest returns valid standalone manifest targeting /rqc', async ({
    assert,
  }) => {
    const res = await fetch(`${baseUrl}/manifest.webmanifest`)
    assert.equal(res.status, 200)

    const contentType = res.headers.get('content-type') ?? ''
    assert.isTrue(
      contentType.includes('manifest+json') || contentType.includes('application/json'),
      `Expected manifest/json content-type, got: ${contentType}`,
    )

    const manifest = (await res.json()) as {
      start_url: string
      scope: string
      display: string
      icons: Array<{ src: string; purpose?: string }>
    }

    assert.equal(manifest.start_url, '/rqc')
    assert.equal(manifest.scope, '/')
    assert.equal(manifest.display, 'standalone')
    assert.isAtLeast(manifest.icons.length, 3)
    assert.isTrue(manifest.icons.some((icon) => icon.purpose === 'maskable'))
  })

  test('GET /sw.js returns lightweight service worker script', async ({ assert }) => {
    const res = await fetch(`${baseUrl}/sw.js`)
    assert.equal(res.status, 200)

    const body = await res.text()
    assert.include(body, 'ctq-rqc-v1')
    assert.include(body, '/offline.html')
  })

  test('GET /offline.html returns Indonesian offline fallback page', async ({ assert }) => {
    const res = await fetch(`${baseUrl}/offline.html`)
    assert.equal(res.status, 200)

    const html = await res.text()
    assert.include(html, 'Tidak Ada Koneksi')
  })

  test('GET PWA and iOS icon files return 200 with non-empty body', async ({ assert }) => {
    const paths = [
      '/icons/icon-192.png',
      '/icons/icon-512.png',
      '/icons/icon-maskable-512.png',
      '/icons/apple-touch-icon.png',
      '/icons/favicon-32.png',
      '/favicon.ico',
    ]

    for (const iconPath of paths) {
      const res = await fetch(`${baseUrl}${iconPath}`)
      assert.equal(res.status, 200, `Expected 200 for ${iconPath}`)
      const bytes = await res.arrayBuffer()
      assert.isAbove(bytes.byteLength, 0, `Expected non-empty body for ${iconPath}`)
    }
  })

  test('HTML layout includes PWA, iOS standalone, and viewport-fit=cover meta tags', async ({
    assert,
  }) => {
    const res = await fetch(`${baseUrl}/login`)
    const html = await res.text()

    assert.equal(res.status, 200)
    assert.include(html, 'viewport-fit=cover')
    assert.include(html, 'href="/manifest.webmanifest"')
    assert.include(html, 'apple-mobile-web-app-capable')
    assert.include(html, 'apple-touch-icon')
    assert.include(html, 'theme-color')
  })
})
