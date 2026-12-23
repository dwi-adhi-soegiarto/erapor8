export default [
  {
    title: 'Pengaturan',
    icon: 'wrench',
    children: [
      {
        title: 'Umum',
        to: 'pengaturan-umum',
        icon: 'gear',
        action: 'read',
        subject: 'Administrator',
      },
      {
        title: 'Akses Pengguna',
        to: 'pengaturan-pengguna',
        icon: 'user-lock',
        action: 'read',
        subject: 'Administrator',
      },
      {
        title: 'Backup/Restore Database',
        to: 'pengaturan-backup-restore',
        icon: 'database',
        action: 'read',
        subject: 'Administrator',
      },
      {
        title: 'Kesehatan & Log Sistem',
        to: 'pengaturan-kesehatan-sistem',
        icon: 'heart-pulse',
        action: 'read',
        subject: 'Administrator',
      },
      {
        title: 'Audit & Perubahan Nilai',
        to: 'pengaturan-audit-log',
        icon: 'clipboard-list',
        action: 'read',
        subject: 'Administrator',
      },
    ],
  },
  {
    icon: 'laptop-code',
    to: 'changelog',
    title: 'Daftar Perubahan',
    subject: 'Administrator',
    action: 'read',
  },
  {
    icon: 'terminal',
    to: 'check-update',
    title: 'Cek Pembaharuan',
    subject: 'Administrator',
    action: 'read',
  },
]
