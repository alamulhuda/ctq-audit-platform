import fsSync from 'node:fs'
import { DateTime } from 'luxon'
import app from '@adonisjs/core/services/app'
import type { HttpContext } from '@adonisjs/core/http'
import db from '@adonisjs/lucid/services/db'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import UspGroup from '#models/usp_group'
import AuditDashboardService from '#services/audit_dashboard_service'
import DashboardFilters from '#services/dashboard_filters'
import StorageService from '#services/storage_service'
import TqcDashboardService from '#services/tqc_dashboard_service'

function slugify(text: string): string {
  return text
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
}

function toIsoDateOrNull(val: unknown): string | null {
  if (!val) return null
  if (val instanceof Date) return DateTime.fromJSDate(val).toISODate()
  const s = String(val).slice(0, 10)
  return s || null
}

export default class DashboardController {
  async home({ request, auth, inertia }: HttpContext) {
    const lastRows = await db
      .from('rqc_inspections')
      .select('model_id')
      .select(db.raw('MAX(inspected_date) as last_inspected_date'))
      .groupBy('model_id')

    const lastInspections = new Map(
      lastRows.map((r) => [Number(r.model_id), toIsoDateOrNull(r.last_inspected_date)])
    )

    const baseFilters = await DashboardFilters.fromQuery(request.qs())
    const allowedModelIds = auth.user ? await auth.user.restrictedModelIds() : null

    const modelsQuery = Model.query()
      .where('is_active', true)
      .preload('processes', (q) => q.where('is_active', true).preload('area', (a) => a.select(['id', 'name'])))
      .orderBy('name', 'asc')

    if (allowedModelIds !== null) {
      if (allowedModelIds.length === 0) {
        modelsQuery.whereRaw('1 = 0')
      } else {
        modelsQuery.whereIn('id', allowedModelIds)
      }
    }

    const modelRows = await modelsQuery
    const models = await Promise.all(
      modelRows.map(async (model) => {
        const modelFilters = baseFilters.withModel(Number(model.id))
        const [rqcSummary, tqcSummary] = await Promise.all([
          AuditDashboardService.summary(modelFilters),
          TqcDashboardService.summary(modelFilters),
        ])

        const areaNames = [
          ...new Set(
            model.processes.map((p) => p.area?.name).filter((n): n is string => Boolean(n))
          ),
        ].sort((a, b) => a.localeCompare(b))

        const version = model.updatedAt ? Math.floor(model.updatedAt.toSeconds()) : null

        return {
          id: Number(model.id),
          name: model.name.trim(),
          image_url: this.modelImageUrl(model.name, model.photoPath, version),
          process_count: model.processes.length,
          areas: areaNames,
          last_inspected_date: lastInspections.get(Number(model.id)) ?? null,
          total_pass_rate: this.totalPassRate(rqcSummary, tqcSummary),
        }
      })
    )

    return inertia.render('Dashboard/Home', {
      models,
    })
  }

