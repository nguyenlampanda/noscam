export function registerPwa() {
  if (
    !import.meta.env.PROD ||
    typeof window === 'undefined' ||
    !window.isSecureContext ||
    !('serviceWorker' in navigator)
  ) {
    return
  }

  const register = async () => {
    try {
      const registration =
        await navigator.serviceWorker.register(
          '/service-worker.js',
          {
            scope: '/',
            updateViaCache: 'none',
          }
        )

      const notifyUpdate = () => {
        if (
          registration.waiting &&
          navigator.serviceWorker.controller
        ) {
          window.dispatchEvent(
            new Event('noscam-pwa-update')
          )
        }
      }

      const watchWorker = worker => {
        if (!worker) return

        worker.addEventListener(
          'statechange',
          notifyUpdate
        )
      }

      watchWorker(registration.installing)

      registration.addEventListener(
        'updatefound',
        () => watchWorker(registration.installing)
      )

      notifyUpdate()

      const checkUpdate = () => {
        if (
          document.visibilityState === 'visible' &&
          navigator.onLine
        ) {
          registration.update().catch(() => {})
        }
      }

      window.addEventListener(
        'online',
        checkUpdate
      )

      document.addEventListener(
        'visibilitychange',
        checkUpdate
      )
    } catch {
      // PWA must never block the application.
    }
  }

  if (document.readyState === 'complete') {
    void register()
  } else {
    window.addEventListener('load', register, {
      once: true,
    })
  }
}
