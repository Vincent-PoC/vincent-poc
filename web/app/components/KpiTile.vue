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
    :ui="{ root: 'border-t-2 border-primary', body: size === 'lg' ? 'p-4 sm:p-5' : 'p-4 sm:p-4' }"
    data-testid="kpi"
  >
    <!--
      The icon sits top right. From lg up it spans the label and the figure, so it
      adds no height to the tile; on narrower screens the figure takes the full width below.
    -->
    <div class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-2">
      <p
        class="text-muted"
        :class="size === 'lg' ? 'text-sm sm:text-base' : 'text-sm'"
      >
        {{ label }}
      </p>
      <span
        v-if="icon"
        class="flex shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary lg:row-span-2"
        :class="size === 'lg' ? 'size-9 sm:size-12' : 'size-9'"
        aria-hidden="true"
      >
        <UIcon
          :name="icon"
          :class="size === 'lg' ? 'size-5 sm:size-6' : 'size-5'"
        />
      </span>
      <p
        class="col-span-2 mt-1 font-bold tracking-tight tabular-nums text-highlighted lg:col-span-1"
        :class="size === 'lg' ? 'text-2xl sm:text-4xl' : 'text-2xl'"
      >
        {{ value }}
      </p>
      <p
        v-if="detail"
        class="col-span-2 mt-1 text-muted"
        :class="size === 'lg' ? 'text-xs sm:text-sm' : 'text-xs'"
      >
        {{ detail }}
      </p>
    </div>
  </UCard>
</template>
