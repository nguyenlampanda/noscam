import { useEffect } from 'react'
import { useLocation } from 'react-router-dom'
import { getAdminToken } from '../services/adminService'

const pages = new Set([
  '/',
  '/social-services',
  '/digital-services',
  '/search',
  '/report',
  '/alerts',
  '/community',
  '/mediators',
  '/guide',
  '/about',
  '/blog',
  '/exchange',
  '/login',
  '/register',
])

const SESSION_KEY = 'noscam_analytics_session'

function getSource() {
  try {

      const params = new URLSearchParams(location.search)
      const medium = (
        params.get('utm_medium') || ''
      ).toLowerCase()

      if (
        ['gclid', 'gbraid', 'wbraid', 'msclkid'].some(
          key => params.has(key)
        ) ||
        ['cpc', 'ppc', 'paidsearch', 'paid_search'].includes(medium)
      ) {
        return 'paid_search'
      }

    if (!document.referrer) return 'direct'

    const host = new URL(document.referrer).hostname

    if (host === window.location.hostname) {
      return 'direct'
    }

    for (const name of [
      'google',
      'facebook',
      'tiktok',
      'instagram',
      'youtube',
      'bing',
    ]) {
      if (host.split('.').includes(name)) {
        return name === 'google' ? 'google_organic' : name
      }
    }

    return 'other'
  } catch {
    return 'other'
  }
}

function getSession() {
  const now = Date.now()

  let data

  try {
    data = JSON.parse(
      sessionStorage.getItem(SESSION_KEY)
    )
  } catch {
    data = null
  }

  if (
    !data?.id ||
      data.version !== 2 ||
      !Number.isFinite(data.last) ||
      now < data.last ||
    now - data.last > 30 * 60 * 1000
  ) {
    data = {
      id: crypto.randomUUID(),
        version: 2,
      source: getSource(),
    }
  }

  data.last = now

  sessionStorage.setItem(
    SESSION_KEY,
    JSON.stringify(data)
  )

  return data
}

export default function WebsiteVisitTracker() {
  const { pathname } = useLocation()

  useEffect(() => {
    if (!pages.has(pathname)) return

    let running = false
    let disposed = false
    let viewed = false
    let lastSession = null

    async function send(event) {
      if (
        disposed ||
        running ||
        document.hidden
      ) return

      running = true

      try {
        // Do not transmit analytics from admin browsers.
        if (
          getAdminToken() ||
          localStorage.getItem('noscam_analytics_optout') === '1'
        ) return

        const visitor = getSession()

        if (lastSession !== visitor.id) {
          lastSession = visitor.id
          viewed = false
        }

        event = viewed ? 'heartbeat' : 'view'


        const response = await fetch(
          '/api/monitoring/visit',
          {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
              Accept: 'application/json',
              'Content-Type': 'application/json',
            },
            body: JSON.stringify({
              session: visitor.id,
              page: pathname,
              source: visitor.source,
              event,
            }),
          },
        )

        if (response.ok && event === 'view') {
          viewed = true
        }
      } catch {
        // Analytics must not interrupt normal website use.
      } finally {
        running = false
      }
    }

    function refresh() {
      send(viewed ? 'heartbeat' : 'view')
    }

    refresh()

    const timer = window.setInterval(
      refresh,
      120000,
    )

    document.addEventListener(
      'visibilitychange',
      refresh,
    )

    return () => {
      disposed = true

      window.clearInterval(timer)

      document.removeEventListener(
        'visibilitychange',
        refresh,
      )
    }
  }, [pathname])

  return null
}
