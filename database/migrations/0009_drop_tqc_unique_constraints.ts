import { BaseSchema } from '@adonisjs/lucid/schema'

export default class extends BaseSchema {
  async up() {
    this.schema.raw(
      'ALTER TABLE "tqc_inspections" DROP CONSTRAINT IF EXISTS "tqc_inspections_row_unique"'
    )
    this.schema.raw('DROP INDEX IF EXISTS "tqc_inspections_row_unique"')
    this.schema.raw(
      'CREATE INDEX IF NOT EXISTS "tqc_inspections_row_idx" ON "tqc_inspections" ("inspected_date", "time_start", "cell_id", "purchase_order_id", "article_id", "seq")'
    )

    this.schema.raw(
      'ALTER TABLE "tqc_defects" DROP CONSTRAINT IF EXISTS "tqc_defects_row_unique"'
    )
    this.schema.raw('DROP INDEX IF EXISTS "tqc_defects_row_unique"')
    this.schema.raw(
      'CREATE INDEX IF NOT EXISTS "tqc_defects_row_idx" ON "tqc_defects" ("tqc_inspection_id", "defect_name")'
    )
  }

  async down() {
    this.schema.raw('DROP INDEX IF EXISTS "tqc_defects_row_idx"')
    this.schema.alterTable('tqc_defects', (table) => {
      table.unique(['tqc_inspection_id', 'defect_name'], 'tqc_defects_row_unique')
    })

    this.schema.raw('DROP INDEX IF EXISTS "tqc_inspections_row_idx"')
    this.schema.alterTable('tqc_inspections', (table) => {
      table.unique(
        ['inspected_date', 'time_start', 'cell_id', 'purchase_order_id', 'article_id', 'seq'],
        'tqc_inspections_row_unique'
      )
    })
  }
}
