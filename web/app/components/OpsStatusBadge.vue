<script setup lang="ts">
import type { OpsStatus } from '~/types/api'

const props = defineProps<{ status: OpsStatus }>()
const ui = computed(() => STATUS_UI[props.status])
</script>

<template>
  <UBadge
    :color="ui.color"
    variant="subtle"
    :icon="ui.icon"
    :label="ui.label"
    data-testid="ops-status"
  />
</template>
