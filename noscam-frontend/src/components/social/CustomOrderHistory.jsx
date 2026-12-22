import { useEffect, useState } from 'react'
import useCustomerSession from '../customer-homepage/useCustomerSession'
import { getCustomerToken } from '../../services/customerService'
import customerService from '../../services/customerService'
import PlatformIcon from './PlatformIcon'

const statuses = {
  pending: 'Chờ xử lý',
  in_progress: 'Đang xử lý',
  completed: 'Hoàn thành',
  cancelled: 'Đã hủy',
}

const colors = {
  pending: 'bg-amber-50 text-amber-700',
  in_progress: 'bg-blue-50 text-blue-700',
  completed: 'bg-green-50 text-green-700',
  cancelled: 'bg-red-50 text-red-700',
}

const money = value => {
  if (
    value == null ||
    !['number', 'string'].includes(typeof value) ||
    String(value).trim() === '' ||
    !Number.isFinite(Number(value))
  ) return 'Chưa cập nhật'

  return Number(value).toLocaleString('vi-VN', {
    maximumFractionDigits: 4,
  }) + 'đ'
}

const date = value =>
  value
    ? new Date(value).toLocaleString('vi-VN', {
        timeZone: 'Asia/Ho_Chi_Minh',
        hour12: false,
      })
    : '—'

function statusLabel(order) {
  if (order.status === 'cancelled') {
    const paid = Number(order.sell_amount || 0)
    const refunded = Number(order.refunded_amount || 0)

    if (paid > 0 && refunded >= paid) {
      return 'Đã hủy và hoàn tiền'
    }

    if (refunded > 0) {
      return 'Đã hủy - Hoàn một phần'
    }

    return order.platform === 'sms'
      ? 'Đã hủy (chưa trừ ví)'
      : 'Đã hủy'
  }

  if (order.platform === 'sms' && order.status === 'pending') {
    return 'Chờ xác minh (chưa trừ ví)'
  }

  return statuses[order.status] || order.status
}

function safeUrl(value) {
  try {
    const url = new URL(value)

    if (
      ['http:', 'https:'].includes(url.protocol) &&
      !url.username &&
      !url.password
    ) {
      return url.href
    }
  } catch {}

  return null
}

function Detail({ label, children }) {
  return (
    <div className="min-w-0">
      <div className="mb-1 text-xs text-slate-500">
        {label}
      </div>

      <div className="break-words text-sm font-semibold text-slate-900">
        {children ?? '—'}
      </div>
    </div>
  )
}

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

export default function CustomOrderHistory() {
  const sessionToken = useCustomerSession()

  if (!sessionToken) return null

  return (
    <CustomOrderHistoryContent
      key={sessionToken}
      sessionToken={sessionToken}
    />
  )
}

