import SmartMappingDashboard from '../../components/admin/social/SmartMappingDashboard'
import GoogleTrafficOverview from './GoogleTrafficOverview'
import LiveUsersPanel from './LiveUsersPanel'
import CustomerTrafficOverview from './CustomerTrafficOverview'
import CustomServiceFinancePanel from '../../components/admin/social/CustomServiceFinancePanel'
// NOSCAM_OVERVIEW_SAFE_V2
import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import AdminNav from '../../components/admin/AdminNav'
import adminService from '../../services/adminService'
import chatService from '../../services/chatService'

const pad = (n) => String(n).padStart(2, '0')
const dateString = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
const today = () => new Date()
const firstOfMonth = () => { const d = today(); return new Date(d.getFullYear(), d.getMonth(), 1) }
const money = (value) => `${Number(value || 0).toLocaleString('vi-VN', { maximumFractionDigits: 0 })}đ`
const number = (value) => Number(value || 0).toLocaleString('vi-VN')

function getRange(mode, date, month, year, from, to) {
  if (mode === 'day') return [date, date]
  if (mode === 'month') {
    if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(month)) return ['', '']
    const [y, m] = month.split('-').map(Number)
    return [`${month}-01`, dateString(new Date(y, m, 0))]
  }
  if (mode === 'year') {
    if (!/^\d{4}$/.test(year)) return ['', '']
    return [`${year}-01-01`, `${year}-12-31`]
  }
  return [from, to]
}

