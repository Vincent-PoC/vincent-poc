<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { ApiResponse, Breakdown, BreakdownRow, Overview, StateTotals } from '~/types/api'
import type { BuilderRow } from '~/utils/builder'
import type { CompareRow } from '~/utils/statePage'

// One state's page (/state?name=PERAK), and side by side with a second state
// (&compare=SELANGOR). The choices live in the URL so a view can be shared.

const route = useRoute()
const router = useRouter()
const theme = useChartTheme()

const states = useApi<ApiResponse<StateTotals[]>>('states', '/api/stats/states')
const overview = useApi<ApiResponse<Overview>>('overview', '/api/stats/overview')
const all = computed(() => states.data.value?.data ?? [])
const hasData = computed(() => states.data.value?.meta.import_id != null)

const param = (v: unknown) => (typeof v === 'string' ? v.toUpperCase() : '')
const name = computed(() => param(route.query.name))
const compare = computed(() => (param(route.query.compare) === name.value ? '' : param(route.query.compare)))
const current = computed(() => all.value.find(s => s.state === name.value))
const other = computed(() => all.value.find(s => s.state === compare.value))
const notFound = computed(() => states.data.value != null && name.value !== '' && !current.value)

useHead({ title: () => `${current.value ? titleCase(current.value.state) : 'State'} · EVCS Licensees` })

function choose(change: { name?: string, compare?: string }) {
  const next = { name: name.value, compare: compare.value, ...change }
  router.replace({ query: Object.fromEntries(Object.entries(next).filter(([, v]) => v)) })
}

const stateItems = computed(() => [...all.value]
  .sort((a, b) => a.state.localeCompare(b.state))
  .map(s => ({ label: titleCase(s.state), value: s.state })))
const compareItems = computed(() => [
  { label: 'No comparison', value: 'none' },
  ...stateItems.value.filter(i => i.value !== name.value),
])

// One state's breakdowns; the second state's when comparing.
function breakdown(by: string, state: () => string, limit = 10, measure = 'units') {
  const query = () => ({ by, measure, state: state(), limit })
  return useApi<ApiResponse<Breakdown>>(() => `breakdown:${JSON.stringify(query())}`, '/api/stats/breakdown', query)
}
const holders = breakdown('holder', () => name.value)
const districts = breakdown('district', () => name.value)
const bands = breakdown('band', () => name.value)
const months = breakdown('month', () => name.value, 10, 'sites')
const holdersB = breakdown('holder', () => compare.value || name.value)
const bandsB = breakdown('band', () => compare.value || name.value)
const monthsB = breakdown('month', () => compare.value || name.value, 10, 'sites')

const findings = computed(() => (current.value
  ? stateFindings({
      state: current.value,
      states: all.value,
      holders: holders.data.value?.data,
      districts: districts.data.value?.data,
      months: months.data.value?.data,
      asOfMonth: states.data.value?.meta.imported_at?.slice(0, 7),
    })
  : []))

const national = computed(() => nationalTotals(all.value))
const holderTotal = computed(() => holderCount(holders.data.value?.data))

// Single-state charts: the Charts page's builder, so they look the same.
const holdersData = computed(() => holders.data.value?.data)
const districtsData = computed(() => districts.data.value?.data)
const bandsData = computed(() => bands.data.value?.data)
const monthsData = computed(() => months.data.value?.data)
const tableColumns = (label: string, value: string): TableColumn<BuilderRow>[] => [
  { accessorKey: 'label', header: label },
  { accessorKey: 'value', header: value, cell: ({ row }) => formatInt(row.original.value) },
  { accessorKey: 'share_pct', header: 'Share', cell: ({ row }) => formatPct(row.original.share_pct) },
]

// Comparison.
const names = computed<[string, string]>(() => [titleCase(name.value), titleCase(compare.value)])
const comparison = computed<CompareRow[]>(() => (current.value && other.value
  ? compareRows(current.value, other.value, all.value, holders.data.value?.data, holdersB.data.value?.data, overview.data.value?.data.licences)
  : []))
const compareColumns = computed<TableColumn<CompareRow>[]>(() => [
  { accessorKey: 'label', header: '' },
  { accessorKey: 'a', header: names.value[0] },
  { accessorKey: 'b', header: names.value[1] },
  { accessorKey: 'national', header: 'Malaysia' },
])
const bandRows = (b: typeof bands) => b.data.value?.data.rows ?? []
const mixOption = computed(() => bandMixChart(bandRows(bands), bandRows(bandsB), names.value, theme.value))
const mixTable = computed(() => {
  const a = bandRows(bands), b = bandRows(bandsB)
  const ta = a.reduce((s, r) => s + r.value, 0) || 1, tb = b.reduce((s, r) => s + r.value, 0) || 1
  return a.map((r: BreakdownRow) => ({ band: r.label, a: (r.value / ta) * 100, b: ((b.find(x => x.key === r.key)?.value ?? 0) / tb) * 100 }))
})
const monthRows = (m: typeof months) => m.data.value?.data.rows ?? []
const growthOption = computed(() => growthCompareChart(monthRows(months), monthRows(monthsB), names.value, theme.value))
const growthRows = computed(() => growthTable(monthRows(months), monthRows(monthsB)))
</script>

