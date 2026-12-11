import fs from 'node:fs/promises'
import path from 'node:path'
import { parse as parseCsv } from 'csv-parse/sync'
import ExcelJS from 'exceljs'
import { DateTime } from 'luxon'
import Area from '#models/area'
import Article from '#models/article'
import Cell from '#models/cell'
import Model from '#models/model'
import PurchaseOrder from '#models/purchase_order'
import RqcInspection from '#models/rqc_inspection'
import User from '#models/user'
import ArticleCode from '#services/article_code'
import FactoryName from '#services/factory_name'
import RqcInspectionService, {
  RqcValidationError,
  type RqcItemPayload,
} from '#services/rqc_inspection_service'

export class RqcParseException extends Error {
  constructor(message: string) {
    super(message)
    this.name = 'RqcParseException'
  }
}

export interface RqcTemplateReference {
  cells?: string[]
  models?: string[]
  areas?: string[]
  rovings?: string[]
  processes?: string[]
  defects?: string[]
}

interface TemplateColumnDef {
  key: string
  label: string
  required: boolean
  width: number
  numFmt?: string
}

const TEMPLATE_COLUMNS: TemplateColumnDef[] = [
  { key: 'inspected_date', label: 'Tanggal *', required: true, width: 14, numFmt: 'yyyy-mm-dd' },
  { key: 'checking_time', label: 'Waktu *', required: true, width: 13 },
  { key: 'cell', label: 'Cell *', required: true, width: 13 },
  { key: 'model', label: 'Model *', required: true, width: 24 },
  { key: 'area', label: 'Area *', required: true, width: 15 },
  { key: 'po_number', label: 'PO *', required: true, width: 18, numFmt: '@' },
  { key: 'article', label: 'Article', required: false, width: 16, numFmt: '@' },
  { key: 'roving', label: 'Roving (NIK/Nama) *', required: true, width: 22, numFmt: '@' },
  { key: 'note', label: 'Catatan', required: false, width: 22 },
  { key: 'process', label: 'Proses *', required: true, width: 38 },
  { key: 'defect', label: 'Defect', required: false, width: 24 },
  { key: 'qty_defect', label: 'Qty Defect *', required: true, width: 13, numFmt: '0' },
  { key: 'root_cause', label: 'Root Cause', required: false, width: 26 },
  { key: 'action_plan', label: 'Action Plan', required: false, width: 30 },
  { key: 'stop_line_duration', label: 'Stop Line', required: false, width: 14 },
  { key: 'corrective', label: 'Corrective', required: false, width: 28 },
]

const TEMPLATE_HEADER = TEMPLATE_COLUMNS.map((col) => col.label)

