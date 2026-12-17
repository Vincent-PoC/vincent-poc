import { describe, expect, it } from 'vitest'
import { ADMIN_PAGE_ORDER, ADMIN_PAGES, CONFIRM_WORD, DEFAULT_ADMIN_PAGES, describePages, pagesChanged } from '~/utils/adminPages'

describe('admin pages', () => {
  it('names the pages in nav order, whatever order they come in', () => {
    expect(describePages(['ops', 'imports'])).toBe('Data management, Ops')
    expect(describePages(['ops'])).toBe('Ops')
    expect(describePages(['users', 'audit', 'imports'])).toBe('Data management, Audit log, Users')
    expect(describePages([])).toBe('No pages')
  })

  it('sees a change only when the set differs', () => {
    expect(pagesChanged(['imports', 'ops'], ['ops', 'imports'])).toBe(false)
    expect(pagesChanged(['imports', 'ops'], ['imports'])).toBe(true)
  })

  it('matches the API: all four pages can be given, Data management by default, CONFIRM to change', () => {
    expect(ADMIN_PAGE_ORDER).toEqual(['imports', 'ops', 'audit', 'users'])
    expect(DEFAULT_ADMIN_PAGES).toEqual(['imports'])
    expect(CONFIRM_WORD).toBe('CONFIRM')
    for (const page of ADMIN_PAGE_ORDER) expect(ADMIN_PAGES[page].to).toMatch(/^\/admin/)
  })
})
