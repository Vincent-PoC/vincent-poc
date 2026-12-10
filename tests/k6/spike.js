// Spike test: a steady 20 users, then 300 within 10 s for 30 s, then back to
// 20 to check that the API recovers.
//
// Thresholds: errors < 1 % for the whole run; p95 < 500 ms once the spike is
// over (recovery); p95 < 2 s during the spike itself, where requests queue for
// a PHP worker rather than fail. Each request is tagged with its phase.
//   k6 run tests/k6/spike.js
// SPIKE_VUS sets the peak (default 300). nightly.yml uses 120, in proportion
// to the 80 VUs of its load test (see load.js).
import { sleep } from 'k6'
import { pageView, setTags, summary } from './lib/pages.js'

const PEAK = Number(__ENV.SPIKE_VUS || 300)
const SPIKE_START_S = 20
const RECOVERY_START_S = 80 // 10 s after the drop back to 20 users

export const options = {
  scenarios: {
    spike: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '20s', target: 20 },
        { duration: '10s', target: PEAK },
        { duration: '30s', target: PEAK },
        { duration: '10s', target: 20 },
        { duration: '40s', target: 20 },
        { duration: '10s', target: 0 },
      ],
      gracefulRampDown: '10s',
    },
  },
  thresholds: {
    'http_req_failed': ['rate<0.01'],
    'checks': ['rate>0.99'],
    'http_req_duration{phase:spike}': ['p(95)<2000'],
    'http_req_duration{phase:recovery}': ['p(95)<500'],
  },
}

export function setup() {
  return { start: Date.now() }
}

export default function (data) {
  const elapsed = (Date.now() - data.start) / 1000
  const phase = elapsed < SPIKE_START_S ? 'before' : elapsed < RECOVERY_START_S ? 'spike' : 'recovery'
  setTags({ phase })
  pageView()
  sleep(1 + Math.random() * 2)
}

export function handleSummary(data) {
  return summary('spike', data, [
    ['during spike (threshold < 2000 ms)', 'http_req_duration{phase:spike}'],
    ['recovery (threshold < 500 ms)', 'http_req_duration{phase:recovery}'],
  ])
}
