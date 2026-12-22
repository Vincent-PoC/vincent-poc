// Fetches the EVCS licence register from the Looker Studio report on ST's
// website and writes it as CSV, with the column names of ST's Excel export,
// for POST /api/ops/st-check (st-check.yml).
//
//   node scripts/fetch-st-export.mjs <out.csv> [<error.txt>]
//
// The report shows 500 rows a page. The script opens it in headless Chromium,
// asks for the whole table in one request, and reads the rows from the
// report's own data response instead of from the page, so it does not depend
// on scrolling. It checks the result before writing anything; on failure it
// exits 1 and writes the reason to <error.txt>, which the workflow emails.
import { writeFileSync } from 'node:fs'
import { chromium } from '@playwright/test'

// The report embedded on https://www.st.gov.my/stakeholders/electricity/list-of-registered-electricity-industry-professionals-and-licensees/list-electric-vehicle-charging-system-evcs-licensee
const REPORT_URL = 'https://datastudio.google.com/u/0/reporting/e48dd972-836b-4d08-9ab8-0cd3579de9ec/page/SWLrF?s=uHItW7HZRnA'

// In the report's order, which is the order of ST's Excel export (App\Import\SourceColumns).
const COLUMNS = [
  'BIL.', 'NO. LESEN', 'NAMA PEMEGANG LESEN', 'ALAMAT PEPASANGAN', 'NEGERI', 'DAERAH',
  'KEUPAYAAN SETIAP UNIT PENGECAS', 'JUMLAH BILANGAN UNIT PENGECAS', 'DC', 'AC',
  'KAPASITI PEPASANGAN(kW)', 'TEMPOH SAH LESEN', 'JUMLAH BAY', 'AC BAY', 'DC BAY',
]
const TEXT = new Set([1, 2, 3, 4, 5, 6, 11])
const MIN_ROWS = 1000
const WAIT_MS = 90_000

const [out, errorFile] = process.argv.slice(2)
if (!out) {
  console.error('Usage: node scripts/fetch-st-export.mjs <out.csv> [<error.txt>]')
  process.exit(2)
}

/** The columnar table of a data response as rows of strings ('' for null). */
function rowsOf(table) {
  const columns = table.column.map((column) => {
    const kind = Object.keys(column).find(key => key.endsWith('Column'))
    const values = (column[kind]?.values ?? []).map(value => String(value))
    for (const index of column.nullIndex ?? []) values.splice(index, 0, '')
    return values
  })
  return Array.from({ length: table.size }, (_, row) => columns.map(values => values[row] ?? ''))
}

/** Throws unless the table looks like the licence register. */
function check(table, rows) {
  if (table.columnInfo.length !== COLUMNS.length) throw new Error(`The report's table has ${table.columnInfo.length} columns, expected ${COLUMNS.length}. ST may have changed the report.`)
  if (table.totalCount !== undefined && Number(table.totalCount) !== rows.length) throw new Error(`Only ${rows.length} of ${table.totalCount} rows came back.`)
  if (rows.length < MIN_ROWS) throw new Error(`Only ${rows.length} rows, expected at least ${MIN_ROWS}.`)
  const licences = rows.filter(row => /^\s*LA\b/i.test(row[1])).length
  if (licences < rows.length * 0.95) throw new Error('The second column does not hold licence numbers (LA ...). ST may have changed the columns.')
  for (let index = 0; index < COLUMNS.length; index++) {
    if (TEXT.has(index) || index === 0) continue
    const numeric = rows.filter(row => row[index] === '' || Number.isFinite(Number(row[index]))).length
    if (numeric < rows.length * 0.95) throw new Error(`Column ${COLUMNS[index]} is not numeric. ST may have changed the columns.`)
  }
}

const csvCell = value => /[",\r\n]/.test(value) ? `"${value.replaceAll('"', '""')}"` : value

const browser = await chromium.launch()
try {
  const page = await browser.newPage({ viewport: { width: 1600, height: 1000 } })
  let table = null
  // The whole table at once: the page asks for 500 rows.
  await page.route('**/batchedDataV2*', route => route.continue({
    postData: (route.request().postData() ?? '').replace(/("paginateInfo":\{"startRow":1,"rowsCount":)\d+/g, '$110000'),
  }))
  page.on('response', async (response) => {
    if (!response.url().includes('batchedDataV2')) return
    try {
      const data = JSON.parse((await response.text()).replace(/^\)\]\}'\s*/, ''))
      for (const answer of data.dataResponse ?? []) {
        for (const subset of answer.dataSubset ?? []) {
          const candidate = subset.dataset?.tableDataset
          if (candidate?.columnInfo?.length === COLUMNS.length && (!table || candidate.size > table.size)) table = candidate
        }
      }
    }
    catch { 
      // Not a data response.
    }
  })

  await page.goto(REPORT_URL, { waitUntil: 'domcontentloaded', timeout: WAIT_MS })
  const until = Date.now() + WAIT_MS5
  while (!table && Date.now() < until) await page.waitForTimeout(1000)
  if (!table) throw new Error(`The licence table did not load within ${WAIT_MS / 1000} seconds.`)

  const rows = rowsOf(table)
  check(table, rows)
  writeFileSync(out, [COLUMNS, ...rows].map(row => row.map(csvCell).join(',')).join('\r\n') + '\r\n')
  console.log(`Wrote ${rows.length} rows to ${out}`)
}
catch (error) {
  const message = `Fetching ST's register failed: ${error instanceof Error ? error.message : String(error)}`
  console.error(message)
  if (errorFile) writeFileSync(errorFile, message)
  process.exitCode = 1
}
finally {
  await browser.close()
}
