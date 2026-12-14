import { describe, expect, it } from 'vitest'
import { csvValue, rowsToCsv, tableRows } from '~/utils/tableCsv'

describe('csvValue', () => {
  it('drops thousands separators from numbers only', () => {
    expect(csvValue('1,966')).toBe('1966')
    expect(csvValue('1,234,567.5')).toBe('1234567.5')
    expect(csvValue('60.98')).toBe('60.98')
    expect(csvValue('17.0%')).toBe('17.0%')
    expect(csvValue('Kuala Lumpur, Putrajaya')).toBe('Kuala Lumpur, Putrajaya')
  })

  it('collapses whitespace', () => {
    expect(csvValue('  Pulau \n Pinang ')).toBe('Pulau Pinang')
  })
})

describe('rowsToCsv', () => {
  it('quotes commas, quotes and line breaks and ends rows with CRLF', () => {
    expect(rowsToCsv([['State', 'Units'], ['Selangor', '1,934'], ['A "B", C', '2']]))
      .toBe('State,Units\r\nSelangor,1934\r\n"A ""B"", C",2\r\n')
  })
})

describe('tableRows', () => {
  it('reads the header and body as shown and skips empty rows', () => {
    const box = document.createElement('div')
    box.innerHTML = `<table>
      <thead><tr><th>State</th><th><span class="sr-only">Details</span></th><th>Units</th></tr></thead>
      <tbody><tr><td><a href="/explorer?state=X">Selangor</a></td><td></td><td>1,934</td></tr><tr><td></td></tr></tbody>
    </table>`
    expect(tableRows(box)).toEqual([['State', 'Details', 'Units'], ['Selangor', '', '1,934']])
  })

  it('is empty without a table', () => {
    expect(tableRows(document.createElement('div'))).toEqual([])
  })
})
