<script setup lang="ts">
// The title band at the top of every page (public and admin): title, one line on what
// the page is for, and optional controls on the right (`actions`).
defineProps<{
  title: string
  description?: string
}>()
</script>

<template>
  <div
    class="rounded-xl bg-gradient-to-r from-primary/15 via-primary/5 to-transparent p-5 ring ring-primary/15"
    data-testid="page-header"
  >
    <div class="flex flex-wrap items-end justify-between gap-4">
      <!-- Grows and wraps its text, so the actions stay on the right. -->
      <div class="min-w-0 flex-1 basis-80">
        <h1 class="text-2xl font-bold tracking-tight text-highlighted sm:text-3xl">
          {{ title }}
        </h1>
        <p
          v-if="description"
          class="mt-1 text-muted"
        >
          {{ description }}
        </p>
        <slot />
      </div>
      <div
        v-if="$slots.actions"
        class="flex flex-wrap items-center gap-2"
      >
        <slot name="actions" />
      </div>
    </div>
  </div>
</template>
