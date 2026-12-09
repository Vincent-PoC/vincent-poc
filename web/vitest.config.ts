import { defineVitestConfig } from '@nuxt/test-utils/config'

export default defineVitestConfig({
  test: {
    environment: 'nuxt',
    // Starting the Nuxt test environment can take ~10 s on a cold Windows run.
    hookTimeout: 60_000,
    include: ['test/unit/**/*.test.ts'],
    reporters: ['default', 'junit'],
    outputFile: { junit: 'reports/vitest-junit.xml' },
  },
})
