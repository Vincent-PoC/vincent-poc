// What one visitor's page view asks the API for, as the dashboard does it.
// Shared by load.js and spike.js. Each request is tagged with its endpoint
// group, so the summary shows p95 per group.
import http from 'k6/http'
import { check, group } from 'k6'

export const BASE_URL = __ENV.API_BASE_URL || 'http://localhost:8080'

const STATES = ['SELANGOR', 'KUALA LUMPUR', 'PULAU PINANG', 'JOHOR', 'PERAK', 'PAHANG', 'KEDAH', 'MELAKA']
const WORDS = ['charging', 'jalan', 'sdn', 'lot', 'petaling', 'kuala', 'johor', '12/1/16/1']
const SORTS = ['source_row', 'licence_no', 'holder_name', 'units', 'capacity_kw', 'valid_from']
const BANDS = ['ac_22', 'ac_up_to_7_4', 'dc_90_180', 'dc_over_180', 'dc_under_50']
const CODES = ['spec_unparsed', 'kw_mismatch', 'date_invalid', 'name_alias_applied']

const pick = items => items[Math.floor(Math.random() * items.length)]
const maybe = (p, value) => (Math.random() < p ? value : undefined)

function url(path, query = {}) {
  const params = Object.entries(query)
    .filter(([, v]) => v !== undefined)
    .map(([k, v]) => `${k}=${encodeURIComponent(v)}`)
    .join('&')
  return `${BASE_URL}${path}${params ? `?${params}` : ''}`
}

// Extra tags for every request of the current iteration (spike.js tags the phase).
let extraTags = {}
export function setTags(tags) {
  extraTags = tags
}

function get(requests, name) {
  const responses = http.batch(requests.map(r => ['GET', r, null, { tags: { name, ...extraTags } }]))
  check(responses, { [`${name}: all 200`]: rs => rs.every(r => r.status === 200) })
}

export function overview() {
  group('overview', () => get([
    url('/api/stats/overview'),
    url('/api/stats/states'),
    url('/api/stats/operators', { limit: 10 }),
    url('/api/stats/power-bands'),
    url('/api/stats/trend'),
  ], 'stats'))
}

export function explorer() {
  group('explorer', () => {
    get([url('/api/sites/filters')], 'sites-filters')
    get([url('/api/sites', {
      q: maybe(0.4, pick(WORDS)),
      state: maybe(0.5, pick(STATES)),
      band: maybe(0.2, pick(BANDS)),
      sort: pick(SORTS),
      dir: pick(['asc', 'desc']),
      page: 1 + Math.floor(Math.random() * 5),
      per_page: 25,
    })], 'sites')
  })
}

export function map() {
  group('map', () => get([url('/api/stats/states')], 'stats'))
}

export function dataQuality() {
  group('data quality', () => get([
    url('/api/data-quality'),
    url('/api/data-quality/issues', { code: maybe(0.7, pick(CODES)), page: 1, per_page: 25 }),
  ], 'data-quality'))
}

/** One page view: mostly Overview and Explorer. */
export function pageView() {
  const r = Math.random()
  if (r < 0.45) overview()
  else if (r < 0.8) explorer()
  else if (r < 0.9) map()
  else dataQuality()
}

export const THRESHOLDS = {
  'http_req_duration': ['p(95)<500'],
  'http_req_duration{name:stats}': ['p(95)<500'],
  'http_req_duration{name:sites}': ['p(95)<500'],
  'http_req_failed': ['rate<0.01'],
  'checks': ['rate>0.99'],
}

/** JSON for the report plus a short text summary with p95 per endpoint group. */
export function summary(name, data, extraLines = []) {
  const m = data.metrics
  const p95 = key => (m[key] ? `${m[key].values['p(95)'].toFixed(1)} ms` : 'n/a')
  const text = [
    `${name}: ${m.http_reqs.values.count} requests, ${m.http_reqs.values.rate.toFixed(1)} req/s, max ${m.vus_max.values.max} VUs`,
    `p95 all: ${p95('http_req_duration')}`,
    ...[['stats', 'http_req_duration{name:stats}'], ['Explorer (sites)', 'http_req_duration{name:sites}'], ...extraLines]
      .filter(([, key]) => m[key])
      .map(([label, key]) => `p95 ${label}: ${p95(key)}`),
    `error rate: ${(m.http_req_failed.values.rate * 100).toFixed(2)} % (threshold < 1 %)`,
    '',
  ].join('\n')
  return {
    [`reports/k6-${name}-summary.json`]: JSON.stringify(data, null, 2),
    [`reports/k6-${name}-summary.txt`]: text,
    stdout: text,
  }
}
