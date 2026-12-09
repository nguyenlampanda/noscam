let pendingPrompt = null
let installed = false

export function getInstallPrompt() {
  return pendingPrompt
}

export function wasInstalled() {
  return installed
}

export function clearInstallPrompt() {
  pendingPrompt = null
}

if (
  import.meta.env.PROD &&
  typeof window !== 'undefined'
) {
  window.addEventListener(
    'beforeinstallprompt',
    event => {
      event.preventDefault()
      pendingPrompt = event

      window.dispatchEvent(
        new Event('noscam-pwa-install-ready')
      )
    }
  )

  window.addEventListener(
    'appinstalled',
    () => {
      installed = true
      pendingPrompt = null
    }
  )
}
