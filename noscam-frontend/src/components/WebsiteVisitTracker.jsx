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

    const rawSource = (
      params.get('utm_source') || ''
    ).trim().toLowerCase()

    const medium = (
      params.get('utm_medium') || ''
    ).trim().toLowerCase()

    const aliases = {
      google: 'google_organic',
      instagram: 'instagram',
      ig: 'instagram',
      facebook: 'facebook',
      fb: 'facebook',
      meta: 'facebook',
      tiktok: 'tiktok',
      youtube: 'youtube',
      yt: 'youtube',
      zalo: 'zalo',
      bing: 'bing',
    }

    const social = [
      'facebook',
      'instagram',
      'tiktok',
      'youtube',
      'zalo',
    ]

    let platform = Object.prototype.hasOwnProperty.call(
      aliases,
      rawSource
    ) ? aliases[rawSource] : null

    let referrerSource = null

    if (document.referrer) {
      try {
        const host = new URL(
          document.referrer
        ).hostname.toLowerCase()

        if (host !== location.hostname) {
          for (const name of [
            'google',
            'facebook',
            'instagram',
            'tiktok',
            'youtube',
            'bing',
            'zalo',
          ]) {
            if (host.split('.').includes(name)) {
              referrerSource = name === 'google'
                ? 'google_organic'
                : name
              break
            }
          }

          if (
            host === 'youtu.be' ||
            host.endsWith('.youtu.be')
          ) {
            referrerSource = 'youtube'
          }

          if (
            host === 'zalo.me' ||
            host.endsWith('.zalo.me')
          ) {
            referrerSource = 'zalo'
          }
        }
      } catch {
        // Invalid referrer must not interrupt tracking.
      }
    }

    platform = platform || referrerSource

    const paidMedium =
      /^(cpc|ppc|paid|paidsearch|paid_search|paid-search|paid_social|paid-social|social_paid|paidsocial|display|cpm|cpv|ads|retargeting)$/
        .test(medium)

    const explicitPaidSocial =
      /^(paid_social|paid-social|social_paid|paidsocial)$/
        .test(medium)

    const searchClickId = [
      'gclid',
      'gbraid',
      'wbraid',
      'msclkid',
    ].some(key => params.has(key))

    if (
      explicitPaidSocial ||
      (paidMedium && social.includes(platform))
    ) {
      return 'paid_social'
    }

    if (
      searchClickId ||
      (
        paidMedium &&
        ['google_organic', 'bing'].includes(platform)
      ) ||
      /^(paidsearch|paid_search|paid-search)$/.test(medium)
    ) {
      return 'paid_search'
    }

    if (paidMedium) return 'other'

    if (platform) return platform

    if (!document.referrer) return 'direct'

    try {
      if (
        new URL(document.referrer).hostname ===
        location.hostname
      ) {
        return 'direct'
      }
    } catch {
      return 'other'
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
