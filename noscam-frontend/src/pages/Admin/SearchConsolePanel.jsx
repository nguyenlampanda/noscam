import GoogleTrafficOverview from './GoogleTrafficOverview'
import { useEffect, useState } from 'react'
import SeoInsightsPanel from './SeoInsightsPanel'
import { adminService } from '../../services/adminService'

const number = value =>
  value == null
    ? '—'
    : Number(value).toLocaleString('vi-VN')

const percent = value =>
  value == null
    ? '—'
    : (Number(value) * 100).toFixed(2) + '%'

const decimal = value =>
  value == null
    ? '—'
    : Number(value).toFixed(2)

const dateTime = value =>
  value
    ? new Date(value).toLocaleString('vi-VN')
    : 'Chưa có dữ liệu'

function Metric({ label, value }) {
  const colors = {
    'Lượt click': 'border-emerald-200 bg-emerald-50 text-emerald-700',
    'Lượt hiển thị': 'border-blue-200 bg-blue-50 text-blue-700',
    'CTR trung bình': 'border-purple-200 bg-purple-50 text-purple-700',
    'Vị trí trung bình': 'border-orange-200 bg-orange-50 text-orange-700',
  }
  return (
    <div className={`rounded-xl border p-4 ${colors[label] || "border-slate-200 bg-white text-slate-900"}`}>
      <p className="text-xs font-semibold">
        {label}
      </p>
      <p className="mt-2 text-3xl font-bold tabular-nums">
        {value}
      </p>
    </div>
  )
}

