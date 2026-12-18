<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { OpsData, OpsK6, OpsStatus, OpsSuite, OpsTrendPoint } from '~/types/api'

useHead({ title: 'Ops · EVCS Licensees', meta: [{ name: 'robots', content: 'noindex' }] })

const { session, pages, knowsAccess, request } = useAdmin()
const theme = useChartTheme()

// For admins the main admin gave Ops: anyone else goes to the admin start page.
watch([() => session.value, pages, knowsAccess], ([s, p, known]) => {
  if (!s || (known && !p.includes('ops'))) navigateTo('/admin')
}, { immediate: true })

const data = ref<OpsData | null>(null)
const loading = ref(false)
const error = ref('')

async function load() {
  if (!session.value) return
  loading.value = true
  error.value = ''
  try {
    data.value = (await request<{ data: OpsData }>('/api/admin/ops')).data
  }
  catch (e) {
    error.value = apiErrorMessage(e)
  }
  finally {
    loading.value = false
  }
}
watch(() => session.value?.token, load, { immediate: true })

const digestCard = ref<{ load: () => Promise<void> } | null>(null)
function refresh() {
  load()
  digestCard.value?.load()
}

const main = computed(() => data.value?.main?.summary)
const nightly = computed(() => data.value?.nightly?.summary)
const trend = computed(() => data.value?.trend ?? [])
const empty = computed(() => data.value && !data.value.main && !data.value.nightly)

// ---- Status tiles ----
const tests = computed(() => main.value?.tests)
const suites = computed(() => [tests.value?.pest, tests.value?.vitest, tests.value?.playwright])
const testTotal = computed(() => suites.value.reduce((sum, s) => sum + (s?.tests ?? 0), 0))
const testFailed = computed(() => suites.value.reduce((sum, s) => sum + (s?.failed ?? 0), 0))
const checks = computed(() => ({ ...main.value?.checks, ...nightly.value?.checks }))
const scans = computed(() => [checks.value.trivy_pr, checks.value.gitleaks_pr, checks.value.trivy, checks.value.composer_audit, checks.value.gitleaks])

const scanList = computed(() => [
  { name: 'Trivy (PR)', status: checks.value.trivy_pr },
  { name: 'Gitleaks (PR)', status: checks.value.gitleaks_pr },
  { name: 'Trivy (nightly)', status: checks.value.trivy },
  { name: 'composer audit', status: checks.value.composer_audit },
  { name: 'Gitleaks (nightly)', status: checks.value.gitleaks },
])
const mainAt = computed(() => (data.value?.main ? `Merge run ${formatDateTime(data.value.main.run_at)}` : ''))
const nightlyAt = computed(() => (data.value?.nightly ? `Nightly ${formatDateTime(data.value.nightly.run_at)}` : ''))
const lines = (...parts: string[]) => parts.filter(Boolean).join('\n')

