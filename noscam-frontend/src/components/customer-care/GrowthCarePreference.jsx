
import { useEffect, useState } from 'react'
import apiClient from '../../services/apiClient'
import { getCustomerToken } from '../../services/customerService'

export default function GrowthCarePreference() {
  const [enabled, setEnabled] = useState(false)
  const [ready, setReady] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  const endpoint = '/customer-care/growth-preference'
  const auth = () => ({
    headers: { Authorization: `Bearer ${getCustomerToken()}` },
  })

  useEffect(() => {
    let active = true
    apiClient.get(endpoint, auth()).then(result => {
      if (active) {
        setEnabled(Boolean(result.enabled))
        setReady(true)
      }
    }).catch(() => {
      if (active) setError('Không tải được tùy chọn.')
    })
    return () => { active = false }
  }, [])

  async function toggle() {
    setBusy(true)
    setError('')
    try {
      const result = await apiClient.put(endpoint, {
        enabled: !enabled,
      }, auth())
      setEnabled(Boolean(result.enabled))
    } catch {
      setError('Không lưu được tùy chọn.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4">
      <div className="min-w-0 flex-1">
        <h2 className="text-sm font-bold">Nhắc quay lại NoScam</h2>
        <p className="mt-1 text-xs text-slate-500">
          Nhận lời nhắc qua chuông thông báo, tối đa một lần mỗi 30 ngày.
        </p>
        {error && <p className="mt-1 text-xs text-red-700">{error}</p>}
      </div>
      <button type="button" role="switch" aria-checked={enabled}
        aria-label="Nhắc quay lại NoScam"
        disabled={!ready || busy} onClick={toggle}
        className={'rounded-lg px-4 py-2 text-sm font-semibold disabled:opacity-50 ' +
          (enabled ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600')}>
        {enabled ? 'Đang bật' : 'Đang tắt'}
      </button>
    </section>
  )
}