function PerformanceTable({ title, group }) {
  const rows = group?.data || []

  return (
    <div className="rounded-xl border border-slate-200 p-4">
      <h3 className="font-bold text-slate-900">
        {title}
      </h3>

      {!group?.available ? (
        <p className="mt-3 text-sm text-slate-500">
          Dữ liệu chưa khả dụng.
        </p>
      ) : rows.length === 0 ? (
        <p className="mt-3 text-sm text-slate-500">
          Chưa có dữ liệu tìm kiếm hoàn tất.
        </p>
      ) : (
        <div className="mt-3 max-h-96 overflow-auto">
          <table className="w-full text-left text-sm">
            <thead className="sticky top-0 bg-slate-50">
              <tr>
                {['Nội dung', 'Click', 'Hiển thị', 'CTR', 'Vị trí'].map(label => (
                  <th key={label} className="p-2 font-medium">
                    {label}
                  </th>
                ))}
              </tr>
            </thead>

            <tbody>
              {rows.map((row, i) => (
                <tr key={i} className="border-b border-slate-100">
                  <td className="min-w-32 break-all p-2">
                    {row.keys?.join(' / ')}
                  </td>
                  <td className="p-2 font-bold tabular-nums text-emerald-700">{number(row.clicks)}</td>
                  <td className="p-2 font-bold tabular-nums text-blue-700">{number(row.impressions)}</td>
                  <td className="p-2 font-semibold tabular-nums text-purple-700">{percent(row.ctr)}</td>
                  <td className="p-2 font-semibold tabular-nums text-orange-700">{decimal(row.position)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}

function SearchTrend({ group }) {
  const rows = [...(group?.data || [])].sort(
    (a, b) => String(a.keys?.[0]).localeCompare(
      String(b.keys?.[0])
    )
  )

  const max = Math.max(
    1,
    ...rows.map(row => Number(row.impressions || 0))
  )

  return (
    <div className="rounded-xl border border-slate-200 p-4">
      <h3 className="font-bold">
        Lượt hiển thị trên Google theo ngày
      </h3>

      {!group?.available || rows.length === 0 ? (
        <p className="mt-4 text-sm text-slate-500">
          Chưa đủ dữ liệu để hiển thị biểu đồ.
        </p>
      ) : (
        <div className="mt-4 space-y-2">
          {rows.map((row, i) => (
            <div
              key={i}
              className="grid grid-cols-[85px_1fr_55px] items-center gap-2 text-xs"
            >
              <span>{row.keys?.[0]}</span>

              <div className="h-3 overflow-hidden rounded-full bg-slate-100">
                <div
                  className="h-full rounded-full bg-blue-500"
                  style={{
                    width: `${Math.max(
                      0,
                      Number(row.impressions || 0) / max * 100
                    )}%`,
                  }}
                />
              </div>

              <span className="text-right">
                {number(row.impressions)}
              </span>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}

export default function SearchConsolePanel() {
  const [days, setDays] = useState(28)
  const [refresh, setRefresh] = useState(0)
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(false)

  useEffect(() => {
    let active = true

    setLoading(true)
    setError(false)
    setData(null)

    async function load() {
      try {
        const response = await adminService.searchConsole(days)

        if (active) {
          setData(response?.data || null)
        }
      } catch {
        if (active) setError(true)
      } finally {
        if (active) setLoading(false)
      }
    }

    load()

    return () => {
      active = false
    }
  }, [days, refresh])

  const performance = data?.performance?.data?.result
  const totals = performance?.totals
  const groups = performance?.groups || {}
  const sitemaps = data?.sitemaps?.data?.result || []
  const inspection = data?.homepage_inspection?.data?.result

  const connected = Boolean(
    data?.performance?.available ||
    data?.sitemaps?.available ||
    data?.homepage_inspection?.available
  )

  const complete = Boolean(
    data?.performance?.available &&
    data?.sitemaps?.available &&
    data?.homepage_inspection?.available
  )

  return (
    <div className="space-y-4">
      <GoogleTrafficOverview />
    <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-slate-900">
            Google Search Console
          </h2>

          <p className="mt-1 text-sm text-slate-500">
            Hiệu suất tìm kiếm tự nhiên của NoScam.vn
          </p>
        </div>

        <span className={`rounded-full px-3 py-1 text-xs font-bold ${
          complete
            ? 'bg-emerald-50 text-emerald-700'
            : 'bg-slate-100 text-slate-600'
        }`}>
          {loading
            ? 'Đang tải'
            : complete
              ? 'Đã kết nối'
              : connected
                ? 'Kết nối một phần'
                : 'Chưa khả dụng'}
        </span>
      </div>

      <div className="flex flex-wrap gap-2">
        {[7, 28, 90].map(value => (
          <button
            type="button"
            key={value}
            onClick={() => setDays(value)}
            className={`rounded-lg px-4 py-2 text-sm font-bold ${
              days === value
                ? 'bg-blue-600 text-white'
                : 'bg-slate-100 text-slate-600'
            }`}
          >
            {value} ngày
          </button>
        ))}

        <button
          type="button"
          disabled={loading}
          onClick={() => setRefresh(value => value + 1)}
          className="rounded-lg border border-slate-200 px-4 py-2 text-sm disabled:opacity-50"
        >
          Tải lại
        </button>
      </div>

      {loading ? (
        <p className="py-8 text-center text-sm text-slate-500">
          Đang lấy dữ liệu Google Search Console...
        </p>
      ) : error ? (
        <p className="rounded-lg bg-red-50 p-4 text-sm text-red-700">
          Không thể tải dữ liệu. Vui lòng thử lại.
        </p>
      ) : (
        <>
          <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <Metric
              label="Lượt click"
              value={number(totals?.clicks)}
            />

            <Metric
              label="Lượt hiển thị"
              value={number(totals?.impressions)}
            />

            <Metric
              label="CTR trung bình"
              value={percent(totals?.ctr)}
            />

            <Metric
              label="Vị trí trung bình"
              value={decimal(totals?.position)}
            />
          </div>

          <p className="text-xs text-slate-500">
            {performance?.start_date || '—'}
            {' đến '}
            {performance?.end_date || '—'}
            {' · Dữ liệu Google đã hoàn tất xử lý.'}
          </p>

          {data?.performance?.available &&
            !performance?.has_finalized_data && (
              <p className="rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
                Google chưa trả dữ liệu tìm kiếm hoàn tất
                trong khoảng thời gian này.
              </p>
            )}

          <SearchTrend group={groups.date} />

          <SeoInsightsPanel data={data} />

          <div className="grid gap-4 xl:grid-cols-2">
            <PerformanceTable
              title="Từ khóa tìm kiếm"
              group={groups.query}
            />

            <PerformanceTable
              title="Hiệu suất từng trang"
              group={groups.page}
            />

            <PerformanceTable
              title="Quốc gia"
              group={groups.country}
            />

            <PerformanceTable
              title="Thiết bị"
              group={groups.device}
            />
          </div>

          <div className="grid gap-4 xl:grid-cols-2">
            <div className="space-y-3 rounded-xl border border-slate-200 p-4">
              <h3 className="font-bold">
                Tình trạng Sitemap
              </h3>

              {!data?.sitemaps?.available ? (
                <p className="text-sm text-slate-500">
                  Sitemap API chưa khả dụng.
                </p>
              ) : sitemaps.length === 0 ? (
                <p className="text-sm text-slate-500">
                  Chưa có sitemap được gửi.
                </p>
              ) : sitemaps.map((item, i) => (
                <div
                  key={i}
                  className="space-y-2 rounded-lg bg-slate-50 p-3 text-sm"
                >
                  <p className="break-all font-bold">
                    {item.path}
                  </p>

                  <p>Đang chờ: {item.isPending ? 'Có' : 'Không'}</p>

                  <p>Lỗi: {number(item.errors)}</p>

                  <p>Cảnh báo: {number(item.warnings)}</p>

                  <p>
                    URL đã gửi: {
                      number(
                        (item.contents || []).reduce(
                          (sum, entry) =>
                            sum + Number(entry.submitted || 0),
                          0
                        )
                      )
                    }
                  </p>

                  <p>
                    Google đọc lần cuối:
                    {' '}{dateTime(item.lastDownloaded)}
                  </p>
                </div>
              ))}
            </div>

            <div className="space-y-3 rounded-xl border border-slate-200 p-4">
              <h3 className="font-bold">
                Homepage – Trạng thái lập chỉ mục
              </h3>

              {!inspection ? (
                <p className="text-sm text-slate-500">
                  Chưa có kết quả kiểm tra.
                </p>
              ) : (
                <div className="space-y-2 text-sm">
                  <p className="font-bold">
                    {inspection.coverageState || 'Chưa xác định'}
                  </p>

                  <p>
                    Kết quả: {inspection.verdict || '—'}
                  </p>

                  <p>
                    Truy cập: {inspection.pageFetchState || '—'}
                  </p>

                  <p>
                    Robots: {inspection.robotsTxtState || '—'}
                  </p>

                  <p>
                    Crawl lần cuối:
                    {' '}{dateTime(inspection.lastCrawlTime)}
                  </p>

                  <p className="break-all">
                    Google canonical:
                    {' '}{inspection.googleCanonical || '—'}
                  </p>

                  <p className="text-xs text-slate-500">
                    Đây là dữ liệu lần crawl gần nhất,
                    không phải kiểm tra URL trực tiếp.
                  </p>
                </div>
              )}
            </div>
          </div>

          <p className="text-xs text-slate-500">
            Nguồn: Google Search Console API.
            Hiệu suất và URL Inspection được cache 6 giờ,
            sitemap 1 giờ. Bảng hiển thị tối đa 100 dòng mỗi nhóm.
            Lượt tải lại không bỏ qua cache.
          </p>

          <a
            href="https://search.google.com/search-console?resource_id=sc-domain%3Anoscam.vn"
            target="_blank"
            rel="noopener noreferrer"
            className="inline-block text-sm font-bold text-blue-600"
          >
            Mở Google Search Console
          </a>
        </>
      )}
    </section>
    </div>
  )
}
