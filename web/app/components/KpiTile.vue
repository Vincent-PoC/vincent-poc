<script setup lang="ts">
defineProps<{
  label: string
  value: string
  detail?: string
}>()
</script>

<template>
  <UCard
    :ui="{ root: 'border-t-2 border-primary', body: 'p-4 sm:p-4' }"
    data-testid="kpi"
  >
    <p class="text-sm text-muted">
      {{ label }}
    </p>
    <p class="mt-1 text-2xl font-bold tracking-tight tabular-nums text-highlighted">
      {{ value }}
    </p>
    <p
      v-if="detail"
      class="mt-1 text-xs text-muted"
    >
      {{ detail }}
    </p>
  </UCard>
</template>
