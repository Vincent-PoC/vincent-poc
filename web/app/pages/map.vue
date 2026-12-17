<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import { registerMap } from 'echarts/core'
import type { ApiResponse, StateTotals } from '~/types/api'
import type { MapMetric } from '~/utils/charts'

useHead({ title: 'Map · EVCS Licensees' })

const theme = useChartTheme()
const states = useApi<ApiResponse<StateTotals[]>>('states', '/api/stats/states')

// State outlines (Natural Earth, simplified; see web/scripts/make-malaysia-map.py),
// served as a static file so they stay out of the JS bundle.
const outline = useAsyncData('map-outline', async () => {
  const geo = await $fetch<Parameters<typeof registerMap>[1]>('/maps/peninsular-malaysia.json')
  registerMap(MAP_NAME, geo)
  return true
})

const metric = ref<MapMetric>('units')
// Bumped by "Reset view" to undo zoom and pan.
const resetKey = ref(0)
const rows = computed(() => states.data.value?.data ?? [])
const hasData = computed(() => states.data.value?.meta.import_id != null)
const option = computed(() => stateMapChart(rows.value, metric.value, theme.value))

// Ranked list beside the map: Kuala Lumpur and Putrajaya are too small to
// see on the map, and Kuala Lumpur has the most units.
const ranked = computed(() => {
  const sorted = [...rows.value].sort((a, b) => b[metric.value] - a[metric.value])
  const max = sorted[0]?.[metric.value] || 1
  const total = sorted.reduce((sum, r) => sum + r[metric.value], 0) || 1
  // pct sizes the bar (largest = full width); share is the state's part of the total, shown on hover.
  return sorted.map(r => ({ state: r.state, value: r[metric.value], pct: (r[metric.value] / max) * 100, share: (r[metric.value] / total) * 100 }))
})

// Shorter on phones, where the peninsula is narrow anyway.
const narrow = ref(false)
const onWidth = (e: { matches: boolean }) => (narrow.value = e.matches)
let mediaQuery: MediaQueryList | undefined
onMounted(() => {
  mediaQuery = window.matchMedia('(max-width: 639px)')
  onWidth(mediaQuery)
  mediaQuery.addEventListener('change', onWidth)
})
onBeforeUnmount(() => mediaQuery?.removeEventListener('change', onWidth))
const mapHeight = computed(() => (narrow.value ? 420 : 560))

const colorMode = useColorMode()
const scaleHint = computed(() => colorMode.value === 'dark' ? 'Brighter means more.' : 'Darker means more.')

// A state opens its own page (figures, holders, districts, and a comparison).
const stateLink = (state: string) => ({ path: '/state', query: { name: state } })

function drillDown(params: { name: string }) {
  if (rows.value.some(r => r.state === params.name)) {
    navigateTo(stateLink(params.name))
  }
}

const ULink = resolveComponent('ULink')

const columns: TableColumn<StateTotals>[] = [
  {
    accessorKey: 'state',
    header: 'State',
    cell: ({ row }) => h(ULink, { to: stateLink(row.original.state), class: 'underline' }, () => titleCase(row.original.state)),
  },
  { accessorKey: 'units', header: 'Units', cell: ({ row }) => formatInt(row.original.units) },
  { accessorKey: 'units_ac', header: 'AC units', cell: ({ row }) => formatInt(row.original.units_ac) },
  { accessorKey: 'units_dc', header: 'DC units', cell: ({ row }) => formatInt(row.original.units_dc) },
  { accessorKey: 'dc_share_pct', header: 'DC share', cell: ({ row }) => formatPct(row.original.dc_share_pct) },
  { accessorKey: 'bays', header: 'Bays', cell: ({ row }) => formatInt(row.original.bays) },
  { accessorKey: 'installed_mw', header: 'Installed', cell: ({ row }) => formatMw(row.original.installed_mw) },
  { accessorKey: 'sites', header: 'Sites', cell: ({ row }) => formatInt(row.original.sites) },
]
</script>

