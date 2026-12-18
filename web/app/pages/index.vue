<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { ShareRow } from '~/utils/charts'
import type { ApiResponse, OperatorRow, Operators, Overview, PowerBand, PowerBands, StateTotals, TrendPoint } from '~/types/api'

useHead({ title: 'Overview · EVCS Licensees' })

const theme = useChartTheme()

const overview = useApi<ApiResponse<Overview>>('overview', '/api/stats/overview')
const states = useApi<ApiResponse<StateTotals[]>>('states', '/api/stats/states')
const operators = useApi<ApiResponse<Operators>>('operators', '/api/stats/operators', { limit: 10 })
const bands = useApi<ApiResponse<PowerBands>>('power-bands', '/api/stats/power-bands')
const trend = useApi<ApiResponse<TrendPoint[]>>('trend', '/api/stats/trend')

const kpis = computed(() => overview.data.value?.data)
const hasData = computed(() => overview.data.value?.meta.import_id != null)
const failed = computed(() => [overview, states, operators, bands, trend].some(r => r.error.value))

const stateRows = computed(() => states.data.value?.data ?? [])
const operatorData = computed(() => operators.data.value?.data)
const bandData = computed(() => bands.data.value?.data)
const trendPoints = computed(() => trend.data.value?.data ?? [])

const statesOption = computed(() => statesChart(stateRows.value, theme.value))
const operatorsOption = computed(() => operatorsChart(operatorData.value?.top ?? [], theme.value))
const shareRows = computed(() => concentrationRows(operatorData.value))
const topShare = computed(() => shareRows.value.filter(r => r.name !== 'Other').reduce((sum, r) => sum + r.share_pct, 0))
const narrow = useNarrow()
// The legend cuts names to its columns, so it needs the chart's real width.
const concentrationBox = ref<HTMLElement | null>(null)
const concentrationWidth = ref(CONCENTRATION_WIDTH)
let concentrationResize: ResizeObserver | null = null
// The card appears only once the stats have loaded, so watch for it.
watch(concentrationBox, (el) => {
  concentrationResize?.disconnect()
  if (!el) return
  concentrationResize = new ResizeObserver(([entry]) => {
    // The card body has 20 px of padding on each side.
    if (entry) concentrationWidth.value = Math.max(200, Math.round(entry.contentRect.width) - 40)
  })
  concentrationResize.observe(el)
})
onBeforeUnmount(() => concentrationResize?.disconnect())
const concentrationOption = computed(() => concentrationChart(shareRows.value, theme.value, narrow.value, concentrationWidth.value))
const bandsOption = computed(() => powerBandsChart(bandData.value?.bands ?? [], theme.value))
const trendOption = computed(() => trendChart(trendPoints.value, theme.value))
const findings = computed(() => keyFindings({
  states: stateRows.value,
  operators: operatorData.value,
  bands: bandData.value?.bands ?? [],
  trend: trendPoints.value,
  asOfMonth: overview.data.value?.meta.imported_at?.slice(0, 7),
}))

const num = (value: number) => formatInt(value)

const stateColumns: TableColumn<StateTotals>[] = [
  { accessorKey: 'state', header: 'State', cell: ({ row }) => titleCase(row.original.state) },
  { accessorKey: 'units', header: 'Units', cell: ({ row }) => num(row.original.units) },
  { accessorKey: 'units_ac', header: 'AC', cell: ({ row }) => num(row.original.units_ac) },
  { accessorKey: 'units_dc', header: 'DC', cell: ({ row }) => num(row.original.units_dc) },
  { accessorKey: 'dc_share_pct', header: 'DC share', cell: ({ row }) => formatPct(row.original.dc_share_pct) },
  { accessorKey: 'sites', header: 'Sites', cell: ({ row }) => num(row.original.sites) },
  { accessorKey: 'installed_mw', header: 'Installed', cell: ({ row }) => formatMw(row.original.installed_mw) },
]

