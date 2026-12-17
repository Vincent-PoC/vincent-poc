<script setup lang="ts">
import type { ApiResponse, AskAnswer, AskStatus, SiteFilterOptions } from '~/types/api'

useHead({
  title: 'Ask the data · EVCS Licensees',
  meta: [{ name: 'description', content: 'Ask a question about Malaysia\'s EV charging licensees in plain language. An AI answers from the dashboard\'s own figures.' }],
})

const { public: { apiBase } } = useRuntimeConfig()
const { track } = useSlowRequests()
// The AI looks the figures up with the same Totals switch as the other pages.
const { view } = useStatsView()

// Whether the assistant is on; never cached, so the count left is current.
const status = ref<AskStatus | null>(null)
async function loadStatus() {
  try {
    status.value = (await $fetch<{ data: AskStatus }>('/api/ask', { baseURL: apiBase })).data
  }
  catch {
    status.value = null
  }
}
onMounted(loadStatus)

// Band names for the "figures used" titles (shared with the Sites page).
const options = useApi<ApiResponse<SiteFilterOptions>>('site-filters', '/api/sites/filters')
const bands = computed(() => options.data.value?.data.bands ?? [])

const question = ref('')
const asking = ref(false)
const error = ref('')
// The conversation, oldest first. Kept in the page only: a reload or New conversation clears it.
const turns = ref<AskAnswer[]>([])
const thread = ref<HTMLElement | null>(null)

const valid = computed(() => {
  const n = question.value.trim().length
  return n >= QUESTION_MIN && n <= QUESTION_MAX
})

