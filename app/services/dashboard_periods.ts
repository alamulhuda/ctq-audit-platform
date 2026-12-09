import type DashboardFilters from '#services/dashboard_filters'
import type { ResolvedDashboardPeriod } from '#services/dashboard_filters'
import type { DateTime } from 'luxon'

export interface PeriodBucket {
  key: string
  label: string
  month?: string
  year: string
  start: string
  end: string
}

/**
 * Bucket tanggal bersama untuk dashboard RQC dan TQC (PostgreSQL).
 *
 * Defect dan sampel selalu dijumlahkan per bucket lebih dulu; persentase
 * tidak pernah dirata-ratakan dari persentase harian.
 */
export default class DashboardPeriods {
  static readonly MONTHS_SHORT: Record<number, string> = {
    1: 'Jan',
    2: 'Feb',
    3: 'Mar',
    4: 'Apr',
    5: 'Mei',
    6: 'Jun',
    7: 'Jul',
    8: 'Agu',
    9: 'Sep',
    10: 'Okt',
    11: 'Nov',
    12: 'Des',
  }

  /**
   * Ekspresi PostgreSQL untuk menghasilkan bucket key `'YYYY-MM-DD'` / `'YYYY-MM-01'`.
   * Week 1 = tgl 1–7, Week 2 = 8–14, Week 3 = 15–21, Week 4 = 22–28, Week 5 = 29–akhir bulan.
   */
  static expression(period: ResolvedDashboardPeriod, column: string): string {
    if (period === 'weekly') {
      return `TO_CHAR((${column}::date - ((EXTRACT(DAY FROM ${column}::date)::int - 1) % 7)), 'YYYY-MM-DD')`
    }
    if (period === 'monthly') {
      return `TO_CHAR(${column}::date, 'YYYY-MM-01')`
    }
    return `TO_CHAR(${column}::date, 'YYYY-MM-DD')`
  }

  /**
   * Index hari PostgreSQL (Senin=0 .. Minggu=6) setara WEEKDAY() MySQL.
   */
  static weekdayExpression(column: string): string {
    return `(EXTRACT(ISODOW FROM ${column}::date)::int - 1)`
  }

  static keys(filters: DashboardFilters, period: ResolvedDashboardPeriod): PeriodBucket[] {
    const buckets: PeriodBucket[] = []

    if (period === 'daily') {
      for (
        let date = filters.dateFrom.startOf('day');
        date.toMillis() <= filters.dateTo.startOf('day').toMillis();
        date = date.plus({ days: 1 })
      ) {
        const iso = date.toISODate()!
        buckets.push({
          key: iso,
          label: this.dailyLabel(date),
          year: String(date.year),
          start: iso,
          end: iso,
        })
      }
      return buckets
    }

    if (period === 'weekly') {
      const lastMonth = filters.dateTo.startOf('month')
      for (
        let month = filters.dateFrom.startOf('month');
        month.toMillis() <= lastMonth.toMillis();
        month = month.plus({ months: 1 })
      ) {
        const monthEnd = month.endOf('month').startOf('day')

        for (let week = 0; week < 5; week++) {
          const start = month.plus({ days: week * 7 }).startOf('day')
          if (start.toMillis() > monthEnd.toMillis()) {
            break
          }

          let end = start.plus({ days: 6 }).startOf('day')
          if (end.toMillis() > monthEnd.toMillis()) {
            end = monthEnd
          }

          if (
            end.toMillis() < filters.dateFrom.startOf('day').toMillis() ||
            start.toMillis() > filters.dateTo.startOf('day').toMillis()
          ) {
            continue
          }

          buckets.push({
            key: start.toISODate()!,
            label: `Week ${week + 1}`,
            month: this.MONTHS_SHORT[month.month],
            year: String(month.year),
            start: start.toISODate()!,
            end: end.toISODate()!,
          })
        }
      }
      return buckets
    }

    for (
      let month = filters.dateFrom.startOf('month');
      month.toMillis() <= filters.dateTo.startOf('day').toMillis();
      month = month.plus({ months: 1 })
    ) {
      buckets.push({
        key: month.toISODate()!,
        label: `${this.MONTHS_SHORT[month.month]} ${month.year}`,
        year: String(month.year),
        start: month.toISODate()!,
        end: month.endOf('month').toISODate()!,
      })
    }

    return buckets
  }

  static dailyLabel(date: DateTime): string {
    const day = String(date.day).padStart(2, '0')
    return `${day} ${this.MONTHS_SHORT[date.month]}`
  }
}
