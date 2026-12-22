<script setup lang="ts">
import type { ImportRunDetail, StCheck, StCheckInfo } from '~/types/api'

/**
 * The daily check of ST's website (st-check.yml, 7 am Malaysia time). When it
 * found changes, "Review changes" stages that data for review below, like an
 * upload; otherwise "Check ST now" runs the check again.
 */
const props = defineProps<{
  /** A pending import is open, or an upload is running: one review at a time. */
  blocked: boolean
}>()
const emit = defineEmits<{ reviewed: [ImportRunDetail] }>()

const { session, request } = useAdmin()

const info = ref<StCheckInfo | null>(null)
const loadError = ref('')
const reviewing = ref(false)
const starting = ref(false)
// Set while a check started here has not reported back yet.
const waitingSince = ref<number | null>(null)
const actionError = ref('')

const POLL_MS = 15_000
const GIVE_UP_MS = 8 * 60_000

async function load() {
  if (!session.value) return
  try {
    info.value = (await request<{ data: StCheckInfo }>('/api/admin/st-check')).data
    loadError.value = ''
  }
  catch (error) {
    loadError.value = apiErrorMessage(error)
  }
}
watch(() => session.value?.token, async () => {
  await load()
  resume()
}, { immediate: true })

const latest = computed(() => info.value?.latest ?? null)
const reviewable = computed(() => info.value?.reviewable ?? null)
const checking = computed(() => waitingSince.value !== null)

let timer: ReturnType<typeof setTimeout> | undefined
onBeforeUnmount(() => clearTimeout(timer))

// The check runs on GitHub, so leaving the page does not stop it. Remember
// that one was started, so coming back shows "Checking ST…" again instead of
// inviting a second run.
const WAIT_KEY = 'evcs-st-check-waiting'

function remember(wait: { since: number, before: number | null } | null) {
  if (wait) sessionStorage.setItem(WAIT_KEY, JSON.stringify(wait))
  else sessionStorage.removeItem(WAIT_KEY)
}

function stopWaiting() {
  waitingSince.value = null
  remember(null)
}

async function poll(before: number | null) {
  await load()
  if (waitingSince.value === null) return
  if ((latest.value?.id ?? null) !== before || Date.now() - waitingSince.value > GIVE_UP_MS) {
    stopWaiting()
    return
  }
  timer = setTimeout(() => poll(before), POLL_MS)
}

function resume() {
  if (waitingSince.value !== null || !info.value) return
  let wait: { since: number, before: number | null } | null = null
  try {
    wait = JSON.parse(sessionStorage.getItem(WAIT_KEY) ?? 'null')
  }
  catch {
    wait = null
  }
  if (!wait) return
  if ((latest.value?.id ?? null) !== wait.before || Date.now() - wait.since > GIVE_UP_MS) {
    remember(null)
    return
  }
  waitingSince.value = wait.since
  clearTimeout(timer)
  timer = setTimeout(() => poll(wait.before), POLL_MS)
}

async function checkNow() {
  starting.value = true
  actionError.value = ''
  try {
    await request('/api/admin/st-check/run', { method: 'POST' })
    waitingSince.value = Date.now()
    const before = latest.value?.id ?? null
    remember({ since: waitingSince.value, before })
    clearTimeout(timer)
    timer = setTimeout(() => poll(before), POLL_MS)
  }
  catch (error) {
    actionError.value = apiErrorMessage(error)
  }
  finally {
    starting.value = false
  }
}

async function review(check: StCheck) {
  reviewing.value = true
  actionError.value = ''
  try {
    emit('reviewed', (await request<{ data: ImportRunDetail }>(`/api/admin/st-check/${check.id}/review`, { method: 'POST' })).data)
    await load()
  }
  catch (error) {
    actionError.value = apiErrorMessage(error)
  }
  finally {
    reviewing.value = false
  }
}

function counts(check: StCheck): string {
  const l = check.licences
  if (!l) return ''
  const parts = [`${formatInt(l.added)} new`, `${formatInt(l.removed)} removed`, `${formatInt(l.changed)} changed`]
  return `${parts.join(' · ')} licences${check.rows ? `, ${formatInt(check.rows)} rows` : ''}`
}

