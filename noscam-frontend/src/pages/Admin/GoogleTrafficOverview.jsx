import { useEffect, useState } from 'react'
import { adminService } from '../../services/adminService'

const number = value =>
  value == null
    ? '—'
    : Number(value).toLocaleString('vi-VN')

const percent = value =>
  value == null
    ? '—'
    : `${(Number(value) * 100).toFixed(2)}%`

const decimal = value =>
  value == null
    ? '—'
    : Number(value).toFixed(2)

const dateTime = value =>
  value
    ? new Date(value).toLocaleString('vi-VN', {
        timeZone: 'Asia/Ho_Chi_Minh',
      })
    : 'Chưa đồng bộ'

const dateLabel = value =>
  value
    ? value.split('-').reverse().join('/')
    : '—'

const METRICS = [
  {
    key: 'impressions',
    label: 'Hiển thị Google',
    format: number,
    style: 'border-blue-200 bg-blue-50 text-blue-700',
  },
  {
    key: 'clicks',
    label: 'Lượt nhấp Google',
    format: number,
    style: 'border-emerald-200 bg-emerald-50 text-emerald-700',
  },
  {
    key: 'ctr',
    label: 'Tỷ lệ nhấp CTR',
    format: percent,
    style: 'border-purple-200 bg-purple-50 text-purple-700',
  },
  {
    key: 'position',
    label: 'Vị trí trung bình',
    format: decimal,
    style: 'border-orange-200 bg-orange-50 text-orange-700',
  },
]

function Change({ metric, current, previous }) {
  if (
    current == null ||
    previous == null ||
    !Number.isFinite(Number(current)) ||
    !Number.isFinite(Number(previous))
  ) return null

  const difference = Number(current) - Number(previous)

  const improved = metric === 'position'
    ? difference < 0
    : difference > 0

  const color = difference === 0
    ? 'text-slate-500'
    : improved
      ? 'text-emerald-700'
      : 'text-red-700'

  let label

  if (metric === 'ctr') {
    label = `${difference > 0 ? '+' : ''}${(difference * 100).toFixed(2)} điểm %`
  } else if (metric === 'position') {
    label = `${difference > 0 ? '+' : ''}${difference.toFixed(2)} vị trí`
  } else if (Number(previous) === 0) {
    label = difference === 0
      ? 'Không đổi'
      : `+${number(difference)}`
  } else {
    const change = difference / Number(previous) * 100
    label = `${change > 0 ? '+' : ''}${change.toFixed(1)}%`
  }

  return (
    <p className={`mt-2 text-xs font-semibold ${color}`}>
      {difference > 0 ? '↑ ' : difference < 0 ? '↓ ' : ''}
      {label}
    </p>
  )
}

function MetricCards({ metrics, previous }) {
  return (
    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
      {METRICS.map(item => (
        <div
          key={item.key}
          className={`min-w-0 rounded-xl border p-3 sm:p-4 ${item.style}`}
        >
          <p className="text-xs font-semibold sm:text-sm">
            {item.label}
          </p>

          <p className="mt-2 break-words text-2xl font-bold tabular-nums sm:text-3xl">
            {item.format(metrics?.[item.key])}
          </p>

          <Change
            metric={item.key}
            current={metrics?.[item.key]}
            previous={previous?.[item.key]}
          />
        </div>
      ))}
    </div>
  )
}

function DayStatus({ day }) {
  const status = day?.status

  const labels = {
    provisional: 'Dữ liệu sơ bộ',
    final: 'Đã hoàn tất',
    unknown: 'Chưa xác nhận hoàn tất',
    unavailable: 'Chưa có dữ liệu',
  }

  return (
    <span className={`rounded-full px-3 py-1 text-xs font-semibold ${
      status === 'final'
        ? 'bg-emerald-100 text-emerald-700'
        : status === 'provisional'
          ? 'bg-amber-100 text-amber-800'
          : 'bg-slate-100 text-slate-600'
    }`}>
      {labels[status] || 'Chưa có dữ liệu'}
    </span>
  )
}

