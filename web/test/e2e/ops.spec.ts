import { expect, test } from '@playwright/test'
import { goToAdminPage, logOut } from './account'

// CloudOps page. Needs the seeded admin (E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD)
// and the stack's ingest token (E2E_OPS_TOKEN = OPS_INGEST_TOKEN); CI sets
// throwaway values per run. Skipped when they are not set.

const email = process.env.E2E_ADMIN_EMAIL
const password = process.env.E2E_ADMIN_PASSWORD
const token = process.env.E2E_OPS_TOKEN
const api = process.env.E2E_API_URL ?? 'http://localhost:8080'

const run = (id: number) => ({ id, url: `https://github.com/Vincent-PoC/vincent-poc/actions/runs/${id}`, commit: 'abc1234', at: new Date().toISOString() })

test('the admin sees the latest CI reports on the Ops page', async ({ page, request }) => {
  test.skip(!email || !password || !token, 'E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD / E2E_OPS_TOKEN not set')

  const post = (data: object) => request.post(`${api}/api/ops/reports`, { data, headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' } })
  expect((await post({
    source: 'main',
    run: run(900001),
    tests: { pest: { tests: 172, failed: 0 }, vitest: { tests: 41, failed: 0 }, playwright: { tests: 16, failed: 0 }, coverage_pct: 99.1 },
    k6: { smoke: { passed: true, p95_ms: 40, error_rate: 0, requests: 58, max_vus: 2 } },
    checks: { trivy_pr: 'pass', gitleaks_pr: 'pass' },
  })).ok()).toBeTruthy()
  expect((await post({
    source: 'nightly',
    run: run(900002),
    k6: { load: { passed: true, p95_ms: 69, error_rate: 0, requests: 20000, max_vus: 80 } },
    checks: { trivy: 'pass', composer_audit: 'fail', gitleaks: 'pass', staging_health: 'pass', production_health: 'pass' },
  })).ok()).toBeTruthy()

  // Not signed in: the page sends you to the log-in form.
  await page.goto('/admin/ops')
  await expect(page.getByRole('heading', { name: 'Log in', level: 1 })).toBeVisible()
  await page.getByLabel('Email').fill(email!)
  await page.getByLabel('Password', { exact: true }).fill(password!)
  await page.getByRole('button', { name: 'Log in' }).click()

  // Admin pages are in the account menu; the main nav keeps the public pages only.
  await expect(page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Ops' })).toHaveCount(0)
  await goToAdminPage(page, 'Ops')
  await expect(page.getByRole('heading', { name: 'Operations', level: 1 })).toBeVisible()
  await expect(page.getByTestId('ops-runs')).toContainText('run #900002')

  const tiles = page.getByTestId('ops-tile')
  await expect(tiles).toHaveCount(5)
  await expect(tiles.filter({ hasText: 'Tests' })).toContainText('229')
  await expect(tiles.filter({ hasText: 'API coverage' })).toContainText('99.1 %')
  // One failed scan fails the security tile, shown in words as well as colour.
  await expect(tiles.filter({ hasText: 'Security scans' }).getByTestId('ops-status')).toHaveText('Failed')
  // Hovering a result says why: which check failed.
  await tiles.filter({ hasText: 'Security scans' }).getByTestId('ops-status').hover()
  await expect(page.getByRole('tooltip')).toContainText('composer audit: Failed')

  // The scans table comes before the report's own table of checks.
  await expect(page.getByRole('row', { name: /composer audit/ }).first()).toContainText('Failed')
  await expect(page.getByRole('img', { name: 'Nightly k6 p95' })).toBeVisible()

  // The daily report lists what needs attention; the weekly one downloads as Markdown.
  const report = page.getByTestId('ops-digest')
  await expect(report.getByTestId('digest-status')).toContainText('composer audit (nightly) failed in its last run.')
  await expect(report.getByTestId('digest-stat')).toHaveCount(6)
  await report.getByRole('button', { name: 'Weekly' }).click()
  await expect(report).toContainText('Weekly report')
  const download = page.waitForEvent('download')
  await report.getByRole('button', { name: 'Download report (.md)' }).click()
  const file = await download
  expect(file.suggestedFilename()).toMatch(/^evcs-ops-weekly-\d{4}-\d{2}-\d{2}\.md$/)
  const markdown = await (await import('node:fs/promises')).readFile(await file.path(), 'utf8')
  expect(markdown).toContain('# Weekly operations report')
  expect(markdown).toContain('- composer audit (nightly): **Failed**')
  // PDF: the print dialog opens on the report alone, named after the file.
  await page.evaluate(() => {
    (window as unknown as { printed: boolean }).printed = false
    window.print = () => {
      (window as unknown as { printed: boolean }).printed = true
    }
  })
  await report.getByRole('button', { name: 'Download PDF' }).click()
  expect(await page.evaluate(() => (window as unknown as { printed: boolean }).printed)).toBe(true)
  await expect(page).toHaveTitle(/^evcs-ops-weekly-\d{4}-\d{2}-\d{2}$/)
  await page.emulateMedia({ media: 'print' })
  const sheet = page.getByTestId('digest-print')
  await expect(sheet).toBeVisible()
  await expect(sheet).toContainText('weekly operations report')
  await expect(sheet).toContainText('Failed')
  await expect(page.getByTestId('ops-digest')).toBeHidden()
  await page.emulateMedia({ media: 'screen' })
  await page.evaluate(() => window.dispatchEvent(new Event('afterprint')))
  await expect(sheet).toBeHidden()
  // No MAIL_PASSWORD on this stack: emailing is off, and says why.
  await expect(report.getByRole('button', { name: 'Email this report' })).toBeDisabled()

  // No GITHUB_ACTIONS_TOKEN on this stack: load tests cannot be started here, and the card says what to set.
  await expect(page.getByTestId('load-test-off')).toContainText('GITHUB_ACTIONS_TOKEN')
  await expect(page.getByTestId('ask-status-off')).toContainText('AI_API_KEY')
  await expect(report).toContainText('Email is not set up on this server')

  await logOut(page)
  await expect(page.getByTestId('account-menu')).toHaveCount(0)
})
