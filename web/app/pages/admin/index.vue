<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { ImportRun, ImportRunDetail, ImportRunList } from '~/types/api'

const { session, pages, knowsAccess, login, request } = useAdmin()
// Logged out this page is the log-in page.
useHead({ title: () => `${session.value ? 'Data management' : 'Log in'} · EVCS Licensees`, meta: [{ name: 'robots', content: 'noindex' }] })
// Until the account's pages are known (an older session), assume Data management: the API decides.
const canImport = computed(() => !knowsAccess.value || pages.value.includes('imports'))

// Sign in
const email = ref('')
const password = ref('')
const signingIn = ref(false)
const loginError = ref('')
// Sent here by the idle logout (?reason=idle).
const route = useRoute()
const loggedOutIdle = computed(() => route.query.reason === 'idle')

async function signIn() {
  signingIn.value = true
  loginError.value = ''
  try {
    await login(email.value.trim(), password.value)
    password.value = ''
  }
  catch (error) {
    loginError.value = apiErrorMessage(error)
  }
  finally {
    signingIn.value = false
  }
}

// Import history
const history = ref<ImportRun[]>([])
const historyMeta = ref<ImportRunList['meta']>({ live_id: null, pending_id: null, roll_back_to_id: null, roll_back_ids: [] })
const historyError = ref('')
const loadingHistory = ref(false)
// Only the latest load may update the page: an earlier one that answers later
// would otherwise bring back a pending import that has since been replaced.
let historyLoad = 0

async function loadHistory() {
  if (!session.value || !canImport.value) return
  const load = ++historyLoad
  loadingHistory.value = true
  historyError.value = ''
  try {
    const list = await request<ImportRunList>('/api/admin/imports')
    if (load !== historyLoad) return
    history.value = list.data
    historyMeta.value = list.meta
    // An upload that was never confirmed or discarded is shown for review again.
    if (list.meta.pending_id && review.value?.id !== list.meta.pending_id) {
      const pending = (await request<{ data: ImportRunDetail }>(`/api/admin/imports/${list.meta.pending_id}`)).data
      if (load === historyLoad) review.value = pending
    }
    else if (!list.meta.pending_id) {
      review.value = null
    }
  }
  catch (error) {
    if (load === historyLoad) historyError.value = apiErrorMessage(error)
  }
  finally {
    if (load === historyLoad) loadingHistory.value = false
  }
}

watch([() => session.value?.token, canImport], loadHistory, { immediate: true })

// Upload: the file is staged and compared, then confirmed or discarded.
const file = ref<File | null>(null)
const uploading = ref(false)
const uploadError = ref('')
const review = ref<ImportRunDetail | null>(null)
const acting = ref(false)
const actionError = ref('')
const outcome = ref<{ title: string, description: string } | null>(null)
// With live data: merge the file into it (default) or replace it.
const mode = ref<'merge' | 'replace'>('merge')
const MODES = [
  { value: 'merge', label: 'Merge into the live data', description: 'Licences in the file are added or updated; live licences the file does not have are kept. For a partial export.' },
  { value: 'replace', label: 'Replace the live data', description: 'The file becomes the whole register; licences it does not have are removed. For a full export.' },
]

// A rejection is about the file it named: choosing another file, or removing it, clears it.
watch(file, () => {
  uploadError.value = ''
})

async function upload() {
  if (!file.value) return
  uploading.value = true
  uploadError.value = ''
  actionError.value = ''
  outcome.value = null
  historyLoad++
  try {
    const body = new FormData()
    body.append('file', file.value)
    if (historyMeta.value.live_id) body.append('mode', mode.value)
    review.value = (await request<{ data: ImportRunDetail }>('/api/admin/imports', { method: 'POST', body })).data
    file.value = null
  }
  catch (error) {
    uploadError.value = apiErrorMessage(error)
  }
  finally {
    uploading.value = false
    await loadHistory()
  }
}

