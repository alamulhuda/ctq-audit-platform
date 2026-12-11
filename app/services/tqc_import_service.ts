import fs from 'node:fs/promises'
import path from 'node:path'
import { parse as parseCsv } from 'csv-parse/sync'
import ExcelJS from 'exceljs'
import { DateTime } from 'luxon'
import db from '@adonisjs/lucid/services/db'
import Article from '#models/article'
import Cell from '#models/cell'
import Model from '#models/model'
import PurchaseOrder from '#models/purchase_order'
import TqcDefect from '#models/tqc_defect'
import TqcImport from '#models/tqc_import'
import TqcInspection from '#models/tqc_inspection'
import User from '#models/user'
import ActivityLogService from '#services/activity_log_service'
import ArticleCode from '#services/article_code'
import FactoryName from '#services/factory_name'

export class TqcParseException extends Error {
  constructor(message: string) {
    super(message)
    this.name = 'TqcParseException'
  }
}

const TEMPLATE_HEADERS = [
  'Date',
  'Time',
  'Building',
  'Cell',
  'Model',
  'Article',
  'PO',
  'Seq',
  'Destination',
  'Category',
  'Part',
  'Defect Name',
  'Defect',
]

const FIELD_ALIASES: Record<string, string[]> = {
  date: ['date', 'tanggal', 'tgl', 'inspected_date'],
  time_start: ['time', 'time_start', 'jam', 'waktu', 'hour'],
  factory: ['building', 'factory', 'pabrik', 'plant'],
  cell: ['cell', 'line'],
  model: ['model', 'style'],
  article: ['article', 'artikel', 'art'],
  po_number: ['po', 'po_number', 'po no', 'no po', 'purchase order'],
  pwi_no: ['pwi', 'pwi_no', 'pwi no'],
  seq: ['seq', 'sequence', 'no'],
  destination: ['destination', 'dest', 'country'],
  category: ['category', 'kategori'],
  defect_code: ['part', 'defect_code', 'defect code', 'code'],
  defect_name: ['defect name', 'defect_name', 'defect_desc', 'nama defect'],
  qty: ['defect', 'qty_defect', 'qty defect', 'defect_qty', 'jumlah defect'],
}

const ID_MONTHS: Record<string, number> = {
  januari: 1,
  jan: 1,
  februari: 2,
  feb: 2,
  maret: 3,
  mar: 3,
  april: 4,
  apr: 4,
  mei: 5,
  may: 5,
  juni: 6,
  jun: 6,
  juli: 7,
  jul: 7,
  agustus: 8,
  agu: 8,
  aug: 8,
  september: 9,
  sep: 9,
  oktober: 10,
  okt: 10,
  oct: 10,
  november: 11,
  nov: 11,
  desember: 12,
  des: 12,
  dec: 12,
}

function parseTqcDate(raw: unknown): string | null {
  if (raw instanceof Date && !Number.isNaN(raw.getTime())) {
    return DateTime.fromJSDate(raw).toISODate()
  }
  const s = String(raw ?? '').trim()
  if (!s) return null

  // Format ERP 8 digit: YYYYMMDD (mis. 20261209)
  if (/^\d{8}$/.test(s)) {
    const dt = DateTime.fromObject({
      year: Number(s.slice(0, 4)),
      month: Number(s.slice(4, 6)),
      day: Number(s.slice(6, 8)),
    })
    return dt.isValid ? dt.toISODate() : null
  }
  // ISO yyyy-MM-dd atau yyyy/MM/dd
  const ymd = s.match(/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/)
  if (ymd) {
    const dt = DateTime.fromObject({
      year: Number(ymd[1]),
      month: Number(ymd[2]),
      day: Number(ymd[3]),
    })
    return dt.isValid ? dt.toISODate() : null
  }
  const dmy = s.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/)
  if (dmy) {
    const dt = DateTime.fromObject({
      day: Number(dmy[1]),
      month: Number(dmy[2]),
      year: Number(dmy[3]),
    })
    return dt.isValid ? dt.toISODate() : null
  }
  const idMatch = s.match(/^(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})$/)
  if (idMatch) {
    const month = ID_MONTHS[idMatch[2].toLowerCase()]
    if (month) {
      const dt = DateTime.fromObject({
        day: Number(idMatch[1]),
        month,
        year: Number(idMatch[3]),
      })
      return dt.isValid ? dt.toISODate() : null
    }
  }
  return null
}

