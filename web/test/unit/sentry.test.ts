import { describe, expect, it } from 'vitest'
import { sentryOptions } from '~/utils/sentry'

describe('sentryOptions', () => {
  it('is off without a DSN', () => {
    expect(sentryOptions({})).toBeNull()
    expect(sentryOptions({ sentryDsn: '' })).toBeNull()
    expect(sentryOptions({ sentryDsn: '  ' })).toBeNull()
  })

  it('reports errors only, without personal data', () => {
    expect(sentryOptions({ sentryDsn: ' https://key@o1.ingest.us.sentry.io/2 ', sentryEnvironment: 'production' })).toEqual({
      dsn: 'https://key@o1.ingest.us.sentry.io/2',
      environment: 'production',
      sendDefaultPii: false,
      tracesSampleRate: 0,
    })
  })

  it('defaults the environment to staging', () => {
    expect(sentryOptions({ sentryDsn: 'https://key@o1.ingest.us.sentry.io/2' })?.environment).toBe('staging')
  })
})
