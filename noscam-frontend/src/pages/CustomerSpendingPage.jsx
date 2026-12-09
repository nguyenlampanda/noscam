import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import customerService, {
  getCustomerToken,
} from '../services/customerService'

import { API_BASE_URL } from '../services/apiClient'

const periods = [
  ['today', 'Hôm nay'],
  ['7d', '7 ngày'],
  ['30d', '30 ngày'],
  ['month', 'Tháng này'],
  ['all', 'Toàn thời gian'],
  ['custom', 'Tùy chọn'],
]

const platformNames = {
  facebook: 'Facebook',
  instagram: 'Instagram',
  tiktok: 'TikTok',
  youtube: 'YouTube',
  telegram: 'Telegram',
  threads: 'Threads',
  twitter: 'X / Twitter',
  sms: 'SMS',
  news: 'Báo chí',
  other: 'Khác',
}

const statusNames = {
  pending: 'Chờ xử lý',
  processing: 'Đang xử lý',
  in_progress: 'Đang thực hiện',
  completed: 'Hoàn thành',
  partial: 'Hoàn thành một phần',
  cancelled: 'Đã hủy',
  canceled: 'Đã hủy',
  failed: 'Thất bại',
  awaiting_payment: 'Chờ thanh toán',
  quoted: 'Đã báo giá',
}

const money = value =>
  `${Number(value || 0).toLocaleString('vi-VN', {
    maximumFractionDigits: 4,
  })}đ`

function todayVietnam() {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Ho_Chi_Minh',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date())

  const part = type => parts.find(p => p.type === type)?.value

  return `${part('year')}-${part('month')}-${part('day')}`
}

function Panel({ title, children }) {
  return (
    <section className="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
      <h2 className="mb-4 text-base font-black text-slate-900">
        {title}
      </h2>
      {children}
    </section>
  )
}

function Empty({ children = 'Chưa có dữ liệu trong khoảng thời gian này.' }) {
  return (
    <p className="rounded-xl bg-slate-50 p-5 text-center text-sm text-slate-500">
      {children}
    </p>
  )
}

