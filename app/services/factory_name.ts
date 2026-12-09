/**
 * Penyeragaman nama factory dari export ERP ("F1", "Factory 1", "FACTORY-1" -> "f1").
 */
export default class FactoryName {
  static key(name: string | null | undefined): string {
    const normalized = String(name ?? '')
      .trim()
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '')

    const match = normalized.match(/^(?:factory|f)0*(\d+)$/)
    if (match) {
      return `f${Number.parseInt(match[1], 10)}`
    }

    return normalized
  }

  static preferred(names: Iterable<string>): string | null {
    const counts = new Map<string, number>()

    for (const raw of names) {
      const clean = String(raw ?? '').trim()
      if (!clean) continue
      counts.set(clean, (counts.get(clean) ?? 0) + 1)
    }

    if (counts.size === 0) return null

    const sorted = [...counts.keys()].sort((a, b) => {
      const aExplicit = /^factory[\s\-_]*\d+$/i.test(a)
      const bExplicit = /^factory[\s\-_]*\d+$/i.test(b)
      if (aExplicit !== bExplicit) return aExplicit ? -1 : 1

      const countDiff = (counts.get(b) ?? 0) - (counts.get(a) ?? 0)
      if (countDiff !== 0) return countDiff

      return a.localeCompare(b)
    })

    return sorted[0] ?? null
  }

  static cellKey(name: string | null | undefined): string {
    return String(name ?? '')
      .replace(/\s+/g, ' ')
      .trim()
      .toLowerCase()
      .replace(/\s*[-_]\s*/g, '-')
  }
}
