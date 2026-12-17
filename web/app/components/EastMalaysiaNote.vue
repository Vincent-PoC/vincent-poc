<script setup lang="ts">
// Why Sabah and Sarawak are not in the data, and who licenses chargers there.
// Facts checked 2026-12-15 (ECoS press release Aug 2024; Sarawak Electricity
// Ordinance Cap. 50); see docs/implementation.md.
</script>

<template>
  <UCard
    id="east-malaysia"
    as="section"
    aria-labelledby="east-malaysia-heading"
    data-testid="east-malaysia-note"
  >
    <h2
      id="east-malaysia-heading"
      class="flex items-center gap-2 text-base font-semibold text-highlighted"
    >
      <UIcon
        name="i-lucide-map-pin-off"
        class="size-5 shrink-0 text-primary"
        aria-hidden="true"
      />
      Why are Sabah and Sarawak not here?
    </h2>
    <p class="mt-2 text-sm text-muted">
      This register comes from Suruhanjaya Tenaga (the Energy Commission), which licenses electricity in
      Peninsular Malaysia and Labuan. Sabah and Sarawak regulate electricity themselves, so their charging
      stations are licensed by the states and never appear in this data. An empty Sabah or Sarawak here does
      not mean they have no chargers.
    </p>
    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
      <div class="rounded-md border border-default p-3">
        <dt class="font-semibold text-highlighted">
          Sabah
        </dt>
        <dd class="mt-1 text-muted">
          Licensed by the Energy Commission of Sabah (ECoS), a state body set up in 2023, under the Electricity
          Supply Enactment 2024. Every charging station operator needs an ECoS licence; the first were issued in
          August 2024 to EV Connection (JomCharge) and Gentari, which also run chargers in the Peninsula.
        </dd>
      </div>
      <div class="rounded-md border border-default p-3">
        <dt class="font-semibold text-highlighted">
          Sarawak
        </dt>
        <dd class="mt-1 text-muted">
          Electricity falls under the state's Electricity Ordinance (Cap. 50), run by the Ministry of Utilities
          and Telecommunication Sarawak. Sarawak Energy, through SESCO, is the state's sole electricity supplier
          and runs many of its public chargers.
        </dd>
      </div>
    </dl>
  </UCard>
</template>
