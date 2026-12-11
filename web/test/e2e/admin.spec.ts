import { fileURLToPath } from 'node:url'
import { expect, test } from '@playwright/test'

// Needs the admin account the stack seeded from ADMIN_EMAIL / ADMIN_PASSWORD,
// passed in as E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD (CI sets a random password
// per run). Skipped when they are not set. One test, two sign-in attempts:
// the API allows five a minute.

const email = process.env.E2E_ADMIN_EMAIL
const password = process.env.E2E_ADMIN_PASSWORD
const fixture = fileURLToPath(new URL('../../../api/tests/Fixtures/evcs-fixture.xlsx', import.meta.url))

test('admin logs in from the header, imports the export, sees the history and logs out', async ({ page }) => {
  test.skip(!email || !password, 'E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD not set')

  await page.goto('/')
  const nav = page.getByRole('navigation')
  await expect(nav.getByRole('link', { name: 'Import' })).toHaveCount(0)
  await page.getByRole('link', { name: 'Log in' }).click()
  await expect(page.getByRole('heading', { name: 'Log in', level: 1 })).toBeVisible()

  await page.getByLabel('Email').fill(email!)
  await page.getByLabel('Password').fill('not-the-password')
  await page.getByRole('button', { name: 'Log in' }).click()
  await expect(page.getByRole('alert')).toContainText('do not match')

  await page.getByLabel('Password').fill(password!)
  await page.getByRole('button', { name: 'Log in' }).click()
  await expect(page.getByTestId('signed-in')).toContainText(email!)
  // Logged in: the header offers Import and Log out instead of Log in.
  await expect(nav.getByRole('link', { name: 'Import' })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Log in' })).toHaveCount(0)

  await page.locator('input[type="file"]').setInputFiles(fixture)
  await page.getByRole('button', { name: 'Import' }).click()
  await expect(page.getByTestId('import-result')).toContainText(/rows read/, { timeout: 60_000 })

  const history = page.getByRole('region', { name: 'Import history' })
  await expect(history.locator('tbody tr').first()).toContainText('evcs-fixture.xlsx')
  await expect(history.locator('tbody tr').first()).toContainText('Completed')

  // The token survives a reload of the tab (sessionStorage), then Log out ends it.
  await page.reload()
  await expect(page.getByTestId('signed-in')).toBeVisible()
  await page.getByRole('button', { name: 'Log out' }).click()
  await expect(page).toHaveURL('/')
  await expect(page.getByRole('link', { name: 'Log in' })).toBeVisible()
  await expect(nav.getByRole('link', { name: 'Import' })).toHaveCount(0)
})
