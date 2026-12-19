import AdminChatLink from '../../components/chat/AdminChatLink'
import { useEffect, useState } from 'react'
import adminService from '../../services/adminService'

const REFRESH_INTERVAL = 15000

const PAGE_LABELS = {
  home: 'Trang chủ',
  social: 'Dịch vụ Social',
  digital: 'Dịch vụ Digital',
  wallet: 'Ví / Nạp tiền',
  orders: 'Đơn hàng Social',
  digital_orders: 'Đơn hàng Digital',
  profile: 'Tài khoản',
  spending: 'Lịch sử chi tiêu',
  search: 'Tra cứu',
  community: 'Cộng đồng',
  report: 'Báo cáo lừa đảo',
  alerts: 'Cảnh báo',
  mediators: 'Trung gian',
  exchange: 'Trao đổi',
  guide: 'Hướng dẫn',
  about: 'Giới thiệu',
  seo: 'Bài viết / Trang SEO',
  login: 'Đăng nhập',
  register: 'Đăng ký',
  other: 'Trang khác',
}

const DEVICE_LABELS = {
  desktop: 'Máy tính',
  mobile: 'Điện thoại',
  tablet: 'Máy tính bảng',
  unknown: 'Không xác định',
}

function deviceTitle(user) {
  const brand = user.device_brand || ''
  const model = user.device_model || ''

  if (model) {
    return model.toLowerCase().startsWith(brand.toLowerCase())
      ? model
      : [brand, model].filter(Boolean).join(' ')
  }

  return [
    brand,
    DEVICE_LABELS[user.device] ?? 'Không xác định',
  ].filter(Boolean).join(' ')
}

function deviceSoftware(user) {
  const os = [
    user.device_os,
    user.os_version,
  ].filter(Boolean).join(' ')

  const browser = [
    user.browser_name,
    user.browser_version,
  ].filter(Boolean).join(' ')

  return [os, browser, user.is_pwa ? 'PWA' : null]
    .filter(Boolean).join(' · ')
}

const formatNumber = value =>
  Number(value ?? 0).toLocaleString('vi-VN')

function relativeTime(value, serverTime, receivedAt, clock) {
  const seen = Date.parse(value)
  const server = Date.parse(serverTime)

  if (!Number.isFinite(seen) || !Number.isFinite(server)) {
    return 'Không xác định'
  }

  const elapsed = Math.max(
    0,
    Math.floor((server + Math.max(0, clock - receivedAt) - seen) / 1000),
  )

  if (elapsed < 5) return 'Vừa xong'
  if (elapsed < 60) return `${elapsed} giây trước`

  return `${Math.floor(elapsed / 60)} phút trước`
}

