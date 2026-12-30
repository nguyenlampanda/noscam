import PromotionOrderSummary from '../components/PromotionOrderSummary'
import { useLocation as useCareLocation } from 'react-router-dom'
import { useRef as useCareRef } from 'react'
import CustomerOrderTimeline from '../components/customer-care/CustomerOrderTimeline'
import { useNavigate as useReorderNavigate } from 'react-router-dom'
import { draftFromOrder } from '../utils/customerOrderDraft.mjs'
import { customerOrderProgress, customerProgressLabel } from '../utils/customerOrderProgress.mjs'
import { CustomOrderDetail, customOrderStatusLabel, customOrderMoney } from '../components/social/CustomOrderHistory'
import './MyOrdersPage.css'
import { mergeOrderHistories } from '../utils/mergeOrderHistories.mjs'
import {
  useEffect,
  useMemo,
  useState,
} from 'react'
import {
  Link,
} from 'react-router-dom'
import {
  AnimatePresence,
  motion,
} from 'motion/react'
import PlatformIcon from '../components/social/PlatformIcon'
import customerService, { getCustomerToken } from '../services/customerService'
import useCustomerSession from '../components/customer-homepage/useCustomerSession'

function money(value) {
  return `${Math.round(
    Number(value || 0),
  ).toLocaleString('vi-VN')}đ`
}

function number(value) {
  return Number(
    value || 0,
  ).toLocaleString('vi-VN')
}

function dateTime(value) {
  if (!value) return '—'

  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'

  return new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Ho_Chi_Minh',
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
  }).format(date).replace(', ', ' ')
}

const statusMeta = {
  pending: {
    label: 'Chờ xử lý',
    badge:
      'bg-amber-50 text-amber-600 border-amber-100',
    dot: 'bg-amber-500',
    bar: 'bg-amber-500',
  },

  processing: {
    label: 'Đang xử lý',
    badge:
      'bg-blue-50 text-blue-600 border-blue-100',
    dot: 'bg-blue-500',
    bar: 'bg-blue-500',
  },

  in_progress: {
    label: 'Đang chạy',
    badge:
      'bg-violet-50 text-violet-600 border-violet-100',
    dot: 'bg-violet-500',
    bar: 'bg-violet-500',
  },

  completed: {
    label: 'Hoàn thành',
    badge:
      'bg-emerald-50 text-emerald-600 border-emerald-100',
    dot: 'bg-emerald-500',
    bar: 'bg-emerald-500',
  },

  partial: {
    label: 'Hoàn thành một phần',
    badge:
      'bg-orange-50 text-orange-600 border-orange-100',
    dot: 'bg-orange-500',
    bar: 'bg-orange-500',
  },

  cancelled: {
    label: 'Đã hủy',
    badge:
      'bg-slate-100 text-slate-600 border-slate-200',
    dot: 'bg-slate-500',
    bar: 'bg-slate-400',
  },

  failed: {
    label: 'Thất bại',
    badge:
      'bg-red-50 text-red-600 border-red-100',
    dot: 'bg-red-500',
    bar: 'bg-red-500',
  },
}

function refundStatusLabel(order) {
  const status = String(order?.status || '').toLowerCase()

  if (!['cancelled', 'canceled'].includes(status)) {
    return null
  }

  const total = Number(order?.sell_amount)
  const refunded = Number(order?.refunded_amount || 0)

  if (!Number.isFinite(total) || total <= 0 ||
      !Number.isFinite(refunded) || refunded < 0) {
    return 'Đã hủy · Chưa hoàn tiền'
  }

  if (refunded >= total - 0.0001) {
    return 'Đã hủy và hoàn tiền'
  }

  if (refunded > 0) {
    return 'Đã hủy · Hoàn một phần'
  }

  return 'Đã hủy · Chưa hoàn tiền'
}

function getStatus(order) {
  const status = order?.status
  const refundLabel = refundStatusLabel(order)

  if (refundLabel) {
    return {
      ...statusMeta.cancelled,
      label: refundLabel,
    }
  }

  return (
    statusMeta[status] || {
      label: status || 'Không rõ',
      badge:
        'bg-slate-100 text-slate-600 border-slate-200',
      dot: 'bg-slate-400',
      bar: 'bg-slate-400',
    }
  )
}

