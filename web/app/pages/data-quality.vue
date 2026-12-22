<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { ApiResponse, DataQualitySummary, FlagCode, Issue, IssuePage } from '~/types/api'

useHead({ title: 'Data Quality · EVCS Licensees' })

const route = useRoute()
const router = useRouter()

// The issue filter lives in the URL, so a rule's rows can be linked to.
const filter = computed(() => readIssueQuery(route.query))

function setFilter(code: FlagCode | '', page = 1) {
  const query: Record<string, string> = {}
  if (code) query.code = code
  if (page > 1) query.page = String(page)
  router.replace({ query })
}

const summary = useApi<ApiResponse<DataQualitySummary>>('data-quality', '/api/data-quality')
const issues = useApi<IssuePage>('data-quality-issues', '/api/data-quality/issues', () => ({
  ...(filter.value.code ? { code: filter.value.code } : {}),
  page: filter.value.page,
  per_page: 25,
}))

const dq = computed(() => summary.data.value?.data)
const hasData = computed(() => summary.data.value?.meta.import_id != null)
const totals = computed(() => dq.value ? ruleTotals(dq.value.rules, dq.value.rows_read, dq.value.rows_imported) : undefined)

interface ReconcileRow { label: string, ac: number, dc: number }
// From this dashboard's units (Cleaned data) to the source's, which counts
// every row as exported (Original data). Admin changes appear only when made.
const reconcileRows = computed<ReconcileRow[]>(() => {
  const r = dq.value?.reconciliation
  if (!r) return []
  const none = { rows: 0, units_ac: 0, units_dc: 0 }
  const excluded = r.excluded ?? none
  const corrected = r.corrected ?? none
  const added = r.added ?? none
  return [
    { label: 'This dashboard (duplicates kept once)', ac: r.imported.units_ac, dc: r.imported.units_dc },
    { label: `Duplicate rows counted again (${formatInt(r.duplicates.rows)})`, ac: r.duplicates.units_ac, dc: r.duplicates.units_dc },
    ...(excluded.rows > 0 ? [{ label: `Rows left out by an admin, counted again (${formatInt(excluded.rows)})`, ac: excluded.units_ac, dc: excluded.units_dc }] : []),
    ...(corrected.rows > 0 ? [{ label: `Rows corrected by an admin, as exported (${formatInt(corrected.rows)})`, ac: corrected.units_ac, dc: corrected.units_dc }] : []),
    ...(added.rows > 0 ? [{ label: `Rows added by an admin, not in the export (${formatInt(added.rows)})`, ac: -added.units_ac, dc: -added.units_dc }] : []),
    {
      label: 'Every row, as in the source report',
      ac: r.imported.units_ac + r.duplicates.units_ac + excluded.units_ac + corrected.units_ac - added.units_ac,
      dc: r.imported.units_dc + r.duplicates.units_dc + excluded.units_dc + corrected.units_dc - added.units_dc,
    },
  ]
})
const reconcileColumns: TableColumn<ReconcileRow>[] = [
  { accessorKey: 'label', header: '' },
  { accessorKey: 'ac', header: 'AC units', cell: ({ row }) => formatInt(row.original.ac) },
  { accessorKey: 'dc', header: 'DC units', cell: ({ row }) => formatInt(row.original.dc) },
  { id: 'total', header: 'All units', cell: ({ row }) => formatInt(row.original.ac + row.original.dc) },
]
const groups = computed(() => ruleGroups(dq.value?.rules ?? []))

const issueRange = computed(() => {
  const m = issues.data.value?.meta
  if (!m || m.total === 0) return ''
  const from = (m.current_page - 1) * m.per_page + 1
  const to = Math.min(m.current_page * m.per_page, m.total)
  return `${formatInt(from)}–${formatInt(to)} of ${formatInt(m.total)} issues`
})

const issueRows = computed(() => issues.data.value?.data ?? [])
const issueMeta = computed(() => issues.data.value?.meta)

const codeItems = computed(() => (dq.value?.rules ?? []).map(r => ({
  label: FLAGS[r.code]?.label ?? r.code,
  value: r.code,
  description: `${formatInt(r.rows)} rows`,
})))

const page = computed({
  get: () => filter.value.page,
  set: (value: number) => setFilter(filter.value.code, value),
})

const issueColumns: TableColumn<Issue>[] = [
  { accessorKey: 'source_row', header: 'Excel row' },
  { accessorKey: 'code', header: 'Rule' },
  { accessorKey: 'message', header: 'What was found' },
  { id: 'site', header: 'Site' },
]

