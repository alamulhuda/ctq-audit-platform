import { BaseSchema } from '@adonisjs/lucid/schema'

export default class extends BaseSchema {
  async up() {
    this.schema.createTable('models', (table) => {
      table.bigIncrements('id')
      table.string('name', 255).notNullable().unique()
      table.string('photo_path', 255).nullable()
      table.boolean('is_active').notNullable().defaultTo(true).index()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })

    this.schema.createTable('areas', (table) => {
      table.bigIncrements('id')
      table.string('name', 255).notNullable().unique()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })

    this.schema.createTable('cells', (table) => {
      table.bigIncrements('id')
      table.string('name', 255).notNullable()
      table.string('factory', 255).notNullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['name', 'factory'])
    })

    this.schema.createTable('ctq_types', (table) => {
      table.bigIncrements('id')
      table.string('name', 255).notNullable().unique()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })

    this.schema.createTable('articles', (table) => {
      table.bigIncrements('id')
      table.string('code', 255).notNullable().unique()
      table.string('name', 255).nullable()
      table.boolean('is_active').notNullable().defaultTo(true)
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })

    this.schema.createTable('purchase_orders', (table) => {
      table.bigIncrements('id')
      table.string('po_number', 255).notNullable().unique()
      table.string('pwi_no', 255).nullable()
      table
        .bigInteger('model_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('models')
        .onDelete('RESTRICT')
        .index()
      table
        .bigInteger('article_id')
        .unsigned()
        .nullable()
        .references('id')
        .inTable('articles')
        .onDelete('RESTRICT')
      table.string('article', 255).nullable()
      table.integer('qty_order').unsigned().nullable()
      table.string('destination', 255).nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })

    this.schema.createTable('usp_groups', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('model_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('models')
        .onDelete('CASCADE')
      table.string('name', 255).notNullable()
      table.integer('sort_order').unsigned().notNullable().defaultTo(0)
      table.boolean('is_active').notNullable().defaultTo(true)
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['model_id', 'name'])
    })

    this.schema.createTable('usp_group_tqc_defects', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('usp_group_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('usp_groups')
        .onDelete('CASCADE')
      table.string('defect_name', 255).notNullable()
      table.string('defect_code', 255).nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['usp_group_id', 'defect_name'])
    })

    this.schema.createTable('model_processes', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('model_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('models')
        .onDelete('CASCADE')
      table
        .bigInteger('area_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('areas')
        .onDelete('RESTRICT')
      table
        .bigInteger('ctq_type_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('ctq_types')
        .onDelete('RESTRICT')
      table.string('name', 255).notNullable()
      table.integer('qty_check_default').unsigned().notNullable().defaultTo(20)
      table.boolean('is_usp').notNullable().defaultTo(false)
      table
        .bigInteger('usp_group_id')
        .unsigned()
        .nullable()
        .references('id')
        .inTable('usp_groups')
        .onDelete('SET NULL')
      table.integer('sort_order').unsigned().notNullable().defaultTo(0)
      table.boolean('is_active').notNullable().defaultTo(true)
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['model_id', 'area_id', 'name'])
      table.index(['model_id', 'area_id', 'is_active'])
    })

    this.schema.createTable('process_defects', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('model_process_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('model_processes')
        .onDelete('CASCADE')
      table.string('name', 255).notNullable()
      table.integer('sort_order').unsigned().notNullable().defaultTo(0)
      table.boolean('is_active').notNullable().defaultTo(true)
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['model_process_id', 'name'])
    })
  }

  async down() {
    this.schema.dropTableIfExists('process_defects')
    this.schema.dropTableIfExists('model_processes')
    this.schema.dropTableIfExists('usp_group_tqc_defects')
    this.schema.dropTableIfExists('usp_groups')
    this.schema.dropTableIfExists('purchase_orders')
    this.schema.dropTableIfExists('articles')
    this.schema.dropTableIfExists('ctq_types')
    this.schema.dropTableIfExists('cells')
    this.schema.dropTableIfExists('areas')
    this.schema.dropTableIfExists('models')
  }
}
