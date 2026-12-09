import crypto from 'node:crypto'
import { DateTime } from 'luxon'
import db from '@adonisjs/lucid/services/db'
import type { TransactionClientContract } from '@adonisjs/lucid/types/database'
import Cell from '#models/cell'
import Notification from '#models/notification'
import PurchaseOrder from '#models/purchase_order'
import RqcInspection from '#models/rqc_inspection'
import RqcItem from '#models/rqc_item'
import RqcItemDefect from '#models/rqc_item_defect'
import User from '#models/user'
import ActivityLogService from '#services/activity_log_service'
import RqcSetup from '#services/rqc_setup'

export class RqcValidationError extends Error {
  readonly messages: Record<string, string>

  constructor(messages: Record<string, string>) {
    super(Object.values(messages)[0] ?? 'Validasi RQC gagal.')
    this.name = 'RqcValidationError'
    this.messages = messages
  }
}

export interface RqcDefectPayload {
  process_defect_id: number
  qty?: number
  photo?: string | null
  action_plan?: string | null
  photo_action_plan?: string | null
  stop_line_duration?: string | null
  root_cause?: string | null
  corrective?: string | null
}

export interface RqcItemPayload {
  model_process_id: number
  defects?: RqcDefectPayload[]
}

export interface RqcWritePayload {
  user_id?: number | null
  inspected_date?: string
  checking_time?: string
  cell_id?: number
  model_id?: number
  purchase_order_id?: number
  area_ids?: number[]
  note?: string | null
  items?: RqcItemPayload[]
  sync_items?: boolean
}

export default class RqcInspectionService {
  static readonly DAILY_SESSION_TARGET = 2
  static readonly DEFAULT_SAMPLE_PER_PROCESS = 20

  static checkingTimeOptions(): Record<string, string> {
    return {
      MORNING: 'Pagi',
      AFTERNOON: 'Sore',
    }
  }

  static computeMetrics(items: Array<{ qtyCheck: number; qtyDefect: number }>) {
    const sampleSize = items.reduce((s, i) => s + Number(i.qtyCheck || 0), 0)
    const totalDefect = items.reduce((s, i) => s + Number(i.qtyDefect || 0), 0)
    const defectRate = sampleSize > 0 ? totalDefect / sampleSize : 0
    const passRate = sampleSize > 0 ? Math.max(0, 1 - defectRate) : 1
    return { sampleSize, totalDefect, defectRate, passRate }
  }

  static async create(data: RqcWritePayload, actor: User): Promise<RqcInspection> {
    const inspector = await this.resolveInspector(data, actor, null)

    let inspection: RqcInspection
    try {
      inspection = await db.transaction((trx) => this.persist(data, actor, inspector, trx))
    } catch (err: unknown) {
      if (this.isUniqueViolation(err)) {
        throw new RqcValidationError({
          inspected_date: `Sesi ini sudah diinput untuk ${inspector.name} pada tanggal, waktu, dan cell yang sama.`,
        })
      }
      throw err
    }

    await this.notifyAdmins(inspection, actor, 'created')
    return inspection
  }

  static async overflowWarning(inspection: RqcInspection): Promise<string | null> {
    const dateStr = inspection.inspectedDate.toISODate()!
    const sessions = await RqcInspection.query()
      .whereRaw('inspected_date = ?', [dateStr])
      .where('cell_id', inspection.cellId)
      .withAggregate('items', (q) => q.sum('qty_check').as('items_sum_qty_check'))

    if (sessions.length <= this.DAILY_SESSION_TARGET) {
      return null
    }

    const sample = sessions.reduce((s, r) => s + Number(r.$extras.items_sum_qty_check ?? 0), 0)
    await inspection.load('cell')
    const cellName = inspection.cell?.name ?? 'Cell'

    return `${cellName} sudah memiliki ${sessions.length} sesi hari ini, melewati target ${this.DAILY_SESSION_TARGET} sesi. Sesi ini tetap tersimpan sehingga total sampel cell menjadi ${sample} pcs.`
  }

