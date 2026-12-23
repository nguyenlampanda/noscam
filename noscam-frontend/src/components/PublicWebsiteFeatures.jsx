import {
  createContext,
  useContext,
  useEffect,
  useState,
} from 'react'

import apiClient from '../services/apiClient'

import {
  normalizeFeatures,
  setFeatureSnapshot,
  featureBlocked,
  featureMessage,
} from '../services/websiteFeaturePolicy.mjs'

const FeatureContext = createContext(null)

export function PublicWebsiteFeaturesProvider({ children }) {
  const [values, setValues] = useState(null)

  useEffect(() => {
    let active = true
    let pending = false
    let controller
    let timeout
    let verifiedAt = 0

    function publish(data) {
      if (!active) return

      const next = setFeatureSnapshot(data)
      verifiedAt = next ? Date.now() : 0
      setValues(next)
    }

    function expire() {
      if (verifiedAt && Date.now() - verifiedAt >= 90000) {
        publish(null)
      }
    }

    async function refresh() {
      expire()

      if (!active || pending || document.hidden) return

      pending = true
      controller = new AbortController()
      timeout = setTimeout(() => controller.abort(), 10000)

      try {
        const response = await apiClient.get(
          '/website-features',
          { signal: controller.signal }
        )

        const data = normalizeFeatures(response?.data)

        if (data) publish(data)
        else expire()
      } catch {
        expire()
      } finally {
        clearTimeout(timeout)
        pending = false
      }
    }

    function onVisibility() {
      expire()
      if (!document.hidden) void refresh()
    }

    void refresh()

    const interval = setInterval(refresh, 30000)
    const expiry = setInterval(expire, 5000)

    document.addEventListener('visibilitychange', onVisibility)

    return () => {
      active = false
      controller?.abort()
      clearTimeout(timeout)
      clearInterval(interval)
      clearInterval(expiry)
      document.removeEventListener('visibilitychange', onVisibility)
      setFeatureSnapshot(null)
    }
  }, [])

  return (
    <FeatureContext.Provider value={values}>
      {children}
    </FeatureContext.Provider>
  )
}

export function usePublicWebsiteFeatures() {
  return useContext(FeatureContext)
}

export function useFeatureAvailability(feature) {
  const values = usePublicWebsiteFeatures()

  return {
    blocked: featureBlocked(values, feature),
    message: featureMessage(values, feature),
    verified: values !== null,
  }
}

export function FeatureUnavailable({ feature, className = '' }) {
  const { blocked, message } = useFeatureAvailability(feature)

  if (!blocked) return null

  return (
    <aside
      role="status"
      data-feature-unavailable={feature}
      className={
        'w-full min-w-0 rounded-xl border border-slate-200 ' +
        'bg-slate-50 p-3 text-sm leading-6 text-slate-700 ' +
        className
      }
    >
      {message}
    </aside>
  )
}