  async index({ request, auth, inertia, response }: HttpContext) {
    let filters = await DashboardFilters.fromQuery(request.qs())
    const allowedModelIds = auth.user ? await auth.user.restrictedModelIds() : null

    const resolved = await this.resolveAuthorizedModel(filters, allowedModelIds)
    if (resolved.forbidden) {
      return response.forbidden('Akun ini tidak memiliki akses ke model tersebut.')
    }
    const model = resolved.model

    let dataFilters = model ? filters.withModel(model.id) : filters
    const options = await AuditDashboardService.filterOptions(dataFilters, allowedModelIds)
    filters = this.sanitizeCtqType(filters, options)
    dataFilters = dataFilters.withCtqType(filters.ctqTypeId)

    const [
      rqcSummary,
      tqcSummary,
      settings,
      rqcDaily,
      tqcDaily,
      rqcWeekly,
      tqcWeekly,
      focus,
    ] = await Promise.all([
      model ? AuditDashboardService.summary(dataFilters) : Promise.resolve(null),
      TqcDashboardService.summary(dataFilters),
      AuditDashboardService.settings(),
      AuditDashboardService.series(dataFilters, DashboardFilters.DAILY),
      TqcDashboardService.series(dataFilters, DashboardFilters.DAILY),
      AuditDashboardService.series(dataFilters, DashboardFilters.WEEKLY),
      TqcDashboardService.series(dataFilters, DashboardFilters.WEEKLY),
      AuditDashboardService.focusLabels(dataFilters),
    ])

    const dailySeries = this.mergeSeries(rqcDaily, tqcDaily)
    const weeklySeries = this.mergeSeries(rqcWeekly, tqcWeekly)
    const panelLimit = Math.max(1, Number(settings.panel_row_limit))
    const tqcAreas = await TqcDashboardService.areaBreakdown(dataFilters, panelLimit)

    const rqcAreas: Array<Record<string, unknown>> = []
    if (model) {
      const areas = await AuditDashboardService.areaSummaries(dataFilters, model.id)
      for (const area of areas) {
        const processes = await AuditDashboardService.processRates(dataFilters, model.id, area.id)
        const top: Array<Record<string, unknown>> = processes.slice(0, panelLimit)
        const rest = processes.slice(panelLimit)

        if (rest.length > 0) {
          const restSample = rest.reduce((s: number, p) => s + p.sample, 0)
          const restDefect = rest.reduce((s: number, p) => s + p.defect, 0)
          top.push({
            id: null,
            name: `Lainnya (${rest.length})`,
            sample: restSample,
            defect: restDefect,
            defect_rate: restSample > 0 ? restDefect / restSample : null,
          })
        }

        rqcAreas.push({
          ...area,
          top_processes: top,
        })
      }
    }

    return inertia.render('Dashboard', {
      filters: filters.toArray(),
      filterOptions: options,
      selection: this.selection(filters, options),
      model: model
        ? {
            ...model,
            image_url: this.modelImageUrl(model.name, model.photo_path, model.updated_at),
          }
        : null,
      rqc: rqcSummary,
      tqc: tqcSummary,
      totalPassRate: this.totalPassRate(rqcSummary, tqcSummary),
      dailySeries,
      weeklySeries,
      rqcAreas,
      tqcAreas,
      focus,
      settings,
    })
  }

  async defectCtq({ request, auth, inertia, response }: HttpContext) {
    const filters = await DashboardFilters.fromQuery(request.qs())
    const allowedModelIds = auth.user ? await auth.user.restrictedModelIds() : null

    const resolved = await this.resolveAuthorizedModel(filters, allowedModelIds)
    if (resolved.forbidden) {
      return response.forbidden('Akun ini tidak memiliki akses ke model tersebut.')
    }
    const model = resolved.model

    const dataFilters = model ? filters.withModel(model.id) : filters
    const options = await AuditDashboardService.filterOptions(dataFilters, allowedModelIds)

    const groups = model
      ? await UspGroup.query()
          .where('model_id', model.id)
          .where('is_active', true)
          .preload('processes', (q) => q.where('is_active', true))
          .preload('tqcDefects')
          .orderBy('sort_order', 'asc')
          .orderBy('name', 'asc')
      : []

    const selectedGroup =
      groups.find((g) => Number(g.id) === filters.uspGroupId) ?? groups[0] ?? null

    const processIds = selectedGroup
      ? selectedGroup.processes.map((p) => Number(p.id))
      : []

    const tqcNames = selectedGroup
      ? selectedGroup.tqcDefects.map((d) => d.defectName).filter(Boolean)
      : []

    const tqcCodes = selectedGroup
      ? selectedGroup.tqcDefects
          .map((d) => d.defectCode)
          .filter((c): c is string => Boolean(c))
      : []

    const [rqc, rqcProcesses, rqcDefects, tqc, tqcDefects, settings] = await Promise.all([
      AuditDashboardService.uspGroupSummary(dataFilters, processIds),
      AuditDashboardService.uspProcessRates(dataFilters, processIds),
      AuditDashboardService.uspDefectRates(dataFilters, processIds),
      TqcDashboardService.summaryForDefects(dataFilters, tqcNames, tqcCodes),
      TqcDashboardService.defectRatesForNames(dataFilters, tqcNames, tqcCodes),
      AuditDashboardService.settings(),
    ])

    return inertia.render('Dashboard/DefectCtq', {
      filters: filters.toArray(),
      filterOptions: options,
      selection: this.selection(filters, options),
      model: model
        ? {
            ...model,
            image_url: this.modelImageUrl(model.name, model.photo_path, model.updated_at),
          }
        : null,
      uspGroups: groups.map((g) => ({
        id: Number(g.id),
        name: g.name,
        process_count: g.processes.length,
        tqc_defect_count: g.tqcDefects.length,
      })),
      selectedGroup: selectedGroup
        ? { id: Number(selectedGroup.id), name: selectedGroup.name }
        : null,
      rqc,
      rqcProcesses,
      rqcDefects,
      tqc,
      tqcDefects,
      settings,
    })
  }

