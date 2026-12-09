import { BaseSchema } from '@adonisjs/lucid/schema'

export default class extends BaseSchema {
  async up() {
    this.schema.createTable('users', (table) => {
      table.bigIncrements('id')
      table.string('nik', 32).notNullable().unique()
      table.string('name', 255).notNullable()
      table.string('email', 255).notNullable().unique()
      table.timestamp('email_verified_at').nullable()
      table.string('password', 255).notNullable()
      table
        .enum('role', ['roving', 'admin', 'auditor', 'document'])
        .notNullable()
        .defaultTo('roving')
        .index()
      table.boolean('is_active').notNullable().defaultTo(true).index()
      table.boolean('can_access_dashboard').notNullable().defaultTo(true)
      table.boolean('can_access_documents').notNullable().defaultTo(true)
      table.string('remember_token', 100).nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })

    this.schema.createTable('password_reset_tokens', (table) => {
      table.string('email', 255).primary()
      table.string('token', 255).notNullable()
      table.timestamp('created_at').nullable()
    })

    this.schema.createTable('activity_log', (table) => {
      table.bigIncrements('id')
      table.string('log_name', 255).nullable().index()
      table.text('description').notNullable()
      table.string('subject_type', 255).nullable()
      table.bigInteger('subject_id').unsigned().nullable()
      table.string('event', 255).nullable()
      table.string('causer_type', 255).nullable()
      table.bigInteger('causer_id').unsigned().nullable()
      table.jsonb('properties').nullable()
      table.uuid('batch_uuid').nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.index(['subject_type', 'subject_id'], 'activity_log_subject_idx')
      table.index(['causer_type', 'causer_id'], 'activity_log_causer_idx')
    })

    this.schema.createTable('notifications', (table) => {
      table.uuid('id').primary()
      table.string('type', 255).notNullable()
      table.string('notifiable_type', 255).notNullable()
      table.bigInteger('notifiable_id').unsigned().notNullable()
      table.text('data').notNullable()
      table.timestamp('read_at').nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.index(['notifiable_type', 'notifiable_id'], 'notifications_notifiable_idx')
    })

    this.schema.createTable('settings', (table) => {
      table.string('key', 255).primary()
      table.jsonb('value').nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })

    this.schema.createTable('dashboard_settings', (table) => {
      table.bigIncrements('id')
      table.decimal('daily_defect_threshold', 5, 2).notNullable().defaultTo(20)
      table.decimal('weekly_defect_threshold', 5, 2).notNullable().defaultTo(5)
      table.integer('chart_point_width').unsigned().notNullable().defaultTo(32)
      table.integer('top_defect_limit').unsigned().notNullable().defaultTo(10)
      table.integer('findings_limit').unsigned().notNullable().defaultTo(20)
      table.integer('panel_row_limit').unsigned().notNullable().defaultTo(6)
      table.jsonb('summary_widgets').nullable()
      table.jsonb('rqc_widgets').nullable()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })
  }

  async down() {
    this.schema.dropTableIfExists('dashboard_settings')
    this.schema.dropTableIfExists('settings')
    this.schema.dropTableIfExists('notifications')
    this.schema.dropTableIfExists('activity_log')
    this.schema.dropTableIfExists('password_reset_tokens')
    this.schema.dropTableIfExists('users')
  }
}
