import { describe, expect, it } from 'vitest'
import { ADMIN_PAGE_ORDER, ADMIN_PAGES, CONFIRM_WORD, DEFAULT_ADMIN_PAGES, describePages, pagesChanged } from '~/utils/adminPages'

describe('admin pages', () => {
  it('names the pages in nav order, whatever order they come in', () => {
    expect(describePages(['ops', 'imports'])).toBe('Import, Ops')
    expect(describePages([])).toBe('No pages')
  })

  it('sees a change only when the set differs', () => {
    expect(pagesChanged(['imports', 'audit'], ['audit', 'imports'])).toBe(false)
    expect(pagesChanged(['imports', 'audit'], ['imports'])).toBe(true)
  })

  it('matches the API: three pages, Import and Audit log by default, CONFIRM to change', () => {
    expect(ADMIN_PAGE_ORDER).toEqual(['imports', 'audit', 'ops'])
    expect(DEFAULT_ADMIN_PAGES).toEqual(['imports', 'audit'])
    expect(CONFIRM_WORD).toBe('CONFIRM')
    for (const page of ADMIN_PAGE_ORDER) expect(ADMIN_PAGES[page].to).toMatch(/^\/admin/)
  })
})
