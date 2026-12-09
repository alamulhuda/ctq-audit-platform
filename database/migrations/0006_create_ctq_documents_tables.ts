import { BaseSchema } from '@adonisjs/lucid/schema'

export default class extends BaseSchema {
  async up() {
    this.schema.createTable('ctq_documents', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('model_id')
        .unsigned()
        .notNullable()
        .unique()
        .references('id')
        .inTable('models')
        .onDelete('CASCADE')
      table.jsonb('articles').nullable()
      table.string('development_season', 100).nullable()
      table.string('audit_reference_id', 100).nullable()
      table.string('standard_code', 120).nullable()
      table.string('audit_gate', 120).nullable()
      table.string('overall_status', 20).notNullable().defaultTo('DRAFT')
      table.string('public_token', 64).notNullable().unique()
      table
        .bigInteger('created_by')
        .unsigned()
        .nullable()
        .references('id')
        .inTable('users')
        .onDelete('SET NULL')
      table
        .bigInteger('updated_by')
        .unsigned()
        .nullable()
        .references('id')
        .inTable('users')
        .onDelete('SET NULL')
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })

    this.schema.createTable('ctq_document_points', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('ctq_document_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('ctq_documents')
        .onDelete('CASCADE')
      table.integer('point_number').unsigned().notNullable().defaultTo(1)
      table.string('title', 255).notNullable()
      table.text('criteria').nullable()
      table.string('result', 16).notNullable().defaultTo('YES')
      table.integer('sort_order').unsigned().notNullable().defaultTo(0)
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.index(['ctq_document_id', 'sort_order', 'point_number'], 'ctq_doc_points_order_idx')
    })

    this.schema.createTable('ctq_document_attachments', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('ctq_document_point_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('ctq_document_points')
        .onDelete('CASCADE')
      table.string('label', 255).notNullable()
      table.string('document_code', 100).nullable()
      table.text('description').nullable()
      table.string('file_path', 255).notNullable()
      table.string('original_name', 255).notNullable()
      table.string('mime_type', 150).nullable()
      table.bigInteger('file_size').unsigned().notNullable().defaultTo(0)
      table.boolean('is_image').notNullable().defaultTo(false)
      table.string('public_token', 64).notNullable().unique()
      table.integer('sort_order').unsigned().notNullable().defaultTo(0)
      table
        .bigInteger('uploaded_by')
        .unsigned()
        .nullable()
        .references('id')
        .inTable('users')
        .onDelete('SET NULL')
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.index(['ctq_document_point_id', 'sort_order'], 'ctq_doc_attachments_order_idx')
    })
  }

  async down() {
    this.schema.dropTableIfExists('ctq_document_attachments')
    this.schema.dropTableIfExists('ctq_document_points')
    this.schema.dropTableIfExists('ctq_documents')
  }
}