const tiles = computed(() => [
  {
    label: 'Tests',
    hint: [`Pest: ${suiteHint(tests.value?.pest)}`, `Vitest: ${suiteHint(tests.value?.vitest)}`, `Playwright: ${suiteHint(tests.value?.playwright)}`, mainAt.value].filter(Boolean).join('\n'),
    status: overall(suites.value.map(suiteStatus)),
    value: testTotal.value ? formatInt(testTotal.value) : '—',
    detail: testTotal.value ? `${formatInt(testFailed.value)} failed · Pest, Vitest, Playwright` : 'No test results yet',
  },
  {
    label: 'API coverage',
    status: (tests.value?.coverage_pct == null ? 'skip' : tests.value.coverage_pct >= 75 ? 'pass' : 'fail') as OpsStatus,
    value: tests.value?.coverage_pct == null ? '—' : `${tests.value.coverage_pct.toFixed(1)} %`,
    detail: 'Statements; the target is 75 %',
    hint: tests.value?.coverage_pct == null ? 'No coverage in the last report' : lines(`${tests.value.coverage_pct.toFixed(1)} % of API statements covered by Pest (target ≥ 75 %)`, mainAt.value),
  },
  {
    label: 'Load p95 (nightly)',
    status: k6Status(nightly.value?.k6?.load),
    value: formatMs(nightly.value?.k6?.load?.p95_ms),
    detail: nightly.value?.k6?.load ? `${formatInt(nightly.value.k6.load.max_vus ?? 0)} VUs · errors ${formatRate(nightly.value.k6.load.error_rate)}` : 'No load test yet',
    hint: lines(k6Hint(nightly.value?.k6?.load), nightlyAt.value),
  },
  {
    label: 'Security scans',
    status: overall(scans.value),
    value: `${scans.value.filter(s => s === 'pass').length} / ${scans.value.length}`,
    detail: 'Trivy, composer audit, Gitleaks (PR and nightly)',
    hint: checksHint(scanList.value).replaceAll(' · ', '\n'),
  },
  {
    label: 'Health',
    status: overall([checks.value.staging_health, checks.value.production_health]),
    value: [checks.value.staging_health, checks.value.production_health].filter(s => s === 'pass').length + ' / 2',
    detail: 'Up at the last nightly: staging, production',
    hint: lines(checksHint([{ name: 'Staging /health', status: checks.value.staging_health }, { name: 'Production /health', status: checks.value.production_health }]).replaceAll(' · ', '\n'), nightlyAt.value),
  },
])

// ---- Tables ----
interface SuiteRow { name: string, suite: OpsSuite | null | undefined }
const suiteRows = computed<SuiteRow[]>(() => [
  { name: 'API: Pest (unit + feature)', suite: tests.value?.pest },
  { name: 'Web: Vitest (unit)', suite: tests.value?.vitest },
  { name: 'E2E: Playwright', suite: tests.value?.playwright },
])
const suiteColumns: TableColumn<SuiteRow>[] = [
  { accessorKey: 'name', header: 'Suite' },
  { id: 'status', header: 'Result' },
  { id: 'tests', header: 'Tests', cell: ({ row }) => (row.original.suite ? formatInt(row.original.suite.tests) : '—') },
  { id: 'failed', header: 'Failed', cell: ({ row }) => (row.original.suite ? formatInt(row.original.suite.failed) : '—') },
  { id: 'skipped', header: 'Skipped', cell: ({ row }) => (row.original.suite?.skipped == null ? '—' : formatInt(row.original.suite.skipped)) },
]

interface K6Row { name: string, target: string, result: OpsK6 | null | undefined }
const k6Rows = computed<K6Row[]>(() => [
  { name: 'Smoke', target: 'Compose stack in CI (each merge)', result: main.value?.k6?.smoke },
  { name: 'Load', target: 'Production image on the runner (nightly)', result: nightly.value?.k6?.load },
  { name: 'Spike', target: 'Production image on the runner (nightly)', result: nightly.value?.k6?.spike },
  { name: 'Staging smoke', target: 'Railway staging (nightly)', result: nightly.value?.k6?.staging_smoke },
])
const k6Columns: TableColumn<K6Row>[] = [
  { accessorKey: 'name', header: 'Test' },
  { id: 'status', header: 'Result' },
  { id: 'vus', header: 'VUs', cell: ({ row }) => (row.original.result?.max_vus == null ? '—' : formatInt(row.original.result.max_vus)) },
  { id: 'p95', header: 'p95', cell: ({ row }) => formatMs(row.original.result?.p95_ms) },
  { id: 'errors', header: 'Errors', cell: ({ row }) => formatRate(row.original.result?.error_rate) },
  { id: 'requests', header: 'Requests', cell: ({ row }) => (row.original.result?.requests == null ? '—' : formatInt(row.original.result.requests)) },
  { accessorKey: 'target', header: 'Where' },
]
const spike = computed(() => nightly.value?.k6?.spike)

