import { test } from '@japa/runner'
import db from '@adonisjs/lucid/services/db'
import env from '#start/env'
import CtqDocument from '#models/ctq_document'
import CtqDocumentAttachment from '#models/ctq_document_attachment'
import CtqDocumentPoint from '#models/ctq_document_point'
import Model from '#models/model'

const baseUrl = `http://${env.get('HOST')}:${env.get('PORT')}`

test.group('Fase 5 CTQ Documents & Public QR Endpoints', (group) => {
  group.each.setup(async () => {
    await db.beginGlobalTransaction()
    return () => db.rollbackGlobalTransaction()
  })

  test('CtqDocument & Attachment helpers produce valid 40-char tokens and sizes', ({ assert }) => {
    const token = CtqDocument.generateToken()
    assert.isAtLeast(token.length, 32)
    assert.isAtMost(token.length, 40)

    const att = new CtqDocumentAttachment().fill({
      originalName: 'spec-sheet.pdf',
      fileSize: 2048,
    })
    assert.equal(att.fileExtension(), 'PDF')
    assert.equal(att.humanFileSize(), '2.0 KB')
  })

  test('Public QR bundle page and ZIP download work without login', async ({ assert }) => {
    const model = await Model.create({ name: 'SUPERSTAR QR TEST', isActive: true })
    const doc = await CtqDocument.create({
      modelId: model.id,
      articles: ['EG4958'],
      developmentSeason: 'FW26',
      auditReferenceId: 'AUD-001',
      overallStatus: 'PASSED',
      publicToken: CtqDocument.generateToken(),
    })

    const point = await CtqDocumentPoint.create({
      ctqDocumentId: doc.id,
      pointNumber: 1,
      title: 'Material Specification',
      criteria: 'Sesuai standar',
      result: 'YES',
      sortOrder: 1,
    })

    const att = await CtqDocumentAttachment.create({
      ctqDocumentPointId: point.id,
      label: 'Spec Sheet',
      filePath: 'ctq-documents/nonexistent.pdf',
      originalName: 'spec.pdf',
      mimeType: 'application/pdf',
      fileSize: 1024,
      isImage: false,
      publicToken: CtqDocumentAttachment.generateToken(),
      sortOrder: 1,
    })

    // Bundle page (tanpa login)
    const pageRes = await fetch(`${baseUrl}/d/m/${doc.publicToken}`)
    const html = await pageRes.text()
    assert.equal(pageRes.status, 200)
    assert.include(html, 'CtqDocuments/PublicBundle')
    assert.include(html, 'SUPERSTAR QR TEST')

    // Bundle ZIP (tanpa login -> fallback README.txt, header ZIP valid PK\x03\x04)
    const zipRes = await fetch(`${baseUrl}/d/m/${doc.publicToken}/zip`)
    const zipBuf = Buffer.from(await zipRes.arrayBuffer())
    assert.equal(zipRes.status, 200)
    assert.include(zipRes.headers.get('content-type') ?? '', 'application/zip')
    assert.equal(zipBuf[0], 0x50) // 'P'
    assert.equal(zipBuf[1], 0x4b) // 'K'

    // Label bundle & label ZIP (tanpa login)
    const labelRes = await fetch(`${baseUrl}/d/l/${att.publicToken}`)
    assert.equal(labelRes.status, 200)
    const labelZipRes = await fetch(`${baseUrl}/d/l/${att.publicToken}/zip`)
    assert.equal(labelZipRes.status, 200)
    assert.include(labelZipRes.headers.get('content-type') ?? '', 'application/zip')

    // Token tidak valid -> 404
    const missingRes = await fetch(`${baseUrl}/d/m/invalid-token-does-not-exist`)
    assert.equal(missingRes.status, 404)
  })

  test('One model can own multiple CTQ documents with distinct seasons and public tokens', async ({
    assert,
  }) => {
    const model = await Model.create({ name: 'MULTI DOC MODEL', isActive: true })
    const doc1 = await CtqDocument.create({
      modelId: model.id,
      articles: ['ART-01'],
      developmentSeason: 'SS26',
      auditReferenceId: 'AUD-MULTI-01',
      overallStatus: 'PASSED',
      publicToken: CtqDocument.generateToken(),
    })
    const doc2 = await CtqDocument.create({
      modelId: model.id,
      articles: ['ART-02'],
      developmentSeason: 'FW26',
      auditReferenceId: 'AUD-MULTI-02',
      overallStatus: 'DRAFT',
      publicToken: CtqDocument.generateToken(),
    })

    await model.load('ctqDocuments')
    assert.lengthOf(model.ctqDocuments, 2)
    assert.notEqual(doc1.publicToken, doc2.publicToken)

    const res1 = await fetch(`${baseUrl}/d/m/${doc1.publicToken}`)
    const res2 = await fetch(`${baseUrl}/d/m/${doc2.publicToken}`)
    assert.equal(res1.status, 200)
    assert.equal(res2.status, 200)
    assert.include(await res1.text(), 'AUD-MULTI-01')
    assert.include(await res2.text(), 'AUD-MULTI-02')
  })
})