async function readRows(filePath: string): Promise<string[][]> {
  const ext = path.extname(filePath).toLowerCase()
  if (ext === '.xlsx') {
    const wb = new ExcelJS.Workbook()
    await wb.xlsx.readFile(filePath)
    const sheet = wb.worksheets[0]
    if (!sheet) throw new TqcParseException('Sheet pertama tidak ditemukan pada file XLSX.')
    const rows: string[][] = []
    sheet.eachRow({ includeEmpty: false }, (row) => {
      const vals: string[] = []
      const count = Math.max(row.cellCount, 16)
      for (let i = 1; i <= count; i++) {
        const v = row.getCell(i).value
        if (v instanceof Date) {
          vals.push(DateTime.fromJSDate(v).toISODate() ?? '')
        } else if (v && typeof v === 'object' && 'text' in v) {
          vals.push(String((v as { text: unknown }).text ?? '').trim())
        } else {
          vals.push(String(v ?? '').trim())
        }
      }
      if (vals.some((c) => c !== '')) rows.push(vals)
    })
    return rows
  }

  const content = (await fs.readFile(filePath, 'utf8')).replace(/^\uFEFF/, '')
  return parseCsv(content, {
    skip_empty_lines: true,
    relax_column_count: true,
    trim: true,
  }) as string[][]
}

function detectMapping(header: string[]): Record<string, number> {
  const norm = header.map((h) => h.trim().toLowerCase())
  const map: Record<string, number> = {}

  for (const [field, aliases] of Object.entries(FIELD_ALIASES)) {
    const idx = norm.findIndex((h) => aliases.includes(h))
    if (idx !== -1) map[field] = idx
  }

  // Fallback urutan 16 kolom CSV lama bila header tidak lengkap
  if (Object.keys(map).length < 5 && header.length >= 15) {
    return {
      date: 0,
      time_start: 1,
      factory: 2,
      cell: 3,
      model: 4,
      article: 5,
      po_number: 6,
      pwi_no: 7,
      seq: 8,
      destination: 9,
      category: 10,
      defect_name: 12,
      defect_code: 13,
      qty: 14,
    }
  }

  return map
}

interface ParsedTqcRow {
  row: number
  date: string
  time_start: string
  factory: string
  cell: string
  model: string
  article: string | null
  po_number: string
  pwi_no: string | null
  seq: number
  destination: string | null
  category: string | null
  defect_name: string
  defect_code: string | null
  qty: number
}