function showRule(code: FlagCode) {
  setFilter(code)
  nextTick(() => document.getElementById('issues')?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
}
</script>

<template>
  <UContainer class="py-6 space-y-5">
    <PageHeader
      title="Data Quality"
      description="What the import found in the licence export, what it fixed, and what is still flagged."
    />

    <UAlert
      v-if="summary.error.value || issues.error.value"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The data could not be loaded"
      description="The API did not respond. It may be waking up from idle; reload the page in a few seconds."
    />

    <UAlert
      v-else-if="summary.status.value === 'success' && !hasData"
      color="neutral"
      variant="subtle"
      icon="i-lucide-database"
      title="No data yet"
      description="No licence export has been imported yet."
    />

    <template v-if="dq && totals && hasData">
      <section
        aria-label="Key figures"
        class="reveal-stagger grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-5"
      >
        <KpiTile
          icon="i-lucide-heart-pulse"
          label="Data Health Score"
          :value="dq.health_score === null ? '—' : `${dq.health_score.toFixed(1)}`"
          detail="out of 100: share of source rows with no open issue"
        />
        <KpiTile
          icon="i-lucide-file-spreadsheet"
          label="Rows read"
          :value="formatInt(dq.rows_read)"
          detail="in the Excel export"
        />
        <KpiTile
          icon="i-lucide-database"
          label="Rows imported"
          :value="formatInt(dq.rows_imported)"
          :detail="`${formatInt(totals.removed)} exact duplicates removed`"
        />
        <KpiTile
          icon="i-lucide-circle-alert"
          label="Open issues"
          :value="formatInt(totals.flagged)"
          detail="still flagged; they lower the score"
        />
        <KpiTile
          icon="i-lucide-wrench"
          label="Fixed on import"
          :value="formatInt(totals.fixed)"
          detail="repaired; they do not lower the score"
        />
      </section>

      <UCard
        v-if="dq.reconciliation?.duplicates.rows"
        as="section"
        aria-labelledby="reconcile-heading"
        data-testid="reconciliation"
      >
        <h2
          id="reconcile-heading"
          class="flex items-center gap-2 font-semibold text-highlighted"
        >
          <UIcon
            name="i-lucide-scale"
            class="size-5 shrink-0 text-primary"
            aria-hidden="true"
          />
          Why the totals differ from the Energy Commission's own report
        </h2>
        <p class="mt-2 text-sm text-muted">
          The Energy Commission's public report adds up every row of the register. {{ formatInt(dq.reconciliation.duplicates.rows) }}
          rows repeat an earlier row exactly (only the running number BIL. differs), so their chargers are counted twice
          there. With <strong>Original data</strong> (the default setting of the Data switch at the top of Overview, Sites, Map and Charts) the dashboard counts them the same way, so its totals
          equal the report's; with <strong>Cleaned data</strong> it keeps one of each. The Exact duplicate rule below lists them.
        </p>
        <UTable
          class="mt-3"
          :data="reconcileRows"
          :columns="reconcileColumns"
        />
      </UCard>

      <UCard
        as="section"
        aria-labelledby="rules-heading"
      >
        <template #header>
          <h2
            id="rules-heading"
            class="flex items-center gap-2 font-semibold text-highlighted"
          >
            <UIcon
              name="i-lucide-list-checks"
              class="size-5 shrink-0 text-primary"
              aria-hidden="true"
            />
            Rows affected by each cleaning rule
          </h2>
          <p class="mt-1 text-sm text-muted">
            A row can be counted by more than one rule. Select a rule to list its rows.
          </p>
        </template>

        <!-- Still flagged (amber) and fixed during import (green) sit in their own panels, each with its total. -->
        <div class="grid gap-4 lg:grid-cols-2">
          <section
            v-for="group in [
              { key: 'flagged', title: 'Still flagged', note: 'Open issues: they lower the Health Score.', icon: 'i-lucide-triangle-alert', rules: groups.flagged, panel: 'border-warning/40 bg-warning/5', text: 'text-warning', bar: 'var(--ui-warning)' },
              { key: 'fixed', title: 'Fixed during import', note: 'Repaired by the import; they do not lower the score.', icon: 'i-lucide-wrench', rules: groups.fixed, panel: 'border-success/40 bg-success/5', text: 'text-success', bar: 'var(--ui-success)' },
            ]"
            :key="group.key"
            class="rounded-lg border p-3 sm:p-4"
            :class="group.panel"
            :aria-labelledby="`rules-${group.key}`"
            :data-testid="`rules-${group.key}`"
          >
            <h3
              :id="`rules-${group.key}`"
              class="flex items-center gap-2 text-sm font-semibold"
              :class="group.text"
            >
              <UIcon
                :name="group.icon"
                class="size-4"
                aria-hidden="true"
              />
              {{ group.title }}
              <UBadge
                :color="group.key === 'flagged' ? 'warning' : 'success'"
                variant="subtle"
                size="sm"
                class="ms-auto tabular-nums"
              >
                {{ formatInt(group.rules.reduce((n, r) => n + r.rows, 0)) }} rows
              </UBadge>
            </h3>
            <p class="mt-1 mb-3 text-xs text-muted">
              {{ group.note }}
            </p>
            <ul class="space-y-1">
              <li
                v-for="rule in group.rules"
                :key="rule.code"
                data-testid="rule"
              >
                <button
                  type="button"
                  class="w-full rounded-md px-2 py-2 text-left hover:bg-default/70 focus-visible:outline-2 focus-visible:outline-primary"
                  :class="filter.code === rule.code ? 'bg-default ring ring-default' : ''"
                  :aria-pressed="filter.code === rule.code"
                  @click="showRule(rule.code)"
                >
                  <span class="flex items-baseline justify-between gap-3 text-sm">
                    <span class="font-medium text-default">{{ FLAGS[rule.code]?.label ?? rule.code }}</span>
                    <span class="tabular-nums text-highlighted">{{ formatInt(rule.rows) }}</span>
                  </span>
                  <span
                    class="mt-1 block h-1.5 rounded-full"
                    :style="{ width: `${Math.max(rule.pct, 0.5)}%`, backgroundColor: group.bar }"
                    aria-hidden="true"
                  />
                  <span class="mt-1 block text-xs text-muted">{{ rule.description }}</span>
                </button>
              </li>
            </ul>
          </section>
        </div>
      </UCard>

      <UCard
        id="issues"
        as="section"
        aria-labelledby="issues-heading"
        :ui="{ body: 'p-0 sm:p-0', header: 'flex flex-wrap items-end justify-between gap-4' }"
      >
        <template #header>
          <div>
            <h2
              id="issues-heading"
              class="flex items-center gap-2 font-semibold text-highlighted"
            >
              <UIcon
                name="i-lucide-flag"
                class="size-5 shrink-0 text-primary"
                aria-hidden="true"
              />
              Issue records
            </h2>
            <p class="mt-1 text-sm text-muted">
              Every issue the import recorded, in Excel row order.
            </p>
          </div>
          <USelectMenu
            :model-value="filter.code || undefined"
            :items="codeItems"
            value-key="value"
            :search-input="false"
            placeholder="All rules"
            aria-label="Rule"
            clear
            class="w-full sm:w-64"
            @update:model-value="(v: FlagCode | null) => setFilter(v ?? '')"
          />
        </template>

        <UTable
          :data="issueRows"
          :columns="issueColumns"
          :loading="issues.status.value === 'pending'"
          sticky="header"
          class="max-h-[70vh]"
          :ui="{ thead: 'bg-default', td: 'align-top' }"
        >
          <template #source_row-cell="{ row }">
            <span class="tabular-nums">{{ row.original.source_row }}</span>
          </template>
          <template #code-cell="{ row }">
            <UBadge
              :color="FLAGS[row.original.code]?.fixed ? 'success' : 'warning'"
              variant="subtle"
              size="sm"
              :icon="FLAGS[row.original.code]?.fixed ? 'i-lucide-wrench' : 'i-lucide-triangle-alert'"
              class="whitespace-nowrap"
            >
              {{ FLAGS[row.original.code]?.label ?? row.original.code }}
            </UBadge>
          </template>
          <template #message-cell="{ row }">
            <span class="block min-w-64 max-w-xl whitespace-normal">{{ row.original.message }}</span>
          </template>
          <template #site-cell="{ row }">
            <template v-if="row.original.site">
              <ULink
                :to="{ path: '/explorer', query: { q: row.original.site.licence_no } }"
                class="font-mono text-xs underline whitespace-nowrap"
              >
                {{ row.original.site.licence_no }}
              </ULink>
              <span class="block text-xs text-muted min-w-48 max-w-72 whitespace-normal">
                {{ row.original.site.holder_name }} · {{ titleCase(row.original.site.state) }}
              </span>
            </template>
            <span
              v-else
              class="text-sm text-muted"
            >Not imported</span>
          </template>
          <template #empty>
            <p class="py-8 text-center text-muted">
              No issues for this rule.
            </p>
          </template>
        </UTable>

        <template
          v-if="issueMeta && issueMeta.total > 0"
          #footer
        >
          <div class="flex flex-wrap items-center justify-between gap-3">
            <p
              class="text-sm text-muted"
              data-testid="issue-range"
              aria-live="polite"
            >
              {{ issueRange }}
            </p>
            <UPagination
              v-model:page="page"
              aria-label="Issue record pages"
              :total="issueMeta.total"
              :items-per-page="issueMeta.per_page"
              :sibling-count="1"
              show-edges
            />
          </div>
        </template>
      </UCard>
    </template>
  </UContainer>
</template>
