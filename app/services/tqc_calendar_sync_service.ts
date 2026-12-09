import { DateTime } from 'luxon'
import db from '@adonisjs/lucid/services/db'
import Setting from '#models/setting'
import TqcDailyCheck from '#models/tqc_daily_check'

export interface TqcCalendarSyncSummary {
  created: number
  updated: number
  deleted: number
  skipped_manual: number
  targets: number
  skipped_unmapped: boolean
}

export default class TqcCalendarSyncService {
  static async sync(from?: string | null, to?: string | null): Promise<TqcCalendarSyncSummary> {
    const targetPerHour = Math.max(1, Number(await Setting.getValue('tqc_target_per_hour', 120)))
    const hours = Math.max(1, Number(await Setting.getValue('tqc_hours', 8)))
    const qtyCheck = targetPerHour * hours

    const wantedQuery = db
      .from('tqc_inspections')
      .join('article_model', 'article_model.article_id', 'tqc_inspections.article_id')
      .whereNotNull('tqc_inspections.article_id')
      .distinct(
        'tqc_inspections.inspected_date as check_date',
        'tqc_inspections.cell_id as cell_id',
        'article_model.model_id as model_id'
      )
      .orderBy('tqc_inspections.inspected_date', 'asc')

    if (from) wantedQuery.where('tqc_inspections.inspected_date', '>=', from)
    if (to) wantedQuery.where('tqc_inspections.inspected_date', '<=', to)

    const wantedRows = await wantedQuery
    const wanted = new Map<string, { check_date: string; cell_id: number; model_id: number }>()
    for (const row of wantedRows) {
      const dateStr =
        row.check_date instanceof Date
          ? DateTime.fromJSDate(row.check_date).toISODate()!
          : String(row.check_date).slice(0, 10)
      const cellId = Number(row.cell_id)
      const modelId = Number(row.model_id)
      wanted.set(`${dateStr}|${cellId}|${modelId}`, {
        check_date: dateStr,
        cell_id: cellId,
        model_id: modelId,
      })
    }

    if (wanted.size === 0) {
      const hasAny = await db
        .from('tqc_inspections')
        .whereNotNull('article_id')
        .first()
      if (hasAny) {
        return {
          created: 0,
          updated: 0,
          deleted: 0,
          skipped_manual: 0,
          targets: 0,
          skipped_unmapped: true,
        }
      }
    }

    const existingQuery = TqcDailyCheck.query()
    if (from) existingQuery.whereRaw('check_date >= ?', [from])
    if (to) existingQuery.whereRaw('check_date <= ?', [to])
    const existingList = await existingQuery
    const existingMap = new Map(
      existingList.map((c) => [`${c.checkDate.toISODate()}|${c.cellId}|${c.modelId}`, c])
    )

    let created = 0
    let updated = 0
    let deleted = 0
    let skippedManual = 0

    for (const [key, attrs] of wanted.entries()) {
      const existing = existingMap.get(key)
      if (existing && existing.origin === TqcDailyCheck.ORIGIN_MANUAL) {
        skippedManual++
        continue
      }
      if (existing) {
        existing.merge({
          targetPerHour,
          hours,
          qtyCheck,
          origin: TqcDailyCheck.ORIGIN_FILE,
        })
        await existing.save()
        updated++
        continue
      }
      await TqcDailyCheck.create({
        checkDate: DateTime.fromISO(attrs.check_date),
        cellId: attrs.cell_id,
        modelId: attrs.model_id,
        targetPerHour,
        hours,
        qtyCheck,
        origin: TqcDailyCheck.ORIGIN_FILE,
      })
      created++
    }

    for (const [key, existing] of existingMap.entries()) {
      if (existing.origin === TqcDailyCheck.ORIGIN_MANUAL) continue
      if (!wanted.has(key)) {
        await existing.delete()
        deleted++
      }
    }

    return {
      created,
      updated,
      deleted,
      skipped_manual: skippedManual,
      targets: wanted.size,
      skipped_unmapped: false,
    }
  }

  static async pendingCount(from?: string | null, to?: string | null): Promise<number> {
    const query = db
      .from('tqc_inspections')
      .join('article_model', 'article_model.article_id', 'tqc_inspections.article_id')
      .leftJoin('tqc_daily_checks', function () {
        this.on('tqc_daily_checks.check_date', '=', 'tqc_inspections.inspected_date')
          .andOn('tqc_daily_checks.cell_id', '=', 'tqc_inspections.cell_id')
          .andOn('tqc_daily_checks.model_id', '=', 'article_model.model_id')
      })
      .whereNotNull('tqc_inspections.article_id')
      .whereNull('tqc_daily_checks.id')
      .select(
        db.raw(
          "COUNT(DISTINCT CONCAT(tqc_inspections.inspected_date, '|', tqc_inspections.cell_id, '|', article_model.model_id))::int AS total"
        )
      )

    if (from) query.where('tqc_inspections.inspected_date', '>=', from)
    if (to) query.where('tqc_inspections.inspected_date', '<=', to)

    const row = await query.first()
    return Number(row?.total ?? 0)
  }

  static async unmappedArticleCount(): Promise<number> {
    const row = await db
      .from('tqc_inspections')
      .whereNotNull('tqc_inspections.article_id')
      .whereNotExists((sub) => {
        sub
          .select(db.raw('1'))
          .from('article_model')
          .whereColumn('article_model.article_id', 'tqc_inspections.article_id')
      })
      .countDistinct('tqc_inspections.article_id as total')
      .first()
    return Number(row?.total ?? 0)
  }

  static async unmappedArticleCodes(limit = 10): Promise<string[]> {
    const rows = await db
      .from('tqc_inspections')
      .join('articles', 'articles.id', 'tqc_inspections.article_id')
      .whereNotExists((sub) => {
        sub
          .select(db.raw('1'))
          .from('article_model')
          .whereColumn('article_model.article_id', 'tqc_inspections.article_id')
      })
      .distinct('articles.code')
      .orderBy('articles.code', 'asc')
      .limit(limit)

    return rows.map((r) => String(r.code))
  }

  /**
   * Saat TqcImport dihapus, hapus juga baris kalender `origin = file` yang tidak
   * lagi didukung pemeriksaan lain (baris `manual` tetap dipertahankan).
   */
  static async cleanupOrphanedFileChecks(): Promise<number> {
    const orphans = await db
      .from('tqc_daily_checks as c')
      .where('c.origin', TqcDailyCheck.ORIGIN_FILE)
      .whereNotExists((sub) => {
        sub
          .select(db.raw('1'))
          .from('tqc_inspections as i')
          .join('article_model as am', 'am.article_id', 'i.article_id')
          .whereColumn('i.inspected_date', 'c.check_date')
          .whereColumn('i.cell_id', 'c.cell_id')
          .whereColumn('am.model_id', 'c.model_id')
      })
      .select('c.id')

    if (orphans.length === 0) return 0
    const ids = orphans.map((r) => Number(r.id))
    await db.from('tqc_daily_checks').whereIn('id', ids).delete()
    return ids.length
  }
}
