import { BaseSchema } from '@adonisjs/lucid/schema'

export default class extends BaseSchema {
  async up() {
    this.schema.createTable('model_user', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('user_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('users')
        .onDelete('CASCADE')
      table
        .bigInteger('model_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('models')
        .onDelete('RESTRICT')
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['user_id', 'model_id'])
    })

    this.schema.createTable('model_cell', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('model_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('models')
        .onDelete('CASCADE')
      table
        .bigInteger('cell_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('cells')
        .onDelete('CASCADE')
      table.boolean('is_active').notNullable().defaultTo(true)
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()

      table.unique(['model_id', 'cell_id'])
    })

    this.schema.createTable('article_model', (table) => {
      table.bigIncrements('id')
      table
        .bigInteger('article_id')
        .unsigned()
        .notNullable()
        .unique()
        .references('id')
        .inTable('articles')
        .onDelete('CASCADE')
      table
        .bigInteger('model_id')
        .unsigned()
        .notNullable()
        .references('id')
        .inTable('models')
        .onDelete('CASCADE')
        .index()
      table.timestamp('created_at').nullable()
      table.timestamp('updated_at').nullable()
    })
  }

  async down() {
    this.schema.dropTableIfExists('article_model')
    this.schema.dropTableIfExists('model_cell')
    this.schema.dropTableIfExists('model_user')
  }
}