function CustomOrderHistoryContent({ sessionToken }) {
  const [orders, setOrders] = useState([])
  const [historyAvailable, setHistoryAvailable] = useState(false)
  const [search, setSearch] = useState('')
  const [platformFilter, setPlatformFilter] = useState('all')
  const [statusFilter, setStatusFilter] = useState('all')
  const [page, setPage] = useState(1)

  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    let active = true
    let running = false

    const isCurrent = () =>
      active && getCustomerToken() === sessionToken

    async function load(initial = false) {
      if (running || !isCurrent()) return

      running = true

      if (initial) setLoading(true)

      try {
        const result = await collectOrderHistory(
          page => customerService.customOrders(page),
          isCurrent,
        )

        if (!isCurrent()) return

        if (!Array.isArray(result)) {
          throw new Error('Dữ liệu đơn hàng không hợp lệ.')
        }

        setOrders(result)
        setHistoryAvailable(true)
        setError('')
      } catch (err) {
        if (isCurrent()) {
          setError(
            err?.message || 'Không tải được đơn hàng.'
          )
        }
      } finally {
        running = false

        if (isCurrent()) setLoading(false)
      }
    }

    load(true)

    const timer = window.setInterval(() => {
      if (document.visibilityState === 'visible') {
        load()
      }
    }, 60000)

    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [revision, sessionToken])

  const keyword = search.trim().toLowerCase()

  const filteredOrders = orders.filter(order => {
    if (
      platformFilter !== 'all' &&
      order.platform !== platformFilter
    ) return false

    if (
      statusFilter !== 'all' &&
      order.status !== statusFilter
    ) return false

    if (!keyword) return true

    return [
      order.code,
      order.service_name,
      order.website_domain,
      order.target,
      order.published_url,
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase()
      .includes(keyword)
  })

  const pageSize = 20

  const totalPages = Math.max(
    1,
    Math.ceil(filteredOrders.length / pageSize)
  )

  const safePage = Math.min(page, totalPages)

  const visibleOrders = filteredOrders.slice(
    (safePage - 1) * pageSize,
    safePage * pageSize
  )

  return (
    <section className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4">
        <div>
          <h2 className="text-lg font-black text-slate-900">
            Đơn hàng dịch vụ khác
          </h2>

          <p className="mt-1 text-xs text-slate-500">
            {historyAvailable
              ? `${orders.length} đơn hàng`
              : loading ? 'Đang tải lịch sử...' : 'Chưa cập nhật lịch sử'}
            {' · Tự động cập nhật mỗi 60 giây'}
          </p>
        </div>

        <button
          type="button"
          disabled={loading}
          onClick={() => setRevision(value => value + 1)}
          className="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 disabled:opacity-50"
        >
          Tải lại
        </button>
      </div>

      <div className="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
        <input
          type="search"
          aria-label="Tìm kiếm đơn hàng"
          value={search}
          onChange={event => {
            setSearch(event.target.value)
            setPage(1)
          }}
          placeholder="Mã đơn, SĐT, tên báo, website..."
          className="min-w-0 rounded-xl border border-slate-200 px-3 py-3 text-sm outline-none focus:border-blue-500 sm:col-span-2"
        />

        <select
          aria-label="Loại dịch vụ"
          value={platformFilter}
          onChange={event => {
            setPlatformFilter(event.target.value)
            setPage(1)
          }}
          className="rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm"
        >
          <option value="all">Tất cả dịch vụ</option>
          <option value="news">Lên báo</option>
          <option value="sms">SMS</option>
        </select>

        <select
          aria-label="Trạng thái"
          value={statusFilter}
          onChange={event => {
            setStatusFilter(event.target.value)
            setPage(1)
          }}
          className="rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm"
        >
          <option value="all">Tất cả trạng thái</option>
          <option value="pending">Chờ xử lý</option>
          <option value="in_progress">Đang xử lý</option>
          <option value="completed">Hoàn thành</option>
          <option value="cancelled">Đã hủy</option>
        </select>

        <div className="text-xs text-slate-500 sm:col-span-2 lg:col-span-4">
          {historyAvailable
            ? `Hiển thị ${filteredOrders.length}/${orders.length} đơn hàng`
            : 'Chưa có dữ liệu để thống kê'}
        </div>
      </div>

      {error && (
        <div role="alert" className="rounded-xl bg-red-50 p-4 text-sm text-red-700">
          {error}
          {historyAvailable && (
            <p className="mt-1 text-xs">
              Đang hiển thị dữ liệu từ lần tải thành công gần nhất.
            </p>
          )}
        </div>
      )}

      {loading ? (
        <div role="status" aria-live="polite" className="rounded-2xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">
          Đang tải đơn hàng...
        </div>
      ) : filteredOrders.length === 0 ? (
        <div className="rounded-2xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">
          {!historyAvailable
            ? 'Không tải được danh sách đơn hàng.'
            : orders.length === 0
              ? 'Bạn chưa có đơn hàng dịch vụ khác.'
              : 'Không tìm thấy đơn hàng phù hợp.'}
        </div>
      ) : (
        visibleOrders.map(order => {
          const isNews = order.platform === 'news'
          const articleUrl = safeUrl(order.published_url)
          const consentVerified = Boolean(
            order.recipient_consent_verified || order.recipient_consent_at
          )

          return (
            <article
              key={order.id}
              className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
            >
              <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4">
                <div className="flex min-w-0 items-center gap-3">
                  <PlatformIcon
                    platform={order.platform}
                    className="h-10 w-10 shrink-0"
                  />

                  <div className="min-w-0">
                    <h3 className="break-words font-black text-slate-900">
                      {order.service_name}
                    </h3>

                    {order.website_domain && (
                      <div className="break-all text-sm font-semibold text-blue-600">
                        {order.website_domain}
                      </div>
                    )}

                    <div className="mt-1 text-xs text-slate-500">
                      {order.code}
                    </div>
                  </div>
                </div>

                <span className={`rounded-lg px-3 py-1.5 text-xs font-bold ${
                  colors[order.status] || 'bg-slate-100'
                }`}>
                  {statusLabel(order)}
                </span>
              </div>

              <div className="grid grid-cols-2 gap-4 p-4 lg:grid-cols-4">
                <Detail label="Mã đơn hàng">
                  {order.code}
                </Detail>

                <Detail label="Loại dịch vụ">
                  {isNews ? 'Lên báo' : 'SMS'}
                </Detail>

                <Detail label="Tên dịch vụ">
                  {order.service_name}
                </Detail>

                {isNews && (
                  <Detail label="Website đăng bài">
                    {order.website_domain || 'Chưa có thông tin'}
                  </Detail>
                )}

                <Detail label={isNews
                  ? 'SĐT / Zalo liên hệ'
                  : 'SĐT người nhận'}>
                  {order.target}
                </Detail>

                {!isNews && (
                  <Detail label="Xác nhận đồng ý">
                    <span className={consentVerified ? 'text-emerald-700' : 'text-amber-700'}>
                      {consentVerified ? 'Đã xác nhận' : 'Chưa xác nhận'}
                    </span>
                  </Detail>
                )}

                <Detail label="Số lượng">
                  {order.quantity}
                </Detail>

                <Detail label="Đơn giá">
                  {money(order.unit_price)}
                </Detail>

                <Detail label="Tổng thanh toán">
                  <span className="text-blue-600">
                    {money(order.sell_amount)}
                  </span>
                </Detail>

                <Detail label="Đã hoàn tiền">
                  <span className="text-green-700">
                    {money(order.refunded_amount)}
                  </span>
                </Detail>

                <Detail label="Thời gian đặt">
                  {date(order.created_at)}
                </Detail>

                <Detail label="Thời gian hoàn thành">
                  {date(order.completed_at)}
                </Detail>

                {order.cancelled_at && (
                  <Detail label="Thời gian hủy">
                    {date(order.cancelled_at)}
                  </Detail>
                )}
              </div>

              {isNews && (
                <div className="border-t border-slate-100 bg-slate-50 p-4">
                  <div className="mb-2 text-xs font-bold uppercase text-slate-500">
                    Kết quả đăng báo
                  </div>

                  {articleUrl ? (
                    <>
                      <a
                        href={articleUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="break-all text-sm font-semibold text-blue-600 hover:underline"
                      >
                        {articleUrl}
                      </a>

                      <a
                        href={articleUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="mt-3 inline-block rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white"
                      >
                        Xem bài báo đã đăng
                      </a>
                    </>
                  ) : (
                    <p className="text-sm text-slate-500">
                      {order.status === 'cancelled'
                        ? 'Đơn hàng đã hủy.'
                        : 'Chưa có link bài báo.'}
                    </p>
                  )}
                </div>
              )}
            </article>
          )
        })
      )}

      <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <span className="text-sm text-slate-500">
          Trang {safePage}/{totalPages}
        </span>

        <div className="flex gap-2">
          <button
            type="button"
            disabled={loading || safePage <= 1}
            onClick={() => setPage(safePage - 1)}
            className="rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold disabled:opacity-40"
          >
            Trang trước
          </button>

          <button
            type="button"
            disabled={loading || safePage >= totalPages}
            onClick={() => setPage(safePage + 1)}
            className="rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold disabled:opacity-40"
          >
            Trang sau
          </button>
        </div>
      </div>
    </section>
  )
}
