export default class ArticleCode {
  static normalize(code: string | null | undefined): string | null {
    if (code === null || code === undefined) return null
    const cleaned = String(code).replace(/\s+/g, ' ').trim()
    return cleaned === '' ? null : cleaned.toUpperCase()
  }
}