async function ask(text?: string) {
  if (text !== undefined) question.value = text
  if (!valid.value || asking.value) return
  asking.value = true
  error.value = ''
  const history = askHistory(turns.value)
  try {
    const answer = (await track($fetch<ApiResponse<AskAnswer>>('/api/ask', {
      baseURL: apiBase,
      method: 'POST',
      body: history.length ? { question: question.value.trim(), history, view: view.value } : { question: question.value.trim(), view: view.value },
    }))).data
    turns.value.push(answer)
    question.value = ''
    await nextTick()
    thread.value?.lastElementChild?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
  catch (e) {
    error.value = askErrorMessage(e)
  }
  finally {
    asking.value = false
    loadStatus()
  }
}

function newConversation() {
  turns.value = []
  question.value = ''
  error.value = ''
}
</script>

<template>
  <UContainer class="py-6 space-y-5">
    <div class="rounded-xl border border-default bg-gradient-to-r from-green-600/10 to-teal-700/10 p-5">
      <h1 class="text-2xl font-bold text-highlighted sm:text-3xl">
        Ask the data
      </h1>
      <p class="mt-1 text-muted">
        Ask about the licensed EV chargers in plain language, in English or Malay. An AI looks up the dashboard's own figures and answers; the figures it used are listed under the answer.
      </p>
    </div>

    <div
      v-if="turns.length"
      ref="thread"
      class="space-y-4"
      data-testid="ask-thread"
    >
      <UCard
        v-for="(result, t) in turns"
        :key="t"
        as="section"
        :aria-labelledby="`answer-heading-${t}`"
        data-testid="ask-answer"
      >
        <p
          class="mb-3 rounded-lg bg-elevated px-3 py-2 text-sm text-highlighted"
          data-testid="ask-question"
        >
          <UIcon
            name="i-lucide-message-circle-question"
            class="mr-1 size-4 align-text-bottom text-muted"
          />{{ result.question }}
        </p>
        <div class="flex flex-wrap items-center gap-2">
          <h2
            :id="`answer-heading-${t}`"
            class="font-semibold text-highlighted"
          >
            Answer
          </h2>
          <UBadge
            color="warning"
            variant="subtle"
            icon="i-lucide-sparkles"
            data-testid="ask-ai-badge"
          >
            AI generated
          </UBadge>
        </div>
        <!-- Plain text only: the answer is never rendered as HTML. -->
        <p class="mt-2 whitespace-pre-line text-default">
          {{ result.answer }}
        </p>
        <p class="mt-2 text-xs text-muted">
          AI answers can be wrong. Check them against the figures below. Sabah and Sarawak are not in this data.
        </p>

        <div
          v-if="result.queries.length"
          class="mt-4 space-y-4"
        >
          <h3 class="text-sm font-semibold text-highlighted">
            Figures used
          </h3>
          <div
            v-for="(q, i) in result.queries"
            :key="i"
            class="space-y-1"
            data-testid="ask-figures"
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="text-sm text-highlighted">
                {{ askQueryTitle(q, bands) }}
              </p>
              <UButton
                v-if="askChartsLink(q)"
                :to="askChartsLink(q)!"
                size="xs"
                variant="link"
                trailing-icon="i-lucide-arrow-right"
              >
                Open in Charts
              </UButton>
            </div>
            <div class="max-h-72 overflow-auto rounded-md border border-default">
              <table class="w-full text-sm">
                <tbody>
                  <tr
                    v-for="row in askQueryRows(q)"
                    :key="row.label"
                    class="border-b border-default last:border-0"
                  >
                    <td class="px-3 py-1.5">
                      {{ row.label }}
                    </td>
                    <td class="px-3 py-1.5 text-right tabular-nums">
                      {{ row.value }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <p
          v-else
          class="mt-4 text-xs text-muted"
        >
          The AI used no figures for this answer.
        </p>
      </UCard>
    </div>

    <UAlert
      v-if="status && !status.enabled"
      color="neutral"
      variant="subtle"
      icon="i-lucide-info"
      title="Ask the data is not switched on here."
      description="Build the same figures yourself on the Charts page."
      data-testid="ask-off"
    />

    <UCard v-else>
      <form
        class="space-y-3"
        @submit.prevent="ask()"
      >
        <UFormField
          :label="turns.length ? 'Ask a follow-up' : 'Your question'"
          :hint="`${question.trim().length} / ${QUESTION_MAX}`"
        >
          <UTextarea
            v-model="question"
            :rows="2"
            :maxlength="QUESTION_MAX"
            autoresize
            class="w-full"
            :placeholder="turns.length ? 'And in Johor?' : 'Which state has the most DC chargers?'"
            data-testid="ask-input"
            @keydown.enter.exact.prevent="ask()"
          />
        </UFormField>
        <div class="flex flex-wrap items-center gap-2">
          <UButton
            type="submit"
            icon="i-lucide-sparkles"
            :loading="asking"
            :disabled="!valid"
          >
            Ask
          </UButton>
          <UButton
            v-if="turns.length"
            color="neutral"
            variant="outline"
            icon="i-lucide-message-square-plus"
            :disabled="asking"
            data-testid="ask-new"
            @click="newConversation"
          >
            New conversation
          </UButton>
          <span
            v-if="status"
            class="text-xs text-muted"
            data-testid="ask-remaining"
          >
            {{ formatInt(status.remaining_today) }} AI requests left today for all visitors
          </span>
        </div>
        <p
          v-if="turns.length"
          class="text-xs text-muted"
        >
          The AI sees your last {{ HISTORY_TURNS }} questions and answers, so you can ask "and in Johor?". Each follow-up counts as one question.
        </p>
        <div
          v-else
          class="flex flex-wrap gap-2"
        >
          <UButton
            v-for="example in ASK_EXAMPLES"
            :key="example"
            size="xs"
            color="neutral"
            variant="soft"
            :disabled="asking"
            @click="ask(example)"
          >
            {{ example }}
          </UButton>
        </div>
      </form>
    </UCard>

    <UAlert
      v-if="error"
      color="warning"
      variant="subtle"
      icon="i-lucide-triangle-alert"
      :title="error"
      data-testid="ask-error"
    />

    <p class="text-xs text-muted">
      Questions go to an AI model ({{ status?.model ?? 'off' }}) to be answered and are not stored here. Do not include personal information.
    </p>
  </UContainer>
</template>
