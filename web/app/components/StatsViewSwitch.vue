<script setup lang="ts">
import type { StatsView } from '~/utils/statsView'

// "Match ST's report" counts every row of the export, as the Energy
// Commission's public report does; "Cleaned" leaves out the exact duplicates.
const { view, setView } = useStatsView()

const options: { value: StatsView, label: string, short: string }[] = [
  { value: 'st', label: 'Match ST\'s report', short: 'Match ST' },
  { value: 'cleaned', label: 'Cleaned', short: 'Cleaned' },
]
</script>

<template>
  <div
    class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"
    data-testid="stats-view"
  >
    <UIcon
      name="i-lucide-calculator"
      class="size-4 shrink-0 text-muted"
      aria-hidden="true"
    />
    <div
      role="radiogroup"
      aria-label="Which rows the totals count"
      class="inline-flex rounded-md border border-default p-1"
    >
      <UButton
        v-for="o in options"
        :key="o.value"
        role="radio"
        :aria-checked="view === o.value"
        size="xs"
        :color="view === o.value ? 'primary' : 'neutral'"
        :variant="view === o.value ? 'solid' : 'ghost'"
        :data-testid="`stats-view-${o.value}`"
        @click="setView(o.value)"
      >
        <span class="hidden sm:inline">{{ o.label }}</span>
        <span class="sm:hidden">{{ o.short }}</span>
      </UButton>
    </div>
    <span
      class="text-xs text-muted"
      data-testid="stats-view-note"
    >
      <template v-if="view === 'st'">Every row of the export, as the Energy Commission's own report counts them.</template>
      <template v-else>Rows that repeat another exactly are counted once.</template>
      <ULink
        to="/data-quality#reconcile-heading"
        class="ms-1 underline"
      >Why they differ</ULink>
    </span>
  </div>
</template>
