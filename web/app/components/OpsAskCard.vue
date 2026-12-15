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
</script>

<template>
  <UCard data-testid="ops-ask">
    <template #header>
      <h2 class="font-semibold text-highlighted">
        Ask the data (AI)
      </h2>
      <p class="text-sm text-muted">
        The public Ask page. Each question uses up to 3 model requests; answers to a repeated question come from the cache.
      </p>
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
      class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4"
    >
      <div>
        <dt class="text-muted">
          Model
        </dt>
        <dd class="text-highlighted">
          {{ status.model }}
        </dd>
      </div>
      <div>
        <dt class="text-muted">
          Requests today
        </dt>
        <dd class="text-highlighted tabular-nums">
          {{ formatInt(status.used_today) }} / {{ formatInt(status.daily_limit) }}
        </dd>
      </div>
      <div>
        <dt class="text-muted">
          Left today
        </dt>
        <dd class="text-highlighted tabular-nums">
          {{ formatInt(status.remaining_today) }}
        </dd>
      </div>
    </dl>
  </UCard>
</template>
