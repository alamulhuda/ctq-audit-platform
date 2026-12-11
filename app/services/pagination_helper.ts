import type { Request } from '@adonisjs/core/http'

export interface PaginatorLike<TModel> {
  currentPage: number
  lastPage: number
  perPage: number
  total: number
  all(): TModel[]
}

export interface LaravelPaginationLink {
  url: string | null
  label: string
  active: boolean
}

export interface LaravelPaginator<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
  prev_page_url: string | null
  next_page_url: string | null
  first_page_url: string
  last_page_url: string
  links: LaravelPaginationLink[]
}

/**
 * Mengubah Lucid paginator menjadi format paginator Laravel yang dipakai komponen Vue admin.
 */
export function formatPaginator<TModel, TOut>(
  paginator: PaginatorLike<TModel>,
  request: Request,
  mapper: (item: TModel) => TOut
): LaravelPaginator<TOut> {
  const currentPage = paginator.currentPage
  const lastPage = Math.max(1, paginator.lastPage)
  const perPage = paginator.perPage
  const total = paginator.total
  const items = paginator.all().map(mapper)
  const from = total === 0 ? null : (currentPage - 1) * perPage + 1
  const to = total === 0 ? null : Math.min(total, currentPage * perPage)

  const basePath = request.url()
  const qs = request.qs()

  const buildPageUrl = (page: number): string => {
    const params = new URLSearchParams()
    for (const [k, v] of Object.entries(qs)) {
      if (k === 'page' || v === undefined || v === null || v === '') continue
      params.set(k, String(v))
    }
    params.set('page', String(page))
    return `${basePath}?${params.toString()}`
  }

  const prevPageUrl = currentPage > 1 ? buildPageUrl(currentPage - 1) : null
  const nextPageUrl = currentPage < lastPage ? buildPageUrl(currentPage + 1) : null

  const links: LaravelPaginationLink[] = []
  links.push({
    url: prevPageUrl,
    label: '&laquo; Previous',
    active: false,
  })

  // Tampilkan window halaman ringkas agar tidak terlalu panjang
  const pages = new Set<number>([1, lastPage])
  for (let p = Math.max(1, currentPage - 2); p <= Math.min(lastPage, currentPage + 2); p++) {
    pages.add(p)
  }
  const sortedPages = [...pages].sort((a, b) => a - b)
  let prev = 0
  for (const p of sortedPages) {
    if (prev && p - prev > 1) {
      links.push({ url: null, label: '...', active: false })
    }
    links.push({
      url: buildPageUrl(p),
      label: String(p),
      active: p === currentPage,
    })
    prev = p
  }

  links.push({
    url: nextPageUrl,
    label: 'Next &raquo;',
    active: false,
  })

  return {
    data: items,
    current_page: currentPage,
    last_page: lastPage,
    per_page: perPage,
    total,
    from,
    to,
    prev_page_url: prevPageUrl,
    next_page_url: nextPageUrl,
    first_page_url: buildPageUrl(1),
    last_page_url: buildPageUrl(lastPage),
    links,
  }
}