// Update the live data: a pending copy of it, with its fixes, for licences to be changed.
const startingEdit = ref(false)
const editError = ref('')

async function startEdit() {
  startingEdit.value = true
  editError.value = ''
  actionError.value = ''
  outcome.value = null
  historyLoad++
  try {
    review.value = (await request<{ data: ImportRunDetail }>('/api/admin/imports/edit', { method: 'POST' })).data
  }
  catch (error) {
    editError.value = apiErrorMessage(error)
  }
  finally {
    startingEdit.value = false
    await loadHistory()
  }
}

// The daily check of ST's website: its "Review changes" stages that data for review below.
const stCheck = ref<{ load: () => Promise<void> } | null>(null)

async function reviewStCheck(staged: ImportRunDetail) {
  historyLoad++
  actionError.value = ''
  outcome.value = null
  review.value = staged
  await loadHistory()
}

const VISITOR_CACHE = 'Visitors\' browsers may keep the previous figures for up to 5 minutes.'

/** Runs a confirm, discard or roll-back request, then refreshes the history and the public pages in this tab. */
async function act(path: string, done: (run: ImportRun) => { title: string, description: string }, body?: Record<string, unknown>) {
  acting.value = true
  actionError.value = ''
  outcome.value = null
  try {
    const run = (await request<{ data: ImportRun }>(path, { method: 'POST', body })).data
    outcome.value = done(run)
    review.value = null
    await refreshNuxtData()
  }
  catch (error) {
    actionError.value = apiErrorMessage(error)
  }
  finally {
    acting.value = false
    await loadHistory()
    // Confirming ST's data, or rolling back, changes what the ST check compares with.
    await stCheck.value?.load()
  }
}

function confirmImport() {
  if (!review.value) return
  act(`/api/admin/imports/${review.value.id}/confirm`, run => ({
    title: `Import #${run.id} is live`,
    description: `${formatInt(run.rows_read)} licence records read, ${formatInt(run.rows_imported)} imported, Data Health Score ${run.health_score?.toFixed(1) ?? '—'}. ${VISITOR_CACHE}`,
  }))
}

function discardImport() {
  if (!review.value) return
  act(`/api/admin/imports/${review.value.id}/discard`, run => ({
    title: `Import #${run.id} discarded`,
    description: 'The live data has not changed.',
  }))
}

// Roll back to any kept earlier import (the last 5 confirmed ones are kept).
const rollBackOpen = ref(false)
const rollBackTo = ref<number | null>(null)
const rolledBackBy = computed(() => history.value
  .filter(run => run.status === 'completed' && rollBackTo.value !== null && run.id > rollBackTo.value)
  .map(run => `#${run.id}`))

function openRollBack(id: number) {
  rollBackTo.value = id
  rollBackOpen.value = true
}

function rollBack() {
  if (rollBackTo.value === null) return
  rollBackOpen.value = false
  act('/api/admin/imports/rollback', run => ({
    title: `Import #${run.id} is live again`,
    description: `The pages show the data from ${run.filename} again. ${VISITOR_CACHE}`,
  }), { to: rollBackTo.value })
}

// The kept uploaded file (Excel or CSV) of an import, fetched with the admin token and saved.
const downloading = ref<number | null>(null)

