import { useCallback, useEffect, useRef, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import customerService, {
  getCustomerToken,
} from '../../services/customerService'
import {
  createChatEcho,
  disconnectChatEcho,
} from '../../services/chatRealtime'

function formatTime(value) {
  const date = new Date(value)

  if (!value || Number.isNaN(date.getTime())) return ''

  return date.toLocaleString('vi-VN', {
    timeZone: 'Asia/Ho_Chi_Minh',
    hour: '2-digit',
    minute: '2-digit',
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  })
}

export default function CustomerNotificationBell({
  userId,
  mobile = false,
}) {
  const navigate = useNavigate()
  const location = useLocation()

  const [enabled, setEnabled] = useState(false)

  useEffect(() => {
    const media = window.matchMedia('(min-width: 1024px)')

    const update = () =>
      setEnabled(mobile ? !media.matches : media.matches)

    update()

    media.addEventListener('change', update)

    return () => media.removeEventListener('change', update)
  }, [mobile])

  if (!enabled || !userId) return null

  return (
    <NotificationPanel
      key={`${userId}:${getCustomerToken()}`}
      userId={userId}
      mobile={mobile}
      navigate={navigate}
      pathname={location.pathname}
    />
  )
}

function NotificationPanel({
  userId,
  mobile,
  navigate,
  pathname,
}) {
  const [open, setOpen] = useState(false)
  const [count, setCount] = useState(0)
  const [items, setItems] = useState([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  const rootRef = useRef(null)
  const requestRef = useRef(null)
  const countRequestRef = useRef(null)
  const openRef = useRef(false)
  const aliveRef = useRef(true)
  const tokenRef = useRef(getCustomerToken())

  const valid = useCallback(() =>
    aliveRef.current &&
    Boolean(tokenRef.current) &&
    tokenRef.current === getCustomerToken()
  , [])

  const refreshCount = useCallback(async () => {
    if (!valid()) return

    countRequestRef.current?.abort()

    const controller = new AbortController()
    countRequestRef.current = controller

    try {
      const response = await customerService.careUnreadCount(
        controller.signal,
      )

      if (!valid() || controller.signal.aborted) return

      setCount(Math.max(
        0,
        Number(response?.data?.unread_count) || 0,
      ))
    } catch {
      // Giữ số thông báo gần nhất khi mất kết nối.
    }
  }, [valid])

  const load = useCallback(async (nextPage = 1) => {
    if (!valid()) return

    requestRef.current?.abort()
    countRequestRef.current?.abort()

    const controller = new AbortController()
    requestRef.current = controller

    setLoading(true)
    setError('')

    try {
      const response = await customerService.careNotifications(
        nextPage,
        controller.signal,
      )

      if (!valid() || controller.signal.aborted) return

      const data = response?.data

      if (!Array.isArray(data?.data)) {
        throw new Error('Invalid notification response')
      }

      setItems(data.data)
      setPage(data.current_page || nextPage)
      setLastPage(data.last_page || 1)
      setCount(Math.max(0, Number(response.unread_count) || 0))
    } catch (err) {
      if (valid() && !controller.signal.aborted) {
        setError('Không tải được thông báo. Vui lòng thử lại.')
      }
    } finally {
      if (valid() && !controller.signal.aborted) {
        setLoading(false)
      }
    }
  }, [valid])

  useEffect(() => {
    aliveRef.current = true

    let active = true
    let echo = null
    let debounce = null

    const isActive = () => active && valid()

    const refresh = () => {
      if (!isActive()) return
      if (document.visibilityState !== 'visible') return

      if (openRef.current) {
        load(1)
      } else {
        refreshCount()
      }
    }

    const onRealtime = () => {
      if (!isActive()) return
      window.clearTimeout(debounce)
      debounce = window.setTimeout(refresh, 500)
    }

    refreshCount()

    const timer = window.setInterval(refresh, 30000)

    document.addEventListener('visibilitychange', refresh)

    window.addEventListener(
      'noscam-customer-updated',
      refresh,
    )

    async function connect() {
      try {
        echo = await createChatEcho(
          tokenRef.current,
          isActive,
        )

        if (!echo || !isActive()) {
          disconnectChatEcho(echo)
          echo = null
          return
        }

        echo.private(`customer-care.${userId}`)
          .listen('.customer-care.updated', onRealtime)
      } catch {
        disconnectChatEcho(echo)
        echo = null
        // Polling tiếp tục hoạt động nếu Reverb không khả dụng.
      }
    }

    connect()

    return () => {
      active = false
      aliveRef.current = false

      requestRef.current?.abort()
      countRequestRef.current?.abort()

      window.clearInterval(timer)
      window.clearTimeout(debounce)

      document.removeEventListener('visibilitychange', refresh)

      window.removeEventListener(
        'noscam-customer-updated',
        refresh,
      )

      disconnectChatEcho(echo)
    }
  }, [userId, load, refreshCount, valid])

  useEffect(() => {
    openRef.current = open

    if (open) load(1)
  }, [open, load])

  useEffect(() => {
    setOpen(false)
  }, [pathname])

  useEffect(() => {
    if (!open) return

    const outside = (event) => {
      if (!rootRef.current?.contains(event.target)) {
        setOpen(false)
      }
    }

    const escape = (event) => {
      if (event.key === 'Escape') setOpen(false)
    }

    document.addEventListener('pointerdown', outside)
    document.addEventListener('keydown', escape)

    return () => {
      document.removeEventListener('pointerdown', outside)
      document.removeEventListener('keydown', escape)
    }
  }, [open])

  async function markAll() {
    if (busy || !valid()) return

    setBusy(true)
    setError('')

    try {
      await customerService.careMarkAllRead()

      if (valid()) await load(1)
    } catch {
      if (valid()) setError('Không thể đánh dấu đã đọc.')
    } finally {
      if (valid()) setBusy(false)
    }
  }

  async function select(item) {
    if (busy || !valid()) return

    setBusy(true)
    setError('')

    try {
      if (!item.read_at) {
        await customerService.careMarkRead(item.id)
      }

      if (!valid()) return

      setOpen(false)
      refreshCount()

      if (item.subject_type === 'social_order') {
        navigate(`/my-orders?order=${encodeURIComponent(item.subject_id)}`)
      } else if (item.subject_type === 'wallet_transaction') {
        navigate('/wallet')
      } else if (item.subject_type === 'customer_account') {
        navigate('/social-services')
      } else if (item.subject_type === 'chat_message') {
        window.dispatchEvent(
          new CustomEvent('noscam-open-customer-chat'),
        )
      }
    } catch {
      if (valid()) setError('Không thể mở thông báo. Vui lòng thử lại.')
    } finally {
      if (valid()) setBusy(false)
    }
  }

  return (
    <div ref={rootRef} className="relative shrink-0">
      <button
        type="button"
        aria-label={`Thông báo${count ? `, ${count} chưa đọc` : ''}`}
        aria-expanded={open}
        onClick={() => setOpen(value => !value)}
        className="relative flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 transition hover:bg-blue-50 hover:text-blue-600"
      >
        <svg
          aria-hidden="true"
          width="21"
          height="21"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          strokeWidth="1.8"
          strokeLinecap="round"
          strokeLinejoin="round"
        >
          <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/>
          <path d="M10 21h4"/>
        </svg>

        {count > 0 && (
          <span className="absolute -right-1 -top-1 min-w-5 rounded-full border-2 border-white bg-red-500 px-1 text-center text-[10px] font-black leading-4 text-white">
            {count > 99 ? '99+' : count}
          </span>
        )}
      </button>

      {open && (
        <section
          aria-label="Trung tâm thông báo"
          className={
            mobile
              ? 'fixed inset-x-3 top-16 z-[70] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl'
              : 'absolute right-0 top-full z-[70] mt-3 w-[380px] max-w-[calc(100vw-24px)] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl'
          }
        >
          <div className="flex items-center justify-between gap-2 border-b border-slate-100 p-4">
            <div>
              <div className="font-black text-slate-950">
                Thông báo
              </div>

              <div className="text-xs text-slate-500">
                {count} chưa đọc
              </div>
            </div>

            <button
              type="button"
              disabled={busy || count === 0}
              onClick={markAll}
              className="text-xs font-bold text-blue-600 disabled:opacity-40"
            >
              Đọc tất cả
            </button>
          </div>

          {error && (
            <div className="bg-red-50 p-3 text-xs text-red-600">
              {error}

              <button
                type="button"
                onClick={() => load(page)}
                className="ml-2 font-bold underline"
              >
                Thử lại
              </button>
            </div>
          )}

          <div
            aria-busy={loading}
            className="max-h-[min(60vh,420px)] overflow-y-auto"
          >
            {loading && items.length === 0 && (
              <p className="p-6 text-center text-sm text-slate-500">
                Đang tải thông báo...
              </p>
            )}

            {!loading && !error && items.length === 0 && (
              <p className="p-8 text-center text-sm text-slate-500">
                Bạn chưa có thông báo nào.
              </p>
            )}

            {items.map(item => (
              <button
                key={item.id}
                type="button"
                disabled={busy}
                onClick={() => select(item)}
                className={`flex w-full items-start gap-3 border-b border-slate-100 p-4 text-left transition hover:bg-slate-50 ${
                  item.read_at ? 'bg-white' : 'bg-blue-50/70'
                }`}
              >
                <span className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${
                  item.read_at ? 'bg-slate-300' : 'bg-blue-600'
                }`} />

                <span className="min-w-0 flex-1">
                  <span className="block text-sm font-bold text-slate-900">
                    {item.title}
                  </span>

                  <span className="mt-1 block break-words text-xs leading-5 text-slate-600">
                    {item.message}
                  </span>

                  <span className="mt-2 block text-[11px] text-slate-400">
                    {formatTime(item.occurred_at)}
                  </span>
                </span>
              </button>
            ))}
          </div>

          {lastPage > 1 && (
            <div className="flex items-center justify-between p-3 text-xs font-bold text-slate-600">
              <button
                type="button"
                disabled={loading || page <= 1}
                onClick={() => load(page - 1)}
                className="text-blue-600 disabled:opacity-30"
              >
                Trang trước
              </button>

              <span>{page}/{lastPage}</span>

              <button
                type="button"
                disabled={loading || page >= lastPage}
                onClick={() => load(page + 1)}
                className="text-blue-600 disabled:opacity-30"
              >
                Trang sau
              </button>
            </div>
          )}
        </section>
      )}
    </div>
  )
}