  static async update(
    inspection: RqcInspection,
    data: RqcWritePayload,
    actor: User
  ): Promise<RqcInspection> {
    const isAdmin = actor.isAdmin()
    const isOwner = actor.isRoving() && Number(inspection.userId) === Number(actor.id)

    if (!isAdmin && !isOwner) {
      throw new RqcValidationError({
        user_id: 'Hanya pemilik sesi atau admin yang boleh mengoreksi sesi RQC.',
      })
    }

    let updated: RqcInspection
    try {
      updated = await db.transaction(async (trx) => {
        inspection.useTransaction(trx)
        const before = {
          user_id: inspection.userId,
          inspected_date: inspection.inspectedDate.toISODate(),
          checking_time: inspection.checkingTime,
          cell_id: inspection.cellId,
          purchase_order_id: inspection.purchaseOrderId,
          note: inspection.note,
        }

        if (isAdmin) {
          const inspector = await this.resolveInspector(data, actor, inspection)
          await this.updateHeader(inspection, data, inspector, trx)
        } else {
          await this.updateRovingHeader(inspection, data, trx)
        }

        const existingAreaRows = await trx
          .from('rqc_inspection_areas')
          .where('rqc_inspection_id', inspection.id)
          .select('area_id')
        const currentAreaIds = existingAreaRows.map((r) => Number(r.area_id))

        const areaChanges = await this.syncAreas(
          inspection,
          data.area_ids ?? currentAreaIds,
          currentAreaIds,
          trx
        )

        await this.updateItems(inspection, data, trx)

        const after = {
          user_id: inspection.userId,
          inspected_date: inspection.inspectedDate.toISODate(),
          checking_time: inspection.checkingTime,
          cell_id: inspection.cellId,
          purchase_order_id: inspection.purchaseOrderId,
          note: inspection.note,
        }

        await ActivityLogService.log({
          logName: 'rqc',
          description: isAdmin ? 'Koreksi RQC' : 'Koreksi RQC oleh roving',
          event: 'updated',
          subjectType: 'App\\Models\\RqcInspection',
          subjectId: inspection.id,
          causerId: actor.id,
          properties: {
            ...ActivityLogService.diffAttributes(before, after),
            areas: areaChanges,
          },
          client: trx,
        })

        return inspection
      })
    } catch (err: unknown) {
      if (this.isUniqueViolation(err)) {
        await inspection.load('user')
        const name = inspection.user?.name ?? 'roving'
        throw new RqcValidationError({
          inspected_date: `Sesi ini sudah diinput untuk ${name} pada tanggal, waktu, dan cell yang sama.`,
        })
      }
      throw err
    }

    await updated.load((loader) => {
      loader.load('areas').load('items', (q) => q.preload('defects'))
    })
    await this.notifyAdmins(updated, actor, 'updated')
    return updated
  }

  private static async resolveInspector(
    data: RqcWritePayload,
    actor: User,
    current: RqcInspection | null
  ): Promise<User> {
    const requestedId = data.user_id ? Number(data.user_id) : null

    if (!actor.isAdmin()) {
      if (requestedId && requestedId !== Number(actor.id)) {
        throw new RqcValidationError({
          user_id: 'Tidak boleh menginput atas nama roving lain.',
        })
      }
      return actor
    }

    if (!requestedId) {
      throw new RqcValidationError({ user_id: 'Pilih roving yang diinspeksi.' })
    }

    const inspector = await User.find(requestedId)
    if (
      !inspector ||
      !inspector.isRoving() ||
      (!inspector.isActive && (!current || Number(inspector.id) !== Number(current.userId)))
    ) {
      throw new RqcValidationError({ user_id: 'Roving tidak ditemukan atau tidak aktif.' })
    }

    return inspector
  }