const HEADER_ALIASES: Record<string, string[]> = {
  inspected_date: ['tanggal', 'date', 'inspected_date', 'tgl'],
  checking_time: ['waktu', 'checking_time', 'checking time', 'sesi'],
  cell: ['cell', 'line'],
  model: ['model'],
  area: ['area'],
  po_number: ['po', 'po_number', 'po number', 'no po'],
  article: ['article', 'artikel'],
  roving: ['roving (nik/nama)', 'roving', 'nik', 'inspector'],
  note: ['catatan', 'note', 'notes'],
  process: ['proses', 'process'],
  defect: ['defect', 'defect_name', 'defect name'],
  qty_defect: ['qty defect', 'qty_defect', 'qty'],
  root_cause: ['root cause', 'root_cause'],
  action_plan: ['action plan', 'action_plan'],
  stop_line_duration: ['stop line', 'stop_line', 'stop_line_duration'],
  corrective: ['corrective', 'tindakan korektif'],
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

function parseDateValue(raw: unknown): string | null {
  if (raw instanceof Date && !Number.isNaN(raw.getTime())) {
    return DateTime.fromJSDate(raw).toISODate()
  }
  const s = String(raw ?? '').trim()
  if (!s) return null

  // Format 8 digit YYYYMMDD (mis. 20261209)
  if (/^\d{8}$/.test(s)) {
    const dt = DateTime.fromObject({
      year: Number(s.slice(0, 4)),
      month: Number(s.slice(4, 6)),
      day: Number(s.slice(6, 8)),
    })
    return dt.isValid ? dt.toISODate() : null
  }
  // ISO yyyy-MM-dd
  if (/^\d{4}-\d{2}-\d{2}/.test(s)) {
    const dt = DateTime.fromISO(s.slice(0, 10))
    return dt.isValid ? dt.toISODate() : null
  }
  // dd/MM/yyyy or dd-MM-yyyy
  const dmy = s.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/)
  if (dmy) {
    const dt = DateTime.fromObject({
      day: Number(dmy[1]),
      month: Number(dmy[2]),
      year: Number(dmy[3]),
    })
    return dt.isValid ? dt.toISODate() : null
  }
  // dd Bulan yyyy
  const idMatch = s.match(/^(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})$/)
  if (idMatch) {
    const m = ID_MONTHS[idMatch[2].toLowerCase()]
    if (m) {
      const dt = DateTime.fromObject({
        day: Number(idMatch[1]),
        month: m,
        year: Number(idMatch[3]),
      })
      return dt.isValid ? dt.toISODate() : null
    }
  }
  return null
}

function normalizeCheckingTime(raw: string): 'MORNING' | 'AFTERNOON' | null {
  const s = raw.trim().toLowerCase()
  if (s === 'pagi' || s === 'am' || s === 'morning' || s === '1') return 'MORNING'
  if (s === 'siang' || s === 'sore' || s === 'pm' || s === 'afternoon' || s === '2') {
    return 'AFTERNOON'
  }
  return null
}

async function readSpreadsheetRows(filePath: string): Promise<string[][]> {
  const ext = path.extname(filePath).toLowerCase()
  if (ext === '.xlsx') {
    const wb = new ExcelJS.Workbook()
    await wb.xlsx.readFile(filePath)
    const sheet = wb.worksheets[0]
    if (!sheet) throw new RqcParseException('Sheet tidak ditemukan di file XLSX.')
    const rows: string[][] = []
    sheet.eachRow({ includeEmpty: false }, (row) => {
      const vals: string[] = []
      const len = Math.max(row.cellCount, TEMPLATE_HEADER.length)
      for (let i = 1; i <= len; i++) {
        const cellVal = row.getCell(i).value
        if (cellVal instanceof Date) {
          vals.push(DateTime.fromJSDate(cellVal).toISODate() ?? '')
        } else if (cellVal && typeof cellVal === 'object' && 'text' in cellVal) {
          vals.push(String((cellVal as { text: unknown }).text ?? '').trim())
        } else {
          vals.push(String(cellVal ?? '').trim())
        }
      }
      if (vals.some((v) => v !== '')) rows.push(vals)
    })
    return rows
  }

  // CSV / fallback
  const content = (await fs.readFile(filePath, 'utf8')).replace(/^\uFEFF/, '')
  const records = parseCsv(content, {
    skip_empty_lines: true,
    relax_column_count: true,
    trim: true,
  }) as string[][]
  return records
}

function mapColumns(header: string[]): Record<string, number> {
  const mapping: Record<string, number> = {}
  const normalized = header.map((h) => h.replace(/\*+/g, '').trim().toLowerCase())

  for (const [field, aliases] of Object.entries(HEADER_ALIASES)) {
    const idx = normalized.findIndex((h) => aliases.includes(h))
    if (idx !== -1) {
      mapping[field] = idx
    }
  }

  // Fallback urutan 16 kolom template jika header tidak cocok
  const defaultOrder = Object.keys(HEADER_ALIASES)
  if (Object.keys(mapping).length < 6 && header.length >= 11) {
    defaultOrder.forEach((field, idx) => {
      if (mapping[field] === undefined && idx < header.length) {
        mapping[field] = idx
      }
    })
  }
  return mapping
}

