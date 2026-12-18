<script setup lang="ts">
import type { EChartsOption } from 'echarts'
import VChart from 'vue-echarts'
import type { ApiResponse, Overview } from '~/types/api'

const props = withDefaults(defineProps<{
  title: string
  description?: string
  /** A Lucide icon before the title, e.g. i-lucide-map. */
  icon?: string
  option: EChartsOption
  height?: number
  /** Change it to redraw the chart from its option, e.g. to undo map zoom and pan. */
  resetKey?: number
  /** Line under the chart in the downloaded PNG; by default the data source and date. */
  imageCaption?: string
}>(), { description: undefined, icon: undefined, height: 320, resetKey: 0, imageCaption: undefined })

// A click on a chart mark (the Map uses it to drill down).
const emit = defineEmits<{ select: [params: { name: string }] }>()

// Every chart has a table view: the values without hovering, for screen
// readers, and for colours that are hard to tell apart.
const view = ref<'chart' | 'table'>('chart')
const style = computed(() => ({ height: `${props.height}px` }))
const headingId = useId()

// Expand: the same chart or table in a near-fullscreen dialog (it scales in and
// out; the expand button grows and the close button turns on hover). The page layout
// stays as it is, so closing it (Esc or the close button) returns to the same place.
const expanded = ref(false)
const expandedStyle = { height: 'calc(100vh - 14rem)' }

// Download as PNG: the chart as drawn, with its title, description and the
// source line, on the card's background (light or dark, as on screen).
const chart = ref<InstanceType<typeof VChart> | null>(null)
const theme = useChartTheme()
// Shares the cached overview request (the footer makes it too) for the data date.
const overview = props.imageCaption ? null : useApi<ApiResponse<Overview>>('overview', '/api/stats/overview')
const caption = computed(() => {
  if (props.imageCaption) return props.imageCaption
  const at = overview?.data.value?.meta.imported_at
  return `Source: Suruhanjaya Tenaga (Energy Commission), EVCS licence register. Data as of ${at ? formatDate(at) : '—'}. Sabah and Sarawak are not included.`
})
const downloading = ref(false)

// The table view downloads as CSV instead: the rows exactly as the table shows them.
const tableBox = ref<HTMLElement | null>(null)
function downloadTable() {
  if (tableBox.value) downloadCsv(tableRows(tableBox.value), chartFileName(props.title, new Date(), 'csv'))
}
function download() {
  if (view.value === 'chart') downloadPng()
  else downloadTable()
}
const downloadLabel = computed(() => view.value === 'chart' ? 'Download as PNG' : 'Download the table as CSV (opens in Excel)')

async function downloadPng() {
  const instance = chart.value
  if (!instance) return
  downloading.value = true
  try {
    const colours = { surface: theme.value.surface, text: theme.value.text, muted: theme.value.muted }
    const url = instance.getDataURL({ type: 'png', pixelRatio: 2, backgroundColor: colours.surface })
    const image = await composeChartImage(url, instance.getWidth(), instance.getHeight(), { title: props.title, description: props.description, caption: caption.value }, colours)
    downloadUrl(image, chartFileName(props.title))
  }
  finally {
    downloading.value = false
  }
}
</script>

<template>
  <UCard
    as="section"
    :aria-labelledby="headingId"
    :ui="{ header: 'flex flex-wrap items-start justify-between gap-x-4 gap-y-3' }"
  >
    <template #header>
      <!-- On a narrow card the buttons go under the title rather than squeeze it. -->
      <div class="min-w-0 flex-1 basis-64">
        <h2
          :id="headingId"
          class="flex items-center gap-2 font-semibold text-highlighted"
        >
          <UIcon
            v-if="icon"
            :name="icon"
            class="size-5 shrink-0 text-primary"
            aria-hidden="true"
          />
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
            :color="view === 'chart' ? 'primary' : 'neutral'"
            :aria-pressed="view === 'chart'"
            @click="view = 'chart'"
          >
            Chart
          </UButton>
          <UButton
            :variant="view === 'table' ? 'solid' : 'outline'"
            :color="view === 'table' ? 'primary' : 'neutral'"
            :aria-pressed="view === 'table'"
            @click="view = 'table'"
          >
            Table
          </UButton>
        </UFieldGroup>
        <UTooltip :text="downloadLabel">
          <UButton
            size="xs"
            color="primary"
            variant="outline"
            icon="i-lucide-download"
            :label="view === 'chart' ? 'PNG' : 'CSV'"
            :aria-label="view === 'chart' ? `Download ${title} as PNG` : `Download ${title} as CSV`"
            :loading="downloading"
            @click="download"
          />
        </UTooltip>
        <UButton
          size="xs"
          color="primary"
          variant="outline"
          icon="i-lucide-maximize-2"
          class="transition-transform duration-200 hover:scale-110 motion-reduce:transition-none motion-reduce:hover:scale-100"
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
      ref="chart"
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
      ref="tableBox"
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
              :color="view === 'chart' ? 'primary' : 'neutral'"
              :aria-pressed="view === 'chart'"
              @click="view = 'chart'"
            >
              Chart
            </UButton>
            <UButton
              :variant="view === 'table' ? 'solid' : 'outline'"
              :color="view === 'table' ? 'primary' : 'neutral'"
              :aria-pressed="view === 'table'"
              @click="view = 'table'"
            >
              Table
            </UButton>
          </UFieldGroup>
          <UTooltip :text="downloadLabel">
            <UButton
              size="xs"
              color="primary"
              variant="outline"
              icon="i-lucide-download"
              :label="view === 'chart' ? 'PNG' : 'CSV'"
              :aria-label="view === 'chart' ? `Download ${title} as PNG` : `Download ${title} as CSV`"
              :loading="downloading"
              @click="download"
            />
          </UTooltip>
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