  private static async persist(
    data: RqcWritePayload,
    actor: User,
    inspector: User,
    trx: TransactionClientContract
  ): Promise<RqcInspection> {
    const po = data.purchase_order_id
      ? await PurchaseOrder.query({ client: trx })
          .where('id', Number(data.purchase_order_id))
          .preload('model')
          .first()
      : null

    if (!po) {
      throw new RqcValidationError({ purchase_order_id: 'PO tidak ditemukan.' })
    }

    if (data.model_id && Number(data.model_id) !== Number(po.modelId)) {
      throw new RqcValidationError({
        purchase_order_id: 'PO tidak sesuai dengan model yang dipilih.',
      })
    }

    if (!po.model || !po.model.isActive) {
      throw new RqcValidationError({ model_id: 'Model ini sudah dinonaktifkan.' })
    }

    if (!(await inspector.hasModel(Number(po.modelId)))) {
      throw new RqcValidationError({ model_id: 'Model ini belum ditugaskan ke roving tersebut.' })
    }

    const areaIds = await this.resolveAreaIds(data.area_ids, Number(po.modelId), [], trx)
    const checkingTime = String(data.checking_time ?? '')
    if (!Object.prototype.hasOwnProperty.call(this.checkingTimeOptions(), checkingTime)) {
      throw new RqcValidationError({ checking_time: 'Waktu pengecekan harus Pagi atau Sore.' })
    }

    const inspectedDate = DateTime.fromISO(
      data.inspected_date || DateTime.now().toISODate()!
    ).toISODate()
    if (!inspectedDate) {
      throw new RqcValidationError({ inspected_date: 'Tanggal inspeksi tidak valid.' })
    }

    const cellId = Number(data.cell_id ?? 0)
    const dup = await trx
      .from('rqc_inspections')
      .where('user_id', inspector.id)
      .where('inspected_date', inspectedDate)
      .where('checking_time', checkingTime)
      .where('cell_id', cellId)
      .first()

    if (dup) {
      throw new RqcValidationError({
        inspected_date: `Sesi ini sudah diinput untuk ${inspector.name} pada tanggal, waktu, dan cell yang sama.`,
      })
    }

    const processes = await RqcSetup.processes(Number(po.modelId), areaIds)
    if (processes.length === 0) {
      throw new RqcValidationError({
        area_ids: 'Setup CTQ untuk area yang dipilih belum tersedia.',
      })
    }

    const submittedItems = this.submittedItems(data.items ?? [])
    const processesById = new Map(processes.map((p) => [Number(p.id), p]))

    for (const processId of submittedItems.keys()) {
      if (!processesById.has(processId)) {
        throw new RqcValidationError({
          items: 'Proses tidak sesuai dengan model dan area yang dipilih.',
        })
      }
    }

    for (const [processId, submittedItem] of submittedItems.entries()) {
      const proc = processesById.get(processId)
      if (!proc) continue
      const allowedDefectIds = new Set(proc.defects.map((d) => Number(d.id)))
      for (const [defectId, submittedDefect] of this.submittedDefects(submittedItem.defects ?? [])) {
        if (!allowedDefectIds.has(defectId)) {
          throw new RqcValidationError({ items: `Defect bukan bagian dari proses ${proc.name}.` })
        }
        if (Number(submittedDefect.qty ?? 0) < 0) {
          throw new RqcValidationError({ items: 'Qty defect tidak boleh negatif.' })
        }
      }
    }

    const inspection = await RqcInspection.create(
      {
        userId: inspector.id,
        createdBy: actor.id,
        inspectedDate: DateTime.fromISO(inspectedDate),
        checkingTime,
        cellId,
        modelId: Number(po.modelId),
        purchaseOrderId: po.id,
        note: data.note ?? null,
      },
      { client: trx }
    )

    inspection.useTransaction(trx)
    await inspection.related('areas').sync(areaIds)

    for (const proc of processes) {
      const submittedItem = submittedItems.get(Number(proc.id))
      const submittedDefects = this.submittedDefects(submittedItem?.defects ?? [])
      const qtyCheck = Number(proc.qtyCheckDefault)
      let qtyTotal = 0
      const defectsToCreate: Array<{ processDefectId: number; qty: number; details: Record<string, string | null> }> = []

      for (const defect of proc.defects) {
        const sub = submittedDefects.get(Number(defect.id))
        const qty = Number(sub?.qty ?? 0)
        if (qty < 0) {
          throw new RqcValidationError({ items: `Qty defect ${defect.name} tidak boleh negatif.` })
        }
        qtyTotal += qty
        if (qty > 0) {
          const details = this.extractDefectDetails(sub ?? {}, null)
          this.assertDefectDetails(defect.name, details)
          defectsToCreate.push({ processDefectId: Number(defect.id), qty, details })
        }
      }

      if (qtyTotal > qtyCheck) {
        throw new RqcValidationError({
          items: `Jumlah defect proses ${proc.name} (${qtyTotal}) melebihi qty check ${qtyCheck} pcs per proses.`,
        })
      }

      const firstDetails = defectsToCreate[0]?.details ?? null
      const item = await RqcItem.create(
        {
          rqcInspectionId: inspection.id,
          modelProcessId: proc.id,
          ctqTypeId: proc.ctqTypeId,
          qtyCheck,
          qtyDefect: qtyTotal,
          photo: firstDetails?.photo ?? null,
          actionPlan: firstDetails?.action_plan ?? null,
          photoActionPlan: firstDetails?.photo_action_plan ?? null,
          stopLineDuration: firstDetails?.stop_line_duration ?? null,
          rootCause: firstDetails?.root_cause ?? null,
          corrective: firstDetails?.corrective ?? null,
        },
        { client: trx }
      )

      for (const d of defectsToCreate) {
        await RqcItemDefect.create(
          {
            rqcItemId: item.id,
            processDefectId: d.processDefectId,
            qty: d.qty,
            photo: d.details.photo,
            actionPlan: d.details.action_plan,
            photoActionPlan: d.details.photo_action_plan,
            stopLineDuration: d.details.stop_line_duration,
            rootCause: d.details.root_cause,
            corrective: d.details.corrective,
          },
          { client: trx }
        )
      }
    }

    return inspection
  }

