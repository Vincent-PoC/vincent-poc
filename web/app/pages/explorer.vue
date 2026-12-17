<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { ApiResponse, Site, SiteFilterOptions, SitePage } from '~/types/api'
import type { ExplorerFilters, SortField } from '~/utils/explorer'

useHead({ title: 'Sites · EVCS Licensees' })

const route = useRoute()
const router = useRouter()
const { public: { apiBase } } = useRuntimeConfig()

// The URL is the single source of truth for the filters.
const filters = computed(() => readFilters(route.query))

const search = ref(filters.value.q)
let searchTimer: ReturnType<typeof setTimeout> | undefined

function update(change: Partial<ExplorerFilters>) {
  // Any change other than paging starts again from page 1. Pending search
  // text goes along, so a quick click after typing does not drop it.
  clearTimeout(searchTimer)
  const next = { ...filters.value, q: search.value.trim(), page: 1, ...change }
  router.replace({ query: filtersToQuery(next) })
}

const options = useApi<ApiResponse<SiteFilterOptions>>('site-filters', '/api/sites/filters')
const sites = useApi<SitePage>('sites', '/api/sites', () => sitesApiQuery(filters.value))

const rows = computed(() => sites.data.value?.data ?? [])
const meta = computed(() => sites.data.value?.meta)
const loading = computed(() => sites.status.value === 'pending')
const hasData = computed(() => options.data.value?.meta.import_id != null)

// Search: typed text reaches the URL after a short pause.
watch(search, (value) => {
  if (value.trim() === filters.value.q) return
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => update({}), 300)
})
watch(() => filters.value.q, (value) => {
  if (value !== search.value.trim()) search.value = value
})
onBeforeUnmount(() => clearTimeout(searchTimer))

const stateItems = computed(() => (options.data.value?.data.states ?? [])
  .map(state => ({ label: titleCase(state), value: state })))

const districtItems = computed(() => (options.data.value?.data.districts ?? [])
  .filter(d => !filters.value.state || d.state.toUpperCase() === filters.value.state.toUpperCase())
  .map(d => ({ label: titleCase(d.district), value: d.district, description: filters.value.state ? undefined : titleCase(d.state) })))

const holderItems = computed(() => (options.data.value?.data.holders ?? [])
  .map(h => ({ label: h.holder_name, value: h.holder_name, description: `${formatInt(h.sites)} sites` })))

const bandItems = computed(() => (options.data.value?.data.bands ?? [])
  .map(b => ({ label: `${b.type} ${b.label}`, value: b.key })))

function setState(state: string | null) {
  // Keep the district only if it lies in the new state.
  const keep = (options.data.value?.data.districts ?? [])
    .some(d => d.district === filters.value.district && d.state.toUpperCase() === (state ?? '').toUpperCase())
  update({ state: state ?? '', district: keep ? filters.value.district : '' })
}

const filtered = computed(() => ['q', 'state', 'district', 'holder', 'band']
  .some(key => filters.value[key as keyof ExplorerFilters] !== ''))

function clearFilters() {
  search.value = ''
  router.replace({ query: {} })
}

const { view } = useStatsView()
const exportHref = computed(() => exportUrl(apiBase, filters.value, view.value))

const page = computed({
  get: () => filters.value.page,
  set: (value: number) => update({ page: value }),
})

const range = computed(() => {
  const m = meta.value
  if (!m || m.total === 0) return ''
  const from = (m.current_page - 1) * m.per_page + 1
  const to = Math.min(m.current_page * m.per_page, m.total)
  return `${formatInt(from)}–${formatInt(to)} of ${formatInt(m.total)} sites`
})

const UButton = resolveComponent('UButton')

// Sorting runs in the API (it sorts all matching rows, not just this page).
function sortHeader(label: string, field: SortField): TableColumn<Site>['header'] {
  return () => {
    const active = filters.value.sort === field
    const icon = !active ? 'i-lucide-arrow-up-down' : filters.value.dir === 'asc' ? 'i-lucide-arrow-up-narrow-wide' : 'i-lucide-arrow-down-wide-narrow'
    return h(UButton, {
      'color': 'neutral',
      'variant': 'ghost',
      'size': 'sm',
      label,
      'trailingIcon': icon,
      'class': '-mx-2.5 font-semibold',
      'aria-label': `Sort by ${label}${active ? (filters.value.dir === 'asc' ? ', sorted ascending' : ', sorted descending') : ''}`,
      'onClick': () => update(nextSort(filters.value, field)),
    })
  }
}

