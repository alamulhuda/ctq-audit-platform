import { defineConfig } from '@adonisjs/static'

/**
 * Configuration options to tweak the static files middleware.
 * The complete set of options are documented on the
 * official documentation website.
 *
 * https://docs.adonisjs.com/guides/static-assets
 */
const staticServerConfig = defineConfig({
  enabled: true,
  etag: true,
  lastModified: true,
  dotFiles: 'ignore',
  headers(filePath) {
    if (filePath.includes('/assets/') || filePath.includes('\\assets\\')) {
      return {
        'Cache-Control': 'public, max-age=31536000, immutable',
      }
    }
    if (
      filePath.includes('/icons/') ||
      filePath.includes('\\icons\\') ||
      filePath.includes('/images/') ||
      filePath.includes('\\images\\')
    ) {
      return {
        'Cache-Control': 'public, max-age=86400',
      }
    }
    if (filePath.endsWith('sw.js') || filePath.endsWith('manifest.webmanifest')) {
      return {
        'Cache-Control': 'no-cache',
      }
    }
    return {}
  },
})

export default staticServerConfig
