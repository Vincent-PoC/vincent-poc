import type { AdminPage, AdminSession } from '~/types/api'

// The admin token is kept in sessionStorage: it is gone when the tab closes,
// and it never goes into a cookie the public pages would send.
const KEY = 'evcs-admin-session'

function load(): AdminSession | null {
  if (import.meta.server) return null
  try {
    const session = JSON.parse(sessionStorage.getItem(KEY) ?? 'null') as AdminSession | null
    if (session?.expires_at && new Date(session.expires_at) <= new Date()) {
      sessionStorage.removeItem(KEY)
      return null
    }
    return session
  }
  catch {
    return null
  }
}

/** Message from a Laravel error response (validation, throttle, conflict), for display. */
export function apiErrorMessage(error: unknown): string {
  const e = error as { status?: number, statusCode?: number, data?: { message?: string, errors?: Record<string, string[]> } }
  const status = e.status ?? e.statusCode
  const first = e.data?.errors ? Object.values(e.data.errors)[0]?.[0] : undefined
  if (first) return first
  if (status === 429) return 'Too many attempts. Wait a minute and try again.'
  if (e.data?.message) return e.data.message
  return 'The API did not respond. It may be waking up from idle; try again in a few seconds.'
}

export function useAdmin() {
  const { public: { apiBase } } = useRuntimeConfig()
  const session = useState<AdminSession | null>('admin-session', load)
  const { track } = useSlowRequests()

  function save(value: AdminSession | null) {
    session.value = value
    if (value) sessionStorage.setItem(KEY, JSON.stringify(value))
    else sessionStorage.removeItem(KEY)
  }

  /**
   * Authenticated request; a 401 (expired or revoked token) signs out. Only reads count
   * towards the waking-up notice: an upload is slow because of the file, not the server.
   */
  async function request<T>(path: string, options: Parameters<typeof $fetch>[1] = {}): Promise<T> {
    try {
      const call = $fetch<T>(path, {
        ...options,
        baseURL: apiBase,
        headers: { Accept: 'application/json', Authorization: `Bearer ${session.value?.token ?? ''}` },
      })
      return await (!options.method || options.method === 'GET' ? track(call) : call)
    }
    catch (error) {
      if ((error as { status?: number }).status === 401) save(null)
      throw error
    }
  }

  async function login(email: string, password: string) {
    const response = await track($fetch<{ data: AdminSession }>('/api/admin/login', {
      method: 'POST',
      baseURL: apiBase,
      headers: { Accept: 'application/json' },
      body: { email, password },
    }))
    save(response.data)
  }

  async function logout() {
    try {
      await request('/api/admin/logout', { method: 'POST' })
    }
    finally {
      save(null)
    }
  }

  /** The main admin: has every page, and no one can change its account or pages. */
  const isOwner = computed(() => session.value?.user.role === 'owner')

  /** The admin pages this account may open (every page for the main admin). */
  const pages = computed<AdminPage[]>(() => (isOwner.value ? [...ADMIN_PAGE_ORDER] : session.value?.user.permissions ?? []))

  /** Whether the account is known: a session saved before roles and pages existed is not, until refreshRole. */
  const knowsAccess = computed(() => !!session.value?.user.role && !!session.value.user.permissions)

  /**
   * A session saved before roles and pages existed has neither, and the main admin
   * may have changed the pages since log-in: ask the API.
   */
  async function refreshRole() {
    if (!session.value) return
    try {
      const me = await request<{ data: AdminSession['user'] }>('/api/admin/me')
      if (session.value) save({ ...session.value, user: me.data })
    }
    catch {
      // A 401 already signed out; anything else leaves the session as it is.
    }
  }

  return { session: readonly(session), isOwner, pages, knowsAccess, login, logout, request, refreshRole }
}