function Trend({ dates }) {
  const maxImpressions = Math.max(
    1,
    ...dates.map(day => day.metrics?.impressions ?? 0)
  )

  const maxClicks = Math.max(
    1,
    ...dates.map(day => day.metrics?.clicks ?? 0)
  )

  return (
    <div className="space-y-3 rounded-xl border border-slate-200 p-4">
      <h3 className="font-bold text-slate-900">
        Hiệu suất tìm kiếm 14 ngày gần nhất
      </h3>

      <div className="flex flex-wrap gap-4 text-xs font-semibold">
        <span className="text-blue-700">
          ● Lượt hiển thị
        </span>

        <span className="text-emerald-700">
          ● Lượt nhấp
        </span>
      </div>

      <div className="overflow-x-auto">
        <div className="min-w-[480px] space-y-3">
          {dates.map(day => (
            <div
              key={day.date}
              className="grid grid-cols-[85px_1fr_55px_1fr_55px] items-center gap-2 text-xs"
            >
              <span>{dateLabel(day.date)}</span>

              {day.metrics == null ? (
                <span className="col-span-4 rounded bg-slate-100 px-2 py-1 text-slate-500">
                  Chưa có dữ liệu
                </span>
              ) : (
                <>
                  <div className="h-3 overflow-hidden rounded-full bg-blue-50">
                    <div
                      className="h-full rounded-full bg-blue-500"
                      style={{
                        width: `${day.metrics.impressions / maxImpressions * 100}%`,
                      }}
                    />
                  </div>

                  <strong className="text-right text-blue-700">
                    {number(day.metrics.impressions)}
                  </strong>

                  <div className="h-3 overflow-hidden rounded-full bg-emerald-50">
                    <div
                      className="h-full rounded-full bg-emerald-500"
                      style={{
                        width: `${day.metrics.clicks / maxClicks * 100}%`,
                      }}
                    />
                  </div>

                  <strong className="text-right text-emerald-700">
                    {number(day.metrics.clicks)}
                  </strong>
                </>
              )}
            </div>
          ))}
        </div>
      </div>

      <p className="text-xs text-slate-500">
        Hai nhóm thanh sử dụng thang đo riêng.
        Ngày thiếu dữ liệu không được tính thành 0.
      </p>
    </div>
  )
}

