import { useEffect } from 'react'
import { useLocation } from 'react-router-dom'
import { getCustomerToken } from '../services/customerService'
import { getAdminToken } from '../services/adminService'
import { API_BASE_URL } from '../services/apiClient'

const BROWSER_KEY = 'noscam_live_browser_v1'
const PRIVACY_KEY = 'noscam_analytics_optout'
const INTERVAL = 30000

// NOSCAM_PRESENCE_HARDENING_V1
const MIN_REQUEST_INTERVAL = 5000
const REQUEST_TIMEOUT = 10000

let lastSentAt = 0
let lastSentToken = null
let lastSentEvent = null

const PAGE_GROUPS = {
  '/': 'home',
  '/home': 'home',
  '/social-services': 'social',
  '/digital-services': 'digital',
  '/wallet': 'wallet',
  '/my-orders': 'orders',
  '/my-digital-orders': 'digital_orders',
  '/profile': 'profile',
  '/spending': 'spending',
  '/search': 'search',
  '/community': 'community',
  '/report': 'report',
  '/alerts': 'alerts',
  '/mediators': 'mediators',
  '/exchange': 'exchange',
  '/guide': 'guide',
  '/about': 'about',
  '/login': 'login',
  '/register': 'register',
}

function pageGroup(pathname) {
  const path = pathname.replace(/\/+$/, '') || '/'

  if (path === '/admin' || path.startsWith('/admin/')) {
    return null
  }

  if (path.startsWith('/digital-services/')) {
    return 'digital'
  }

  if (path.startsWith('/mediators/')) {
    return 'mediators'
  }

  if (path.startsWith('/exchange/')) {
    return 'exchange'
  }

  if (path === '/blog' || path.startsWith('/blog/')) {
    return 'seo'
  }

  return PAGE_GROUPS[path] || 'other'
}

function browserId(create = true) {
  let id = localStorage.getItem(BROWSER_KEY)

  if (
    id &&
    !/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(id)
  ) {
    id = null
  }

  if (!id && create) {
    id = crypto.randomUUID()
    localStorage.setItem(BROWSER_KEY, id)
  }

  return id
}

let cachedDeviceHints = null

async function getDeviceHints() {
  if (!cachedDeviceHints) {
    cachedDeviceHints = (async () => {
      const hints = {
        ipad_like:
          navigator.platform === 'MacIntel' &&
          navigator.maxTouchPoints > 1,
      }

      try {
        if (navigator.userAgentData?.getHighEntropyValues) {
          const data = await Promise.race([
            navigator.userAgentData.getHighEntropyValues([
              'model',
              'platformVersion',
            ]),
            new Promise(resolve =>
              setTimeout(() => resolve(null), 800),
            ),
          ])

          if (data?.model) {
            hints.model = String(data.model).slice(0, 80)
          }

          if (data?.platformVersion) {
            hints.platform_version =
              String(data.platformVersion).slice(0, 30)
          }
        }
      } catch {
        // Fall back to ordinary User-Agent detection.
      }

      return hints
    })()
  }

  return {
    ...await cachedDeviceHints,
    pwa:
      window.matchMedia('(display-mode: standalone)').matches ||
      navigator.standalone === true,
  }
}

async function sendPresence(browser, page, event, token, signal) {
  const base = String(API_BASE_URL).replace(/\/+$/, '')

  const headers = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  }

  if (token) {
    headers.Authorization = `Bearer ${token}`
  }

  return fetch(`${base}/monitoring/live-presence`, {
    method: 'POST',
    credentials: 'same-origin',
    cache: 'no-store',
    headers,
    signal,
    body: JSON.stringify({
      browser,
      page,
      event,
      ...(event === 'heartbeat'
        ? { device_hints: await getDeviceHints() }
        : {}),
    }),
  })
}

export default function LivePresenceTracker() {
  const { pathname } = useLocation()

  useEffect(() => {
    const page = pageGroup(pathname)
    if (!page) return

    let active = true
    let running = false
    let pending = false
    let request = null

    async function refresh() {
      if (!active) return

      if (running) {
        pending = true
        return
      }

      running = true
      let timeout = null

      try {
        const excluded =
          localStorage.getItem(PRIVACY_KEY) === '1' ||
          Boolean(getAdminToken())

        const id = browserId(!excluded && !document.hidden)

        if (!id) return

        if (document.hidden && !excluded) return

        const token = getCustomerToken()
        const event = excluded ? 'leave' : 'heartbeat'
        const now = Date.now()

        if (
          lastSentEvent === event &&
          lastSentToken === token &&
          now - lastSentAt < MIN_REQUEST_INTERVAL
        ) {
          return
        }

        lastSentAt = now
        lastSentToken = token
        lastSentEvent = event

        request = new AbortController()

        timeout = window.setTimeout(
          () => request?.abort(),
          REQUEST_TIMEOUT,
        )

        const response = await sendPresence(
          id,
          page,
          event,
          token,
          request.signal,
        )

        if (
          response.status === 401 &&
          active &&
          token === getCustomerToken()
        ) {
          // Do not change customer authentication from analytics.
          // Remove the stale presence using the browser identifier.
          await sendPresence(
            id,
            page,
            'leave',
            null,
            request.signal,
          )
        }
      } catch {
        // Presence tracking must never interrupt the website.
      } finally {
        if (timeout !== null) {
          window.clearTimeout(timeout)
        }

        running = false
        request = null

        if (active && pending) {
          pending = false
          refresh()
        }
      }
    }

    function sessionChanged() {
      refresh()
    }

    function storageChanged(event) {
      if (
        event.key === null ||
        event.key === PRIVACY_KEY ||
        event.key === BROWSER_KEY ||
        event.key === 'noscam_customer_token' ||
        event.key === 'noscam_admin_token' ||
        event.key === 'noscam_customer_token_expires_at' ||
        event.key === 'noscam_admin_token_expires_at'
      ) {
        refresh()
      }
    }

    refresh()

    const timer = window.setInterval(refresh, INTERVAL)

    document.addEventListener('visibilitychange', refresh)

    window.addEventListener('focus', refresh)
    window.addEventListener('pageshow', refresh)
    window.addEventListener('storage', storageChanged)
    window.addEventListener(
      'noscam-customer-session-changed',
      sessionChanged,
    )
    window.addEventListener(
      'noscam-auth-expired',
      sessionChanged,
    )
    window.addEventListener(
      'noscam-analytics-privacy-changed',
      sessionChanged,
    )

    return () => {
      active = false
      window.clearInterval(timer)
      request?.abort()

      document.removeEventListener('visibilitychange', refresh)

      window.removeEventListener('focus', refresh)
      window.removeEventListener('pageshow', refresh)
      window.removeEventListener('storage', storageChanged)
      window.removeEventListener(
        'noscam-customer-session-changed',
        sessionChanged,
      )
      window.removeEventListener(
        'noscam-auth-expired',
        sessionChanged,
      )
      window.removeEventListener(
        'noscam-analytics-privacy-changed',
        sessionChanged,
      )
    }
  }, [pathname])

  return null
}
