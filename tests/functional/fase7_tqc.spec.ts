import fs from 'node:fs/promises'
import os from 'node:os'
import path from 'node:path'
import { test } from '@japa/runner'
import db from '@adonisjs/lucid/services/db'
import Article from '#models/article'
import Model from '#models/model'
import PurchaseOrder from '#models/purchase_order'
import TqcDailyCheck from '#models/tqc_daily_check'
import TqcDefect from '#models/tqc_defect'
import TqcInspection from '#models/tqc_inspection'
import User from '#models/user'
import TqcCalendarSyncService from '#services/tqc_calendar_sync_service'
import TqcImportService from '#services/tqc_import_service'

test.group('Fase 7 TQC Import, Calendar Sync & Domain Rules', (group) => {
  group.each.setup(async () => {
    await db.beginGlobalTransaction()
    return () => db.rollbackGlobalTransaction()
  })

  test('TqcInspection.hourFrom converts ERP time codes cleanly', ({ assert }) => {
    assert.equal(TqcInspection.hourFrom('A007'), '07:00')
    assert.equal(TqcInspection.hourFrom('A008'), '08:00')
    assert.equal(TqcInspection.hourFrom('08:30:00'), '08:30')
    assert.isNull(TqcInspection.hourFrom(''))
  })

  test('TqcImportService preview/import is idempotent and TqcCalendarSyncService protects manual rows', async ({
    assert,
  }) => {
    const admin = await User.create({
      nik: 'ADM-TQC-1',
      name: 'Admin TQC',
      email: 'adm-tqc@example.com',
      password: 'x',
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const buffer = await TqcImportService.buildTemplateBuffer(['Factory 1'], ['F1-13'])
    const tmpFile = path.join(os.tmpdir(), `tqc-test-${Date.now()}.xlsx`)
    await fs.writeFile(tmpFile, buffer)

    try {
      // 1. Preview tanpa menulis ke DB
      const preview = await TqcImportService.preview(tmpFile)
      assert.equal(preview.rows_read, 3)
      assert.equal(preview.rows_valid, 3)
      assert.equal(preview.defect_qty, 4)
      assert.equal(preview.rows_failed, 0)
      assert.equal(await TqcInspection.query().count('* as total').first().then((r) => Number(r?.$extras.total ?? 0)), 0)

      // 2. Import pertama: buat TqcImport, 3 TqcInspection, 3 TqcDefect, PO alfanumerik utuh, dan 0 kalender
      const imp1 = await TqcImportService.import(tmpFile, 'template.xlsx', admin)
      assert.equal(Number(imp1.rowsImported), 3)
      assert.equal(Number(imp1.rowsCreated), 3)
      assert.equal(Number(imp1.defectQty), 4)

      const po = await PurchaseOrder.findByOrFail('poNumber', 'MTF-0046039874')
      assert.equal(po.poNumber, 'MTF-0046039874')

      const calCountBefore = await TqcDailyCheck.query()
      assert.lengthOf(calCountBefore, 0)

      // 3. Import ulang file yang sama: duplikat persis di-skip
      const imp2 = await TqcImportService.import(tmpFile, 'template-dup.xlsx', admin)
      assert.equal(Number(imp2.rowsCreated), 0)
      assert.equal(Number(imp2.rowsSkipped), 3)
      assert.equal(Number(imp2.defectQty), 0)

      // 4. Sync sebelum artikel dipetakan -> skipped_unmapped = true
      const unmappedSync = await TqcCalendarSyncService.sync()
      assert.isTrue(unmappedSync.skipped_unmapped)
      assert.equal(unmappedSync.created, 0)

      // 5. Petakan artikel B75806 ke model SAMBA OG lalu sync -> buat baris kalender origin='file'
      const article = await Article.findByOrFail('code', 'B75806')
      const model = await Model.findByOrFail('name', 'SAMBA OG')
      await article.related('models').sync([model.id])

      const mappedSync = await TqcCalendarSyncService.sync()
      assert.isFalse(mappedSync.skipped_unmapped)
      assert.equal(mappedSync.created, 1)

      const calRow = await TqcDailyCheck.query().firstOrFail()
      assert.equal(Number(calRow.qtyCheck), 960)
      assert.equal(calRow.origin, TqcDailyCheck.ORIGIN_FILE)

      // 6. Tandai sebagai manual, pastikan sync ulang tidak menimpa baris manual
      calRow.merge({ targetPerHour: 100, hours: 10, qtyCheck: 1000, origin: TqcDailyCheck.ORIGIN_MANUAL })
      await calRow.save()

      const resync = await TqcCalendarSyncService.sync()
      assert.equal(resync.skipped_manual, 1)
      await calRow.refresh()
      assert.equal(Number(calRow.qtyCheck), 1000)

      // 7. Hapus TqcImport + cleanupOrphanedFileChecks -> manual tetap terjaga; jika diubah ke file lalu dihapus -> bersih
      await imp1.delete()
      await imp2.delete()
      await TqcCalendarSyncService.cleanupOrphanedFileChecks()
      assert.isNotNull(await TqcDailyCheck.find(calRow.id))

      calRow.origin = TqcDailyCheck.ORIGIN_FILE
      await calRow.save()
      const cleaned = await TqcCalendarSyncService.cleanupOrphanedFileChecks()
      assert.equal(cleaned, 1)
      assert.isNull(await TqcDailyCheck.find(calRow.id))
      assert.equal((await TqcDefect.query()).length, 0)
    } finally {
      await fs.unlink(tmpFile).catch(() => {})
    }
  })

  test('TQC preview & import accept 8-digit ERP YYYYMMDD dates and return inspections/rows_imported counts', async ({
    assert,
  }) => {
    const admin = await User.create({
      nik: 'ADM-TQC-YMD',
      name: 'Admin TQC YMD',
      email: 'adm-tqc-ymd@example.com',
      password: 'x',
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const tmpCsv = path.join(os.tmpdir(), `tqc-ymd-${Date.now()}.csv`)
    await fs.writeFile(
      tmpCsv,
      [
        'Date,Time,Building,Cell,Model,Article,PO,Seq,Destination,Category,Part,Defect Name,Defect',
        '20261209,A017,Factory 3,F3-12,GALAXY 8 STARWARS,KZ9659,903388949,1,ADIDAS INTL TRADING AG Lager,ASSEMBLY,,Over cementing,1',
        '20261209,A017,Factory 3,F3-12,GALAXY 8 STARWARS,KZ9659,903388949,1,ADIDAS INTL TRADING AG Lager,ASSEMBLY,,Bonding gap,2',
      ].join('\n'),
      'utf8'
    )

    try {
      const preview = await TqcImportService.preview(tmpCsv)
      assert.equal(preview.rows_read, 2)
      assert.equal(preview.rows_failed, 0)
      assert.equal(preview.rows_imported, 2)
      assert.equal(preview.inspections, 1)
      assert.equal(preview.defect_qty, 3)
      assert.deepEqual(preview.dates, { from: '2026-12-09', to: '2026-12-09' })

      const imp = await TqcImportService.import(tmpCsv, 'erp-ymd.csv', admin)
      assert.equal(Number(imp.rowsFailed), 0)
      assert.equal(Number(imp.rowsImported), 2)
      assert.equal(Number(imp.rowsCreated), 1)
      assert.equal(Number(imp.defectQty), 3)

      // Duplikat header (tanggal/jam/cell/PO/article/seq sama) dan defect sama diperbolehkan
      const firstInsp = await TqcInspection.query().orderBy('id', 'asc').firstOrFail()
      const dupInsp = await TqcInspection.create({
        tqcImportId: null,
        inspectedDate: firstInsp.inspectedDate,
        timeStart: firstInsp.timeStart,
        cellId: firstInsp.cellId,
        purchaseOrderId: firstInsp.purchaseOrderId,
        articleId: firstInsp.articleId,
        seq: firstInsp.seq,
        category: firstInsp.category,
      })
      assert.isNotNull(dupInsp.id)

      const dupDefect1 = await TqcDefect.create({
        tqcInspectionId: dupInsp.id,
        defectName: 'Over cementing',
        qty: 1,
        origin: TqcDefect.ORIGIN_MANUAL,
      })
      const dupDefect2 = await TqcDefect.create({
        tqcInspectionId: dupInsp.id,
        defectName: 'Over cementing',
        qty: 2,
        origin: TqcDefect.ORIGIN_MANUAL,
      })
      assert.notEqual(dupDefect1.id, dupDefect2.id)

      // Kalender produksi TQC tetap mendeteksi hanya 1 hari untuk tanggal/cell/model tersebut
      const article = await Article.findByOrFail('code', 'KZ9659')
      const model = await Model.findByOrFail('name', 'GALAXY 8 STARWARS')
      await article.related('models').sync([model.id])
      const calSync = await TqcCalendarSyncService.sync()
      assert.equal(calSync.created, 1)
      const calRows = await TqcDailyCheck.query()
      assert.lengthOf(calRows, 1)
    } finally {
      await fs.unlink(tmpCsv).catch(() => {})
    }
  })
})