function SpendingContent({ token }) {
  const [period, setPeriod] = useState('30d')
  const [from, setFrom] = useState(todayVietnam)
  const [to, setTo] = useState(todayVietnam)
  const [filters, setFilters] = useState({ period: '30d' })
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [refresh, setRefresh] = useState(0)
  const [exporting, setExporting] = useState(false)
  const [exportError, setExportError] = useState('')


  useEffect(() => {
    const controller = new AbortController()
    let active = true

    setLoading(true)
    setError('')
    setData(null)

    customerService
      .spendingAnalytics(filters, controller.signal)
      .then(result => {
        if (active && getCustomerToken() === token) {
          setData(result.data)
        }
      })
      .catch(() => {
        if (active && !controller.signal.aborted) {
          setError('Không thể tải thống kê. Vui lòng thử lại.')
        }
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [filters, refresh, token])

  async function downloadCsv() {
    if (exporting || loading || !data) return

    if (getCustomerToken() !== token) return

    setExporting(true)
    setExportError('')

    try {
      const query = new URLSearchParams(filters)

      const response = await fetch(
        `${API_BASE_URL}/customer/spending-analytics/export?${query}`,
        {
          method: 'GET',
          headers: {
            Authorization: `Bearer ${token}`,
            Accept: 'text/csv, application/json',
          },
          cache: 'no-store',
        },
      )

      if (!response.ok) {
        let message = 'Không thể tải lịch sử giao dịch.'

        if (response.status === 401) {
          message = 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
        } else if (response.status === 422) {
          message = 'Vui lòng chọn khoảng thời gian ngắn hơn hoặc kiểm tra lại ngày.'
        } else if (response.status === 429) {
          message = 'Vui lòng chờ một lúc rồi thử lại.'
        }

        throw new Error(message)
      }

      const contentType = response.headers.get('content-type') || ''

      if (!contentType.toLowerCase().includes('text/csv')) {
        throw new Error('Máy chủ không trả về file CSV hợp lệ.')
      }

      const blob = await response.blob()

      if (getCustomerToken() !== token) return

      const url = URL.createObjectURL(blob)
      const link = document.createElement('a')

      link.href = url
      link.download = 'noscam-lich-su-giao-dich.csv'

      document.body.appendChild(link)

      try {
        link.click()
      } finally {
        link.remove()
        window.setTimeout(() => URL.revokeObjectURL(url), 1000)
      }
    } catch (error) {
      if (getCustomerToken() === token) {
        setExportError(error.message || 'Không thể tải file CSV.')
      }
    } finally {
      setExporting(false)
    }
  }

  function choosePeriod(value) {
    setPeriod(value)

    if (value !== 'custom') {
      setFilters({ period: value })
    } else {
      setFilters({ period: 'custom', from, to })
    }

    setExportError('')
  }

  const summary = data?.summary
  const daily = data?.daily || []

  const chart = daily.map(item => [
    item.date,
    Number(item.total_spending || 0),
  ])

  const maximum = Math.max(1, ...chart.map(([, value]) => value))

  const platforms = Object.entries(
    data?.spending_by_platform || {},
  ).sort((a, b) => Number(b[1]) - Number(a[1]))

  const statuses = Object.entries(
    data?.orders_by_status || {},
  )

  return (
    <main className="min-h-screen bg-slate-50 px-3 py-6 sm:px-5 sm:py-10">
      <div className="mx-auto max-w-6xl space-y-5">

        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-2xl font-black text-slate-950 sm:text-3xl">
              Thống kê chi tiêu
            </h1>
            <p className="mt-1 text-sm text-slate-500">
              Theo dõi chi tiêu và hoạt động mua dịch vụ của bạn.
            </p>
          </div>

          <Link
            to="/wallet"
            className="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold"
          >
            Về ví của tôi
          </Link>
        </div>

        <Panel title="Khoảng thời gian">
          <div className="flex flex-wrap gap-2">
            {periods.map(([value, label]) => (
              <button
                key={value}
                type="button"
                aria-pressed={period === value}
                disabled={exporting}
                onClick={() => choosePeriod(value)}
                className={`rounded-xl px-3 py-2 text-sm font-bold ${
                  period === value
                    ? 'bg-blue-600 text-white'
                    : 'bg-slate-100 text-slate-600'
                }`}
              >
                {label}
              </button>
            ))}
          </div>

          {period === 'custom' && (
            <form
              className="mt-4 grid gap-3 sm:grid-cols-3"
              onSubmit={event => {
                event.preventDefault()
                setExportError('')
                setFilters({ period: 'custom', from, to })
              }}
            >
              <label className="min-w-0 text-sm font-semibold">
                Từ ngày
                <input
                  type="date"
                  required
                  value={from}
                  max={to}
                  onChange={event => setFrom(event.target.value)}
                  className="mt-1 block w-full rounded-xl border border-slate-200 p-2"
                />
              </label>

              <label className="min-w-0 text-sm font-semibold">
                Đến ngày
                <input
                  type="date"
                  required
                  value={to}
                  min={from}
                  max={todayVietnam()}
                  onChange={event => setTo(event.target.value)}
                  className="mt-1 block w-full rounded-xl border border-slate-200 p-2"
                />
              </label>

              <button disabled={exporting} className="self-end rounded-xl bg-blue-600 p-2.5 text-sm font-bold text-white">
                Áp dụng
              </button>
            </form>
          )}

          <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
            <p className="text-xs text-slate-500">
              {data?.period?.from || 'Từ trước đến nay'}
              {data?.period?.to ? ` – ${data.period.to}` : ''}
              {' · Giờ Việt Nam'}
            </p>

            <button
              type="button"
              onClick={() => setRefresh(value => value + 1)}
              disabled={loading}
              className="text-sm font-bold text-blue-600 disabled:opacity-50"
            >
              Làm mới
            </button>
          </div>
        </Panel>

        {loading && (
          <p role="status" className="p-8 text-center text-slate-500">
            Đang tải thống kê...
          </p>
        )}

        {error && (
          <p role="alert" className="rounded-xl bg-red-50 p-4 text-sm text-red-700">
            {error}
          </p>
        )}

        {summary && !loading && !error && (
          <>
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
              {[
                ['Tổng tiền nạp', money(summary.deposits)],
                ['Tổng chi tiêu', money(summary.total_spending)],
                ['Tiền hoàn lại', money(summary.wallet_refunds)],
                ['Chi tiêu ròng', money(summary.net_spending)],
                ['Tổng đơn hàng', `${summary.total_orders} đơn`],
              ].map(([label, value]) => (
                <div
                  key={label}
                  className="min-w-0 rounded-2xl border border-slate-200 bg-white p-4"
                >
                  <div className="text-xs font-semibold text-slate-500">
                    {label}
                  </div>
                  <div className="mt-2 break-words text-lg font-black text-slate-900 sm:text-xl">
                    {value}
                  </div>
                </div>
              ))}
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4">
              <div>
                <p className="text-sm font-bold text-slate-900">
                  Lịch sử giao dịch
                </p>
                <p className="mt-1 text-xs text-slate-500">
                  Xuất giao dịch theo khoảng thời gian đang xem.
                </p>
              </div>

              <button
                type="button"
                disabled={exporting || loading}
                onClick={downloadCsv}
                className="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50"
              >
                {exporting ? 'Đang tải...' : 'Tải CSV'}
              </button>

              {exportError && (
                <p role="alert" className="w-full text-sm text-red-600">
                  {exportError}
                </p>
              )}
            </div>

            <Panel title="Biểu đồ chi tiêu">
              {!chart.length ? <Empty /> : (
                <div className="overflow-x-auto">
                  <div
                    className="flex h-52 items-end gap-2 pb-8"
                    style={{
                      minWidth: Math.max(260, chart.length * 42),
                    }}
                  >
                    {chart.map(([date, value]) => (
                      <div
                        key={date}
                        className="relative flex h-full min-w-0 flex-1 flex-col items-center justify-end"
                      >
                        <div
                          title={`${date}: ${money(value)}`}
                          aria-label={`${date}: ${money(value)}`}
                          className="w-full max-w-10 rounded-t-md bg-blue-500"
                          style={{
                            height: `${value / maximum * 100}%`,
                          }}
                        />
                        <span className="absolute -bottom-6 whitespace-nowrap text-[10px] text-slate-500">
                          {data.chart_granularity === 'year'
                            ? date
                            : data.chart_granularity === 'month'
                              ? `${date.slice(5)}/${date.slice(0, 4)}`
                              : date.slice(5)}
                        </span>
                      </div>
                    ))}
                  </div>
                </div>
              )}
              <p className="mt-2 text-xs text-slate-500">
                Chi tiêu trước khi trừ tiền hoàn lại.
              </p>
            </Panel>

            <div className="grid gap-4 lg:grid-cols-2">
              <Panel title="Chi tiêu theo nền tảng">
                {!platforms.length ? <Empty /> : (
                  <div className="space-y-4">
                    {platforms.map(([name, amount]) => (
                      <div key={name}>
                        <div className="mb-1 flex justify-between gap-2 text-sm">
                          <span>{platformNames[name] || name}</span>
                          <strong>{money(amount)}</strong>
                        </div>
                        <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                          <div
                            className="h-full rounded-full bg-blue-500"
                            style={{
                              width: `${Math.min(
                                100,
                                Number(amount) /
                                  Math.max(1, summary.total_spending) * 100,
                              )}%`,
                            }}
                          />
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </Panel>

              <Panel title="Trạng thái đơn hàng">
                {!statuses.length ? <Empty /> : (
                  <div className="space-y-3">
                    {statuses.map(([status, count]) => (
                      <div
                        key={status}
                        className="flex justify-between gap-2 border-b border-slate-100 pb-2 text-sm"
                      >
                        <span>{statusNames[status] || status}</span>
                        <strong>{count} đơn</strong>
                      </div>
                    ))}
                  </div>
                )}
              </Panel>

              <Panel title="Phương thức thanh toán">
                <div className="space-y-3 text-sm">
                  {[
                    ['Thanh toán bằng ví', summary.wallet_spending],
                    ['Chuyển khoản trực tiếp', summary.bank_spending],
                    ['Thưởng và điều chỉnh tăng', summary.adjustments_credit],
                    ['Điều chỉnh giảm', summary.adjustments_debit],
                  ].map(([label, amount]) => (
                    <div key={label} className="flex justify-between gap-3">
                      <span>{label}</span>
                      <strong>{money(amount)}</strong>
                    </div>
                  ))}
                </div>
              </Panel>

              <Panel title="Đơn hàng theo nhóm dịch vụ">
                <div className="space-y-3 text-sm">
                  {[
                    ['Mạng xã hội', data.orders_by_type?.social],
                    ['Dịch vụ số', data.orders_by_type?.digital],
                    ['SMS và báo chí', data.orders_by_type?.custom],
                  ].map(([label, count]) => (
                    <div key={label} className="flex justify-between gap-3">
                      <span>{label}</span>
                      <strong>{count || 0} đơn</strong>
                    </div>
                  ))}
                </div>
              </Panel>
            </div>

            <Panel title="Dịch vụ mạng xã hội thường đặt">
              {!data.frequent_services?.length ? <Empty /> : (
                <div className="divide-y divide-slate-100">
                  {data.frequent_services.map(service => (
                    <div
                      key={service.id}
                      className="flex items-center justify-between gap-3 py-3"
                    >
                      <div className="min-w-0">
                        <p className="break-words text-sm font-bold">
                          {service.name}
                        </p>
                        <p className="mt-1 text-xs text-slate-500">
                          {platformNames[service.platform] || service.platform}
                          {' · '}{service.total} đơn
                        </p>
                      </div>

                      {service.is_active ? (
                        <Link
                          to={`/my-orders?order=${service.latest_order_id}`}
                          className="shrink-0 text-xs font-bold text-blue-600"
                        >
                          Mở đơn để đặt lại
                        </Link>
                      ) : (
                        <span className="shrink-0 text-xs text-slate-400">
                          Ngừng bán
                        </span>
                      )}
                    </div>
                  ))}
                </div>
              )}
            </Panel>

            <p className="text-xs leading-relaxed text-slate-500">
              Tiền nạp không được tính là chi tiêu.
              Chi tiêu ròng bằng tiền đã thanh toán trừ tiền hoàn vào ví
              trong khoảng thời gian đã chọn.
              Số lượng đơn tính theo ngày tạo đơn.
              Trạng thái đơn phản ánh tình trạng hiện tại.
            </p>
          </>
        )}
      </div>
    </main>
  )
}

export default function CustomerSpendingPage() {
  const [token, setToken] = useState(() => getCustomerToken())

  useEffect(() => {
    const update = () => setToken(getCustomerToken())

    const events = [
      'storage',
      'noscam-customer-updated',
      'noscam-auth-expired',
    ]

    events.forEach(name => window.addEventListener(name, update))

    return () => {
      events.forEach(name => window.removeEventListener(name, update))
    }
  }, [])

  if (!token) {
    return (
      <main className="min-h-[65vh] px-4 py-16 text-center">
        <h1 className="text-2xl font-black">Thống kê chi tiêu</h1>
        <p className="my-4 text-slate-500">
          Vui lòng đăng nhập để xem thống kê của bạn.
        </p>
        <Link
          to="/login"
          className="inline-block rounded-xl bg-blue-600 px-5 py-3 font-bold text-white"
        >
          Đăng nhập
        </Link>
      </main>
    )
  }

  return <SpendingContent key={token} token={token} />
}
