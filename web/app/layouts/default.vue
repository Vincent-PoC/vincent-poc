<script setup lang="ts">
import type { NavigationMenuItem } from '@nuxt/ui'

const PUBLIC_LINKS: NavigationMenuItem[] = [
  { label: 'Overview', to: '/', icon: 'i-lucide-layout-dashboard' },
  { label: 'Explorer', to: '/explorer', icon: 'i-lucide-table' },
  { label: 'Map', to: '/map', icon: 'i-lucide-map' },
  { label: 'Data Quality', to: '/data-quality', icon: 'i-lucide-shield-check' },
  { label: 'Charts', to: '/charts', icon: 'i-lucide-chart-column' },
]
// Shown only to the logged-in admin.
const ADMIN_LINKS: NavigationMenuItem[] = [
  { label: 'Import', to: '/admin', icon: 'i-lucide-upload', exact: true },
  { label: 'Audit log', to: '/admin/audit', icon: 'i-lucide-scroll-text' },
]
// The main admin only.
const OWNER_LINKS: NavigationMenuItem[] = [
  { label: 'Ops', to: '/admin/ops', icon: 'i-lucide-activity' },
  { label: 'Users', to: '/admin/users', icon: 'i-lucide-users' },
]

const { session, isOwner, logout, refreshRole } = useAdmin()
const { count: slowRequests } = useSlowRequests()
const links = computed(() => {
  if (!session.value) return PUBLIC_LINKS
  return [...PUBLIC_LINKS, ...ADMIN_LINKS, ...(isOwner.value ? OWNER_LINKS : [])]
})
onMounted(refreshRole)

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
  <div class="min-h-screen flex flex-col bg-muted/40">
    <header class="border-b border-default bg-default">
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
  </div>
</template>
