<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { ImportRun } from '~/types/api'

useHead({ title: 'Admin · EVCS Licensees', meta: [{ name: 'robots', content: 'noindex' }] })

const { session, login, logout, request } = useAdmin()

// Sign in
const email = ref('')
const password = ref('')
const signingIn = ref(false)
const loginError = ref('')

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
const historyError = ref('')
const loadingHistory = ref(false)

async function loadHistory() {
  if (!session.value) return
  loadingHistory.value = true
  historyError.value = ''
  try {
    history.value = (await request<{ data: ImportRun[] }>('/api/admin/imports')).data
  }
  catch (error) {
    historyError.value = apiErrorMessage(error)
  }
  finally {
    loadingHistory.value = false
  }
}

watch(() => session.value?.token, loadHistory, { immediate: true })

// Upload
const file = ref<File | null>(null)
const uploading = ref(false)
const uploadError = ref('')
const uploaded = ref<ImportRun | null>(null)

async function upload() {
  if (!file.value) return
  uploading.value = true
  uploadError.value = ''
  uploaded.value = null
  try {
    const body = new FormData()
    body.append('file', file.value)
    uploaded.value = (await request<{ data: ImportRun }>('/api/admin/imports', { method: 'POST', body })).data
    file.value = null
    // The public pages in this tab show the new import straight away.
    await refreshNuxtData()
  }
  catch (error) {
    uploadError.value = apiErrorMessage(error)
  }
  finally {
    uploading.value = false
    await loadHistory()
  }
}

function duration(run: ImportRun): string {
  if (!run.finished_at) return '—'
  const seconds = (new Date(run.finished_at).getTime() - new Date(run.started_at).getTime()) / 1000
  return seconds < 1 ? '< 1 s' : `${seconds.toFixed(0)} s`
}

const STATUS = {
  completed: { color: 'success', icon: 'i-lucide-circle-check', label: 'Completed' },
  failed: { color: 'error', icon: 'i-lucide-circle-x', label: 'Failed' },
  running: { color: 'neutral', icon: 'i-lucide-loader', label: 'Running' },
} as const

const columns: TableColumn<ImportRun>[] = [
  { accessorKey: 'id', header: '#' },
  { accessorKey: 'started_at', header: 'Started', cell: ({ row }) => formatDateTime(row.original.started_at) },
  { accessorKey: 'filename', header: 'File' },
  { accessorKey: 'status', header: 'Status' },
  { accessorKey: 'rows_read', header: 'Rows read', cell: ({ row }) => formatInt(row.original.rows_read) },
  { accessorKey: 'rows_imported', header: 'Imported', cell: ({ row }) => formatInt(row.original.rows_imported) },
  { accessorKey: 'health_score', header: 'Health', cell: ({ row }) => row.original.health_score?.toFixed(1) ?? '—' },
  { id: 'duration', header: 'Took', cell: ({ row }) => duration(row.original) },
]
</script>

<template>
  <UContainer class="py-8 space-y-6">
    <div>
      <h1 class="text-2xl font-semibold text-highlighted">
        Admin
      </h1>
      <p class="mt-1 text-muted">
        Upload a new licence export from the Energy Commission. It replaces the data on every page.
      </p>
    </div>

    <UCard
      v-if="!session"
      class="max-w-md"
      as="section"
      aria-labelledby="sign-in-heading"
    >
      <template #header>
        <h2
          id="sign-in-heading"
          class="font-semibold text-highlighted"
        >
          Sign in
        </h2>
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
          <UInput
            v-model="password"
            type="password"
            autocomplete="current-password"
            required
            class="w-full"
          />
        </UFormField>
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
          Sign in
        </UButton>
      </form>
    </UCard>

    <template v-else>
      <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-muted">
        <p data-testid="signed-in">
          Signed in as <span class="text-highlighted">{{ session.user.email }}</span>
          <template v-if="session.expires_at">
            until {{ formatDateTime(session.expires_at) }}
          </template>
        </p>
        <UButton
          color="neutral"
          variant="outline"
          icon="i-lucide-log-out"
          @click="logout"
        >
          Sign out
        </UButton>
      </div>

      <UCard
        as="section"
        aria-labelledby="upload-heading"
      >
        <template #header>
          <h2
            id="upload-heading"
            class="font-semibold text-highlighted"
          >
            Import a licence export
          </h2>
          <p class="mt-1 text-sm text-muted">
            The .xlsx export of the EVCS licence register, at most 20 MB. The import takes about 10 seconds.
            If the file is not valid, nothing changes.
          </p>
        </template>

        <form
          class="space-y-4"
          @submit.prevent="upload"
        >
          <UFileUpload
            v-model="file"
            accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
            label="Drop the Excel file here"
            description="or click to choose it"
            icon="i-lucide-file-spreadsheet"
            layout="list"
            :disabled="uploading"
            class="w-full"
            aria-label="Excel file"
          />
          <UButton
            type="submit"
            icon="i-lucide-upload"
            :loading="uploading"
            :disabled="!file"
          >
            {{ uploading ? 'Importing…' : 'Import' }}
          </UButton>
        </form>

        <UAlert
          v-if="uploadError"
          class="mt-4"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          title="The import failed"
          :description="uploadError"
          role="alert"
        />
        <UAlert
          v-if="uploaded"
          class="mt-4"
          color="success"
          variant="subtle"
          icon="i-lucide-circle-check"
          title="Import completed"
          role="status"
          data-testid="import-result"
          :description="`${formatInt(uploaded.rows_read)} rows read, ${formatInt(uploaded.rows_imported)} imported, Data Health Score ${uploaded.health_score?.toFixed(1) ?? '—'}. Visitors' browsers may keep the previous figures for up to 5 minutes.`"
        />
      </UCard>

      <UCard
        as="section"
        aria-labelledby="history-heading"
        :ui="{ body: 'p-0 sm:p-0' }"
      >
        <template #header>
          <h2
            id="history-heading"
            class="font-semibold text-highlighted"
          >
            Import history
          </h2>
          <p class="mt-1 text-sm text-muted">
            The last 50 imports, newest first. The pages show the newest completed one.
          </p>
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
          :ui="{ td: 'align-top' }"
        >
          <template #filename-cell="{ row }">
            <span class="block max-w-64 truncate">{{ row.original.filename }}</span>
            <span
              v-if="row.original.error"
              class="block max-w-80 whitespace-normal text-xs text-error"
            >{{ row.original.error }}</span>
          </template>
          <template #status-cell="{ row }">
            <UBadge
              :color="STATUS[row.original.status].color"
              :icon="STATUS[row.original.status].icon"
              variant="subtle"
            >
              {{ STATUS[row.original.status].label }}
            </UBadge>
          </template>
          <template #empty>
            <p class="py-8 text-center text-muted">
              No imports yet.
            </p>
          </template>
        </UTable>
      </UCard>
    </template>
  </UContainer>
</template>
