// Load test: ramps to 200 virtual users and holds for 2 minutes. Each user
// views a dashboard page (the API calls it makes, in parallel as a browser
// does) and pauses 1-3 s. Thresholds: p95 < 500 ms for all requests, for the
// stats endpoints and for the Explorer list; errors < 1 %.
//
// Run against the production image with full-size data (see docker-compose.load.yml):
//   k6 run tests/k6/load.js
// LOAD_VUS sets the peak (default 200). nightly.yml uses 80: the 2-vCPU runner
// of a private repo tops out at about 143 req/s with k6 on the same machine.
// See docs/implementation.md (future work).
import { sleep } from 'k6'
import { pageView, summary, THRESHOLDS } from './lib/pages.js'

const PEAK = Number(__ENV.LOAD_VUS || 200)

export const options = {
  scenarios: {
    load: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '30s', target: Math.ceil(PEAK / 4) },
        { duration: '30s', target: PEAK },
        { duration: '2m', target: PEAK },
        { duration: '30s', target: 0 },
      ],
      gracefulRampDown: '10s',
    },
  },
  thresholds: THRESHOLDS,
}

export default function () {
  pageView()
  sleep(1 + Math.random() * 2)
}

export function handleSummary(data) {
  return summary('load', data)
}
