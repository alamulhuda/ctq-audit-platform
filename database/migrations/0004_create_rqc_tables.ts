import { BaseSchema } from '@adonisjs/lucid/schema'

export default class extends BaseSchema {
  async up() {
    this.schema.createTable('rqc_inspections', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('user_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('users')
        .onDelete('RESTRICT')
      table
        .bigInteger('created_by')
        .unsigned()
        .nullable()
        .references('id')
        .inTable('users')
        .onDelete('SET NULL')
      table.date('inspected_date').notNullable()
      table.string('checking_time', 20).notNullable()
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
      table
        .bigInteger('purchase_order_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('purchase_orders')
        .onDelete('RESTRICT')
      // Legacy nullable column (multi-area disimpan di rqc_inspection_areas)
      table.bigInteger('area_id').unsigned().nullable()
      table.text('note').nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(
        ['user_id', 'inspected_date', 'checking_time', 'cell_id'],
        'rqc_inspections_slot_unique'
      )
      table.index(['inspected_date', 'cell_id', 'model_id'])
    })

    this.schema.createTable('rqc_inspection_areas', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('rqc_inspection_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('rqc_inspections')
        .onDelete('CASCADE')
      table
        .bigInteger('area_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('areas')
        .onDelete('RESTRICT')
        .index()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['rqc_inspection_id', 'area_id'])
    })

    this.schema.createTable('rqc_items', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('rqc_inspection_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('rqc_inspections')
        .onDelete('CASCADE')
      table
        .bigInteger('model_process_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('model_processes')
        .onDelete('RESTRICT')
      table
        .bigInteger('ctq_type_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('ctq_types')
        .onDelete('RESTRICT')
      table.integer('qty_check').unsigned().notNullable().defaultTo(20)
      table.integer('qty_defect').unsigned().notNullable().defaultTo(0)
      table.string('photo', 255).nullable()
      table.text('action_plan').nullable()
      table.string('photo_action_plan', 255).nullable()
      table.string('stop_line_duration', 255).nullable()
      table.text('root_cause').nullable()
      table.text('corrective').nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['rqc_inspection_id', 'model_process_id'])
      table.index(['model_process_id', 'ctq_type_id'])
    })

    this.schema.createTable('rqc_item_defects', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('rqc_item_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('rqc_items')
        .onDelete('CASCADE')
      table
        .bigInteger('process_defect_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('process_defects')
        .onDelete('RESTRICT')
      table.integer('qty').unsigned().notNullable().defaultTo(0)
      table.string('photo', 255).nullable()
      table.text('action_plan').nullable()
      table.string('photo_action_plan', 255).nullable()
      table.string('stop_line_duration', 255).nullable()
      table.text('root_cause').nullable()
      table.text('corrective').nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['rqc_item_id', 'process_defect_id'])
    })
  }

  async down() {
    this.schema.dropTableIfExists('rqc_item_defects')
    this.schema.dropTableIfExists('rqc_items')
    this.schema.dropTableIfExists('rqc_inspection_areas')
    this.schema.dropTableIfExists('rqc_inspections')
  }
}
