import { BaseSeeder } from '@adonisjs/lucid/seeders'
import User from '#models/user'
import PasswordService from '#services/password_service'

export default class DevAdminSeeder extends BaseSeeder {
  async run() {
    const existing = await User.query().where('email', 'admin@ctq.local').first()
    if (existing) return

    await User.create({
      nik: 'ADMIN001',
      name: 'Admin CTQ',
      email: 'admin@ctq.local',
      password: await PasswordService.hash('password123'),
      role: 'admin',
      isActive: true,
      canAccessDashboard: true,
      canAccessDocuments: true,
    })
  }
}
