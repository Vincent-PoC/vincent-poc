<script setup lang="ts">
import type { ImportRowEntry, ImportRowField, ImportRowsMeta, ImportRunDetail } from '~/types/api'

/**
 * The licences of a pending import: all of them by default, filtered by issue,
 * or found by licence number or holder. An admin corrects one (the cleaning
 * rules run on it again), leaves it out, or adds a licence that is not in the
 * export, before it goes live. (The API calls each entry a row: one line of
 * the export, so a licence with two sites has two.)
 */
const props = defineProps<{ importId: number, busy: boolean }>()
const emit = defineEmits<{ updated: [run: ImportRunDetail] }>()

const { request } = useAdmin()

const filter = ref<RowFilter>('all')
// A search finds any licence of the import, issues or not.
const search = ref('')
const q = ref('')
let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    q.value = value.trim()
  }, 300)
})
onBeforeUnmount(() => clearTimeout(searchTimer))
const page = ref(1)
const rows = ref<ImportRowEntry[]>([])
const meta = ref<ImportRowsMeta | null>(null)
const loading = ref(false)
const error = ref('')
let latest = 0

async function load() {
  const ticket = ++latest
  loading.value = true
  error.value = ''
  const query = new URLSearchParams({ page: String(page.value) })
  if (q.value) query.set('q', q.value)
  else if (filter.value === 'all') query.set('show', 'all')
  else if (filter.value !== 'flagged') query.set('code', filter.value)
  try {
    const result = await request<{ data: ImportRowEntry[], meta: ImportRowsMeta }>(`/api/admin/imports/${props.importId}/rows?${query}`)
    if (ticket !== latest) return
    rows.value = result.data
    meta.value = result.meta
  }
  catch (e) {
    if (ticket === latest) error.value = apiErrorMessage(e)
  }
  finally {
    if (ticket === latest) loading.value = false
  }
}
watch([filter, q], () => {
  page.value = 1
})
watch([() => props.importId, filter, q, page], load, { immediate: true })

// Correct a row
const editing = ref<ImportRowEntry | null>(null)
const form = reactive({} as Record<ImportRowField, string>)
const saving = ref(false)
const formError = ref('')
const changes = computed(() => (editing.value?.values ? changedValues(editing.value.values, form) : {}))

/** The licence number of an entry, also for one that was left out. */
function licenceOf(entry: ImportRowEntry): string {
  const excluded = entry.issues.find(i => i.code === 'row_excluded')?.context?.licence_no
  return entry.site?.licence_no ?? (typeof excluded === 'string' ? excluded : `entry ${entry.source_row}`)
}

// Entering the chargers as numbers fills in the AC and DC units and the capacity.
function fillTotals(target: Record<ImportRowField, string>, totals: { ac: number, dc: number, kw: number }) {
  target.units_ac = String(totals.ac)
  target.units_dc = String(totals.dc)
  target.capacity_kw = String(totals.kw)
}

function openFix(entry: ImportRowEntry) {
  if (!entry.values) return
  editing.value = entry
  formError.value = ''
  for (const field of ROW_FIELD_ORDER) form[field] = entry.values[field] ?? ''
}

async function saveFix() {
  if (!editing.value || Object.keys(changes.value).length === 0) return
  saving.value = true
  formError.value = ''
  try {
    const result = await request<{ data: { import: ImportRunDetail } }>(
      `/api/admin/imports/${props.importId}/rows/${editing.value.source_row}`,
      { method: 'PATCH', body: changes.value },
    )
    editing.value = null
    emit('updated', result.data.import)
    await load()
  }
  catch (e) {
    formError.value = apiErrorMessage(e)
  }
  finally {
    saving.value = false
  }
}

// Leave a licence out
const excluding = ref<ImportRowEntry | null>(null)
const reason = ref('')
const excludeError = ref('')

function openExclude(entry: ImportRowEntry) {
  excluding.value = entry
  reason.value = ''
  excludeError.value = ''
}

