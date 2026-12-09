import { test } from '@japa/runner'
import db from '@adonisjs/lucid/services/db'
import Area from '#models/area'
import CtqType from '#models/ctq_type'
import DashboardSetting from '#models/dashboard_setting'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import ProcessDefect from '#models/process_defect'
import Setting from '#models/setting'
import ArticleCode from '#services/article_code'
import DashboardWidgets from '#services/dashboard_widgets'
import FactoryName from '#services/factory_name'
import ModelSetupService from '#services/model_setup_service'

test.group('Fase 4 Master Data, Setup CTQ & Settings Services', (group) => {
  group.each.setup(async () => {
    await db.beginGlobalTransaction()
    return () => db.rollbackGlobalTransaction()
  })

  test('FactoryName and ArticleCode normalize ERP values identically to Laravel', ({ assert }) => {
    assert.equal(FactoryName.key('F1'), 'f1')
    assert.equal(FactoryName.key('Factory 1'), 'f1')
    assert.equal(FactoryName.key('FACTORY-01'), 'f1')
    assert.equal(FactoryName.preferred(['F1', 'Factory 1', 'F1']), 'Factory 1')
    assert.equal(FactoryName.cellKey('F1 - 13'), 'f1-13')
    assert.equal(FactoryName.cellKey('F1_13'), 'f1-13')

    assert.equal(ArticleCode.normalize('  b75806  '), 'B75806')
    assert.isNull(ArticleCode.normalize('   '))
  })

  test('ModelSetupService duplicates processes and defects additively without overwriting', async ({
    assert,
  }) => {
    const source = await Model.create({ name: 'SOURCE MODEL', isActive: true })
    const target = await Model.create({ name: 'TARGET MODEL', isActive: true })
    const area = await Area.create({ name: 'Stitching Test' })
    const ctqType = await CtqType.create({ name: 'CTQ Visual Test' })

    const proc = await ModelProcess.create({
      modelId: source.id,
      areaId: area.id,
      ctqTypeId: ctqType.id,
      name: 'Backstay Stitch',
      qtyCheckDefault: 20,
      isUsp: true,
      sortOrder: 1,
      isActive: true,
    })

    await ProcessDefect.create({
      modelProcessId: proc.id,
      name: 'Skipped Stitch',
      sortOrder: 1,
      isActive: true,
    })

    const firstRun = await ModelSetupService.duplicate(source, target)
    assert.deepEqual(firstRun, {
      processes_created: 1,
      processes_skipped: 0,
      defects_created: 1,
      defects_skipped: 0,
    })

    // Duplikasi kedua harus idempoten (skip yang sudah ada)
    const secondRun = await ModelSetupService.duplicate(source, target)
    assert.deepEqual(secondRun, {
      processes_created: 0,
      processes_skipped: 1,
      defects_created: 0,
      defects_skipped: 1,
    })
  })

  test('DashboardSetting.stored and Setting.set persist cleanly on PostgreSQL', async ({
    assert,
  }) => {
    const dash = await DashboardSetting.stored()
    assert.equal(dash.dailyDefectThreshold, 20)
    assert.equal(dash.weeklyDefectThreshold, 5)
    assert.equal(dash.chartPointWidth, 32)
    assert.deepEqual(
      DashboardWidgets.normalize('summary', ['gauges', 'area_chart', 'trend']),
      ['master_pass_rate', 'daily_pass_rate']
    )

    await Setting.set('rqc_target_sessions', 2)
    assert.equal(await Setting.getValue('rqc_target_sessions', 0), 2)
  })
})