const operatorColumns: TableColumn<OperatorRow>[] = [
  { accessorKey: 'holder_name', header: 'Licence holder' },
  { accessorKey: 'units', header: 'Units', cell: ({ row }) => num(row.original.units) },
  { accessorKey: 'units_ac', header: 'AC', cell: ({ row }) => num(row.original.units_ac) },
  { accessorKey: 'units_dc', header: 'DC', cell: ({ row }) => num(row.original.units_dc) },
  { accessorKey: 'share_pct', header: 'Share', cell: ({ row }) => formatPct(row.original.share_pct) },
  { accessorKey: 'sites', header: 'Sites', cell: ({ row }) => num(row.original.sites) },
  { accessorKey: 'installed_kw', header: 'Installed', cell: ({ row }) => formatMw(row.original.installed_kw / 1000) },
]

const shareColumns: TableColumn<ShareRow>[] = [
  { accessorKey: 'name', header: 'Licence holder', cell: ({ row }) => (row.original.name === 'Other' ? `Other (${num(row.original.holders)} holders)` : row.original.name) },
  { accessorKey: 'units', header: 'Units', cell: ({ row }) => num(row.original.units) },
  { accessorKey: 'share_pct', header: 'Share', cell: ({ row }) => formatPct(row.original.share_pct) },
]

const bandColumns: TableColumn<PowerBand>[] = [
  { accessorKey: 'type', header: 'Type' },
  { accessorKey: 'label', header: 'Power' },
  { accessorKey: 'units', header: 'Units', cell: ({ row }) => num(row.original.units) },
  { accessorKey: 'share_pct', header: 'Share', cell: ({ row }) => formatPct(row.original.share_pct) },
]

const trendColumns: TableColumn<TrendPoint>[] = [
  { accessorKey: 'month', header: 'Month', cell: ({ row }) => formatMonth(row.original.month) },
  { accessorKey: 'sites', header: 'New sites', cell: ({ row }) => num(row.original.sites) },
  { accessorKey: 'units', header: 'Units', cell: ({ row }) => num(row.original.units) },
]
</script>

