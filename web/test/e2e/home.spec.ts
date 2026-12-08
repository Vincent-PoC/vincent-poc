import { expect, test } from '@playwright/test'

test('home page shows the response from the API', async ({ page }) => {
  await page.goto('/')

  await expect(page.getByRole('heading', { name: 'EVCS Licensee Dashboard' })).toBeVisible()
  await expect(page.getByTestId('api-status')).toHaveText('API: pong')
})
