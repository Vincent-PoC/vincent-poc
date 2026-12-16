import { expect, type Page } from '@playwright/test'

// Logged in, the admin pages follow the public pages in the main nav; the
// account menu (the avatar button in the header) holds who is logged in,
// Change password and Log out.

const ADMIN_LINKS = ['Data management', 'Ops', 'Audit log', 'Users']

/** Opens the account menu and returns it. */
export async function openAccountMenu(page: Page) {
  await page.getByTestId('account-menu').click()
  const menu = page.getByRole('menu')
  await expect(menu).toBeVisible()
  return menu
}

/** Opens an admin page (Data management, Ops, Audit log, Users) from the main nav. */
export async function goToAdminPage(page: Page, name: string) {
  await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name, exact: true }).click()
}

export async function logOut(page: Page) {
  const menu = await openAccountMenu(page)
  await menu.getByRole('menuitem', { name: 'Log out' }).click()
}

/** The admin pages the main nav offers, in order. */
export async function adminPagesInNav(page: Page): Promise<string[]> {
  const nav = page.getByRole('navigation', { name: 'Main' })
  await expect(nav).toBeVisible()
  const names = (await nav.getByRole('link').allInnerTexts()).map(t => t.trim())
  return names.filter(n => ADMIN_LINKS.includes(n))
}
