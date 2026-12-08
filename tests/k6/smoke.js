// Smoke test: a few virtual users for 30 s against the public API.
// Usage: k6 run tests/k6/smoke.js
//        k6 run -e API_BASE_URL=https://staging.example.com tests/k6/smoke.js
import http from 'k6/http'
import { check, sleep } from 'k6'

const BASE_URL = __ENV.API_BASE_URL || 'http://localhost:8080'

export const options = {
  vus: 2,
  duration: '30s',
  thresholds: {
    http_req_duration: ['p(95)<500'],
    http_req_failed: ['rate<0.01'],
    checks: ['rate==1.0'],
  },
}

export default function () {
  const res = http.get(`${BASE_URL}/api/ping`)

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
  const d = data.metrics.http_req_duration.values
  const failed = data.metrics.http_req_failed.values.rate
  return [
    `requests: ${data.metrics.http_reqs.values.count}`,
    `p95: ${d['p(95)'].toFixed(1)} ms (threshold < 500 ms)`,
    `error rate: ${(failed * 100).toFixed(2)} % (threshold < 1 %)`,
    '',
  ].join('\n')
}