  async ctqType({ params, request, auth, inertia, response }: HttpContext) {
    const ctqTypeId = Number(params.ctqType)
    let filters = await DashboardFilters.fromQuery(request.qs())
    const allowedModelIds = auth.user ? await auth.user.restrictedModelIds() : null

    const resolved = await this.resolveAuthorizedModel(filters, allowedModelIds)
    if (resolved.forbidden) {
      return response.forbidden('Akun ini tidak memiliki akses ke model tersebut.')
    }
    const model = resolved.model

    const options = await AuditDashboardService.filterOptions(
      model ? filters.withModel(model.id) : filters,
      allowedModelIds
    )
    filters = this.sanitizeCtqType(filters, options)
    const dataFilters = model ? filters.withModel(model.id) : filters

    let detail = null
    if (model) {
      const breakdown = await AuditDashboardService.ctqTypeBreakdown(dataFilters, model.id)
      detail = breakdown.find((t) => t.id === ctqTypeId) ?? null
      if (!detail) {
        return response.notFound('Tipe CTQ tidak ditemukan.')
      }
    }

    return inertia.render('Dashboard/CtqType', {
      filters: filters.toArray(),
      filterOptions: options,
      selection: this.selection(filters, options),
      model: model
        ? {
            ...model,
            image_url: this.modelImageUrl(model.name, model.photo_path, model.updated_at),
          }
        : null,
      ctqType: detail,
      settings: await AuditDashboardService.settings(),
    })
  }

  async rqc({ request, auth, inertia, response }: HttpContext) {
    let filters = await DashboardFilters.fromQuery(request.qs())
    const allowedModelIds = auth.user ? await auth.user.restrictedModelIds() : null

    const resolved = await this.resolveAuthorizedModel(filters, allowedModelIds)
    if (resolved.forbidden) {
      return response.forbidden('Akun ini tidak memiliki akses ke model tersebut.')
    }
    const model = resolved.model

    let dataFilters = model ? filters.withModel(model.id) : filters
    const options = await AuditDashboardService.filterOptions(dataFilters, allowedModelIds)
    filters = this.sanitizeCtqType(filters, options)
    dataFilters = dataFilters.withCtqType(filters.ctqTypeId)

    const areas = model ? await AuditDashboardService.areaSummaries(dataFilters, model.id) : []
    const processFocus = await this.resolveProcessFocus(model, filters.processId, areas)
    let selectedAreaId = processFocus?.area_id ?? filters.areaId

    if (!selectedAreaId || !areas.some((a) => a.id === selectedAreaId)) {
      selectedAreaId = areas[0]?.id ?? null
    }

    filters = filters.withProcess(processFocus?.id ?? null)
    const areaFilters = (selectedAreaId ? dataFilters.withArea(selectedAreaId) : dataFilters).withProcess(
      processFocus?.id ?? null
    )
    const selectedArea = selectedAreaId
      ? areas.find((a) => a.id === selectedAreaId) ?? null
      : null

    const [settings, consistency, dailySeries, processRates, defectRates, qtyChecking] =
      await Promise.all([
        AuditDashboardService.settings(),
        selectedAreaId ? AuditDashboardService.summary(areaFilters) : Promise.resolve(null),
        selectedAreaId
          ? AuditDashboardService.series(areaFilters, DashboardFilters.DAILY)
          : Promise.resolve([]),
        selectedAreaId && model
          ? AuditDashboardService.processRates(areaFilters, model.id, selectedAreaId)
          : Promise.resolve([]),
        selectedAreaId && model
          ? AuditDashboardService.defectRates(areaFilters, model.id, selectedAreaId)
          : Promise.resolve([]),
        selectedAreaId && model
          ? AuditDashboardService.checkingTimeBreakdown(areaFilters, model.id, selectedAreaId)
          : Promise.resolve([]),
      ])

    return inertia.render('Dashboard/Rqc', {
      filters: filters.toArray(),
      filterOptions: options,
      selection: this.selection(filters, options),
      model: model
        ? {
            ...model,
            image_url: this.modelImageUrl(model.name, model.photo_path, model.updated_at),
          }
        : null,
      areas,
      selectedAreaId,
      selectedArea,
      processFocus: processFocus ? { id: processFocus.id, name: processFocus.name } : null,
      consistency,
      dailySeries,
      processRates,
      defectRates,
      qtyChecking,
      settings,
    })
  }