// NOSCAM_CUSTOMER_ORDER_ERROR_V1
function customerOrderError(order) {
  const code = order?.customer_error_code

  if (code === 'invalid_target') {
    return {
      title: 'Liên kết không hợp lệ',
      message: 'Vui lòng kiểm tra lại liên kết đã nhập.',
    }
  }

  if (code === 'order_failed') {
    return {
      title: 'Đơn hàng không thực hiện được',
      message: 'Vui lòng liên hệ hỗ trợ nếu cần thêm thông tin.',
    }
  }

  if (code === 'order_review') {
    return {
      title: 'Đơn hàng cần kiểm tra',
      message: 'Hệ thống đang kiểm tra kết quả xử lý đơn hàng.',
    }
  }

  return null
}

// NOSCAM_CUSTOMER_PROGRESS_V2
function progressOf(order) {
  return customerOrderProgress(order)
}



// Bound read-only history requests without retrying mutations.
async function readHistoryPage(read, timeoutMs = 10000) {
  let timer
  try {
    return await Promise.race([
      Promise.resolve().then(read),
      new Promise((_, reject) => {
        timer = setTimeout(() => {
          reject(new Error('Quá thời gian tải đơn hàng.'))
        }, timeoutMs)
      }),
    ])
  } finally {
    clearTimeout(timer)
  }
}

async function collectOrderHistory(read, isCurrent, timeoutMs = 10000) {
  const deadline = Date.now() + timeoutMs
  const orders = new Map()
  let lastPage = 1

  for (let page = 1; page <= lastPage; page++) {
    if (!isCurrent()) return null

    const remaining = deadline - Date.now()
    if (remaining <= 0) {
      throw new Error('Quá thời gian tải đơn hàng.')
    }

    const response = await readHistoryPage(
      () => read(page),
      remaining,
    )

    if (!isCurrent()) return null

    const items = Array.isArray(response?.data)
      ? response.data
      : response?.data?.data

    if (!Array.isArray(items)) {
      throw new Error('Dữ liệu đơn hàng không hợp lệ.')
    }

    for (const item of items) {
      if (item?.id == null) {
        throw new Error('Dữ liệu đơn hàng không hợp lệ.')
      }
      orders.set(String(item.id), item)
    }

    lastPage = Number(
      response?.last_page ?? response?.data?.last_page ?? 1
    )

    if (!Number.isSafeInteger(lastPage) || lastPage < 1) {
      throw new Error('Thông tin phân trang không hợp lệ.')
    }

    if (lastPage > 100) {
      throw new Error('Lịch sử vượt giới hạn tải. Vui lòng liên hệ hỗ trợ.')
    }
  }

  return [...orders.values()]
}

export default function MyOrdersPage() {
  const sessionToken = useCustomerSession()

  if (!sessionToken) {
    return (
      <main className="mx-auto min-h-[320px] max-w-6xl px-3 py-6 sm:px-6">
        <div role="status" className="rounded-2xl border border-slate-200 bg-white p-6 text-center text-sm text-slate-500">
          Vui lòng đăng nhập để xem đơn hàng.
        </div>
      </main>
    )
  }

  return <SocialOrderHistory key={sessionToken} sessionToken={sessionToken} />
}

