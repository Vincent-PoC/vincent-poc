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

test('the chart type follows the data and is kept in the link', async ({ page }) => {
  await page.goto('/charts?by=holder&limit=5')
  const kind = page.getByRole('combobox', { name: 'Chart type' })
  await expect(kind).toContainText('Bars')
  // The page says when each chart type applies, without opening the menu.
  await expect(page.getByTestId('chart-kind-note')).toContainText('licence start month')

  // Top 5 holders plus Other: six parts, so a share of the total is offered.
  await kind.click()
  await expect(page.getByRole('option', { name: /^Line/ })).toHaveAttribute('data-disabled', '')
  await page.getByRole('option', { name: /^Share of total/ }).click()
  await expect(page).toHaveURL(/chart=share/)
  await expect(kind).toContainText('Share of total')

  // A grouping a share cannot show goes back to the default type.
  await page.getByRole('combobox', { name: 'Group by' }).click()
  await page.getByRole('option', { name: 'Licence start month' }).click()
  await expect(page).not.toHaveURL(/chart=/)
  await expect(kind).toContainText('Line')
  await kind.click()
  await page.getByRole('option', { name: /^Cumulative line/ }).click()
  await expect(page).toHaveURL(/chart=cumulative/)
  await expect(page.getByRole('img', { name: /by licence start month/ })).toBeVisible()
})

test('a chart downloads as a PNG image', async ({ page }) => {
  await page.goto('/charts')
  const card = page.getByRole('region', { name: 'Charging units by state' })
  await expect(card.getByRole('img', { name: 'Charging units by state' })).toBeVisible()

  const download = page.waitForEvent('download')
  await card.getByRole('button', { name: 'Download Charging units by state as PNG' }).click()
  const file = await download
  expect(file.suggestedFilename()).toMatch(/^evcs-charging-units-by-state-\d{4}-\d{2}-\d{2}\.png$/)
  const path = await file.path()
  const { readFileSync } = await import('node:fs')
  // PNG signature.
  expect(readFileSync(path).subarray(0, 8).toString('hex')).toBe('89504e470d0a1a0a')

  // The table view downloads the table instead, as CSV that Excel opens.
  await card.getByRole('button', { name: 'Table' }).click()
  const csvDownload = page.waitForEvent('download')
  await card.getByRole('button', { name: 'Download Charging units by state as CSV' }).click()
  const csv = await csvDownload
  expect(csv.suggestedFilename()).toMatch(/^evcs-charging-units-by-state-\d{4}-\d{2}-\d{2}\.csv$/)
  const text = readFileSync(await csv.path(), 'utf8')
  expect(text.charCodeAt(0)).toBe(0xFEFF)
  const lines = text.slice(1).trim().split('\r\n')
  expect(lines.length).toBeGreaterThan(2)
  // Thousands separators are dropped so spreadsheets read numbers.
  expect(lines.slice(1).every(line => /,\d+(\.\d+)?(,|$)/.test(line))).toBe(true)
})

test('the expanded dialog downloads too', async ({ page }) => {
  await page.goto('/charts')
  const card = page.getByRole('region', { name: 'Charging units by state' })
  await expect(card.getByRole('img', { name: 'Charging units by state' })).toBeVisible()
  await card.getByRole('button', { name: 'Expand Charging units by state' }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByRole('img', { name: 'Charging units by state' })).toBeVisible()

  const png = page.waitForEvent('download')
  await dialog.getByRole('button', { name: 'Download Charging units by state as PNG' }).click()
  expect((await png).suggestedFilename()).toMatch(/\.png$/)

  await dialog.getByRole('button', { name: 'Table' }).click()
  const csv = page.waitForEvent('download')
  await dialog.getByRole('button', { name: 'Download Charging units by state as CSV' }).click()
  expect((await csv).suggestedFilename()).toMatch(/\.csv$/)
})
