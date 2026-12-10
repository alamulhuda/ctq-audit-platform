import { BaseSchema } from '@adonisjs/lucid/schema'

export default class extends BaseSchema {
  async up() {
    this.schema.raw(
      'ALTER TABLE "ctq_documents" DROP CONSTRAINT IF EXISTS "ctq_documents_model_id_unique"'
    )
    this.schema.raw(
      'CREATE INDEX IF NOT EXISTS "ctq_documents_model_id_idx" ON "ctq_documents" ("model_id")'
    )
  }

  async down() {
    this.schema.raw('DROP INDEX IF EXISTS "ctq_documents_model_id_idx"')
    this.schema.alterTable('ctq_documents', (table) => {
      table.unique(['model_id'])
    })
  }
}
