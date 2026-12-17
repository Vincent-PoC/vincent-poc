import type { AskQuery } from '~/types/api'
import { builderRows, builderToQuery, DEFAULT_STATE, DIMENSIONS, measureLabel } from '~/utils/builder'
import { formatInt, formatMw, formatPct, titleCase } from '~/utils/format'

// "Ask the data": the figures behind an AI answer, shown so visitors can check them.

export const ASK_EXAMPLES = [
  'Which state has the most DC chargers?',
  'Which 5 companies hold the most charging units?',
  'How many sites are there in Johor?',
  'How many new licences started each month?',
  'Berapa unit pengecas DC di Selangor?',
] as const

export const QUESTION_MIN = 3
export const QUESTION_MAX = 300
/** Earlier questions sent with a follow-up, and how long an earlier answer may be (the API allows 1,000 characters). */
export const HISTORY_TURNS = 3
export const HISTORY_ANSWER_MAX = 600

export type AskTurn = { question: string, answer: string }
export type AskHistoryMessage = { role: 'user' | 'assistant', content: string }

/**
 * The conversation so far, as the API takes it with a follow-up: the last
 * HISTORY_TURNS questions and answers, oldest first, long answers shortened.
 * Kept in the page only; nothing is stored.
 */
export function askHistory(turns: AskTurn[]): AskHistoryMessage[] {
  return turns.slice(-HISTORY_TURNS).flatMap(t => [
    { role: 'user' as const, content: t.question },
    { role: 'assistant' as const, content: t.answer.length > HISTORY_ANSWER_MAX ? `${t.answer.slice(0, HISTORY_ANSWER_MAX - 1)}…` : t.answer },
  ])
}

type Band = { key: string, type: string, label: string }

/** What one tool call looked up, in words. */
export function askQueryTitle(q: AskQuery, bands: Band[] = []): string {
  if (q.tool === 'get_overview') return 'Headline totals'
  const by = DIMENSIONS.find(d => d.value === q.args.by)!.label.toLowerCase()
  const parts = [`${measureLabel(q.args.measure)} by ${by}`]
  const filters: string[] = []
  if (q.args.state) filters.push(titleCase(q.args.state))
  if (q.args.band) {
    const band = bands.find(b => b.key === q.args.band)
    filters.push(band ? `sites with ${band.type} ${band.label} chargers` : q.args.band)
  }
  if (filters.length) parts.push(`(${filters.join(', ')})`)
  return parts.join(' ')
}

/** Rows to show for one tool call: label and formatted value. */
export function askQueryRows(q: AskQuery): { label: string, value: string }[] {
  if (q.tool === 'get_overview') {
    const k = q.result.kpis
    return [
      { label: 'Sites', value: formatInt(k.sites) },
      { label: 'Licences', value: formatInt(k.licences) },
      { label: 'Charging units', value: formatInt(k.units) },
      { label: 'AC units', value: formatInt(k.units_ac) },
      { label: 'DC units', value: formatInt(k.units_dc) },
      { label: 'DC share', value: formatPct(k.dc_share_pct) },
      { label: 'Charging bays', value: formatInt(k.bays) },
      { label: 'Installed capacity', value: formatMw(k.installed_mw) },
      { label: 'Licence holders', value: formatInt(k.holders) },
      { label: 'States', value: formatInt(k.states) },
    ]
  }
  const format = q.args.measure === 'installed_mw' ? formatMw : formatInt
  return [
    ...builderRows(q.result).map(r => ({ label: r.label, value: format(r.value) })),
    { label: 'Total', value: format(q.result.total) },
  ]
}

/** The same breakdown on the Charts page, or null for the headline totals. */
export function askChartsLink(q: AskQuery): { path: string, query: Record<string, string> } | null {
  if (q.tool === 'get_overview') return null
  return {
    path: '/charts',
    query: builderToQuery({
      by: q.args.by,
      measure: q.args.measure,
      state: q.args.state ?? '',
      band: q.args.band ?? '',
      limit: q.args.limit ?? DEFAULT_STATE.limit,
      chart: '',
    }),
  }
}

/** A friendly message for a failed question. */
export function askErrorMessage(error: unknown): string {
  const e = error as { status?: number, statusCode?: number, data?: { message?: string, errors?: Record<string, string[]> } }
  const first = e.data?.errors ? Object.values(e.data.errors)[0]?.[0] : undefined
  if (first) return first
  if (e.data?.message) return e.data.message
  if ((e.status ?? e.statusCode) === 429) return 'Too many questions in a minute. Wait a moment and try again.'
  return 'The API did not respond. It may be waking up from idle; try again in a few seconds.'
}