  private static async updateHeader(
    inspection: RqcInspection,
    data: RqcWritePayload,
    inspector: User,
    trx: TransactionClientContract
  ) {
    const po = data.purchase_order_id
      ? await PurchaseOrder.query({ client: trx }).where('id', Number(data.purchase_order_id)).first()
      : null
    if (!po) {
      throw new RqcValidationError({ purchase_order_id: 'PO tidak ditemukan.' })
    }
    if (Number(data.model_id ?? 0) !== Number(inspection.modelId)) {
      throw new RqcValidationError({
        model_id: 'Model tidak bisa diubah saat koreksi karena menentukan snapshot proses.',
      })
    }
    if (Number(po.modelId) !== Number(inspection.modelId)) {
      throw new RqcValidationError({ purchase_order_id: 'PO tidak sesuai dengan model sesi ini.' })
    }
    const checkingTime = String(data.checking_time ?? '')
    if (!Object.prototype.hasOwnProperty.call(this.checkingTimeOptions(), checkingTime)) {
      throw new RqcValidationError({ checking_time: 'Waktu pengecekan harus Pagi atau Sore.' })
    }
    const inspectedDate = DateTime.fromISO(
      data.inspected_date || DateTime.now().toISODate()!
    ).toISODate()
    if (!inspectedDate) {
      throw new RqcValidationError({ inspected_date: 'Tanggal inspeksi tidak valid.' })
    }

    const cellId = Number(data.cell_id ?? 0)
    const dup = await trx
      .from('rqc_inspections')
      .whereNot('id', inspection.id)
      .where('user_id', inspector.id)
      .where('inspected_date', inspectedDate)
      .where('checking_time', checkingTime)
      .where('cell_id', cellId)
      .first()
    if (dup) {
      throw new RqcValidationError({
        inspected_date: `Sesi ini sudah diinput untuk ${inspector.name} pada tanggal, waktu, dan cell yang sama.`,
      })
    }

    inspection.merge({
      userId: inspector.id,
      inspectedDate: DateTime.fromISO(inspectedDate),
      checkingTime,
      cellId,
      purchaseOrderId: po.id,
      note: data.note ?? null,
    })
    await inspection.save()
  }

