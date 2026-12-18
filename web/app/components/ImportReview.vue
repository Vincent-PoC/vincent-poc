<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { CarriedFix, ImportRunDetail, LicenceChange, LicenceSnapshot } from '~/types/api'

const props = defineProps<{
  run: ImportRunDetail
  busy: boolean
}>()

const emit = defineEmits<{ confirm: [], discard: [], updated: [run: ImportRunDetail] }>()

// The live import's fixes, carried to this one where the row did not change.
const carried = computed(() => props.run.carried_fixes ?? null)
// A fix that was not applied can still be applied, when the admin chooses to keep it.
const { request } = useAdmin()
const applying = ref<number | null>(null)
const applyError = ref('')
async function applyAnyway(fix: CarriedFix) {
  if (fix.source_row === undefined) return
  applying.value = fix.source_row
  applyError.value = ''
  try {
    const result = await request<{ data: { import: ImportRunDetail } }>(
      `/api/admin/imports/${props.run.id}/carried/apply`,
      { method: 'POST', body: { source_row: fix.source_row } },
    )
    emit('updated', result.data.import)
  }
  catch (error) {
    applyError.value = apiErrorMessage(error)
  }
  finally {
    applying.value = null
  }
}

// An edit of the live data: a copy of the live import's rows, with its fixes.
const editOf = computed(() => props.run.edit_of ?? null)

const comparison = computed(() => props.run.comparison)
const warnings = computed(() => comparison.value?.warnings ?? [])
const firstImport = computed(() => comparison.value?.against_import_id === null)
const totals = computed(() => (comparison.value ? totalRows(comparison.value) : []))
const states = computed(() => (comparison.value ? changedStates(comparison.value) : []))

const totalColumns: TableColumn<TotalRow>[] = [
  { accessorKey: 'label', header: '' },
  { accessorKey: 'before', header: 'Live now', meta: { class: { td: 'text-right tabular-nums', th: 'text-right' } } },
  { accessorKey: 'after', header: 'New file', meta: { class: { td: 'text-right tabular-nums', th: 'text-right' } } },
  { accessorKey: 'change', header: 'Change', meta: { class: { td: 'text-right tabular-nums', th: 'text-right' } } },
]

const stateColumns: TableColumn<{ state: string, before: string, after: string, change: string }>[] = [
  { accessorKey: 'state', header: 'State', cell: ({ row }) => titleCase(row.original.state) },
  { accessorKey: 'before', header: 'Units now', meta: { class: { td: 'text-right tabular-nums', th: 'text-right' } } },
  { accessorKey: 'after', header: 'Units in new file', meta: { class: { td: 'text-right tabular-nums', th: 'text-right' } } },
  { accessorKey: 'change', header: 'Change', meta: { class: { td: 'text-right tabular-nums', th: 'text-right' } } },
]

const licenceColumns: TableColumn<LicenceSnapshot>[] = [
  { accessorKey: 'licence_no', header: 'Licence' },
  { accessorKey: 'holder_name', header: 'Holder' },
  { accessorKey: 'state', header: 'State', cell: ({ row }) => titleCase(row.original.state) },
  { accessorKey: 'units', header: 'Units', meta: { class: { td: 'text-right tabular-nums', th: 'text-right' } } },
  { accessorKey: 'capacity_kw', header: 'Capacity', cell: ({ row }) => formatKw(row.original.capacity_kw), meta: { class: { td: 'text-right tabular-nums', th: 'text-right' } } },
]

const changeColumns: TableColumn<LicenceChange>[] = [
  { accessorKey: 'licence_no', header: 'Licence' },
  { id: 'what', header: 'What changed', cell: ({ row }) => describeChange(row.original) },
]

function titleCase(value: string): string {
  return value.toLowerCase().replace(/\b\w/g, c => c.toUpperCase())
}

const lists = computed(() => {
  const c = comparison.value
  if (!c || firstImport.value) return []
  return [
    { key: 'added', title: 'New licences', total: c.licences.added, rows: c.added, columns: licenceColumns },
    { key: 'removed', title: 'Licences no longer in the file', total: c.licences.removed, rows: c.removed, columns: licenceColumns },
    { key: 'changed', title: 'Licences that changed', total: c.licences.changed, rows: c.changed, columns: changeColumns },
  ] as const
})
</script>

