<script setup lang="ts">
import type { DropdownMenuItem, NavigationMenuItem } from '@nuxt/ui'

const PUBLIC_LINKS: NavigationMenuItem[] = [
  { label: 'Overview', to: '/', icon: 'i-lucide-layout-dashboard' },
  { label: 'Sites', to: '/explorer', icon: 'i-lucide-table' },
  { label: 'Map', to: '/map', icon: 'i-lucide-map' },
  { label: 'Data Quality', to: '/data-quality', icon: 'i-lucide-shield-check' },
  { label: 'Charts', to: '/charts', icon: 'i-lucide-chart-column' },
  { label: 'Ask', to: '/ask', icon: 'i-lucide-sparkles' },
  { label: 'About', to: '/about', icon: 'i-lucide-info' },
]
// Shown only to the logged-in admin.
const { session, isOwner, knowsAccess, pages, logout, refreshRole } = useAdmin()
const { count: slowRequests } = useSlowRequests()
// Logged in, the header keeps the same public pages and an account menu: who
// is logged in, the admin pages this account may open (the ones the main admin
// gave it; the Audit log and Users are the main admin's), and Log out.
const route = useRoute()
const adminPages = computed(() => {
  const list = ADMIN_PAGE_ORDER.filter(p => pages.value.includes(p))
    .map(p => ({ label: ADMIN_PAGES[p].label, to: ADMIN_PAGES[p].to, icon: ADMIN_PAGES[p].icon }))
  if (isOwner.value) {
    list.push({ label: 'Audit log', to: '/admin/audit', icon: 'i-lucide-scroll-text' })
    list.push({ label: 'Users', to: '/admin/users', icon: 'i-lucide-users' })
  }
  return list
})
const currentAdminPage = computed(() => adminPages.value.find(p => route.path === p.to || route.path === `${p.to}/`))
const passwordOpen = ref(false)
function openPassword() {
  passwordOpen.value = true
}
const accountItems = computed<DropdownMenuItem[][]>(() => {
  const account: DropdownMenuItem[] = [{ type: 'label', label: session.value?.user.name ?? '', slot: 'account' as const }]
  // The main admin's password is ADMIN_PASSWORD, set in Railway.
  if (knowsAccess.value && !isOwner.value) {
    account.push({ label: 'Change password', icon: 'i-lucide-key-round', onSelect: openPassword })
  }
  return [
    account,
    adminPages.value.map(p => ({ ...p, color: currentAdminPage.value?.to === p.to ? 'primary' as const : undefined })),
    [{ label: 'Log out', icon: 'i-lucide-log-out', onSelect: logOut }],
  ]
})
onMounted(refreshRole)

// Admins: logged out after 30 minutes without activity, warned 2 minutes before.
const { warning: idleWarning, left: idleLeft, stayLoggedIn } = useIdleLogout()

async function logOut() {
  await logout()
  await navigateTo('/')
}

// On narrow screens the nav scrolls sideways: keep the current page's tab in view.
function showActiveTab() {
  nextTick(() => document.querySelector('header [aria-current="page"]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }))
}
onMounted(showActiveTab)
watch(() => route.path, showActiveTab)
</script>

<template>
  <div class="min-h-screen flex flex-col bg-neutral-100 dark:bg-neutral-950">
    <header class="sticky top-0 z-30 border-b border-default bg-default/90 shadow-xs backdrop-blur">
      <!-- A thin brand stripe on top: the logo's green to teal. -->
      <div
        class="h-0.5 bg-gradient-to-r from-green-600 to-teal-700"
        aria-hidden="true"
      />
      <UContainer class="flex h-14 items-center gap-2 sm:gap-6">
        <NuxtLink
          to="/"
          class="flex shrink-0 items-center gap-2 font-semibold text-highlighted whitespace-nowrap"
          aria-label="EVCS Licensees, home"
        >
          <AppLogo class="size-7" />
          <span class="hidden sm:inline">EVCS Licensees</span>
        </NuxtLink>
        <UNavigationMenu
          aria-label="Main"
          :items="PUBLIC_LINKS"
          class="flex-1 min-w-0 overflow-x-auto"
          :ui="{ item: 'shrink-0', linkLabel: 'overflow-visible text-clip', linkLeadingIcon: 'hidden sm:inline-flex' }"
        />
        <div class="flex shrink-0 items-center gap-1">
          <UColorModeButton />
          <UDropdownMenu
            v-if="session"
            :items="accountItems"
            :content="{ align: 'end' }"
            :ui="{ content: 'w-64' }"
          >
            <UButton
              :color="currentAdminPage ? 'primary' : 'neutral'"
              :variant="currentAdminPage ? 'soft' : 'ghost'"
              trailing-icon="i-lucide-chevron-down"
              aria-label="Account menu"
              data-testid="account-menu"
            >
              <UAvatar
                :alt="session.user.name"
                size="xs"
              />
              <span class="hidden max-w-32 truncate sm:inline">{{ currentAdminPage?.label ?? 'Admin' }}</span>
            </UButton>
            <template #account>
              <div
                class="min-w-0 text-start"
                data-testid="signed-in"
              >
                <p class="truncate font-medium text-highlighted">
                  {{ session.user.name }}
                </p>
                <p class="truncate text-xs font-normal text-muted">
                  {{ session.user.email }}
                </p>
                <p class="text-xs font-normal text-muted">
                  {{ isOwner ? 'Main admin' : 'Admin' }}<template v-if="session.expires_at">
                    · until {{ formatDateTime(session.expires_at) }}
                  </template>
                </p>
              </div>
            </template>
          </UDropdownMenu>
          <UButton
            v-else
            to="/admin"
            color="neutral"
            variant="outline"
            icon="i-lucide-log-in"
            aria-label="Log in"
          >
            <span class="hidden sm:inline">Log in</span>
          </UButton>
        </div>
      </UContainer>
    </header>

    <div
      role="status"
      aria-live="polite"
    >
      <UContainer
        v-if="slowRequests > 0"
        class="pt-4"
      >
        <UAlert
          data-testid="waking-up"
          color="info"
          variant="subtle"
          icon="i-lucide-loader-circle"
          :ui="{ icon: 'animate-spin motion-reduce:animate-none' }"
          title="The server is waking up"
          description="It sleeps after a while without visitors. The first request can take up to half a minute; the page fills in by itself."
        />
      </UContainer>
    </div>

    <main class="flex-1 min-h-[calc(100dvh-3.5rem)]">
      <slot />
    </main>

    <DataFooter />

    <ChangePasswordModal
      v-if="session"
      v-model:open="passwordOpen"
    />

    <UModal
      :open="idleWarning"
      title="Still there?"
      :description="`You will be logged out in ${idleLeft} because nothing happened for a while.`"
      :dismissible="false"
      :close="false"
    >
      <template #footer>
        <div class="flex w-full justify-end gap-2">
          <UButton
            color="neutral"
            variant="ghost"
            label="Log out"
            @click="logOut"
          />
          <UButton
            icon="i-lucide-log-in"
            label="Stay logged in"
            data-testid="stay-logged-in"
            @click="stayLoggedIn"
          />
        </div>
      </template>
    </UModal>
  </div>
</template>