interface CheckRow { name: string, what: string, status: OpsStatus | null | undefined }
const checkRows = computed<CheckRow[]>(() => [
  { name: 'Trivy (PR)', what: 'API image: fixable HIGH / CRITICAL CVEs', status: checks.value.trivy_pr },
  { name: 'Gitleaks (PR)', what: 'Secrets in the PR commits', status: checks.value.gitleaks_pr },
  { name: 'Trivy (nightly)', what: 'API image of main, with that night’s CVE database', status: checks.value.trivy },
  { name: 'composer audit (nightly)', what: 'PHP dependencies against known advisories', status: checks.value.composer_audit },
  { name: 'Gitleaks (nightly)', what: `Secrets anywhere in the git history${nightly.value?.gitleaks_findings == null ? '' : ` · ${nightly.value.gitleaks_findings} findings`}`, status: checks.value.gitleaks },
  { name: 'Staging /health', what: 'Database and disk on Railway staging (nightly)', status: checks.value.staging_health },
  { name: 'Production /health', what: 'Database and disk on Railway production (nightly)', status: checks.value.production_health },
])
const checkColumns: TableColumn<CheckRow>[] = [
  { accessorKey: 'name', header: 'Check' },
  { id: 'status', header: 'Result' },
  { accessorKey: 'what', header: 'What it checks' },
]

const trendOption = computed(() => opsTrendChart(trend.value, theme.value))
const trendColumns: TableColumn<OpsTrendPoint>[] = [
  { accessorKey: 'run_at', header: 'Night', cell: ({ row }) => formatDateTime(row.original.run_at) },
  { accessorKey: 'commit', header: 'Commit', cell: ({ row }) => row.original.commit.slice(0, 7) },
  { accessorKey: 'load_p95_ms', header: 'Load p95', cell: ({ row }) => formatMs(row.original.load_p95_ms) },
  { accessorKey: 'load_error_rate', header: 'Load errors', cell: ({ row }) => formatRate(row.original.load_error_rate) },
  { accessorKey: 'spike_p95_ms', header: 'Spike p95', cell: ({ row }) => formatMs(row.original.spike_p95_ms) },
  { accessorKey: 'spike_error_rate', header: 'Spike errors', cell: ({ row }) => formatRate(row.original.spike_error_rate) },
]
const trendRowsNewestFirst = computed(() => [...trend.value].reverse())
</script>