export default class RqcImportService {
  static async buildTemplateBuffer(
    exampleRows: string[][] | null,
    reference?: RqcTemplateReference
  ): Promise<Buffer> {
    const wb = new ExcelJS.Workbook()
    const sheet = wb.addWorksheet('Data RQC')
    sheet.views = [{ state: 'frozen', ySplit: 1 }]

    sheet.addRow(TEMPLATE_HEADER)
    const hr = sheet.getRow(1)
    hr.height = 26
    TEMPLATE_COLUMNS.forEach((colDef, index) => {
      const cell = hr.getCell(index + 1)
      cell.font = { bold: true, color: { argb: 'FFFFFFFF' }, size: 10 }
      cell.fill = {
        type: 'pattern',
        pattern: 'solid',
        fgColor: { argb: colDef.required ? 'FF0057B8' : 'FF475569' },
      }
      cell.alignment = { vertical: 'middle', horizontal: 'left', wrapText: true }
      cell.border = {
        bottom: { style: 'thin', color: { argb: 'FFCBD5E1' } },
      }
    })

    const today = DateTime.now().toISODate()!
    const rowsToWrite =
      exampleRows && exampleRows.length > 0
        ? exampleRows
        : [
            [
              today,
              'Morning',
              'F1-01',
              'MODEL-CONTOH',
              'Cutting',
              'PO-CONTOH-001',
              'ART-001',
              'ROV001',
              'Contoh catatan sesi',
              'Cutting Upper',
              'Ragged Edge',
              '1',
              'Pisau potong tumpul',
              'Ganti mata pisau potong',
              '5 menit',
              'Cek ketajaman pisau tiap awal shift',
            ],
            [
              '',
              '',
              '',
              '',
              'Cutting',
              '',
              '',
              '',
              '',
              'Skiving',
              '',
              '0',
              '',
              '',
              '',
              '',
            ],
          ]

    for (const r of rowsToWrite) {
      const added = sheet.addRow(r)
      added.height = 20
      added.eachCell({ includeEmpty: true }, (cell, colNumber) => {
        if (colNumber > TEMPLATE_COLUMNS.length) return
        cell.alignment = { vertical: 'middle', horizontal: colNumber === 12 ? 'center' : 'left' }
        cell.border = {
          bottom: { style: 'hair', color: { argb: 'FFE2E8F0' } },
        }
      })
    }

    TEMPLATE_COLUMNS.forEach((colDef, index) => {
      const col = sheet.getColumn(index + 1)
      col.width = colDef.width
      if (colDef.numFmt) {
        col.numFmt = colDef.numFmt
      }
    })

    // Sheet Referensi untuk dropdown Data Validation
    const refSheet = wb.addWorksheet('Referensi')
    const refHeaders = ['Waktu', 'Cell', 'Model', 'Area', 'Roving', 'Proses', 'Defect']
    refSheet.addRow(refHeaders)
    const refHr = refSheet.getRow(1)
    refHr.font = { bold: true, color: { argb: 'FFFFFFFF' } }
    refHr.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF334155' } }

    const waktuList = ['Morning', 'Afternoon']
    const cellsList = [...new Set((reference?.cells ?? []).filter(Boolean))]
    const modelsList = [...new Set((reference?.models ?? []).filter(Boolean))]
    const areasList = [...new Set((reference?.areas ?? []).filter(Boolean))]
    const rovingsList = [...new Set((reference?.rovings ?? []).filter(Boolean))]
    const processesList = [...new Set((reference?.processes ?? []).filter(Boolean))]
    const defectsList = [...new Set((reference?.defects ?? []).filter(Boolean))]

    const refLists = [
      waktuList,
      cellsList,
      modelsList,
      areasList,
      rovingsList,
      processesList,
      defectsList,
    ]
    const maxRefLen = Math.max(...refLists.map((l) => l.length), 0)
    for (let i = 0; i < maxRefLen; i++) {
      refSheet.addRow(refLists.map((list) => list[i] ?? ''))
    }
    refSheet.columns = [
      { width: 14 },
      { width: 16 },
      { width: 26 },
      { width: 18 },
      { width: 22 },
      { width: 38 },
      { width: 26 },
    ]

    const validationCols: Array<{ targetCol: number; refColLetter: string; count: number }> = [
      { targetCol: 2, refColLetter: 'A', count: waktuList.length },
      { targetCol: 3, refColLetter: 'B', count: cellsList.length },
      { targetCol: 4, refColLetter: 'C', count: modelsList.length },
      { targetCol: 5, refColLetter: 'D', count: areasList.length },
      { targetCol: 8, refColLetter: 'E', count: rovingsList.length },
      { targetCol: 10, refColLetter: 'F', count: processesList.length },
      { targetCol: 11, refColLetter: 'G', count: defectsList.length },
    ]

    const maxValidationRow = Math.max(300, rowsToWrite.length + 100)
    for (const v of validationCols) {
      if (v.count <= 0) continue
      const formula = `Referensi!$${v.refColLetter}$2:$${v.refColLetter}$${v.count + 1}`
      for (let r = 2; r <= maxValidationRow; r++) {
        sheet.getCell(r, v.targetCol).dataValidation = {
          type: 'list',
          allowBlank: true,
          formulae: [formula],
          showErrorMessage: false,
          errorStyle: 'warning',
        }
      }
    }

    const guide = wb.addWorksheet('Petunjuk')
    guide.addRow(['Kolom', 'Keterangan'])
    const guideHr = guide.getRow(1)
    guideHr.font = { bold: true, color: { argb: 'FFFFFFFF' } }
    guideHr.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF0057B8' } }
    guide.addRow([
      'Tips Pengisian Cepat (Fill-Down)',
      'Untuk baris proses ke-2 dst. dalam 1 sesi yang sama, kolom Tanggal, Waktu, Cell, Model, PO, Article, dan Roving boleh dikosongkan — sistem otomatis mewarisi dari baris di atasnya.',
    ])
    guide.addRow([
      'Dropdown Referensi',
      'Kolom Waktu, Cell, Model, Area, Roving, Proses, dan Defect sudah dilengkapi dropdown dari sheet Referensi untuk menghindari typo.',
    ])
    guide.addRow(['Tanggal *', 'Wajib. Format YYYY-MM-DD (mis. 2026-12-11) atau DD/MM/YYYY.'])
    guide.addRow(['Waktu *', 'Wajib. Pilih Morning / Pagi atau Afternoon / Sore.'])
    guide.addRow(['Cell *', 'Wajib. Nama cell sesuai master (mis. F3-12).'])
    guide.addRow(['Model *', 'Wajib. Nama model aktif sesuai master setup CTQ.'])
    guide.addRow(['Area *', 'Wajib. Nama area aktif milik model (mis. SEWING, ASSEMBLY).'])
    guide.addRow(['PO *', 'Wajib. Nomor PO alfanumerik; PO baru otomatis dibuat saat impor.'])
    guide.addRow(['Article', 'Opsional. Kode artikel (mis. ART-001).'])
    guide.addRow([
      'Roving (NIK/Nama) *',
      'Wajib. NIK atau nama lengkap roving aktif yang sudah ditugaskan pada model.',
    ])
    guide.addRow(['Catatan', 'Opsional. Catatan umum sesi inspeksi (cukup di baris pertama sesi).'])
    guide.addRow(['Proses *', 'Wajib. Nama proses aktif pada area & model tersebut.'])
    guide.addRow(['Defect', 'Wajib jika Qty Defect > 0. Harus sesuai defect pada proses tersebut.'])
    guide.addRow(['Qty Defect *', 'Wajib. Angka >= 0 (isi 0 jika proses bersih tanpa defect).'])
    guide.addRow(['Action Plan', 'Wajib jika Qty Defect > 0. Rencana aksi perbaikan.'])
    guide.addRow([
      'Root Cause / Stop Line / Corrective',
      'Opsional. Akar masalah, durasi stop line, dan tindakan korektif.',
    ])
    guide.columns = [{ width: 34 }, { width: 80 }]

    const buf = await wb.xlsx.writeBuffer()
    return Buffer.from(buf)
  }

