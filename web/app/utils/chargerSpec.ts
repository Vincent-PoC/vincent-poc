/** One kind of charger on a licence: its power, AC or DC, and how many units. */
export interface ChargerLine {
  kw: number | null
  type: 'AC' | 'DC'
  units: number | null
}

// The same entry shapes as App\Cleaning\ChargerSpecParser.
const FORWARD = /(\d+(?:\.\d+)?)\s*(?:kw)?\s*(ac|dc)\b\s*(?:[:=\-x]+\s*)?(?:x\s*)?(\d+)\s*(?:units?\b|uni\b)?/gi
const REVERSE = /(\d+)\s*units?\s*[:=/x]\s*(\d+(?:\.\d+)?)\s*(?:kw)?\s*(ac|dc)\b/gi
const FUTURE_NOTE = /\(\s*\d+\s*units?\s+for\s+future\s*\)/gi
const SEPARATORS = /[\s,&;+/:-]+/g

function parseWith(text: string, pattern: RegExp, kw: number, type: number, units: number): ChargerLine[] | null {
  const matches = [...text.matchAll(pattern)]
  if (matches.length === 0) return null
  if (text.replace(pattern, '').replace(SEPARATORS, '') !== '') return null
  return matches.map(m => ({
    kw: Number(m[kw]),
    type: m[type]!.toUpperCase() === 'AC' ? 'AC' : 'DC',
    units: Number(m[units]),
  }))
}

/** The spec text as charger lines, or null when the cleaning rules could not read it either. */
export function parseChargerSpec(spec: string): ChargerLine[] | null {
  const text = spec.replace(FUTURE_NOTE, ' ').trim()
  if (text === '') return null
  return parseWith(text, FORWARD, 1, 2, 3) ?? parseWith(text, REVERSE, 2, 3, 1)
}

/** A line is complete when it has a power above 0 and at least one unit. */
export function lineComplete(line: ChargerLine): boolean {
  return line.kw !== null && line.kw > 0 && line.units !== null && Number.isInteger(line.units) && line.units > 0
}

/** "22kW AC : 2 unit, 60kW DC : 1 unit", the way the export writes it. Incomplete lines are skipped. */
export function formatChargerSpec(lines: ChargerLine[]): string {
  return lines.filter(lineComplete).map(l => `${l.kw}kW ${l.type} : ${l.units} unit`).join(', ')
}

/** AC and DC units and the kW total of the complete lines. */
export function chargerTotals(lines: ChargerLine[]): { ac: number, dc: number, kw: number } {
  const totals = { ac: 0, dc: 0, kw: 0 }
  for (const line of lines.filter(lineComplete)) {
    if (line.type === 'AC') totals.ac += line.units!
    else totals.dc += line.units!
    totals.kw += line.kw! * line.units!
  }
  totals.kw = Math.round(totals.kw * 100) / 100
  return totals
}
