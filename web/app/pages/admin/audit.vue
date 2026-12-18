<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { AuditActionCode, AuditEntry, AuditPage } from '~/types/api'

useHead({ title: 'Audit log · EVCS Licensees', meta: [{ name: 'robots', content: 'noindex' }] })

const { session, pages, knowsAccess, request } = useAdmin()

// Only for an account given the Audit log: anyone else goes to the admin start page.
watch([() => session.value, pages, knowsAccess], ([s, given, known]) => {
  if (!s || (known && !given.includes('audit'))) navigateTo('/admin')
}, { immediate: true })

const route = useRoute()
const router = useRouter()

const action = computed<AuditActionCode | 'all'>({
  get: () => (typeof route.query.action === 'string' && route.query.action in AUDIT_ACTIONS ? route.query.action as AuditActionCode : 'all'),
  set: value => router.replace({ query: value === 'all' ? {} : { action: value } }),
})
const page = ref(1)
watch(action, () => (page.value = 1))

const actionItems = computed(() => [
  { label: 'All actions', value: 'all' },
  ...Object.entries(AUDIT_ACTIONS).map(([value, a]) => ({ label: a.label, value })),
])

const data = ref<AuditPage | null>(null)
const loading = ref(false)
const error = ref('')

async function load() {
  if (!session.value) return
  loading.value = true
  error.value = ''
  try {
    const query = new URLSearchParams({ page: String(page.value) })
    if (action.value !== 'all') query.set('action', action.value)
    data.value = await request<AuditPage>(`/api/admin/audit-logs?${query}`)
  }
  catch (e) {
    error.value = apiErrorMessage(e)
  }
  finally {
    loading.value = false
  }
}
watch([() => session.value?.token, action, page], load, { immediate: true })

// The whole log (same action filter) as CSV, fetched with the admin token.
const exporting = ref(false)

async function downloadCsv() {
  exporting.value = true
  error.value = ''
  try {
    const query = action.value === 'all' ? '' : `?action=${encodeURIComponent(action.value)}`
    const blob = await request<Blob>(`/api/admin/audit-logs/export${query}`, { responseType: 'blob' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = `evcs-audit-log-${new Date().toISOString().slice(0, 10).replaceAll('-', '')}.csv`
    link.click()
    URL.revokeObjectURL(url)
    load() // the download is itself an entry
  }
  catch (e) {
    error.value = apiErrorMessage(e)
  }
  finally {
    exporting.value = false
  }
}

const columns: TableColumn<AuditEntry>[] = [
  { accessorKey: 'occurred_at', header: 'When', cell: ({ row }) => formatDateTime(row.original.occurred_at) },
  { accessorKey: 'action', header: 'Action' },
  { accessorKey: 'actor', header: 'Who' },
  { accessorKey: 'target', header: 'On', cell: ({ row }) => row.original.target ?? '—' },
  { id: 'details', header: 'Details' },
  { accessorKey: 'ip', header: 'From' },
]
</script>

<template>
  <UContainer class="py-6 space-y-5">
    <PageHeader
      title="Audit log"
      description="Every log-in (failed ones too), log-out and import action, with who did it and from which IP address. Entries cannot be changed and are kept for a year."
    />

    <UCard
      as="section"
      aria-labelledby="audit-heading"
      :ui="{ body: 'p-0 sm:p-0' }"
    >
      <template #header>
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h2
            id="audit-heading"
            class="flex items-center gap-2 font-semibold text-highlighted"
          >
            <UIcon
              name="i-lucide-scroll-text"
              class="size-5 shrink-0 text-primary"
              aria-hidden="true"
            />
            Entries
            <span
              v-if="data"
              class="font-normal text-muted"
            >({{ formatInt(data.meta.total) }})</span>
          </h2>
          <div class="flex flex-wrap items-center gap-2">
            <USelect
              v-model="action"
              :items="actionItems"
              class="w-56"
              aria-label="Action"
              data-testid="audit-action"
            />
            <UButton
              icon="i-lucide-download"
              color="primary"
              variant="outline"
              :loading="exporting"
              :disabled="!data?.meta.total"
              data-testid="audit-export"
              @click="downloadCsv"
            >
              Download CSV
            </UButton>
          </div>
        </div>
      </template>

      <UAlert
        v-if="error"
        class="m-4"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="error"
      />
      <div
        class="max-h-[70vh] overflow-auto"
        tabindex="0"
        role="region"
        aria-label="Audit log entries"
      >
        <UTable
          :data="data?.data ?? []"
          :columns="columns"
          :loading="loading"
          sticky
          :ui="{ td: 'align-top', thead: 'bg-default' }"
          data-testid="audit-table"
        >
          <template #action-cell="{ row }">
            <UBadge
              :color="AUDIT_ACTIONS[row.original.action].color"
              :icon="AUDIT_ACTIONS[row.original.action].icon"
              variant="subtle"
            >
              {{ AUDIT_ACTIONS[row.original.action].label }}
            </UBadge>
          </template>
          <template #actor-cell="{ row }">
            <span class="block max-w-56 truncate">{{ row.original.actor ?? '—' }}</span>
          </template>
          <template #details-cell="{ row }">
            <span class="block max-w-96 whitespace-normal">{{ describeDetails(row.original) || '—' }}</span>
          </template>
          <template #ip-cell="{ row }">
            <span class="block tabular-nums">{{ row.original.ip ?? '—' }}</span>
            <span
              v-if="row.original.user_agent"
              class="block text-xs text-muted"
              :title="row.original.user_agent"
            >{{ shortAgent(row.original.user_agent) }}</span>
          </template>
          <template #empty>
            <p class="py-8 text-center text-muted">
              No entries.
            </p>
          </template>
        </UTable>
      </div>
      <template
        v-if="data && data.meta.last_page > 1"
        #footer
      >
        <UPagination
          v-model:page="page"
          aria-label="Audit log pages"
          :total="data.meta.total"
          :items-per-page="data.meta.per_page"
        />
      </template>
    </UCard>
  </UContainer>
</template>