export default class TqcImportService {
  static async buildTemplateBuffer(factories: string[], cells: string[]): Promise<Buffer> {
    const wb = new ExcelJS.Workbook()
    const sheet = wb.addWorksheet('Data TQC')
    sheet.addRow(TEMPLATE_HEADERS)
    const hr = sheet.getRow(1)
    hr.font = { bold: true, color: { argb: 'FFFFFFFF' } }
    hr.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF0057B8' } }
    hr.height = 24

    const sampleFactory = factories[0] || 'Factory 1'
    const sampleCell = cells[0] || 'F1-01'
    const today = DateTime.now().toISODate()!

    sheet.addRow([
      today,
      'A007',
      sampleFactory,
      sampleCell,
      'SAMBA OG',
      'B75806',
      'MTF-0046039874',
      1,
      'US',
      'Visual',
      'UPPER',
      'Dirty',
      2,
    ])
    sheet.addRow([
      today,
      'A008',
      sampleFactory,
      sampleCell,
      'SAMBA OG',
      'B75806',
      'MTF-0046039874',
      1,
      'US',
      'Bonding',
      'SOLE',
      'Bond Gap',
      1,
    ])
    sheet.addRow([
      today,
      'A009',
      sampleFactory,
      sampleCell,
      'SAMBA OG',
      'B75806',
      'MTF-0046039874',
      2,
      'EU',
      'Stitching',
      'HEEL',
      'Loose Stitch',
      1,
    ])

    sheet.columns.forEach((col) => {
      col.width = 16
    })

    const guide = wb.addWorksheet('Petunjuk')
    guide.addRow(['Kolom', 'Keterangan'])
    guide.addRow(['Date', 'Format YYYYMMDD (20261209), YYYY-MM-DD, DD/MM/YYYY, atau tanggal Indonesia (02 Januari 2026)'])
    guide.addRow(['Time', 'Kode jam ERP (mis. A007 = 07:00) atau format HH:MM'])
    guide.addRow(['Building', `Nama factory (mis. ${sampleFactory})`])
    guide.addRow(['Cell', `Nama cell (mis. ${sampleCell})`])
    guide.addRow(['PO', 'Nomor PO alfanumerik (jangan hapus prefix seperti MTF-)'])
    guide.addRow(['Defect', 'Jumlah defect (angka > 0)'])
    guide.columns = [{ width: 20 }, { width: 70 }]

    const buf = await wb.xlsx.writeBuffer()
    return Buffer.from(buf)
  }

  private static async parseFile(filePath: string) {
    const rawRows = await readRows(filePath)
    if (rawRows.length < 2) {
      throw new TqcParseException('File TQC kosong (minimal header + 1 baris data).')
    }

    const header = rawRows[0]
    const mapping = detectMapping(header)
    if (
      mapping.date === undefined ||
      mapping.cell === undefined ||
      mapping.po_number === undefined ||
      mapping.defect_name === undefined
    ) {
      throw new TqcParseException(
        'Header file tidak dikenali: pastikan minimal kolom Date, Cell, PO, dan Defect Name tersedia.'
      )
    }

    const get = (row: string[], field: string) => {
      const idx = mapping[field]
      return idx !== undefined ? String(row[idx] ?? '').trim() : ''
    }

    const rows: ParsedTqcRow[] = []
    const failures: Array<{ row: number; reason: string }> = []
    let rowsSkipped = 0

    for (let i = 1; i < rawRows.length; i++) {
      const rowNum = i + 1
      const r = rawRows[i]

      const date = parseTqcDate(get(r, 'date'))
      const cell = get(r, 'cell')
      const poNumber = get(r, 'po_number')
      const defectName = get(r, 'defect_name')
      const qtyRaw = get(r, 'qty')
      const qty = Number.parseInt(qtyRaw || '0', 10)

      if (!date) {
        failures.push({ row: rowNum, reason: `Tanggal tidak valid: "${get(r, 'date')}".` })
        continue
      }
      if (!cell) {
        failures.push({ row: rowNum, reason: 'Nama cell kosong.' })
        continue
      }
      if (!poNumber) {
        failures.push({ row: rowNum, reason: 'Nomor PO kosong.' })
        continue
      }
      if (!defectName || !Number.isFinite(qty) || qty <= 0) {
        rowsSkipped++
        continue
      }

      const timeStart = (get(r, 'time_start') || '00:00:00').slice(0, 8)
      rows.push({
        row: rowNum,
        date,
        time_start: timeStart,
        factory: get(r, 'factory') || 'Factory 1',
        cell,
        model: get(r, 'model') || 'UNKNOWN',
        article: ArticleCode.normalize(get(r, 'article')),
        po_number: poNumber,
        pwi_no: get(r, 'pwi_no') || null,
        seq: Math.max(0, Number.parseInt(get(r, 'seq') || '0', 10) || 0),
        destination: get(r, 'destination') || null,
        category: get(r, 'category') || null,
        defect_name: defectName,
        defect_code: get(r, 'defect_code') || null,
        qty,
      })
    }

    return {
      header,
      mapping,
      rowsRead: rawRows.length - 1,
      rowsSkipped,
      rows,
      failures,
    }
  }

