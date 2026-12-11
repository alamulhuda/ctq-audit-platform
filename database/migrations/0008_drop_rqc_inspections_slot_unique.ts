import { BaseSchema } from '@adonisjs/lucid/schema'

export default class extends BaseSchema {
  async up() {
    this.schema.raw(
      'ALTER TABLE "rqc_inspections" DROP CONSTRAINT IF EXISTS "rqc_inspections_slot_unique"'
    )
    this.schema.raw('DROP INDEX IF EXISTS "rqc_inspections_slot_unique"')
    this.schema.raw(
      'CREATE INDEX IF NOT EXISTS "rqc_inspections_slot_idx" ON "rqc_inspections" ("user_id", "inspected_date", "checking_time", "cell_id")'
    )
  }

  async down() {
    this.schema.raw('DROP INDEX IF EXISTS "rqc_inspections_slot_idx"')
    this.schema.alterTable('rqc_inspections', (table) => {
      table.unique(
        ['user_id', 'inspected_date', 'checking_time', 'cell_id'],
        'rqc_inspections_slot_unique'
      )
    })
  }
}
