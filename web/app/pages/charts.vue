<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { ApiResponse, Breakdown, SiteFilterOptions } from '~/types/api'
import type { BuilderRow, BuilderState } from '~/utils/builder'
import { DEFAULT_STATE, SHARE_MAX_PARTS } from '~/utils/builder'

useHead({ title: 'Charts · EVCS Licensees' })

const route = useRoute()
const router = useRouter()
const theme = useChartTheme()

// The URL holds the choices, so any chart can be shared as a link.
const state = computed(() => readBuilder(route.query))

function update(change: Partial<BuilderState>) {
  const next = { ...state.value, ...change }
  // Power bands come from the parsed spec: only unit measures make sense.
  if (next.by === 'band' && !MEASURES.find(m => m.value === next.measure)!.byBand) next.measure = 'units'
  // A chart type that cannot suit the new grouping goes back to the default.
  if (next.chart && kindUnavailable(next.chart, next.by, next.measure, null)) next.chart = ''
  router.replace({ query: builderToQuery(next) })
}

const options = useApi<ApiResponse<SiteFilterOptions>>('site-filters', '/api/sites/filters')
const breakdown = useApi<ApiResponse<Breakdown>>(
  () => `breakdown:${JSON.stringify(builderApiQuery(state.value))}`,
  '/api/stats/breakdown',
  () => builderApiQuery(state.value),
)

const data = computed(() => breakdown.data.value?.data)
const hasData = computed(() => breakdown.data.value?.meta.import_id != null)
const rows = computed(() => builderRows(data.value))
// The chosen chart type, if it suits these rows; otherwise the default.
const kind = computed(() => effectiveKind(state.value, data.value ? rows.value.length : null))
const option = computed(() => builderChart(data.value, theme.value, kind.value))
const height = computed(() => builderHeight(data.value, kind.value))
const kindItems = computed(() => CHART_KINDS.map((k) => {
  const why = kindUnavailable(k.value, state.value.by, state.value.measure, data.value ? rows.value.length : null)
  return { label: k.label, value: k.value, disabled: why !== null, description: why ?? undefined }
}))
const kindNote = computed(() => (state.value.chart && state.value.chart !== kind.value
  ? `${CHART_KINDS.find(k => k.value === state.value.chart)!.label} does not suit these options (${kindUnavailable(state.value.chart, state.value.by, state.value.measure, rows.value.length)?.toLowerCase()}), so the chart shows ${CHART_KINDS.find(k => k.value === kind.value)!.label.toLowerCase()}.`
  : ''))

const dimensionItems = DIMENSIONS.map(d => ({ label: d.label, value: d.value }))
const measureItems = computed(() => MEASURES.map(m => ({ label: m.label, value: m.value, disabled: state.value.by === 'band' && !m.byBand })))
const stateItems = computed(() => (options.data.value?.data.states ?? []).map(s => ({ label: titleCase(s), value: s })))
const bandItems = computed(() => (options.data.value?.data.bands ?? []).map(b => ({ label: `${b.type} ${b.label}`, value: b.key })))
const limitItems = LIMITS.map(n => ({ label: `Top ${n}`, value: n }))

const title = computed(() => `${measureLabel(state.value.measure)} by ${dimensionLabel(state.value.by).toLowerCase()}`)
const description = computed(() => {
  const parts: string[] = []
  if (state.value.state) parts.push(titleCase(state.value.state))
  if (state.value.band) {
    const band = options.data.value?.data.bands.find(b => b.key === state.value.band)
    parts.push(band ? `sites with ${band.type} ${band.label} chargers` : state.value.band)
  }
  return parts.length ? `Only ${parts.join(', ')}` : 'All sites in the latest import'
})

const notes = computed(() => {
  const n: string[] = []
  if (state.value.by === 'band') n.push('Power bands come from the parsed charger description; rows whose description could not be read are left out (see Data Quality).')
  if (state.value.by === 'month') n.push('Months by licence start date; rows with an invalid licence period are left out.')
  if (state.value.measure === 'installed_mw') n.push('Installed MW is the capacity column of the export.')
  n.push('Sabah and Sarawak are not in the data: their electricity supply is outside the Energy Commission’s jurisdiction.')
  return n
})

const columns = computed<TableColumn<BuilderRow>[]>(() => [
  { accessorKey: 'label', header: dimensionLabel(state.value.by) },
  { accessorKey: 'value', header: measureLabel(state.value.measure), cell: ({ row }) => formatValue(row.original.value, state.value.measure) },
  { accessorKey: 'share_pct', header: 'Share', cell: ({ row }) => formatPct(row.original.share_pct) },
])

function downloadCsv() {
  const blob = new Blob([builderCsv(data.value)], { type: 'text/csv;charset=utf-8' })
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = `evcs-${state.value.measure}-by-${state.value.by}.csv`
  link.click()
  URL.revokeObjectURL(link.href)
}

