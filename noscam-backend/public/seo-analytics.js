(() => {
  'use strict'

  const SESSION_KEY = 'noscam_analytics_session'
  const page = location.pathname.replace(/\/+$/, '') || '/'

  let running = false
  let viewed = false
  let lastSession = null

  function source() {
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

  function session() {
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
      now - data.last > 1800000
    ) {
      data = {
        id: crypto.randomUUID(),
        version: 2,
        source: source(),
      }
    }

    data.last = now

    sessionStorage.setItem(
      SESSION_KEY,
      JSON.stringify(data)
    )

    return data
  }

  async function refresh() {
    if (running || document.hidden) return

    running = true

    try {
      if (
        localStorage.getItem('noscam_admin_token') ||
        localStorage.getItem('noscam_analytics_optout') === '1'
      ) return

      const data = session()

      if (lastSession !== data.id) {
        viewed = false
        lastSession = data.id
      }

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
            session: data.id,
            page,
            source: data.source,
            event: viewed ? 'heartbeat' : 'view',
          }),
        }
      )

      if (response.ok) viewed = true
    } catch {
      // Analytics must never interrupt SEO pages.
    } finally {
      running = false
    }
  }

  function trackSeoCta(event) {
    try {
      if (!event.isTrusted) return

      if (
        localStorage.getItem('noscam_admin_token') ||
        localStorage.getItem('noscam_analytics_optout') === '1'
      ) return

      const target = event.target

      if (!(target instanceof Element)) return

      const link = target.closest(
        'a[data-seo-cta][data-seo-position]'
      )

      if (!link) return

      const article = link.closest('[data-seo-slug]')

      if (!article) return

      const slug = article.dataset.seoSlug
      const cta = link.dataset.seoCta
      const position = link.dataset.seoPosition

      if (!/^[a-z0-9-]{1,119}$/.test(slug || '')) return
      if (`/${slug}` !== page) return

      if (!['service', 'zalo', 'phone'].includes(cta)) return

      if (!['top', 'pricing', 'bottom'].includes(position)) return

      const data = session()

      const payload = JSON.stringify({
        event_id: crypto.randomUUID(),
        session: data.id,
        page,
        source: data.source,
        cta,
        position,
      })

      const endpoint = '/api/monitoring/seo-cta'

      const body = new Blob(
        [payload],
        { type: 'application/json' }
      )

      if (
        typeof navigator.sendBeacon === 'function' &&
        navigator.sendBeacon(endpoint, body)
      ) return

      fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        keepalive: true,
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
        },
        body: payload,
      }).catch(() => {})
    } catch {
      // CTA analytics must never interrupt navigation.
    }
  }

  document.addEventListener('click', trackSeoCta, true)

  document.addEventListener('auxclick', event => {
    if (event.button === 1) trackSeoCta(event)
  }, true)

  const button = document.getElementById(
    'seo-analytics-toggle'
  )

  const status = document.getElementById(
    'seo-analytics-status'
  )

  function updatePrivacy() {
    try {
      const disabled = localStorage.getItem(
        'noscam_analytics_optout'
      ) === '1'

      if (button) {
        button.textContent = disabled
          ? 'Bật thống kê truy cập'
          : 'Tắt thống kê truy cập'

        button.setAttribute(
          'aria-pressed',
          String(disabled)
        )
      }

      if (status) {
        status.textContent = disabled
          ? 'Thống kê phiên: Đã tắt'
          : 'Thống kê phiên: Đang bật'
      }
    } catch {
      if (button) button.disabled = true
    }
  }

  button?.addEventListener('click', () => {
    try {
      const disabled = localStorage.getItem(
        'noscam_analytics_optout'
      ) === '1'

      localStorage.setItem(
        'noscam_analytics_optout',
        disabled ? '0' : '1'
      )

      if (!disabled) {
        sessionStorage.removeItem(SESSION_KEY)
      }

      updatePrivacy()
    } catch {
      if (status) {
        status.textContent =
          'Không thể lưu lựa chọn.'
      }
    }
  })

  updatePrivacy()

  let timer = null

  function start() {
    if (timer !== null) return

    refresh()
    timer = setInterval(refresh, 120000)

    document.addEventListener(
      'visibilitychange',
      refresh
    )
  }

  function stop() {
    clearInterval(timer)
    timer = null

    document.removeEventListener(
      'visibilitychange',
      refresh
    )
  }

  window.addEventListener('pagehide', stop)
  window.addEventListener('pageshow', start)

  start()
})()
