<script setup lang="ts">
import type { OpsDigest, OpsDigestPeriod, OpsStatus } from '~/types/api'

/**
 * The daily or weekly operations report: what needs attention and the
 * numbers behind it, as a Markdown or PDF download or an email to the admin.
 */
const { session, request } = useAdmin()

const period = ref<OpsDigestPeriod>('daily')
const digest = ref<OpsDigest | null>(null)
const loading = ref(false)
const error = ref('')
const sending = ref(false)
const sent = ref('')
const sendError = ref('')
let latest = 0

async function load() {
  if (!session.value) return
  const ticket = ++latest
  loading.value = true
  error.value = ''
  try {
    const result = (await request<{ data: OpsDigest }>(`/api/admin/ops/digest?period=${period.value}`)).data
    if (ticket === latest) digest.value = result
  }
  catch (e) {
    if (ticket === latest) error.value = apiErrorMessage(e)
  }
  finally {
    if (ticket === latest) loading.value = false
  }
}
watch([period, () => session.value?.token], () => {
  sent.value = ''
  sendError.value = ''
  load()
}, { immediate: true })

async function email() {
  if (!digest.value) return
  sending.value = true
  sent.value = ''
  sendError.value = ''
  try {
    await request('/api/admin/ops/digest/send', { method: 'POST', body: { period: period.value } })
    sent.value = `The ${period.value} report was sent to the admin email.`
  }
  catch (e) {
    sendError.value = apiErrorMessage(e)
  }
  finally {
    sending.value = false
  }
}

const stats = computed(() => (digest.value ? digestStats(digest.value) : []))
const checkStatus = (last: 'pass' | 'fail' | null): OpsStatus => last ?? 'skip'

defineExpose({ load })
</script>

<template>
  <UCard data-testid="ops-digest">
    <template #header>
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2
            id="ops-digest-title"
            class="flex items-center gap-2 font-semibold text-highlighted"
          >
            <UIcon
              name="i-lucide-mail"
              class="size-5 shrink-0 text-primary"
              aria-hidden="true"
            />
            Operations report
          </h2>
          <p class="text-sm text-muted">
            Emailed to the admin after each nightly run, and weekly on Mondays.
          </p>
        </div>
        <UFieldGroup size="xs">
          <UButton
            v-for="p in DIGEST_PERIODS"
            :key="p.value"
            :variant="period === p.value ? 'solid' : 'outline'"
            :color="period === p.value ? 'primary' : 'neutral'"
            :aria-pressed="period === p.value"
            @click="period = p.value"
          >
            {{ p.label }}
          </UButton>
        </UFieldGroup>
      </div>
    </template>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      title="The report could not be loaded"
      :description="error"
    />

    <div
      v-else-if="digest"
      class="space-y-5"
      :aria-busy="loading"
    >
      <p class="text-sm text-muted">
        {{ DIGEST_PERIODS.find(p => p.value === digest!.period)?.label }} report, {{ digestSpan(digest) }}
      </p>

      <UAlert
        v-if="digest.status === 'ok'"
        color="success"
        variant="subtle"
        icon="i-lucide-circle-check"
        title="All clear"
        description="Every check passed in this period."
        data-testid="digest-status"
      />
      <UAlert
        v-else
        color="warning"
        variant="subtle"
        icon="i-lucide-triangle-alert"
        title="Needs attention"
        data-testid="digest-status"
      >
        <template #description>
          <ul class="mt-1 list-disc space-y-1 ps-5">
            <li
              v-for="item in digest.attention"
              :key="item"
            >
              {{ item }}
            </li>
          </ul>
        </template>
      </UAlert>

      <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
        <div
          v-for="stat in stats"
          :key="stat.label"
          data-testid="digest-stat"
        >
          <dt class="text-sm text-muted">
            {{ stat.label }}
          </dt>
          <dd class="text-lg font-semibold text-highlighted">
            {{ stat.value }}
          </dd>
          <dd class="text-xs text-muted">
            {{ stat.detail }}
          </dd>
        </div>
      </dl>

      <div class="overflow-x-auto">
        <table
          class="w-full text-sm"
          aria-labelledby="ops-digest-title"
        >
          <thead>
            <tr class="border-b border-default text-start text-muted">
              <th class="py-2 pe-4 text-start font-medium">
                Check
              </th>
              <th class="py-2 pe-4 text-start font-medium">
                Last result
              </th>
              <th class="py-2 pe-4 text-end font-medium">
                Runs
              </th>
              <th class="py-2 text-end font-medium">
                Failed
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="check in digest.checks"
              :key="check.key"
              class="border-b border-default last:border-0"
            >
              <td class="py-2 pe-4">
                {{ check.name }}
              </td>
              <td class="py-2 pe-4">
                <OpsStatusBadge :status="checkStatus(check.last)" />
              </td>
              <td class="py-2 pe-4 text-end tabular-nums">
                {{ check.runs }}
              </td>
              <td class="py-2 text-end tabular-nums">
                {{ check.failed }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <UButton
          icon="i-lucide-download"
          color="primary"
          variant="outline"
          @click="downloadDigest(digest)"
        >
          Download report (.md)
        </UButton>
        <UButton
          icon="i-lucide-download"
          color="primary"
          variant="outline"
          @click="printDigest(digest)"
        >
          Download PDF
        </UButton>
        <UButton
          icon="i-lucide-mail"
          :color="digest.mail_configured ? 'primary' : 'neutral'"
          :variant="digest.mail_configured ? 'solid' : 'subtle'"
          :loading="sending"
          :disabled="!digest.mail_configured"
          aria-describedby="ops-digest-mail-note"
          @click="email"
        >
          Email this report
        </UButton>
        <p
          v-if="!digest.mail_configured"
          id="ops-digest-mail-note"
          class="text-sm text-muted"
        >
          Email is not set up on this server (MAIL_PASSWORD on Railway).
        </p>
        <p
          v-if="sent"
          class="text-sm text-success"
          role="status"
        >
          {{ sent }}
        </p>
        <p
          v-if="sendError"
          class="text-sm text-error"
          role="alert"
        >
          {{ sendError }}
        </p>
      </div>
    </div>

    <p
      v-else
      class="text-sm text-muted"
    >
      Loading the report…
    </p>

    <Teleport
      v-if="digest"
      to="body"
    >
      <OpsDigestPrint :digest="digest" />
    </Teleport>
  </UCard>
</template>
