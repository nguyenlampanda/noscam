import { useEffect, useState } from 'react'
import { getCustomerToken } from '../../services/customerService'

function readToken() {
  if (typeof window === 'undefined') return null

  try {
    return getCustomerToken()
  } catch {
    return null
  }
}

export default function useCustomerSession() {
  const [token, setToken] = useState(null)

  useEffect(() => {
    const sync = () => setToken(readToken())

    sync()

    const events = [
      'storage',
      'focus',
      'noscam-customer-updated',
      'noscam-auth-expired',
      'noscam-customer-session-changed',
    ]

    events.forEach(event =>
      window.addEventListener(event, sync)
    )

    const timer = window.setInterval(sync, 1000)

    return () => {
      events.forEach(event =>
        window.removeEventListener(event, sync)
      )
      window.clearInterval(timer)
    }
  }, [])

  return token
}
