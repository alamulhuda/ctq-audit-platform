/**
 * Script migrasi data MySQL (Laravel lama) -> PostgreSQL (AdonisJS v6).
 *
 * Prasyarat:
 *   1. Migration PostgreSQL sudah dijalankan: `node ace migration:run`
 *   2. Paket `mysql2` tersedia (jalankan sekali: `npm install --no-save mysql2`)
 *
 * Penggunaan:
 *   MYSQL_HOST=127.0.0.1 MYSQL_PORT=3306 MYSQL_USER=root MYSQL_PASSWORD= MYSQL_DATABASE=ctq_audit \
 *   PG_HOST=127.0.0.1 PG_PORT=5432 PG_USER=alamulhuda PG_PASSWORD= PG_DATABASE=ctq_audit \
 *   node scripts/migrate_mysql_to_pg.mjs [--truncate]
 */

import pg from 'pg'

const TABLES_IN_ORDER = [
  // 1. Core & System
  { name: 'users', pk: 'id', hasSerial: true },
  { name: 'password_reset_tokens', pk: 'email', hasSerial: false },
  { name: 'settings', pk: 'key', hasSerial: false },
  { name: 'dashboard_settings', pk: 'id', hasSerial: true },

  // 2. Master & Setup
  { name: 'models', pk: 'id', hasSerial: true },
  { name: 'areas', pk: 'id', hasSerial: true },
  { name: 'cells', pk: 'id', hasSerial: true },
  { name: 'ctq_types', pk: 'id', hasSerial: true },
  { name: 'articles', pk: 'id', hasSerial: true },
  { name: 'purchase_orders', pk: 'id', hasSerial: true },
  { name: 'usp_groups', pk: 'id', hasSerial: true },
  { name: 'usp_group_tqc_defects', pk: 'id', hasSerial: true },
  { name: 'model_processes', pk: 'id', hasSerial: true },
  { name: 'process_defects', pk: 'id', hasSerial: true },

  // 3. Pivots
  { name: 'model_user', pk: 'id', hasSerial: true },
  { name: 'model_cell', pk: 'id', hasSerial: true },
  { name: 'article_model', pk: 'id', hasSerial: true },

  // 4. RQC
  { name: 'rqc_inspections', pk: 'id', hasSerial: true },
  { name: 'rqc_inspection_areas', pk: 'id', hasSerial: true },
  { name: 'rqc_items', pk: 'id', hasSerial: true },
  { name: 'rqc_item_defects', pk: 'id', hasSerial: true },

  // 5. TQC
  { name: 'tqc_imports', pk: 'id', hasSerial: true },
  { name: 'tqc_inspections', pk: 'id', hasSerial: true },
  { name: 'tqc_defects', pk: 'id', hasSerial: true },
  { name: 'tqc_daily_checks', pk: 'id', hasSerial: true },

  // 6. CTQ Documents
  { name: 'ctq_documents', pk: 'id', hasSerial: true },
  { name: 'ctq_document_points', pk: 'id', hasSerial: true },
  { name: 'ctq_document_attachments', pk: 'id', hasSerial: true },

  // 7. Logs & Notifications
  { name: 'activity_log', pk: 'id', hasSerial: true },
  { name: 'notifications', pk: 'id', hasSerial: false },
]

const BOOLEAN_COLUMNS = new Set([
  'is_active',
  'can_access_dashboard',
  'can_access_documents',
  'is_usp',
  'is_image',
])

const JSONB_COLUMNS = new Set([
  'value',
  'properties',
  'summary_widgets',
  'rqc_widgets',
  'header',
  'mapping',
  'failed_rows',
  'articles',
])

function normalizeValue(col, val) {
  if (val === null || val === undefined) {
    return null
  }
  if (BOOLEAN_COLUMNS.has(col)) {
    return Boolean(Number(val))
  }
  if (JSONB_COLUMNS.has(col)) {
    if (typeof val === 'string') {
      return val
    }
    return JSON.stringify(val)
  }
  return val
}