const changed = computed(() => JSON.stringify(state.value) !== JSON.stringify(DEFAULT_STATE))
</script>

<template>
  <UContainer class="py-6 space-y-5">
    <div>
      <h1 class="text-2xl font-semibold text-highlighted">
        Charts
      </h1>
      <p class="mt-1 text-muted">
        Pick what to count and how to group it. The link in the address bar keeps your chart.
      </p>
    </div>

    <div
      class="flex flex-wrap items-center gap-2"
      role="group"
      aria-label="Chart options"
    >
      <USelect
        :model-value="state.by"
        :items="dimensionItems"
        aria-label="Group by"
        class="w-full sm:w-52"
        @update:model-value="(v) => update({ by: v as BuilderState['by'] })"
      >
        <template #leading>
          <span class="text-xs text-muted">By</span>
        </template>
      </USelect>
      <USelect
        :model-value="state.measure"
        :items="measureItems"
        aria-label="Measure"
        class="w-full sm:w-48"
        @update:model-value="(v) => update({ measure: v as BuilderState['measure'] })"
      />
      <USelectMenu
        :model-value="state.state || undefined"
        :items="stateItems"
        value-key="value"
        placeholder="All states"
        aria-label="State"
        clear
        class="w-full sm:w-44"
        @update:model-value="(v: string | null) => update({ state: v ?? '' })"
      />
      <USelectMenu
        :model-value="state.band || undefined"
        :items="bandItems"
        value-key="value"
        :search-input="false"
        placeholder="All power bands"
        aria-label="Power band"
        clear
        class="w-full sm:w-44"
        @update:model-value="(v: string | null) => update({ band: v ?? '' })"
      />
      <USelect
        v-if="isRanked(state.by)"
        :model-value="state.limit as (typeof LIMITS)[number]"
        :items="limitItems"
        aria-label="Groups shown"
        class="w-full sm:w-28"
        @update:model-value="(v) => update({ limit: Number(v) })"
      />
      <USelect
        :model-value="kind"
        :items="kindItems"
        aria-label="Chart type"
        class="w-full sm:w-48"
        :ui="{ content: 'min-w-80 max-h-[min(24rem,var(--reka-select-content-available-height,24rem))]', itemDescription: 'whitespace-normal' }"
        data-testid="chart-kind"
        @update:model-value="(v) => update({ chart: v as BuilderState['chart'] })"
      >
        <template #leading>
          <span class="text-xs text-muted">As</span>
        </template>
        <template #item-description="{ item }">
          <span class="text-xs text-muted">{{ item.description }}</span>
        </template>
      </USelect>
      <UButton
        v-if="changed"
        color="neutral"
        variant="link"
        icon="i-lucide-rotate-ccw"
        @click="router.replace({ query: {} })"
      >
        Reset
      </UButton>
      <UButton
        class="sm:ml-auto"
        color="neutral"
        variant="outline"
        icon="i-lucide-download"
        :disabled="!rows.length"
        @click="downloadCsv"
      >
        Download CSV
      </UButton>
    </div>
    <p
      class="-mt-2 flex items-start gap-1.5 text-xs text-muted"
      data-testid="chart-kind-note"
    >
      <UIcon
        name="i-lucide-info"
        class="mt-px size-3.5 shrink-0"
      />
      <span>
        Line and cumulative line are for licence start month. Share of total needs at most {{ SHARE_MAX_PARTS }} parts (top 5 + Other) and is not offered for licences, which can count in more than one group.
      </span>
    </p>

    <UAlert
      v-if="breakdown.error.value"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The data could not be loaded"
      description="The API did not respond. It may be waking up from idle; reload the page in a few seconds."
    />

    <UAlert
      v-else-if="breakdown.status.value === 'success' && !hasData"
      color="neutral"
      variant="subtle"
      icon="i-lucide-database"
      title="No data yet"
      description="No licence export has been imported yet."
    />

    <UAlert
      v-else-if="breakdown.status.value === 'success' && !rows.length"
      color="neutral"
      variant="subtle"
      icon="i-lucide-filter-x"
      title="Nothing matches these options"
      description="Try another state or power band."
    />

    <ChartCard
      v-if="rows.length"
      :title="title"
      :description="description"
      :option="option"
      :height="height"
    >
      <template #table>
        <UTable
          :data="rows"
          :columns="columns"
        />
      </template>
      <template #footer>
        <p
          v-if="kindNote"
          data-testid="kind-note"
        >
          {{ kindNote }}
        </p>
        <p>
          Total: {{ formatValue(data!.total, state.measure) }}
          <template v-if="data!.other">
            · the top {{ state.limit }} shown, the other {{ formatInt(data!.other.groups) }} summed up as “Other”
          </template>
        </p>
        <p
          v-for="note in notes"
          :key="note"
        >
          {{ note }}
        </p>
      </template>
    </ChartCard>
  </UContainer>
</template>
