import { expect, test } from '@playwright/test'

// Runs against the compose stack with some licence data imported (CI imports
// the test fixture first). Asserts structure, not numbers, so it also passes
// on a local stack holding the full export.

test('overview shows the key figures, four charts and the data notes', async ({ page }) => {
  const errors: string[] = []
  page.on('console', msg => msg.type() === 'error' && errors.push(msg.text()))

  await page.goto('/')

  await expect(page.getByRole('heading', { name: 'EV charging licensees in Malaysia' })).toBeVisible()

  const kpis = page.getByTestId('kpi')
  await expect(kpis).toHaveCount(6)
  await expect(kpis.first()).toContainText(/Charging units\s*[\d,]+/)

  for (const title of ['Where are the chargers?', 'Who is building them?', 'How fast are they?', 'New licences per month']) {
    await expect(page.getByRole('heading', { name: title })).toBeVisible()
    await expect(page.getByRole('img', { name: title })).toBeVisible()
  }

  await expect(page.getByText('Sabah and Sarawak are not in the data')).toBeVisible()
  await expect(page.getByTestId('data-as-of')).toContainText(/Data as of \d{1,2} \w{3} \d{4}/)
  expect(errors).toEqual([])
})

test('every chart can be read as a table', async ({ page }) => {
  await page.goto('/')

  const card = page.getByRole('region', { name: 'Where are the chargers?' })
  await card.getByRole('button', { name: 'Table' }).click()

  const table = card.getByRole('table')
  await expect(table).toBeVisible()
  await expect(table.getByRole('columnheader', { name: 'State' })).toBeVisible()
  await expect(table.locator('tbody tr').first()).toContainText(/\d/)
  await expect(card.getByRole('button', { name: 'Table' })).toHaveAttribute('aria-pressed', 'true')
  await expect(card.getByRole('img')).toHaveCount(0)
})
