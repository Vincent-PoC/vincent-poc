<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { AdminAccount } from '~/types/api'

useHead({ title: 'Users · EVCS Licensees', meta: [{ name: 'robots', content: 'noindex' }] })

const { session, isOwner, request } = useAdmin()

// Main admin only: without a session, or as another admin, go to the Import page.
watch([() => session.value, isOwner], ([s, owner]) => {
  if (!s || (s.user.role && !owner)) navigateTo('/admin')
}, { immediate: true })

const users = ref<AdminAccount[]>([])
const loading = ref(false)
const error = ref('')
const notice = ref('')

async function load() {
  if (!session.value) return
  loading.value = true
  error.value = ''
  try {
    users.value = (await request<{ data: AdminAccount[] }>('/api/admin/users')).data
  }
  catch (e) {
    error.value = apiErrorMessage(e)
  }
  finally {
    loading.value = false
  }
}
watch(() => session.value?.token, load, { immediate: true })

const columns: TableColumn<AdminAccount>[] = [
  { accessorKey: 'name', header: 'Name' },
  { accessorKey: 'email', header: 'Email' },
  { accessorKey: 'role', header: 'Access' },
  { id: 'status', header: 'Status' },
  { accessorKey: 'created_at', header: 'Added', cell: ({ row }) => (row.original.created_at ? formatDateTime(row.original.created_at) : '—') },
  { id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Actions') },
]

// Add an admin.
const addOpen = ref(false)
const addForm = reactive({ name: '', email: '', password: '' })
const addError = ref('')
const adding = ref(false)

function openAdd() {
  Object.assign(addForm, { name: '', email: '', password: '' })
  addError.value = ''
  addOpen.value = true
}

async function saveAdd() {
  adding.value = true
  addError.value = ''
  try {
    const created = (await request<{ data: AdminAccount }>('/api/admin/users', { method: 'POST', body: { ...addForm } })).data
    addOpen.value = false
    notice.value = `${created.name} can now log in as ${created.email}. Give them the password yourself.`
    await load()
  }
  catch (e) {
    addError.value = apiErrorMessage(e)
  }
  finally {
    adding.value = false
  }
}

// Set a new password.
const resetting = ref<AdminAccount | null>(null)
const resetOpen = ref(false)
const newPassword = ref('')
const resetError = ref('')
const savingReset = ref(false)

function openReset(user: AdminAccount) {
  resetting.value = user
  newPassword.value = ''
  resetError.value = ''
  resetOpen.value = true
}

async function saveReset() {
  if (!resetting.value) return
  savingReset.value = true
  resetError.value = ''
  try {
    await request(`/api/admin/users/${resetting.value.id}`, { method: 'PATCH', body: { password: newPassword.value } })
    resetOpen.value = false
    notice.value = `New password set for ${resetting.value.name}. They were signed out everywhere.`
    await load()
  }
  catch (e) {
    resetError.value = apiErrorMessage(e)
  }
  finally {
    savingReset.value = false
  }
}

// Disable or enable.
const toggling = ref<number | null>(null)

async function setDisabled(user: AdminAccount, disabled: boolean) {
  toggling.value = user.id
  error.value = ''
  try {
    await request(`/api/admin/users/${user.id}`, { method: 'PATCH', body: { disabled } })
    notice.value = disabled
      ? `${user.name} is disabled and was signed out. They cannot log in until you enable the account.`
      : `${user.name} can log in again.`
    await load()
  }
  catch (e) {
    error.value = apiErrorMessage(e)
  }
  finally {
    toggling.value = null
  }
}
</script>

<template>
  <UContainer class="py-8 space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-2xl font-semibold text-highlighted">
          Users
        </h1>
        <p class="mt-1 max-w-3xl text-muted">
          Admin accounts. Other admins can upload, correct and confirm imports, roll back and read the audit log;
          only you, the main admin, see Ops and manage accounts. Your own account is set with
          <code>ADMIN_EMAIL</code> and <code>ADMIN_PASSWORD</code> on Railway.
        </p>
      </div>
      <UButton
        icon="i-lucide-user-plus"
        label="Add admin"
        @click="openAdd"
      />
    </div>

    <UAlert
      v-if="notice"
      color="success"
      variant="subtle"
      icon="i-lucide-circle-check"
      :title="notice"
      close
      data-testid="users-notice"
      @update:open="notice = ''"
    />
    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error"
    />

    <UCard
      as="section"
      aria-labelledby="users-heading"
      :ui="{ body: 'p-0 sm:p-0' }"
    >
      <template #header>
        <h2
          id="users-heading"
          class="font-semibold text-highlighted"
        >
          Accounts
          <span class="font-normal text-muted">({{ users.length }})</span>
        </h2>
      </template>
      <div
        class="overflow-x-auto"
        tabindex="0"
        role="region"
        aria-label="Admin accounts"
      >
        <UTable
          :data="users"
          :columns="columns"
          :loading="loading"
          :ui="{ td: 'align-middle' }"
          data-testid="users-table"
        >
          <template #role-cell="{ row }">
            <UBadge
              v-if="row.original.role === 'owner'"
              color="primary"
              variant="subtle"
              icon="i-lucide-crown"
            >
              Main admin
            </UBadge>
            <span
              v-else
              class="text-muted"
            >Admin (no Ops)</span>
          </template>
          <template #status-cell="{ row }">
            <UBadge
              :color="row.original.disabled_at ? 'error' : 'success'"
              :icon="row.original.disabled_at ? 'i-lucide-user-x' : 'i-lucide-user-check'"
              variant="subtle"
            >
              {{ row.original.disabled_at ? 'Disabled' : 'Active' }}
            </UBadge>
          </template>
          <template #actions-cell="{ row }">
            <div
              v-if="row.original.role !== 'owner'"
              class="flex flex-wrap justify-end gap-2"
            >
              <UButton
                size="sm"
                color="neutral"
                variant="outline"
                icon="i-lucide-key-round"
                label="New password"
                :aria-label="`Set a new password for ${row.original.name}`"
                @click="openReset(row.original)"
              />
              <UButton
                size="sm"
                :color="row.original.disabled_at ? 'success' : 'error'"
                variant="outline"
                :icon="row.original.disabled_at ? 'i-lucide-user-check' : 'i-lucide-user-x'"
                :label="row.original.disabled_at ? 'Enable' : 'Disable'"
                :aria-label="`${row.original.disabled_at ? 'Enable' : 'Disable'} ${row.original.name}`"
                :loading="toggling === row.original.id"
                @click="setDisabled(row.original, !row.original.disabled_at)"
              />
            </div>
          </template>
        </UTable>
      </div>
    </UCard>

    <UModal
      v-model:open="addOpen"
      title="Add admin"
      description="They can do everything on the admin pages except Ops and Users. Hand the password over yourself."
    >
      <template #body>
        <form
          id="add-admin-form"
          class="space-y-4"
          @submit.prevent="saveAdd"
        >
          <UFormField
            label="Name"
            required
          >
            <UInput
              v-model="addForm.name"
              maxlength="100"
              autocomplete="off"
              class="w-full"
            />
          </UFormField>
          <UFormField
            label="Email"
            required
          >
            <UInput
              v-model="addForm.email"
              type="email"
              autocomplete="off"
              class="w-full"
            />
          </UFormField>
          <UFormField
            label="Password"
            required
            help="At least 12 characters."
          >
            <UInput
              v-model="addForm.password"
              type="password"
              autocomplete="new-password"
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
            variant="ghost"
            label="Cancel"
            @click="addOpen = false"
          />
          <UButton
            type="submit"
            form="add-admin-form"
            icon="i-lucide-user-plus"
            label="Add admin"
            :loading="adding"
          />
        </div>
      </template>
    </UModal>

    <UModal
      v-model:open="resetOpen"
      :title="resetting ? `New password for ${resetting.name}` : 'New password'"
      description="They are signed out everywhere and log in with the new password."
    >
      <template #body>
        <form
          id="reset-password-form"
          @submit.prevent="saveReset"
        >
          <UFormField
            label="New password"
            required
            help="At least 12 characters."
          >
            <UInput
              v-model="newPassword"
              type="password"
              autocomplete="new-password"
              class="w-full"
            />
          </UFormField>
        </form>
        <UAlert
          v-if="resetError"
          class="mt-4"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          :title="resetError"
        />
      </template>
      <template #footer>
        <div class="flex w-full justify-end gap-2">
          <UButton
            color="neutral"
            variant="ghost"
            label="Cancel"
            @click="resetOpen = false"
          />
          <UButton
            type="submit"
            form="reset-password-form"
            icon="i-lucide-key-round"
            label="Set password"
            :loading="savingReset"
          />
        </div>
      </template>
    </UModal>
  </UContainer>
</template>