<template>
  <UContainer
    v-if="session"
    class="py-6 space-y-5"
  >
    <PageHeader
      title="Operations"
      description="Tests, performance, security scans and health, as CI last reported them, and the daily and weekly report. Admin only."
    >
      <template #actions>
        <UButton
          icon="i-lucide-refresh-cw"
          color="neutral"
          variant="outline"
          :loading="loading"
          @click="refresh"
        >
          Refresh
        </UButton>
      </template>
    </PageHeader>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The CI reports could not be loaded"
      :description="error"
    />

    <UAlert
      v-else-if="empty"
      color="neutral"
      variant="subtle"
      icon="i-lucide-inbox"
      title="No CI reports yet"
      description="CI reports here after each merge to main and each nightly run, once OPS_INGEST_TOKEN is set in GitHub and Railway."
    />

    <template v-if="data && !empty">
      <div
        class="space-y-1 text-sm text-muted"
        data-testid="ops-runs"
      >
        <p v-if="data.main">
          Last merge to main: {{ formatDateTime(data.main.run_at) }} · commit
          <code>{{ data.main.commit.slice(0, 7) }}</code> ·
          <ULink
            :to="data.main.run_url"
            target="_blank"
            class="underline"
          >run #{{ data.main.run_id }}</ULink>
        </p>
        <p v-if="data.nightly">
          Last nightly: {{ formatDateTime(data.nightly.run_at) }} · commit
          <code>{{ data.nightly.commit.slice(0, 7) }}</code> ·
          <ULink
            :to="data.nightly.run_url"
            target="_blank"
            class="underline"
          >run #{{ data.nightly.run_id }}</ULink>
        </p>
      </div>

      <section
        aria-label="Status"
        class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5"
      >
        <UCard
          v-for="tile in tiles"
          :key="tile.label"
          :ui="{ root: 'border-t-2 border-primary', body: 'p-4 sm:p-4' }"
          data-testid="ops-tile"
        >
          <div class="flex items-center justify-between gap-2">
            <p class="text-sm text-muted">
              {{ tile.label }}
            </p>
            <OpsStatusBadge
              :status="tile.status"
              :hint="tile.hint"
            />
          </div>
          <p class="mt-1 text-2xl font-bold tracking-tight tabular-nums text-highlighted">
            {{ tile.value }}
          </p>
          <p class="mt-1 text-xs text-muted">
            {{ tile.detail }}
          </p>
        </UCard>
      </section>

      <ChartCard
        title="Nightly k6 p95"
        icon="i-lucide-activity"
        description="95th percentile response time of the nightly load and spike tests, with the 500 ms target"
        :image-caption="`EVCS Licensees CloudOps, nightly k6 results as CI reported them. Downloaded ${formatDate(new Date().toISOString())}.`"
        :option="trendOption"
      >
        <template #table>
          <UTable
            :data="trendRowsNewestFirst"
            :columns="trendColumns"
          />
        </template>
        <template #footer>
          The nightly runs on a 2-vCPU GitHub runner at 80 / 120 VUs; the 200-VU target was measured locally (p95 37 ms).
        </template>
      </ChartCard>

      <UCard>
        <template #header>
          <h2
            id="ops-tests"
            class="flex items-center gap-2 font-semibold text-highlighted"
          >
            <UIcon
              name="i-lucide-flask-conical"
              class="size-5 shrink-0 text-primary"
              aria-hidden="true"
            />
            Tests
          </h2>
          <p class="text-sm text-muted">
            From the pull request merged into the last commit of main. Full Playwright reports are kept as GitHub Actions artifacts.
          </p>
        </template>
        <UTable
          :data="suiteRows"
          :columns="suiteColumns"
          aria-labelledby="ops-tests"
        >
          <template #status-cell="{ row }">
            <OpsStatusBadge
              :status="suiteStatus(row.original.suite)"
              :hint="suiteHint(row.original.suite)"
            />
          </template>
        </UTable>
      </UCard>

      <UCard>
        <template #header>
          <h2
            id="ops-k6"
            class="flex items-center gap-2 font-semibold text-highlighted"
          >
            <UIcon
              name="i-lucide-gauge"
              class="size-5 shrink-0 text-primary"
              aria-hidden="true"
            />
            Performance (k6)
          </h2>
          <p class="text-sm text-muted">
            Passed means every threshold held: p95 under 500 ms and under 1 % errors; the spike allows 2 s while it lasts.
            <template v-if="spike?.spike_p95_ms != null">
              Last spike: {{ formatMs(spike.spike_p95_ms) }} during, {{ formatMs(spike.recovery_p95_ms) }} after.
            </template>
          </p>
        </template>
        <UTable
          :data="k6Rows"
          :columns="k6Columns"
          aria-labelledby="ops-k6"
        >
          <template #status-cell="{ row }">
            <OpsStatusBadge
              :status="k6Status(row.original.result)"
              :hint="k6Hint(row.original.result)"
            />
          </template>
        </UTable>
      </UCard>

      <UCard>
        <template #header>
          <h2
            id="ops-checks"
            class="flex items-center gap-2 font-semibold text-highlighted"
          >
            <UIcon
              name="i-lucide-shield-check"
              class="size-5 shrink-0 text-primary"
              aria-hidden="true"
            />
            Security scans and health
          </h2>
          <p class="text-sm text-muted">
            Dependabot alerts and Sentry errors are on GitHub and Sentry.
          </p>
        </template>
        <UTable
          :data="checkRows"
          :columns="checkColumns"
          aria-labelledby="ops-checks"
        >
          <template #status-cell="{ row }">
            <OpsStatusBadge
              :status="row.original.status ?? 'skip'"
              :hint="row.original.what"
            />
          </template>
        </UTable>
      </UCard>
    </template>

    <OpsDigestCard ref="digestCard" />

    <OpsLoadTestCard />

    <OpsAskCard />
  </UContainer>
</template>
