/**
 * Look of the dashboard: cards sit on a darker page (layouts/default.vue) with
 * a soft shadow and rounder corners, and slightly tighter padding than Nuxt
 * UI's default so the charts get the room.
 */
export default defineAppConfig({
  ui: {
    card: {
      slots: {
        root: 'rounded-xl overflow-hidden shadow-sm shadow-neutral-950/5',
        header: 'p-4 sm:px-5',
        body: 'p-4 sm:p-5',
        footer: 'p-4 sm:px-5',
      },
    },
  },
})
