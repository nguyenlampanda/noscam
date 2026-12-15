import { sourceLabel, pageLabel, sharePercent } from './controlCenterLabels.mjs'
import { useEffect, useState } from 'react'
import adminService from '../../services/adminService'

const number = value =>
  value == null
    ? '—'
    : Number(value).toLocaleString('vi-VN')


const colors = [
  '#2563eb',
  '#059669',
  '#7c3aed',
  '#ea580c',
  '#db2777',
  '#0891b2',
]

function Metric({ label, value, note, color }) {
  return (
    <div className={`min-w-0 rounded-xl border p-3 sm:p-4 ${color}`}>
      <p className="text-xs font-semibold sm:text-sm">
        {label}
      </p>

      <p className="mt-2 text-3xl font-bold tabular-nums">
        {number(value)}
      </p>

      <p className="mt-2 text-[11px] opacity-80">
        {note}
      </p>
    </div>
  )
}

function Breakdown({ title, rows, field, total }) {
  const sorted = [...(rows || [])].sort(
    (a, b) => Number(b.sessions) - Number(a.sessions)
  )

  const max = Math.max(
    1,
    ...sorted.map(row => Number(row.sessions))
  )

  return (
    <div className="space-y-4 rounded-xl border border-slate-200 p-4">
      <h3 className="font-bold text-slate-900">
        {title}
      </h3>

      {!sorted.length && (
        <p className="text-sm text-slate-500">
          Chưa ghi nhận dữ liệu.
        </p>
      )}

      {sorted.slice(0, 12).map((row, index) => (
        <div key={row[field]} className="space-y-1.5">
          <div className="flex items-center justify-between gap-3 text-sm">
            <span className="min-w-0 break-all text-slate-700">
              {field === 'source'
                ? sourceLabel(row[field])
                : pageLabel(row[field])}
            </span>

            <div className="cc-breakdown-value">
              <strong className="tabular-nums">
              {number(row.sessions)}
            </strong>
              {sharePercent(row.sessions, total) !== null && (
                <span>
                  {number(sharePercent(row.sessions, total))}%
                </span>
              )}
            </div>
          </div>

          <div className="h-2.5 overflow-hidden rounded-full bg-slate-100">
            <div
              className="h-full rounded-full"
              style={{
                width: `${Math.min(100, sharePercent(row.sessions, total) ?? Number(row.sessions) / max * 100)}%`,
                backgroundColor: colors[index % colors.length],
              }}
            />
          </div>
        </div>
      ))}
    </div>
  )
}

export default function CustomerTrafficOverview({
  compact = false,
}) {
  const [data, setData] = useState(null)
  const [error, setError] = useState(false)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    let active = true
    let busy = false

    async function load() {
      if (busy || document.hidden) return

      busy = true

      try {
        const response =
          await adminService.customerAnalytics()

        if (active) {
          setData(response?.data || null)
          setError(false)
        }
      } catch {
        if (active) setError(true)
      } finally {
        busy = false
        if (active) setLoading(false)
      }
    }

    load()

    const timer = window.setInterval(load, 30000)

    document.addEventListener(
      'visibilitychange',
      load
    )

    return () => {
      active = false
      window.clearInterval(timer)

      document.removeEventListener(
        'visibilitychange',
        load
      )
    }
  }, [])

  const currentDate = new Intl.DateTimeFormat(
    'en-CA',
    {
      timeZone: 'Asia/Ho_Chi_Minh',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    }
  ).format(new Date())

  const todayValue =
    data?.today_date === currentDate
      ? data?.sessions_today
      : null

  const checkedAt = data?.checked_at
    ? new Date(data.checked_at).toLocaleString(
        'vi-VN',
        { timeZone: 'Asia/Ho_Chi_Minh' }
      )
    : 'Chưa cập nhật'

  return (
    <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="text-lg font-bold text-slate-900">
            Truy cập khách hàng
          </h2>

          <p className="mt-1 text-xs text-slate-500">
            Thống kê phiên truy cập website · GMT+7
          </p>
        </div>

        <span className={`flex items-center gap-1.5 text-xs font-semibold ${
          error
            ? 'text-red-600'
            : loading
              ? 'text-slate-500'
              : 'text-emerald-700'
        }`}>
          <span className={`h-2 w-2 rounded-full ${
            error
              ? 'bg-red-500'
              : loading
                ? 'bg-slate-400'
                : 'animate-pulse bg-emerald-500'
          }`} />

          {error
            ? 'Lỗi cập nhật'
            : loading
              ? 'Đang tải'
              : 'Tự động cập nhật'}
        </span>
      </div>

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Metric
          label="Phiên truy cập hôm nay"
          value={todayValue}
          note="Phiên ghi nhận hoạt động từ 00:00 GMT+7"
          color="border-violet-200 bg-violet-50 text-violet-700"
        />

        <Metric
          label="Đang hoạt động"
          value={data?.active_sessions}
          note="Phiên hoạt động trong 5 phút"
          color="border-orange-200 bg-orange-50 text-orange-700"
        />

        <Metric
          label="Phiên trong 24 giờ"
          value={data?.sessions_24h}
          note="24 giờ gần nhất"
          color="border-blue-200 bg-blue-50 text-blue-700"
        />

        <Metric
          label="Lượt xem bản ghi trang mới"
          value={data?.new_session_page_views}
          note="Tổng lượt xem tích lũy của bản ghi tạo trong 24 giờ"
          color="border-cyan-200 bg-cyan-50 text-cyan-700"
        />
      </div>

      {error && (
        <p className="rounded-lg bg-red-50 p-3 text-xs text-red-700">
          Không tải được dữ liệu mới.
          Số liệu đang hiển thị có thể đã cũ.
        </p>
      )}

      {!compact && data && (
        <div className="grid gap-4 lg:grid-cols-2">
          <Breakdown
            title="Nguồn truy cập trong 24 giờ"
            rows={data.sources}
            field="source"
            total={data?.sessions_24h}
          />

          <Breakdown
            title="Trang được truy cập trong 24 giờ"
            rows={data.pages}
            field="page"
            total={data?.sessions_24h}
          />
        </div>
      )}

      <div className="space-y-1 text-xs text-slate-500">
        <p>Cập nhật: {checkedAt}</p>

        <p>
          Không tính truy cập nội bộ đã nhận diện.
          Số phiên không phải số người duy nhất.
        </p>

        {!compact && (
          <p>
            Tỷ lệ phần trăm tính trên tổng phiên 24 giờ. Một phiên có thể truy cập nhiều trang hoặc
            được ghi nhận ở nhiều nhóm.
            Không cộng các nhóm để tính tổng khách.
          </p>
        )}
      </div>
    </section>
  )
}
