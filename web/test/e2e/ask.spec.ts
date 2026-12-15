import { expect, test } from '@playwright/test'

// The stack in CI and locally has no AI key: the page says it is off.
test('the Ask page says when the AI is not switched on', async ({ page }) => {
  await page.goto('/')
  await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Ask' }).click()
  await expect(page).toHaveURL(/\/ask$/)
  await expect(page.getByRole('heading', { name: 'Ask the data', level: 1 })).toBeVisible()
  await expect(page.getByTestId('ask-off')).toContainText('not switched on')
  await page.getByRole('link', { name: 'Charts' }).last().click()
  await expect(page).toHaveURL(/\/charts/)
})

// With the AI answer faked at the network, the page shows it as AI generated,
// with the figures used and a link to the same chart.
test('the Ask page shows an answer with the figures it used', async ({ page }) => {
  const errors: string[] = []
  page.on('console', msg => msg.type() === 'error' && errors.push(msg.text()))

  let asked: unknown = null
  await page.route(/\/api\/ask$/, async (route) => {
    if (route.request().method() === 'GET') {
      return route.fulfill({ json: { data: { enabled: true, model: 'test-model', daily_limit: 200, used_today: 3, remaining_today: 197 } } })
    }
    asked = route.request().postDataJSON()
    return route.fulfill({
      json: {
        data: {
          question: 'Which state has the most DC chargers?',
          answer: '<b>Selangor</b> has the most DC units: 1,200.',
          generated: true,
          model: 'test-model',
          cached: false,
          queries: [{
            tool: 'get_breakdown',
            args: { by: 'state', measure: 'units_dc', state: null, band: null, limit: 15 },
            result: { by: 'state', measure: 'units_dc', rows: [{ key: 'SELANGOR', label: 'SELANGOR', value: 1200 }, { key: 'JOHOR', label: 'JOHOR', value: 500 }], other: null, total: 1700 },
          }],
        },
        meta: { import_id: 1, imported_at: '2026-12-15T00:00:00Z', states_not_covered: ['SABAH', 'SARAWAK'] },
      },
    })
  })

  await page.goto('/ask')
  await expect(page.getByTestId('ask-remaining')).toContainText('197 AI requests left today')
  await page.getByRole('button', { name: 'Which state has the most DC chargers?' }).click()

  const answer = page.getByTestId('ask-answer')
  await expect(answer).toBeVisible()
  expect(asked).toEqual({ question: 'Which state has the most DC chargers?' })
  await expect(page.getByTestId('ask-ai-badge')).toHaveText('AI generated')
  // Shown as text, never as HTML.
  await expect(answer).toContainText('<b>Selangor</b> has the most DC units')
  await expect(answer.locator('b')).toHaveCount(0)
  const figures = page.getByTestId('ask-figures')
  await expect(figures).toContainText('DC units by state')
  await expect(figures.locator('tr')).toHaveCount(3)
  await expect(figures.locator('tr').last()).toContainText('1,700')

  await figures.getByRole('link', { name: 'Open in Charts' }).click()
  await expect(page).toHaveURL(/\/charts\?by=state&measure=units_dc$/)
  expect(errors).toEqual([])
})

test('the Ask page explains a failed question', async ({ page }) => {
  await page.route(/\/api\/ask$/, route => route.request().method() === 'GET'
    ? route.fulfill({ json: { data: { enabled: true, model: 'test-model', daily_limit: 200, used_today: 200, remaining_today: 0 } } })
    : route.fulfill({ status: 429, json: { message: 'Today\'s questions for everyone are used up.', reason: 'limit' } }))

  await page.goto('/ask')
  await page.getByTestId('ask-input').fill('How many sites are in Johor?')
  await page.getByRole('button', { name: 'Ask', exact: true }).click()
  await expect(page.getByTestId('ask-error')).toContainText('used up')
})
