import { expect, test } from '@playwright/test'

// Runs against the fixture import in CI and the full export locally: asserts
// structure, not numbers.

test('a state page shows its figures, what stands out and its charts', async ({ page }) => {
  const errors: string[] = []
  page.on('console', msg => msg.type() === 'error' && errors.push(msg.text()))

  await page.goto('/state')
  await expect(page.getByRole('heading', { name: 'Choose a state', level: 1 })).toBeVisible()
  const firstState = page.getByRole('main').getByRole('link').filter({ hasNotText: 'Map' }).first()
  const name = (await firstState.textContent())!.trim()
  await firstState.click()

  await expect(page).toHaveURL(/\/state\?name=/)
  await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible()
  await expect(page.getByTestId('kpi')).toHaveCount(6)
  await expect(page.getByTestId('state-findings')).toContainText(`${name} has`)
  await expect(page.getByRole('region', { name: 'Who builds here?' })).toBeVisible()
  expect(errors).toEqual([])
})

test('two states side by side, kept in the address', async ({ page }) => {
  await page.goto('/state')
  const links = page.getByRole('main').getByRole('link').filter({ hasNotText: 'Map' })
  const first = (await links.nth(0).textContent())!.trim()
  const second = (await links.nth(1).textContent())!.trim()
  await links.nth(0).click()
  await expect(page.getByRole('heading', { name: first, level: 1 })).toBeVisible()

  await page.getByRole('combobox', { name: 'Compare with' }).click()
  await page.getByRole('option', { name: second }).click()
  await expect(page).toHaveURL(/&compare=|compare=.*&name=|name=.*compare=/)
  await expect(page.getByRole('heading', { name: `${first} and ${second} side by side` })).toBeVisible()

  const table = page.getByTestId('compare-table')
  await expect(table.getByRole('columnheader')).toContainText([first, second, 'Malaysia'])
  await expect(table).toContainText('Charging units')
  await expect(table).toContainText('DC (fast) share')
  await expect(page.getByRole('region', { name: 'Power mix' })).toBeVisible()
  await expect(page.getByRole('region', { name: 'Growth' })).toBeVisible()

  // A shared link opens the same comparison.
  await page.reload()
  await expect(page.getByRole('heading', { name: `${first} and ${second} side by side` })).toBeVisible()
})

test('a state that is not in the data says so', async ({ page }) => {
  await page.goto('/state?name=SABAH')
  await expect(page.getByText('There is no state called “Sabah” in the data.')).toBeVisible()
  await expect(page.getByTestId('east-malaysia-note')).toBeVisible()
})
