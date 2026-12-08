<script setup lang="ts">
import type { AsyncDataRequestStatus } from '#app'

const props = defineProps<{
  status: AsyncDataRequestStatus
  message?: string
}>()

const view = computed(() => {
  switch (props.status) {
    case 'success':
      return { color: 'success' as const, text: `API: ${props.message ?? ''}` }
    case 'error':
      return { color: 'error' as const, text: 'API: unreachable' }
    default:
      return { color: 'neutral' as const, text: 'API: connecting…' }
  }
})
</script>

<template>
  <UBadge
    data-testid="api-status"
    :color="view.color"
    variant="subtle"
    size="lg"
  >
    {{ view.text }}
  </UBadge>
</template>
