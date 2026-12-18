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
// The question on its way, shown in the thread at once, as a chat does.
const pending = ref('')
const error = ref('')
// The conversation, oldest first. Kept in the page only: a reload or New conversation clears it.
const turns = ref<AskAnswer[]>([])
const thread = ref<HTMLElement | null>(null)
const latest = ref<HTMLElement | null>(null)

const valid = computed(() => {
  const n = question.value.trim().length
  return n >= QUESTION_MIN && n <= QUESTION_MAX
})

// Newest message into view: the question while it is answered (only as far as
// needed), then the answer from its top, clear of the sticky page header (scroll-mt).
async function showLatest() {
  await nextTick()
  latest.value?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
}

async function ask(text?: string) {
  if (text !== undefined) question.value = text
  if (!valid.value || asking.value) return
  const asked = question.value.trim()
  asking.value = true
  error.value = ''
  pending.value = asked
  question.value = ''
  showLatest()
  const history = askHistory(turns.value)
  try {
    const answer = (await track($fetch<ApiResponse<AskAnswer>>('/api/ask', {
      baseURL: apiBase,
      method: 'POST',
      body: history.length ? { question: asked, history, view: view.value } : { question: asked, view: view.value },
    }))).data
    turns.value.push(answer)
    await nextTick()
    thread.value?.lastElementChild?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
  catch (e) {
    error.value = askErrorMessage(e)
    // The question goes back in the box, to send again or change.
    if (!question.value) question.value = asked
  }
  finally {
    asking.value = false
    pending.value = ''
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
    <PageHeader
      title="Ask the data"
      description="Ask about the licensed EV chargers in plain language, in English or Malay. An AI looks up the dashboard's own figures and answers; the figures it used are listed under the answer."
    />

    <UAlert
      v-if="status && !status.enabled"
      color="neutral"
      variant="subtle"
      icon="i-lucide-info"
      title="Ask the data is not switched on here."
      description="Build the same figures yourself on the Charts page."
      data-testid="ask-off"
    />

    <template v-else>
      <!-- A chat: the conversation above, oldest first; the question box under it, kept in view. -->
      <UCard :ui="{ body: 'space-y-6' }">
        <div
          v-if="!turns.length && !pending"
          class="flex flex-col items-center py-6 text-center"
        >
          <span
            class="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary"
            aria-hidden="true"
          >
            <UIcon
              name="i-lucide-sparkles"
              class="size-6"
            />
          </span>
          <h2 class="mt-3 font-semibold text-highlighted">
            What would you like to know?
          </h2>
          <p class="mt-1 max-w-prose text-sm text-muted">
            Ask about states, licence holders, power bands or how the numbers changed. Try one of these:
          </p>
          <div class="mt-4 flex flex-wrap justify-center gap-2">
            <UButton
              v-for="example in ASK_EXAMPLES"
              :key="example"
              size="sm"
              color="primary"
              variant="soft"
              :disabled="asking"
              @click="ask(example)"
            >
              {{ example }}
            </UButton>
          </div>
        </div>

        <div
          v-if="turns.length"
          ref="thread"
          class="space-y-6"
          data-testid="ask-thread"
        >
          <div
            v-for="(result, t) in turns"
            :key="t"
            class="scroll-mt-32 space-y-3"
            data-testid="ask-answer"
          >
            <div class="flex justify-end">
              <p
                class="max-w-[85%] whitespace-pre-line rounded-lg bg-primary px-4 py-2 text-sm text-inverted"
                data-testid="ask-question"
              >
                <span class="sr-only">You asked: </span>{{ result.question }}
              </p>
            </div>
            <section
              class="flex gap-3"
              :aria-labelledby="`answer-heading-${t}`"
            >
              <span
                class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
                aria-hidden="true"
              >
                <UIcon
                  name="i-lucide-sparkles"
                  class="size-4"
                />
              </span>
              <div class="min-w-0 flex-1 rounded-lg bg-elevated/60 px-4 py-3 ring ring-default">
                <div class="flex flex-wrap items-center gap-2">
                  <h2
                    :id="`answer-heading-${t}`"
                    class="text-sm font-semibold text-highlighted"
                  >
                    Answer
                  </h2>
                  <UBadge
                    color="warning"
                    variant="subtle"
                    size="sm"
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
                    <div class="max-h-72 overflow-auto rounded-lg border border-default bg-default">
                      <table class="w-full text-sm">
                        <tbody>
                          <tr
                            v-for="row in askQueryRows(q)"
                            :key="row.label"
                            class="border-b border-default last:border-0"
                          >
                            <td class="px-3 py-2">
                              {{ row.label }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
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
              </div>
            </section>
          </div>
        </div>

        <div
          v-if="pending"
          ref="latest"
          class="scroll-mb-40 space-y-3"
          data-testid="ask-pending"
        >
          <div class="flex justify-end">
            <p class="max-w-[85%] whitespace-pre-line rounded-lg bg-primary px-4 py-2 text-sm text-inverted">
              <span class="sr-only">You asked: </span>{{ pending }}
            </p>
          </div>
          <div
            class="flex items-center gap-3"
            role="status"
          >
            <span
              class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
              aria-hidden="true"
            >
              <UIcon
                name="i-lucide-sparkles"
                class="size-4"
              />
            </span>
            <span class="flex items-center gap-2 text-sm text-muted">
              <UIcon
                name="i-lucide-loader-circle"
                class="size-4 animate-spin motion-reduce:animate-none"
                aria-hidden="true"
              />
              Looking up the figures…
            </span>
          </div>
        </div>

        <UAlert
          v-if="error"
          color="warning"
          variant="subtle"
          icon="i-lucide-triangle-alert"
          :title="error"
          data-testid="ask-error"
        />
      </UCard>

      <!-- The question box stays at the bottom of the window while the conversation scrolls. -->
      <UCard
        class="sticky bottom-3 z-10 shadow-lg"
        :ui="{ body: 'p-3 sm:p-4' }"
      >
        <form
          class="space-y-2"
          @submit.prevent="ask()"
        >
          <div class="flex items-end gap-2">
            <UTextarea
              v-model="question"
              :rows="1"
              :maxrows="6"
              :maxlength="QUESTION_MAX"
              autoresize
              class="flex-1"
              :aria-label="turns.length ? 'Ask a follow-up' : 'Your question'"
              :placeholder="turns.length ? 'Ask a follow-up, e.g. And in Johor?' : 'Ask a question, e.g. Which state has the most DC chargers?'"
              data-testid="ask-input"
              @keydown.enter.exact.prevent="ask()"
            />
            <UButton
              type="submit"
              icon="i-lucide-arrow-up"
              size="lg"
              :loading="asking"
              :disabled="!valid"
              aria-label="Ask"
            />
          </div>
          <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">
            <span>Enter to send, Shift+Enter for a new line · {{ question.trim().length }} / {{ QUESTION_MAX }}</span>
            <span
              v-if="status"
              data-testid="ask-remaining"
            >
              {{ formatInt(status.remaining_today) }} AI requests left today for all visitors
            </span>
            <UButton
              v-if="turns.length"
              class="ms-auto"
              size="xs"
              color="neutral"
              variant="outline"
              icon="i-lucide-message-square-plus"
              :disabled="asking"
              data-testid="ask-new"
              @click="newConversation"
            >
              New conversation
            </UButton>
          </div>
          <p
            v-if="turns.length"
            class="text-xs text-muted"
          >
            The AI sees your last {{ HISTORY_TURNS }} questions and answers, so you can ask "and in Johor?". Each follow-up counts as one question.
          </p>
        </form>
      </UCard>
    </template>

    <p class="text-xs text-muted">
      Questions go to an AI model ({{ status?.model ?? 'off' }}) to be answered and are not stored here. Do not include personal information.
    </p>
  </UContainer>
</template>