  private static async updateRovingHeader(
    inspection: RqcInspection,
    data: RqcWritePayload,
    trx: TransactionClientContract
  ) {
    const checkingTime = String(data.checking_time ?? inspection.checkingTime)
    if (!Object.prototype.hasOwnProperty.call(this.checkingTimeOptions(), checkingTime)) {
      throw new RqcValidationError({ checking_time: 'Waktu pengecekan harus Pagi atau Sore.' })
    }
    const cellId = Number(data.cell_id ?? inspection.cellId)
    const cell = await Cell.query({ client: trx }).where('id', cellId).first()
    if (!cell) {
      throw new RqcValidationError({ cell_id: 'Cell tidak ditemukan.' })
    }
    const poId = Number(data.purchase_order_id ?? inspection.purchaseOrderId)
    const po = await PurchaseOrder.query({ client: trx }).where('id', poId).first()
    if (!po) {
      throw new RqcValidationError({ purchase_order_id: 'PO tidak ditemukan.' })
    }
    if (Number(po.modelId) !== Number(inspection.modelId)) {
      throw new RqcValidationError({ purchase_order_id: 'PO tidak sesuai dengan model sesi ini.' })
    }

    const dateStr = inspection.inspectedDate.toISODate()!
    const dup = await trx
      .from('rqc_inspections')
      .whereNot('id', inspection.id)
      .where('user_id', inspection.userId)
      .where('inspected_date', dateStr)
      .where('checking_time', checkingTime)
      .where('cell_id', cellId)
      .first()
    if (dup) {
      throw new RqcValidationError({
        checking_time: 'Sesi lain dengan tanggal, waktu, dan cell yang sama sudah ada.',
      })
    }

    inspection.merge({
      checkingTime,
      cellId,
      purchaseOrderId: po.id,
    })
    await inspection.save()
  }

