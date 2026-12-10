export interface SentryPublicConfig {
  sentryDsn?: string
  sentryEnvironment?: string
}

/**
 * Options for Sentry.init, or null when no DSN is configured (local and CI builds).
 * Errors only: no tracing, no session replay, no personal data.
 */
export function sentryOptions(config: SentryPublicConfig) {
  const dsn = config.sentryDsn?.trim()
  if (!dsn) return null
  return {
    dsn,
    environment: config.sentryEnvironment || 'staging',
    sendDefaultPii: false,
    tracesSampleRate: 0,
  }
}
