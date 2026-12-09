import db from '@adonisjs/lucid/services/db'
import Model from '#models/model'
import ModelProcess from '#models/model_process'
import ProcessDefect from '#models/process_defect'

export interface DuplicateSetupStats {
  processes_created: number
  processes_skipped: number
  defects_created: number
  defects_skipped: number
}

/**
 * Menyalin setup proses + defect dari satu model ke model lain secara additive.
 */
export default class ModelSetupService {
  static async duplicate(source: Model, target: Model): Promise<DuplicateSetupStats> {
    return db.transaction(async (trx) => {
      let processesCreated = 0
      let processesSkipped = 0
      let defectsCreated = 0
      let defectsSkipped = 0

      const processes = await ModelProcess.query({ client: trx })
        .where('model_id', source.id)
        .preload('defects', (q) => q.orderBy('sort_order', 'asc').orderBy('name', 'asc'))
        .orderBy('sort_order', 'asc')
        .orderBy('name', 'asc')

      for (const proc of processes) {
        let copy = await ModelProcess.query({ client: trx })
          .where('model_id', target.id)
          .where('area_id', proc.areaId)
          .where('name', proc.name)
          .first()

        if (!copy) {
          copy = await ModelProcess.create(
            {
              modelId: target.id,
              areaId: proc.areaId,
              ctqTypeId: proc.ctqTypeId,
              name: proc.name,
              qtyCheckDefault: proc.qtyCheckDefault,
              isUsp: proc.isUsp,
              sortOrder: proc.sortOrder,
              isActive: proc.isActive,
            },
            { client: trx }
          )
          processesCreated += 1
        } else {
          processesSkipped += 1
        }

        for (const defect of proc.defects) {
          const existingDefect = await ProcessDefect.query({ client: trx })
            .where('model_process_id', copy.id)
            .where('name', defect.name)
            .first()

          if (!existingDefect) {
            await ProcessDefect.create(
              {
                modelProcessId: copy.id,
                name: defect.name,
                sortOrder: defect.sortOrder,
                isActive: defect.isActive,
              },
              { client: trx }
            )
            defectsCreated += 1
          } else {
            defectsSkipped += 1
          }
        }
      }

      return {
        processes_created: processesCreated,
        processes_skipped: processesSkipped,
        defects_created: defectsCreated,
        defects_skipped: defectsSkipped,
      }
    })
  }
}
