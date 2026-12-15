<script setup lang="ts">
import type { NavigationMenuItem } from '@nuxt/ui'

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
const { session, isOwner, pages, logout, refreshRole } = useAdmin()
const { count: slowRequests } = useSlowRequests()
// Admin pages: the ones the main admin gave this account; Users is the main admin's.
const links = computed(() => {
  if (!session.value) return PUBLIC_LINKS
  const admin: NavigationMenuItem[] = ADMIN_PAGE_ORDER.filter(p => pages.value.includes(p))
    .map(p => ({ label: ADMIN_PAGES[p].label, to: ADMIN_PAGES[p].to, icon: ADMIN_PAGES[p].icon, exact: p === 'imports' }))
  if (isOwner.value) {
    admin.push({ label: 'Audit log', to: '/admin/audit', icon: 'i-lucide-scroll-text' })
    admin.push({ label: 'Users', to: '/admin/users', icon: 'i-lucide-users' })
  }
  return [...PUBLIC_LINKS, ...admin]
})
onMounted(refreshRole)

// Admins: logged out after 30 minutes without activity, warned 2 minutes before.
const { warning: idleWarning, left: idleLeft, stayLoggedIn } = useIdleLogout()

async function logOut() {
  await logout()
  await navigateTo('/')
}

// On narrow screens the nav scrolls sideways: keep the current page's tab in view.
const route = useRoute()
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
          :items="links"
          class="flex-1 min-w-0 overflow-x-auto"
          :ui="{ item: 'shrink-0', linkLabel: 'overflow-visible text-clip', linkLeadingIcon: 'hidden sm:inline-flex' }"
        />
        <div class="flex shrink-0 items-center gap-1">
          <UColorModeButton />
          <UButton
            v-if="session"
            color="neutral"
            variant="outline"
            icon="i-lucide-log-out"
            aria-label="Log out"
            @click="logOut"
          >
            <span class="hidden sm:inline">Log out</span>
          </UButton>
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