  static async preview(filePath: string) {
    const parsed = await this.parseFile(filePath)
    const dates = parsed.rows.map((r) => r.date).sort()
    const totalDefect = parsed.rows.reduce((s, r) => s + r.qty, 0)

    const existingCells = await Cell.query()
    const existingCellKeys = new Set(existingCells.map((c) => FactoryName.cellKey(c.name)))
    const newCells = [
      ...new Set(
        parsed.rows
          .filter((r) => !existingCellKeys.has(FactoryName.cellKey(r.cell)))
          .map((r) => r.cell)
      ),
    ]
    const inspectionKeys = new Set(
      parsed.rows.map(
        (r) =>
          `${r.date}|${r.time_start}|${FactoryName.cellKey(r.cell)}|${r.po_number}|${r.article ?? ''}|${r.seq}`
      )
    )

    return {
      header: parsed.header,
      mapping: parsed.mapping,
      rows_read: parsed.rowsRead,
      rows_valid: parsed.rows.length,
      rows_imported: parsed.rows.length,
      inspections: inspectionKeys.size,
      rows_skipped: parsed.rowsSkipped,
      rows_failed: parsed.failures.length,
      defect_qty: totalDefect,
      new_cells: newCells,
      dates: dates.length > 0 ? { from: dates[0], to: dates[dates.length - 1] } : null,
      sample: parsed.rows.slice(0, 20).map((r) => ({
        date: r.date,
        time_start: r.time_start,
        hour_label: TqcInspection.hourFrom(r.time_start) ?? r.time_start,
        factory: r.factory,
        cell: r.cell,
        model: r.model,
        article: r.article,
        po_number: r.po_number,
        seq: r.seq,
        category: r.category,
        defect_name: r.defect_name,
        defect_code: r.defect_code,
        qty: r.qty,
      })),
      failures: parsed.failures.slice(0, 100),
    }
  }