async function downloadFile(run: ImportRun) {
  downloading.value = run.id
  historyError.value = ''
  try {
    const blob = await request<Blob>(`/api/admin/imports/${run.id}/file`, { responseType: 'blob' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = run.filename
    link.click()
    URL.revokeObjectURL(url)
  }
  catch (error) {
    historyError.value = apiErrorMessage(error)
  }
  finally {
    downloading.value = null
  }
}

function duration(run: ImportRun): string {
  if (!run.finished_at) return '—'
  const seconds = (new Date(run.finished_at).getTime() - new Date(run.started_at).getTime()) / 1000
  return seconds < 1 ? '< 1 s' : `${seconds.toFixed(0)} s`
}

const columns: TableColumn<ImportRun>[] = [
  { accessorKey: 'id', header: '#' },
  { accessorKey: 'started_at', header: 'Started', cell: ({ row }) => formatDateTime(row.original.started_at) },
  { accessorKey: 'filename', header: 'File' },
  { accessorKey: 'status', header: 'Status' },
  { accessorKey: 'rows_read', header: 'Records read', cell: ({ row }) => formatInt(row.original.rows_read) },
  { accessorKey: 'rows_imported', header: 'Imported', cell: ({ row }) => formatInt(row.original.rows_imported) },
  { accessorKey: 'health_score', header: 'Health', cell: ({ row }) => row.original.health_score?.toFixed(1) ?? '—' },
  { id: 'duration', header: 'Took', cell: ({ row }) => duration(row.original) },
  { id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Actions') },
]
</script>

<template>
  <UContainer
    v-if="!session"
    class="flex min-h-[70vh] items-center justify-center py-8"
  >
    <!-- Logged out: the log-in card alone, centred on the page. -->
    <UCard
      class="w-full max-w-sm"
      as="section"
      aria-labelledby="sign-in-heading"
    >
      <template #header>
        <div class="text-center">
          <AppLogo class="mx-auto size-10" />
          <h1
            id="sign-in-heading"
            class="mt-3 text-xl font-semibold text-highlighted"
          >
            Log in
          </h1>
          <p class="mt-1 text-sm text-muted">
            For the dashboard admin only.
          </p>
        </div>
      </template>
      <form
        class="space-y-4"
        @submit.prevent="signIn"
      >
        <UFormField
          label="Email"
          name="email"
        >
          <UInput
            v-model="email"
            type="email"
            autocomplete="username"
            required
            class="w-full"
          />
        </UFormField>
        <UFormField
          label="Password"
          name="password"
        >
          <PasswordInput
            v-model="password"
            autocomplete="current-password"
            required
          />
        </UFormField>
        <UAlert
          v-if="loggedOutIdle && !loginError"
          color="info"
          variant="subtle"
          icon="i-lucide-clock"
          title="You were logged out after 30 minutes without activity."
          data-testid="idle-logged-out"
        />
        <UAlert
          v-if="loginError"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          :title="loginError"
          role="alert"
        />
        <UButton
          type="submit"
          :loading="signingIn"
          block
        >
          Log in
        </UButton>
      </form>
    </UCard>
  </UContainer>

  <UContainer
    v-else
    class="py-6 space-y-5"
  >
    <PageHeader
      title="Data management"
      description="Upload a new licence export from the Energy Commission, or correct, leave out or add licences in the live data. You review every change against the live data before it reaches the pages."
    />

    <UCard
      v-if="!canImport"
      as="section"
      data-testid="no-import-access"
    >
      <p class="text-highlighted">
        You have not been given the Data management page.
      </p>
      <p
        v-if="pages.length"
        class="mt-2 text-muted"
      >
        You can open:
      </p>
      <p
        v-else
        class="mt-2 text-muted"
      >
        You have no admin pages yet. Ask the main admin, or an admin who has Users, to give you access.
      </p>
      <div
        v-if="pages.length"
        class="mt-3 flex flex-wrap gap-2"
      >
        <UButton
          v-for="page in pages"
          :key="page"
          :to="ADMIN_PAGES[page].to"
          :icon="ADMIN_PAGES[page].icon"
          :label="ADMIN_PAGES[page].label"
          color="neutral"
          variant="outline"
        />
      </div>
    </UCard>

    <template v-else>
      <StCheckCard
        ref="stCheck"
        :blocked="!!review || uploading || acting || startingEdit"
        @reviewed="reviewStCheck"
      />

      <UCard
        as="section"
        aria-labelledby="upload-heading"
      >
        <template #header>
          <h2
            id="upload-heading"
            class="flex items-center gap-2 font-semibold text-highlighted"
          >
            <UIcon
              name="i-lucide-upload"
              class="size-5 shrink-0 text-primary"
              aria-hidden="true"
            />
            Upload a licence export
          </h2>
          <p class="mt-1 text-sm text-muted">
            The export of the EVCS licence register, as Excel (.xlsx) or CSV, at most 20 MB. Reading and checking it takes about 10 seconds.
            Nothing changes until you confirm it below.
          </p>
        </template>

        <URadioGroup
          v-if="historyMeta.live_id"
          v-model="mode"
          :items="MODES"
          :disabled="uploading"
          class="mb-4"
          legend="How the file is used"
          orientation="horizontal"
          variant="card"
          :ui="{ fieldset: 'flex-col sm:flex-row', item: 'flex-1' }"
          data-testid="import-mode"
        />
        <!-- One row: a low drop area (icon and text side by side) with the button beside it. -->
        <form
          class="flex flex-col gap-3 sm:flex-row sm:items-start"
          @submit.prevent="upload"
        >
          <UFileUpload
            v-model="file"
            accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
            label="Drop the Excel or CSV file here"
            description="or click to choose it"
            icon="i-lucide-file-spreadsheet"
            layout="list"
            :disabled="uploading"
            class="w-full sm:flex-1"
            :ui="{ base: 'px-3 py-2', avatar: 'size-7', wrapper: 'flex-row flex-wrap justify-start gap-x-2 gap-y-0 px-0 py-0 text-start', label: 'mt-0', description: 'mt-0' }"
            aria-label="Excel or CSV file"
          />
          <UButton
            class="shrink-0 sm:mt-0.5"
            type="submit"
            icon="i-lucide-upload"
            :loading="uploading"
            :disabled="!file"
          >
            {{ uploading ? 'Checking…' : 'Upload and check' }}
          </UButton>
        </form>

        <div
          v-if="historyMeta.live_id"
          class="mt-6 border-t border-default pt-4"
        >
          <h3 class="text-sm font-semibold text-highlighted">
            Update the live data
          </h3>
          <p class="mt-1 text-sm text-muted">
            Correct, leave out or add a licence without a new export. A copy of the live data opens for review below;
            nothing changes until you make it live. The next upload keeps these changes for licences the Energy Commission has not changed.
          </p>
          <UButton
            class="mt-3"
            icon="i-lucide-file-pen"
            color="neutral"
            variant="outline"
            :loading="startingEdit"
            :disabled="!!review || uploading || acting"
            data-testid="edit-live"
            @click="startEdit"
          >
            {{ startingEdit ? 'Opening…' : 'Start an update' }}
          </UButton>
          <p
            v-if="review"
            class="mt-2 text-xs text-muted"
          >
            Import or discard the one under review first.
          </p>
          <UAlert
            v-if="editError"
            class="mt-3"
            color="error"
            variant="subtle"
            icon="i-lucide-circle-alert"
            title="The live data could not be opened for editing"
            :description="editError"
            role="alert"
          />
        </div>

        <UAlert
          v-if="uploadError"
          class="mt-4"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          title="The file was not accepted"
          :description="uploadError"
          role="alert"
        />
        <UAlert
          v-if="outcome"
          class="mt-4"
          color="success"
          variant="subtle"
          icon="i-lucide-circle-check"
          :title="outcome.title"
          :description="outcome.description"
          role="status"
          data-testid="import-result"
        />
        <UAlert
          v-if="actionError"
          class="mt-4"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          title="That did not work"
          :description="actionError"
          role="alert"
        />
      </UCard>

      <ImportReview
        v-if="review"
        :run="review"
        :busy="acting"
        @confirm="confirmImport"
        @discard="discardImport"
        @updated="review = $event"
      />

      <UCard
        as="section"
        aria-labelledby="history-heading"
        :ui="{ body: 'p-0 sm:p-0' }"
      >
        <template #header>
          <h2
            id="history-heading"
            class="flex items-center gap-2 font-semibold text-highlighted"
          >
            <UIcon
              name="i-lucide-history"
              class="size-5 shrink-0 text-primary"
              aria-hidden="true"
            />
            Import history
          </h2>
          <div class="mt-1 flex flex-wrap items-start justify-between gap-3">
            <p class="text-sm text-muted">
              The last 50 imports, newest first. The pages show the one marked Live. The last 5 confirmed imports keep
              their uploaded file to download, and you can roll back to any of them.
            </p>
            <UButton
              v-if="historyMeta.roll_back_to_id"
              icon="i-lucide-undo-2"
              color="neutral"
              variant="outline"
              size="sm"
              :disabled="acting"
              data-testid="roll-back"
              @click="openRollBack(historyMeta.roll_back_to_id)"
            >
              Roll back to import #{{ historyMeta.roll_back_to_id }}
            </UButton>
          </div>
        </template>
        <UAlert
          v-if="historyError"
          class="m-4"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          :title="historyError"
        />
        <UTable
          :data="history"
          :columns="columns"
          :loading="loadingHistory"
          sticky="header"
          class="max-h-[60vh]"
          tabindex="0"
          aria-label="Import history table"
          :ui="{ td: 'align-top', thead: 'bg-default' }"
        >
          <template #filename-cell="{ row }">
            <span class="block max-w-64 truncate">{{ row.original.filename }}</span>
            <span
              v-if="row.original.edit_of"
              class="block text-xs text-muted"
            >Update of #{{ row.original.edit_of }}</span>
            <span
              v-if="row.original.error"
              class="block max-w-80 whitespace-normal text-xs text-error"
            >{{ row.original.error }}</span>
          </template>
          <template #status-cell="{ row }">
            <div class="flex flex-wrap gap-1">
              <UBadge
                :color="IMPORT_STATUS[row.original.status].color"
                :icon="IMPORT_STATUS[row.original.status].icon"
                variant="subtle"
              >
                {{ IMPORT_STATUS[row.original.status].label }}
              </UBadge>
              <UBadge
                v-if="row.original.id === historyMeta.live_id"
                color="primary"
                icon="i-lucide-radio"
              >
                Live
              </UBadge>
            </div>
          </template>
          <template #actions-cell="{ row }">
            <div class="flex flex-wrap justify-end gap-2">
              <UButton
                v-if="row.original.has_file"
                size="xs"
                color="primary"
                variant="outline"
                icon="i-lucide-download"
                label="File"
                :aria-label="`Download the uploaded file of import #${row.original.id}`"
                :loading="downloading === row.original.id"
                @click="downloadFile(row.original)"
              />
              <UButton
                v-if="historyMeta.roll_back_ids.includes(row.original.id)"
                size="xs"
                color="neutral"
                variant="outline"
                icon="i-lucide-undo-2"
                label="Roll back here"
                :aria-label="`Roll back to import #${row.original.id}`"
                :disabled="acting"
                @click="openRollBack(row.original.id)"
              />
            </div>
          </template>
          <template #empty>
            <p class="py-8 text-center text-muted">
              No imports yet.
            </p>
          </template>
        </UTable>
      </UCard>
      <UModal
        v-model:open="rollBackOpen"
        title="Roll back the live data?"
        :description="`The pages will show import #${rollBackTo} again. ${rolledBackBy.length === 1 ? `Import ${rolledBackBy[0]} is` : `Imports ${rolledBackBy.join(', ')} are`} marked rolled back; to use one again, download its file and upload it again.`"
      >
        <template #footer>
          <div class="flex gap-3">
            <UButton
              icon="i-lucide-undo-2"
              data-testid="roll-back-confirm"
              @click="rollBack"
            >
              Roll back
            </UButton>
            <UButton
              color="neutral"
              variant="outline"
              @click="rollBackOpen = false"
            >
              Cancel
            </UButton>
          </div>
        </template>
      </UModal>
    </template>
  </UContainer>
</template>