async function saveExclude() {
  if (!excluding.value || reason.value.trim().length < 3) return
  saving.value = true
  excludeError.value = ''
  try {
    const result = await request<{ data: { import: ImportRunDetail } }>(
      `/api/admin/imports/${props.importId}/rows/${excluding.value.source_row}/exclude`,
      { method: 'POST', body: { reason: reason.value.trim() } },
    )
    excluding.value = null
    emit('updated', result.data.import)
    await load()
  }
  catch (e) {
    excludeError.value = apiErrorMessage(e)
  }
  finally {
    saving.value = false
  }
}

// Add a licence that is not in the export
const adding = ref(false)
const addForm = reactive({} as Record<ImportRowField, string>)
const addReason = ref('')
const addError = ref('')
const addReady = computed(() => addReason.value.trim().length >= 3
  && ROW_FIELD_ORDER.every(field => String(addForm[field] ?? '').trim() !== ''))

function openAdd() {
  for (const field of ROW_FIELD_ORDER) addForm[field] = ''
  addReason.value = ''
  addError.value = ''
  adding.value = true
}

async function saveAdd() {
  if (!addReady.value) return
  saving.value = true
  addError.value = ''
  const empty = Object.fromEntries(ROW_FIELD_ORDER.map(field => [field, ''])) as Record<ImportRowField, string>
  try {
    const result = await request<{ data: { import: ImportRunDetail } }>(
      `/api/admin/imports/${props.importId}/rows`,
      { method: 'POST', body: { ...changedValues(empty, addForm), reason: addReason.value.trim() } },
    )
    adding.value = false
    emit('updated', result.data.import)
    search.value = ''
    filter.value = 'row_added'
    await load()
  }
  catch (e) {
    addError.value = apiErrorMessage(e)
  }
  finally {
    saving.value = false
  }
}

const editingOpen = computed({
  get: () => editing.value !== null,
  set: (open) => {
    if (!open) editing.value = null
  },
})
const excludingOpen = computed({
  get: () => excluding.value !== null,
  set: (open) => {
    if (!open) excluding.value = null
  },
})
const editable = computed(() => meta.value?.editable ?? false)
</script>