  private static async analyze(filePath: string) {
    const rows = await readSpreadsheetRows(filePath)
    if (rows.length < 2) {
      throw new RqcParseException('File tidak memiliki baris data (minimal header + 1 baris).')
    }

    const header = rows[0]
    const mapping = mapColumns(header)
    const dataRows = rows.slice(1)

    const [cells, models, areas, rovings, existingPos] = await Promise.all([
      Cell.query(),
      Model.query().where('is_active', true).preload('processes', (p) => p.where('is_active', true).preload('defects')),
      Area.query(),
      User.query().where('role', 'roving').where('is_active', true).preload('assignedModels', (m) => m.select('id')),
      PurchaseOrder.query(),
    ])

    const cellByKey = new Map(cells.map((c) => [FactoryName.cellKey(c.name), c]))
    const modelByName = new Map(models.map((m) => [m.name.trim().toLowerCase(), m]))
    const areaByName = new Map(areas.map((a) => [a.name.trim().toLowerCase(), a]))
    const rovingByKey = new Map<string, User>()
    for (const r of rovings) {
      if (r.nik) rovingByKey.set(r.nik.trim().toLowerCase(), r)
      rovingByKey.set(r.name.trim().toLowerCase(), r)
    }
    const poByNumber = new Map(existingPos.map((po) => [po.poNumber.trim().toLowerCase(), po]))

    const get = (row: string[], field: string) => {
      const idx = mapping[field]
      return idx !== undefined ? String(row[idx] ?? '').trim() : ''
    }

    const failures: Array<{ row: number; reason: string }> = []
    const warnings: Array<{ row: number; reason: string }> = []
    let rowsFailed = 0

    interface GroupedSession {
      user_id: number
      roving_name: string
      inspected_date: string
      checking_time: 'MORNING' | 'AFTERNOON'
      cell_id: number
      cell_name: string
      model_id: number
      model_name: string
      po_number: string
      po_is_new: boolean
      article: string | null
      note: string | null
      area_ids: Set<number>
      area_names: Set<string>
      itemsMap: Map<number, RqcItemPayload>
      row_numbers: number[]
      defect_qty: number
      defect_badges: string[]
    }

    const grouped = new Map<string, GroupedSession>()

    // Auto fill-down untuk kolom header sesi yang dikosongkan pada baris lanjutan
    let lastDate = ''
    let lastTime = ''
    let lastCell = ''
    let lastModel = ''
    let lastArea = ''
    let lastPo = ''
    let lastArticle = ''
    let lastRoving = ''

    for (let i = 0; i < dataRows.length; i++) {
      const rowNum = i + 2
      const row = dataRows[i]

      const rawDate = get(row, 'inspected_date')
      const rawTime = get(row, 'checking_time')
      const rawCell = get(row, 'cell')
      const rawModel = get(row, 'model')
      const rawArea = get(row, 'area')
      const rawPo = get(row, 'po_number')
      const rawArticle = get(row, 'article')
      const rawRoving = get(row, 'roving')

      const effDate = rawDate || lastDate
      const effTime = rawTime || lastTime
      const effCell = rawCell || lastCell
      const effModel = rawModel || lastModel
      const effArea = rawArea || lastArea
      const isNewPo = rawPo !== '' && rawPo !== lastPo
      const effPo = rawPo || lastPo
      const effArticle = isNewPo ? rawArticle : rawArticle || lastArticle
      const effRoving = rawRoving || lastRoving

      if (rawDate) lastDate = rawDate
      if (rawTime) lastTime = rawTime
      if (rawCell) lastCell = rawCell
      if (rawModel) lastModel = rawModel
      if (rawArea) lastArea = rawArea
      if (rawPo) lastPo = rawPo
      if (isNewPo) {
        lastArticle = rawArticle
      } else if (rawArticle) {
        lastArticle = rawArticle
      }
      if (rawRoving) lastRoving = rawRoving

      const dateStr = parseDateValue(effDate)
      const checkingTime = normalizeCheckingTime(effTime)
      const cell = cellByKey.get(FactoryName.cellKey(effCell))
      const model = modelByName.get(effModel.toLowerCase())
      const area = areaByName.get(effArea.toLowerCase())
      const roving = rovingByKey.get(effRoving.toLowerCase())
      const poNumber = effPo
      const procName = get(row, 'process')

      if (!dateStr) {
        failures.push({ row: rowNum, reason: 'Tanggal tidak valid.' })
        rowsFailed++
        continue
      }
      if (!checkingTime) {
        failures.push({ row: rowNum, reason: 'Waktu pengecekan harus Morning atau Afternoon.' })
        rowsFailed++
        continue
      }
      if (!cell) {
        failures.push({ row: rowNum, reason: `Cell "${effCell}" tidak ditemukan.` })
        rowsFailed++
        continue
      }
      if (!model) {
        failures.push({ row: rowNum, reason: `Model aktif "${effModel}" tidak ditemukan.` })
        rowsFailed++
        continue
      }
      if (!area) {
        failures.push({ row: rowNum, reason: `Area "${effArea}" tidak ditemukan.` })
        rowsFailed++
        continue
      }
      if (!roving) {
        failures.push({ row: rowNum, reason: `Roving "${effRoving}" tidak ditemukan / nonaktif.` })
        rowsFailed++
        continue
      }
      if (!poNumber) {
        failures.push({ row: rowNum, reason: 'Nomor PO kosong.' })
        rowsFailed++
        continue
      }

      const assignedIds = new Set(roving.assignedModels.map((m) => Number(m.id)))
      if (!assignedIds.has(Number(model.id))) {
        failures.push({
          row: rowNum,
          reason: `Model ${model.name} belum ditugaskan ke roving ${roving.name}.`,
        })
        rowsFailed++
        continue
      }

      const proc = model.processes.find(
        (p) =>
          Number(p.areaId) === Number(area.id) &&
          p.name.trim().toLowerCase() === procName.toLowerCase()
      )
      if (!proc) {
        failures.push({
          row: rowNum,
          reason: `Proses "${procName}" tidak ditemukan di area ${area.name} model ${model.name}.`,
        })
        rowsFailed++
        continue
      }

      const qtyDefect = Math.max(0, Number.parseInt(get(row, 'qty_defect') || '0', 10) || 0)
      const defectName = get(row, 'defect')
      let matchedDefectId: number | null = null
      if (qtyDefect > 0) {
        const defect = proc.defects.find(
          (d) => d.name.trim().toLowerCase() === defectName.toLowerCase()
        )
        if (!defect) {
          failures.push({
            row: rowNum,
            reason: `Defect "${defectName}" tidak terdaftar pada proses ${proc.name}.`,
          })
          rowsFailed++
          continue
        }
        if (!get(row, 'action_plan')) {
          failures.push({
            row: rowNum,
            reason: `Action Plan wajib diisi saat Qty Defect > 0 (${defect.name}).`,
          })
          rowsFailed++
          continue
        }
        matchedDefectId = Number(defect.id)
      }

      const slotKey = `${roving.id}|${dateStr}|${checkingTime}|${cell.id}`
      let session = grouped.get(slotKey)
      if (!session) {
        const existingPo = poByNumber.get(poNumber.toLowerCase())
        session = {
          user_id: Number(roving.id),
          roving_name: roving.name,
          inspected_date: dateStr,
          checking_time: checkingTime,
          cell_id: Number(cell.id),
          cell_name: cell.name,
          model_id: Number(model.id),
          model_name: model.name,
          po_number: poNumber,
          po_is_new: !existingPo,
          article: ArticleCode.normalize(effArticle),
          note: get(row, 'note') || null,
          area_ids: new Set<number>(),
          area_names: new Set<string>(),
          itemsMap: new Map<number, RqcItemPayload>(),
          row_numbers: [],
          defect_qty: 0,
          defect_badges: [],
        }
        grouped.set(slotKey, session)
      }

      session.area_ids.add(Number(area.id))
      session.area_names.add(area.name)
      session.row_numbers.push(rowNum)

      let itemEntry = session.itemsMap.get(Number(proc.id))
      if (!itemEntry) {
        itemEntry = { model_process_id: Number(proc.id), defects: [] }
        session.itemsMap.set(Number(proc.id), itemEntry)
      }

      if (matchedDefectId && qtyDefect > 0) {
        itemEntry.defects!.push({
          process_defect_id: matchedDefectId,
          qty: qtyDefect,
          root_cause: get(row, 'root_cause') || null,
          action_plan: get(row, 'action_plan') || null,
          stop_line_duration: get(row, 'stop_line_duration') || null,
          corrective: get(row, 'corrective') || null,
        })
        session.defect_qty += qtyDefect
        session.defect_badges.push(`${defectName} (${qtyDefect})`)
      }
    }

    const readySessions: Array<{
      user_id: number
      roving_name: string
      inspected_date: string
      checking_time: 'MORNING' | 'AFTERNOON'
      cell_id: number
      cell_name: string
      model_id: number
      model_name: string
      po_number: string
      po_is_new: boolean
      article: string | null
      note: string | null
      area_ids: number[]
      area_names: string[]
      items: RqcItemPayload[]
      row_numbers: number[]
      process_count: number
      defect_qty: number
      defect_badges: string[]
    }> = []
    const skippedSessions: typeof readySessions = []

    let rowsReady = 0
    let rowsSkipped = 0
    let processesCount = 0
    let totalDefectQty = 0
    const newPosSet = new Set<string>()

    for (const s of grouped.values()) {
      const exists = await RqcInspection.query()
        .where('user_id', s.user_id)
        .whereRaw('inspected_date = ?', [s.inspected_date])
        .where('checking_time', s.checking_time)
        .where('cell_id', s.cell_id)
        .first()

      const finalized = {
        ...s,
        area_ids: [...s.area_ids],
        area_names: [...s.area_names],
        items: [...s.itemsMap.values()],
        process_count: s.itemsMap.size,
      }

      if (exists) {
        skippedSessions.push(finalized)
        rowsSkipped += s.row_numbers.length
      } else {
        readySessions.push(finalized)
        rowsReady += s.row_numbers.length
        processesCount += s.itemsMap.size
        totalDefectQty += s.defect_qty
        if (s.po_is_new) newPosSet.add(s.po_number)
      }
    }

    return {
      header,
      mapping,
      rows_read: dataRows.length,
      rows_ready: rowsReady,
      rows_skipped: rowsSkipped,
      rows_failed: rowsFailed,
      sessions: readySessions,
      skipped_sessions: skippedSessions,
      sessions_failed: 0,
      processes_count: processesCount,
      defect_qty: totalDefectQty,
      new_pos: [...newPosSet],
      warnings,
      failures,
    }
  }

