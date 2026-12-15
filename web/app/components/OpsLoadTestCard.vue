<script setup lang="ts">
import type { OpsLoadTest, OpsLoadTestRun } from '~/types/api'

/**
 * Starts the nightly workflow on GitHub Actions with other load-test VUs, and
 * shows its latest runs. The results reach the tiles above like any nightly's.
 */
const { session, request } = useAdmin()

const info = ref<OpsLoadTest | null>(null)
const error = ref('')
const loadVus = ref(80)
const spikeVus = ref(120)
const starting = ref(false)
const started = ref('')
const startError = ref('')

async function load() {
  if (!session.value) return
  error.value = ''
  try {
    info.value = (await request<{ data: OpsLoadTest }>('/api/admin/ops/load-test')).data
  }
  catch (e) {
    error.value = apiErrorMessage(e)
  }
}
watch(() => session.value?.token, async () => {
  await load()
  if (info.value) {
    loadVus.value = info.value.defaults.load_vus
    spikeVus.value = info.value.defaults.spike_vus
  }
}, { immediate: true })

const running = computed(() => info.value?.runs.some(run => run.status !== 'completed') ?? false)
const inRange = (vus: number) => !!info.value && Number.isInteger(vus) && vus >= info.value.min_vus && vus <= info.value.max_vus
const ready = computed(() => !!info.value?.configured && !running.value && inRange(loadVus.value) && inRange(spikeVus.value))

async function start() {
  if (!ready.value) return
  starting.value = true
  started.value = ''
  startError.value = ''
  try {
    await request('/api/admin/ops/load-test', { method: 'POST', body: { load_vus: loadVus.value, spike_vus: spikeVus.value } })
    started.value = `Started with ${loadVus.value} / ${spikeVus.value} VUs. It takes about 16 minutes; the results then show above (refresh the page).`
    // GitHub lists the new run a few seconds after it is requested.
    setTimeout(load, 5000)
  }
  catch (e) {
    startError.value = apiErrorMessage(e)
  }
  finally {
    starting.value = false
  }
}

function runLabel(run: OpsLoadTestRun): { label: string, color: 'success' | 'error' | 'warning' | 'neutral' } {
  if (run.status !== 'completed') return { label: 'Running', color: 'warning' }
  if (run.conclusion === 'success') return { label: 'Passed', color: 'success' }
  if (run.conclusion === 'failure') return { label: 'Failed', color: 'error' }
  return { label: run.conclusion ?? run.status, color: 'neutral' }
}
</script>

<template>
  <UCard data-testid="ops-load-test">
    <template #header>
      <h2 class="font-semibold text-highlighted">
        Run a load test
      </h2>
      <p class="text-sm text-muted">
        Starts the nightly workflow now on GitHub Actions with the VUs below: k6 load and spike against the production
        image with 2,600 synthetic rows, plus the scans and health checks. About 16 minutes of Actions time per run.
      </p>
    </template>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The load test settings could not be loaded"
      :description="error"
    />
    <UAlert
      v-else-if="info && !info.configured"
      color="neutral"
      variant="subtle"
      icon="i-lucide-info"
      title="Not set up on this server"
      description="Set GITHUB_ACTIONS_TOKEN in Railway: a fine-grained GitHub token for this repository with Actions read and write."
      data-testid="load-test-off"
    />
    <div
      v-else-if="info"
      class="space-y-4"
    >
      <form
        class="flex flex-wrap items-end gap-3"
        @submit.prevent="start"
      >
        <UFormField
          label="Load test VUs"
          :help="`${info.min_vus}–${info.max_vus}, nightly ${info.defaults.load_vus}`"
        >
          <UInput
            v-model.number="loadVus"
            type="number"
            :min="info.min_vus"
            :max="info.max_vus"
            class="w-32"
          />
        </UFormField>
        <UFormField
          label="Spike peak VUs"
          :help="`${info.min_vus}–${info.max_vus}, nightly ${info.defaults.spike_vus}`"
        >
          <UInput
            v-model.number="spikeVus"
            type="number"
            :min="info.min_vus"
            :max="info.max_vus"
            class="w-32"
          />
        </UFormField>
        <UButton
          type="submit"
          icon="i-lucide-gauge"
          :loading="starting"
          :disabled="!ready"
          data-testid="start-load-test"
        >
          Run load test
        </UButton>
      </form>
      <p class="text-xs text-muted">
        The private repository's runner tops out at about 143 requests a second, so runs above about 120 VUs may miss
        the p95 &lt; 500 ms target there; that is the runner, not the API.
        <template v-if="running">
          A nightly run is in progress: start another when it has finished.
        </template>
      </p>
      <UAlert
        v-if="started"
        color="success"
        variant="subtle"
        icon="i-lucide-circle-check"
        :title="started"
        role="status"
      />
      <UAlert
        v-if="startError"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        title="The load test was not started"
        :description="startError"
        role="alert"
      />
      <UAlert
        v-if="info.error"
        color="warning"
        variant="subtle"
        icon="i-lucide-triangle-alert"
        :title="info.error"
      />
      <div v-if="info.runs.length">
        <h3 class="mb-1 text-sm font-semibold text-highlighted">
          Latest nightly runs
        </h3>
        <ul class="divide-y divide-default text-sm">
          <li
            v-for="run in info.runs"
            :key="run.id"
            class="flex flex-wrap items-center justify-between gap-2 py-1.5"
          >
            <span class="min-w-0">
              <ULink
                :to="run.url"
                target="_blank"
                class="text-highlighted underline"
              >{{ run.title }}</ULink>
              <span class="text-muted"> · {{ formatDateTime(run.created_at) }} · {{ run.event === 'schedule' ? 'scheduled' : 'started by hand' }}</span>
            </span>
            <UBadge
              :color="runLabel(run).color"
              variant="subtle"
            >
              {{ runLabel(run).label }}
            </UBadge>
          </li>
        </ul>
      </div>
    </div>
  </UCard>
</template>
