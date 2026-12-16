import { expect, type Page } from '@playwright/test'

// Logged in, the admin pages and Log out are in the account menu (the avatar
// button in the header), not in the main nav.

/** Opens the account menu and returns it. */
export async function openAccountMenu(page: Page) {
  await page.getByTestId('account-menu').click()
  const menu = page.getByRole('menu')
  await expect(menu).toBeVisible()
  return menu
}

/** Opens an admin page (Import, Ops, Audit log, Users) from the account menu. */
export async function goToAdminPage(page: Page, name: string) {
  const menu = await openAccountMenu(page)
  await menu.getByRole('menuitem', { name }).click()
}

export async function logOut(page: Page) {
  const menu = await openAccountMenu(page)
  await menu.getByRole('menuitem', { name: 'Log out' }).click()
}

/** The admin pages the account menu offers, in order. Closes the menu again. */
export async function adminPagesInMenu(page: Page): Promise<string[]> {
  const menu = await openAccountMenu(page)
  const names = (await menu.getByRole('menuitem').allInnerTexts()).map(t => t.trim())
  await page.keyboard.press('Escape')
  await expect(menu).toBeHidden()
  return names.filter(n => ['Import', 'Ops', 'Audit log', 'Users'].includes(n))
}
