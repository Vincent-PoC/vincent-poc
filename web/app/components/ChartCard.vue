<script setup lang="ts">
import type { EChartsOption } from 'echarts'
import VChart from 'vue-echarts'

const props = withDefaults(defineProps<{
  title: string
  description?: string
  option: EChartsOption
  height?: number
}>(), { description: undefined, height: 320 })

// Every chart has a table view: the values without hovering, for screen
// readers, and for colours that are hard to tell apart.
const view = ref<'chart' | 'table'>('chart')
const style = computed(() => ({ height: `${props.height}px` }))
const headingId = useId()
</script>

<template>
  <UCard
    as="section"
    :aria-labelledby="headingId"
    :ui="{ header: 'flex items-start justify-between gap-4' }"
  >
    <template #header>
      <div>
        <h2
          :id="headingId"
          class="font-semibold text-highlighted"
        >
          {{ title }}
        </h2>
        <p
          v-if="description"
          class="mt-1 text-sm text-muted"
        >
          {{ description }}
        </p>
      </div>
      <UFieldGroup size="xs">
        <UButton
          :variant="view === 'chart' ? 'solid' : 'outline'"
          color="neutral"
          :aria-pressed="view === 'chart'"
          @click="view = 'chart'"
        >
          Chart
        </UButton>
        <UButton
          :variant="view === 'table' ? 'solid' : 'outline'"
          color="neutral"
          :aria-pressed="view === 'table'"
          @click="view = 'table'"
        >
          Table
        </UButton>
      </UFieldGroup>
    </template>

    <VChart
      v-if="view === 'chart'"
      :option="option"
      :style="style"
      :aria-label="title"
      role="img"
      autoresize
    />
    <div
      v-else
      class="overflow-auto"
      :style="{ maxHeight: `${height}px` }"
    >
      <slot name="table" />
    </div>

    <template
      v-if="$slots.footer"
      #footer
    >
      <div class="text-sm text-muted">
        <slot name="footer" />
      </div>
    </template>
  </UCard>
</template>