  private static async updateItems(
    inspection: RqcInspection,
    data: RqcWritePayload,
    trx: TransactionClientContract
  ) {
    const submittedItems = this.submittedItems(data.items ?? [])
    if (submittedItems.size === 0) {
      throw new RqcValidationError({ items: 'Minimal satu proses harus diisi pada sesi RQC.' })
    }

    const existingItemsList = await RqcItem.query({ client: trx })
      .where('rqc_inspection_id', inspection.id)
      .preload('defects', (d) => d.preload('processDefect'))
      .preload('modelProcess', (p) => p.preload('defects'))
    const itemsByProcess = new Map(existingItemsList.map((i) => [Number(i.modelProcessId), i]))

    const areaRows = await trx
      .from('rqc_inspection_areas')
      .where('rqc_inspection_id', inspection.id)
      .select('area_id')
    const areaIds = areaRows.map((r) => Number(r.area_id))
    const processes = await RqcSetup.processes(Number(inspection.modelId), areaIds)
    const processesById = new Map(processes.map((p) => [Number(p.id), p]))

    const allowedProcessIds = new Set([...processesById.keys(), ...itemsByProcess.keys()])
    for (const pid of submittedItems.keys()) {
      if (!allowedProcessIds.has(pid)) {
        throw new RqcValidationError({
          items: 'Proses tidak termasuk area yang dipilih pada sesi ini.',
        })
      }
    }

    for (const [processId, submittedItem] of submittedItems.entries()) {
      let existing = itemsByProcess.get(processId) ?? null
      const proc = existing?.modelProcess ?? processesById.get(processId)
      if (!proc) continue

      const qtyCheck = existing ? Number(existing.qtyCheck) : Number(proc.qtyCheckDefault)
      const submittedDefects = this.submittedDefects(submittedItem.defects ?? [])

      const allowedDefectIds = new Set<number>([
        ...(proc.defects ?? []).filter((d) => d.isActive).map((d) => Number(d.id)),
        ...(existing?.defects ?? []).map((d) => Number(d.processDefectId)),
      ])

      for (const [defectId, sub] of submittedDefects.entries()) {
        if (!allowedDefectIds.has(defectId)) {
          throw new RqcValidationError({ items: `Defect bukan bagian dari proses ${proc.name}.` })
        }
        if (Number(sub.qty ?? 0) < 0) {
          throw new RqcValidationError({ items: 'Qty defect tidak boleh negatif.' })
        }
      }

      let qtyTotal = 0
      for (const defectId of allowedDefectIds) {
        qtyTotal += Number(submittedDefects.get(defectId)?.qty ?? 0)
      }
      if (qtyTotal > qtyCheck) {
        throw new RqcValidationError({
          items: `Jumlah defect proses ${proc.name} (${qtyTotal}) melebihi qty check (${qtyCheck}).`,
        })
      }

      if (!existing) {
        existing = await RqcItem.create(
          {
            rqcInspectionId: inspection.id,
            modelProcessId: proc.id,
            ctqTypeId: proc.ctqTypeId,
            qtyCheck,
            qtyDefect: 0,
          },
          { client: trx }
        )
        existing.defects = [] as unknown as typeof existing.defects
      }

      let firstDetails: Record<string, string | null> | null = null
      const existingDefectsById = new Map(
        (existing.defects ?? []).map((d) => [Number(d.processDefectId), d])
      )

      for (const defectId of allowedDefectIds) {
        const sub = submittedDefects.get(defectId)
        const qty = Number(sub?.qty ?? 0)
        const existingDefect = existingDefectsById.get(defectId) ?? null

        if (qty > 0) {
          const details = this.extractDefectDetails(sub ?? {}, existingDefect)
          const pd = (proc.defects ?? []).find((d) => Number(d.id) === defectId)
          this.assertDefectDetails(pd?.name ?? existingDefect?.processDefect?.name ?? 'defect', details)

          if (existingDefect) {
            existingDefect.useTransaction(trx)
            existingDefect.merge({
              qty,
              photo: details.photo,
              actionPlan: details.action_plan,
              photoActionPlan: details.photo_action_plan,
              stopLineDuration: details.stop_line_duration,
              rootCause: details.root_cause,
              corrective: details.corrective,
            })
            await existingDefect.save()
          } else {
            await RqcItemDefect.create(
              {
                rqcItemId: existing.id,
                processDefectId: defectId,
                qty,
                photo: details.photo,
                actionPlan: details.action_plan,
                photoActionPlan: details.photo_action_plan,
                stopLineDuration: details.stop_line_duration,
                rootCause: details.root_cause,
                corrective: details.corrective,
              },
              { client: trx }
            )
          }

          if (!firstDetails) firstDetails = details
        } else if (existingDefect) {
          existingDefect.useTransaction(trx)
          await existingDefect.delete()
        }
      }

      existing.useTransaction(trx)
      existing.merge({
        qtyDefect: qtyTotal,
        photo: firstDetails?.photo ?? null,
        actionPlan: firstDetails?.action_plan ?? null,
        photoActionPlan: firstDetails?.photo_action_plan ?? null,
        stopLineDuration: firstDetails?.stop_line_duration ?? null,
        rootCause: firstDetails?.root_cause ?? null,
        corrective: firstDetails?.corrective ?? null,
      })
      await existing.save()
    }

    if (data.sync_items) {
      const removedProcessIds = [...itemsByProcess.keys()].filter((id) => !submittedItems.has(id))
      if (removedProcessIds.length > 0) {
        await trx
          .from('rqc_items')
          .where('rqc_inspection_id', inspection.id)
          .whereIn('model_process_id', removedProcessIds)
          .delete()
      }
    }
  }

  private static async resolveAreaIds(
    rawAreaIds: unknown,
    modelId: number,
    allowedExisting: number[],
    trx: TransactionClientContract
  ): Promise<number[]> {
    const ids = RqcSetup.normalizeAreaIds(rawAreaIds)
    if (ids.length === 0) {
      throw new RqcValidationError({ area_ids: 'Pilih minimal satu area.' })
    }

    const foundRows = await trx.from('areas').whereIn('id', ids).select('id')
    const foundSet = new Set(foundRows.map((r) => Number(r.id)))
    if (ids.some((id) => !foundSet.has(id))) {
      throw new RqcValidationError({ area_ids: 'Area tidak ditemukan.' })
    }

    const existingSet = new Set(RqcSetup.normalizeAreaIds(allowedExisting))
    const newIds = ids.filter((id) => !existingSet.has(id))
    if (newIds.length > 0) {
      const setupRows = await trx
        .from('model_processes')
        .where('model_id', modelId)
        .where('is_active', true)
        .whereIn('area_id', newIds)
        .distinct('area_id')
        .select('area_id')
      const setupSet = new Set(setupRows.map((r) => Number(r.area_id)))
      const withoutSetup = newIds.filter((id) => !setupSet.has(id))

      if (withoutSetup.length > 0) {
        const names = await trx
          .from('areas')
          .whereIn('id', withoutSetup)
          .orderBy('name', 'asc')
          .select('name')
        throw new RqcValidationError({
          area_ids: `Area berikut belum punya proses aktif: ${names.map((n) => n.name).join(', ')}.`,
        })
      }
    }

    return ids
  }

