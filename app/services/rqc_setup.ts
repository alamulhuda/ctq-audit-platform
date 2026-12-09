import Area from '#models/area'
import ModelProcess from '#models/model_process'

export default class RqcSetup {
  static normalizeAreaIds(raw: unknown): number[] {
    const arr = Array.isArray(raw) ? raw : raw === null || raw === undefined ? [] : [raw]
    const seen = new Set<number>()
    const out: number[] = []
    for (const val of arr) {
      const n = Number(val)
      if (Number.isInteger(n) && n > 0 && !seen.has(n)) {
        seen.add(n)
        out.push(n)
      }
    }
    return out
  }

  static async processes(modelId: number, areaIdsInput: unknown): Promise<ModelProcess[]> {
    const areaIds = this.normalizeAreaIds(areaIdsInput)
    if (areaIds.length === 0) return []

    const rows = await ModelProcess.query()
      .where('model_id', modelId)
      .where('is_active', true)
      .whereIn('area_id', areaIds)
      .preload('area', (q) => q.select('id', 'name'))
      .preload('ctqType', (q) => q.select('id', 'name'))
      .preload('defects', (q) =>
        q.where('is_active', true).orderBy('sort_order', 'asc').orderBy('name', 'asc')
      )

    rows.sort((a, b) => {
      const areaDiff = (a.area?.name ?? '').localeCompare(b.area?.name ?? '')
      if (areaDiff !== 0) return areaDiff
      const orderDiff = Number(a.sortOrder) - Number(b.sortOrder)
      if (orderDiff !== 0) return orderDiff
      return a.name.localeCompare(b.name)
    })

    return rows
  }

  static async areas(modelId: number, includeIds: number[] = []): Promise<Area[]> {
    const setupRows = await ModelProcess.query()
      .where('model_id', modelId)
      .where('is_active', true)
      .distinct('area_id')
      .select('area_id')

    const areaIds = [...new Set([...setupRows.map((r) => Number(r.areaId)), ...this.normalizeAreaIds(includeIds)])]
    if (areaIds.length === 0) return []

    return Area.query().whereIn('id', areaIds).select('id', 'name').orderBy('name', 'asc')
  }
}
