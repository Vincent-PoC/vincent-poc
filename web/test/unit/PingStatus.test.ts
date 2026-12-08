import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import PingStatus from '~/components/PingStatus.vue'

describe('PingStatus', () => {
  it('shows the API message once the request succeeds', async () => {
    const wrapper = await mountSuspended(PingStatus, {
      props: { status: 'success', message: 'pong' },
    })

    expect(wrapper.get('[data-testid="api-status"]').text()).toBe('API: pong')
  })

  it('says the API is unreachable when the request fails', async () => {
    const wrapper = await mountSuspended(PingStatus, {
      props: { status: 'error' },
    })

    expect(wrapper.text()).toContain('API: unreachable')
  })

  it('shows a connecting state while the request is pending', async () => {
    const wrapper = await mountSuspended(PingStatus, {
      props: { status: 'pending' },
    })

    expect(wrapper.text()).toContain('API: connecting')
  })
})
