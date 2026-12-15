import type { RouteLocationRaw } from 'vue-router'
import type { Operators, PowerBand, StateTotals, TrendPoint } from '~/types/api'
import { formatInt, formatMonth, formatPct, titleCase } from '~/utils/format'

// "Key findings" on the Overview: a few plain sentences worked out from the
// live data on every import, so the page says what the numbers mean and not
// only what they are. No outside data, no model: fixed sentence templates.

export interface Finding {
  key: string
  /** The sentence, with the figures already in it. */
  text: string
  /** Where to see the numbers behind it. */
  to: RouteLocationRaw
  link: string
}

export interface FindingInput {
  states: StateTotals[]
  operators: Operators | undefined
  bands: PowerBand[]
  trend: TrendPoint[]
  /** "YYYY-MM" of the import: months after it are licences that start later. */
  asOfMonth: string | undefined
}

const KLANG_VALLEY = ['KUALA LUMPUR', 'SELANGOR', 'PUTRAJAYA']

const pct = (part: number, whole: number) => (whole > 0 ? Math.round((part / whole) * 1000) / 10 : 0)

function joinNames(names: string[]): string {
  if (names.length <= 1) return names.join('')
  return `${names.slice(0, -1).join(', ')} and ${names.at(-1)}`
}

/** "2026-12" → "2025-12": the same month n months earlier. */
export function monthsBefore(month: string, n: number): string {
  const [y, m] = month.split('-').map(Number)
  const index = y! * 12 + (m! - 1) - n
  return `${Math.floor(index / 12)}-${String((index % 12) + 1).padStart(2, '0')}`
}

export function keyFindings(input: FindingInput): Finding[] {
  const out: Finding[] = []
  const { states, operators, bands, trend, asOfMonth } = input

  // 1. Where the chargers are: the Klang Valley's share, all units and DC.
  const units = states.reduce((s, r) => s + r.units, 0)
  const dc = states.reduce((s, r) => s + r.units_dc, 0)
  const kv = states.filter(r => KLANG_VALLEY.includes(r.state))
  if (units > 0 && kv.length) {
    const kvUnits = kv.reduce((s, r) => s + r.units, 0)
    const kvDc = kv.reduce((s, r) => s + r.units_dc, 0)
    out.push({
      key: 'klang-valley',
      text: `Kuala Lumpur, Selangor and Putrajaya have ${formatPct(pct(kvUnits, units))} of all charging units`
        + (dc > 0 ? ` and ${formatPct(pct(kvDc, dc))} of the DC fast chargers.` : '.'),
      to: '/map',
      link: 'See the map',
    })
  }

  // 2. The thinnest coverage: the three states with the fewest units, and any without DC.
  if (states.length >= 4) {
    const fewest = [...states].sort((a, b) => a.units - b.units || a.state.localeCompare(b.state)).slice(0, 3)
    const noDc = states.filter(r => r.units_dc === 0).map(r => titleCase(r.state))
    out.push({
      key: 'thin-coverage',
      text: `${joinNames(fewest.map(r => titleCase(r.state)))} have ${formatInt(fewest.reduce((s, r) => s + r.units, 0))} units between them`
        + ` (${formatPct(pct(fewest.reduce((s, r) => s + r.units, 0), units))}).`
        + (noDc.length ? ` ${joinNames(noDc)} ${noDc.length === 1 ? 'has' : 'have'} no DC fast charger at all.` : ''),
      to: { path: '/explorer', query: { state: fewest[0]!.state } },
      link: `Sites in ${titleCase(fewest[0]!.state)}`,
    })
  }

  // 3. Who builds them: the largest holder.
  const top = operators?.top[0]
  if (top && operators!.total > 0) {
    out.push({
      key: 'largest-holder',
      text: `The largest licence holder, ${top.holder_name}, runs ${formatInt(top.units)} units (${formatPct(top.share_pct)})`
        + ` at ${formatInt(top.sites)} sites; the other ${formatInt(operators!.top.length - 1 + operators!.others.holders)} holders share the rest.`,
      to: { path: '/explorer', query: { holder: top.holder_name } },
      link: 'Its sites',
    })
  }

  // 4. How fast: units of 50 kW DC or more, among the banded units.
  const banded = bands.reduce((s, b) => s + b.units, 0)
  if (banded > 0) {
    const highPower = bands.filter(b => b.type === 'DC' && b.key !== 'dc_under_50').reduce((s, b) => s + b.units, 0)
    const ac22 = bands.find(b => b.key === 'ac_22')
    out.push({
      key: 'high-power',
      text: `Only ${formatPct(pct(highPower, banded))} of the units are DC chargers of 50 kW or more`
        + (ac22 ? `; the most common charger is 22 kW AC (${formatPct(pct(ac22.units, banded))}).` : '.'),
      to: { path: '/charts', query: { by: 'band' } },
      link: 'Units by power band',
    })
  }

  // 5. Growth: new sites in the last 12 months up to the import, against the 12 before.
  if (asOfMonth && trend.length) {
    const from = monthsBefore(asOfMonth, 11)
    const prevFrom = monthsBefore(asOfMonth, 23)
    const prevTo = monthsBefore(asOfMonth, 12)
    const sum = (a: string, b: string) => trend.filter(p => p.month >= a && p.month <= b).reduce((s, p) => s + p.sites, 0)
    const recent = sum(from, asOfMonth)
    const before = sum(prevFrom, prevTo)
    if (recent > 0) {
      const change = before > 0 ? Math.round(((recent - before) / before) * 100) : null
      out.push({
        key: 'growth',
        text: `${formatInt(recent)} sites started their licence from ${formatMonth(from)} to ${formatMonth(asOfMonth)}`
          + (change === null ? '.' : `, ${Math.abs(change)}% ${change >= 0 ? 'more' : 'fewer'} than in the 12 months before.`),
        to: { path: '/charts', query: { by: 'month', measure: 'sites' } },
        link: 'Sites per month',
      })
    }
  }

  // 6. Fast charging outside the cities: the state whose units are most often DC.
  if (states.length >= 4 && dc > 0) {
    const ranked = states.filter(r => r.units >= 50) // too few units make a share meaningless
      .sort((a, b) => b.units_dc / b.units - a.units_dc / a.units || a.state.localeCompare(b.state))
    const best = ranked[0]
    if (best && !KLANG_VALLEY.includes(best.state)) {
      out.push({
        key: 'dc-share',
        text: `${titleCase(best.state)} has the highest share of DC fast chargers: ${formatPct(pct(best.units_dc, best.units))} of its units,`
          + ` against ${formatPct(pct(dc, units))} nationally.`,
        to: { path: '/explorer', query: { state: best.state } },
        link: `Sites in ${titleCase(best.state)}`,
      })
    }
  }

  // 7. The average site: units and bays per site.
  const sites = states.reduce((s, r) => s + r.sites, 0)
  const bays = states.reduce((s, r) => s + r.bays, 0)
  if (sites > 0 && units > 0) {
    const per = (n: number) => (Math.round((n / sites) * 10) / 10).toLocaleString('en-MY', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
    out.push({
      key: 'per-site',
      text: `On average, a site has ${per(units)} charging units` + (bays > 0 ? ` and ${per(bays)} parking bays.` : '.'),
      to: '/explorer',
      link: 'Browse the sites',
    })
  }

  return out
}
