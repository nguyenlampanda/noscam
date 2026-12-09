import SeoRevenuePanel from './SeoRevenuePanel'
import { useMemo, useState } from 'react'

const num = value =>
  value == null
    ? '—'
    : Number(value).toLocaleString('vi-VN')

const date = value =>
  value
    ? new Date(value).toLocaleString('vi-VN')
    : 'Chưa kiểm tra'

const pct = value =>
  value == null
    ? '—'
    : (Number(value) * 100).toFixed(2) + '%'

function Metric({ label, value }) {
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-3">
      <p className="text-xs text-slate-500">{label}</p>
      <p className="mt-2 text-xl font-bold">{value}</p>
    </div>
  )
}

function Comparison({ performance }) {
  const current = performance?.totals
  const previous = performance?.previous_period?.data

  return (
    <section className="rounded-xl border border-slate-200 p-4">
      <h3 className="font-bold">So sánh với kỳ trước</h3>

      {!current || !previous?.totals ? (
        <p className="mt-3 text-sm text-slate-500">
          Chưa đủ dữ liệu để so sánh hai kỳ.
        </p>
      ) : (
        <>
          <p className="mt-2 text-xs text-slate-500">
            Kỳ trước: {previous.start_date} – {previous.end_date}
          </p>

          <div className="mt-3 overflow-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50">
                <tr>
                  {['Chỉ số', 'Hiện tại', 'Kỳ trước', 'Thay đổi'].map(
                    label => <th key={label} className="p-2">{label}</th>
                  )}
                </tr>
              </thead>

              <tbody>
                {[
                  ['Click', 'clicks', num],
                  ['Hiển thị', 'impressions', num],
                  ['CTR', 'ctr', pct],
                  ['Vị trí', 'position', v => Number(v).toFixed(2)],
                ].map(([label, key, format]) => {
                  const a = current[key]
                  const b = previous.totals[key]

                  const delta = a == null || b == null
                    ? null
                    : Number(a) - Number(b)

                  const better = key === 'position'
                    ? delta < 0
                    : delta > 0

                  const change = delta == null
                    ? '—'
                    : key === 'ctr'
                      ? `${(delta * 100).toFixed(2)} điểm %`
                      : delta.toLocaleString('vi-VN', {
                          maximumFractionDigits: 2,
                        })

                  return (
                    <tr key={key} className="border-b border-slate-100">
                      <td className="p-2">{label}</td>
                      <td className="p-2">{a == null ? '—' : format(a)}</td>
                      <td className="p-2">{b == null ? '—' : format(b)}</td>
                      <td className={`p-2 font-medium ${
                        delta == null || delta === 0
                          ? 'text-slate-500'
                          : better
                            ? 'text-emerald-700'
                            : 'text-red-700'
                      }`}>
                        {delta > 0 ? '+' : ''}{change}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        </>
      )}
    </section>
  )
}

function Opportunities({ group }) {
  const rows = useMemo(() => {
    return [...(group?.data || [])]
      .filter(row =>
        Number(row.impressions) >= 20 &&
        Number(row.position) >= 4 &&
        Number(row.position) <= 30 &&
        Number(row.ctr) < 0.03
      )
      .sort((a, b) => b.impressions - a.impressions)
      .slice(0, 30)
  }, [group])

  return (
    <section className="rounded-xl border border-slate-200 p-4">
      <h3 className="font-bold">Cơ hội tối ưu từ khóa</h3>

      <p className="mt-2 text-xs text-slate-500">
        Gợi ý: ít nhất 20 lượt hiển thị, vị trí 4–30 và CTR dưới 3%.
        Đây là bộ lọc tham khảo, không phải dự báo thứ hạng.
      </p>

      {!group?.available ? (
        <p className="mt-3 text-sm text-slate-500">
          Dữ liệu từ khóa chưa khả dụng.
        </p>
      ) : !rows.length ? (
        <p className="mt-3 text-sm text-slate-500">
          Chưa có từ khóa đáp ứng điều kiện.
        </p>
      ) : (
        <div className="mt-3 max-h-96 overflow-auto">
          <table className="w-full text-left text-sm">
            <thead className="sticky top-0 bg-slate-50">
              <tr>
                {['Từ khóa', 'Hiển thị', 'CTR', 'Vị trí'].map(
                  label => <th key={label} className="p-2">{label}</th>
                )}
              </tr>
            </thead>

            <tbody>
              {rows.map((row, i) => (
                <tr key={i} className="border-b border-slate-100">
                  <td className="min-w-32 break-all p-2">{row.keys?.[0]}</td>
                  <td className="p-2">{num(row.impressions)}</td>
                  <td className="p-2">{pct(row.ctr)}</td>
                  <td className="p-2">{Number(row.position).toFixed(2)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  )
}

function IndexMonitor({ inspection }) {
  const [filter, setFilter] = useState('all')
  const [search, setSearch] = useState('')

  const snapshot = inspection?.data

  const rows = (snapshot?.urls || []).map(url => ({
    url,
    ...(snapshot?.rows?.[url] || {}),
  }))

  const status = row => {
    if (!row.result?.verdict) return 'unknown'

    if (row.result.verdict === 'PASS') return 'pass'

    return 'review'
  }

  const indexed = rows.filter(row => status(row) === 'pass').length
  const review = rows.filter(row => status(row) === 'review').length
  const unknown = rows.filter(row => status(row) === 'unknown').length

  const errors = rows.filter(row => row.error).length

  const stale = row => {
    const timestamp = Date.parse(row.checked_at || '')

    return !Number.isFinite(timestamp) ||
      Date.now() - timestamp > 26 * 3600000
  }

  const staleCount = rows.filter(stale).length

  const visible = rows.filter(row =>
    row.url.toLowerCase().includes(search.toLowerCase()) &&
    (
      filter === 'all' ||
      (filter === 'error' && row.error) ||
      (filter === 'stale' && stale(row)) ||
      status(row) === filter
    )
  )

  return (
    <section className="space-y-4 rounded-xl border border-slate-200 p-4">
      <div>
        <h3 className="font-bold">Giám sát lập chỉ mục toàn website</h3>
        <p className="mt-1 text-xs text-slate-500">
          URL lấy từ sitemap hiện tại. Dữ liệu là kết quả kiểm tra
          của Google, không phải kiểm tra trực tiếp website.
        </p>
      </div>

      {!inspection?.available ? (
        <p className="text-sm text-slate-500">
          Đang chờ bộ thu thập URL Inspection chạy lần đầu.
        </p>
      ) : (
        <>
          <div className="grid grid-cols-2 gap-2 lg:grid-cols-4">
            <Metric label="Tổng URL sitemap" value={rows.length} />
            <Metric label="Google PASS" value={indexed} />
            <Metric label="Cần xem xét" value={review} />
            <Metric label="Chưa có kết quả" value={unknown} />
          </div>

          {(errors > 0 || staleCount > 0) && (
            <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
              {errors} URL gặp lỗi đồng bộ; {staleCount} URL chưa có
              kết quả mới trong 26 giờ. Kết quả cũ được giữ lại.
            </p>
          )}

          <div className="flex flex-wrap gap-2">
            <input
              value={search}
              onChange={e => setSearch(e.target.value)}
              placeholder="Tìm URL..."
              className="min-w-0 flex-1 rounded-lg border border-slate-200 px-3 py-2 text-sm"
            />

            <select
              value={filter}
              onChange={e => setFilter(e.target.value)}
              className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
            >
              <option value="all">Tất cả</option>
              <option value="pass">Google PASS</option>
              <option value="review">Cần xem xét</option>
              <option value="unknown">Chưa kiểm tra</option>
              <option value="error">Lỗi đồng bộ</option>
              <option value="stale">Dữ liệu quá hạn</option>
            </select>
          </div>

          <div className="max-h-[520px] overflow-auto">
            <table className="w-full text-left text-sm">
              <thead className="sticky top-0 bg-slate-50">
                <tr>
                  {['URL', 'Kết quả Google', 'Canonical', 'Crawl gần nhất', 'Kiểm tra'].map(
                    label => <th key={label} className="p-2">{label}</th>
                  )}
                </tr>
              </thead>

              <tbody>
                {visible.map(row => {
                  const result = row.result || {}

                  const mismatch = Boolean(
                    result.googleCanonical &&
                    result.googleCanonical !== row.url
                  )

                  return (
                    <tr key={row.url} className="border-b border-slate-100">
                      <td className="min-w-48 break-all p-2">
                        <a
                          href={row.url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="font-medium text-blue-600"
                        >
                          {row.url.replace('https://noscam.vn', '') || '/'}
                        </a>
                      </td>

                      <td className="min-w-36 p-2">
                        <p className={
                          status(row) === 'pass'
                            ? 'font-bold text-emerald-700'
                            : 'font-medium text-amber-700'
                        }>
                          {result.verdict || 'Chưa kiểm tra'}
                        </p>

                        <p className="text-xs text-slate-500">
                          {result.coverageState || ''}
                        </p>

                        {row.previous_verdict &&
                          row.previous_verdict !== result.verdict && (
                            <p className="text-xs text-amber-700">
                              Trước đó: {row.previous_verdict}
                            </p>
                          )}

                        {row.error && (
                          <p className="text-xs text-red-700">
                            Lỗi đồng bộ gần nhất
                          </p>
                        )}
                      </td>

                      <td className="min-w-36 break-all p-2">
                        {mismatch
                          ? <span className="text-amber-700">
                              {result.googleCanonical}
                            </span>
                          : result.googleCanonical
                            ? 'Khớp URL'
                            : '—'}
                      </td>

                      <td className="min-w-32 p-2 text-xs">
                        {date(result.lastCrawlTime)}
                      </td>

                      <td className="min-w-32 p-2 text-xs">
                        {date(row.checked_at)}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>

            {!visible.length && (
              <p className="p-4 text-sm text-slate-500">
                Không có URL phù hợp bộ lọc.
              </p>
            )}
          </div>

          <p className="text-xs text-slate-500">
            Hiển thị {visible.length}/{rows.length} URL.
            Bộ thu thập chạy mỗi 30 phút, tối đa 10 URL mỗi lượt.
          </p>
        </>
      )}
    </section>
  )
}

export default function SeoInsightsPanel({ data }) {
  const performance = data?.performance?.data?.result

  return (
    <div className="space-y-4">
      {data?.performance?.stale && (
        <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
          Dữ liệu hiệu suất Google đã quá hạn đồng bộ.
        </p>
      )}

      <Comparison performance={performance} />

      <Opportunities group={performance?.groups?.query} />

      <SeoRevenuePanel attribution={data?.attribution} />

      <IndexMonitor inspection={data?.url_inspection} />
    </div>
  )
}
