import { defineVitestConfig } from '@nuxt/test-utils/config'

export default defineVitestConfig({
  test: {
    environment: 'nuxt',
    include: ['test/unit/**/*.test.ts'],
    reporters: ['default', 'junit'],
    outputFile: { junit: 'reports/vitest-junit.xml' },
  },
})
