import ExcelJS from 'exceljs'
import RqcInspection from '#models/rqc_inspection'
import RqcInspectionService from '#services/rqc_inspection_service'

const HEADER = [
  'Tanggal',
  'Waktu',
  'Cell',
  'Model',
  'Area',
  'PO',
  'Article',
  'Qty Order',
  'Roving',
  'Diinput Oleh',
  'Total Defect Sesi',
  'Sampel Sesi',
  'Defect Rate (%)',
  'Pass Rate (%)',
  'Catatan',
  'Proses',
  'Tipe CTQ',
  'Qty Check',
  'Qty Defect Proses',
  'Defect',
  'Qty Defect',
  'Root Cause',
  'Action Plan',
  'Stop Line',
  'Corrective',
  'Foto Defect',
  'Foto Action Plan',
]

export default class RqcExportBuilder {
  static async buildBuffer(inspections: RqcInspection[]): Promise<Buffer> {
    const workbook = new ExcelJS.Workbook()
    const sheet = workbook.addWorksheet('Data RQC')

    sheet.addRow(HEADER)
    const headerRow = sheet.getRow(1)
    headerRow.font = { bold: true, color: { argb: 'FFFFFFFF' } }
    headerRow.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1F2937' } }
    headerRow.alignment = { vertical: 'middle' }
    headerRow.height = 24

    const timeLabels = RqcInspectionService.checkingTimeOptions()

    for (const insp of inspections) {
      const { sampleSize, totalDefect, defectRate, passRate } = RqcInspectionService.computeMetrics(
        insp.items
      )
      const base = [
        insp.inspectedDate.toISODate() ?? '',
        timeLabels[insp.checkingTime] ?? insp.checkingTime,
        insp.cell?.name ?? '',
        insp.model?.name ?? '',
        insp.areas.map((a) => a.name).join(', '),
        insp.purchaseOrder?.poNumber ?? '',
        insp.purchaseOrder?.article ?? '',
        insp.purchaseOrder?.qtyOrder ?? null,
        insp.user?.name ?? '',
        insp.creator?.name ?? '',
        totalDefect,
        sampleSize,
        Number((defectRate * 100).toFixed(2)),
        Number((passRate * 100).toFixed(2)),
        insp.note ?? '',
      ]

      for (const item of insp.items) {
        const itemCols = [
          item.modelProcess?.name ?? '',
          item.ctqType?.name ?? '',
          Number(item.qtyCheck),
          Number(item.qtyDefect),
        ]

        if (!item.defects || item.defects.length === 0) {
          sheet.addRow([...base, ...itemCols, '', null, '', '', '', '', '', ''])
          continue
        }

        for (const d of item.defects) {
          sheet.addRow([
            ...base,
            ...itemCols,
            d.processDefect?.name ?? '',
            Number(d.qty),
            d.rootCause ?? '',
            d.actionPlan ?? '',
            d.stopLineDuration ?? '',
            d.corrective ?? '',
            d.photo ?? '',
            d.photoActionPlan ?? '',
          ])
        }
      }
    }

    sheet.views = [{ state: 'frozen', ySplit: 1 }]
    sheet.autoFilter = { from: 'A1', to: `AA1` }
    sheet.columns.forEach((col) => {
      col.width = 16
    })

    const arrayBuf = await workbook.xlsx.writeBuffer()
    return Buffer.from(arrayBuf)
  }
}
