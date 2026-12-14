import type { AdminPage } from '~/types/api'

/** The admin pages the main admin can give to another admin, in nav order. */
export const ADMIN_PAGES: Record<AdminPage, { label: string, icon: string, to: string, help: string }> = {
  imports: { label: 'Import', icon: 'i-lucide-upload', to: '/admin', help: 'Upload, correct, confirm, discard and roll back imports' },
  audit: { label: 'Audit log', icon: 'i-lucide-scroll-text', to: '/admin/audit', help: 'Read who did what, and when' },
  ops: { label: 'Ops', icon: 'i-lucide-activity', to: '/admin/ops', help: 'CI, tests, load tests, scans, health, and the daily and weekly report' },
}

export const ADMIN_PAGE_ORDER: AdminPage[] = ['imports', 'audit', 'ops']

/** What a new admin gets unless the main admin chooses otherwise (same as the API). */
export const DEFAULT_ADMIN_PAGES: AdminPage[] = ['imports', 'audit']

/** The word to type before changing what an admin can open. */
export const CONFIRM_WORD = 'CONFIRM'

/** "Import, Audit log", or "No pages". */
export function describePages(pages: readonly AdminPage[]): string {
  const names = ADMIN_PAGE_ORDER.filter(p => pages.includes(p)).map(p => ADMIN_PAGES[p].label)
  return names.length ? names.join(', ') : 'No pages'
}

/** True when the two sets of pages differ, whatever the order. */
export function pagesChanged(a: readonly AdminPage[], b: readonly AdminPage[]): boolean {
  return describePages(a) !== describePages(b)
}
