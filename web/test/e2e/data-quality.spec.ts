import { expect, test } from '@playwright/test'

// Runs against the compose stack with licence data imported (CI imports the
// test fixture, which has at least one row for every rule).

test('data quality shows the score, every rule and the issue records', async ({ page }) => {
  const errors: string[] = []
  page.on('console', msg => msg.type() === 'error' && errors.push(msg.text()))

  await page.goto('/')
  await page.getByRole('link', { name: 'Data Quality' }).click()

  await expect(page.getByRole('heading', { name: 'Data Quality', level: 1 })).toBeVisible()
  await expect(page.getByTestId('kpi').first()).toContainText(/Data Health Score\s*\d+\.\d/)
  await expect(page.getByTestId('rule')).toHaveCount(11)
  // The duplicates explain the gap to the source's own totals.
  await expect(page.getByTestId('reconciliation')).toContainText('Every row, as in the source report')
  await expect(page.getByTestId('issue-range')).toContainText(/^1–\d+ of [\d,]+ issues$/)
  expect(errors).toEqual([])
})

test('selecting a rule lists only its rows, and the link opens the site', async ({ page }) => {
  await page.goto('/data-quality')

  const rule = page.getByTestId('rule').filter({ hasText: 'kW mismatch' }).getByRole('button')
  await rule.click()

  await expect(page).toHaveURL(/[?&]code=kw_mismatch/)
  await expect(rule).toHaveAttribute('aria-pressed', 'true')
  await expect(page.getByRole('button', { name: 'Rule', exact: true })).toContainText('kW mismatch')

  const rows = page.locator('#issues tbody tr:has(td:nth-child(3))')
  // Retries until the filtered rows have replaced the old ones.
  await expect(rows.first()).toBeVisible()
  await expect(rows.filter({ hasNotText: 'kW mismatch' })).toHaveCount(0)

  const licence = (await rows.first().getByRole('link').textContent())!.trim()
  await rows.first().getByRole('link').click()
  await expect(page).toHaveURL(/\/explorer\?q=/)
  await expect(page.locator('tbody tr td:nth-child(2)').first()).toHaveText(licence)
})

test('exact duplicates are listed as not imported', async ({ page }) => {
  await page.goto('/data-quality?code=exact_duplicate')

  const rows = page.locator('#issues tbody tr:has(td:nth-child(3))')
  await expect(rows.first()).toContainText('Not imported')
})
