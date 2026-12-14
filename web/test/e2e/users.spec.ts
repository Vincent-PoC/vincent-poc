import { expect, test } from '@playwright/test'

// More admin accounts. Needs the seeded main admin (E2E_ADMIN_EMAIL /
// E2E_ADMIN_PASSWORD); skipped without it. The main admin logs in once (the
// API allows five log-ins a minute per account); the new admin works in a
// second browser context.

const email = process.env.E2E_ADMIN_EMAIL
const password = process.env.E2E_ADMIN_PASSWORD

test('the main admin adds an admin who cannot see Ops, then disables the account', async ({ page, browser }) => {
  test.skip(!email || !password, 'E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD not set')

  const newEmail = `e2e-admin-${Date.now()}@example.test`
  const newPassword = 'a long first password'

  await page.goto('/admin')
  await page.getByLabel('Email').fill(email!)
  await page.getByLabel('Password').fill(password!)
  await page.getByRole('button', { name: 'Log in' }).click()
  const nav = page.getByRole('navigation')
  await expect(nav.getByRole('link', { name: 'Ops' })).toBeVisible()
  await nav.getByRole('link', { name: 'Users' }).click()
  await expect(page.getByRole('heading', { name: 'Users', level: 1 })).toBeVisible()
  await expect(page.getByTestId('users-table')).toContainText('Main admin')

  // Add an admin; a too-short password is refused first.
  await page.getByRole('button', { name: 'Add admin' }).first().click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Name').fill('E2E Admin')
  await dialog.getByLabel('Email').fill(newEmail)
  await dialog.getByLabel('Password').fill('short')
  await dialog.getByRole('button', { name: 'Add admin' }).click()
  await expect(dialog).toContainText('must be at least 12 characters')
  await dialog.getByLabel('Password').fill(newPassword)
  await dialog.getByRole('button', { name: 'Add admin' }).click()
  await expect(page.getByTestId('users-notice')).toContainText(`can now log in as ${newEmail}`)
  const row = page.getByTestId('users-table').getByRole('row').filter({ hasText: newEmail })
  await expect(row).toContainText('Admin (no Ops)')
  await expect(row).toContainText('Active')

  // The new admin: imports and the audit log, no Ops and no Users.
  const other = await browser.newContext()
  const second = await other.newPage()
  await second.goto('/admin')
  await second.getByLabel('Email').fill(newEmail)
  await second.getByLabel('Password').fill(newPassword)
  await second.getByRole('button', { name: 'Log in' }).click()
  await expect(second.getByTestId('signed-in')).toContainText(newEmail)
  const secondNav = second.getByRole('navigation')
  await expect(secondNav.getByRole('link', { name: 'Audit log' })).toBeVisible()
  await expect(secondNav.getByRole('link', { name: 'Ops' })).toHaveCount(0)
  await expect(secondNav.getByRole('link', { name: 'Users' })).toHaveCount(0)
  // Typing the address does not help: back to the Import page.
  await second.goto('/admin/ops')
  await expect(second).toHaveURL(/\/admin$/)
  await second.goto('/admin/users')
  await expect(second).toHaveURL(/\/admin$/)

  // The main admin disables the account: the new admin is signed out.
  await row.getByRole('button', { name: 'Disable E2E Admin' }).click()
  await expect(row).toContainText('Disabled')
  await second.goto('/admin/audit')
  await expect(second.getByRole('heading', { name: 'Log in', level: 1 })).toBeVisible()
  await second.getByLabel('Email').fill(newEmail)
  await second.getByLabel('Password').fill(newPassword)
  await second.getByRole('button', { name: 'Log in' }).click()
  await expect(second.getByRole('alert')).toContainText('do not match')
  await other.close()

  // All of it is in the audit log.
  await nav.getByRole('link', { name: 'Audit log' }).click()
  const log = page.getByTestId('audit-table')
  await expect(log).toContainText('Admin added')
  await expect(log).toContainText('Admin disabled')
  await page.getByRole('button', { name: 'Log out' }).click()
})
