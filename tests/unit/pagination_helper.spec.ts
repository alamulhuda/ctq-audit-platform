import { test } from '@japa/runner'
import type { Request } from '@adonisjs/core/http'
import { formatPaginator } from '#services/pagination_helper'

function fakeRequest(url: string, qs: Record<string, unknown> = {}): Request {
  return {
    url: () => url,
    qs: () => qs,
  } as unknown as Request
}

test.group('formatPaginator', () => {
  test('populates prev_page_url, next_page_url, and preserves query filters', ({ assert }) => {
    const req = fakeRequest('/admin/rqc-inspections', {
      model_id: '3',
      sort: 'inspected_date',
      direction: 'desc',
      page: '1',
    })

    const page1 = formatPaginator(
      {
        currentPage: 1,
        lastPage: 3,
        perPage: 20,
        total: 45,
        all: () => [{ id: 1 }],
      },
      req,
      (x) => x
    )

    assert.isNull(page1.prev_page_url)
    assert.equal(
      page1.next_page_url,
      '/admin/rqc-inspections?model_id=3&sort=inspected_date&direction=desc&page=2'
    )
    assert.equal(page1.from, 1)
    assert.equal(page1.to, 20)
    assert.equal(page1.first_page_url, '/admin/rqc-inspections?model_id=3&sort=inspected_date&direction=desc&page=1')
    assert.equal(page1.last_page_url, '/admin/rqc-inspections?model_id=3&sort=inspected_date&direction=desc&page=3')

    const page2 = formatPaginator(
      {
        currentPage: 2,
        lastPage: 3,
        perPage: 20,
        total: 45,
        all: () => [{ id: 21 }],
      },
      req,
      (x) => x
    )
    assert.equal(
      page2.prev_page_url,
      '/admin/rqc-inspections?model_id=3&sort=inspected_date&direction=desc&page=1'
    )
    assert.equal(
      page2.next_page_url,
      '/admin/rqc-inspections?model_id=3&sort=inspected_date&direction=desc&page=3'
    )

    const page3 = formatPaginator(
      {
        currentPage: 3,
        lastPage: 3,
        perPage: 20,
        total: 45,
        all: () => [{ id: 41 }],
      },
      req,
      (x) => x
    )
    assert.equal(
      page3.prev_page_url,
      '/admin/rqc-inspections?model_id=3&sort=inspected_date&direction=desc&page=2'
    )
    assert.isNull(page3.next_page_url)
    assert.equal(page3.from, 41)
    assert.equal(page3.to, 45)
  })
})
