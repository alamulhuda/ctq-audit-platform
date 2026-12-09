import { test } from '@japa/runner'
import env from '#start/env'

const baseUrl = `http://${env.get('HOST')}:${env.get('PORT')}`

test.group('Fase 1 Smoke Check', () => {
  test('GET / redirects to /login', async ({ assert }) => {
    const res = await fetch(`${baseUrl}/`, { redirect: 'manual' })
    assert.equal(res.status, 302)
    assert.equal(res.headers.get('location'), '/login')
  })

  test('GET /login renders Auth/Login Inertia page', async ({ assert }) => {
    const res = await fetch(`${baseUrl}/login`)
    const html = await res.text()

    assert.equal(res.status, 200)
    assert.include(html, 'data-page=')
    assert.include(html, 'Auth/Login')
  })
})
