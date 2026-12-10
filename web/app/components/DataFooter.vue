<script setup lang="ts">
import type { ApiResponse, Overview } from '~/types/api'

// Shares the cached overview request with the page, so this costs no extra call.
const { data } = useApi<ApiResponse<Overview>>('overview', '/api/stats/overview')
const importedAt = computed(() => data.value?.meta.imported_at)
</script>

<template>
  <footer class="border-t border-default bg-default">
    <UContainer class="py-4 text-xs text-muted space-y-1">
      <p>
        Source: Suruhanjaya Tenaga (Energy Commission), EVCS licence register.
        <span data-testid="data-as-of">Data as of {{ importedAt ? formatDate(importedAt) : "—" }} (last import).</span>
      </p>
      <p>Sabah and Sarawak are not included: their electricity supply is outside the Energy Commission's jurisdiction.</p>
      <p class="space-x-3">
        <ULink
          to="https://evcs-dashboard-reports.pages.dev"
          target="_blank"
          class="underline"
        >
          Test reports
        </ULink>
        <ULink
          to="/admin"
          class="underline"
        >
          Admin
        </ULink>
      </p>
    </UContainer>
  </footer>
</template>
