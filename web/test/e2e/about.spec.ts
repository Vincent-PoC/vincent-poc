import { expect, test } from '@playwright/test'

test('the About page explains the source, the numbers, the cleaning and what is left out', async ({ page }) => {
  const errors: string[] = []
  page.on('console', msg => msg.type() === 'error' && errors.push(msg.text()))

  await page.goto('/')
  await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'About' }).click()
  await expect(page).toHaveURL(/\/about$/)
  await expect(page.getByRole('heading', { name: 'About this data', level: 1 })).toBeVisible()
  await expect(page.getByTestId('about-as-of')).toContainText(/Data as of \d{1,2} \w{3} \d{4}/)

  await expect(page.getByTestId('about-measures').locator('dt')).toHaveCount(9)
  await expect(page.getByTestId('about-rules').locator('li')).toHaveCount(8)
  await expect(page.getByTestId('east-malaysia-note')).toContainText('Energy Commission of Sabah')
  await expect(page.getByTestId('about-faq')).toContainText('Is this an official Energy Commission site?')

  await page.getByRole('link', { name: 'Data Quality' }).last().click()
  await expect(page).toHaveURL(/\/data-quality$/)
  // The footer links back on every page.
  await page.getByRole('contentinfo').getByRole('link', { name: 'About this data' }).click()
  await expect(page).toHaveURL(/\/about$/)
  expect(errors).toEqual([])
})
