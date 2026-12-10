// Reports uncaught errors in the browser to Sentry when NUXT_PUBLIC_SENTRY_DSN was set
// at build time. Without it the SDK is never downloaded.
export default defineNuxtPlugin((nuxtApp) => {
  const options = sentryOptions(useRuntimeConfig().public)
  if (!options) return

  void import('@sentry/vue').then(Sentry => Sentry.init({ app: nuxtApp.vueApp, ...options }))
})