async function main() {
  let mysql
  try {
    mysql = await import('mysql2/promise')
  } catch {
    console.error('Paket `mysql2` belum terpasang. Jalankan: npm install --no-save mysql2')
    process.exit(1)
  }

  const shouldTruncate = process.argv.includes('--truncate')

  const mysqlConn = await mysql.createConnection({
    host: process.env.MYSQL_HOST || '127.0.0.1',
    port: Number(process.env.MYSQL_PORT || 3306),
    user: process.env.MYSQL_USER || 'root',
    password: process.env.MYSQL_PASSWORD || '',
    database: process.env.MYSQL_DATABASE || 'ctq_audit',
    dateStrings: true,
  })

  const pgClient = new pg.Client({
    host: process.env.PG_HOST || process.env.DB_HOST || '127.0.0.1',
    port: Number(process.env.PG_PORT || process.env.DB_PORT || 5432),
    user: process.env.PG_USER || process.env.DB_USER || 'alamulhuda',
    password: process.env.PG_PASSWORD ?? process.env.DB_PASSWORD ?? '',
    database: process.env.PG_DATABASE || process.env.DB_DATABASE || 'ctq_audit',
  })

  await pgClient.connect()

  try {
    await pgClient.query('BEGIN')

    if (shouldTruncate) {
      const names = TABLES_IN_ORDER.map((t) => `"${t.name}"`).join(', ')
      console.log('Mengosongkan tabel target PostgreSQL (--truncate)...')
      await pgClient.query(`TRUNCATE TABLE ${names} RESTART IDENTITY CASCADE`)
    }

    for (const table of TABLES_IN_ORDER) {
      // Ambil daftar kolom target dari PostgreSQL agar kolom lama yg sudah dihapus tidak ikut
      const colRes = await pgClient.query(
        `SELECT column_name FROM information_schema.columns
         WHERE table_schema = 'public' AND table_name = $1
         ORDER BY ordinal_position`,
        [table.name]
      )
      const pgCols = new Set(colRes.rows.map((r) => r.column_name))

      // Cek apakah tabel ada di MySQL
      const [existsRows] = await mysqlConn.query(`SHOW TABLES LIKE ?`, [table.name])
      if (!existsRows.length) {
        console.log(`[SKIP] ${table.name} (tidak ada di MySQL)`)
        continue
      }

      const [rows] = await mysqlConn.query(`SELECT * FROM \`${table.name}\``)
      if (!rows.length) {
        console.log(`[OK]   ${table.name}: 0 baris`)
        continue
      }

      const cols = Object.keys(rows[0]).filter((c) => pgCols.has(c))
      const colList = cols.map((c) => `"${c}"`).join(', ')

      const BATCH_SIZE = 500
      for (let i = 0; i < rows.length; i += BATCH_SIZE) {
        const chunk = rows.slice(i, i + BATCH_SIZE)
        const values = []
        const placeholders = chunk.map((row, rowIdx) => {
          const rowPlaceholders = cols.map((col, colIdx) => {
            values.push(normalizeValue(col, row[col]))
            return `$${rowIdx * cols.length + colIdx + 1}`
          })
          return `(${rowPlaceholders.join(', ')})`
        })

        await pgClient.query(
          `INSERT INTO "${table.name}" (${colList}) VALUES ${placeholders.join(', ')} ON CONFLICT DO NOTHING`,
          values
        )
      }

      if (table.hasSerial) {
        await pgClient.query(
          `SELECT setval(
            pg_get_serial_sequence($1, $2),
            COALESCE((SELECT MAX("${table.pk}") FROM "${table.name}"), 1),
            (SELECT MAX("${table.pk}") IS NOT NULL FROM "${table.name}")
          )`,
          [table.name, table.pk]
        )
      }

      console.log(`[OK]   ${table.name}: ${rows.length} baris dimigrasi`)
    }

    await pgClient.query('COMMIT')
    console.log('\nMigrasi data MySQL -> PostgreSQL selesai!')
  } catch (err) {
    await pgClient.query('ROLLBACK')
    console.error('Migrasi gagal, transaksi di-rollback:', err)
    process.exitCode = 1
  } finally {
    await mysqlConn.end()
    await pgClient.end()
  }
}

main()
