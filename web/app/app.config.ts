/**
 * Look of the dashboard: cards sit on a darker page (layouts/default.vue) with
 * a soft shadow and rounder corners, and slightly tighter padding than Nuxt
 * UI's default so the charts get the room.
 *
 * Corners: cards, dialogs and the page header 12 px (xl); boxes inside a card
 * 8 px (lg); buttons, inputs and badges Nuxt UI's 6 px (md); bars and pills round.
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
    // Every dialog scales in and out (Nuxt UI); its close button turns on hover.
    modal: {
      slots: {
        close: 'transition-transform duration-200 hover:rotate-90 motion-reduce:transition-none motion-reduce:hover:rotate-0',
      },
      variants: {
        fullscreen: { false: { content: 'rounded-xl' } },
      },
    },
  },
})
