import { expect, test } from '@playwright/test'
import { adminPagesInNav, goToAdminPage, logOut, openAccountMenu } from './account'

// More admin accounts and the pages each may open. Needs the seeded main admin (E2E_ADMIN_EMAIL /
// E2E_ADMIN_PASSWORD); skipped without it. The main admin logs in once (the
// API allows five log-ins a minute per account); the new admin works in a
// second browser context.

const email = process.env.E2E_ADMIN_EMAIL
const password = process.env.E2E_ADMIN_PASSWORD

test('the main admin adds an admin, changes the pages they can open, then disables the account', async ({ page, browser }) => {
  test.skip(!email || !password, 'E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD not set')

  const newEmail = `e2e-admin-${Date.now()}@example.test`
  const newPassword = 'a long first password'

  await page.goto('/admin')
  await page.getByLabel('Email').fill(email!)
  await page.getByLabel('Password', { exact: true }).fill(password!)
  await page.getByRole('button', { name: 'Log in' }).click()
  // The main admin has every admin page; their password is ADMIN_PASSWORD, so nothing to change it with here.
  const menu = await openAccountMenu(page)
  await expect(page.getByTestId('signed-in')).toContainText('Main admin')
  await expect(menu.getByRole('menuitem', { name: 'Change password' })).toHaveCount(0)
  await page.keyboard.press('Escape')
  expect(await adminPagesInNav(page)).toEqual(['Data management', 'Ops', 'Audit log', 'Users'])
  await goToAdminPage(page, 'Users')
  await expect(page.getByRole('heading', { name: 'Users', level: 1 })).toBeVisible()
  await expect(page.getByTestId('users-table')).toContainText('Main admin')

  // Add an admin; a too-short password is refused first.
  await page.getByRole('button', { name: 'Add admin' }).first().click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Name').fill('E2E Admin')
  await dialog.getByLabel('Email').fill(newEmail)
  await dialog.getByLabel('Password', { exact: true }).fill('short')
  await dialog.getByRole('button', { name: 'Add admin' }).click()
  await expect(dialog).toContainText('must be at least 12 characters')
  await dialog.getByLabel('Password', { exact: true }).fill(newPassword)
  await dialog.getByRole('button', { name: 'Add admin' }).click()
  await expect(page.getByTestId('users-notice')).toContainText(`can now log in as ${newEmail}`)
  const row = page.getByTestId('users-table').getByRole('row').filter({ hasText: newEmail })
  // A new admin gets Data management unless the main admin chooses otherwise.
  await expect(row).toContainText('Data management')
  await expect(row).not.toContainText('Ops')
  await expect(row).toContainText('Active')

  // The new admin: Data management only, no Ops, no Audit log and no Users.
  const other = await browser.newContext()
  const second = await other.newPage()
  await second.goto('/admin')
  await second.getByLabel('Email').fill(newEmail)
  await second.getByLabel('Password', { exact: true }).fill(newPassword)
  await second.getByRole('button', { name: 'Log in' }).click()
  await expect(second.getByRole('heading', { name: 'Data management', level: 1 })).toBeVisible()
  await openAccountMenu(second)
  await expect(second.getByTestId('signed-in')).toContainText(newEmail)
  await second.keyboard.press('Escape')
  expect(await adminPagesInNav(second)).toEqual(['Data management'])
  // Typing the address does not help: back to the Data management page.
  await second.goto('/admin/ops')
  await expect(second).toHaveURL(/\/admin$/)
  await second.goto('/admin/users')
  await expect(second).toHaveURL(/\/admin$/)
  await second.goto('/admin/audit')
  await expect(second).toHaveURL(/\/admin$/)

  // The new admin changes their own password; the current one has to be right.
  const changedPassword = 'a long second password'
  await (await openAccountMenu(second)).getByRole('menuitem', { name: 'Change password' }).click()
  const own = second.getByRole('dialog')
  await own.getByLabel('Current password').fill('not my password')
  await own.getByLabel('New password', { exact: true }).fill(changedPassword)
  await own.getByLabel('New password again').fill(changedPassword)
  await own.getByTestId('save-password').click()
  await expect(own.getByRole('alert')).toContainText('current password is not right')
  await own.getByLabel('Current password').fill(newPassword)
  await own.getByTestId('save-password').click()
  await expect(own.getByTestId('password-changed')).toBeVisible()
  await own.getByRole('button', { name: 'Done' }).click()

  // The main admin gives Ops and Users and takes Data management away: saving needs CONFIRM typed.
  await row.getByRole('button', { name: 'Change the pages E2E Admin can open' }).click()
  const pages = page.getByRole('dialog')
  await pages.getByLabel('Ops').check()
  await pages.getByLabel('Users').check()
  await pages.getByLabel('Data management').uncheck()
  await expect(pages.getByTestId('pages-summary')).toContainText('Data management → Ops, Users')
  const save = pages.getByRole('button', { name: 'Save pages' })
  await expect(save).toBeDisabled()
  await pages.getByTestId('pages-confirm').fill('confirm')
  await expect(save).toBeDisabled()
  await pages.getByTestId('pages-confirm').fill('CONFIRM')
  await save.click()
  await expect(page.getByTestId('users-notice')).toContainText('can now open: Ops, Users')
  await expect(row).toContainText('Ops')

  // On their next page load: Ops and Users are there, Data management is not.
  await second.goto('/admin')
  await expect(second.getByTestId('no-import-access')).toContainText('not been given the Data management page')
  expect(await adminPagesInNav(second)).toEqual(['Ops', 'Users'])
  await goToAdminPage(second, 'Ops')
  await expect(second.getByRole('heading', { name: 'Operations', level: 1 })).toBeVisible()
  // With Users they see the accounts, but cannot change the main admin or their own account,
  // and can only give the pages they have.
  await goToAdminPage(second, 'Users')
  const accounts = second.getByTestId('users-table')
  await expect(accounts).toContainText('Main admin')
  await expect(accounts.getByRole('button', { name: /Disable/ })).toHaveCount(0)
  await second.getByRole('button', { name: 'Add admin' }).first().click()
  const addPages = second.getByTestId('add-pages')
  await expect(addPages.getByLabel('Audit log')).toBeDisabled()
  await expect(addPages.getByLabel('Users')).toBeEnabled()
  await second.keyboard.press('Escape')

  // The main admin disables the account: the new admin is signed out.
  await row.getByRole('button', { name: 'Disable E2E Admin' }).click()
  await expect(row).toContainText('Disabled')
  await second.goto('/admin/audit')
  await expect(second.getByRole('heading', { name: 'Log in', level: 1 })).toBeVisible()
  await second.getByLabel('Email').fill(newEmail)
  await second.getByLabel('Password', { exact: true }).fill(changedPassword)
  await second.getByRole('button', { name: 'Log in' }).click()
  await expect(second.getByRole('alert')).toContainText('do not match')
  await other.close()

  // All of it is in the audit log.
  await goToAdminPage(page, 'Audit log')
  const log = page.getByTestId('audit-table')
  await expect(log).toContainText('Admin added')
  await expect(log).toContainText('Access changed')
  await expect(log).toContainText('Admin disabled')
  await expect(log).toContainText('Own password changed')
  await logOut(page)
})

test('an admin is warned after 28 idle minutes and logged out after 30', async ({ page }) => {
  test.skip(!email || !password, 'E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD not set')

  // The page clock is fake so the minutes pass at once; the API keeps real time.
  await page.clock.install()
  await page.goto('/admin')
  await page.getByLabel('Email').fill(email!)
  await page.getByLabel('Password', { exact: true }).fill(password!)
  await page.getByRole('button', { name: 'Log in' }).click()
  await expect(page.getByTestId('account-menu')).toBeVisible()

  // Two minutes before the end: a warning, and staying starts the clock again.
  await page.clock.runFor('28:30')
  const warning = page.getByRole('dialog')
  await expect(warning).toContainText('Still there?')
  await warning.getByTestId('stay-logged-in').click()
  await expect(page.getByText('Still there?')).toBeHidden()

  // Thirty minutes without activity: logged out, with the reason.
  await page.clock.runFor('30:30')
  await expect(page).toHaveURL(/reason=idle/)
  await expect(page.getByTestId('idle-logged-out')).toContainText('30 minutes without activity')
  await expect(page.getByRole('heading', { name: 'Log in', level: 1 })).toBeVisible()
})
