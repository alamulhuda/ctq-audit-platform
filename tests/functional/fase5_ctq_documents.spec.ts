import fs from 'node:fs/promises'
import path from 'node:path'
import { test } from '@japa/runner'
import db from '@adonisjs/lucid/services/db'
import CtqDocument from '#models/ctq_document'
import CtqDocumentAttachment from '#models/ctq_document_attachment'
import CtqDocumentPoint from '#models/ctq_document_point'
import Model from '#models/model'
import User from '#models/user'
import PasswordService from '#services/password_service'
import StorageService from '#services/storage_service'
import { baseUrl, CookieJar, loginWith } from '../support/http_helper.js'

async function fetchHtml(jar: CookieJar, path: string) {
  const res = await fetch(`${baseUrl}${path}`, {
    headers: {
      accept: 'text/html',
      cookie: jar.header(),
    },
    redirect: 'manual',
  })
  jar.capture(res)
  return res
}

test.group('Fase 5 CTQ Documents & QR Endpoints (Auth Required)', (group) => {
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

  test('QR endpoints require login, redirect back to scanned URL after login, and serve bundle/ZIP', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    await User.create({
      nik: 'NIK-DOC-501',
      name: 'Auditor Dokumen',
      email: 'auditor-doc-501@example.com',
      password: hash,
      role: 'auditor',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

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

    const targetUrl = `/d/m/${doc.publicToken}`

    // 1. Scan tanpa login -> diarahkan ke /login dan menyimpan URL tujuan di sesi
    const jar = new CookieJar()
    const guestRes = await fetchHtml(jar, targetUrl)
    assert.equal(guestRes.status, 302)
    assert.equal(guestRes.headers.get('location'), '/login')

    // Buka halaman login dengan cookie sesi yang sama agar mendapat XSRF-TOKEN
    const loginPage = await fetchHtml(jar, '/login')
    assert.equal(loginPage.status, 200)

    const loginHeaders: Record<string, string> = {
      'content-type': 'application/json',
      accept: 'application/json',
      cookie: jar.header(),
    }
    const xsrf = jar.xsrfToken()
    if (xsrf) loginHeaders['x-xsrf-token'] = xsrf

    // 2. Submit login -> langsung diarahkan ke URL hasil scan QR
    const loginRes = await fetch(`${baseUrl}/login`, {
      method: 'POST',
      headers: loginHeaders,
      body: JSON.stringify({ email: 'NIK-DOC-501', password: 'secret1234' }),
      redirect: 'manual',
    })
    jar.capture(loginRes)
    assert.equal(loginRes.status, 302)
    assert.equal(loginRes.headers.get('location'), targetUrl)

    // 3. Setelah login, halaman bundle, ZIP, dan label dapat dibuka
    const pageRes = await fetchHtml(jar, targetUrl)
    const html = await pageRes.text()
    assert.equal(pageRes.status, 200)
    assert.include(html, 'CtqDocuments/PublicBundle')
    assert.include(html, 'SUPERSTAR QR TEST')

    const zipRes = await fetchHtml(jar, `/d/m/${doc.publicToken}/zip`)
    const zipBuf = Buffer.from(await zipRes.arrayBuffer())
    assert.equal(zipRes.status, 200)
    assert.include(zipRes.headers.get('content-type') ?? '', 'application/zip')
    assert.equal(zipBuf[0], 0x50) // 'P'
    assert.equal(zipBuf[1], 0x4b) // 'K'

    const labelRes = await fetchHtml(jar, `/d/l/${att.publicToken}`)
    assert.equal(labelRes.status, 200)
    const labelZipRes = await fetchHtml(jar, `/d/l/${att.publicToken}/zip`)
    assert.equal(labelZipRes.status, 200)
    assert.include(labelZipRes.headers.get('content-type') ?? '', 'application/zip')

    // Token tidak valid -> 404 dengan halaman Inertia Errors/NotFound
    const missingRes = await fetchHtml(jar, '/d/m/invalid-token-does-not-exist')
    const missingHtml = await missingRes.text()
    assert.equal(missingRes.status, 404)
    assert.include(missingHtml, 'Errors/NotFound')
  })

  test('QR endpoints block roving users and auditors restricted to other models', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    await User.create({
      nik: 'NIK-ROV-502',
      name: 'Roving User',
      email: 'roving-502@example.com',
      password: hash,
      role: 'roving',
      isActive: true,
    })

    const restrictedAuditor = await User.create({
      nik: 'NIK-AUD-503',
      name: 'Auditor Terbatas',
      email: 'auditor-503@example.com',
      password: hash,
      role: 'auditor',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const allowedModel = await Model.create({ name: 'ALLOWED MODEL QR', isActive: true })
    const forbiddenModel = await Model.create({ name: 'FORBIDDEN MODEL QR', isActive: true })
    await db.table('model_user').insert({
      user_id: restrictedAuditor.id,
      model_id: allowedModel.id,
    })

    const forbiddenDoc = await CtqDocument.create({
      modelId: forbiddenModel.id,
      articles: ['ART-99'],
      developmentSeason: 'FW26',
      auditReferenceId: 'AUD-FORBID',
      overallStatus: 'PASSED',
      publicToken: CtqDocument.generateToken(),
    })

    const rovingLogin = await loginWith('NIK-ROV-502', 'secret1234')
    const rovingRes = await fetchHtml(rovingLogin.jar, `/d/m/${forbiddenDoc.publicToken}`)
    const rovingHtml = await rovingRes.text()
    assert.equal(rovingRes.status, 403)
    assert.include(rovingHtml, 'Errors/Forbidden')

    const auditorLogin = await loginWith('NIK-AUD-503', 'secret1234')
    const auditorRes = await fetchHtml(auditorLogin.jar, `/d/m/${forbiddenDoc.publicToken}`)
    const auditorHtml = await auditorRes.text()
    assert.equal(auditorRes.status, 403)
    assert.include(auditorHtml, 'Errors/Forbidden')
  })

  test('One model can own multiple CTQ documents with distinct seasons and public tokens', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    await User.create({
      nik: 'NIK-ADM-504',
      name: 'Admin Multi Doc',
      email: 'admin-504@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
    })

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

    const { jar } = await loginWith('NIK-ADM-504', 'secret1234')
    const res1 = await fetchHtml(jar, `/d/m/${doc1.publicToken}`)
    const res2 = await fetchHtml(jar, `/d/m/${doc2.publicToken}`)
    assert.equal(res1.status, 200)
    assert.equal(res2.status, 200)
    assert.include(await res1.text(), 'AUD-MULTI-01')
    assert.include(await res2.text(), 'AUD-MULTI-02')
  })

  test('Storage enforces normalized path auth, model access, and rejects SVG/HTML uploads', async ({
    assert,
  }) => {
    const hash = await PasswordService.hash('secret1234')
    await User.create({
      nik: 'NIK-ADM-505',
      name: 'Admin Security Test',
      email: 'admin-505@example.com',
      password: hash,
      role: 'admin',
      isActive: true,
    })
    const restrictedAuditor = await User.create({
      nik: 'NIK-AUD-506',
      name: 'Auditor Model A',
      email: 'auditor-506@example.com',
      password: hash,
      role: 'auditor',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })

    const modelA = await Model.create({ name: 'MODEL SEC A', isActive: true })
    const modelB = await Model.create({ name: 'MODEL SEC B', isActive: true })
    await db.table('model_user').insert({
      user_id: restrictedAuditor.id,
      model_id: modelA.id,
    })

    const docB = await CtqDocument.create({
      modelId: modelB.id,
      articles: ['SEC-01'],
      developmentSeason: 'FW26',
      auditReferenceId: 'AUD-SEC-01',
      overallStatus: 'PASSED',
      publicToken: CtqDocument.generateToken(),
    })
    const pointB = await CtqDocumentPoint.create({
      ctqDocumentId: docB.id,
      pointNumber: 1,
      title: 'Security Check',
      result: 'YES',
      sortOrder: 1,
    })

    // Buat file uji di storage/uploads/ctq-documents/{docB.id}/test-sec.png
    const relPath = `ctq-documents/${docB.id}/test-sec.png`
    const fullPath = StorageService.resolveSafePath(relPath)!
    await fs.mkdir(path.dirname(fullPath), { recursive: true })
    await fs.writeFile(fullPath, Buffer.from([0x89, 0x50, 0x4e, 0x47]))

    try {
      // 1. Tanpa login (termasuk path non-kanonik ./ctq-documents/...) -> 401
      const guestDirect = await fetch(`${baseUrl}/storage/${relPath}`)
      assert.equal(guestDirect.status, 401)
      const guestDot = await fetch(`${baseUrl}/storage/./${relPath}`)
      assert.equal(guestDot.status, 401)
      const guestTraverse = await fetch(`${baseUrl}/storage/other/../${relPath}`)
      assert.equal(guestTraverse.status, 401)

      // 2. Auditor yang hanya boleh Model A tidak boleh akses file Model B -> 403
      const auditorLogin = await loginWith('NIK-AUD-506', 'secret1234')
      const auditorRes = await fetch(`${baseUrl}/storage/${relPath}`, {
        headers: { cookie: auditorLogin.jar.header() },
      })
      assert.equal(auditorRes.status, 403)

      // 3. Admin boleh mengakses file Model B -> 200 dengan Cache-Control private
      const adminLogin = await loginWith('NIK-ADM-505', 'secret1234')
      const adminRes = await fetch(`${baseUrl}/storage/${relPath}`, {
        headers: { cookie: adminLogin.jar.header() },
      })
      assert.equal(adminRes.status, 200)
      assert.include(adminRes.headers.get('cache-control') ?? '', 'private')

      // 4. Upload file SVG berbahaya ditolak (tidak tersimpan)
      const form = new FormData()
      form.append('label', 'Dangerous SVG')
      form.append(
        'file',
        new Blob(['<svg xmlns="http://www.w3.org/2000/svg"></svg>'], { type: 'image/svg+xml' }),
        'xss.svg'
      )
      const uploadHeaders: Record<string, string> = { cookie: adminLogin.jar.header() }
      const xsrf = adminLogin.jar.xsrfToken()
      if (xsrf) uploadHeaders['x-xsrf-token'] = xsrf

      await fetch(`${baseUrl}/admin/ctq-document-points/${pointB.id}/attachments`, {
        method: 'POST',
        headers: uploadHeaders,
        body: form,
        redirect: 'manual',
      })
      const savedCount = await CtqDocumentAttachment.query()
        .where('ctq_document_point_id', pointB.id)
        .count('* as total')
      assert.equal(Number(savedCount[0].$extras.total), 0)
    } finally {
      await StorageService.deleteIfExists(relPath)
    }
  })
})