export default function AdminDashboardPage() {
  const navigate = useNavigate()
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [mode, setMode] = useState('month')
  const [date, setDate] = useState(dateString(today()))
  const [month, setMonth] = useState(dateString(today()).slice(0, 7))
  const [year, setYear] = useState(String(today().getFullYear()))
  const [from, setFrom] = useState(dateString(firstOfMonth()))
  const [to, setTo] = useState(dateString(today()))
  const [range, setRange] = useState(() => [dateString(firstOfMonth()), dateString(today())])
  const [rangeError, setRangeError] = useState('')
  const [unread, setUnread] = useState(null)

  useEffect(() => {
    let active = true
    let running = false
    let refreshPending = false

    async function refreshUnread() {
      if (running || document.visibilityState !== 'visible') return
      running = true
      try {
        const response = await chatService.admin.unreadCount()
        const value = (response?.data ?? response)?.unread_count
        if (active && value != null) setUnread(Number(value))
      } catch {
        // Keep last successful count.
      } finally {
        running = false
        if (active && refreshPending) {
          refreshPending = false
          void refreshUnread()
        }
      }
    }

    function handleChatRead() {
      if (running) {
        refreshPending = true
      } else {
        void refreshUnread()
      }
    }

    window.addEventListener('noscam-chat-unread-refresh', handleChatRead)

    refreshUnread()
    const timer = window.setInterval(refreshUnread, 15000)
    document.addEventListener('visibilitychange', refreshUnread)

    return () => {
      active = false
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', refreshUnread)
      window.removeEventListener('noscam-chat-unread-refresh', handleChatRead)
    }
  }, [])

  function applyRange() {
    const [start, end] = getRange(mode, date, month, year, from, to)
    if (!start || !end || start > end) {
      setRangeError('Vui lòng chọn khoảng thời gian hợp lệ.')
      return
    }
    setRangeError('')
    setRange([start, end])
  }

  function quickRange(key) {
    const now = today()
    let start = new Date(now)
    if (key === '7') start.setDate(now.getDate() - 6)
    if (key === '30') start.setDate(now.getDate() - 29)
    if (key === 'month') start = new Date(now.getFullYear(), now.getMonth(), 1)
    if (key === 'year') start = new Date(now.getFullYear(), 0, 1)
    const a = dateString(start)
    const b = dateString(now)
    setMode('range'); setFrom(a); setTo(b); setRangeError(''); setRange([a, b])
  }

  useEffect(() => {
    let active = true
    async function load() {
      setLoading(true); setError('')
      try {
        const response = await adminService.getDashboard({ from: range[0], to: range[1] })
        if (active) setData(response?.data ?? response ?? null)
      } catch (err) {
        if (!active) return
        if (err?.status === 401 || err?.status === 403) {
          await adminService.logout()
          navigate('/admin/login', { replace: true })
          return
        }
        setError(err?.message || 'Không tải được tổng quan.')
        setData(null)
      } finally { if (active) setLoading(false) }
    }
    load()
    return () => { active = false }
  }, [navigate, range])

  useEffect(() => {
    const timer = window.setInterval(() => {
      if (document.visibilityState === 'visible') {
        setRange(previous => [...previous])
      }
    }, 60000)

    return () => window.clearInterval(timer)
  }, [])

  const finance = data?.finance ?? {}
  const operations = data?.operations ?? {}
  const providers = finance.providers ?? []

  // NOSCAM_WALLET_TOTAL_V1
  const providerWallets = data?.provider_wallets ?? []
  const walletSummary = data?.wallet_summary ?? null

  const validWallets = providerWallets.filter(wallet =>
    ['available', 'empty'].includes(wallet.status) &&
    wallet.balance_vnd != null &&
    Number.isFinite(Number(wallet.balance_vnd)) &&
    Number(wallet.balance_vnd) >= 0
  )

  const walletTotal = walletSummary?.balance_total_vnd != null
    ? Number(walletSummary.balance_total_vnd)
    : (providerWallets.length > 0 && validWallets.length === providerWallets.length
        ? validWallets.reduce((total, wallet) => total + Number(wallet.balance_vnd), 0)
        : null)

  // NOSCAM_PROVIDER_FUNDING_V2
  const hasUnknownDeficit =
    Boolean(walletSummary?.has_unknown_deficit) ||
    providerWallets.length === 0 ||
    providerWallets.some(wallet => wallet.deficit_vnd == null)

  const walletDeficitTotal = hasUnknownDeficit
    ? null
    : walletSummary?.deficit_total_vnd != null
      ? Number(walletSummary.deficit_total_vnd)
      : providerWallets.reduce(
          (total, wallet) => total + Math.max(0, Number(wallet.deficit_vnd)),
          0
        )

  const unsentPayableTotal =
    walletSummary?.unsent_payable_total_vnd ?? null

  const unsentOrderCount =
    walletSummary?.unsent_order_count ?? null

  const waitingBalanceOrderCount =
    walletSummary?.waiting_balance_order_count ?? null

  const walletWarningCount = walletSummary?.warning_count != null
    ? Number(walletSummary.warning_count)
    : providerWallets.filter(wallet => wallet.status !== 'available').length


  const show = value =>
    loading || error || value == null ? '—' : number(value)

  const showMoney = value =>
    loading || error || value == null ? '—' : money(value)

  const op = key => operations[key]

  const sum = (...values) =>
    values.some(value => value == null)
      ? null
      : values.reduce((total, value) => total + Number(value), 0)

  const inputClass =
    'w-full rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-xs text-slate-700'

  const panel =
    'min-w-0 rounded-lg border border-slate-200 bg-white p-2'

  const workItems = [
    ['Đơn đang chờ / chạy', op('social_pending'), '/admin/social/orders'],
    ['Đơn lỗi', op('social_failed'), '/admin/social/orders'],
    ['Nạp tiền', op('topups_pending'), '/admin/finance'],
    ['Tin nhắn', unread, '/admin/chat'],
    ['Khiếu nại', op('exchange_disputes_open'), '/admin/exchange'],
    ['Chiến dịch tạm dừng', op('exchange_campaigns_paused'), '/admin/exchange'],
    ['Báo cáo', op('reports_pending'), '/admin/reports'],
    ['Bài viết', op('community_posts_pending'), '/admin/community'],
    ['Bình luận', op('community_comments_pending'), '/admin/community'],
    ['Dịch vụ số', op('digital_orders_pending'), '/admin/digital/orders'],
  ]

  const pendingItems = workItems.filter(([, count]) => Number(count) > 0)
  const unknownItems = workItems.some(([, count]) => count == null)

  const modules = [
    {
      title: 'Đơn hàng',
      to: '/admin/social/orders',
      symbol: '▤',
      rows: [
        ['Chờ / đang chạy', show(op('social_pending'))],
        ['Đơn lỗi', show(op('social_failed'))],
      ],
    },
    {
      title: 'Người dùng',
      to: '/admin/users',
      symbol: '♙',
      rows: [
        ['Thành viên', show(op('users_total'))],
      ],
    },
    {
      title: 'Tài chính',
      to: '/admin/finance',
      symbol: '₫',
      rows: [
        ['Nạp chờ xử lý', show(op('topups_pending'))],
      ],
    },
    {
      title: 'Tin nhắn',
      to: '/admin/chat',
      symbol: '✉',
      rows: [
        ['Hội thoại', show(op('chat_conversations_total'))],
        ['Chưa đọc', unread == null ? '—' : number(unread)],
      ],
    },
    {
      title: 'Tương tác chéo',
      to: '/admin/exchange',
      symbol: '⇄',
      rows: [
        ['Chiến dịch', show(op('exchange_campaigns_total'))],
        ['Khiếu nại', show(op('exchange_disputes_open'))],
        ['Tạm dừng', show(op('exchange_campaigns_paused'))],
      ],
    },
    {
      title: 'Dịch vụ số',
      to: '/admin/digital/orders',
      symbol: '▦',
      rows: [
        ['Tổng đơn', show(op('digital_orders_total'))],
        ['Cần theo dõi', show(op('digital_orders_pending'))],
      ],
    },
    {
      title: 'Báo cáo',
      to: '/admin/reports',
      symbol: '!',
      rows: [
        ['Tổng báo cáo', show(data?.reports?.total)],
        ['Chờ duyệt', show(op('reports_pending'))],
      ],
    },
    {
      title: 'Cộng đồng',
      to: '/admin/community',
      symbol: '◎',
      rows: [
        ['Bài viết', show(op('community_posts_total'))],
        ['Chờ duyệt', show(sum(
          op('community_posts_pending'),
          op('community_comments_pending')
        ))],
      ],
    },
    {
      title: 'Trung gian',
      to: '/admin/mediators',
      symbol: '◇',
      rows: [
        ['Tổng trung gian', show(op('mediators_total'))],
      ],
    },
  ]

  return (
    <div className="min-h-screen bg-slate-50">
      <AdminNav />

      <main className="noscam-admin-dashboard mx-auto max-w-7xl space-y-2 px-2 py-1.5 sm:px-4 lg:px-6">

        <div className="flex flex-wrap items-center justify-between gap-2">
          <h1 className="text-base font-bold text-slate-950">
            Tổng quan
          </h1>

          <span className="text-xs text-slate-500">
            {range[0]} — {range[1]}
          </span>
        </div>

        <SmartMappingDashboard />

        {/* NOSCAM_WALLET_PANEL_V1 */}
        {/* NOSCAM_LIVE_USERS_PANEL_V1 */}







        {/* NOSCAM_ADMIN_DASHBOARD_V12F */}
        <div className="admin-dashboard-traffic-first">
          <div className="admin-traffic-detail-link">
            <Link
            to="/admin/control-center"
            className="inline-flex rounded-lg bg-blue-600 px-4 py-2 text-xs font-bold text-white hover:bg-blue-700"
          >
            Xem Traffic và SEO chi tiết →
          </Link>
          </div>
          <div className="admin-dashboard-visible admin-traffic-online">
            <LiveUsersPanel />
          </div>
          <div className="admin-dashboard-visible admin-traffic-customer">
            <CustomerTrafficOverview compact />
          </div>
          <div className="admin-dashboard-visible admin-traffic-google">
            <GoogleTrafficOverview compact />
          </div>

        </div>

        <details className="rounded-lg border border-slate-200 bg-white px-2 py-1.5">
          <summary className="cursor-pointer text-xs font-bold text-blue-600">
            Bộ lọc thời gian
          </summary>

          <div className="mt-3 flex flex-wrap gap-1.5">
            {[
              ['today', 'Hôm nay'],
              ['7', '7 ngày'],
              ['30', '30 ngày'],
              ['month', 'Tháng này'],
              ['year', 'Năm nay'],
            ].map(([key, label]) => (
              <button
                key={key}
                type="button"
                onClick={() => quickRange(key)}
                className="rounded-lg bg-slate-100 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-blue-50 hover:text-blue-600"
              >
                {label}
              </button>
            ))}
          </div>

          <div className="mt-3 grid grid-cols-2 gap-2 md:grid-cols-4">
            <select
              aria-label="Chế độ thời gian"
              value={mode}
              onChange={e => setMode(e.target.value)}
              className={inputClass}
            >
              <option value="day">Theo ngày</option>
              <option value="month">Theo tháng</option>
              <option value="year">Theo năm</option>
              <option value="range">Tùy chọn</option>
            </select>

            {mode === 'day' && (
              <input aria-label="Ngày" type="date" value={date}
                onChange={e => setDate(e.target.value)} className={inputClass} />
            )}

            {mode === 'month' && (
              <input aria-label="Tháng" type="month" value={month}
                onChange={e => setMonth(e.target.value)} className={inputClass} />
            )}

            {mode === 'year' && (
              <input aria-label="Năm" type="number" min="2000" max="2100"
                value={year} onChange={e => setYear(e.target.value)}
                className={inputClass} />
            )}

            {mode === 'range' && <>
              <input aria-label="Từ ngày" type="date" value={from}
                onChange={e => setFrom(e.target.value)} className={inputClass} />
              <input aria-label="Đến ngày" type="date" value={to}
                onChange={e => setTo(e.target.value)} className={inputClass} />
            </>}

            <button
              type="button"
              onClick={applyRange}
              className="rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white"
            >
              Áp dụng
            </button>
          </div>

          {rangeError && (
            <p className="mt-2 text-xs text-red-600">{rangeError}</p>
          )}
        </details>

        {error && (
          <div className="rounded-lg bg-red-50 p-3 text-xs text-red-700">
            {error}
          </div>
        )}



        <section className="admin-business-kpis grid grid-cols-2 gap-1.5 lg:grid-cols-4">
          {[
            ['Doanh thu', showMoney(finance.revenue), 'text-blue-700'],
            ['Giá vốn API', showMoney(finance.cost), 'text-orange-700'],
            ['Lợi nhuận gộp', showMoney(finance.profit),
              Number(finance.profit) < 0 ? 'text-red-700' : 'text-emerald-700'],
            ['Đơn hoàn thành / một phần', show(finance.orders), 'text-violet-700'],
          ].map(([label, value, color]) => (
            <div key={label} className={panel}>
              <div className="text-[11px] font-semibold text-slate-500">
                {label}
              </div>
              <div className={`mt-1 break-words text-sm font-bold tabular-nums sm:text-lg ${color}`}>
                {value}
              </div>
            </div>
          ))}
        </section>

        <section className={panel}>
          <div className="mb-2 flex items-center justify-between">
            <h2 className="text-xs font-bold text-slate-900">
              Việc cần theo dõi
            </h2>
            <span className="text-[10px] text-slate-400">Toàn hệ thống</span>
          </div>

          {loading || error ? (
            <p className="text-xs text-slate-500">
              {loading ? 'Đang tải...' : 'Chưa tải được dữ liệu'}
            </p>
          ) : (
            <>
              <div className="flex flex-wrap gap-1.5">
                {pendingItems.map(([label, count, to]) => (
                  <Link
                    key={label}
                    to={to}
                    className="flex items-center gap-2 rounded-lg border border-slate-200 px-2 py-1 text-xs font-semibold text-slate-700 hover:border-blue-300 hover:bg-blue-50"
                  >
                    {label}
                    <span className="rounded-full bg-red-600 px-1.5 py-0.5 text-[10px] font-black text-white">
                      {number(count)}
                    </span>
                  </Link>
                ))}
              </div>

              {!pendingItems.length && !unknownItems && (
                <p className="text-xs font-semibold text-emerald-700">
                  Không có công việc thuộc các trạng thái đang theo dõi.
                </p>
              )}

              {unknownItems && (
                <p className="mt-1 text-[11px] text-slate-500">
                  Một số bộ đếm chưa có dữ liệu.
                </p>
              )}
            </>
          )}
        </section>

        <section>
          <h2 className="mb-1 text-xs font-bold text-slate-900">
            Hoạt động website
          </h2>

          <div className="grid grid-cols-2 gap-1.5 md:grid-cols-3 lg:grid-cols-5">
            {modules.map(item => (
              <Link
                key={item.to}
                to={item.to}
                className={`${panel} transition hover:border-blue-300 hover:bg-blue-50/50`}
              >
                <div className="mb-1 flex items-center gap-1.5">
                  <span className="grid h-4 w-4 shrink-0 place-items-center text-xs font-bold text-blue-600">
                    {item.symbol}
                  </span>

                  <h3 className="min-w-0 flex-1 text-xs font-black text-slate-900">
                    {item.title}
                  </h3>

                  <span className="text-xs text-blue-500">→</span>
                </div>

                <div className="space-y-0.5">
                  {item.rows.map(([label, value]) => (
                    <div key={label} className="flex items-center justify-between gap-2 text-[11px]">
                      <span className="text-slate-500">{label}</span>
                      <strong className="shrink-0 tabular-nums text-slate-900">
                        {value}
                      </strong>
                    </div>
                  ))}
                </div>
              </Link>
            ))}
          </div>
        </section>

        <details className={panel} open>
          <summary className="cursor-pointer text-xs font-bold text-slate-900">
            Thu chi theo từng API
            <span className="ml-2 text-[10px] font-normal text-slate-400">
              {providers.length} nhà cung cấp
            </span>
          </summary>

          {loading || error ? (
            <p className="mt-2 text-xs text-slate-500">
              {loading ? 'Đang tải...' : 'Chưa tải được dữ liệu'}
            </p>
          ) : providers.length === 0 ? (
            <p className="mt-2 text-xs text-slate-500">Chưa có dữ liệu.</p>
          ) : (
            <div className="mt-2">

              <table className="hidden w-full text-left text-xs sm:table">
                <thead className="bg-slate-50 text-slate-500">
                  <tr>
                    {['Nhà cung cấp', 'Đơn', 'Doanh thu', 'Giá vốn', 'Lợi nhuận'].map(label => (
                      <th key={label} className="px-2 py-1.5 font-semibold">{label}</th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {providers.map(provider => {
                    const profit = Number(provider.revenue) - Number(provider.cost)

                    return (
                      <tr key={provider.id ?? 'unassigned'} className="border-b border-slate-100">
                        <td className="px-2 py-1.5 font-bold">{provider.name}</td>
                        <td className="px-2 py-1.5">{number(provider.orders)}</td>
                        <td className="px-2 py-1.5">{money(provider.revenue)}</td>
                        <td className="px-2 py-1.5">{money(provider.cost)}</td>
                        <td className={`px-2 py-1.5 font-bold ${profit < 0 ? 'text-red-600' : 'text-emerald-700'}`}>
                          {money(profit)}
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>

              <div className="divide-y divide-slate-100 sm:hidden">
                {providers.map(provider => {
                  const profit = Number(provider.revenue) - Number(provider.cost)

                  return (
                    <div key={provider.id ?? 'unassigned'} className="py-2">
                      <div className="flex items-center justify-between text-xs">
                        <strong>{provider.name}</strong>
                        <span className="text-slate-500">{number(provider.orders)} đơn</span>
                      </div>
                      <div className="mt-1 grid grid-cols-3 gap-1 text-[10px]">
                        {[
                          ['Doanh thu', provider.revenue],
                          ['Giá vốn', provider.cost],
                          ['Lợi nhuận', profit],
                        ].map(([label, value]) => (
                          <div key={label} className="min-w-0">
                            <div className="text-slate-500">{label}</div>
                            <div className="break-words font-bold">{money(value)}</div>
                          </div>
                        ))}
                      </div>
                    </div>
                  )
                })}
              </div>
            </div>
          )}

          <p className="mt-2 text-[10px] leading-4 text-slate-400">
            Doanh thu sau hoàn tiền; chỉ tính đơn hoàn thành hoặc một phần
            theo ngày tạo. Lợi nhuận gộp chưa trừ chi phí vận hành.
          </p>
        </details>



        {/* NOSCAM_ADMIN_DASHBOARD_V12B */}
        <div className="admin-dashboard-secondary">
          <div className="admin-dashboard-visible">
        <section className="rounded-lg border border-slate-200 bg-white p-3">
          <div className="mb-2 flex items-center justify-between gap-2">
            <h2 className="text-sm font-bold text-slate-900">
              Số dư API Provider
            </h2>
            <span className="flex items-center gap-1 text-[10px] font-semibold text-emerald-700">
              <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500" />
              Tự động cập nhật
            </span>
          </div>

          {!loading && !error && (
            <div className="mb-3 grid grid-cols-1 gap-2 sm:grid-cols-3">
              <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
                <div className="text-xs font-semibold text-slate-600">
                  Tổng số dư API
                </div>
                <div className="mt-1 text-xl font-black tabular-nums text-emerald-700">
                  {walletTotal == null ? '—' : money(walletTotal)}
                </div>
                <div className="mt-1 text-xs text-slate-500">
                  {validWallets.length}/{providerWallets.length} ví có dữ liệu hợp lệ
                </div>
                {walletTotal == null && (
                  <div className="mt-1 text-xs text-amber-700">
                    Chưa đủ dữ liệu để xác định tổng số dư.
                  </div>
                )}
              </div>

              <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
                <div className="text-xs font-semibold text-slate-600">
                  Giá vốn đơn chờ gửi
                </div>
                <div className="mt-1 text-xl font-black tabular-nums text-slate-900">
                  {showMoney(unsentPayableTotal)}
                </div>
                <div className="mt-1 text-xs text-slate-500">
                  {show(unsentOrderCount)} đơn chưa gửi API
                  {' · '}
                  {show(waitingBalanceOrderCount)} đơn chờ nạp
                </div>
              </div>

              <div className={`rounded-lg border p-3 ${
                walletDeficitTotal > 0
                  ? 'border-red-200 bg-red-50'
                  : 'border-slate-200 bg-slate-50'
              }`}>
                <div className="text-xs font-semibold text-slate-600">
                  Tổng tiền dự kiến cần nạp
                </div>
                <div className={`mt-1 text-xl font-black tabular-nums ${
                  walletDeficitTotal > 0 ? 'text-red-700' : 'text-slate-900'
                }`}>
                  {showMoney(walletDeficitTotal)}
                </div>
                <div className="mt-1 text-xs text-slate-500">
                  {hasUnknownDeficit
                    ? 'Có ví chưa đủ dữ liệu số dư để tính thiếu hụt'
                    : 'Tính theo từng ví (không tính trùng)'}
                </div>
              </div>

              {walletWarningCount > 0 && (
                <div className="sm:col-span-3 rounded-md border border-red-200 bg-red-50 p-2 text-xs font-bold text-red-700">
                  Có {walletWarningCount} ví API cần kiểm tra.
                </div>
              )}
            </div>
          )}

          {loading || error ? (
            <p className="text-xs text-slate-500">
              {loading ? 'Đang tải số dư...' : 'Không tải được số dư API'}
            </p>
          ) : (
            <div className="grid grid-cols-2 gap-2 lg:grid-cols-4">
              {(data?.provider_wallets ?? []).map(wallet => {
                const labels = {
                  available: 'Có số dư',
                  empty: 'Hết số dư',
                  error: 'Lỗi đồng bộ API',
                  unknown: 'Chưa có dữ liệu',
                  stale: 'Dữ liệu đã cũ',
                }

                const warning = wallet.status !== 'available'

                return (
                  <div
                    key={wallet.group}
                    className={`min-w-0 rounded-lg border p-2 ${
                      warning
                        ? 'border-red-200 bg-red-50'
                        : 'border-slate-200 bg-white'
                    }`}
                  >
                    <div className="break-words text-xs font-bold text-slate-800">
                      {wallet.name}
                    </div>
                    <div className={`mt-1 break-words text-lg font-black tabular-nums ${
                      warning ? 'text-red-700' : 'text-slate-900'
                    }`}>
                      {wallet.balance_vnd == null
                        ? '—'
                        : money(wallet.balance_vnd)}
                    </div>
                    <div className={`text-xs font-semibold ${
                      warning ? 'text-red-600' : 'text-emerald-700'
                    }`}>
                      {labels[wallet.status] ?? 'Chưa xác định'}
                    </div>
                    <div className="mt-1 text-[11px] text-slate-600">
                      Phải trả xác nhận: <span className="font-semibold tabular-nums">{money(wallet.confirmed_payable_vnd ?? 0)}</span>
                    </div>
                    <div className="mt-1 text-[11px] text-slate-600">
                      Đơn chưa gửi: <strong>{show(wallet.unsent_order_count)}</strong>
                    </div>

                    <div className="text-[11px] font-semibold text-amber-700">
                      Chờ nạp API: {show(wallet.waiting_balance_order_count)} đơn
                    </div>

                    <div className="text-[11px] text-slate-600">
                      Giá vốn chờ gửi: <strong>{showMoney(wallet.unsent_payable_vnd)}</strong>
                    </div>

                    <div className={`text-[11px] ${
                      Number(wallet.deficit_vnd ?? 0) > 0
                        ? 'font-bold text-red-700'
                        : 'text-slate-600'
                    }`}>
                      Cần nạp dự kiến: <span className="tabular-nums">{wallet.deficit_vnd == null ? '—' : money(wallet.deficit_vnd)}</span>
                    </div>
                    <div className="mt-1 text-[10px] text-slate-500">
                      {wallet.checked_at
                        ? new Date(wallet.checked_at).toLocaleString('vi-VN')
                        : 'Chưa đồng bộ'}
                    </div>
                  </div>
                )
              })}
              {!data?.provider_wallets?.length && (
                <p className="text-xs text-slate-500">
                  Chưa có dữ liệu số dư.
                </p>
              )}
            </div>
          )}

          <p className="mt-2 text-[10px] text-slate-500">
            Tự cập nhật mỗi 60 giây. Số tiền cần nạp là ước tính theo giá vốn đã lưu.
            Sau khi nạp API, hệ thống tự gửi lại các đơn đủ điều kiện.
          </p>
        </section>
            </div>



          <div className="admin-dashboard-visible">
<CustomServiceFinancePanel
          summary={data?.custom_orders}
          loading={loading}
          error={error}
        />
            </div>
        </div>

        </main>
    </div>
  )
}
