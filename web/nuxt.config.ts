// https://nuxt.com/docs/api/configuration/nuxt-config
export default defineNuxtConfig({
  modules: ['@nuxt/ui', '@nuxt/eslint', '@nuxt/test-utils/module'],

  // Static SPA: built with `nuxt generate`, served by Cloudflare Pages. No server routes.
  ssr: false,

  devtools: { enabled: true },

  app: {
    head: {
      htmlAttrs: { lang: 'en' },
      title: 'EVCS Licensees',
      meta: [
        { name: 'description', content: 'Malaysia\'s EV charging licensees: where the chargers are, who builds them and how fast they are, from the Energy Commission\'s EVCS licence register.' },
      ],
      link: [{ rel: 'icon', type: 'image/svg+xml', href: '/favicon.svg' }],
    },
  },

  css: ['~/assets/css/main.css'],

  runtimeConfig: {
    public: {
      // Baked in at build time from NUXT_PUBLIC_API_BASE.
      apiBase: 'http://localhost:8080',
      // NUXT_PUBLIC_SENTRY_DSN, also at build time. Empty (local, CI): Sentry is not loaded.
      sentryDsn: '',
      sentryEnvironment: 'staging',
    },
  },

  compatibilityDate: '2025-07-15',

  vite: {
    server: {
      // Set by docker compose: file events from the host do not reach the container.
      watch: process.env.WATCH_POLLING === 'true' ? { usePolling: true, interval: 500 } : undefined,
    },
  },

  eslint: {
    config: {
      stylistic: true,
    },
  },
})
