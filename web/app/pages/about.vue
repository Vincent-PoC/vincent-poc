<script setup lang="ts">
import type { ApiResponse, FlagCode, Overview } from '~/types/api'

useHead({
  title: 'About this data · EVCS Licensees',
  meta: [{ name: 'description', content: 'Where the EV charging licence data comes from, what each number means, how it is cleaned, and what it leaves out.' }],
})

// Shares the cached overview request with the footer: no extra call.
const { data } = useApi<ApiResponse<Overview>>('overview', '/api/stats/overview')
const importedAt = computed(() => data.value?.meta.imported_at)

// What each figure on the dashboard counts, in plain words.
const MEASURES: { term: string, text: string }[] = [
  { term: 'Charging units', text: 'Chargers on the licences: the AC and DC columns of the register added up.' },
  { term: 'Charging bays', text: 'Parking bays where a car can charge. One charger can serve more than one bay.' },
  { term: 'DC (fast) share', text: 'The share of charging units that are DC. DC chargers charge much faster than AC ones.' },
  { term: 'Installed capacity', text: 'The installed capacity column of the register in kW, added up and shown in MW (1 MW = 1,000 kW).' },
  { term: 'Sites', text: 'Rows of the register after removing exact duplicates. One site is one licensed location.' },
  { term: 'Licences', text: 'Distinct licence numbers. One licence can cover more than one site.' },
  { term: 'Licence holders', text: 'Distinct company names holding a licence, with spelling variants of one name merged.' },
  { term: 'Power bands', text: 'Chargers grouped by power (for example 22 kW AC, 50–89 kW DC), read from the charger description. Rows whose description cannot be read are left out of the bands only.' },
  { term: 'New licences per month', text: 'Sites by the month their licence period starts. Rows with an unreadable period are left out.' },
]

// The cleaning rules, as the Sites and Data Quality pages describe them.
const RULES = (Object.entries(FLAGS) as [FlagCode, (typeof FLAGS)[FlagCode]][])
  .filter(([code]) => code !== 'manual_fix' && code !== 'row_excluded' && code !== 'row_added')

const FAQ: { q: string, a: string }[] = [
  { q: 'Is this an official Energy Commission site?', a: 'No. It is an independent dashboard built on the licence register the Energy Commission publishes. For licensing questions, contact the Energy Commission.' },
  { q: 'Is it live?', a: 'No. The register has no public data feed, so an admin uploads a new export when it changes. The date at the top of this page and in the footer is when the data was last updated.' },
  { q: 'A charger I know is missing. Why?', a: 'The register lists licensed operators only. A charger may be newly licensed after the last update, run by an operator who does not need a licence (for example a private charger at home), or be in Sabah or Sarawak, which are not covered.' },
  { q: 'Can I use the data?', a: 'Yes. The Sites page downloads the rows you filtered as CSV, every chart downloads as an image, and every table as CSV. Please name the Energy Commission as the source.' },
  { q: 'Why do some numbers differ from the Energy Commission\'s own report?', a: 'Its report counts some repeated rows twice. This dashboard keeps one of each; the Data Quality page shows the difference row by row.' },
]
</script>

