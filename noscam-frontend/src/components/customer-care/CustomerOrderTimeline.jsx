import { useEffect, useState } from 'react'
import customerService, {
  getCustomerToken,
} from '../../services/customerService'

export default function CustomerOrderTimeline({ orderId }) {
  const [open, setOpen] = useState(false)
  const [items, setItems] = useState([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState(false)
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    if (!open) return

    const controller = new AbortController()
    const token = getCustomerToken()

    setLoading(true)
    setError(false)

    customerService
      .careOrderTimeline(orderId, page, controller.signal)
      .then(response => {
        if (
          controller.signal.aborted ||
          token !== getCustomerToken()
        ) return

        const data = response?.data?.events

        if (!Array.isArray(data?.data)) {
          throw new Error('Invalid timeline response')
        }

        setItems(data.data)
        setLastPage(data.last_page || 1)
      })
      .catch(() => {
        if (!controller.signal.aborted) setError(true)
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false)
      })

    return () => controller.abort()
  }, [open, orderId, page, revision])

  return (
    <section className="mt-4 rounded-xl border border-slate-200 bg-white">
      <button
        type="button"
        aria-expanded={open}
        onClick={() => setOpen(value => !value)}
        className="flex min-h-11 w-full items-center justify-between gap-2 px-4 py-3 text-left text-sm font-bold text-slate-800"
      >
        Lịch sử diễn biến đơn hàng
        <span aria-hidden="true">{open ? '−' : '+'}</span>
      </button>

      {open && (
        <div className="border-t border-slate-100 p-4">
          {loading ? (
            <p className="text-xs text-slate-500">
              Đang tải lịch sử...
            </p>
          ) : error ? (
            <button
              type="button"
              onClick={() => setRevision(value => value + 1)}
              className="text-xs font-bold text-blue-600"
            >
              Không tải được lịch sử. Thử lại
            </button>
          ) : items.length === 0 ? (
            <p className="text-xs leading-5 text-slate-500">
              Chưa có sự kiện được ghi nhận. Bạn vẫn có thể
              xem trạng thái hiện tại trong chi tiết đơn hàng.
            </p>
          ) : (
            <ol className="space-y-4 border-l-2 border-blue-100 pl-4">
              {items.map(item => (
                <li key={item.id} className="relative">
                  <span className="absolute -left-[22px] top-1 h-2.5 w-2.5 rounded-full bg-blue-500 ring-4 ring-white" />

                  <div className="text-sm font-bold text-slate-800">
                    {item.title}
                  </div>

                  <p className="mt-1 break-words text-xs leading-5 text-slate-600">
                    {item.message}
                  </p>

                  <time className="mt-1 block text-[11px] text-slate-400">
                    {new Date(item.occurred_at).toLocaleString(
                      'vi-VN',
                      { timeZone: 'Asia/Ho_Chi_Minh' },
                    )}
                  </time>
                </li>
              ))}
            </ol>
          )}

          {!loading && !error && (
            <div className="mt-4 flex flex-wrap items-center gap-3 text-xs font-bold text-blue-600">
              <button
                type="button"
                onClick={() => setRevision(value => value + 1)}
              >
                Cập nhật
              </button>

              {page > 1 && (
                <button
                  type="button"
                  onClick={() => setPage(value => value - 1)}
                >
                  Trang trước
                </button>
              )}

              {page < lastPage && (
                <button
                  type="button"
                  onClick={() => setPage(value => value + 1)}
                >
                  Trang sau
                </button>
              )}
            </div>
          )}
        </div>
      )}
    </section>
  )
}
