<script setup lang="ts">
import type { NavigationMenuItem } from '@nuxt/ui'

const links: NavigationMenuItem[] = [
  { label: 'Overview', to: '/', icon: 'i-lucide-layout-dashboard' },
  { label: 'Explorer', to: '/explorer', icon: 'i-lucide-table' },
  { label: 'Map', to: '/map', icon: 'i-lucide-map' },
]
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
