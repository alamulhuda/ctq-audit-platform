import crypto from 'node:crypto'
import fs from 'node:fs/promises'
import path from 'node:path'
import app from '@adonisjs/core/services/app'
import type { MultipartFile } from '@adonisjs/core/bodyparser'

/**
 * Service penyimpanan file lokal yang aman (anti path traversal) untuk foto defect,
 * foto action plan, foto model, dan lampiran CTQ Document.
 */
export default class StorageService {
  static rootDir(): string {
    return app.makePath('storage/uploads')
  }

  /**
   * Resolve relative path di dalam root storage; mengembalikan null jika path mencoba keluar root.
   */
  static resolveSafePath(relativePath: string): string | null {
    const cleaned = relativePath.replace(/^\/+/, '').replace(/\\/g, '/')
    if (!cleaned || cleaned.includes('\0')) {
      return null
    }
    const root = path.resolve(this.rootDir())
    const resolved = path.resolve(root, cleaned)
    if (resolved !== root && !resolved.startsWith(`${root}${path.sep}`)) {
      return null
    }
    return resolved
  }

  /**
   * Resolve path sekaligus mengembalikan path relatif kanonik (tanpa ./ atau ../)
   * untuk pengecekan otorisasi berbasis folder.
   */
  static resolveSafeRelative(
    relativePath: string
  ): { resolved: string; normalizedRelative: string } | null {
    const resolved = this.resolveSafePath(relativePath)
    if (!resolved) {
      return null
    }
    const root = path.resolve(this.rootDir())
    const normalizedRelative = path.relative(root, resolved).replace(/\\/g, '/')
    if (!normalizedRelative || normalizedRelative.startsWith('..') || path.isAbsolute(normalizedRelative)) {
      return null
    }
    return { resolved, normalizedRelative }
  }

  static async storeUpload(file: MultipartFile, folder: string): Promise<string> {
    const safeFolder = folder.replace(/^\/+|\/+$/g, '').replace(/\.\./g, '')
    const targetDir = this.resolveSafePath(safeFolder)
    if (!targetDir) {
      throw new Error('Folder penyimpanan tidak valid.')
    }

    await fs.mkdir(targetDir, { recursive: true })
    const ext = (file.extname || 'bin').toLowerCase().replace(/[^a-z0-9]/g, '')
    const fileName = `${crypto.randomUUID()}.${ext || 'bin'}`
    await file.move(targetDir, { name: fileName, overwrite: true })

    return `${safeFolder}/${fileName}`
  }

  static async deleteIfExists(relativePath: string | null | undefined): Promise<void> {
    if (!relativePath) return
    const resolved = this.resolveSafePath(relativePath)
    if (!resolved) return
    try {
      await fs.unlink(resolved)
    } catch {
      // Abaikan jika file sudah tidak ada
    }
  }

  static async exists(relativePath: string | null | undefined): Promise<boolean> {
    if (!relativePath) return false
    const resolved = this.resolveSafePath(relativePath)
    if (!resolved) return false
    try {
      const stat = await fs.stat(resolved)
      return stat.isFile()
    } catch {
      return false
    }
  }

  static publicUrl(relativePath: string | null | undefined): string | null {
    if (!relativePath) return null
    const cleaned = relativePath.replace(/^\/+/, '')
    return `/storage/${cleaned}`
  }
}