const columns: TableColumn<Site>[] = [
  { id: 'expand', header: () => h('span', { class: 'sr-only' }, 'Details') },
  { accessorKey: 'licence_no', header: sortHeader('Licence no.', 'licence_no') },
  { accessorKey: 'holder_name', header: sortHeader('Licence holder', 'holder_name') },
  { accessorKey: 'state', header: sortHeader('Location', 'state') },
  { accessorKey: 'units', header: sortHeader('Units', 'units') },
  { accessorKey: 'capacity_kw', header: sortHeader('Capacity', 'capacity_kw') },
  { accessorKey: 'valid_from', header: sortHeader('Licence period', 'valid_from') },
  { accessorKey: 'flags', header: 'Cleaning flags' },
]

const expanded = ref({})
watch(filters, () => {
  expanded.value = {}
})
</script>

<template>
  <UContainer class="py-6 space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-semibold text-highlighted">
          Sites
        </h1>
        <p class="mt-1 text-muted">
          Every licensed charging site, with the cleaning flags raised during import.
        </p>
      </div>
      <UButton
        :to="exportHref"
        external
        icon="i-lucide-download"
        color="neutral"
        variant="outline"
        :disabled="!hasData || meta?.total === 0"
      >
        Export CSV
      </UButton>
    </div>

    <UAlert
      v-if="sites.error.value || options.error.value"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The data could not be loaded"
      description="The API did not respond. It may be waking up from idle; reload the page in a few seconds."
    />

    <UAlert
      v-else-if="options.status.value === 'success' && !hasData"
      color="neutral"
      variant="subtle"
      icon="i-lucide-database"
      title="No data yet"
      description="No licence export has been imported yet."
    />

    <template v-else>
      <section
        aria-label="Filters"
        class="flex flex-wrap items-center gap-3"
      >
        <UInput
          v-model="search"
          icon="i-lucide-search"
          placeholder="Search licence, holder, address…"
          aria-label="Search"
          class="w-full sm:w-72"
        />
        <USelectMenu
          :model-value="filters.state || undefined"
          :items="stateItems"
          value-key="value"
          placeholder="All states"
          aria-label="State"
          clear
          class="w-full sm:w-44"
          @update:model-value="setState"
        />
        <USelectMenu
          :model-value="filters.district || undefined"
          :items="districtItems"
          value-key="value"
          placeholder="All districts"
          aria-label="District"
          clear
          class="w-full sm:w-48"
          @update:model-value="(v: string | null) => update({ district: v ?? '' })"
        />
        <USelectMenu
          :model-value="filters.holder || undefined"
          :items="holderItems"
          value-key="value"
          placeholder="All licence holders"
          aria-label="Licence holder"
          clear
          class="w-full sm:w-64"
          :ui="{ content: 'min-w-80' }"
          @update:model-value="(v: string | null) => update({ holder: v ?? '' })"
        />
        <USelectMenu
          :model-value="filters.band || undefined"
          :items="bandItems"
          value-key="value"
          :search-input="false"
          placeholder="All power bands"
          aria-label="Power band"
          clear
          class="w-full sm:w-44"
          @update:model-value="(v: string | null) => update({ band: v ?? '' })"
        />
        <UButton
          v-if="filtered"
          color="neutral"
          variant="link"
          icon="i-lucide-x"
          @click="clearFilters"
        >
          Clear filters
        </UButton>
      </section>

      <UCard :ui="{ body: 'p-0 sm:p-0' }">
        <UTable
          v-model:expanded="expanded"
          :data="rows"
          :columns="columns"
          :loading="loading"
          sticky="header"
          class="max-h-[70vh]"
          :ui="{ thead: 'bg-default', td: 'align-top', tr: 'data-[expanded=true]:bg-elevated/50' }"
        >
          <template #expand-cell="{ row }">
            <UButton
              color="neutral"
              variant="ghost"
              size="sm"
              :icon="row.getIsExpanded() ? 'i-lucide-chevron-down' : 'i-lucide-chevron-right'"
              :aria-label="row.getIsExpanded() ? 'Hide details' : 'Show details'"
              :aria-expanded="row.getIsExpanded()"
              @click="row.toggleExpanded()"
            />
          </template>

          <template #licence_no-cell="{ row }">
            <span class="font-mono text-xs whitespace-nowrap">{{ row.original.licence_no }}</span>
          </template>

          <template #holder_name-cell="{ row }">
            <span class="block min-w-48 max-w-72 whitespace-normal">{{ row.original.holder_name }}</span>
          </template>

          <template #state-cell="{ row }">
            <span class="block whitespace-nowrap">{{ titleCase(row.original.district) }}</span>
            <span class="block text-xs text-muted whitespace-nowrap">{{ titleCase(row.original.state) }}</span>
          </template>

          <template #units-cell="{ row }">
            <span class="block tabular-nums">{{ formatInt(row.original.units) }}</span>
            <span class="block text-xs text-muted whitespace-nowrap">AC {{ row.original.units_ac }} · DC {{ row.original.units_dc }}</span>
          </template>

          <template #capacity_kw-cell="{ row }">
            <span class="tabular-nums whitespace-nowrap">{{ formatKw(row.original.capacity_kw) }}</span>
          </template>

          <template #valid_from-cell="{ row }">
            <span
              v-if="row.original.valid_from && row.original.valid_to"
              class="text-sm whitespace-nowrap"
            >
              {{ formatDay(row.original.valid_from) }} –<br>{{ formatDay(row.original.valid_to) }}
            </span>
            <span
              v-else
              class="text-muted"
            >—</span>
          </template>

          <template #flags-cell="{ row }">
            <div class="flex flex-wrap gap-1 min-w-32">
              <UTooltip
                v-for="code in row.original.flags"
                :key="code"
                :text="FLAGS[code]?.description ?? code"
              >
                <UBadge
                  :color="FLAGS[code]?.fixed ? 'neutral' : 'warning'"
                  variant="subtle"
                  size="sm"
                  :icon="FLAGS[code]?.fixed ? 'i-lucide-wrench' : 'i-lucide-triangle-alert'"
                  data-testid="flag"
                >
                  {{ FLAGS[code]?.label ?? code }}
                </UBadge>
              </UTooltip>
            </div>
          </template>

          <template #expanded="{ row }">
            <dl class="grid gap-x-8 gap-y-3 py-2 text-sm sm:grid-cols-[auto_1fr]">
              <dt class="text-muted">
                Address
              </dt>
              <dd class="whitespace-normal">
                {{ row.original.address }}
              </dd>
              <dt class="text-muted">
                Chargers (as licensed)
              </dt>
              <!-- eslint-disable-next-line vue/singleline-html-element-content-newline -->
              <dd class="whitespace-pre-line">{{ row.original.charger_spec }}</dd>
              <dt class="text-muted">
                Parking bays
              </dt>
              <dd>
                {{ row.original.bays_total }} (AC {{ row.original.bays_ac }} · DC {{ row.original.bays_dc }})
              </dd>
              <template v-if="row.original.flags.length">
                <dt class="text-muted">
                  Cleaning
                </dt>
                <dd>
                  <ul class="space-y-1">
                    <li
                      v-for="code in row.original.flags"
                      :key="code"
                    >
                      <span class="font-medium">{{ FLAGS[code]?.label ?? code }}:</span> {{ FLAGS[code]?.description }}
                    </li>
                  </ul>
                </dd>
              </template>
              <dt class="text-muted">
                Source row
              </dt>
              <dd>{{ row.original.source_row }}</dd>
            </dl>
          </template>

          <template #empty>
            <div class="py-8 text-center text-muted">
              <p>No sites match these filters.</p>
              <UButton
                v-if="filtered"
                class="mt-2"
                color="neutral"
                variant="link"
                @click="clearFilters"
              >
                Clear filters
              </UButton>
            </div>
          </template>
        </UTable>

        <template
          v-if="meta && meta.total > 0"
          #footer
        >
          <div class="flex flex-wrap items-center justify-between gap-3">
            <p
              class="text-sm text-muted"
              data-testid="result-range"
              aria-live="polite"
            >
              {{ range }}
            </p>
            <UPagination
              v-model:page="page"
              aria-label="Site pages"
              :total="meta.total"
              :items-per-page="meta.per_page"
              :sibling-count="1"
              show-edges
            />
          </div>
        </template>
      </UCard>
    </template>
  </UContainer>
</template>
