<script setup lang="ts">
import type { EChartsOption } from 'echarts'
import VChart from 'vue-echarts'

const props = withDefaults(defineProps<{
  title: string
  description?: string
  option: EChartsOption
  height?: number
  /** Change it to redraw the chart from its option, e.g. to undo map zoom and pan. */
  resetKey?: number
}>(), { description: undefined, height: 320, resetKey: 0 })

// A click on a chart mark (the Map uses it to drill down).
const emit = defineEmits<{ select: [params: { name: string }] }>()

// Every chart has a table view: the values without hovering, for screen
// readers, and for colours that are hard to tell apart.
const view = ref<'chart' | 'table'>('chart')
const style = computed(() => ({ height: `${props.height}px` }))
const headingId = useId()

// Expand: the same chart or table in a near-fullscreen dialog. The page layout
// stays as it is, so closing it (Esc or the close button) returns to the same place.
const expanded = ref(false)
const expandedStyle = { height: 'calc(100vh - 14rem)' }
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
      <div class="flex shrink-0 items-center gap-2">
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
        <UButton
          size="xs"
          color="neutral"
          variant="ghost"
          icon="i-lucide-maximize-2"
          :aria-label="`Expand ${title}`"
          @click="expanded = true"
        />
      </div>
    </template>

    <div
      v-if="$slots.toolbar"
      class="mb-4"
    >
      <slot name="toolbar" />
    </div>

    <VChart
      v-if="view === 'chart'"
      :key="resetKey"
      :option="option"
      :style="style"
      :aria-label="title"
      role="img"
      autoresize
      @click="(params: { name: string }) => emit('select', params)"
    />
    <div
      v-else
      class="overflow-auto"
      :style="{ maxHeight: `${height}px` }"
    >
      <slot name="table" />
    </div>

    <UModal
      v-model:open="expanded"
      :title="title"
      :description="description"
      fullscreen
    >
      <template #body>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
          <slot name="toolbar" />
          <UFieldGroup
            size="xs"
            class="ms-auto"
          >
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
        </div>
        <VChart
          v-if="view === 'chart'"
          :key="resetKey"
          :option="option"
          :style="expandedStyle"
          :aria-label="title"
          role="img"
          autoresize
          @click="(params: { name: string }) => emit('select', params)"
        />
        <div
          v-else
          class="overflow-auto"
          :style="{ maxHeight: expandedStyle.height }"
        >
          <slot name="table" />
        </div>
      </template>
    </UModal>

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
