<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import type { AdminAccount, AdminPage } from '~/types/api'

useHead({ title: 'Users · EVCS Licensees', meta: [{ name: 'robots', content: 'noindex' }] })

const { session, isOwner, pages, knowsAccess, request } = useAdmin()

// Only for an account given Users: without a session, or without it, go to the admin start page.
watch([() => session.value, pages, knowsAccess], ([s, given, known]) => {
  if (!s || (known && !given.includes('users'))) navigateTo('/admin')
}, { immediate: true })

/** The main admin's account is never changed here, nor one's own (Change password is for that). */
function canManage(user: AdminAccount): boolean {
  return user.role !== 'owner' && (isOwner.value || user.email !== session.value?.user.email)
}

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
  { accessorKey: 'role', header: 'Role' },
  { accessorKey: 'permissions', header: 'Pages' },
  { id: 'status', header: 'Status' },
  { accessorKey: 'created_at', header: 'Added', cell: ({ row }) => (row.original.created_at ? formatDateTime(row.original.created_at) : '—') },
  { id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Actions') },
]

// Add an admin.
const addOpen = ref(false)
const addForm = reactive<{ name: string, email: string, password: string, permissions: AdminPage[] }>({ name: '', email: '', password: '', permissions: [...DEFAULT_ADMIN_PAGES] })
const addError = ref('')
const adding = ref(false)

function openAdd() {
  Object.assign(addForm, { name: '', email: '', password: '', permissions: DEFAULT_ADMIN_PAGES.filter(p => pages.value.includes(p)) })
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

// Change the pages an admin may open: typed confirmation first.
const changingPages = ref<AdminAccount | null>(null)
const pagesOpen = ref(false)
const pagesForm = ref<AdminPage[]>([])
const confirmText = ref('')
const pagesError = ref('')
const savingPages = ref(false)
const pagesConfirmed = computed(() => confirmText.value === CONFIRM_WORD)
const pagesDirty = computed(() => !!changingPages.value && pagesChanged(changingPages.value.permissions, pagesForm.value))

function openPages(user: AdminAccount) {
  changingPages.value = user
  pagesForm.value = [...user.permissions]
  confirmText.value = ''
  pagesError.value = ''
  pagesOpen.value = true
}

async function savePages() {
  if (!changingPages.value || !pagesConfirmed.value || !pagesDirty.value) return
  savingPages.value = true
  pagesError.value = ''
  try {
    const saved = (await request<{ data: AdminAccount }>(`/api/admin/users/${changingPages.value.id}`, {
      method: 'PATCH',
      body: { permissions: pagesForm.value, confirm: confirmText.value },
    })).data
    pagesOpen.value = false
    notice.value = `${saved.name} can now open: ${describePages(saved.permissions)}. It applies from their next page load.`
    await load()
  }
  catch (e) {
    pagesError.value = apiErrorMessage(e)
  }
  finally {
    savingPages.value = false
  }
}

// Only the pages one has can be given or taken away.
const pageItems = computed(() => ADMIN_PAGE_ORDER.map(p => ({
  label: ADMIN_PAGES[p].label,
  description: pages.value.includes(p) ? ADMIN_PAGES[p].help : `${ADMIN_PAGES[p].help}. You do not have this page, so you cannot give or take it away.`,
  value: p,
  disabled: !pages.value.includes(p),
})))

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
  <UContainer class="py-6 space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="min-w-0 flex-1 basis-80">
        <h1 class="text-2xl font-semibold text-highlighted">
          Users
        </h1>
        <p class="mt-1 text-muted">
          Add admins and choose which pages each one can open: Data management, Ops, Audit log, Users.
          You can only give the pages you have yourself.
        </p>
        <p
          class="mt-1 text-sm text-muted"
          data-testid="main-admin-note"
        >
          The main admin always has every page and cannot be changed or disabled here, so the dashboard is never left without an admin.
          Its email and password are the Railway variables <code>ADMIN_EMAIL</code> and <code>ADMIN_PASSWORD</code>.
          Your own account is not changed here either: use Change password in the account menu.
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
            >Admin</span>
          </template>
          <template #permissions-cell="{ row }">
            <div
              v-if="row.original.permissions.length"
              class="flex flex-wrap gap-1"
            >
              <UBadge
                v-for="page in row.original.permissions"
                :key="page"
                color="neutral"
                variant="outline"
                :icon="ADMIN_PAGES[page].icon"
              >
                {{ ADMIN_PAGES[page].label }}
              </UBadge>
            </div>
            <span
              v-else
              class="text-muted"
            >No pages</span>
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
              v-if="canManage(row.original)"
              class="flex flex-wrap justify-end gap-2"
            >
              <UButton
                size="sm"
                color="neutral"
                variant="outline"
                icon="i-lucide-shield-check"
                label="Pages"
                :aria-label="`Change the pages ${row.original.name} can open`"
                @click="openPages(row.original)"
              />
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
      description="Choose the admin pages they can open. Hand the password over yourself."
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
            <PasswordInput
              v-model="addForm.password"
              autocomplete="new-password"
            />
          </UFormField>
          <UFormField label="Pages they can open">
            <UCheckboxGroup
              v-model="addForm.permissions"
              :items="pageItems"
              data-testid="add-pages"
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
            <PasswordInput
              v-model="newPassword"
              autocomplete="new-password"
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
    <UModal
      v-model:open="pagesOpen"
      :title="changingPages ? `Pages ${changingPages.name} can open` : 'Pages'"
      description="The change applies from their next page load. Users and the Audit log stay yours only."
    >
      <template #body>
        <form
          id="pages-form"
          class="space-y-5"
          @submit.prevent="savePages"
        >
          <UCheckboxGroup
            v-model="pagesForm"
            :items="pageItems"
            legend="Admin pages"
            data-testid="pages-choice"
          />
          <p
            v-if="changingPages"
            class="text-sm text-muted"
            data-testid="pages-summary"
          >
            {{ describePages(changingPages.permissions) }} → <span class="text-highlighted">{{ describePages(pagesForm) }}</span>
          </p>
          <UFormField
            :label="`Type ${CONFIRM_WORD} to save this change`"
            required
          >
            <UInput
              v-model="confirmText"
              autocomplete="off"
              :placeholder="CONFIRM_WORD"
              class="w-full"
              data-testid="pages-confirm"
            />
          </UFormField>
        </form>
        <UAlert
          v-if="pagesError"
          class="mt-4"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          :title="pagesError"
        />
      </template>
      <template #footer>
        <div class="flex w-full flex-wrap items-center justify-end gap-2">
          <span
            v-if="!pagesDirty"
            class="mr-auto text-sm text-muted"
          >Nothing changed yet.</span>
          <UButton
            color="neutral"
            variant="ghost"
            label="Cancel"
            @click="pagesOpen = false"
          />
          <UButton
            type="submit"
            form="pages-form"
            icon="i-lucide-shield-check"
            label="Save pages"
            :disabled="!pagesConfirmed || !pagesDirty"
            :loading="savingPages"
          />
        </div>
      </template>
    </UModal>
  </UContainer>
</template>
