import { expect, test } from '@playwright/test'

// Runs against the compose stack with licence data imported (CI imports the
// test fixture). Clicking a state on the canvas is not asserted here: the
// ranking and the table give the same drill-down as links.

test('map shows the states, the coverage note and a ranking', async ({ page }) => {
  const errors: string[] = []
  page.on('console', msg => msg.type() === 'error' && errors.push(msg.text()))

  await page.goto('/')
  await page.getByRole('link', { name: 'Map', exact: true }).click()

  await expect(page.getByRole('heading', { name: 'Map', level: 1 })).toBeVisible()
  await expect(page.getByRole('img', { name: 'Charging units by state' })).toBeVisible()
  await expect(page.getByTestId('map-coverage-note')).toContainText('Sabah and Sarawak are not shown')
  // The page explains why, and who licenses chargers there.
  const note = page.getByTestId('east-malaysia-note')
  await expect(note).toContainText('Energy Commission of Sabah (ECoS)')
  await expect(note).toContainText('Electricity Ordinance (Cap. 50)')
  await expect(page.getByTestId('ranking-item').first()).toContainText(/\d/)
  expect(errors).toEqual([])
})

test('the metric buttons recolour the map', async ({ page }) => {
  await page.goto('/map')
  await page.getByRole('button', { name: 'DC units' }).click()

  await expect(page.getByRole('heading', { name: 'DC (fast) units by state' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'DC units' })).toHaveAttribute('aria-pressed', 'true')
  await expect(page.getByText('DC (fast) units, highest first')).toBeVisible()

  await page.getByRole('button', { name: 'AC units' }).click()
  await expect(page.getByRole('heading', { name: 'AC units by state' })).toBeVisible()
})

test('the map zooms and Reset view puts it back', async ({ page }) => {
  const errors: string[] = []
  page.on('console', msg => msg.type() === 'error' && errors.push(msg.text()))
  await page.goto('/map')

  const map = page.getByRole('img', { name: 'Charging units by state' })
  await expect(map).toBeVisible()
  await map.hover()
  await page.mouse.wheel(0, -600)
  await page.getByRole('button', { name: 'Reset view' }).click()
  await expect(map).toBeVisible()
  expect(errors).toEqual([])
})

test('a state opens its own page, which leads on to its sites', async ({ page }) => {
  await page.goto('/map')

  const first = page.getByTestId('ranking-item').first().getByRole('link')
  const state = (await first.textContent())!.trim()
  await first.click()

  await expect(page).toHaveURL(/\/state\?name=/)
  await expect(page.getByRole('heading', { name: state, level: 1 })).toBeVisible()
  await page.getByRole('link', { name: new RegExp(`^All [\\d,]+ sites in ${state}$`) }).click()
  await expect(page).toHaveURL(/\/explorer\?state=/)
  await expect(page.getByRole('button', { name: 'State' })).toContainText(state)
  const rows = page.locator('tbody tr:has(td:nth-child(3))')
  await expect(rows.first()).toBeVisible()
  await expect(rows.filter({ hasNotText: state })).toHaveCount(0)
})

test('the table view links each state to its page', async ({ page }) => {
  await page.goto('/map')
  const card = page.getByRole('region', { name: 'Charging units by state' })
  await card.getByRole('button', { name: 'Table' }).click()

  const link = card.getByRole('table').getByRole('link').first()
  await expect(link).toHaveAttribute('href', /\/state\?name=/)
})

test('hovering a ranking line shows its share of the total', async ({ page }) => {
  await page.goto('/map')
  const first = page.getByTestId('ranking-item').first()
  const share = first.getByTestId('ranking-share')
  await expect(share).toHaveCSS('opacity', '0')
  await first.hover()
  await expect(share).toHaveCSS('opacity', '1')
  await expect(share).toHaveText(/^\d+\.\d% of total$/)
})