  static async preview(filePath: string) {
    const analysis = await this.analyze(filePath)
    const dates = [...analysis.sessions, ...analysis.skipped_sessions]
      .map((s) => s.inspected_date)
      .filter(Boolean)
      .sort()
    const timeLabels = RqcInspectionService.checkingTimeOptions()

    return {
      header: analysis.header,
      mapping: analysis.mapping,
      rows_read: analysis.rows_read,
      rows_ready: analysis.rows_ready,
      rows_skipped: analysis.rows_skipped,
      rows_failed: analysis.rows_failed,
      sessions_ready: analysis.sessions.length,
      sessions_skipped: analysis.skipped_sessions.length,
      sessions_failed: analysis.sessions_failed,
      processes: analysis.processes_count,
      defect_qty: analysis.defect_qty,
      new_pos: analysis.new_pos,
      dates: dates.length > 0 ? { from: dates[0], to: dates[dates.length - 1] } : null,
      sample: analysis.sessions.slice(0, 20).map((s) => ({
        inspected_date: s.inspected_date,
        checking_time_label: timeLabels[s.checking_time] ?? s.checking_time,
        cell: s.cell_name,
        model: s.model_name,
        areas: s.area_names,
        po_number: s.po_number,
        po_is_new: s.po_is_new,
        roving: s.roving_name,
        process_count: s.process_count,
        defect_qty: s.defect_qty,
        defects: s.defect_badges,
      })),
      warnings: analysis.warnings.slice(0, 50),
      failures: analysis.failures.slice(0, 100),
    }
  }

