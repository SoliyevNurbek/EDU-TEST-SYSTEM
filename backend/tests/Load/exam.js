// k6 scenario: every seeded student signs in through the SPA cookie flow at
// once, opens the test, autosaves one answer per question with short think
// times and submits. Run with: k6 run -e API=http://localhost:8080 exam.js
// (RAMP_SECONDS spreads the sign-ins; 0 = everyone at the same instant).
import http from 'k6/http'
import { check, fail, sleep } from 'k6'

const data = JSON.parse(open('./seed.json'))
const api = __ENV.API || 'http://localhost:8080'
const spa = __ENV.SPA || 'http://localhost:5173'
const thinkSeconds = Number(__ENV.THINK_SECONDS || 2)
const rampSeconds = Number(__ENV.RAMP_SECONDS || 0)

const p95 = (ms) => [`p(95)<${ms}`]

export const options = {
  scenarios: {
    exam: { executor: 'per-vu-iterations', vus: data.students.length, iterations: 1, maxDuration: '15m' },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    checks: ['rate>0.99'],
    'http_req_duration{name:login}': p95(10000),
    'http_req_duration{name:tests}': p95(5000),
    'http_req_duration{name:start}': p95(5000),
    'http_req_duration{name:autosave}': p95(2000),
    'http_req_duration{name:submit}': p95(5000),
  },
  summaryTrendStats: ['avg', 'med', 'p(95)', 'p(99)', 'max'],
}

function headers(extra = {}) {
  const result = { Accept: 'application/json', Origin: spa, Referer: `${spa}/`, ...extra }
  const xsrf = http.cookieJar().cookiesForURL(api)['XSRF-TOKEN']
  if (xsrf && xsrf.length) result['X-XSRF-TOKEN'] = decodeURIComponent(xsrf[0])

  return result
}

const json = (extra = {}) => headers({ 'Content-Type': 'application/json', ...extra })

export default function () {
  const login = data.students[__VU - 1]
  // Spread sign-ins over the ramp window, as students arriving for an exam do.
  if (rampSeconds > 0) sleep(Math.random() * rampSeconds)

  http.get(`${api}/sanctum/csrf-cookie`, { headers: headers(), tags: { name: 'csrf' } })
  let response = http.post(`${api}/api/v1/auth/login`, JSON.stringify({ login, password: data.password }), { headers: json(), tags: { name: 'login' } })
  if (!check(response, { 'login 200': (r) => r.status === 200 })) fail(`login ${response.status} ${response.body}`)

  response = http.get(`${api}/api/v1/student/tests`, { headers: headers(), tags: { name: 'tests' } })
  check(response, { 'tests 200': (r) => r.status === 200 })

  response = http.post(`${api}/api/v1/student/tests/${data.test_id}/attempts`, null, { headers: headers(), tags: { name: 'start' } })
  if (!check(response, { 'start 201': (r) => r.status === 201 })) fail(`start ${response.status} ${response.body}`)
  const attempt = response.json('data')

  for (const question of attempt.questions) {
    sleep(Math.random() * thinkSeconds)
    response = http.put(
      `${api}/api/v1/student/attempts/${attempt.id}/answers`,
      JSON.stringify({ question_id: question.question_id, selected_option_ids: [question.options[0].id] }),
      { headers: json({ 'Idempotency-Key': `${attempt.id}-${question.question_id}` }), tags: { name: 'autosave' } },
    )
    check(response, { 'autosave 200': (r) => r.status === 200 })
  }

  response = http.post(`${api}/api/v1/student/attempts/${attempt.id}/submit`, null, { headers: headers(), tags: { name: 'submit' } })
  check(response, { 'submit 200': (r) => r.status === 200 })
}