export default function LiveUsersPanel() {
  const [snapshot, setSnapshot] = useState(null)
  const [receivedAt, setReceivedAt] = useState(0)
  const [clock, setClock] = useState(Date.now)
  const [error, setError] = useState(false)
  const [loading, setLoading] = useState(true)
  const [filter, setFilter] = useState('all')
  const [expanded, setExpanded] = useState(false)

  useEffect(() => {
    let active = true
    let running = false
    let request = null

    async function refresh() {
      if (!active || running || document.hidden) return

      running = true
      request = new AbortController()

      const timeout = window.setTimeout(
        () => request?.abort(),
        10000,
      )

      try {
        const response = await adminService.liveUsers(
          request.signal,
        )

        if (!active) return

        const data = response?.data ?? response

        if (
          !data ||
          !Number.isInteger(data.online_total) ||
          !Number.isInteger(data.online_customers) ||
          !Number.isInteger(data.online_guests) ||
          !Array.isArray(data.users)
        ) {
          throw new Error('Invalid live users response')
        }

        const now = Date.now()

        setSnapshot(data)
        setReceivedAt(now)
        setClock(now)
        setError(false)
      } catch (err) {
        if (!active) return

        if (err?.status === 401 || err?.status === 403) {
          setSnapshot(null)
          setReceivedAt(0)
        }

        setError(true)
      } finally {
        window.clearTimeout(timeout)
        running = false
        request = null

        if (active) setLoading(false)
      }
    }

    refresh()

    const refreshTimer = window.setInterval(
      refresh,
      REFRESH_INTERVAL,
    )

    const clockTimer = window.setInterval(
      () => setClock(Date.now()),
      5000,
    )

    document.addEventListener(
      'visibilitychange',
      refresh,
    )

    window.addEventListener('focus', refresh)

    return () => {
      active = false

      request?.abort()

      window.clearInterval(refreshTimer)
      window.clearInterval(clockTimer)

      document.removeEventListener(
        'visibilitychange',
        refresh,
      )

      window.removeEventListener('focus', refresh)
    }
  }, [])

  const stale =
    Boolean(snapshot) &&
    (error || clock - receivedAt > 45000)

  const users = snapshot?.users ?? []

  const filtered = users.filter(user =>
    filter === 'all' || user.type === filter,
  )

  const visible = expanded
    ? filtered
    : filtered.slice(0, 5)

  const counters = [
    {
      key: 'all',
      label: 'Đang online',
      value: snapshot?.online_total,
      color: 'text-emerald-700',
    },
    {
      key: 'customer',
      label: 'Đã đăng nhập',
      value: snapshot?.online_customers,
      color: 'text-blue-700',
    },
    {
      key: 'guest',
      label: 'Khách vãng lai',
      value: snapshot?.online_guests,
      color: 'text-slate-700',
    },
  ]

  return (
    <section
      className="min-w-0 rounded-lg border border-slate-200 bg-white p-3"
      aria-label="Người dùng đang hoạt động"
    >
      <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h2 className="flex items-center gap-1.5 text-sm font-bold text-slate-900">
          <span
            className={`h-2 w-2 shrink-0 rounded-full ${
              snapshot && !stale
                ? 'bg-emerald-500'
                : 'bg-slate-400'
            }`}
          />
          Người dùng đang hoạt động
        </h2>

        <span className="text-[10px] text-slate-500">
          {loading
            ? 'Đang tải...'
            : stale
              ? 'Dữ liệu chưa cập nhật'
              : error
                ? 'Không kết nối được'
                : 'Tự cập nhật 15 giây'}
        </span>
      </div>

      <div className="grid grid-cols-3 gap-1.5">
        {counters.map(item => (
          <button
            key={item.key}
            type="button"
            aria-pressed={filter === item.key}
            onClick={() => {
              setFilter(item.key)
              setExpanded(false)
            }}
            className={`min-w-0 rounded-lg border p-2 text-left transition ${
              filter === item.key
                ? 'border-blue-300 bg-blue-50/50'
                : 'border-slate-200 bg-slate-50'
            }`}
          >
            <div className="text-[10px] font-medium leading-4 text-slate-600 sm:text-xs">
              {item.label}
            </div>

            <div className={`mt-0.5 text-xl font-black tabular-nums ${item.color}`}>
              {snapshot
                ? formatNumber(item.value)
                : '—'}
            </div>
          </button>
        ))}
      </div>

      {error && (
        <p className="mt-2 rounded-md bg-amber-50 p-2 text-[11px] text-amber-800">
          Chưa thể cập nhật trạng thái online.
          {snapshot
            ? ' Đang hiển thị dữ liệu lần cập nhật trước.'
            : ' Hệ thống sẽ tự thử lại.'}
        </p>
      )}

      {stale && !error && (
        <p className="mt-2 text-[11px] text-amber-700">
          Dữ liệu đã cũ, đang chờ đồng bộ.
        </p>
      )}

      {snapshot && (
        <div className="mt-2">
          {visible.length > 0 ? (
            <div className="max-h-80 overflow-y-auto divide-y divide-slate-100">
              {visible.map(user => (
                <div
                  key={user.key}
                  className="flex min-w-0 items-center gap-2 py-2"
                >
                  <span className={`h-2 w-2 shrink-0 rounded-full ${
                    stale ? 'bg-slate-300' : 'bg-emerald-500'
                  }`} />

                  <div className="min-w-0 flex-1">
                    <div className="break-words text-xs font-bold text-slate-800">
                      {user.name || user.username || 'Khách hàng'}
                    </div>

                    <div className="break-words text-[10px] text-slate-500">
                      {user.type === 'customer'
                        ? `#${user.user_id}${user.username ? ` · @${user.username}` : ''}`
                        : 'Chưa đăng nhập'}
                    </div>

                    <div className="mt-0.5 text-[11px] font-medium text-blue-700">
                      {PAGE_LABELS[user.page] ?? 'Trang khác'}
                    {user.type === 'customer' && (
                      <div>
                        <AdminChatLink customerId={user.user_id} />
                      </div>
                    )}
                    </div>
                  </div>

                  <div className="min-w-0 max-w-[48%] text-right">
                    <div className="break-words text-[11px] font-semibold text-slate-800">
                      {deviceTitle(user)}
                    </div>
                    {deviceSoftware(user) && (
                      <div className="break-words text-[10px] leading-4 text-slate-500">
                        {deviceSoftware(user)}
                      </div>
                    )}

                    <div className={`text-[11px] font-semibold ${
                      stale
                        ? 'text-slate-500'
                        : 'text-emerald-700'
                    }`}>
                      {relativeTime(
                        user.last_seen_at,
                        snapshot.server_time,
                        receivedAt,
                        clock,
                      )}
                    </div>
                  </div>
                </div>
              ))}
            </div>
          ) : (
            <p className="py-3 text-center text-xs text-slate-500">
              {stale
                ? 'Không có bản ghi trong lần cập nhật trước.'
                : snapshot.online_total > users.length
                  ? 'Không có bản ghi phù hợp trong danh sách gần nhất.'
                  : 'Không có người dùng phù hợp đang hoạt động.'}
            </p>
          )}

          {filtered.length > 5 && (
            <button
              type="button"
              onClick={() => setExpanded(value => !value)}
              className="mt-1 w-full rounded-md bg-slate-50 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50"
            >
              {expanded
                ? 'Thu gọn danh sách'
                : `Xem thêm (${filtered.length - 5})`}
            </button>
          )}

          {snapshot.online_total > users.length && (
            <p className="mt-1 text-[10px] text-slate-500">
              Danh sách gồm tối đa {snapshot.list_limit ?? 100} người gần nhất.
              Tổng số online không bị giới hạn.
            </p>
          )}
        </div>
      )}

      <p className="mt-2 text-[10px] leading-4 text-slate-500">
        Ước tính theo hoạt động trong 2 phút gần nhất.
        Không tính admin và traffic nội bộ được nhận diện.
        Độc lập với bộ lọc thời gian.
      </p>
    </section>
  )
}