  async immediateAction({ request, auth, inertia, response }: HttpContext) {
    let filters = await DashboardFilters.fromQuery(request.qs())
    const allowedModelIds = auth.user ? await auth.user.restrictedModelIds() : null

    const resolved = await this.resolveAuthorizedModel(filters, allowedModelIds)
    if (resolved.forbidden) {
      return response.forbidden('Akun ini tidak memiliki akses ke model tersebut.')
    }
    const model = resolved.model

    let dataFilters = model ? filters.withModel(model.id) : filters
    const areas = model ? await AuditDashboardService.areaSummaries(dataFilters, model.id) : []
    const processFocus = await this.resolveProcessFocus(model, filters.processId, areas)
    let selectedAreaId = processFocus?.area_id ?? filters.areaId

    if (selectedAreaId && !areas.some((a) => a.id === selectedAreaId)) {
      selectedAreaId = null
    }

    filters = filters.withArea(selectedAreaId).withProcess(processFocus?.id ?? null)
    dataFilters = dataFilters.withArea(selectedAreaId).withProcess(processFocus?.id ?? null)

    const options = await AuditDashboardService.filterOptions(dataFilters, allowedModelIds)
    filters = this.sanitizeCtqType(filters, options)
    dataFilters = dataFilters.withCtqType(filters.ctqTypeId)

    const settings = await AuditDashboardService.settings()
    const findingsLimit = Math.max(1, Number(settings.findings_limit))
    const rows = model ? await AuditDashboardService.findingRows(dataFilters, findingsLimit) : []

    return inertia.render('Dashboard/ImmediateAction', {
      filters: filters.toArray(),
      filterOptions: options,
      selection: this.selection(filters, options),
      model: model
        ? {
            ...model,
            image_url: this.modelImageUrl(model.name, model.photo_path, model.updated_at),
          }
        : null,
      areas,
      selectedAreaId,
      selectedArea: selectedAreaId ? areas.find((a) => a.id === selectedAreaId) ?? null : null,
      processFocus: processFocus ? { id: processFocus.id, name: processFocus.name } : null,
      rows,
      findingsLimit,
    })
  }

  async tqc({ request, auth, inertia, response }: HttpContext) {
    let filters = await DashboardFilters.fromQuery(request.qs())
    const allowedModelIds = auth.user ? await auth.user.restrictedModelIds() : null

    const resolved = await this.resolveAuthorizedModel(filters, allowedModelIds)
    if (resolved.forbidden) {
      return response.forbidden('Akun ini tidak memiliki akses ke model tersebut.')
    }
    const model = resolved.model

    let dataFilters = model ? filters.withModel(model.id) : filters
    const options = await AuditDashboardService.filterOptions(dataFilters, allowedModelIds)
    filters = this.sanitizeCtqType(filters, options)
    dataFilters = dataFilters.withCtqType(filters.ctqTypeId)

    const [settings, tqc, dailySeries, defects] = await Promise.all([
      AuditDashboardService.settings(),
      TqcDashboardService.summary(dataFilters),
      TqcDashboardService.series(dataFilters, DashboardFilters.DAILY),
      TqcDashboardService.defectRates(dataFilters),
    ])

    return inertia.render('Dashboard/Tqc', {
      filters: filters.toArray(),
      filterOptions: options,
      selection: this.selection(filters, options),
      model: model
        ? {
            ...model,
            image_url: this.modelImageUrl(model.name, model.photo_path, model.updated_at),
          }
        : null,
      tqc,
      dailySeries,
      defects,
      settings,
    })
  }