<template>
  <UContainer class="py-6 space-y-5">
    <div>
      <h1 class="text-2xl font-semibold text-highlighted">
        Map
      </h1>
      <p class="mt-1 text-muted">
        Charging infrastructure by state. Click a state for its own page, and to compare it with another.
      </p>
    </div>

    <UAlert
      v-if="states.error.value || outline.error.value"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The data could not be loaded"
      description="The API did not respond. It may be waking up from idle; reload the page in a few seconds."
    />

    <UAlert
      v-else-if="states.status.value === 'success' && !hasData"
      color="neutral"
      variant="subtle"
      icon="i-lucide-database"
      title="No data yet"
      description="No licence export has been imported yet."
    />

    <div
      v-else-if="outline.data.value && hasData"
      class="grid gap-6 lg:grid-cols-3"
    >
      <ChartCard
        class="lg:col-span-2"
        :title="`${MAP_METRICS[metric].label} by state`"
        icon="i-lucide-map"
        :description="`Peninsular Malaysia. ${scaleHint}`"
        :option="option"
        :height="mapHeight"
        :reset-key="resetKey"
        @select="drillDown"
      >
        <template #toolbar>
          <div class="flex flex-wrap items-center gap-3">
            <UFieldGroup
              size="sm"
              aria-label="Colour the map by"
            >
              <UButton
                v-for="(m, key) in MAP_METRICS"
                :key="key"
                :variant="metric === key ? 'solid' : 'outline'"
                color="neutral"
                :aria-pressed="metric === key"
                @click="metric = key"
              >
                {{ m.short }}
              </UButton>
            </UFieldGroup>
            <UButton
              size="sm"
              color="neutral"
              variant="ghost"
              icon="i-lucide-rotate-ccw"
              @click="resetKey++"
            >
              Reset view
            </UButton>
            <span class="text-xs text-muted">Scroll or pinch to zoom, drag to move.</span>
          </div>
        </template>
        <template #table>
          <UTable
            :data="rows"
            :columns="columns"
          />
        </template>
        <template #footer>
          <p data-testid="map-coverage-note">
            Sabah and Sarawak are not shown: they license electricity themselves, so they are not in the
            Energy Commission's data (<a
              href="#east-malaysia"
              class="underline"
            >why</a>). Labuan has no licences in this export.
            Kuala Lumpur and Putrajaya are small: zoom in, or see the ranking.
          </p>
        </template>
      </ChartCard>

      <UCard
        as="section"
        aria-labelledby="ranking-heading"
      >
        <template #header>
          <h2
            id="ranking-heading"
            class="font-semibold text-highlighted"
          >
            Ranking
          </h2>
          <p class="mt-1 text-sm text-muted">
            {{ MAP_METRICS[metric].label }}, highest first
          </p>
        </template>
        <ol class="space-y-3">
          <li
            v-for="item in ranked"
            :key="item.state"
            data-testid="ranking-item"
            class="group -mx-2 rounded-md px-2 py-1 transition-colors hover:bg-elevated focus-within:bg-elevated"
          >
            <div class="flex items-baseline justify-between gap-3 text-sm">
              <ULink
                :to="stateLink(item.state)"
                class="text-default hover:underline"
              >
                {{ titleCase(item.state) }}
              </ULink>
              <span class="tabular-nums text-highlighted">
                <span
                  data-testid="ranking-share"
                  class="me-2 text-xs font-medium text-toned opacity-0 transition-opacity group-hover:opacity-100 group-focus-within:opacity-100"
                >{{ formatPct(item.share) }} of total</span>{{ MAP_METRICS[metric].format(item.value) }}
              </span>
            </div>
            <div
              class="mt-1 h-1.5 rounded-full bg-accented/40"
              aria-hidden="true"
            >
              <div
                class="h-full rounded-full transition-[height] group-hover:h-2"
                :style="{ width: `${Math.max(item.pct, 0.5)}%`, backgroundColor: mapAccent(metric, theme) }"
              />
            </div>
          </li>
        </ol>
      </UCard>
    </div>

    <EastMalaysiaNote />
  </UContainer>
</template>
