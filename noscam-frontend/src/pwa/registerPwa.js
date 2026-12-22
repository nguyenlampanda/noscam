const PWA_UPDATE_INTERVAL = 60000

let registrationStarted = false

export function registerPwa() {
  if (
    !import.meta.env.PROD ||
    typeof window === 'undefined' ||
    !window.isSecureContext ||
    !('serviceWorker' in navigator)
  ) {
    return
  }

  if (registrationStarted) return

  registrationStarted = true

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

      const watchedWorkers = new WeakSet()

      const watchWorker = worker => {
        if (!worker || watchedWorkers.has(worker)) return

        watchedWorkers.add(worker)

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

      let updating = false
      let lastUpdateAttempt = Date.now()

      const checkUpdate = async () => {
        if (
          updating ||
          registration.installing ||
          registration.waiting ||
          document.visibilityState !== 'visible' ||
          !navigator.onLine ||
          Date.now() - lastUpdateAttempt < PWA_UPDATE_INTERVAL
        ) return

        updating = true
        lastUpdateAttempt = Date.now()

        try {
          await registration.update()
        } catch {
          // Keep the current application available.
        } finally {
          updating = false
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
      registrationStarted = false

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
