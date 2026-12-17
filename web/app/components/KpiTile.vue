<script setup lang="ts">
withDefaults(defineProps<{
  label: string
  value: string
  detail?: string
  /** A Lucide icon beside the label, e.g. i-lucide-plug-zap. */
  icon?: string
  /** Headline figures are drawn larger. */
  size?: 'md' | 'lg'
}>(), { detail: undefined, icon: undefined, size: 'md' })
</script>

<template>
  <UCard
    :ui="{ root: 'border-t-2 border-primary', body: size === 'lg' ? 'p-4 sm:p-6' : 'p-4 sm:p-4' }"
    data-testid="kpi"
  >
    <div class="flex items-start justify-between gap-2">
      <p
        class="text-muted"
        :class="size === 'lg' ? 'text-sm sm:text-base' : 'text-sm'"
      >
        {{ label }}
      </p>
      <span
        v-if="icon"
        class="flex shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
        :class="size === 'lg' ? 'size-9 sm:size-12' : 'size-9'"
        aria-hidden="true"
      >
        <UIcon
          :name="icon"
          :class="size === 'lg' ? 'size-5 sm:size-6' : 'size-5'"
        />
      </span>
    </div>
    <p
      class="font-bold tracking-tight tabular-nums text-highlighted"
      :class="size === 'lg' ? 'mt-2 text-2xl sm:text-4xl' : 'mt-1 text-2xl'"
    >
      {{ value }}
    </p>
    <p
      v-if="detail"
      class="mt-1 text-muted"
      :class="size === 'lg' ? 'text-xs sm:text-sm' : 'text-xs'"
    >
      {{ detail }}
    </p>
  </UCard>
</template>
