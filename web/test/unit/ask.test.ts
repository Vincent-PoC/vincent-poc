import { describe, expect, it } from 'vitest'
import { askChartsLink, askErrorMessage, askHistory, askQueryRows, askQueryTitle, HISTORY_ANSWER_MAX } from '~/utils/ask'
import type { AskQuery } from '~/types/api'

const holders: AskQuery = {
  tool: 'get_breakdown',
  args: { by: 'holder', measure: 'units_dc', state: 'SELANGOR', band: 'dc_50_89', limit: 5 },
  result: {
    by: 'holder',
    measure: 'units_dc',
    rows: [{ key: 'A', label: 'A SDN BHD', value: 1200 }, { key: 'B', label: 'B SDN BHD', value: 30 }],
    other: { groups: 4, value: 10 },
    total: 1240,
  },
}

const mw: AskQuery = {
  tool: 'get_breakdown',
  args: { by: 'state', measure: 'installed_mw', state: null, band: null, limit: 15 },
  result: { by: 'state', measure: 'installed_mw', rows: [{ key: 'JOHOR', label: 'JOHOR', value: 12.5 }], other: null, total: 12.5 },
}

const overview: AskQuery = {
  tool: 'get_overview',
  args: {},
  result: {
    kpis: { sites: 2513, licences: 2400, units: 9000, units_ac: 7000, units_dc: 2000, dc_share_pct: 22.2, bays: 9500, bays_ac: 7300, bays_dc: 2200, installed_mw: 210.5, holders: 300, states: 14 },
    states_not_covered: ['SABAH', 'SARAWAK'],
  },
}

describe('ask: figures used', () => {
  it('describes a breakdown with its filters', () => {
    expect(askQueryTitle(holders, [{ key: 'dc_50_89', type: 'DC', label: '50–89 kW' }]))
      .toBe('DC units by licence holder (Selangor, sites with DC 50–89 kW chargers)')
    expect(askQueryTitle(holders)).toContain('dc_50_89')
    expect(askQueryTitle(mw)).toBe('Installed MW by state')
    expect(askQueryTitle(overview)).toBe('Headline totals')
  })

  it('lists rows, Other and the total, formatted by measure', () => {
    expect(askQueryRows(holders)).toEqual([
      { label: 'A SDN BHD', value: '1,200' },
      { label: 'B SDN BHD', value: '30' },
      { label: 'Other (4 licence holders)', value: '10' },
      { label: 'Total', value: '1,240' },
    ])
    expect(askQueryRows(mw).at(-1)!.value).toContain('MW')
    expect(askQueryRows(overview)).toHaveLength(10)
    expect(askQueryRows(overview)[0]).toEqual({ label: 'Sites', value: '2,513' })
  })

  it('links a breakdown to the same chart, but not the headline totals', () => {
    expect(askChartsLink(holders)).toEqual({
      path: '/charts',
      query: { by: 'holder', measure: 'units_dc', state: 'SELANGOR', band: 'dc_50_89', limit: '5' },
    })
    expect(askChartsLink(mw)).toEqual({ path: '/charts', query: { by: 'state', measure: 'installed_mw' } })
    expect(askChartsLink(overview)).toBeNull()
  })
})

describe('ask: errors', () => {
  it('prefers the API message, then validation, then a fallback', () => {
    expect(askErrorMessage({ status: 422, data: { errors: { question: ['Too short.'] } } })).toBe('Too short.')
    expect(askErrorMessage({ status: 429, data: { message: 'Today\'s questions are used up.' } })).toBe('Today\'s questions are used up.')
    expect(askErrorMessage({ status: 429 })).toContain('Too many questions')
    expect(askErrorMessage(new Error('network'))).toContain('did not respond')
  })
})

describe('askHistory', () => {
  it('is empty for the first question', () => {
    expect(askHistory([])).toEqual([])
  })

  it('sends the last three questions and answers, oldest first', () => {
    const turns = [1, 2, 3, 4].map(i => ({ question: `Question ${i}`, answer: `Answer ${i}` }))
    const history = askHistory(turns)
    expect(history).toHaveLength(6)
    expect(history[0]).toEqual({ role: 'user', content: 'Question 2' })
    expect(history[1]).toEqual({ role: 'assistant', content: 'Answer 2' })
    expect(history[5]).toEqual({ role: 'assistant', content: 'Answer 4' })
  })

  it('shortens a long answer, never past what the API takes', () => {
    const [, answer] = askHistory([{ question: 'Q', answer: 'a'.repeat(2000) }])
    expect(answer!.content).toHaveLength(HISTORY_ANSWER_MAX)
    expect(answer!.content.endsWith('…')).toBe(true)
    expect(askHistory([{ question: 'Q', answer: 'short' }])[1]!.content).toBe('short')
  })
})