  private static async syncAreas(
    inspection: RqcInspection,
    rawAreaIds: unknown,
    currentAreaIds: number[],
    trx: TransactionClientContract
  ) {
    const requested = await this.resolveAreaIds(
      rawAreaIds,
      Number(inspection.modelId),
      currentAreaIds,
      trx
    )
    const currentSet = new Set(RqcSetup.normalizeAreaIds(currentAreaIds))
    const requestedSet = new Set(requested)
    const added = requested.filter((id) => !currentSet.has(id))
    const removed = [...currentSet].filter((id) => !requestedSet.has(id))

    const beforeRow = await trx
      .from('rqc_items')
      .where('rqc_inspection_id', inspection.id)
      .sum('qty_check as total')
      .first()
    const sampleBefore = Number(beforeRow?.total ?? 0)

    if (removed.length > 0) {
      const procRows = await trx.from('model_processes').whereIn('area_id', removed).select('id')
      const procIds = procRows.map((r) => Number(r.id))
      if (procIds.length > 0) {
        await trx
          .from('rqc_items')
          .where('rqc_inspection_id', inspection.id)
          .whereIn('model_process_id', procIds)
          .delete()
      }
    }

    if (added.length > 0) {
      const addedProcs = await RqcSetup.processes(Number(inspection.modelId), added)
      for (const proc of addedProcs) {
        const exists = await trx
          .from('rqc_items')
          .where('rqc_inspection_id', inspection.id)
          .where('model_process_id', proc.id)
          .first()
        if (!exists) {
          await RqcItem.create(
            {
              rqcInspectionId: inspection.id,
              modelProcessId: proc.id,
              ctqTypeId: proc.ctqTypeId,
              qtyCheck: proc.qtyCheckDefault,
              qtyDefect: 0,
            },
            { client: trx }
          )
        }
      }
    }

    await inspection.related('areas').sync(requested)

    const afterRow = await trx
      .from('rqc_items')
      .where('rqc_inspection_id', inspection.id)
      .sum('qty_check as total')
      .first()
    const sampleAfter = Number(afterRow?.total ?? 0)

    const changedIds = [...added, ...removed]
    const nameMap = new Map<number, string>()
    if (changedIds.length > 0) {
      const areaRows = await trx.from('areas').whereIn('id', changedIds).select('id', 'name')
      for (const r of areaRows) nameMap.set(Number(r.id), String(r.name))
    }

    return {
      added: added.map((id) => nameMap.get(id) ?? String(id)),
      removed: removed.map((id) => nameMap.get(id) ?? String(id)),
      sample_before: sampleBefore,
      sample_after: sampleAfter,
    }
  }

  private static submittedItems(items: RqcItemPayload[]): Map<number, RqcItemPayload> {
    const map = new Map<number, RqcItemPayload>()
    for (const item of items) {
      const pid = Number(item?.model_process_id)
      if (!pid) continue
      const existing = map.get(pid)
      if (!existing || this.itemWeight(item) > this.itemWeight(existing)) {
        map.set(pid, item)
      }
    }
    return map
  }

  private static itemWeight(item: RqcItemPayload): number {
    let w = 0
    for (const d of item.defects ?? []) {
      w += Number(d?.qty ?? 0)
      if (d?.action_plan) w += 1
      if (d?.root_cause) w += 1
      if (d?.corrective) w += 1
      if (d?.stop_line_duration) w += 1
      if (d?.photo) w += 1
      if (d?.photo_action_plan) w += 1
    }
    return w
  }