<template>
  <UContainer class="py-6 space-y-5">
    <UBreadcrumb :items="[{ label: 'Map', to: '/map', icon: 'i-lucide-map' }, { label: current ? titleCase(current.state) : 'State' }]" />

    <div class="rounded-xl border border-default bg-gradient-to-r from-green-600/10 to-teal-700/10 p-5">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 class="text-2xl font-bold text-highlighted sm:text-3xl">
            {{ current ? titleCase(current.state) : 'Choose a state' }}
          </h1>
          <p class="mt-1 text-muted">
            EV charging licences in one state or federal territory, and how it compares.
          </p>
        </div>
        <div
          class="flex flex-wrap items-center gap-2"
          role="group"
          aria-label="State options"
        >
          <USelect
            :model-value="name || undefined"
            :items="stateItems"
            placeholder="Choose a state"
            aria-label="State"
            data-testid="state-select"
            class="w-48"
            @update:model-value="(v) => choose({ name: String(v), compare: compare === v ? '' : compare })"
          />
          <USelect
            :model-value="compare || 'none'"
            :items="compareItems"
            aria-label="Compare with"
            data-testid="compare-select"
            class="w-48"
            :disabled="!current"
            @update:model-value="(v) => choose({ compare: v === 'none' ? '' : String(v) })"
          >
            <template #leading>
              <span class="text-xs text-muted">vs</span>
            </template>
          </USelect>
        </div>
      </div>
    </div>

    <UAlert
      v-if="notFound"
      color="warning"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="`There is no state called “${titleCase(name)}” in the data.`"
      description="Sabah and Sarawak are not covered (see below). Choose a state from the list."
    />
    <EastMalaysiaNote v-if="name === 'SABAH' || name === 'SARAWAK'" />
    <UAlert
      v-if="!hasData && states.data.value"
      color="neutral"
      variant="subtle"
      title="No licence data has been imported yet."
    />

    <template v-if="current">
      <section
        aria-label="Key figures"
        class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6"
      >
        <KpiTile
          icon="i-lucide-plug-zap"
          label="Charging units"
          :value="formatInt(current.units)"
          :detail="`AC ${formatInt(current.units_ac)} · DC ${formatInt(current.units_dc)}`"
        />
        <KpiTile
          icon="i-lucide-zap"
          label="DC (fast) share"
          :value="formatPct(current.dc_share_pct)"
          :detail="`${formatPct(national.dc_share_pct)} nationally`"
        />
        <KpiTile
          icon="i-lucide-square-parking"
          label="Charging bays"
          :value="formatInt(current.bays)"
          :detail="`AC ${formatInt(current.bays_ac)} · DC ${formatInt(current.bays_dc)}`"
        />
        <KpiTile
          icon="i-lucide-gauge"
          label="Installed capacity"
          :value="formatMw(current.installed_mw)"
        />
        <KpiTile
          icon="i-lucide-map-pin"
          label="Sites"
          :value="formatInt(current.sites)"
          :detail="`${formatInt(current.licences)} licences`"
        />
        <KpiTile
          icon="i-lucide-building-2"
          label="Licence holders"
          :value="holderTotal ? formatInt(holderTotal) : '—'"
        />
      </section>

      <UCard
        v-if="findings.length"
        as="section"
        aria-labelledby="state-findings-heading"
        data-testid="state-findings"
      >
        <h2
          id="state-findings-heading"
          class="flex items-center gap-2 text-base font-semibold text-highlighted"
        >
          <UIcon
            name="i-lucide-lightbulb"
            class="size-4 text-primary"
          />
          What stands out
        </h2>
        <ul class="mt-3 space-y-2 text-sm">
          <li
            v-for="f in findings"
            :key="f"
            class="rounded-lg border-s-4 border-primary bg-elevated/50 px-3 py-2"
          >
            {{ f }}
          </li>
        </ul>
        <div class="mt-4 flex flex-wrap gap-2">
          <UButton
            :to="{ path: '/explorer', query: { state: current.state } }"
            icon="i-lucide-table"
            color="neutral"
            variant="outline"
            :label="`All ${formatInt(current.sites)} sites in ${titleCase(current.state)}`"
          />
          <UButton
            :to="{ path: '/charts', query: { by: 'holder', state: current.state } }"
            icon="i-lucide-chart-column"
            color="neutral"
            variant="outline"
            label="More charts for this state"
          />
        </div>
      </UCard>

      <template v-if="other">
        <h2 class="pt-2 text-lg font-semibold text-highlighted">
          {{ names[0] }} and {{ names[1] }} side by side
        </h2>
        <UCard
          as="section"
          aria-label="Comparison"
          :ui="{ body: 'p-0 sm:p-0' }"
        >
          <UTable
            :data="comparison"
            :columns="compareColumns"
            data-testid="compare-table"
          />
        </UCard>
        <div class="grid gap-5 lg:grid-cols-2">
          <ChartCard
            title="Power mix"
            icon="i-lucide-zap"
            description="Each power band's share of the state's charging units, so states of different size compare fairly"
            :option="mixOption"
            :height="360"
          >
            <template #table>
              <UTable
                :data="mixTable"
                :columns="[
                  { accessorKey: 'band', header: 'Power band' },
                  { accessorKey: 'a', header: names[0], cell: ({ row }) => formatPct(Math.round(row.original.a * 10) / 10) },
                  { accessorKey: 'b', header: names[1], cell: ({ row }) => formatPct(Math.round(row.original.b * 10) / 10) },
                ]"
              />
            </template>
            <template #footer>
              <p class="text-xs text-muted">
                Bands come from the charger description; rows it could not be read for are left out.
              </p>
            </template>
          </ChartCard>
          <ChartCard
            title="Growth"
            icon="i-lucide-trending-up"
            description="Sites licensed so far, by licence start month"
            :option="growthOption"
            :height="360"
          >
            <template #table>
              <UTable
                :data="growthRows"
                :columns="[
                  { accessorKey: 'year', header: 'By the end of' },
                  { accessorKey: 'a', header: names[0], cell: ({ row }) => formatInt(row.original.a) },
                  { accessorKey: 'b', header: names[1], cell: ({ row }) => formatInt(row.original.b) },
                ]"
              />
            </template>
            <template #footer>
              <p class="text-xs text-muted">
                Rows with an invalid licence period are left out.
              </p>
            </template>
          </ChartCard>
        </div>
        <h2 class="pt-2 text-lg font-semibold text-highlighted">
          {{ names[0] }} in detail
        </h2>
      </template>

      <div class="grid gap-5 lg:grid-cols-2">
        <ChartCard
          v-if="holdersData?.rows.length"
          title="Who builds here?"
          icon="i-lucide-building-2"
          :description="`Top licence holders in ${titleCase(current.state)} by charging units`"
          :option="builderChart(holdersData, theme, 'bar')"
          :height="builderHeight(holdersData, 'bar')"
        >
          <template #table>
            <UTable
              :data="builderRows(holdersData)"
              :columns="tableColumns('Licence holder', 'Units')"
            />
          </template>
        </ChartCard>
        <ChartCard
          v-if="districtsData?.rows.length"
          title="Where in the state?"
          icon="i-lucide-map-pinned"
          description="Charging units by district"
          :option="builderChart(districtsData, theme, 'bar')"
          :height="builderHeight(districtsData, 'bar')"
        >
          <template #table>
            <UTable
              :data="builderRows(districtsData)"
              :columns="tableColumns('District', 'Units')"
            />
          </template>
        </ChartCard>
        <ChartCard
          v-if="bandsData?.rows.length"
          title="How fast are they?"
          icon="i-lucide-gauge"
          description="Charging units by power band"
          :option="builderChart(bandsData, theme, 'bar')"
          :height="builderHeight(bandsData, 'bar')"
        >
          <template #table>
            <UTable
              :data="builderRows(bandsData)"
              :columns="tableColumns('Power band', 'Units')"
            />
          </template>
        </ChartCard>
        <ChartCard
          v-if="monthsData?.rows.length"
          title="New licences per month"
          icon="i-lucide-calendar-plus"
          description="Sites by licence start month"
          :option="builderChart(monthsData, theme, 'line')"
          :height="builderHeight(monthsData, 'line')"
        >
          <template #table>
            <UTable
              :data="builderRows(monthsData)"
              :columns="tableColumns('Month', 'Sites')"
            />
          </template>
        </ChartCard>
      </div>
    </template>

    <UCard
      v-else-if="!notFound && hasData"
      as="section"
    >
      <p class="text-muted">
        Choose a state above, or pick one on the map.
      </p>
      <div class="mt-3 flex flex-wrap gap-2">
        <UButton
          v-for="s in stateItems"
          :key="s.value"
          :to="{ path: '/state', query: { name: s.value } }"
          :label="s.label"
          color="neutral"
          variant="outline"
          size="sm"
        />
      </div>
    </UCard>
  </UContainer>
</template>