  static async import(filePath: string, fileName: string, user: User): Promise<TqcImport> {
    const parsed = await this.parseFile(filePath)

    const record = await db.transaction(async (trx) => {
      const imp = await TqcImport.create(
        {
          userId: user.id,
          fileName,
          status: 'completed',
          rowsRead: parsed.rowsRead,
          header: parsed.header,
          mapping: parsed.mapping,
        },
        { client: trx }
      )

      const existingCells = await Cell.query({ client: trx })
      const cellByKey = new Map(existingCells.map((c) => [FactoryName.cellKey(c.name), c]))
      const factoryPreferred = new Map<string, string>()
      for (const c of existingCells) {
        const fk = FactoryName.key(c.factory)
        if (fk && !factoryPreferred.has(fk)) factoryPreferred.set(fk, c.factory)
      }

      const existingModels = await Model.query({ client: trx })
      const modelByName = new Map(existingModels.map((m) => [m.name.trim().toLowerCase(), m]))

      const existingArticles = await Article.query({ client: trx })
      const articleByCode = new Map(existingArticles.map((a) => [a.code.toUpperCase(), a]))

      const existingPos = await PurchaseOrder.query({ client: trx })
      const poByNumber = new Map(existingPos.map((po) => [po.poNumber.toLowerCase(), po]))

      let rowsCreated = 0
      let defectQtyTotal = 0
      let rowsSkippedDup = 0

      for (const row of parsed.rows) {
        const cKey = FactoryName.cellKey(row.cell)
        let cell = cellByKey.get(cKey)
        if (!cell) {
          const fk = FactoryName.key(row.factory)
          const canonicalFactory = factoryPreferred.get(fk) ?? row.factory
          cell = await Cell.create(
            { name: row.cell, factory: canonicalFactory },
            { client: trx }
          )
          cellByKey.set(cKey, cell)
          if (fk && !factoryPreferred.has(fk)) factoryPreferred.set(fk, canonicalFactory)
        }

        let article: Article | null = null
        if (row.article) {
          article = articleByCode.get(row.article) ?? null
          if (!article) {
            article = await Article.create(
              { code: row.article, isActive: true },
              { client: trx }
            )
            articleByCode.set(row.article, article)
          }
        }

        let po = poByNumber.get(row.po_number.toLowerCase())
        if (!po) {
          let model = modelByName.get(row.model.trim().toLowerCase())
          if (!model) {
            model = await Model.create({ name: row.model.trim(), isActive: true }, { client: trx })
            modelByName.set(model.name.toLowerCase(), model)
          }
          po = await PurchaseOrder.create(
            {
              poNumber: row.po_number,
              pwiNo: row.pwi_no,
              modelId: model.id,
              articleId: article?.id ?? null,
              article: row.article,
              destination: row.destination,
            },
            { client: trx }
          )
          poByNumber.set(po.poNumber.toLowerCase(), po)
        }

        const inspQuery = TqcInspection.query({ client: trx })
          .whereRaw('inspected_date = ?', [row.date])
          .where('time_start', row.time_start)
          .where('cell_id', cell.id)
          .where('purchase_order_id', po.id)
          .where('seq', row.seq)
        if (article) {
          inspQuery.where('article_id', article.id)
        } else {
          inspQuery.whereNull('article_id')
        }

        let insp = await inspQuery.first()
        if (!insp) {
          insp = await TqcInspection.create(
            {
              tqcImportId: imp.id,
              inspectedDate: DateTime.fromISO(row.date),
              timeStart: row.time_start,
              cellId: cell.id,
              purchaseOrderId: po.id,
              articleId: article?.id ?? null,
              seq: row.seq,
              category: row.category,
            },
            { client: trx }
          )
          rowsCreated++
        }

        const existingDefect = await TqcDefect.query({ client: trx })
          .where('tqc_inspection_id', insp.id)
          .where('defect_name', row.defect_name)
          .first()

        if (!existingDefect) {
          await TqcDefect.create(
            {
              tqcInspectionId: insp.id,
              defectName: row.defect_name,
              defectCode: row.defect_code,
              qty: row.qty,
              origin: TqcDefect.ORIGIN_IMPORT,
            },
            { client: trx }
          )
          defectQtyTotal += row.qty
        } else if (Number(existingDefect.qty) === row.qty) {
          rowsSkippedDup++
        } else {
          existingDefect.useTransaction(trx)
          existingDefect.qty = Number(existingDefect.qty) + row.qty
          await existingDefect.save()
          defectQtyTotal += row.qty
        }
      }

      const totalSkipped = parsed.rowsSkipped + rowsSkippedDup
      const totalFailed = parsed.failures.length
      const totalImported = Math.max(0, parsed.rowsRead - totalSkipped - totalFailed)

      imp.useTransaction(trx)
      imp.merge({
        rowsImported: totalImported,
        rowsCreated,
        rowsSkipped: totalSkipped,
        rowsFailed: totalFailed,
        defectQty: defectQtyTotal,
        failedRows: parsed.failures.length > 0 ? parsed.failures.slice(0, 100) : null,
        importedAt: DateTime.now(),
      })
      await imp.save()

      return imp
    })

    await ActivityLogService.log({
      logName: 'tqc',
      description: `Impor TQC (${fileName})`,
      event: 'created',
      subjectType: 'App\\Models\\TqcImport',
      subjectId: record.id,
      causerId: user.id,
      properties: {
        file: fileName,
        rows_read: record.rowsRead,
        rows_imported: record.rowsImported,
        rows_failed: record.rowsFailed,
      },
    })

    return record
  }
}