  private async resolveAuthorizedModel(filters: DashboardFilters, allowedModelIds: number[] | null) {
    if (filters.modelId && allowedModelIds !== null && !allowedModelIds.includes(filters.modelId)) {
      return { forbidden: true as const, model: null }
    }
    const model = await AuditDashboardService.resolveModel(filters, allowedModelIds)
    return { forbidden: false as const, model }
  }

  private async resolveProcessFocus(
    model: { id: number } | null,
    processId: number | null,
    areas: Array<{ id: number }>
  ) {
    if (!model || !processId) return null

    const process = await ModelProcess.query()
      .where('is_active', true)
      .where('model_id', model.id)
      .where('id', processId)
      .select(['id', 'name', 'area_id'])
      .first()

    if (!process || !areas.some((a) => a.id === Number(process.areaId))) {
      return null
    }

    return {
      id: Number(process.id),
      name: process.name,
      area_id: Number(process.areaId),
    }
  }

  private sanitizeCtqType(
    filters: DashboardFilters,
    options: { ctq_types?: Array<{ id: number }> }
  ): DashboardFilters {
    if (filters.ctqTypeId === null) {
      return filters
    }
    const ids = (options.ctq_types ?? []).map((t) => Number(t.id))
    return ids.includes(filters.ctqTypeId) ? filters : filters.withCtqType(null)
  }

  private totalPassRate(
    rqcSummary: { pass_rate: number | null } | null,
    tqcSummary: { pass_rate: number | null }
  ): number | null {
    const rqcPass = rqcSummary?.pass_rate ?? null
    const tqcPass = tqcSummary?.pass_rate ?? null
    if (rqcPass === null && tqcPass === null) return null
    if (rqcPass === null) return tqcPass
    if (tqcPass === null) return rqcPass
    return (rqcPass + tqcPass) / 2
  }

  private mergeSeries(
    rqc: Array<{
      key: string
      label: string
      month: string | null
      year: string
      start: string
      end: string
      sessions: number
      sample: number
      defect: number
      defect_rate: number | null
      pass_rate: number | null
      threshold: number
    }>,
    tqc: Array<{
      key: string
      sample: number
      defect: number
      defect_rate: number | null
    }>
  ) {
    const tqcByKey = new Map(tqc.map((b) => [b.key, b]))

    return rqc.map((bucket) => {
      const tqcBucket = tqcByKey.get(bucket.key)
      const sample = bucket.sample + (tqcBucket?.sample ?? 0)
      const defect = bucket.defect + (tqcBucket?.defect ?? 0)

      return {
        ...bucket,
        rqc_rate: bucket.defect_rate,
        tqc_rate: tqcBucket?.defect_rate ?? null,
        combined_sample: sample,
        combined_defect: defect,
        combined_defect_rate: sample > 0 ? defect / sample : null,
        combined_pass_rate: sample > 0 ? 1 - defect / sample : null,
      }
    })
  }

  private selection(
    filters: DashboardFilters,
    options: { cells: Array<{ id: number; name: string; factory: string | null }> }
  ) {
    const cell = filters.cellId
      ? options.cells.find((c) => c.id === filters.cellId) ?? null
      : null

    return {
      cell_name: cell?.name ?? null,
      cell_factory: cell?.factory ?? null,
      range_label: filters.rangeLabel(),
      checking_time: filters.checkingTime,
    }
  }

  private modelImageUrl(
    name: string,
    photoPath: string | null = null,
    version: number | null = null
  ): string | null {
    if (photoPath) {
      const url = StorageService.publicUrl(photoPath)
      if (!url) return null
      return version ? `${url}?v=${version}` : url
    }

    const slug = slugify(name)
    if (!slug) return null

    for (const dir of ['model-images', 'images']) {
      for (const ext of ['png', 'jpg', 'jpeg', 'webp']) {
        const relative = `${dir}/${slug}.${ext}`
        if (fsSync.existsSync(app.makePath('public', relative))) {
          return `/${relative}`
        }
      }
    }

    return null
  }
}
