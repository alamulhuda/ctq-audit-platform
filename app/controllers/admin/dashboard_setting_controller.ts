import type { HttpContext } from '@adonisjs/core/http'
import vine from '@vinejs/vine'
import DashboardSetting from '#models/dashboard_setting'
import ActivityLogService from '#services/activity_log_service'
import DashboardWidgets from '#services/dashboard_widgets'

const updateDashboardSettingValidator = vine.compile(
  vine.object({
    daily_defect_threshold: vine.number().min(0).max(100),
    weekly_defect_threshold: vine.number().min(0).max(100),
    chart_point_width: vine
      .number()
      .min(DashboardSetting.CHART_POINT_WIDTH_MIN)
      .max(DashboardSetting.CHART_POINT_WIDTH_MAX),
    top_defect_limit: vine.number().min(1).max(50),
    findings_limit: vine.number().min(1).max(200),
    panel_row_limit: vine.number().min(1).max(30),
    summary_widgets: vine.array(vine.string()).optional(),
    rqc_widgets: vine.array(vine.string()).optional(),
  })
)

export default class DashboardSettingController {
  async edit({ inertia }: HttpContext) {
    const setting = await DashboardSetting.current()

    return inertia.render('Admin/DashboardSettings/Edit', {
      setting: {
        daily_defect_threshold: Number(setting.dailyDefectThreshold),
        weekly_defect_threshold: Number(setting.weeklyDefectThreshold),
        chart_point_width: Number(setting.chartPointWidth),
        top_defect_limit: Number(setting.topDefectLimit),
        findings_limit: Number(setting.findingsLimit),
        panel_row_limit: Number(setting.panelRowLimit),
        summary_widgets: DashboardWidgets.normalize('summary', setting.summaryWidgets),
        rqc_widgets: DashboardWidgets.normalize('rqc', setting.rqcWidgets),
      },
      widgetCatalog: {
        summary: DashboardWidgets.summary(),
        rqc: DashboardWidgets.rqc(),
      },
      limits: {
        chart_point_width_min: DashboardSetting.CHART_POINT_WIDTH_MIN,
        chart_point_width_max: DashboardSetting.CHART_POINT_WIDTH_MAX,
      },
    })
  }

  async update({ request, response, session, auth }: HttpContext) {
    const raw = request.all()
    const data = await updateDashboardSettingValidator.validate({
      ...raw,
      daily_defect_threshold: Number(raw.daily_defect_threshold),
      weekly_defect_threshold: Number(raw.weekly_defect_threshold),
      chart_point_width: Number(raw.chart_point_width),
      top_defect_limit: Number(raw.top_defect_limit),
      findings_limit: Number(raw.findings_limit),
      panel_row_limit: Number(raw.panel_row_limit),
    })

    const stored = await DashboardSetting.stored()
    stored.merge({
      dailyDefectThreshold: data.daily_defect_threshold,
      weeklyDefectThreshold: data.weekly_defect_threshold,
      chartPointWidth: data.chart_point_width,
      topDefectLimit: data.top_defect_limit,
      findingsLimit: data.findings_limit,
      panelRowLimit: data.panel_row_limit,
      summaryWidgets: DashboardWidgets.normalize('summary', data.summary_widgets ?? []),
      rqcWidgets: DashboardWidgets.normalize('rqc', data.rqc_widgets ?? []),
    })
    await stored.save()

    await ActivityLogService.log({
      logName: 'settings',
      description: 'Pengaturan tampilan dashboard diperbarui',
      event: 'updated',
      subjectType: 'App\\Models\\DashboardSetting',
      subjectId: stored.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', 'Pengaturan tampilan dashboard berhasil disimpan.')
    return response.redirect().back()
  }

  async reset({ response, session, auth }: HttpContext) {
    const stored = await DashboardSetting.stored()
    stored.merge(DashboardSetting.defaults())
    await stored.save()

    await ActivityLogService.log({
      logName: 'settings',
      description: 'Pengaturan tampilan dashboard direset ke bawaan',
      event: 'updated',
      subjectType: 'App\\Models\\DashboardSetting',
      subjectId: stored.id,
      causerId: auth.user?.id ?? null,
    })

    session.flash('success', 'Pengaturan tampilan dashboard dikembalikan ke bawaan.')
    return response.redirect().back()
  }
}
