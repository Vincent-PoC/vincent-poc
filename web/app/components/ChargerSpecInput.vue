<script setup lang="ts">
import type { ChargerLine } from '~/utils/chargerSpec'

/**
 * The charger spec as numbers: one line per kind of charger (kW, AC or DC,
 * units). It writes the text the export uses ("22kW AC : 2 unit, ...") and
 * reports the AC and DC units and kW total, which the form fills in. A spec
 * the rules cannot read opens as text, and can be entered as numbers instead.
 */
const spec = defineModel<string>({ required: true })
const emit = defineEmits<{ totals: [totals: { ac: number, dc: number, kw: number }] }>()

const TYPES = [{ label: 'AC', value: 'AC' }, { label: 'DC', value: 'DC' }]

const parsed = parseChargerSpec(spec.value)
const asText = ref(spec.value.trim() !== '' && parsed === null)
const lines = ref<ChargerLine[]>(parsed ?? [{ kw: null, type: 'AC', units: null }])

function changed() {
  spec.value = formatChargerSpec(lines.value)
  emit('totals', chargerTotals(lines.value))
}

function addLine() {
  lines.value.push({ kw: null, type: lines.value.at(-1)?.type === 'AC' ? 'DC' : 'AC', units: null })
}

function removeLine(i: number) {
  lines.value.splice(i, 1)
  if (lines.value.length === 0) addLine()
  changed()
}

function useNumbers() {
  asText.value = false
  lines.value = [{ kw: null, type: 'AC', units: null }]
  changed()
}
</script>

<template>
  <div
    v-if="asText"
    class="space-y-2"
  >
    <UTextarea
      v-model="spec"
      :rows="2"
      autoresize
      class="w-full"
    />
    <p class="text-xs text-muted">
      This text cannot be read as chargers.
      <UButton
        variant="link"
        size="xs"
        class="p-0"
        data-testid="spec-use-numbers"
        @click="useNumbers"
      >
        Enter it as numbers instead
      </UButton>
    </p>
  </div>
  <div
    v-else
    class="space-y-2"
    data-testid="charger-lines"
  >
    <div
      v-for="(line, i) in lines"
      :key="i"
      class="flex items-center gap-2"
    >
      <UInput
        v-model.number="line.kw"
        type="number"
        min="0"
        step="any"
        placeholder="22"
        class="w-28"
        :aria-label="`Power of charger ${i + 1} in kW`"
        @update:model-value="changed"
      >
        <template #trailing>
          <span class="text-xs text-muted">kW</span>
        </template>
      </UInput>
      <USelect
        v-model="line.type"
        :items="TYPES"
        class="w-20"
        :aria-label="`Charger ${i + 1}: AC or DC`"
        @update:model-value="changed"
      />
      <span
        class="text-muted"
        aria-hidden="true"
      >×</span>
      <UInput
        v-model.number="line.units"
        type="number"
        min="1"
        step="1"
        placeholder="2"
        class="w-28"
        :aria-label="`Number of units of charger ${i + 1}`"
        @update:model-value="changed"
      >
        <template #trailing>
          <span class="text-xs text-muted">units</span>
        </template>
      </UInput>
      <UButton
        icon="i-lucide-x"
        color="neutral"
        variant="ghost"
        size="sm"
        :aria-label="`Remove charger ${i + 1}`"
        @click="removeLine(i)"
      />
    </div>
    <div class="flex flex-wrap items-center justify-between gap-2">
      <UButton
        icon="i-lucide-plus"
        size="xs"
        color="neutral"
        variant="outline"
        data-testid="spec-add-line"
        @click="addLine"
      >
        Another charger type
      </UButton>
      <p
        v-if="spec"
        class="text-xs text-muted"
      >
        Saved as “{{ spec }}”
      </p>
    </div>
  </div>
</template>