  private static submittedDefects(defects: RqcDefectPayload[]): Map<number, RqcDefectPayload> {
    const map = new Map<number, RqcDefectPayload>()
    for (const d of defects) {
      const id = Number(d?.process_defect_id)
      if (id) map.set(id, d)
    }
    return map
  }

  private static extractDefectDetails(
    submitted: Partial<RqcDefectPayload>,
    existing: RqcItemDefect | null
  ): Record<string, string | null> {
    const strOrNull = (val: unknown): string | null =>
      typeof val === 'string' && val.trim() !== '' ? val.trim() : null

    return {
      photo: Object.prototype.hasOwnProperty.call(submitted, 'photo')
        ? strOrNull(submitted.photo)
        : existing?.photo ?? null,
      action_plan: Object.prototype.hasOwnProperty.call(submitted, 'action_plan')
        ? strOrNull(submitted.action_plan)
        : existing?.actionPlan ?? null,
      photo_action_plan: Object.prototype.hasOwnProperty.call(submitted, 'photo_action_plan')
        ? strOrNull(submitted.photo_action_plan)
        : existing?.photoActionPlan ?? null,
      stop_line_duration: Object.prototype.hasOwnProperty.call(submitted, 'stop_line_duration')
        ? strOrNull(submitted.stop_line_duration)
        : existing?.stopLineDuration ?? null,
      root_cause: Object.prototype.hasOwnProperty.call(submitted, 'root_cause')
        ? strOrNull(submitted.root_cause)
        : existing?.rootCause ?? null,
      corrective: Object.prototype.hasOwnProperty.call(submitted, 'corrective')
        ? strOrNull(submitted.corrective)
        : existing?.corrective ?? null,
    }
  }

  private static assertDefectDetails(defectName: string, details: Record<string, string | null>) {
    if (!details.action_plan) {
      throw new RqcValidationError({
        items: `Action plan defect ${defectName} wajib diisi.`,
      })
    }
    if (!details.root_cause) {
      throw new RqcValidationError({
        items: `Root cause defect ${defectName} wajib diisi.`,
      })
    }
  }

  private static isUniqueViolation(err: unknown): boolean {
    const code = (err as { code?: string })?.code
    return code === '23505'
  }

  private static async notifyAdmins(
    inspection: RqcInspection,
    actor: User,
    event: 'created' | 'updated'
  ) {
    const adminQuery = User.query().where('role', 'admin').where('is_active', true)
    if (actor.isAdmin()) {
      adminQuery.whereNot('id', actor.id)
    }
    const admins = await adminQuery
    if (admins.length === 0) return

    await inspection.load((l) => {
      l.load('user')
        .load('cell')
        .load('model')
        .load('items', (iq) => iq.preload('defects'))
    })

    const isOverflow = event === 'created' && (await this.overflowWarning(inspection)) !== null
    const hasStopLine = inspection.items.some((item) =>
      item.defects.some((d) => Boolean(d.stopLineDuration && d.stopLineDuration.trim()))
    )
    const { totalDefect, sampleSize } = this.computeMetrics(inspection.items)
    const severity = hasStopLine ? 'danger' : isOverflow ? 'warning' : 'info'

    const title =
      event === 'created'
        ? `RQC baru — ${inspection.cell?.name ?? 'Cell'} (${inspection.checkingTime})`
        : `Koreksi RQC — ${inspection.cell?.name ?? 'Cell'} (${inspection.checkingTime})`

    const message = `${inspection.user?.name ?? 'Roving'} · ${inspection.model?.name ?? 'Model'} · ${totalDefect}/${sampleSize} defect`

    const payload = JSON.stringify({
      severity,
      event,
      title,
      message,
      inspection_id: inspection.id,
      has_stop_line: hasStopLine,
      is_overflow: isOverflow,
    })

    for (const admin of admins) {
      await Notification.create({
        id: crypto.randomUUID(),
        type: 'App\\Notifications\\RqcSubmittedNotification',
        notifiableType: 'App\\Models\\User',
        notifiableId: admin.id,
        data: payload,
      })
    }
  }
}
