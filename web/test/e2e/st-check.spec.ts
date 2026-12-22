import type { Page, Route } from '@playwright/test'
import { expect, test } from '@playwright/test'

// The "New data on ST's website" card on Data management. The admin API is
// mocked (a signed-in session in sessionStorage, no real log-in), so this runs
// without admin credentials and without fetching ST's website.

const user = { name: 'Admin', email: 'admin@example.test', role: 'owner', permissions: ['imports', 'ops', 'audit', 'users'] }

function check(overrides: Record<string, unknown> = {}) {
  return {
    id: 5, status: 'changed', checked_at: '2026-12-22T23:01:00Z', rows: 2565, against_import_id: 10, stale: false, imported: false,
    licences: { added: 20, removed: 1, changed: 3 }, error: null, run_url: null, can_review: true, ...overrides,
  }
}

async function signedIn(page: Page, stCheck: () => unknown, onRun?: () => void) {
  await page.addInitScript((u) => {
    sessionStorage.setItem('evcs-admin-session', JSON.stringify({ token: 'test-token', expires_at: null, user: u }))
  }, user)
  await page.route(/\/api\/admin\//, async (route: Route) => {
    const url = new URL(route.request().url())
    const json = (body: unknown, status = 200) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) })
    if (url.pathname.endsWith('/api/admin/me')) return json({ data: user })
    if (url.pathname.endsWith('/api/admin/imports')) return json({ data: [], meta: { live_id: 10, pending_id: null, roll_back_to_id: null, roll_back_ids: [] } })
    if (url.pathname.endsWith('/api/admin/st-check/run')) {
      onRun?.()
      return json({ data: { started: true } }, 202)
    }
    if (url.pathname.endsWith('/api/admin/st-check')) return json({ data: stCheck() })
    return json({ data: null })
  })
  await page.goto('/admin')
}

test('shows what ST changed, with Review changes', async ({ page }) => {
  await signedIn(page, () => ({ can_run: true, latest: check(), reviewable: check() }))

  const card = page.getByTestId('st-check')
  await expect(card.getByRole('heading', { name: 'New data on ST’s website' })).toBeVisible()
  await expect(card.getByTestId('st-check-changed')).toContainText('20 new · 1 removed · 3 changed licences, 2,565 rows')
  await expect(card.getByTestId('st-check-review')).toBeEnabled()
  await expect(card.getByTestId('st-check-run')).toHaveText(/Check ST now/)
})

test('says when nothing changed, and checks again on request', async ({ page }) => {
  let latest = check({ id: 6, status: 'unchanged', licences: { added: 0, removed: 0, changed: 0 }, can_review: false })
  await signedIn(page, () => ({ can_run: true, latest, reviewable: null }), () => {
    latest = check({ id: 7, status: 'unchanged', licences: { added: 0, removed: 0, changed: 0 }, can_review: false })
  })

  const card = page.getByTestId('st-check')
  await expect(card.getByTestId('st-check-same')).toContainText('No changes on ST’s website.')
  await expect(card.getByTestId('st-check-review')).toHaveCount(0)
  await card.getByTestId('st-check-run').click()
  await expect(card.getByText('Reading ST’s website and comparing takes about 3 minutes.')).toBeVisible()
  await expect(card.getByTestId('st-check-run')).toHaveText(/Checking ST/)
  await expect(card.getByText('It keeps running if you leave this page')).toBeVisible()
})

test('still shows the check as running after leaving and coming back', async ({ page }) => {
  const latest = check({ id: 6, status: 'unchanged', licences: { added: 0, removed: 0, changed: 0 }, can_review: false })
  let runs = 0
  await signedIn(page, () => ({ can_run: true, latest, reviewable: null }), () => {
    runs++
  })

  await page.getByTestId('st-check').getByTestId('st-check-run').click()
  await expect(page.getByTestId('st-check-run')).toHaveText(/Checking ST/)

  await page.goto('/')
  await page.goto('/admin')
  await expect(page.getByTestId('st-check-run')).toHaveText(/Checking ST/)
  await expect(page.getByTestId('st-check-run')).toBeDisabled()
  expect(runs).toBe(1)
})

test('shows a failed check in red, keeping earlier changes reviewable', async ({ page }) => {
  await signedIn(page, () => ({
    can_run: true,
    latest: check({ id: 8, status: 'failed', rows: null, licences: null, can_review: false, error: 'Fetching ST’s register failed: The licence table did not load within 90 seconds.', run_url: 'https://github.com/Vincent-PoC/vincent-poc/actions/runs/1' }),
    reviewable: check(),
  }))

  const card = page.getByTestId('st-check')
  await expect(card.getByTestId('st-check-failed')).toContainText('did not load within 90 seconds')
  await expect(card.getByRole('link', { name: 'Open the run on GitHub' })).toHaveAttribute('href', /actions\/runs\/1/)
  await expect(card.getByTestId('st-check-changed')).toBeVisible()
})
