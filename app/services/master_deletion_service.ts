import db from '@adonisjs/lucid/services/db'

export type MasterEntity =
  | 'model'
  | 'area'
  | 'cell'
  | 'ctq_type'
  | 'purchase_order'
  | 'article'
  | 'model_process'
  | 'process_defect'
  | 'user'

const BLOCKERS: Record<MasterEntity, Record<string, [string, string]>> = {
  model: {
    'PO': ['purchase_orders', 'model_id'],
    'sesi RQC': ['rqc_inspections', 'model_id'],
    'baris kalender TQC': ['tqc_daily_checks', 'model_id'],
    'penugasan roving': ['model_user', 'model_id'],
  },
  area: {
    'proses model': ['model_processes', 'area_id'],
    'sesi RQC': ['rqc_inspection_areas', 'area_id'],
  },
  cell: {
    'sesi RQC': ['rqc_inspections', 'cell_id'],
    'pemeriksaan TQC': ['tqc_inspections', 'cell_id'],
    'baris kalender TQC': ['tqc_daily_checks', 'cell_id'],
  },
  ctq_type: {
    'proses model': ['model_processes', 'ctq_type_id'],
    'item RQC': ['rqc_items', 'ctq_type_id'],
  },
  purchase_order: {
    'sesi RQC': ['rqc_inspections', 'purchase_order_id'],
    'pemeriksaan TQC': ['tqc_inspections', 'purchase_order_id'],
  },
  article: {
    'PO': ['purchase_orders', 'article_id'],
    'pemeriksaan TQC': ['tqc_inspections', 'article_id'],
  },
  model_process: {
    'item RQC': ['rqc_items', 'model_process_id'],
  },
  process_defect: {
    'defect RQC': ['rqc_item_defects', 'process_defect_id'],
  },
  user: {
    'sesi RQC': ['rqc_inspections', 'user_id'],
    'input RQC': ['rqc_inspections', 'created_by'],
  },
}

/**
 * Cek relasi yang menahan penghapusan master agar tidak melempar error FK 500.
 */
export default class MasterDeletionService {
  static async allowed(entity: MasterEntity, id: number): Promise<boolean> {
    return (await this.reason(entity, id)) === null
  }

  static async reason(entity: MasterEntity, id: number): Promise<string | null> {
    const usage: string[] = []
    const rules = BLOCKERS[entity] ?? {}

    for (const [label, [table, column]] of Object.entries(rules)) {
      const row = await db.from(table).where(column, id).count('* as total').first()
      const count = Number(row?.total ?? 0)
      if (count > 0) {
        usage.push(`${count} ${label}`)
      }
    }

    if (usage.length === 0) {
      return null
    }

    return `Tidak bisa dihapus: masih dipakai oleh ${usage.join(', ')}.`
  }
}