<template>
  <UContainer class="py-6 space-y-5">
    <PageHeader
      title="EV charging licensees in Malaysia"
      description="Where the chargers are, who builds them, and how much of it is fast (DC) charging."
    />

    <UAlert
      v-if="failed"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The data could not be loaded"
      description="The API did not respond. It may be waking up from idle; reload the page in a few seconds."
    />

    <UAlert
      v-else-if="overview.status.value === 'success' && !hasData"
      color="neutral"
      variant="subtle"
      icon="i-lucide-database"
      title="No data yet"
      description="No licence export has been imported yet."
    />

    <template v-if="kpis && hasData">
      <section
        aria-label="Key figures"
        class="reveal-stagger grid grid-cols-2 gap-4 md:grid-cols-6 xl:grid-cols-12"
      >
        <KpiTile
          class="col-span-2 xl:col-span-4"
          size="lg"
          icon="i-lucide-plug-zap"
          label="Charging units"
          :value="formatInt(kpis.units)"
          :detail="`AC ${formatInt(kpis.units_ac)} · DC ${formatInt(kpis.units_dc)}`"
        />
        <KpiTile
          class="md:col-span-2 xl:col-span-4"
          size="lg"
          icon="i-lucide-gauge"
          label="Installed capacity"
          :value="formatMw(kpis.installed_mw)"
        />
        <KpiTile
          class="md:col-span-2 xl:col-span-4"
          size="lg"
          icon="i-lucide-map-pin"
          label="Sites"
          :value="formatInt(kpis.sites)"
        />
        <KpiTile
          class="md:col-span-3"
          icon="i-lucide-square-parking"
          label="Charging bays"
          :value="formatInt(kpis.bays)"
          :detail="`AC ${formatInt(kpis.bays_ac)} · DC ${formatInt(kpis.bays_dc)}`"
        />
        <KpiTile
          class="md:col-span-3"
          icon="i-lucide-zap"
          label="DC (fast) share"
          :value="formatPct(kpis.dc_share_pct)"
          detail="of charging units"
        />
        <KpiTile
          class="md:col-span-3"
          icon="i-lucide-file-badge"
          label="Licences"
          :value="formatInt(kpis.licences)"
        />
        <KpiTile
          class="md:col-span-3"
          icon="i-lucide-building-2"
          label="Licence holders"
          :value="formatInt(kpis.holders)"
          :detail="`in ${kpis.states} states and territories`"
        />
      </section>

      <div ref="concentrationBox">
        <ChartCard
          title="How concentrated is the market?"
          icon="i-lucide-chart-pie"
          description="Share of all charging units: the top 5 licence holders and everyone else"
          :option="concentrationOption"
          :height="concentrationHeight(shareRows, narrow, concentrationWidth)"
        >
          <template #table>
            <UTable
              :data="shareRows"
              :columns="shareColumns"
            />
          </template>
          <template
            v-if="shareRows.length"
            #footer
          >
            The top 5 licence holders run {{ formatPct(topShare) }} of all charging units.
          </template>
        </ChartCard>
      </div>

      <div class="grid gap-5 lg:grid-cols-2">
        <ChartCard
          title="Where are the chargers?"
          icon="i-lucide-map"
          description="Charging units per state, AC and DC"
          :option="statesOption"
          :height="400"
        >
          <template #table>
            <UTable
              :data="stateRows"
              :columns="stateColumns"
            />
          </template>
          <template #footer>
            Sabah and Sarawak are not in the data: they license electricity themselves.
            <NuxtLink
              to="/map#east-malaysia"
              class="underline"
            >
              Why, and who licenses them
            </NuxtLink>
          </template>
        </ChartCard>

        <ChartCard
          title="Who is building them?"
          icon="i-lucide-building-2"
          description="Top 10 licence holders by charging units, AC and DC"
          :option="operatorsOption"
          :height="400"
        >
          <template #table>
            <UTable
              :data="operatorData?.top ?? []"
              :columns="operatorColumns"
            />
          </template>
          <template
            v-if="operatorData"
            #footer
          >
            The other {{ formatInt(operatorData.others.holders) }} holders have
            {{ formatInt(operatorData.others.units) }} units ({{ formatPct(operatorData.others.share_pct) }}).
          </template>
        </ChartCard>

        <ChartCard
          title="How fast are they?"
          icon="i-lucide-gauge"
          description="Charging units per power band"
          :option="bandsOption"
        >
          <template #table>
            <UTable
              :data="bandData?.bands ?? []"
              :columns="bandColumns"
            />
          </template>
          <template
            v-if="bandData"
            #footer
          >
            {{ formatInt(bandData.unbanded_units) }} units are not banded: their charger description could not be read
            (see Data Quality).
          </template>
        </ChartCard>

        <ChartCard
          title="New licences per month"
          icon="i-lucide-calendar-plus"
          description="Sites by licence start date"
          :option="trendOption"
        >
          <template #table>
            <UTable
              :data="trendPoints"
              :columns="trendColumns"
            />
          </template>
          <template #footer>
            Rows with an invalid licence period are left out.
          </template>
        </ChartCard>
      </div>

      <UCard
        v-if="findings.length"
        as="section"
        aria-labelledby="findings-heading"
        data-testid="key-findings"
      >
        <h2
          id="findings-heading"
          class="flex items-center gap-2 font-semibold text-highlighted"
        >
          <UIcon
            name="i-lucide-lightbulb"
            class="size-5 text-primary"
            aria-hidden="true"
          />
          Key findings
        </h2>
        <p class="mt-1 text-sm text-muted">
          What the numbers say, worked out again from the data on every import.
        </p>
        <ul class="mt-4 grid gap-3 md:grid-cols-2">
          <li
            v-for="f in findings"
            :key="f.key"
            class="rounded-lg border-s-4 border-primary bg-elevated/50 p-3 text-sm transition duration-200 hover:-translate-y-0.5 hover:bg-primary/10 hover:shadow-md motion-reduce:transition-none motion-reduce:hover:translate-y-0 md:last:odd:col-span-2"
            data-testid="finding"
          >
            <p class="text-default">
              {{ f.text }}
            </p>
            <ULink
              :to="f.to"
              class="group/link mt-1 inline-flex items-center gap-1 font-medium text-primary no-underline hover:font-bold focus-visible:font-bold"
            >
              {{ f.link }}
              <UIcon
                name="i-lucide-arrow-right"
                class="size-3.5 transition-transform duration-200 group-hover/link:translate-x-1 motion-reduce:transition-none"
                aria-hidden="true"
              />
            </ULink>
          </li>
        </ul>
      </UCard>
    </template>
  </UContainer>
</template>
