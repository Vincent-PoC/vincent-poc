<script setup lang="ts">
import type { OpsStatus } from '~/types/api'

// `hint` says why: the numbers behind Passed / Failed, on hover and on keyboard focus.
const props = defineProps<{ status: OpsStatus, hint?: string }>()
const ui = computed(() => STATUS_UI[props.status])
</script>

<template>
  <UTooltip
    v-if="hint"
    :text="hint"
    :content="{ side: 'top' }"
    :ui="{ content: 'h-auto max-w-sm whitespace-normal', text: 'whitespace-pre-line' }"
  >
    <UBadge
      :color="ui.color"
      variant="subtle"
      :icon="ui.icon"
      :label="ui.label"
      :aria-label="`${ui.label}: ${hint}`"
      tabindex="0"
      class="cursor-help focus-visible:outline-2 focus-visible:outline-primary"
      data-testid="ops-status"
    />
  </UTooltip>
  <UBadge
    v-else
    :color="ui.color"
    variant="subtle"
    :icon="ui.icon"
    :label="ui.label"
    data-testid="ops-status"
  />
</template>