export default function GoogleTrafficOverview({
  compact = false,
}) {
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(false)
  const [period, setPeriod] = useState('latest')
  const [refresh, setRefresh] = useState(0)

  useEffect(() => {
    let active = true
    let busy = false

    async function load() {
      if (busy || document.hidden) return

      busy = true

      try {
        const response =
          await adminService.recentSearchConsole()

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

    const timer = setInterval(load, 60000)

    document.addEventListener('visibilitychange', load)


    return () => {
      active = false
      clearInterval(timer)

      document.removeEventListener('visibilitychange', load)

    }
  }, [refresh])

  const result = data?.result
  const dates = result?.dates || []

  const currentDate = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/Los_Angeles',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date())

  const today = dates.find(
    day => day.date === currentDate
  )

  const yesterdayDate = new Date(
    `${currentDate}T12:00:00Z`
  )

  yesterdayDate.setUTCDate(
    yesterdayDate.getUTCDate() - 1
  )

  const yesterdayKey = yesterdayDate
    .toISOString()
    .slice(0, 10)

  const yesterday = dates.find(
    day => day.date === yesterdayKey
  )

  const latest = result?.latest_available

  const useLatestFallback =
    compact &&
    today?.metrics == null &&
    latest?.metrics != null &&
    latest?.date != null &&
    latest.date < currentDate

  const day = useLatestFallback
    ? latest
    : compact || period === 'today'
      ? today
      : period === 'yesterday'
        ? yesterday
        : latest

  const selectedDate = useLatestFallback
    ? latest.date
    : compact || period === 'today'
      ? currentDate
      : period === 'yesterday'
        ? yesterdayKey
        : day?.date

  const selectedLabel = useLatestFallback
    ? 'Ngày gần nhất'
    : compact || period === 'today'
      ? 'Ngày hiện tại của Google'
      : period === 'yesterday'
        ? 'Ngày trước đó của Google'
        : 'Ngày gần nhất'

  const dayIndex = dates.findIndex(
    item => item.date === day?.date
  )

  const previousDay = dayIndex > 0
    ? dates[dayIndex - 1]
    : null

  const comparable =
    day?.status === 'final' &&
    previousDay?.status === 'final' &&
    day?.metrics != null &&
    previousDay?.metrics != null


  return (
    <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-slate-900">
            Hiệu suất tìm kiếm Google
          </h2>

          <p className="mt-1 text-xs text-slate-500">
            Google Search Console · Tìm kiếm tự nhiên
          </p>
        </div>

        <button
          type="button"
          disabled={loading}
          onClick={() => setRefresh(value => value + 1)}
          className="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 disabled:opacity-50"
        >
          Tải lại
        </button>
      </div>

      {!compact && (
        <div className="flex flex-wrap gap-2">
          {[
            ['today', 'Ngày hiện tại của Google'],
            ['yesterday', 'Ngày trước đó của Google'],
            ['latest', 'Ngày có dữ liệu mới nhất'],
          ].map(([key, label]) => (
            <button
              type="button"
              key={key}
              onClick={() => setPeriod(key)}
              className={`rounded-lg px-3 py-2 text-xs font-bold ${
                period === key
                  ? 'bg-blue-600 text-white'
                  : 'bg-slate-100 text-slate-600'
              }`}
            >
              {label}
            </button>
          ))}
        </div>
      )}

      <div className="flex flex-wrap items-center gap-2">
        <strong className="text-sm text-slate-700">
          {selectedLabel}
          {' · '}{dateLabel(selectedDate)}
        </strong>

        <DayStatus day={day} />
      </div>

      <MetricCards
        metrics={day?.metrics}
        previous={comparable ? previousDay.metrics : null}
      />

      {comparable && (
        <p className="text-xs text-slate-500">
          So với ngày {dateLabel(previousDay.date)}.
          Chỉ so sánh hai ngày đã hoàn tất dữ liệu.
        </p>
      )}

      {loading && (
        <p className="text-sm text-slate-500">
          Đang tải dữ liệu Google...
        </p>
      )}

      {error && (
        <p className="rounded-lg bg-red-50 p-3 text-xs text-red-700">
          Không thể tải dữ liệu mới.
          Số liệu đang hiển thị có thể đã cũ.
        </p>
      )}

      {useLatestFallback && (
        <p className="rounded-lg bg-blue-50 p-3 text-xs text-blue-800">
          Google chưa cung cấp dữ liệu ngày {dateLabel(currentDate)}.
          Đang hiển thị số liệu ngày gần nhất có dữ liệu.
          Hệ thống sẽ tự động cập nhật khi có số liệu mới.
        </p>
      )}

      {!loading && !day?.metrics && (
        <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
          Google chưa cung cấp số liệu cho ngày này.
          Không đồng nghĩa với 0 lượt hiển thị hoặc 0 lượt nhấp.
        </p>
      )}

      {latest?.metrics && latest.date !== selectedDate && (
        <div className="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <strong className="text-sm">
              Dữ liệu gần nhất: {dateLabel(latest.date)}
            </strong>

            <DayStatus day={latest} />
          </div>

          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {METRICS.map(item => (
              <div key={item.key}>
                <p className="text-xs text-slate-500">
                  {item.label}
                </p>

                <p className="mt-1 text-lg font-bold text-slate-900">
                  {item.format(latest.metrics[item.key])}
                </p>
              </div>
            ))}
          </div>
        </div>
      )}

      {!compact && dates.length > 0 && (
        <Trend dates={dates} />
      )}

      {(data?.stale || data?.last_failure_at) && (
        <p className="rounded-lg bg-amber-50 p-3 text-xs text-amber-800">
          Dữ liệu chưa được đồng bộ đúng chu kỳ
          hoặc lần đồng bộ gần nhất gặp lỗi.
        </p>
      )}

      <div className="flex flex-wrap justify-between gap-2 text-xs text-slate-500">
        <span>
          Đồng bộ: {dateTime(data?.checked_at)} (GMT+7)
        </span>

        <span>
          Giờ hiển thị: Việt Nam (GMT+7)
        </span>
      </div>

      <p className="text-xs text-slate-500">
        Ngày thống kê giữ nguyên theo kỳ báo cáo
        của Google Search Console (giờ Thái Bình Dương).
      </p>
    </section>
  )
}
