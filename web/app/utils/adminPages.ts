import type { AdminPage } from '~/types/api'

/** The admin pages an admin can be given, in nav order. The main admin has them all. */
export const ADMIN_PAGES: Record<AdminPage, { label: string, icon: string, to: string, help: string }> = {
  imports: { label: 'Data management', icon: 'i-lucide-database', to: '/admin', help: 'Upload, correct, confirm, discard and roll back imports, and download the kept Excel files' },
  ops: { label: 'Ops', icon: 'i-lucide-activity', to: '/admin/ops', help: 'CI, tests, load tests, scans, health, and the daily and weekly report' },
  audit: { label: 'Audit log', icon: 'i-lucide-scroll-text', to: '/admin/audit', help: 'Every admin action, with who, when and from where; download as CSV' },
  users: { label: 'Users', icon: 'i-lucide-users', to: '/admin/users', help: 'Add admins, set passwords, disable them, and give them the pages you have yourself' },
}

export const ADMIN_PAGE_ORDER: AdminPage[] = ['imports', 'ops', 'audit', 'users']

/** What a new admin gets unless the main admin chooses otherwise (same as the API). */
export const DEFAULT_ADMIN_PAGES: AdminPage[] = ['imports']

/** The word to type before changing what an admin can open. */
export const CONFIRM_WORD = 'CONFIRM'

/** "Data management, Ops", or "No pages". */
export function describePages(pages: readonly AdminPage[]): string {
  const names = ADMIN_PAGE_ORDER.filter(p => pages.includes(p)).map(p => ADMIN_PAGES[p].label)
  return names.length ? names.join(', ') : 'No pages'
}

/** True when the two sets of pages differ, whatever the order. */
export function pagesChanged(a: readonly AdminPage[], b: readonly AdminPage[]): boolean {
  return describePages(a) !== describePages(b)
}
