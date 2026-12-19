(() => {
  'use strict'

  const BROWSER_KEY = 'noscam_live_browser_v1'
  const PRIVACY_KEY = 'noscam_analytics_optout'
  const CUSTOMER_KEY = 'noscam_customer_token'
  const ADMIN_KEY = 'noscam_admin_token'
  const INTERVAL = 30000

  // NOSCAM_PRESENCE_HARDENING_V1
  const MIN_REQUEST_INTERVAL = 5000
  const REQUEST_TIMEOUT = 10000

  let lastSentAt = 0
  let lastSentToken = null
  let lastSentEvent = null

  let timer = null
  let running = false
  let pending = false
  let active = false
  let request = null

  function token(key) {
    const value = localStorage.getItem(key)
    const expiry = Number(
      localStorage.getItem(`${key}_expires_at`)
    )

    if (
      !value ||
      !Number.isFinite(expiry) ||
      expiry <= Date.now()
    ) {
      return null
    }

    return value
  }

  function browserId(create) {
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

  async function send(id, event, customerToken, signal) {
    const headers = {
      Accept: 'application/json',
      'Content-Type': 'application/json',
    }

    if (customerToken) {
      headers.Authorization = `Bearer ${customerToken}`
    }

    return fetch('/api/monitoring/live-presence', {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers,
      signal,
      body: JSON.stringify({
        browser: id,
        page: 'seo',
        event,
        ...(event === 'heartbeat'
          ? { device_hints: await getDeviceHints() }
          : {}),
      }),
    })
  }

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
        Boolean(token(ADMIN_KEY))

      const id = browserId(
        !excluded && !document.hidden
      )

      if (!id) return

      if (document.hidden && !excluded) return

      const customerToken = token(CUSTOMER_KEY)
      const event = excluded ? 'leave' : 'heartbeat'
      const now = Date.now()

      if (
        lastSentEvent === event &&
        lastSentToken === customerToken &&
        now - lastSentAt < MIN_REQUEST_INTERVAL
      ) {
        return
      }

      lastSentAt = now
      lastSentToken = customerToken
      lastSentEvent = event

      request = new AbortController()

      timeout = window.setTimeout(
        () => request?.abort(),
        REQUEST_TIMEOUT
      )

      const response = await send(
        id,
        event,
        customerToken,
        request.signal
      )

      if (
        response.status === 401 &&
        active &&
        customerToken === token(CUSTOMER_KEY)
      ) {
        await send(
          id,
          'leave',
          null,
          request.signal
        )
      }
    } catch {
      // Presence must never interrupt SEO pages.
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

  function storageChanged(event) {
    if (
      event.key === null ||
      [
        BROWSER_KEY,
        PRIVACY_KEY,
        CUSTOMER_KEY,
        ADMIN_KEY,
        `${CUSTOMER_KEY}_expires_at`,
        `${ADMIN_KEY}_expires_at`,
      ].includes(event.key)
    ) {
      refresh()
    }
  }

  function start() {
    if (active) return

    active = true
    refresh()

    timer = window.setInterval(refresh, INTERVAL)

    document.addEventListener(
      'visibilitychange',
      refresh
    )

    window.addEventListener('focus', refresh)
    window.addEventListener('storage', storageChanged)
  }

  function stop() {
    active = false
    pending = false

    window.clearInterval(timer)
    timer = null

    request?.abort()

    document.removeEventListener(
      'visibilitychange',
      refresh
    )

    window.removeEventListener('focus', refresh)
    window.removeEventListener('storage', storageChanged)
  }

  document.addEventListener('click', event => {
    if (
      event.target instanceof Element &&
      event.target.closest('#seo-analytics-toggle')
    ) {
      queueMicrotask(refresh)
    }
  })

  window.addEventListener('pagehide', stop)
  window.addEventListener('pageshow', start)

  start()
})()
