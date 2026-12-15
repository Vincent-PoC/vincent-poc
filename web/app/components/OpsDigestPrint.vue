<script setup lang="ts">
import type { OpsDigest } from '~/types/api'

/**
 * The operations report laid out for paper: shown only while printing
 * (body.print-digest), so the browser's "Save as PDF" gives a clean file.
 */
const props = defineProps<{ digest: OpsDigest }>()
const stats = computed(() => digestStats(props.digest))
const label = computed(() => DIGEST_PERIODS.find(p => p.value === props.digest.period)?.label ?? '')
const result = (last: 'pass' | 'fail' | null) => (last === 'pass' ? 'Passed' : last === 'fail' ? 'Failed' : 'Not run')
</script>

<template>
  <div
    class="digest-print"
    data-testid="digest-print"
  >
    <h1>EVCS Licensee Dashboard: {{ label.toLowerCase() }} operations report</h1>
    <p class="meta">
      {{ digestSpan(digest) }}
    </p>

    <h2>{{ digest.status === 'ok' ? 'All clear' : 'Needs attention' }}</h2>
    <p v-if="digest.status === 'ok'">
      Every check passed in this period.
    </p>
    <ul v-else>
      <li
        v-for="item in digest.attention"
        :key="item"
      >
        {{ item }}
      </li>
    </ul>

    <h2>Summary</h2>
    <table>
      <tbody>
        <tr
          v-for="stat in stats"
          :key="stat.label"
        >
          <th scope="row">
            {{ stat.label }}
          </th>
          <td>{{ stat.value }}</td>
          <td>{{ stat.detail }}</td>
        </tr>
      </tbody>
    </table>

    <h2>Checks</h2>
    <table>
      <thead>
        <tr>
          <th>Check</th>
          <th>Last result</th>
          <th class="num">
            Runs
          </th>
          <th class="num">
            Failed
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="check in digest.checks"
          :key="check.key"
        >
          <td>{{ check.name }}</td>
          <td>{{ result(check.last) }}</td>
          <td class="num">
            {{ check.runs }}
          </td>
          <td class="num">
            {{ check.failed }}
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
