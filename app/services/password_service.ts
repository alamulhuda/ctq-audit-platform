import bcrypt from 'bcryptjs'

/**
 * Helper hashing & verifikasi password yang kompatibel dengan hash bcrypt Laravel (`$2y$`).
 */
export default class PasswordService {
  static readonly ROUNDS = 12

  static async hash(plain: string): Promise<string> {
    return bcrypt.hash(plain, this.ROUNDS)
  }

  static async verify(plain: string, hashed: string): Promise<boolean> {
    if (!hashed) return false
    // Laravel memakai prefix $2y$; bcryptjs menerima $2a$ / $2b$ (identik secara algoritma)
    const normalized = hashed.startsWith('$2y$') ? `$2b$${hashed.slice(4)}` : hashed
    try {
      return await bcrypt.compare(plain, normalized)
    } catch {
      return false
    }
  }
}
