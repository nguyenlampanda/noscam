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
        return name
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
    now - data.last > 30 * 60 * 1000
  ) {
    data = {
      id: crypto.randomUUID(),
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
