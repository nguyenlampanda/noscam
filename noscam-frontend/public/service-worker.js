const CACHE_PREFIX = 'noscam-pwa-'
const CACHE_NAME = 'noscam-pwa-v1'
const OFFLINE_PAGE = '/pwa/offline.html'

const OFFLINE_ASSETS = [
  OFFLINE_PAGE,
  '/pwa/icon-192.png',
  '/pwa/offline.js',
]

self.addEventListener('install', event => {
  event.waitUntil((async () => {
    const cache = await caches.open(CACHE_NAME)

    const expectedTypes = {
      '/pwa/offline.html': 'text/html',
      '/pwa/icon-192.png': 'image/png',
      '/pwa/offline.js': 'javascript',
    }

    try {
      for (const path of OFFLINE_ASSETS) {
        const request = new Request(path, {
          cache: 'no-store',
          credentials: 'omit',
          redirect: 'error',
        })

        const response = await fetch(request)

        const type =
          response.headers.get('content-type') || ''

        if (
          !response.ok ||
          response.redirected ||
          !type.includes(expectedTypes[path])
        ) {
          throw new Error('Invalid offline asset: ' + path)
        }

        await cache.put(request, response)
      }
    } catch (error) {
      await caches.delete(CACHE_NAME)
      throw error
    }
  })())
})

self.addEventListener('activate', event => {
  event.waitUntil((async () => {
    const names = await caches.keys()

    await Promise.all(
      names
        .filter(name =>
          name.startsWith(CACHE_PREFIX) &&
          name !== CACHE_NAME
        )
        .map(name => caches.delete(name))
    )
  })())
})

self.addEventListener('fetch', event => {
  const request = event.request
  const url = new URL(request.url)

  // Never intercept writes or external requests.
  if (
    request.method !== 'GET' ||
    url.origin !== self.location.origin
  ) {
    return
  }

  // Never intercept API, admin or authentication requests.
  if (
    /^\/(?:api|admin|control-center|sanctum|broadcasting)(?:\/|$)/i
      .test(url.pathname) ||
    request.headers.has('Authorization') ||
    request.headers.has('Range')
  ) {
    return
  }

  // Only the explicitly approved public offline assets
  // may be served from Cache Storage.
  if (
    !url.search &&
    OFFLINE_ASSETS.includes(url.pathname)
  ) {
    event.respondWith((async () => {
      const cache = await caches.open(CACHE_NAME)
      const cached = await cache.match(url.pathname)

      return cached || fetch(request)
    })())

    return
  }

  // Always request real pages from the network.
  // Never store account pages or financial information.
  if (request.mode === 'navigate') {
    event.respondWith((async () => {
      try {
        return await fetch(request, { cache: 'no-store' })
      } catch {
        const cache = await caches.open(CACHE_NAME)
        const offline = await cache.match(OFFLINE_PAGE)

        return offline || new Response(
          'NoScam.vn: Vui lòng kiểm tra kết nối Internet.',
          {
            status: 503,
            headers: {
              'Content-Type': 'text/plain; charset=utf-8',
              'Cache-Control': 'no-store',
            },
          }
        )
      }
    })())
  }
})