function SocialOrderHistory({ sessionToken }) {

  const careLocation = useCareLocation()
  const careOpenedRef = useCareRef(null)
  const refreshHistoryRef = useCareRef(null)
  const cancelLockRef = useCareRef(false)
  const submittedCancellationsRef = useCareRef(new Set())
  const historyGeneration = useCareRef(0)
  const historyMounted = useCareRef(false)


  // NOSCAM_CUSTOMER_REORDER_V2
  const reorderNavigate = useReorderNavigate()

  function reorderCustomerOrder(item) {
    const draft = draftFromOrder(item)

    if (!draft) return

    reorderNavigate('/social-services', {
      state: { customerReorderDraft: draft },
    })
  }

  // NOSCAM_ORDER_PLATFORM_COMMENT_V1

  const [commentDialogOrder, setCommentDialogOrder] = useState(null)

const [cancelBusyId, setCancelBusyId] = useState(null)
  const [cancelDialogOrder, setCancelDialogOrder] = useState(null)
  const [cancelNotice, setCancelNotice] = useState(null)

  const [orders, setOrders] =
    useState([])

  const [loading, setLoading] =
    useState(true)

  const [error, setError] =
    useState('')
  const [historyLoaded, setHistoryLoaded] = useState(false)

  const [customOrders, setCustomOrders] = useState([])
  const [customLoading, setCustomLoading] = useState(true)
  const [customError, setCustomError] = useState('')
  const [customLoaded, setCustomLoaded] = useState(false)
  const [customRevision, setCustomRevision] = useState(0)

  // NOSCAM_MYORDERS_PAGINATION_V1
  const PAGE_SIZE = 10
  const [currentPage, setCurrentPage] = useState(1)

  const [search, setSearch] =
    useState('')


  useEffect(() => {
    let active = true
    let inFlight = false
    let pendingRefresh = false
    let lastSuccess = 0

    historyMounted.current = true

    const sameSession = () =>
      active &&
      getCustomerToken() === sessionToken

    const refreshOrders = async (force = false) => {
      if (!sameSession()) return
      if (!force && document.visibilityState !== 'visible') return

      if (inFlight) {
        if (force) pendingRefresh = true
        return
      }

      if (!force && Date.now() - lastSuccess < 60000) return

      inFlight = true
      const generation = ++historyGeneration.current

      const isCurrent = () =>
        sameSession() && historyGeneration.current === generation

      try {
        const result = await collectOrderHistory(
          page => customerService.orders(page),
          isCurrent,
        )

        if (!isCurrent() || result === null) return

        setOrders(result)
        setHistoryLoaded(true)
        setError('')
        lastSuccess = Date.now()
      } catch (err) {
        if (isCurrent()) {
          setError(err?.message || 'Không tải được đơn hàng.')
        }
      } finally {
        inFlight = false

        if (sameSession()) {
          setLoading(false)

          if (pendingRefresh) {
            pendingRefresh = false
            void refreshOrders(true)
          }
        }
      }
    }

    refreshHistoryRef.current = (invalidate = true) => {
      if (inFlight && !invalidate) return
      if (invalidate) historyGeneration.current++
      return refreshOrders(true)
    }

    void refreshOrders(true)

    const timer = window.setInterval(
      () => refreshOrders(),
      60000,
    )

    const onVisible = () => {
      if (document.visibilityState === 'visible') {
        void refreshOrders()
      }
    }

    document.addEventListener('visibilitychange', onVisible)

    return () => {
      active = false
      historyMounted.current = false
      historyGeneration.current++
      refreshHistoryRef.current = null
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', onVisible)
    }
  }, [
    sessionToken,
    historyMounted,
    historyGeneration,
    refreshHistoryRef,
  ])


  useEffect(() => {
    let active = true
    let running = false
    const isCurrent = () => active && getCustomerToken() === sessionToken

    async function refreshCustom(initial = false) {
      if (running || !isCurrent()) return
      running = true
      if (initial) setCustomLoading(true)
      try {
        const result = await collectOrderHistory(
          page => customerService.customOrders(page), isCurrent,
        )
        if (!isCurrent() || result === null) return
        setCustomOrders(result)
        setCustomLoaded(true)
        setCustomError('')
      } catch (err) {
        if (isCurrent()) setCustomError(err?.message || 'Không tải được đơn dịch vụ khác.')
      } finally {
        running = false
        if (isCurrent()) setCustomLoading(false)
      }
    }

    void refreshCustom(true)
    const timer = window.setInterval(() => {
      if (document.visibilityState === 'visible') void refreshCustom()
    }, 60000)
    const onVisible = () => {
      if (document.visibilityState === 'visible') void refreshCustom()
    }
    document.addEventListener('visibilitychange', onVisible)
    return () => {
      active = false
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', onVisible)
    }
  }, [customRevision, sessionToken])

async function handleCancelOrder(item) {
    if (
      cancelBusyId !== null ||
      cancelLockRef.current ||
      submittedCancellationsRef.current.has(String(item.id))
    ) return

    const allowed = ['pending', 'processing', 'in_progress']
    if (!allowed.includes(item.status)) return

    const cancelSession = getCustomerToken()
    if (!cancelSession || cancelSession !== sessionToken) return
    const sameCancelSession = () =>
      historyMounted.current &&
      getCustomerToken() === cancelSession

    cancelLockRef.current = true
    setCancelBusyId(item.id)
    setCancelNotice(null)

    try {
      submittedCancellationsRef.current.add(String(item.id))
      const result = await customerService.cancelSocialOrder(item.id)

      if (!sameCancelSession()) return

      setCancelNotice({
        type: 'success',
        message:
          result?.data?.message ||
          result?.message ||
          'Đã tiếp nhận yêu cầu hủy. Vui lòng kiểm tra trạng thái đơn.',
      })

      setCancelDialogOrder(null)

      // Keep the complete history until a fresh read succeeds.
      // A failed history read must not turn a successful cancellation
      // into a cancellation error.
      void refreshHistoryRef.current?.()
    } catch (err) {
      if (!sameCancelSession()) return

      setCancelNotice({
        type: 'error',
        message:
          err?.response?.data?.message ||
          err?.data?.message ||
          err?.message ||
          'Không thể gửi yêu cầu hủy đơn.',
      })
    } finally {
      cancelLockRef.current = false
      if (sameCancelSession()) setCancelBusyId(null)
    }
  }

  const getOrderComments = (item) => {
    const value = item?.order_options?.comments

    if (typeof value !== 'string') return []

    return value
      .split(/\r?\n/)
      .map(line => line.trim())
      .filter(Boolean)
  }


  const unifiedOrders = useMemo(
    () => mergeOrderHistories(orders, customOrders),
    [orders, customOrders],
  )
  const filteredOrders = useMemo(
    () => mergeOrderHistories(orders, customOrders, search),
    [orders, customOrders, search],
  )

  const totalPages = Math.max(
    1,
    Math.ceil(filteredOrders.length / PAGE_SIZE)
  )

  const safePage = Math.min(currentPage, totalPages)

  const paginatedOrders = filteredOrders.slice(
    (safePage - 1) * PAGE_SIZE,
    safePage * PAGE_SIZE
  )

  useEffect(() => {
    setCurrentPage(1)
  }, [search])


  // NOSCAM_CARE_ORDER_DEEP_LINK
  useEffect(() => {
    const requested = new URLSearchParams(
      careLocation.search
    ).get('order')

    if (!requested || !/^[1-9]\d*$/.test(requested)) {
      return
    }

    const key = `${careLocation.key}:${requested}`

    if (careOpenedRef.current === key) return

    const order = orders.find(
      item => String(item.id) === requested
    )

    if (!order) return

    setSearch(String(order.code || ''))
    setCurrentPage(1)

    const timer = window.setTimeout(() => {
      const detail = document.querySelector(
        `details[data-customer-order-id="${requested}"]`
      )

      if (!detail) return

      detail.open = true

      detail.scrollIntoView({
        block: 'center',
        behavior: 'auto',
      })

      careOpenedRef.current = key
    }, 150)

    return () => window.clearTimeout(timer)
  }, [
    careOpenedRef,
    careLocation.key,
    careLocation.search,
    orders,
    search,
    safePage,
  ])

  function goToPage(page) {
    const nextPage = Math.max(1, Math.min(page, totalPages))
    setCurrentPage(nextPage)
  }

  return (
    <main className="ns-history min-h-screen px-3 pb-24 pt-5 sm:px-6 sm:pb-12 md:pt-7">
      {commentDialogOrder && (
        <div
          className="fixed inset-0 z-[1000] flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) {
              setCommentDialogOrder(null)
            }
          }}
        >
          <section
            role="dialog"
            aria-modal="true"
            aria-labelledby="noscam-comments-title"
            className="w-full max-w-xl overflow-hidden rounded-3xl bg-white p-6 shadow-2xl sm:p-8"
          >
            <div className="flex items-start justify-between gap-4">
              <div>
                <h2
                  id="noscam-comments-title"
                  className="text-xl font-black text-slate-950"
                >
                  Nội dung bình luận
                </h2>
                <p className="mt-1 text-sm text-slate-500">
                  Đơn hàng {commentDialogOrder.code}
                </p>
              </div>

              <button
                type="button"
                aria-label="Đóng"
                onClick={() => setCommentDialogOrder(null)}
                className="rounded-xl bg-slate-100 px-3 py-2 font-bold text-slate-600 hover:bg-slate-200"
              >
                ✕
              </button>
            </div>

            <div className="mt-5 max-h-[55vh] space-y-2 overflow-y-auto overscroll-contain pr-1">
              {getOrderComments(commentDialogOrder).length > 0 ? (
                getOrderComments(commentDialogOrder).map((line, index) => (
                  <div
                    key={index}
                    className="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm leading-6 text-slate-700"
                  >
                    <span className="mr-2 font-black text-blue-600">
                      {index + 1}.
                    </span>
                    <span className="whitespace-pre-wrap break-words">
                      {line}
                    </span>
                  </div>
                ))
              ) : (
                <p className="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">
                  Chưa có nội dung bình luận trong dữ liệu đơn hàng
                  được API trả về.
                </p>
              )}
            </div>

            <button
              type="button"
              onClick={() => setCommentDialogOrder(null)}
              className="mt-6 min-h-11 w-full rounded-xl bg-blue-600 px-4 py-3 font-bold text-white hover:bg-blue-700"
            >
              Đóng
            </button>
          </section>
        </div>
      )}

      <div className="mx-auto max-w-6xl">
        <div className="ns-history-heading">
          <div className="min-w-0">
            <h1>Lịch sử đơn hàng</h1>
            <p>Theo dõi tất cả đơn hàng của bạn.</p>
          </div>
          <Link to="/social-services" className="ns-history-primary">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"><path d="M12 5v14M5 12h14" strokeLinecap="round" /></svg>
            Tạo đơn mới
          </Link>
        </div>
        <div className="ns-history-notice">
          <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" strokeLinecap="round" /></svg>
          <span>Đơn mạng xã hội có thể cần <strong>12–24 giờ</strong> để xử lý. Liên hệ hỗ trợ nếu quá 24 giờ chưa chạy.</span>
        </div>

        {(error || customError) && (
          <div role="alert" className="mb-3 space-y-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            {error && <div className="flex flex-wrap items-center gap-2">
              <span>Mạng xã hội: {error} {historyLoaded && '(Dữ liệu đã tải trước đó)'}</span>
              <button type="button" className="ns-history-retry" onClick={() => refreshHistoryRef.current?.(false)}>Tải lại</button>
            </div>}
            {customError && <div className="flex flex-wrap items-center gap-2">
              <span>Dịch vụ khác: {customError} {customLoaded && '(Dữ liệu đã tải trước đó)'}</span>
              <button type="button" className="ns-history-retry" disabled={customLoading} onClick={() => setCustomRevision(value => value + 1)}>Tải lại</button>
            </div>}
          </div>
        )}
        {cancelNotice && (
          <div role="status" className={`mb-3 rounded-xl border px-4 py-3 text-sm font-semibold ${cancelNotice.type === 'success' ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-red-200 bg-red-50 text-red-700'}`}>
            {cancelNotice.message}
          </div>
        )}
        <section className="ns-history-list" aria-label="Lịch sử đơn hàng">
          <div className="ns-history-toolbar">
            <div aria-live="polite">
              <strong>{(loading || customLoading) && !unifiedOrders.length ? 'Đang tải…' : `${filteredOrders.length} đơn hàng`}</strong>
              <span className="ns-history-muted"> · {loading || customLoading ? 'Đang tải thêm…' : error || customError ? 'Lịch sử chưa đầy đủ' : 'Mới nhất trước'}</span>
            </div>
            <label className="ns-history-search">
              <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8"><circle cx="11" cy="11" r="6.5" /><path d="m16 16 4 4" strokeLinecap="round" /></svg>
              <input aria-label="Tìm mã đơn, dịch vụ" type="search" value={search} onChange={event => setSearch(event.target.value)} placeholder="Tìm mã đơn, dịch vụ…" />
            </label>
          </div>
          <div className="ns-history-columns" aria-hidden="true">
            <span>Đơn hàng / Dịch vụ</span><span>Ngày đặt</span><span>Tiến độ</span><span>Số tiền</span><span>Trạng thái</span><span />
          </div>
          {(loading || customLoading) && !unifiedOrders.length ? (
            <div role="status" className="ns-history-empty">Đang tải đơn hàng...</div>
          ) : paginatedOrders.length === 0 ? (
            <div className="ns-history-empty">
              {error || customError ? 'Chưa tải được đầy đủ lịch sử.' : search.trim() ? 'Không tìm thấy đơn hàng phù hợp.' : 'Bạn chưa có đơn hàng.'}
            </div>
          ) : paginatedOrders.map(({ item, source, key }) => {
              const custom = source === 'custom'
              const meta = getStatus(item)
              const progress = custom ? (item.status === 'completed' ? 100 : null) : progressOf(item)
              const orderError = custom ? null : customerOrderError(item)
              const label = custom ? customOrderStatusLabel(item) : meta.label
              const statusClass = item.status === 'completed' ? 'is-complete' :
                ['pending', 'processing', 'in_progress'].includes(item.status) ? 'is-active' :
                item.status === 'failed' ? 'is-failed' : 'is-neutral'
              const service = custom ? item.service_name : item.service?.name
              const platform = custom ? item.platform : item.service?.platform
              // NOSCAM_INLINE_ORDER_LINK_V1
              const targetValue = custom
                ? item.published_url
                : item.target

              let orderLink = null

              try {
                const url = new URL(String(targetValue || '').trim())
                if (
                  ['http:', 'https:'].includes(url.protocol) &&
                  !url.username &&
                  !url.password
                ) {
                  orderLink = url.href
                }
              } catch {}

              const dateLabel = dateTime(item.created_at)
              const [day, time] = dateLabel.split(' ')
              const quantityLabel = item.quantity == null ? '—' : number(item.quantity)
              const progressLabel = custom
                ? (progress === 100 ? '100%' : '—')
                : customerProgressLabel(item)

              return (
                <article key={key} className="ns-history-item">
                  <details className="group/order" data-customer-order-id={custom ? undefined : item.id}>
                    <summary className="ns-history-row">
                      <div className="ns-history-service">
                        <span className="ns-history-icon"><PlatformIcon platform={platform || 'other'} className="h-5 w-5" /></span>
                        <div className="min-w-0">
                          <div className="ns-history-code">{item.code || item.id}</div>
                          <div className="ns-history-service-name" title={service || 'Dịch vụ'}>{service || 'Dịch vụ'}</div>
                          {orderLink && (
                            <a
                              href={orderLink}
                              target="_blank"
                              rel="noopener noreferrer"
                              onClick={event => event.stopPropagation()}
                              title={orderLink}
                              className="mt-0.5 block max-w-full truncate text-[11px] font-medium text-blue-600 transition-colors hover:text-blue-800 hover:underline"
                            >
                              {orderLink}
                            </a>
                          )}

                          {item.promotion_code && <div className="text-[11px] font-semibold text-blue-600">KM: {item.promotion_code}</div>}
                        </div>
                      </div>
                      <div className="ns-history-date"><span>{day}</span>{time && <small>{time.slice(0, 5)}</small>}</div>
                      <div className="ns-history-progress">
                        <span>{custom ? `${quantityLabel} · ${progressLabel}` : `${quantityLabel} lượt · ${progressLabel}`}</span>
                        {progress !== null && <span className="ns-history-track"><span style={{ width: `${progress}%` }} className={custom ? 'bg-emerald-500' : meta.bar} /></span>}
                      </div>
                      <div className="ns-history-amount">{custom ? customOrderMoney(item.sell_amount) : money(item.sell_amount)}</div>
                      <div className={`ns-history-status ${statusClass}`}><span />{label || 'Không rõ'}</div>
                      <svg className="ns-history-chevron" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8"><path d="m6 9 6 6 6-6" strokeLinecap="round" strokeLinejoin="round" /></svg>
                    </summary>
                    {custom ? (
                      <div className="ns-history-detail"><CustomOrderDetail order={item} /></div>
                    ) : (
                      <div className="ns-history-detail p-4 md:p-5">
                        <PromotionOrderSummary order={item} />
                      <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="flex min-w-0 items-start gap-4">
                          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-blue-100 bg-white">
                            <PlatformIcon
                              platform={
                                item.service
                                  ?.platform ||
                                'other'
                              }
                              className="h-7 w-7"
                            />
                          </span>

                          <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                              <span className="font-black text-slate-950">
                                {item.code}
                              </span>

                              <span
                                className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-black ${meta.badge}`}
                              >
                                <span
                                  className={`h-1.5 w-1.5 rounded-full ${meta.dot}`}
                                />

                                {
                                  meta.label
                                }
                              </span>
                            </div>

                            <div className="mt-2 max-w-3xl font-bold leading-5 text-slate-700">
                              {item
                                .service
                                ?.name ||
                                'Dịch vụ'}
                            </div>

                            <div className="mt-2 text-xs font-semibold text-slate-400">
                              {dateTime(
                                item.created_at,
                              )}
                            </div>
                          </div>
                        </div>

                        <div className="shrink-0 text-right">
                          <div className="text-xs font-bold uppercase text-slate-400">
                            Thành tiền
                          </div>

                          <div className="mt-1 text-xl font-black text-blue-600">
                            {money(
                              item.sell_amount,
                            )}
                          </div>
                        </div>
                      </div>

                      <div className="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 rounded-xl border border-slate-100 bg-slate-50/60 px-3 py-2.5 transition-all duration-300 hover:border-blue-200 hover:bg-blue-50/40 md:grid-cols-[minmax(0,1fr)_90px_90px_90px_90px]">
                          <div className="col-span-2 flex min-w-0 items-center gap-2 md:col-span-1">
                            <span className="shrink-0 text-[10px] font-black uppercase text-slate-400">Target</span>
                            {/^https?:\/\//i.test(String(item.target || '').trim()) ? (
                              <a href={String(item.target).trim()} target="_blank" rel="noopener noreferrer"
                                title={item.target}
                                className="group/link inline-flex min-w-0 items-center gap-1 text-xs font-bold text-blue-600 transition-colors hover:text-blue-800">
                                <span className="truncate group-hover/link:underline">{item.target}</span>
                                <span className="shrink-0 transition-transform group-hover/link:-translate-y-0.5 group-hover/link:translate-x-0.5">↗</span>
                              </a>
                            ) : (
                              <span className="truncate text-xs font-semibold" title={item.target}>{item.target || '—'}</span>
                            )}
                          </div>


                          <div className="flex items-center justify-between gap-2 md:flex-col md:items-end md:justify-center md:gap-0">
                            <span className="text-[10px] font-bold uppercase text-slate-400">
                              Ban đầu
                            </span>
                            <span className="text-xs font-black tabular-nums text-blue-600">
                              {item.start_count == null
                                ? '—'
                                : number(item.start_count)}
                            </span>
                          </div>

<div className="flex items-center justify-between gap-2 md:flex-col md:items-end md:justify-center md:gap-0">
                            <span className="text-[10px] font-bold uppercase text-slate-400">Số lượng</span>
                            <span className="text-xs font-black tabular-nums">{number(item.quantity)}</span>
                          </div>

                          <div className="flex items-center justify-between gap-2 md:flex-col md:items-end md:justify-center md:gap-0">
                            <span className="text-[10px] font-bold uppercase text-slate-400">Đã chạy</span>
                            <span className="text-xs font-black tabular-nums text-blue-600">
                              {item.remains == null ? '—' : number(Math.max(0, Number(item.quantity || 0) - Number(item.remains || 0)))}
                            </span>
                          </div>

                          <div className="flex items-center justify-between gap-2 md:flex-col md:items-end md:justify-center md:gap-0">
                            <span className="text-[10px] font-bold uppercase text-slate-400">Còn lại</span>
                            <span className="text-xs font-black tabular-nums">
                              {item.remains == null ? '—' : number(item.remains)}
                            </span>
                          </div>
                        </div>

                        <div className="mt-5">
                        <div className="mb-2 flex items-center justify-between gap-3">
                          <span className="text-xs font-black text-slate-500">
                            Tiến độ
                          </span>

                          <span className="text-xs font-black text-slate-700">
                            {customerProgressLabel(item)}
                          </span>
                        </div>

                        <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                          <motion.div
                            initial={{
                              width: 0,
                            }}
                            animate={{
                              width: `${progress ?? 0}%`,
                            }}
                            transition={{
                              duration: 0.6,
                            }}
                            className={`h-full rounded-full ${meta.bar}`}
                          />
                        </div>
                      </div>


                      {/comment|bình luận/i.test(
                        String(item.service?.name || '')
                      ) && (
                        <div className="mt-4">
                          <button
                            type="button"
                            onClick={() => setCommentDialogOrder(item)}
                            className="inline-flex min-h-10 items-center rounded-xl border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-bold text-blue-700 transition hover:border-blue-400 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-blue-300"
                          >
                            Xem nội dung bình luận
                          </button>
                        </div>
                      )}


                      {(item.social_service_id || item.service?.id) && (
                        <div className="mt-4">
                          <button
                            type="button"
                            onClick={() => reorderCustomerOrder(item)}
                            className="min-h-11 w-full rounded-xl border border-blue-200 bg-blue-50 px-4 py-2.5 text-sm font-black text-blue-700 transition hover:bg-blue-100 sm:w-auto"
                          >
                            Đặt lại đơn này
                          </button>
                          <p className="mt-1 text-xs text-slate-500">
                            Kiểm tra lại thông tin và giá hiện tại trước khi đặt.
                          </p>
                        </div>
                      )}

                      <CustomerOrderTimeline
                        key={item.id}
                        orderId={item.id}
                      />

                      <button
                        type="button"
                        onClick={() => {
                          window.dispatchEvent(
                            new CustomEvent('noscam-open-customer-chat', {
                              detail: {
                                orderCode: item.code,
                                order: {
                                  id: item.id,
                                  code: item.code,
                                  service_name: item.service?.name || 'Dịch vụ mạng xã hội',
                                  platform: item.service?.platform || '',
                                  quantity: item.quantity,
                                  sell_amount: item.sell_amount,
                                  status: item.status,
                                },
                              },
                            }),
                          )
                        }}
                        className="mt-4 min-h-11 w-full rounded-xl border border-blue-200 bg-white px-4 py-2.5 text-sm font-bold text-blue-700 hover:bg-blue-50 sm:w-auto"
                      >
                        Hỗ trợ đơn hàng
                      </button>

                      {orderError && (
                        <div className="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3">
                          <div className="text-sm font-black text-red-700">
                            {orderError.title}
                          </div>
                          <p className="mt-1 text-xs font-medium leading-5 text-red-600">
                            {orderError.message}
                          </p>
                        </div>
                      )}

                      {['pending', 'processing', 'in_progress'].includes(item.status) && (
                        <div className="mt-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                          <p className="text-xs font-medium leading-5 text-slate-600">
                            Nếu cần hủy đơn hoặc kiểm tra kết quả xử lý, vui lòng liên hệ bộ phận hỗ trợ và cung cấp mã đơn {item.code}.
                          </p>
                        </div>
                      )}

                      {Number(
                        item.refunded_amount ||
                          0,
                      ) > 0 && (
                        <div className="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-600">
                          Đã hoàn{' '}
                          {money(
                            item.refunded_amount,
                          )}{' '}
                          vào ví.
                        </div>
                      )}
                    </div>
                    )}
                  </details>
                </article>
              )
          })}
          <footer className="ns-history-footer">
            <span aria-live="polite">Hiển thị {filteredOrders.length ? (safePage - 1) * PAGE_SIZE + 1 : 0}–{Math.min(safePage * PAGE_SIZE, filteredOrders.length)} / {filteredOrders.length} đơn hàng</span>
            {totalPages > 1 && (
              <nav className="ns-history-pagination" aria-label="Phân trang đơn hàng">
                <button type="button" disabled={safePage === 1} onClick={() => goToPage(safePage - 1)}>‹ Trước</button>
                <span>Trang {safePage}/{totalPages}</span>
                <button type="button" disabled={safePage === totalPages} onClick={() => goToPage(safePage + 1)}>Sau ›</button>
              </nav>
            )}
          </footer>
        </section>
      </div>
      <AnimatePresence>
        {cancelDialogOrder && (
          <motion.div
            key="cancel-order-dialog"
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 px-4 py-6 backdrop-blur-sm"
            role="presentation"
            onMouseDown={(event) => {
              if (event.target === event.currentTarget && cancelBusyId === null) {
                setCancelDialogOrder(null)
              }
            }}
          >
            <motion.div
              role="dialog"
              aria-modal="true"
              aria-labelledby="cancel-order-title"
              initial={{ opacity: 0, scale: 0.95, y: 15 }}
              animate={{ opacity: 1, scale: 1, y: 0 }}
              exit={{ opacity: 0, scale: 0.95, y: 15 }}
              transition={{ duration: 0.2 }}
              className="w-full max-w-md overflow-hidden rounded-3xl bg-white p-6 shadow-2xl md:p-7"
            >
              <div className="flex items-start justify-between gap-4">
                <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-red-50 text-2xl text-red-600">
                  !
                </div>

                <button
                  type="button"
                  aria-label="Đóng popup"
                  disabled={cancelBusyId !== null}
                  onClick={() => setCancelDialogOrder(null)}
                  className="rounded-full px-2 py-1 text-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 disabled:opacity-50"
                >
                  ×
                </button>
              </div>

              <h2 id="cancel-order-title" className="mt-5 text-xl font-black text-slate-950">
                Xác nhận hủy đơn hàng
              </h2>

              <p className="mt-2 text-sm leading-6 text-slate-500">
                Bạn có chắc chắn muốn gửi yêu cầu hủy đơn hàng này?
              </p>

              <div className="mt-5 rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div className="text-xs font-bold uppercase text-slate-400">
                  Mã đơn hàng
                </div>
                <div className="mt-1 font-black text-slate-900">
                  {cancelDialogOrder.code || cancelDialogOrder.id}
                </div>
                <div className="mt-2 text-sm font-semibold text-slate-600">
                  {cancelDialogOrder.service?.name || 'Dịch vụ tăng tương tác'}
                </div>
              </div>

              <div className="mt-4 rounded-2xl border border-amber-100 bg-amber-50 p-4 text-xs leading-5 text-amber-800">
                Đơn đã gửi đến nhà cung cấp có thể không hủy được.
                Tiền chỉ được hoàn khi đơn đủ điều kiện và có kết quả xử lý hợp lệ.
              </div>

              <div className="mt-6 grid grid-cols-2 gap-3">
                <button
                  type="button"
                  disabled={cancelBusyId !== null}
                  onClick={() => setCancelDialogOrder(null)}
                  className="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                >
                  Giữ đơn hàng
                </button>

                <button
                  type="button"
                  disabled={cancelBusyId !== null}
                  onClick={() => handleCancelOrder(cancelDialogOrder)}
                  className="rounded-xl bg-red-600 px-4 py-3 text-sm font-black text-white transition hover:bg-red-700 disabled:cursor-wait disabled:opacity-60"
                >
                  {cancelBusyId !== null ? 'Đang xử lý...' : 'Xác nhận hủy'}
                </button>
              </div>
            </motion.div>
          </motion.div>
        )}
      </AnimatePresence>
    </main>
  )
}
