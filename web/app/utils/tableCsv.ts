/**
 * Table view → CSV, for the download button on every chart card. It reads the
 * table as shown, so each card's columns and labels carry over without a
 * second definition. Opens in Excel: UTF-8 with a byte-order mark.
 */

/** "1,966" → "1966" so spreadsheets read it as a number; anything else stays as shown. */
export function csvValue(text: string): string {
  const value = text.replace(/\s+/g, ' ').trim()
  return /^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(value) ? value.replace(/,/g, '') : value
}

function quote(value: string): string {
  return /[",\n]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value
}

export function rowsToCsv(rows: string[][]): string {
  return rows.map(row => row.map(cell => quote(csvValue(cell))).join(',')).join('\r\n') + '\r\n'
}

/** Header and body rows of the first table inside `root`, as text. Screen-reader-only labels are kept. */
export function tableRows(root: ParentNode): string[][] {
  const table = root.querySelector('table')
  if (!table) return []
  return [...table.querySelectorAll('tr')]
    .map(tr => [...tr.querySelectorAll('th, td')].map(cell => cell.textContent ?? ''))
    .filter(row => row.some(cell => cell.trim() !== ''))
}

export function downloadCsv(rows: string[][], fileName: string): void {
  const blob = new Blob(['﻿', rowsToCsv(rows)], { type: 'text/csv;charset=utf-8' })
  const url = URL.createObjectURL(blob)
  downloadUrl(url, fileName)
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
