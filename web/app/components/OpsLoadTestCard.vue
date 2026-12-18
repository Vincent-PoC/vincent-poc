<script setup lang="ts">
import type { OpsLoadTest } from '~/types/api'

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
</script>

<template>
  <UCard data-testid="ops-load-test">
    <template #header>
      <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
          <h2
            id="ops-load-test-title"
            class="flex items-center gap-2 font-semibold text-highlighted"
          >
            <UIcon
              name="i-lucide-activity"
              class="size-5 shrink-0 text-primary"
              aria-hidden="true"
            />
            Run a load test
          </h2>
          <p class="text-sm text-muted">
            Starts the nightly workflow now on GitHub Actions with the VUs below: k6 load and spike against the production
            image with 2,600 synthetic rows, plus the scans and health checks. About 16 minutes of Actions time per run.
          </p>
        </div>
        <div
          v-if="running"
          class="shrink-0"
        >
          <OpsStatusBadge
            status="running"
            hint="A nightly run is in progress: start another when it has finished."
          />
        </div>
      </div>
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
          :description="`${info.min_vus}–${info.max_vus}, nightly ${info.defaults.load_vus}`"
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
          :description="`${info.min_vus}–${info.max_vus}, nightly ${info.defaults.spike_vus}`"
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
          color="neutral"
          variant="outline"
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
      <div
        v-if="info.runs.length"
        class="overflow-x-auto"
      >
        <table
          class="w-full text-sm"
          aria-labelledby="ops-load-test-title"
        >
          <caption class="mb-1 text-start text-sm font-semibold text-highlighted">
            Latest nightly runs
          </caption>
          <thead>
            <tr class="border-b border-default text-start text-muted">
              <th class="py-2 pe-4 text-start font-medium">
                Run
              </th>
              <th class="py-2 pe-4 text-start font-medium">
                Started
              </th>
              <th class="py-2 pe-4 text-start font-medium">
                By
              </th>
              <th class="py-2 text-start font-medium">
                Result
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="run in info.runs"
              :key="run.id"
              class="border-b border-default last:border-0"
              data-testid="load-test-run"
            >
              <td class="py-2 pe-4">
                <ULink
                  :to="run.url"
                  target="_blank"
                  class="text-highlighted underline"
                >{{ run.title }}</ULink>
              </td>
              <td class="py-2 pe-4 whitespace-nowrap text-muted">
                {{ formatDateTime(run.created_at) }}
              </td>
              <td class="py-2 pe-4 whitespace-nowrap text-muted">
                {{ run.event === 'schedule' ? 'Schedule' : 'Ops page' }}
              </td>
              <td class="py-2">
                <OpsStatusBadge :status="runStatus(run)" />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </UCard>
</template>
