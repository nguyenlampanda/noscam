import { useEffect, useState } from 'react'
import chatService from '../../services/chatService'

export default function AdminChatCustomerPicker({
  onSelect,
  disabled = false,
}) {
  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [items, setItems] = useState([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    if (!open) return

    let active = true

    const timer = setTimeout(async () => {
      setLoading(true)
      setItems([])
      setError('')

      try {
        const response = await chatService.admin.customers(query, page)
        if (!active) return

        const data = Array.isArray(response?.data)
          ? response
          : response?.data ?? response

        setItems(Array.isArray(data?.data) ? data.data : [])
        setLastPage(Number(data?.last_page) || 1)
      } catch {
        if (active) setError('Không tải được khách hàng.')
      } finally {
        if (active) setLoading(false)
      }
    }, 250)

    return () => {
      active = false
      clearTimeout(timer)
    }
  }, [open, query, page])

  return (
    <div className="border-b border-slate-200 p-3">
      <button
        type="button"
        disabled={disabled}
        onClick={() => setOpen(value => !value)}
        className="w-full rounded-xl bg-blue-600 px-3 py-2 text-sm font-bold text-white disabled:opacity-50"
      >
        {open ? 'Đóng tìm khách hàng' : '+ Nhắn tin mới'}
      </button>

      {open && (
        <div className="mt-3 space-y-2">
          <input
            value={query}
            maxLength={100}
            onChange={event => {
              setQuery(event.target.value)
              setPage(1)
            }}
            placeholder="Tên, username hoặc ID..."
            className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"
          />

          {loading && <p className="text-xs">Đang tìm...</p>}
          {error && <p role="alert" className="text-xs text-red-600">{error}</p>}

          {!loading && !error && !items.length && (
            <p className="text-xs text-slate-500">Không tìm thấy khách hàng.</p>
          )}

          <div className="max-h-60 overflow-y-auto">
            {items.map(user => (
              <button
                key={user.id}
                type="button"
                disabled={disabled || loading}
                onClick={() => {
                  onSelect(user.id)
                  setOpen(false)
                }}
                className="block w-full rounded-lg p-2 text-left text-sm hover:bg-blue-50"
              >
                <span className="block font-semibold">
                  {user.name || user.username}
                </span>
                <span className="block text-xs text-slate-500">
                  #{user.id} · @{user.username}
                </span>
              </button>
            ))}
          </div>

          <div className="flex justify-between text-xs">
            <button
              type="button"
              disabled={page <= 1 || loading}
              onClick={() => setPage(value => value - 1)}
            >Trước</button>
            <span>{page}/{lastPage}</span>
            <button
              type="button"
              disabled={page >= lastPage || loading}
              onClick={() => setPage(value => value + 1)}
            >Sau</button>
          </div>
        </div>
      )}
    </div>
  )
}
