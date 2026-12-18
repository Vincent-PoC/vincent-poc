import { expect, test } from '@playwright/test'

// Runs against the compose stack with licence data imported (CI imports the
// test fixture). Reads values from the page instead of hard-coding them.

const rows = (page: import('@playwright/test').Page) => page.locator('tbody tr:has(td:nth-child(3))')

test('explorer lists sites with paging and flags', async ({ page }) => {
  const errors: string[] = []
  page.on('console', msg => msg.type() === 'error' && errors.push(msg.text()))

  await page.goto('/')
  await page.getByRole('link', { name: 'Sites', exact: true }).click()

  await expect(page).toHaveURL(/\/explorer$/)
  await expect(page.getByRole('heading', { name: 'Sites', level: 1 })).toBeVisible()
  await expect(rows(page).first()).toContainText(/LA \d+/)
  await expect(page.getByTestId('result-range')).toContainText(/^1–\d+ of [\d,]+ sites$/)
  await expect(page.getByTestId('flag').first()).toBeVisible()
  expect(errors).toEqual([])
})

test('filtering by state narrows the list and is kept in the URL', async ({ page }) => {
  await page.goto('/explorer')
  await expect(rows(page).first()).toBeVisible()
  const total = await page.getByTestId('result-range').textContent()

  await page.getByRole('button', { name: 'State' }).click()
  const option = page.getByRole('option').first()
  const state = (await option.textContent())!.trim()
  await option.click()

  await expect(page).toHaveURL(/[?&]state=/)
  await expect(page.getByTestId('result-range')).not.toHaveText(total!)
  // Retries until the filtered rows have replaced the old ones.
  await expect(rows(page).first()).toBeVisible()
  await expect(rows(page).filter({ hasNotText: state })).toHaveCount(0)

  // A shared link opens the same view.
  await page.reload()
  await expect(page.getByRole('button', { name: 'State' })).toContainText(state)

  await page.getByRole('button', { name: 'Clear filters' }).first().click()
  await expect(page).toHaveURL(/\/explorer$/)
})

test('search, sort and row details', async ({ page }) => {
  await page.goto('/explorer')
  const licence = (await rows(page).first().locator('td').nth(1).textContent())!.trim()

  await page.getByRole('textbox', { name: 'Search' }).fill(licence)
  await expect(page).toHaveURL(/[?&]q=/)
  await expect(rows(page).first().locator('td').nth(1)).toHaveText(licence)

  await page.getByRole('textbox', { name: 'Search' }).fill('')
  await page.getByRole('button', { name: /^Sort by Units/ }).click()
  await expect(page).toHaveURL(/sort=units/)
  await page.getByRole('button', { name: /^Sort by Units/ }).click()
  await expect(page).toHaveURL(/sort=units&dir=desc|dir=desc.*sort=units/)
  await expect(page.getByRole('button', { name: /^Sort by Units, sorted descending/ })).toBeVisible()

  await page.getByRole('button', { name: 'Show details' }).first().click()
  await expect(page.getByText('Address', { exact: true })).toBeVisible()
  await expect(page.getByText('Chargers (as licensed)')).toBeVisible()
})

test('export CSV uses the current filters', async ({ page, request }) => {
  await page.goto('/explorer?band=dc_over_180')
  await expect(rows(page).first()).toBeVisible()

  const href = await page.getByRole('link', { name: 'Download CSV' }).getAttribute('href')
  expect(href).toMatch(/\/api\/sites\/export\?band=dc_over_180&view=st$/)

  const response = await request.get(href!)
  expect(response.status()).toBe(200)
  expect(response.headers()['content-type']).toContain('text/csv')
  const lines = (await response.text()).trim().split('\n')
  expect(lines[0]).toContain('licence_no')
  expect(lines.length).toBeGreaterThan(1)
})
