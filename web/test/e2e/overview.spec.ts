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
  await expect(kpis).toHaveCount(7)
  // Two rows: the three headline figures, then four more.
  await expect(kpis.first()).toContainText(/Charging units\s*[\d,]+/)
  await expect(kpis.nth(1)).toContainText(/Installed capacity\s*[\d.]+ MW/)
  await expect(kpis.nth(2)).toContainText(/Sites\s*[\d,]+/)
  await expect(kpis.nth(3)).toContainText(/Charging bays\s*[\d,]+/)

  // Key findings: plain sentences worked out from the data, each with a link.
  const findings = page.getByTestId('key-findings').getByTestId('finding')
  await expect(findings.first()).toContainText('Kuala Lumpur, Selangor and Putrajaya have')
  expect(await findings.count()).toBeGreaterThanOrEqual(3)

  for (const title of ['How concentrated is the market?', 'Where are the chargers?', 'Who is building them?', 'How fast are they?', 'New licences per month']) {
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

test('a chart opens in a large dialog and closes back to the page', async ({ page }) => {
  await page.goto('/')

  const title = 'Who is building them?'
  await page.getByRole('button', { name: `Expand ${title}` }).click()

  const dialog = page.getByRole('dialog', { name: title })
  await expect(dialog).toBeVisible()
  await expect(dialog.getByRole('img', { name: title })).toBeVisible()
  const box = await dialog.getByRole('img', { name: title }).boundingBox()
  expect(box!.height).toBeGreaterThan(400)

  // The table view works inside the dialog too.
  await dialog.getByRole('button', { name: 'Table' }).click()
  await expect(dialog.getByRole('table')).toBeVisible()

  await page.keyboard.press('Escape')
  await expect(dialog).toHaveCount(0)
  await expect(page.getByRole('heading', { name: title })).toBeVisible()
})

test('market concentration shows the top 5 holders and Other', async ({ page }) => {
  await page.goto('/')

  const card = page.getByRole('region', { name: 'How concentrated is the market?' })
  await expect(card.getByText(/The top 5 licence holders run [\d.]+% of all charging units/)).toBeVisible()
  await card.getByRole('button', { name: 'Table' }).click()

  const rows = card.getByRole('table').locator('tbody tr')
  await expect(rows.last()).toContainText(/Other \(\d+ holders\)/)
  expect(await rows.count()).toBeLessThanOrEqual(6)
})

test('a slow API shows the waking-up notice until the data arrives', async ({ page }) => {
  await page.route('**/api/stats/overview?*', async (route) => {
    await new Promise(resolve => setTimeout(resolve, 4500))
    await route.continue()
  })
  await page.goto('/')
  const notice = page.getByTestId('waking-up')
  await expect(notice).toBeVisible({ timeout: 10_000 })
  await expect(notice).toContainText('The server is waking up')
  await expect(notice).toBeHidden({ timeout: 20_000 })
})

test('on a narrow screen the nav scrolls with arrows instead of a scrollbar', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 800 })
  await page.goto('/')
  const scroller = page.getByTestId('nav-scroller')
  await expect(page.getByTestId('nav-right')).toBeVisible()
  await expect(page.getByTestId('nav-left')).toHaveCount(0)
  // No visible scrollbar: the scroller's height is the nav's own.
  expect(await scroller.evaluate(el => el.offsetHeight - el.clientHeight)).toBe(0)

  await page.getByTestId('nav-right').click()
  await expect(page.getByTestId('nav-left')).toBeVisible()
  await expect.poll(() => scroller.evaluate(el => el.scrollLeft)).toBeGreaterThan(0)
  // The links stay reachable: the last one can be clicked once scrolled to.
  await page.getByTestId('nav-right').click()
  await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'About' }).click()
  await expect(page).toHaveURL(/\/about$/)
})

// The panel compares the dashboard with the Energy Commission's own report:
// it starts on ST's numbers, and Cleaned counts the exact duplicates once.
test('the Totals switch shows ST\'s numbers or the cleaned ones', async ({ page, request }) => {
  const apiBase = process.env.E2E_API_URL ?? 'http://localhost:8080'
  const st = (await (await request.get(`${apiBase}/api/stats/overview?view=st`)).json()).data
  const cleaned = (await (await request.get(`${apiBase}/api/stats/overview?view=cleaned`)).json()).data
  expect(st.units).toBeGreaterThanOrEqual(cleaned.units)

  await page.goto('/')
  const units = page.getByTestId('kpi').first()
  await expect(page.getByTestId('stats-view-st')).toHaveAttribute('aria-checked', 'true')
  await expect(units).toContainText(st.units.toLocaleString('en-US'))

  await page.getByTestId('stats-view-cleaned').click()
  await expect(units).toContainText(cleaned.units.toLocaleString('en-US'))
  await expect(page.getByTestId('stats-view-note')).toContainText('counted once')

  // The choice is kept on other pages and after a reload.
  await page.reload()
  await expect(page.getByTestId('stats-view-cleaned')).toHaveAttribute('aria-checked', 'true')
  await page.goto('/data-quality')
  await expect(page.getByTestId('stats-view')).toHaveCount(0)
  await page.goto('/explorer')
  await expect(page.getByRole('link', { name: 'Download CSV' })).toHaveAttribute('href', /view=cleaned/)
})
