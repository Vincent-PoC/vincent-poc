// Smoke test: a few virtual users for 30 s against the public API.
// setup() first warms the API up (a freshly deployed or woken Railway service
// is slow for its first requests); thresholds count only the measured phase.
// Usage: k6 run tests/k6/smoke.js
//        k6 run -e API_BASE_URL=https://staging.example.com tests/k6/smoke.js
import http from 'k6/http'
import { check, sleep } from 'k6'

const BASE_URL = __ENV.API_BASE_URL || 'http://localhost:8080'

export const options = {
  vus: 2,
  duration: '30s',
  thresholds: {
    'http_req_duration{phase:measure}': ['p(95)<500'],
    'http_req_failed{phase:measure}': ['rate<0.01'],
    checks: ['rate==1.0'],
  },
}

const WARMUP_REQUESTS = 10

export function setup() {
  for (let i = 0; i < WARMUP_REQUESTS; i++) {
    http.get(`${BASE_URL}/api/ping`, { tags: { phase: 'warmup' }, timeout: '60s' })
  }
}

export default function () {
  const res = http.get(`${BASE_URL}/api/ping`, { tags: { phase: 'measure' } })

  check(res, {
    'status is 200': r => r.status === 200,
    'body says pong': r => r.json('message') === 'pong',
  })

  sleep(1)
}

export function handleSummary(data) {
  return {
    'reports/k6-smoke-summary.json': JSON.stringify(data, null, 2),
    stdout: textSummary(data),
  }
}

function textSummary(data) {
  const d = data.metrics['http_req_duration{phase:measure}'].values
  const failed = data.metrics['http_req_failed{phase:measure}'].values.rate
  return [
    `requests: ${data.metrics.http_reqs.values.count - WARMUP_REQUESTS} (after ${WARMUP_REQUESTS} warm-up requests)`,
    `p95: ${d['p(95)'].toFixed(1)} ms (threshold < 500 ms)`,
    `error rate: ${(failed * 100).toFixed(2)} % (threshold < 1 %)`,
    '',
  ].join('\n')
}
