import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { expect, test } from '@playwright/test'
import { adminPagesInNav, goToAdminPage, logOut, openAccountMenu } from './account'

// Needs the admin account the stack seeded from ADMIN_EMAIL / ADMIN_PASSWORD,
// passed in as E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD (CI sets a random password
// per run). Skipped when they are not set. One test, two sign-in attempts:
// the API allows five a minute.

const email = process.env.E2E_ADMIN_EMAIL
const password = process.env.E2E_ADMIN_PASSWORD
// The stack holds the fixture import; this is a later export of the same
// register (one licence gone, one capacity changed). The test ends by rolling
// back, so the other tests still see the fixture.
const nextExport = fileURLToPath(new URL('../../../api/tests/Fixtures/evcs-fixture-next.xlsx', import.meta.url))
const fixtureExport = fileURLToPath(new URL('../../../api/tests/Fixtures/evcs-fixture.xlsx', import.meta.url))

test('admin logs in, reviews a new export, imports it, rolls back and logs out', async ({ page }) => {
  test.skip(!email || !password, 'E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD not set')
  // Four uploads and an edit of the live data, each read and checked by the API.
  test.setTimeout(150_000)

  await page.goto('/')
  await expect(page.getByTestId('account-menu')).toHaveCount(0)
  await page.getByRole('link', { name: 'Log in' }).click()
  await expect(page.getByRole('heading', { name: 'Log in', level: 1 })).toBeVisible()
  await expect(page).toHaveTitle(/^Log in/)

  await page.getByLabel('Email').fill(email!)
  await page.getByLabel('Password', { exact: true }).fill('not-the-password')
  // The eye button shows what was typed, and hides it again.
  await page.getByRole('button', { name: 'Show password' }).click()
  await expect(page.getByLabel('Password', { exact: true })).toHaveAttribute('type', 'text')
  await page.getByRole('button', { name: 'Hide password' }).click()
  await expect(page.getByLabel('Password', { exact: true })).toHaveAttribute('type', 'password')
  await page.getByRole('button', { name: 'Log in' }).click()
  await expect(page.getByRole('alert')).toContainText('do not match')

  await page.getByLabel('Password', { exact: true }).fill(password!)
  await page.getByRole('button', { name: 'Log in' }).click()
  await expect(page.getByRole('heading', { name: 'Data management', level: 1 })).toBeVisible()
  await expect(page).toHaveTitle(/^Data management/)
  // Logged in: the admin pages join the nav, and the account menu says who is logged in and offers Log out, instead of Log in.
  const menu = await openAccountMenu(page)
  await expect(page.getByTestId('signed-in')).toContainText(email!)
  await expect(menu.getByRole('menuitem', { name: 'Log out' })).toBeVisible()
  await expect(menu.getByRole('menuitem', { name: 'Data management' })).toHaveCount(0)
  await page.keyboard.press('Escape')
  expect(await adminPagesInNav(page)).toContain('Data management')
  await expect(page.getByRole('link', { name: 'Log in' })).toHaveCount(0)

  // A file without the export's columns is refused; choosing another file clears the message.
  const fileInput = page.locator('input[type="file"]')
  await fileInput.setInputFiles({ name: 'wrong-columns.csv', mimeType: 'text/csv', buffer: Buffer.from('a,b\n1,2\n') })
  await page.getByRole('button', { name: 'Upload and check' }).click()
  const rejected = page.getByRole('alert').filter({ hasText: 'The file was not accepted' })
  await expect(rejected).toContainText('Missing column(s)')
  await fileInput.setInputFiles(nextExport)
  await expect(rejected).toHaveCount(0)

  // Upload, merged into the live data by default: the licence the file does not have is kept.
  await expect(page.getByRole('radio', { name: /Merge into the live data/ })).toBeChecked()
  await fileInput.setInputFiles(nextExport)
  await page.getByRole('button', { name: 'Upload and check' }).click()
  const review = page.getByTestId('import-review')
  await expect(review).toContainText('evcs-fixture-next.xlsx', { timeout: 60_000 })
  await expect(page.getByTestId('merge-kept')).toContainText(/[\d,]+ licences? not in this file kept/)
  await expect(page.getByTestId('review-licences')).toContainText(/\b0 no longer in the file/)

  // Replacing the live data instead: the file is checked and compared, nothing is live yet.
  await page.getByRole('radio', { name: /Replace the live data/ }).check()
  await page.locator('input[type="file"]').setInputFiles(nextExport)
  await page.getByRole('button', { name: 'Upload and check' }).click()
  await expect(page.getByTestId('merge-kept')).toHaveCount(0, { timeout: 60_000 })
  await expect(page.getByTestId('import-warnings')).toContainText('not in the new file')
  await expect(page.getByTestId('review-licences')).toContainText(/[\d,]+ no longer in the file/)
  await expect(page.getByTestId('review-totals')).toContainText('Charging units')

  // Every licence is listed first; the filter narrows it to the flagged ones.
  // Correct one (the rules run again) and leave one out.
  const fixes = page.getByTestId('row-fixes')
  await expect(fixes.getByRole('heading', { name: /^All licences \(1\d\)$/ })).toBeVisible()
  await page.getByRole('combobox', { name: 'Show licences' }).click()
  await page.getByRole('option', { name: 'Needs attention' }).click()
  await expect(fixes.getByRole('heading', { name: 'Needs attention (8)' })).toBeVisible()
  const summary = page.getByTestId('review-summary')
  await expect(summary).toContainText('Data Health Score 40.0')
  const correct = fixes.getByRole('button', { name: /^Correct licence LA 12\/1\/16\/5 / })
  await correct.click()
  const dialog = page.getByRole('dialog', { name: /^Correct licence LA 12\/1\/16\/5 / })
  await dialog.getByLabel('Installed capacity (kW)').fill('22')
  await dialog.getByRole('button', { name: 'Save and check again' }).click()
  await expect(dialog).toHaveCount(0)
  await expect(correct).toHaveCount(0)
  // One flagged row fewer: (15 - 7) / 15 rows read.
  await expect(summary).toContainText('Data Health Score 46.7')

  const leaveOutButton = fixes.getByRole('button', { name: /^Leave licence LA 12\/1\/16\/3 .* out$/ })
  await leaveOutButton.click()
  const leaveOut = page.getByRole('dialog', { name: /^Leave licence LA 12\/1\/16\/3 / })
  await leaveOut.getByLabel('Reason').fill('Spec cannot be confirmed (E2E)')
  await leaveOut.getByRole('button', { name: 'Leave this licence out' }).click()
  await expect(leaveOut).toHaveCount(0)
  await expect(leaveOutButton).toHaveCount(0)

  await page.getByRole('combobox', { name: 'Show licences' }).click()
  await page.getByRole('option', { name: 'Corrected by admin' }).click()
  await expect(fixes.getByTestId('row-fix')).toHaveCount(1)
  await expect(fixes).toContainText('Installed capacity (kW): 220 → 22')

  const history = page.getByRole('region', { name: 'Import history' })
  const newest = history.locator('tbody tr').first()
  await expect(newest).toContainText('Awaiting review')

  // Confirm: it becomes the live import.
  await page.getByTestId('confirm-import').click()
  await expect(page.getByTestId('import-result')).toContainText(/is live/)
  await expect(review).toHaveCount(0)
  await expect(newest).toContainText('Completed')
  await expect(newest).toContainText('Live')

  // Its file is kept and can be downloaded again.
  const download = page.waitForEvent('download')
  await newest.getByRole('button', { name: /Download the uploaded file of import #\d+/ }).click()
  expect((await download).suggestedFilename()).toBe('evcs-fixture-next.xlsx')

  // The next upload applies the live import's fixes again to rows that did not change.
  await page.locator('input[type="file"]').setInputFiles(fixtureExport)
  await page.getByRole('button', { name: 'Upload and check' }).click()
  await expect(review).toContainText('evcs-fixture.xlsx', { timeout: 60_000 })
  const carried = page.getByTestId('carried-applied')
  await expect(carried).toContainText('2 earlier fixes were applied again')
  await expect(carried).toContainText('Installed capacity (kW) 220 → 22')
  await expect(carried).toContainText('left out: Spec cannot be confirmed (E2E)')
  await page.getByTestId('discard-import').click()
  await expect(page.getByTestId('import-result')).toContainText(/discarded/)

  // Update the live data: a copy of the live import, with its fixes kept, where any licence can be found or added.
  await page.getByTestId('edit-live').click()
  await expect(review).toContainText('Update the live data', { timeout: 60_000 })
  await page.getByRole('combobox', { name: 'Show licences' }).click()
  await page.getByRole('option', { name: 'Corrected by admin' }).click()
  await expect(page.getByTestId('row-fix')).toHaveCount(1)
  await page.getByLabel('Find a licence by number or holder').fill('KINETA')
  await expect(page.getByRole('heading', { name: 'Licences matching “KINETA”' })).toBeVisible()
  await expect(page.getByTestId('row-fix').first()).toContainText('KINETA')
  await page.getByLabel('Find a licence by number or holder').fill('')
  await page.getByTestId('add-row').click()
  const addDialog = page.getByRole('dialog', { name: 'Add a licence' })
  for (const [label, value] of [
    ['Licence no.', 'LA 12/1/16/99 (D-EVCS)'], ['Licence holder', 'E2E NEW CHARGE SDN BHD'], ['State', 'SELANGOR'],
    ['District', 'PETALING'], ['Address', 'Lot 1, Jalan E2E'], ['Validity period', '1/3/2026 - 28/2/2036'],
    ['Reason', 'Licence issued after the last export (E2E)'],
  ]) await addDialog.getByLabel(label!, { exact: true }).fill(value!)
  // The chargers are entered as numbers; the units and capacity are filled in from them.
  await addDialog.getByLabel('Power of charger 1 in kW').fill('22')
  await addDialog.getByLabel('Number of units of charger 1').fill('2')
  await expect(addDialog).toContainText('Saved as “22kW AC : 2 unit”')
  await expect(addDialog.getByLabel('AC units', { exact: true })).toHaveValue('2')
  await expect(addDialog.getByLabel('DC units', { exact: true })).toHaveValue('0')
  await expect(addDialog.getByLabel('Installed capacity (kW)', { exact: true })).toHaveValue('44')
  await addDialog.getByRole('button', { name: 'Add and check' }).click()
  await expect(addDialog).toBeHidden()
  await expect(page.getByTestId('row-fix').first()).toContainText('E2E NEW CHARGE SDN BHD')
  await expect(page.getByTestId('row-fix').first()).toContainText('Added by admin')
  await expect(page.getByTestId('review-licences')).toContainText('1 new')
  await expect(page.getByTestId('confirm-import')).toHaveText(/Make these changes live/)
  await page.getByTestId('discard-import').click()
  await expect(page.getByTestId('import-result')).toContainText(/discarded/)

  // Roll back to the fixture import.
  await page.getByTestId('roll-back').click()
  await page.getByTestId('roll-back-confirm').click()
  await expect(page.getByTestId('import-result')).toContainText(/is live again/)
  await expect(history.locator('tbody tr', { hasText: 'Rolled back' }).first()).toContainText('evcs-fixture-next.xlsx')
  await expect(history.locator('tbody tr', { hasText: 'Live' })).toHaveCount(1)

  // The audit log shows what just happened, newest first, failed log-in included.
  await goToAdminPage(page, 'Audit log')
  const audit = page.getByTestId('audit-table')
  await expect(audit.locator('tbody tr').first()).toContainText('Rolled back')
  await expect(audit).toContainText('File downloaded')
  await expect(audit).toContainText('Import made live')
  await expect(audit).toContainText('Uploaded for review')
  await expect(audit).toContainText('Licence corrected')
  await expect(audit).toContainText('Licence left out')
  await expect(audit).toContainText('evcs-fixture-next.xlsx')
  await expect(audit).toContainText('Failed log-in')
  await page.getByRole('combobox', { name: 'Action' }).click()
  await page.getByRole('option', { name: 'Failed log-in' }).click()
  await expect(page).toHaveURL(/action=login\.failed/)
  await expect(audit.locator('tbody tr').first()).toContainText(email!)
  await expect(audit).not.toContainText('Rolled back')
  // The filtered log downloads as CSV, and the download is itself recorded.
  const csv = page.waitForEvent('download')
  await page.getByTestId('audit-export').click()
  const file = await csv
  expect(file.suggestedFilename()).toMatch(/^evcs-audit-log-\d{8}\.csv$/)
  const text = readFileSync((await file.path())!, 'utf8')
  expect(text).toContain('occurred_at,action,actor')
  expect(text).toContain(`login.failed,${email}`)
  expect(text).not.toContain('import.rolled_back')
  await page.getByRole('combobox', { name: 'Action' }).click()
  await page.getByRole('option', { name: 'All actions' }).click()
  await expect(audit.locator('tbody tr').first()).toContainText('Audit log downloaded')
  // Back to the Data management page (a click on the nav can land while the select's menu is closing).
  await page.goto('/admin')
  await expect(page.getByRole('heading', { name: 'Data management', level: 1 })).toBeVisible()

  // The token survives a reload of the tab (sessionStorage), then Log out ends it.
  await page.reload()
  await expect(page.getByRole('heading', { name: 'Data management', level: 1 })).toBeVisible()
  await logOut(page)
  await expect(page).toHaveURL('/')
  await expect(page.getByRole('link', { name: 'Log in' })).toBeVisible()
  await expect(page.getByTestId('account-menu')).toHaveCount(0)
})
