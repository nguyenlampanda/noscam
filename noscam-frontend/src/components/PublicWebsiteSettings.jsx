import {
  createContext,
  useContext,
  useEffect,
  useState,
} from 'react'
import apiClient from '../services/apiClient'

const PublicSettingsContext = createContext(null)

const textLimits = {
  'notice.message': 500,
  'wallet.instructions': 1000,
  'orders.instructions': 1000,
  'support.message': 1000,
  'maintenance.message': 1000,
}

function normalizePublicSettings(data) {
  if (
    !data ||
    typeof data['notice.enabled'] !== 'boolean'
  ) return null

  const values = {
    'notice.enabled': data['notice.enabled'],
  }

  for (const [key, max] of Object.entries(textLimits)) {
    const value = data[key]

    // Compatible with the earlier two-field API.
    if (value === undefined && key !== 'notice.message') {
      values[key] = ''
      continue
    }

    if (
      typeof value !== 'string' ||
      Array.from(value).length > max
    ) return null

    values[key] = value
  }

  return values
}

export function PublicWebsiteSettingsProvider({ children }) {
  const [values, setValues] = useState(null)

  useEffect(() => {
    let active = true
    let pending = false
    let controller
    let timeout
    let lastSuccess = 0

    async function refresh() {
      if (
        !active ||
        pending ||
        document.hidden ||
        Date.now() - lastSuccess < 60000
      ) return

      pending = true
      controller = new AbortController()

      timeout = setTimeout(
        () => controller.abort(),
        10000
      )

      try {
        const response = await apiClient.get(
          '/website-settings',
          { signal: controller.signal }
        )

        const data = response?.data

        if (
          active &&
          typeof data?.['notice.enabled'] === 'boolean' &&
          typeof data?.['notice.message'] === 'string'
        ) {
          lastSuccess = Date.now()

          setValues(normalizePublicSettings(data))
        } else if (active) {
          setValues(null)
        }
      } catch {
        // Never keep an unverified notice after refresh failure.
        if (active) setValues(null)
      } finally {
        clearTimeout(timeout)
        pending = false
      }
    }

    void refresh()

    const interval = setInterval(refresh, 120000)

    function expireStaleNotice() {
      if (
        active &&
        lastSuccess &&
        Date.now() - lastSuccess >= 180000
      ) {
        setValues(null)
      }
    }

    const expiryInterval = setInterval(
      expireStaleNotice,
      15000
    )

    function onVisibilityChange() {
      expireStaleNotice()
      void refresh()
    }

    document.addEventListener(
      'visibilitychange', onVisibilityChange
    )

    return () => {
      active = false
      controller?.abort()
      clearTimeout(timeout)
      clearInterval(interval)
      clearInterval(expiryInterval)

      document.removeEventListener(
        'visibilitychange', onVisibilityChange
      )
    }
  }, [])

  return (
    <PublicSettingsContext.Provider value={values}>
      {children}
    </PublicSettingsContext.Provider>
  )
}

export function usePublicWebsiteSettings() {
  return useContext(PublicSettingsContext)
}

export function PublicSettingText({
  settingKey,
  label,
  className = '',
}) {
  const values = usePublicWebsiteSettings()
  const value = values?.[settingKey]

  if (
    typeof value !== 'string' ||
    !/[^\\s\\p{Z}\\uFEFF]/u.test(value)
  ) return null

  return (
    <aside
      aria-label={label}
      data-public-setting={settingKey}
      className={
        'box-border w-full min-w-0 max-w-full overflow-hidden rounded-xl border border-blue-100 ' +
        'bg-blue-50 p-3 text-sm leading-6 text-blue-800 ' +
        className
      }
    >
      <p className="block w-full min-w-0 max-w-full whitespace-pre-wrap break-words [overflow-wrap:anywhere]">
        {value}
      </p>
    </aside>
  )
}
