export default class DashboardWidgets {
  static summary(): Record<string, string> {
    return {
      master_pass_rate: 'Total pass rate (master 50:50)',
      daily_pass_rate: 'Daily pass rate CTQ',
      weekly_defect_rate: 'Defect rate mingguan',
      rqc_area_panel: 'RQC — defect rate per proses',
      tqc_area_panel: 'TQC — defect per kategori',
      ctq_types: 'Tombol tipe CTQ',
      model_photo: 'Foto model',
    }
  }

  static rqc(): Record<string, string> {
    return {
      consistency: 'Consistency audit + pass rate',
      process_chart: 'Defect rate per proses',
      detail_defect: 'Detail defect',
      qty_checking: 'Qty checking Morning/Afternoon',
      immediate_action: 'Tombol Immediate Action',
    }
  }

  static aliases(group: 'summary' | 'rqc'): Record<string, string | null> {
    if (group === 'rqc') {
      return {
        summary_stats: 'consistency',
        area_panels: 'process_chart',
        top_defects: 'detail_defect',
        findings: 'immediate_action',
        area_chart: null,
      }
    }

    return {
      gauges: 'master_pass_rate',
      trend: 'daily_pass_rate',
      stats: 'weekly_defect_rate',
      top_defects: 'rqc_area_panel',
      tqc_notice: 'tqc_area_panel',
      area_chart: null,
    }
  }

  static options(group: 'summary' | 'rqc'): Record<string, string> {
    return group === 'rqc' ? this.rqc() : this.summary()
  }

  static defaults(group: 'summary' | 'rqc'): string[] {
    return Object.keys(this.options(group))
  }

  static normalize(group: 'summary' | 'rqc', keys: unknown[] | null | undefined): string[] {
    if (!keys) {
      return this.defaults(group)
    }

    const allowed = new Set(Object.keys(this.options(group)))
    const aliases = this.aliases(group)
    const normalized: string[] = []

    for (const key of keys) {
      if (typeof key !== 'string') continue
      const mapped = Object.prototype.hasOwnProperty.call(aliases, key) ? aliases[key] : key
      if (mapped && allowed.has(mapped) && !normalized.includes(mapped)) {
        normalized.push(mapped)
      }
    }

    return normalized
  }
}
