<script setup lang="ts">
import type { NavigationMenuItem } from '@nuxt/ui'

const links: NavigationMenuItem[] = [
  { label: 'Overview', to: '/', icon: 'i-lucide-layout-dashboard' },
  { label: 'Explorer', to: '/explorer', icon: 'i-lucide-table' },
]
</script>

<template>
  <div class="min-h-screen flex flex-col bg-muted/40">
    <header class="border-b border-default bg-default">
      <UContainer class="flex h-14 items-center gap-6">
        <NuxtLink
          to="/"
          class="font-semibold text-highlighted whitespace-nowrap"
        >
          EVCS Licensees
        </NuxtLink>
        <UNavigationMenu
          :items="links"
          class="flex-1"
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
