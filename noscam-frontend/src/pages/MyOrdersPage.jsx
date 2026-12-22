import PromotionOrderSummary from '../components/PromotionOrderSummary'
import { useLocation as useCareLocation } from 'react-router-dom'
import { useRef as useCareRef } from 'react'
import CustomerOrderTimeline from '../components/customer-care/CustomerOrderTimeline'
import { useNavigate as useReorderNavigate } from 'react-router-dom'
import { draftFromOrder } from '../utils/customerOrderDraft.mjs'
import { customerOrderProgress, customerProgressLabel } from '../utils/customerOrderProgress.mjs'
import CustomOrderHistory from '../components/social/CustomOrderHistory'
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
    return 'Đã hủy & hoàn tiền'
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

  return <MyOrdersContent key={sessionToken} sessionToken={sessionToken} />
}

function MyOrdersContent({ sessionToken }) {
  const [orderGroup, setOrderGroup] = useState('social')

  return (
    <>
      <div className="mx-auto w-full max-w-7xl px-3 pt-4 sm:px-6">
        <div className="grid grid-cols-2 gap-2 rounded-2xl border border-slate-200 bg-slate-50 p-1.5">
          {[
            ['social', 'Mạng xã hội'],
            ['custom', 'Dịch vụ khác'],
          ].map(([key, label]) => (
            <button
              key={key}
              type="button"
              aria-pressed={orderGroup === key}
              onClick={() => setOrderGroup(key)}
              className={
                'rounded-xl px-4 py-3 text-sm font-black transition ' +
                (orderGroup === key
                  ? 'bg-blue-600 text-white shadow-sm'
                  : 'text-slate-600 hover:bg-white')
              }
            >
              {label}
            </button>
          ))}
        </div>
      </div>

      {orderGroup === 'social' ? (
        <SocialOrderHistory sessionToken={sessionToken} />
      ) : (
        <main className="mx-auto min-h-screen w-full max-w-7xl bg-white px-3 pb-24 pt-4 sm:px-6">
          <CustomOrderHistory />
        </main>
      )}
    </>
  )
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
  const [platformFilter, setPlatformFilter] = useState('all')
  const [filtersOpen, setFiltersOpen] = useState(false)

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

  const [status, setStatus] =
    useState('all')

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

  const counts = useMemo(
    () => ({
      all: orders.length,

      active: orders.filter(
        (item) =>
          [
            'pending',
            'processing',
            'in_progress',
          ].includes(
            item.status,
          ),
      ).length,

      completed:
        orders.filter(
          (item) =>
            item.status ===
            'completed',
        ).length,

      problem:
        orders.filter(
          (item) =>
            [
              'partial',
              'cancelled',
              'failed',
            ].includes(
              item.status,
            ),
        ).length,
    }),
    [orders],
  )


  const availablePlatforms = useMemo(() => {
    const found = new Map()

    orders.forEach((item) => {
      const value = String(item.service?.platform || '').trim()
      if (value) {
        const key = value.toLowerCase()
        if (!found.has(key)) found.set(key, value)
      }
    })

    return [...found.values()].sort((a, b) =>
      a.localeCompare(b, 'vi')
    )
  }, [orders])

  const platformLabel = (value) => {
    const labels = {
      facebook: 'Facebook',
      instagram: 'Instagram',
      tiktok: 'TikTok',
      youtube: 'YouTube',
      telegram: 'Telegram',
      threads: 'Threads',
      twitter: 'Twitter / X',
      x: 'X',
      zalo: 'Zalo',
      shopee: 'Shopee',
    }
    return labels[String(value).toLowerCase()] || value
  }

  const getOrderComments = (item) => {
    const value = item?.order_options?.comments

    if (typeof value !== 'string') return []

    return value
      .split(/\r?\n/)
      .map(line => line.trim())
      .filter(Boolean)
  }


  const filteredOrders =
    useMemo(() => {
      const keyword =
        search
          .trim()
          .toLowerCase()

      return orders.filter(
        (item) => {
          let statusMatch =
            true

          if (
            status ===
            'active'
          ) {
            statusMatch = [
              'pending',
              'processing',
              'in_progress',
            ].includes(
              item.status,
            )
          } else if (
            status ===
            'completed'
          ) {
            statusMatch =
              item.status ===
              'completed'
          } else if (
            status ===
            'problem'
          ) {
            statusMatch = [
              'partial',
              'cancelled',
              'failed',
            ].includes(
              item.status,
            )
          }

          if (!statusMatch) {
            return false
          }

          if (
            platformFilter !== 'all' &&
            String(item.service?.platform || '').toLowerCase() !==
              platformFilter.toLowerCase()
          ) {
            return false
          }

          if (!keyword) {
            return true
          }

          const haystack = [
            item.code,
            item.target,
            item.service?.name,
            item.service
              ?.platform,
          ]
            .filter(Boolean)
            .join(' ')
            .toLowerCase()

          return haystack.includes(
            keyword,
          )
        },
      )
    }, [
      orders,
      status,
      search,
      platformFilter,
    ])

  const tabs = [
    {
      value: 'all',
      label: 'Tất cả',
      count: counts.all,
    },
    {
      value: 'active',
      label: 'Đang chạy',
      count: counts.active,
    },
    {
      value: 'completed',
      label: 'Hoàn thành',
      count:
        counts.completed,
    },
    {
      value: 'problem',
      label: 'Khác',
      count: counts.problem,
    },
  ]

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
  }, [status, search, platformFilter])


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

    setStatus('all')
    setPlatformFilter('all')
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
    status,
    search,
    platformFilter,
    safePage,
  ])

  function goToPage(page) {
    const nextPage = Math.max(1, Math.min(page, totalPages))
    setCurrentPage(nextPage)
  }

  return (
    <main className="bg-white min-h-screen px-3 pb-24 pt-4 sm:px-6 sm:pb-12 md:pt-6">
<style>{`
  .noscam-customer-order-detail {
    animation: noscam-customer-order-expand 240ms ease-out both;
    transform-origin: top;
  }
  @keyframes noscam-customer-order-expand {
    from { opacity: 0; transform: translateY(-8px); }
    to { opacity: 1; transform: translateY(0); }
  }
  @media (prefers-reduced-motion: reduce) {
    .noscam-customer-order-detail { animation: none; }
  }
`}</style>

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
        <motion.div
          initial={{
            opacity: 0,
            y: 10,
          }}
          animate={{
            opacity: 1,
            y: 0,
          }}
          className="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3 sm:px-5 sm:py-4"
        >
          <div>
            <div className="hidden">
              Tài khoản
            </div>

            <h1 className="text-xl font-black text-slate-950 sm:text-2xl">
              Đơn của tôi
            </h1>


          </div>

          <Link
            to="/social-services"
            className="shrink-0 whitespace-nowrap rounded-xl bg-blue-600 px-3 py-2.5 text-xs font-bold text-white transition hover:bg-blue-700 sm:px-4 sm:text-sm"
          >
            + Tạo đơn mới
          </Link>
        </motion.div>

        <div className="mt-3 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 sm:px-4">
          <svg className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7v5l3 2" strokeLinecap="round" strokeLinejoin="round" />
          </svg>
          <p className="text-xs leading-5 text-amber-800 sm:text-sm">
            <strong>Lưu ý:</strong> Sau khi đặt đơn, vui lòng chờ <strong>12–24 giờ</strong> để hệ thống xử lý. Nếu sau 24 giờ đơn vẫn chưa bắt đầu chạy, hãy liên hệ Admin để được hỗ trợ.
          </p>
        </div>

{error && (
          <div role="alert" className="mt-3 rounded-2xl border border-red-100 bg-red-50 p-4 text-sm font-semibold text-red-600">
            <p>{error}</p>
            {historyLoaded && (
              <p className="mt-1 text-xs font-medium">
                Đang hiển thị dữ liệu đã tải trước đó.
              </p>
            )}
            <button
              type="button"
              onClick={() => refreshHistoryRef.current?.(false)}
              className="mt-3 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700"
            >
              Tải lại đơn hàng
            </button>
          </div>
        )}

        {cancelNotice && (
          <div
            role="status"
            className={`mt-5 rounded-2xl border px-4 py-3 text-sm font-semibold ${
              cancelNotice.type === 'success'
                ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                : 'border-red-200 bg-red-50 text-red-700'
            }`}
          >
            {cancelNotice.message}
          </div>
        )}

        <div className="mt-3 grid grid-cols-4 gap-1.5 sm:gap-2">
          {tabs.map((item) => {
            const active = status === item.value

            const colors = {
              all: {
                selected: 'border-blue-600 bg-blue-600 text-white',
                normal: 'border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100',
              },
              active: {
                selected: 'border-violet-600 bg-violet-600 text-white',
                normal: 'border-violet-200 bg-violet-50 text-violet-700 hover:bg-violet-100',
              },
              completed: {
                selected: 'border-emerald-600 bg-emerald-600 text-white',
                normal: 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100',
              },
              problem: {
                selected: 'border-orange-500 bg-orange-500 text-white',
                normal: 'border-orange-200 bg-orange-50 text-orange-700 hover:bg-orange-100',
              },
            }

            const palette = colors[item.value] || colors.all

            return (
              <motion.button
                type="button"
                key={item.value}
                whileTap={{ scale: 0.96 }}
                onClick={() => setStatus(item.value)}
                aria-pressed={active}
                className={`flex min-w-0 flex-col items-center justify-center
                  rounded-xl border px-1 py-2 text-center
                  shadow-sm transition-all duration-300
                  hover:-translate-y-1 hover:shadow-md
                  sm:min-h-[64px] sm:rounded-xl sm:px-3 sm:py-2
                  ${active ? palette.selected : palette.normal}`}
              >
                <span
                  className="block w-full whitespace-nowrap text-center
                    text-[clamp(7px,1.9vw,11px)] font-extrabold
                    leading-tight tracking-tight sm:text-xs"
                >
                  {item.label}
                </span>

                <span className="mt-1 text-lg font-black leading-none sm:text-xl">
                  {historyLoaded ? item.count : '—'}
                </span>
              </motion.button>
            )
          })}
        </div>


        <div className="group/filter mt-3">
          <div className="flex items-center gap-2">
            <div className="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-2 py-1 transition focus-within:border-blue-400">
          <div className="flex items-center gap-3">
            <span className="pl-2 text-slate-400">
              ⌕
            </span>

            <input
              value={search}
              onChange={(e) =>
                setSearch(
                  e.target.value,
                )
              }
              placeholder="Tìm mã đơn, dịch vụ..."
              className="min-w-0 flex-1 bg-transparent py-2 text-xs font-medium outline-none sm:text-sm"
            />

            {search && (
              <button
                type="button"
                onClick={() =>
                  setSearch('')
                }
                className="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-500"
              >
                Xóa
              </button>
            )}
          </div>
        </div>
            <button
              type="button"
              aria-controls="noscam-order-filters"
              aria-expanded={filtersOpen}
              onClick={() => setFiltersOpen(value => !value)}
              className={`flex min-h-10 shrink-0 items-center gap-1.5 rounded-xl border px-3 text-xs font-bold transition sm:text-sm ${
                filtersOpen || platformFilter !== 'all'
                  ? 'border-blue-300 bg-blue-50 text-blue-700'
                  : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
              }`}
            >
              <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round">
                <path d="M4 6h16M7 12h10M10 18h4" />
              </svg>
              Bộ lọc
              {platformFilter !== 'all' && (
                <span className="h-1.5 w-1.5 rounded-full bg-blue-600" />
              )}
              <span className={`transition-transform ${filtersOpen ? 'rotate-180' : ''}`}>▾</span>
            </button>
          </div>

          {filtersOpen && (
            <div id="noscam-order-filters">
              <div className="mt-2 flex flex-col gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
          <label

            className="text-sm font-bold text-slate-600"
          >
            Nền tảng
          </label>

          <div
            role="group"
            aria-label="Lọc theo nền tảng"
            className="flex flex-wrap items-center gap-2"
          >
            {[
              { value: 'all', label: 'Tất cả' },
              ...[
                'facebook',
                'instagram',
                'telegram',
                'threads',
                'tiktok',
                'youtube',
              ].map((value) => ({
                value,
                label: platformLabel(value),
              })),
            ].map((item) => {
              const active = platformFilter === item.value

              return (
                <button
                  key={item.value}
                  type="button"
                  aria-pressed={active}
                  onClick={() => setPlatformFilter(item.value)}
                  className={`flex items-center gap-1.5 rounded-lg border px-2.5 py-2 transition ${
                    active
                      ? 'border-blue-500 bg-blue-50 text-blue-700 shadow-sm'
                      : 'border-slate-200 bg-white text-slate-600 hover:border-blue-300 hover:bg-slate-50'
                  }`}
                >
                  {item.value === 'all' ? (
                    <span className="flex h-5 w-5 items-center justify-center rounded-md bg-blue-600 text-xs font-black text-white">
                      ✓
                    </span>
                  ) : (
                    <span className="flex h-5 w-5 items-center justify-center">
                      <PlatformIcon platform={item.value} size={18} />
                    </span>
                  )}
                  <span className="text-xs font-bold">
                    {item.label}
                  </span>
                </button>
              )
            })}
          </div>
        </div>
              <div className="mt-2 flex justify-end">
                <button
                  type="button"
                  onClick={() => {
                    setPlatformFilter('all')
                    setStatus('all')
                    setSearch('')
                  }}
                  className="rounded-lg px-3 py-2 text-xs font-bold text-blue-600 hover:bg-blue-50"
                >
                  Đặt lại bộ lọc
                </button>
              </div>
            </div>
          )}
        </div>

        <div className="mt-3 space-y-2">
          {loading ? (
            <div role="status" aria-live="polite" className="rounded-2xl border border-slate-200 bg-white p-14 text-center text-slate-400">
              Đang tải đơn hàng...
            </div>
          ) : !historyLoaded ? null : filteredOrders.length ===
            0 ? (
            <div className="rounded-3xl border border-slate-200 bg-white p-12 text-center">
              <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-2xl">
                ◫
              </div>

              <div className="mt-4 text-lg font-black text-slate-800">
                {orders.length === 0
                  ? 'Chưa có đơn hàng'
                  : 'Không tìm thấy đơn'}
              </div>

              <p className="mt-2 text-sm text-slate-400">
                {orders.length === 0
                  ? 'Tạo đơn đầu tiên để bắt đầu.'
                  : 'Thử thay đổi bộ lọc hoặc từ khóa.'}
              </p>

              {orders.length ===
                0 && (
                <Link
                  to="/social-services"
                  className="mt-5 inline-flex rounded-xl bg-blue-600 px-5 py-3 text-sm font-black text-white"
                >
                  Tạo đơn ngay
                </Link>
              )}
            </div>
          ) : (
            paginatedOrders.map(
              (item, index) => {
                const meta =
                  getStatus(
                    item,
                  )

                const progress =
                  progressOf(item)
                const orderError = customerOrderError(item)


                return (
                  <motion.article
                    key={item.id}
                    initial={{
                      opacity: 0,
                      y: 8,
                    }}
                    animate={{
                      opacity: 1,
                      y: 0,
                    }}
                    transition={{
                      duration: 0.45,
                      ease: [0.22, 1, 0.36, 1],
                      delay:
                        Math.min(
                          index *
                            0.03,
                          0.2,
                        ),
                    }}
                    className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm has-[details[open]]:border-blue-400 has-[details[open]]:ring-2 has-[details[open]]:ring-blue-100 has-[details[open]]:shadow-lg has-[details[open]]:shadow-blue-100/60"
                  >
                    <details
                      className="group/order"
                      data-customer-order-id={item.id}
                    >
                      <summary className="flex cursor-pointer list-none items-center gap-2.5 p-3 transition-colors hover:bg-blue-50/40 group-open/order:bg-blue-50 [&::-webkit-details-marker]:hidden">
                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-100">
                          <PlatformIcon platform={item.service?.platform || 'other'} className="h-5 w-5" />
                        </span>
                        <div className="min-w-0 flex-1">
                          <div className="text-sm font-black text-slate-950">{item.code}</div>
                          {item.promotion_code && (
                            <div className="text-[11px] font-bold text-blue-600">
                              KM: {item.promotion_code}
                            </div>
                          )}
                          <div className="truncate text-xs text-slate-500">{item.service?.name || 'Dịch vụ'}</div>
                          <div className="mt-1 text-[11px] text-slate-400">{number(item.quantity)} lượt · {customerProgressLabel(item)}</div>
                        </div>
                        <div className="shrink-0 text-right">
                          <div className="text-sm font-black text-blue-600">{money(item.sell_amount)}</div>
                          <div className="text-[11px] font-bold text-slate-500">{meta.label}</div>
                          <div className="text-[11px] font-bold text-blue-600 group-open/order:hidden">Chi tiết ▾</div>
                          <div className="hidden text-[11px] font-bold text-blue-600 group-open/order:block">Thu gọn ▴</div>
                        </div>
                      </summary>
                      <div className="noscam-customer-order-detail border-l-4 border-l-blue-500 border-t border-blue-100 bg-blue-50/20 p-4 md:p-5">
                        <PromotionOrderSummary order={item} />
                        <div className="mb-4 flex items-center justify-between gap-3 rounded-xl border border-blue-100 bg-blue-50 px-4 py-3">
                          <div>
                            <div className="text-[10px] font-black uppercase tracking-widest text-blue-500">Thông tin mở rộng</div>
                            <div className="mt-1 text-sm font-black text-blue-900">CHI TIẾT ĐƠN {item.code}</div>
                          </div>
                          <span className="text-xs font-bold text-blue-600">Thông tin đơn hàng</span>
                        </div>
                      <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="flex min-w-0 items-start gap-4">
                          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-blue-100 bg-gradient-to-br from-blue-50 to-white shadow-sm transition-transform duration-300 group-hover:scale-110">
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
                    </details>
                  </motion.article>
                )
              },
            )
          )}
        </div>

        {!loading && !error && filteredOrders.length > 0 && (
          <nav
            aria-label="Phân trang đơn hàng"
            className="mt-8 flex flex-col items-center gap-4"
          >
            <p className="text-center text-sm font-medium text-slate-500">
              Hiển thị{' '}
              {(safePage - 1) * PAGE_SIZE + 1}
              {' - '}
              {Math.min(safePage * PAGE_SIZE, filteredOrders.length)}
              {' / '}
              {filteredOrders.length} đơn hàng
            </p>

            <div className="flex max-w-full flex-wrap items-center justify-center gap-2">
              <button
                type="button"
                disabled={safePage === 1}
                onClick={() => goToPage(safePage - 1)}
                className="min-h-10 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700 transition hover:border-blue-300 hover:text-blue-600 disabled:cursor-not-allowed disabled:opacity-40"
              >
                ‹ Trước
              </button>

              {Array.from(
                { length: totalPages },
                (_, index) => index + 1
              )
                .filter((page) =>
                  page === 1 ||
                  page === totalPages ||
                  Math.abs(page - safePage) <= 1
                )
                .reduce((items, page, index, pages) => {
                  if (index > 0 && page - pages[index - 1] > 1) {
                    items.push('ellipsis-' + page)
                  }
                  items.push(page)
                  return items
                }, [])
                .map((page) =>
                  typeof page === 'string' ? (
                    <span
                      key={page}
                      className="px-1 text-slate-400"
                    >
                      ...
                    </span>
                  ) : (
                    <button
                      type="button"
                      key={page}
                      aria-label={'Trang ' + page}
                      aria-current={safePage === page ? 'page' : undefined}
                      onClick={() => goToPage(page)}
                      className={
                        'flex min-h-10 min-w-10 items-center justify-center rounded-xl border px-3 text-sm font-black transition ' +
                        (safePage === page
                          ? 'border-blue-600 bg-blue-600 text-white shadow-md shadow-blue-100'
                          : 'border-slate-200 bg-white text-slate-700 hover:border-blue-300 hover:text-blue-600')
                      }
                    >
                      {page}
                    </button>
                  )
                )}

              <button
                type="button"
                disabled={safePage === totalPages}
                onClick={() => goToPage(safePage + 1)}
                className="min-h-10 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700 transition hover:border-blue-300 hover:text-blue-600 disabled:cursor-not-allowed disabled:opacity-40"
              >
                Tiếp ›
              </button>
            </div>
          </nav>
        )}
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