<template>
  <UCard
    as="section"
    aria-labelledby="review-heading"
    data-testid="import-review"
  >
    <template #header>
      <h2
        id="review-heading"
        class="flex items-center gap-2 font-semibold text-highlighted"
      >
        <UIcon
          name="i-lucide-clipboard-check"
          class="size-5 shrink-0 text-primary"
          aria-hidden="true"
        />
        <template v-if="editOf">
          Update the live data (import #{{ run.id }}, a copy of #{{ editOf }})
        </template>
        <template v-else>
          Review import #{{ run.id }}: {{ run.filename }}
        </template>
      </h2>
      <p
        class="mt-1 text-sm text-muted"
        data-testid="review-summary"
      >
        <template v-if="editOf">
          Nothing has changed yet. Earlier corrections, left-out and added licences are kept. Find a licence to correct or leave out, or add one, then make the changes live or discard them.
        </template>
        <template v-else>
          Nothing has changed yet. Check the new file against the live data, correct or leave out licences with issues if needed, then import it or discard it.
        </template>
        {{ formatInt(run.rows_read) }} licence records read, {{ formatInt(run.rows_imported) }} kept after cleaning,
        Data Health Score {{ run.health_score?.toFixed(1) ?? '—' }}.
      </p>
    </template>

    <div class="space-y-6">
      <UAlert
        v-if="!comparison"
        color="neutral"
        variant="subtle"
        icon="i-lucide-info"
        title="No comparison is available for this import."
      />
      <UAlert
        v-else-if="firstImport"
        color="neutral"
        variant="subtle"
        icon="i-lucide-info"
        title="This is the first import: there is no live data to compare with."
      />
      <UAlert
        v-else-if="warnings.length"
        color="warning"
        variant="subtle"
        icon="i-lucide-triangle-alert"
        :title="`${warnings.length} warning${warnings.length > 1 ? 's' : ''}: check that this is the right file`"
        role="alert"
        data-testid="import-warnings"
      >
        <template #description>
          <ul class="list-disc space-y-1 pl-5">
            <li
              v-for="warning in warnings"
              :key="warning.code"
            >
              {{ warning.message }}
            </li>
          </ul>
        </template>
      </UAlert>
      <UAlert
        v-else
        color="success"
        variant="subtle"
        icon="i-lucide-circle-check"
        title="No warnings: the new file is in line with the live data."
      />

      <UAlert
        v-if="run.merge"
        color="info"
        variant="subtle"
        icon="i-lucide-git-merge"
        data-testid="merge-kept"
        :title="`Merged into the live data: ${formatInt(run.merge.kept_licences)} ${run.merge.kept_licences === 1 ? 'licence' : 'licences'} not in this file kept`"
        :description="`They stay as they are in import #${run.merge.from_import}, with their corrections and left-out entries. Licences in the file replace the live entries of the same licence number. To remove a licence, leave it out below.`"
      />
      <UAlert
        v-if="carried?.applied.length"
        color="info"
        variant="subtle"
        icon="i-lucide-history"
        data-testid="carried-applied"
        :title="`${carried.applied.length} earlier ${carried.applied.length === 1 ? 'fix was' : 'fixes were'} applied again`"
      >
        <template #description>
          <p>
            These licences are the same as in import #{{ carried.from_import }}, where an admin corrected, left out or added them, so the same was done here. To change a correction, show “Corrected by admin” in the list below.
          </p>
          <ul
            class="mt-1 max-h-60 list-disc space-y-1 overflow-y-auto pl-5 pr-2"
            tabindex="0"
            aria-label="Fixes applied again"
            data-testid="carried-applied-list"
          >
            <li
              v-for="(fix, i) in carried.applied"
              :key="i"
            >
              {{ describeCarried(fix) }}<span
                v-if="fix.by_admin"
                class="text-muted"
              > (applied by an admin after the export changed it)</span>
            </li>
          </ul>
        </template>
      </UAlert>
      <UAlert
        v-if="carried?.not_applied.length"
        color="warning"
        variant="subtle"
        icon="i-lucide-git-compare"
        data-testid="carried-not-applied"
        :title="`${carried.not_applied.length} earlier ${carried.not_applied.length === 1 ? 'fix was' : 'fixes were'} not applied`"
      >
        <template #description>
          <p>The Energy Commission changed these licences, or now lists a licence an admin had added, since import #{{ carried.from_import }}, so the new data stands. Check them: keep the new data, apply the earlier fix anyway where a button offers it, or correct, leave out or add them again below.</p>
          <p
            v-if="applyError"
            class="mt-1 text-error"
            role="alert"
          >
            {{ applyError }}
          </p>
          <ul
            class="mt-1 max-h-60 list-disc space-y-1 overflow-y-auto pl-5 pr-2"
            tabindex="0"
            aria-label="Fixes not applied"
            data-testid="carried-not-applied-list"
          >
            <li
              v-for="(fix, i) in carried.not_applied"
              :key="i"
            >
              {{ describeCarried(fix) }} <span class="text-muted">({{ fix.reason }})</span>
              <UButton
                v-if="fix.source_row !== undefined && fix.kind !== 'added'"
                class="ml-1 align-baseline"
                size="xs"
                color="neutral"
                variant="outline"
                icon="i-lucide-undo-2"
                :label="fix.kind === 'excluded' ? 'Leave it out anyway' : 'Apply my fix anyway'"
                :loading="applying === fix.source_row"
                :disabled="busy || applying !== null"
                :data-testid="`apply-anyway-${fix.source_row}`"
                @click="applyAnyway(fix)"
              />
            </li>
          </ul>
        </template>
      </UAlert>

      <ImportRowFixes
        :import-id="run.id"
        :busy="busy"
        @updated="emit('updated', $event)"
      />

      <div v-if="comparison">
        <h3 class="mb-2 text-sm font-semibold text-highlighted">
          Headline numbers
        </h3>
        <UTable
          :data="totals"
          :columns="totalColumns"
          data-testid="review-totals"
        />
      </div>

      <div
        v-if="comparison && !firstImport"
        class="text-sm"
      >
        <p data-testid="review-licences">
          Licences: <strong>{{ formatInt(comparison.licences.added) }}</strong> new,
          <strong>{{ formatInt(comparison.licences.removed) }}</strong> no longer in the file,
          <strong>{{ formatInt(comparison.licences.changed) }}</strong> changed,
          {{ formatInt(comparison.licences.unchanged) }} unchanged.
        </p>
      </div>

      <details
        v-if="states.length"
        class="group"
      >
        <summary class="cursor-pointer text-sm font-semibold text-highlighted">
          Units by state ({{ states.length }} changed)
        </summary>
        <UTable
          class="mt-2 max-h-96 overflow-auto"
          sticky
          :data="states"
          :columns="stateColumns"
        />
      </details>

      <details
        v-for="list in lists"
        :key="list.key"
        :data-testid="`review-${list.key}`"
      >
        <summary class="cursor-pointer text-sm font-semibold text-highlighted">
          {{ list.title }} ({{ formatInt(list.total) }})
        </summary>
        <p
          v-if="listNote(list.rows.length, list.total)"
          class="mt-2 text-xs text-muted"
        >
          {{ listNote(list.rows.length, list.total) }}
        </p>
        <UTable
          v-if="list.total"
          class="mt-2 max-h-96 overflow-auto"
          sticky
          :data="list.rows as never[]"
          :columns="list.columns as never[]"
        />
        <p
          v-else
          class="mt-2 text-sm text-muted"
        >
          None.
        </p>
      </details>
    </div>

    <template #footer>
      <div class="flex flex-wrap gap-3">
        <UButton
          icon="i-lucide-check"
          :color="warnings.length ? 'warning' : 'primary'"
          :loading="busy"
          data-testid="confirm-import"
          @click="emit('confirm')"
        >
          {{ editOf ? 'Make these changes live' : warnings.length ? 'Import anyway' : 'Import this file' }}
        </UButton>
        <UButton
          icon="i-lucide-x"
          color="neutral"
          variant="outline"
          :disabled="busy"
          data-testid="discard-import"
          @click="emit('discard')"
        >
          Discard
        </UButton>
      </div>
    </template>
  </UCard>
</template>
