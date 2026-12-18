<script setup lang="ts">
import type { AskStatus } from '~/types/api'

/**
 * "Ask the data" at a glance: whether it is on, the model, and today's model
 * requests against the daily cap. The key itself lives in Railway only.
 */
const { public: { apiBase } } = useRuntimeConfig()
const status = ref<AskStatus | null>(null)
const error = ref('')

onMounted(async () => {
  try {
    status.value = (await $fetch<{ data: AskStatus }>('/api/ask', { baseURL: apiBase })).data
  }
  catch (e) {
    error.value = apiErrorMessage(e)
  }
})

const stats = computed(() => {
  const s = status.value
  if (!s?.enabled) return []
  const pct = s.daily_limit > 0 ? Math.round((s.used_today / s.daily_limit) * 100) : 0
  return [
    { label: 'Model', value: s.model ?? '—', detail: 'AI_MODEL on Railway' },
    { label: 'Requests today', value: `${formatInt(s.used_today)} / ${formatInt(s.daily_limit)}`, detail: `${pct} % of the daily limit (AI_DAILY_LIMIT)` },
    { label: 'Left today', value: formatInt(s.remaining_today), detail: 'Resets at midnight, Malaysia time' },
  ]
})
</script>

<template>
  <UCard data-testid="ops-ask">
    <template #header>
      <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
          <h2
            id="ops-ask-title"
            class="flex items-center gap-2 font-semibold text-highlighted"
          >
            <UIcon
              name="i-lucide-sparkles"
              class="size-5 shrink-0 text-primary"
              aria-hidden="true"
            />
            Ask the data (AI)
          </h2>
          <p class="text-sm text-muted">
            The public Ask page. Each question uses up to 3 model requests; answers to a repeated question come from the cache.
          </p>
        </div>
        <UBadge
          v-if="status"
          :color="status.enabled ? 'success' : 'neutral'"
          variant="subtle"
          :icon="status.enabled ? 'i-lucide-circle-check' : 'i-lucide-circle-minus'"
          :label="status.enabled ? 'On' : 'Off'"
          class="shrink-0"
          data-testid="ask-status-badge"
        />
      </div>
    </template>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The AI status could not be loaded"
      :description="error"
    />
    <UAlert
      v-else-if="status && !status.enabled"
      color="neutral"
      variant="subtle"
      icon="i-lucide-info"
      title="Not set up on this server"
      description="Set AI_API_KEY in Railway (a Google AI Studio key). AI_MODEL and AI_DAILY_LIMIT are optional."
      data-testid="ask-status-off"
    />
    <dl
      v-else-if="status"
      class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-3"
    >
      <div
        v-for="stat in stats"
        :key="stat.label"
        data-testid="ask-stat"
      >
        <dt class="text-sm text-muted">
          {{ stat.label }}
        </dt>
        <dd class="text-lg font-semibold text-highlighted">
          {{ stat.value }}
        </dd>
        <dd class="text-xs text-muted">
          {{ stat.detail }}
        </dd>
      </div>
    </dl>
  </UCard>
</template>
