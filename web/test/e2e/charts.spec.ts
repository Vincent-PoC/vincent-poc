import { expect, test } from '@playwright/test'

test('builds a chart from the chosen options and keeps them in the link', async ({ page }) => {
  const errors: string[] = []
  page.on('console', m => m.type() === 'error' && errors.push(m.text()))

  await page.goto('/')
  await page.getByRole('navigation').getByRole('link', { name: 'Charts' }).click()
  await expect(page.getByRole('heading', { name: 'Charts', level: 1 })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Charging units by state' })).toBeVisible()
  await expect(page.getByRole('img', { name: 'Charging units by state' })).toBeVisible()

  // Group by licence holder, count sites.
  await page.getByRole('combobox', { name: 'Group by' }).click()
  await page.getByRole('option', { name: 'Licence holder' }).click()
  await page.getByRole('combobox', { name: 'Measure' }).click()
  await page.getByRole('option', { name: 'Sites' }).click()

  await expect(page).toHaveURL(/by=holder/)
  await expect(page).toHaveURL(/measure=sites/)
  const card = page.getByRole('region', { name: 'Sites by licence holder' })
  await expect(card).toBeVisible()

  // The table view has the same rows, with shares.
  await card.getByRole('button', { name: 'Table' }).click()
  await expect(card.getByRole('columnheader', { name: 'Licence holder' })).toBeVisible()
  await expect(card.locator('tbody tr').first()).toContainText(/%/)

  // The link restores the chart.
  await page.reload()
  await expect(page.getByRole('heading', { name: 'Sites by licence holder' })).toBeVisible()

  // CSV of the rows.
  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Download CSV' }).click()
  expect((await download).suggestedFilename()).toBe('evcs-sites-by-holder.csv')

  expect(errors).toEqual([])
})

test('power bands only offer unit measures', async ({ page }) => {
  await page.goto('/charts?by=band&measure=installed_mw')

  await expect(page.getByRole('heading', { name: 'Charging units by power band' })).toBeVisible()
  await page.getByRole('combobox', { name: 'Measure' }).click()
  await expect(page.getByRole('option', { name: 'Installed MW' })).toHaveAttribute('data-disabled', '')
})
