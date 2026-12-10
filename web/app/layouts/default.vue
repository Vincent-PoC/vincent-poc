<script setup lang="ts">
import type { NavigationMenuItem } from '@nuxt/ui'

const links: NavigationMenuItem[] = [
  { label: 'Overview', to: '/', icon: 'i-lucide-layout-dashboard' },
  { label: 'Explorer', to: '/explorer', icon: 'i-lucide-table' },
  { label: 'Map', to: '/map', icon: 'i-lucide-map' },
  { label: 'Data Quality', to: '/data-quality', icon: 'i-lucide-shield-check' },
]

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
          class="hidden sm:block font-semibold text-highlighted whitespace-nowrap"
        >
          EVCS Licensees
        </NuxtLink>
        <UNavigationMenu
          :items="links"
          class="flex-1 min-w-0 overflow-x-auto"
          :ui="{ item: 'shrink-0', linkLabel: 'overflow-visible text-clip', linkLeadingIcon: 'hidden sm:inline-flex' }"
        />
        <UColorModeButton />
      </UContainer>
    </header>

    <main class="flex-1">
      <slot />
    </main>

    <DataFooter />
  </div>
</template>