<template>
  <UContainer class="py-6 space-y-5">
    <div class="rounded-xl border border-default bg-gradient-to-r from-green-600/10 to-teal-700/10 p-5">
      <h1 class="text-2xl font-bold text-highlighted sm:text-3xl">
        About this data
      </h1>
      <p class="mt-1 text-muted">
        Where the numbers come from, what each one means, and what they leave out.
      </p>
      <p
        class="mt-3 text-sm text-highlighted"
        data-testid="about-as-of"
      >
        Data as of {{ importedAt ? formatDate(importedAt) : '—' }}.
      </p>
    </div>

    <UCard
      as="section"
      aria-labelledby="source-heading"
    >
      <h2
        id="source-heading"
        class="flex items-center gap-2 text-base font-semibold text-highlighted"
      >
        <UIcon
          name="i-lucide-database"
          class="size-5 shrink-0 text-primary"
          aria-hidden="true"
        />
        Where it comes from
      </h2>
      <p class="mt-2 text-sm text-muted">
        Every electric vehicle charging station (EVCS) operator in Peninsular Malaysia and Labuan needs a licence from
        Suruhanjaya Tenaga, the Energy Commission. The Commission publishes its register of these licences as a public
        report. This dashboard uses an export of that register: one row per licensed site, with the holder, address,
        state, district, charger description, number of AC and DC chargers, charging bays, installed capacity and
        licence period.
      </p>
      <p class="mt-2 text-sm text-muted">
        When the register changes, an admin uploads the new export. It is checked by the cleaning rules below and
        compared with the current data before it is made live, so a broken file never replaces good data.
      </p>
    </UCard>

    <UCard
      as="section"
      aria-labelledby="measures-heading"
    >
      <h2
        id="measures-heading"
        class="flex items-center gap-2 text-base font-semibold text-highlighted"
      >
        <UIcon
          name="i-lucide-ruler"
          class="size-5 shrink-0 text-primary"
          aria-hidden="true"
        />
        What the numbers mean
      </h2>
      <dl
        class="mt-3 grid gap-3 text-sm sm:grid-cols-2"
        data-testid="about-measures"
      >
        <div
          v-for="m in MEASURES"
          :key="m.term"
          class="rounded-md border border-default p-3"
        >
          <dt class="font-semibold text-highlighted">
            {{ m.term }}
          </dt>
          <dd class="mt-1 text-muted">
            {{ m.text }}
          </dd>
        </div>
      </dl>
    </UCard>

    <UCard
      as="section"
      aria-labelledby="cleaning-heading"
    >
      <h2
        id="cleaning-heading"
        class="flex items-center gap-2 text-base font-semibold text-highlighted"
      >
        <UIcon
          name="i-lucide-sparkles"
          class="size-5 shrink-0 text-primary"
          aria-hidden="true"
        />
        How the data is cleaned
      </h2>
      <p class="mt-2 text-sm text-muted">
        The register is typed by hand, so some rows repeat, use different spellings, or cannot be read. Every row is
        checked by these rules. A rule never deletes a row silently: each row it touches is listed on the
        <ULink
          to="/data-quality"
          class="text-primary underline"
        >Data Quality</ULink> page, and the Data Health Score there is the share of rows with no open issue.
      </p>
      <ul
        class="mt-3 space-y-2 text-sm"
        data-testid="about-rules"
      >
        <li
          v-for="[code, rule] in RULES"
          :key="code"
          class="flex gap-2"
        >
          <UIcon
            :name="rule.fixed ? 'i-lucide-wrench' : 'i-lucide-flag'"
            class="mt-0.5 size-4 shrink-0 text-muted"
          />
          <span><span class="font-medium text-highlighted">{{ rule.label }}{{ rule.fixed ? ' (fixed)' : '' }}:</span> <span class="text-muted">{{ rule.description }}</span></span>
        </li>
      </ul>
    </UCard>

    <EastMalaysiaNote />

    <UCard
      as="section"
      aria-labelledby="faq-heading"
    >
      <h2
        id="faq-heading"
        class="flex items-center gap-2 text-base font-semibold text-highlighted"
      >
        <UIcon
          name="i-lucide-circle-help"
          class="size-5 shrink-0 text-primary"
          aria-hidden="true"
        />
        Questions
      </h2>
      <dl
        class="mt-3 space-y-4 text-sm"
        data-testid="about-faq"
      >
        <div
          v-for="item in FAQ"
          :key="item.q"
        >
          <dt class="font-semibold text-highlighted">
            {{ item.q }}
          </dt>
          <dd class="mt-1 text-muted">
            {{ item.a }}
          </dd>
        </div>
      </dl>
    </UCard>
  </UContainer>
</template>