  static async import(filePath: string, fileName: string, actor: User) {
    const analysis = await this.analyze(filePath)

    let sessionsCreated = 0
    let sessionsSkipped = analysis.skipped_sessions.length
    let sessionsFailed = analysis.sessions_failed
    let rowsImported = 0
    let rowsSkipped = analysis.rows_skipped
    let rowsFailed = analysis.rows_failed
    let defectQty = 0
    let posCreated = 0
    const warnings = [...analysis.warnings]
    const failures = [...analysis.failures]

    for (const s of analysis.sessions) {
      const exists = await RqcInspection.query()
        .where('user_id', s.user_id)
        .whereRaw('inspected_date = ?', [s.inspected_date])
        .where('checking_time', s.checking_time)
        .where('cell_id', s.cell_id)
        .first()

      if (exists) {
        sessionsSkipped++
        rowsSkipped += s.row_numbers.length
        continue
      }

      try {
        let po = await PurchaseOrder.query().where('po_number', s.po_number).first()
        let createdPo = false
        if (!po) {
          let articleId: number | null = null
          if (s.article) {
            const art = await Article.firstOrCreate(
              { code: s.article },
              { code: s.article, isActive: true }
            )
            articleId = art.id
          }
          po = await PurchaseOrder.create({
            poNumber: s.po_number,
            modelId: s.model_id,
            articleId,
            article: s.article,
            qtyOrder: null,
          })
          createdPo = true
        }

        const inspection = await RqcInspectionService.create(
          {
            user_id: s.user_id,
            inspected_date: s.inspected_date,
            checking_time: s.checking_time,
            cell_id: s.cell_id,
            model_id: s.model_id,
            purchase_order_id: po.id,
            area_ids: s.area_ids,
            note: s.note,
            items: s.items,
          },
          actor
        )

        sessionsCreated++
        rowsImported += s.row_numbers.length
        defectQty += s.defect_qty
        if (createdPo) posCreated++

        const overflow = await RqcInspectionService.overflowWarning(inspection)
        if (overflow) {
          warnings.push({ row: s.row_numbers[0], reason: overflow })
        }
      } catch (err) {
        sessionsFailed++
        rowsFailed += s.row_numbers.length
        const msg =
          err instanceof RqcValidationError
            ? Object.values(err.messages)[0] ?? err.message
            : (err as Error).message
        failures.push({ row: s.row_numbers[0], reason: msg })
      }
    }

    return {
      file_name: fileName,
      rows_read: analysis.rows_read,
      rows_imported: rowsImported,
      rows_skipped: rowsSkipped,
      rows_failed: rowsFailed,
      sessions_created: sessionsCreated,
      sessions_skipped: sessionsSkipped,
      sessions_failed: sessionsFailed,
      pos_created: posCreated,
      defect_qty: defectQty,
      warnings: warnings.slice(0, 50),
      failures: failures.slice(0, 100),
    }
  }
}