defineExpose({ load })
</script>

<template>
  <UCard
    as="section"
    aria-labelledby="st-check-heading"
    data-testid="st-check"
  >
    <template #header>
      <h2
        id="st-check-heading"
        class="flex items-center gap-2 font-semibold text-highlighted"
      >
        <UIcon
          name="i-lucide-refresh-cw"
          class="size-5 shrink-0 text-primary"
          aria-hidden="true"
        />
        New data on ST’s website
      </h2>
      <p class="mt-1 text-sm text-muted">
        Every morning at 7 am the dashboard reads the licence register on the Energy Commission’s website and compares it with the live data.
        Nothing changes until you review and confirm it.
      </p>
    </template>

    <UAlert
      v-if="loadError"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The last check could not be loaded"
      :description="loadError"
    />

    <div
      v-else-if="info"
      class="space-y-4"
    >
      <!-- What the latest check found. -->
      <UAlert
        v-if="reviewable"
        color="warning"
        variant="subtle"
        icon="i-lucide-bell-dot"
        title="ST’s website has changes"
        :description="`${counts(reviewable)}. Checked ${formatDateTime(reviewable.checked_at)}.${reviewable.stale ? ' The live data has changed since; the review compares with it as it is now.' : ''}`"
        data-testid="st-check-changed"
      />
      <UAlert
        v-if="latest?.status === 'failed'"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="`The check on ${formatDateTime(latest.checked_at)} failed`"
        :description="`${latest.error ?? 'No reason was given.'} The live data is unchanged; the admin was emailed.`"
        :actions="latest.run_url ? [{ label: 'Open the run on GitHub', to: latest.run_url, target: '_blank', color: 'error', variant: 'link' }] : undefined"
        role="alert"
        data-testid="st-check-failed"
      />
      <p
        v-else-if="latest && !reviewable"
        class="flex items-center gap-2 text-sm text-highlighted"
        data-testid="st-check-same"
      >
        <UIcon
          name="i-lucide-circle-check"
          class="size-5 shrink-0 text-success"
          aria-hidden="true"
        />
        <span>
          {{ latest.imported ? 'ST’s latest data is live.' : 'No changes on ST’s website.' }}
          <span class="text-muted">Checked {{ formatDateTime(latest.checked_at) }}.</span>
        </span>
      </p>
      <p
        v-else-if="!latest"
        class="text-sm text-muted"
      >
        Not checked yet. The first check runs tomorrow at 7 am, or check now.
      </p>

      <div class="flex flex-wrap items-center gap-3">
        <UButton
          v-if="reviewable"
          icon="i-lucide-git-compare"
          :loading="reviewing"
          :disabled="props.blocked || checking"
          data-testid="st-check-review"
          @click="review(reviewable)"
        >
          {{ reviewing ? 'Comparing…' : 'Review changes' }}
        </UButton>
        <UButton
          icon="i-lucide-refresh-cw"
          :color="reviewable ? 'neutral' : 'primary'"
          :variant="reviewable ? 'outline' : 'solid'"
          :loading="starting || checking"
          :disabled="!info.can_run || reviewing"
          data-testid="st-check-run"
          @click="checkNow"
        >
          {{ checking ? 'Checking ST…' : 'Check ST now' }}
        </UButton>
        <p
          v-if="checking"
          class="text-sm text-muted"
          role="status"
        >
          Reading ST’s website and comparing takes about 3 minutes. It keeps running if you leave this page; the result shows here.
        </p>
        <p
          v-else-if="reviewable && props.blocked"
          class="text-xs text-muted"
        >
          Import or discard the one under review first.
        </p>
        <p
          v-else-if="!info.can_run"
          class="text-xs text-muted"
        >
          Checking from here needs GITHUB_ACTIONS_TOKEN in Railway.
        </p>
      </div>

      <UAlert
        v-if="actionError"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        title="That did not work"
        :description="actionError"
        role="alert"
      />
    </div>
  </UCard>
</template>