<template>
  <section
    aria-labelledby="row-fixes-heading"
    data-testid="row-fixes"
  >
    <div class="mb-2 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h3
          id="row-fixes-heading"
          class="text-sm font-semibold text-highlighted"
        >
          {{ q ? `Licences matching “${q}”` : ROW_FILTERS.find(f => f.value === filter)?.label }}
          <span
            v-if="meta"
            class="font-normal text-muted"
          >({{ formatInt(meta.total) }})</span>
        </h3>
        <p class="text-xs text-muted">
          Correct a licence and the cleaning rules run on it again, leave it out, or add a licence that is not in the export.
          Changes are in the audit log, and the next upload applies them again to licences that have not changed.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <UInput
          v-model="search"
          size="sm"
          icon="i-lucide-search"
          placeholder="Find a licence: number or holder"
          class="w-64"
          aria-label="Find a licence by number or holder"
          data-testid="row-search"
        />
        <USelect
          v-model="filter"
          :items="ROW_FILTERS"
          size="sm"
          class="w-64"
          :disabled="!!q"
          aria-label="Show licences"
        />
        <UButton
          v-if="editable"
          size="sm"
          icon="i-lucide-plus"
          color="neutral"
          variant="outline"
          :disabled="busy || saving"
          data-testid="add-row"
          @click="openAdd"
        >
          Add a licence
        </UButton>
      </div>
    </div>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The licences could not be loaded"
      :description="error"
    />
    <p
      v-else-if="meta && meta.total === 0"
      class="text-sm text-muted"
    >
      {{ q ? 'No licence matches.' : filter === 'flagged' ? 'No licence needs attention.' : 'None.' }}
    </p>

    <ul
      v-else
      class="max-h-[60vh] divide-y divide-default overflow-y-auto rounded-md border border-default"
      :aria-busy="loading"
      :aria-label="q ? 'Licences found on this page' : 'Licences on this page'"
      tabindex="0"
      data-testid="row-fix-list"
    >
      <li
        v-for="entry in rows"
        :key="entry.source_row"
        class="flex flex-col gap-3 p-3 sm:flex-row sm:items-start sm:justify-between"
        data-testid="row-fix"
      >
        <div class="min-w-0 flex-1 space-y-1 break-words text-sm">
          <p class="font-medium text-highlighted">
            {{ licenceOf(entry) }}
            <template v-if="entry.site">
              · {{ entry.site.holder_name }}
            </template>
          </p>
          <p
            v-if="entry.site"
            class="text-xs text-muted"
          >
            {{ titleCase(entry.site.state) }}, {{ titleCase(entry.site.district) }} ·
            AC {{ entry.site.units_ac }} / DC {{ entry.site.units_dc }} · {{ formatKw(entry.site.capacity_kw) }}
          </p>
          <ul class="space-y-0.5">
            <li
              v-for="(issue, i) in entry.issues"
              :key="i"
              class="flex flex-wrap items-start gap-x-2 gap-y-0.5 text-xs"
            >
              <UBadge
                :color="FLAGS[issue.code]?.fixed ? 'neutral' : 'warning'"
                variant="subtle"
                size="sm"
                class="shrink-0"
              >
                {{ FLAGS[issue.code]?.label ?? issue.code }}
              </UBadge>
              <span class="text-toned">{{ issue.message }}</span>
            </li>
          </ul>
          <p
            v-for="line in describeFix(entry)"
            :key="line"
            class="text-xs text-muted"
          >
            {{ line }}
          </p>
        </div>
        <div
          v-if="editable && entry.values"
          class="flex shrink-0 gap-2"
        >
          <UButton
            size="xs"
            icon="i-lucide-pencil"
            color="neutral"
            variant="outline"
            :disabled="busy || saving"
            :aria-label="`Correct licence ${licenceOf(entry)}`"
            @click="openFix(entry)"
          >
            Correct
          </UButton>
          <UButton
            size="xs"
            icon="i-lucide-eye-off"
            color="neutral"
            variant="ghost"
            :disabled="busy || saving"
            :aria-label="`Leave licence ${licenceOf(entry)} out`"
            @click="openExclude(entry)"
          >
            Leave out
          </UButton>
        </div>
      </li>
    </ul>

    <div
      v-if="meta && meta.last_page > 1"
      class="mt-3 flex justify-center"
    >
      <UPagination
        v-model:page="page"
        :total="meta.total"
        :items-per-page="meta.per_page"
        size="sm"
        aria-label="Licence list pages"
      />
    </div>

    <UModal
      v-model:open="editingOpen"
      :title="editing ? `Correct licence ${licenceOf(editing)}` : 'Correct licence'"
      description="Change the values as they should read in the export. The cleaning rules run on the licence again when you save."
      :ui="{ content: 'max-w-2xl' }"
    >
      <template #body>
        <form
          v-if="editing"
          id="row-fix-form"
          class="grid grid-cols-1 gap-4 sm:grid-cols-2"
          @submit.prevent="saveFix"
        >
          <UFormField
            v-for="field in ROW_FIELD_ORDER"
            :key="field"
            :label="ROW_FIELDS[field].label"
            :hint="ROW_FIELDS[field].source"
            :help="ROW_FIELDS[field].hint"
            :class="ROW_FIELDS[field].kind === 'long' ? 'sm:col-span-2' : ''"
          >
            <ChargerSpecInput
              v-if="field === 'charger_spec'"
              v-model="form[field]"
              @totals="fillTotals(form, $event)"
            />
            <UTextarea
              v-else-if="ROW_FIELDS[field].kind === 'long'"
              v-model="form[field]"
              :rows="2"
              autoresize
              class="w-full"
            />
            <UInput
              v-else
              v-model="form[field]"
              :type="ROW_FIELDS[field].kind === 'text' ? 'text' : 'number'"
              :min="ROW_FIELDS[field].kind === 'text' ? undefined : 0"
              :step="ROW_FIELDS[field].kind === 'number' ? 'any' : undefined"
              class="w-full"
            />
          </UFormField>
        </form>
        <UAlert
          v-if="formError"
          class="mt-4"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          :title="formError"
        />
      </template>
      <template #footer>
        <div class="flex w-full flex-wrap items-center justify-between gap-3">
          <p class="text-xs text-muted">
            {{ Object.keys(changes).length === 0 ? 'Nothing changed yet.' : `${Object.keys(changes).length} field(s) changed.` }}
          </p>
          <div class="flex gap-2">
            <UButton
              color="neutral"
              variant="outline"
              @click="editing = null"
            >
              Cancel
            </UButton>
            <UButton
              type="submit"
              form="row-fix-form"
              icon="i-lucide-check"
              :loading="saving"
              :disabled="Object.keys(changes).length === 0"
            >
              Save and check again
            </UButton>
          </div>
        </div>
      </template>
    </UModal>

    <UModal
      v-model:open="adding"
      title="Add a licence"
      description="For a licence that is not in the Energy Commission export yet. The cleaning rules run on it, and the next upload adds it again until the export has its licence number."
      :ui="{ content: 'max-w-2xl' }"
    >
      <template #body>
        <form
          id="row-add-form"
          class="grid grid-cols-1 gap-4 sm:grid-cols-2"
          @submit.prevent="saveAdd"
        >
          <UFormField
            v-for="field in ROW_FIELD_ORDER"
            :key="field"
            :label="ROW_FIELDS[field].label"
            :hint="ROW_FIELDS[field].source"
            :help="ROW_FIELDS[field].hint"
            required
            :class="ROW_FIELDS[field].kind === 'long' ? 'sm:col-span-2' : ''"
          >
            <ChargerSpecInput
              v-if="field === 'charger_spec'"
              v-model="addForm[field]"
              @totals="fillTotals(addForm, $event)"
            />
            <UTextarea
              v-else-if="ROW_FIELDS[field].kind === 'long'"
              v-model="addForm[field]"
              :rows="2"
              autoresize
              class="w-full"
            />
            <UInput
              v-else
              v-model="addForm[field]"
              :type="ROW_FIELDS[field].kind === 'text' ? 'text' : 'number'"
              :min="ROW_FIELDS[field].kind === 'text' ? undefined : 0"
              :step="ROW_FIELDS[field].kind === 'number' ? 'any' : undefined"
              class="w-full"
            />
          </UFormField>
          <UFormField
            label="Reason"
            required
            help="At least 3 characters, for example: licence issued after the last export."
            class="sm:col-span-2"
          >
            <UInput
              v-model="addReason"
              maxlength="200"
              class="w-full"
            />
          </UFormField>
        </form>
        <UAlert
          v-if="addError"
          class="mt-4"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          :title="addError"
        />
      </template>
      <template #footer>
        <div class="flex w-full justify-end gap-2">
          <UButton
            color="neutral"
            variant="outline"
            @click="adding = false"
          >
            Cancel
          </UButton>
          <UButton
            type="submit"
            form="row-add-form"
            icon="i-lucide-plus"
            :loading="saving"
            :disabled="!addReady"
          >
            Add and check
          </UButton>
        </div>
      </template>
    </UModal>

    <UModal
      v-model:open="excludingOpen"
      :title="excluding ? `Leave licence ${licenceOf(excluding)} out` : 'Leave licence out'"
      description="The licence is not imported. Its values and your reason stay in the issue list and the audit log."
    >
      <template #body>
        <form
          id="row-exclude-form"
          @submit.prevent="saveExclude"
        >
          <UFormField
            label="Reason"
            required
            help="At least 3 characters, for example: test site, licence withdrawn."
          >
            <UInput
              v-model="reason"
              maxlength="200"
              class="w-full"
            />
          </UFormField>
        </form>
        <UAlert
          v-if="excludeError"
          class="mt-4"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          :title="excludeError"
        />
      </template>
      <template #footer>
        <div class="flex w-full justify-end gap-2">
          <UButton
            color="neutral"
            variant="outline"
            @click="excluding = null"
          >
            Cancel
          </UButton>
          <UButton
            type="submit"
            form="row-exclude-form"
            color="warning"
            icon="i-lucide-eye-off"
            :loading="saving"
            :disabled="reason.trim().length < 3"
          >
            Leave this licence out
          </UButton>
        </div>
      </template>
    </UModal>
  </section>
</template>
