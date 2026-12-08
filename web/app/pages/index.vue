<script setup lang="ts">
interface PingResponse {
  message: string
  timestamp: string
}

const config = useRuntimeConfig()

const { data, status } = useFetch<PingResponse>('/api/ping', {
  baseURL: config.public.apiBase,
})
</script>

<template>
  <UContainer class="py-16">
    <h1 class="text-2xl font-semibold">
      EVCS Licensee Dashboard
    </h1>
    <p class="mt-2 text-muted">
      Malaysia EV charging licensees. Project skeleton.
    </p>

    <PingStatus
      class="mt-8"
      :status="status"
      :message="data?.message"
    />
  </UContainer>
</template>
