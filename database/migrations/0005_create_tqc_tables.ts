import { BaseSchema } from '@adonisjs/lucid/schema'

export default class extends BaseSchema {
  async up() {
    this.schema.createTable('tqc_imports', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('user_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('users')
        .onDelete('RESTRICT')
      table.string('file_name', 255).notNullable()
      table.string('status', 20).notNullable()
      table.integer('rows_read').unsigned().notNullable().defaultTo(0)
      table.integer('rows_imported').unsigned().notNullable().defaultTo(0)
      table.integer('rows_created').unsigned().notNullable().defaultTo(0)
      table.integer('rows_skipped').unsigned().notNullable().defaultTo(0)
      table.integer('rows_failed').unsigned().notNullable().defaultTo(0)
      table.integer('defect_qty').unsigned().notNullable().defaultTo(0)
      table.jsonb('header').nullable()
      table.jsonb('mapping').nullable()
      table.jsonb('failed_rows').nullable()
      table.timestamp('imported_at').nullable().index()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })

    this.schema.createTable('tqc_inspections', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('tqc_import_id')
        .unsigned()
        .nullable()
        .references('id')
        .inTable('tqc_imports')
        .onDelete('CASCADE')
      table.date('inspected_date').notNullable()
      table.string('time_start', 8).notNullable().defaultTo('00:00:00')
      table.string('time_end', 8).nullable()
      table
        .bigInteger('cell_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('cells')
        .onDelete('RESTRICT')
      table
        .bigInteger('purchase_order_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('purchase_orders')
        .onDelete('RESTRICT')
        .index()
      table
        .bigInteger('article_id')
        .unsigned()
        .nullable()
        .references('id')
        .inTable('articles')
        .onDelete('RESTRICT')
      table.integer('seq').unsigned().notNullable().defaultTo(0)
      table.string('category', 255).nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(
        ['inspected_date', 'time_start', 'cell_id', 'purchase_order_id', 'article_id', 'seq'],
        'tqc_inspections_row_unique'
      )
      table.index(['inspected_date', 'cell_id'])
    })

    this.schema.createTable('tqc_defects', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('tqc_inspection_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('tqc_inspections')
        .onDelete('CASCADE')
        .index()
      table.string('defect_name', 255).notNullable().index()
      table.string('defect_code', 255).nullable()
      table.integer('qty').unsigned().notNullable().defaultTo(0)
      table.string('origin', 20).notNullable().defaultTo('import').index()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['tqc_inspection_id', 'defect_name'], 'tqc_defects_row_unique')
    })

    this.schema.createTable('tqc_daily_checks', (table) => {
      table.bigIncrements('id')
      table.date('check_date').notNullable()
      table
        .bigInteger('cell_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('cells')
        .onDelete('RESTRICT')
      table
        .bigInteger('model_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('models')
        .onDelete('RESTRICT')
      table.integer('target_per_hour').unsigned().notNullable().defaultTo(120)
      table.integer('hours').unsigned().notNullable().defaultTo(8)
      table.integer('qty_check').unsigned().notNullable().defaultTo(960)
      table.string('origin', 20).notNullable().defaultTo('manual')
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['check_date', 'cell_id', 'model_id'], 'tqc_daily_checks_row_unique')
      table.index(['check_date', 'model_id'])
    })
  }

  async down() {
    this.schema.dropTableIfExists('tqc_daily_checks')
    this.schema.dropTableIfExists('tqc_defects')
    this.schema.dropTableIfExists('tqc_inspections')
    this.schema.dropTableIfExists('tqc_imports')
  }
}
