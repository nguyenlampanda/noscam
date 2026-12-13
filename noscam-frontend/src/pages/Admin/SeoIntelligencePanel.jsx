import { useState } from 'react'

const num = value =>
  value == null ? '—' : Number(value).toLocaleString('vi-VN')

const pct = value =>
  value == null ? '—' : `${(Number(value) * 100).toFixed(2)}%`

const decimal = value =>
  value == null ? '—' : Number(value).toFixed(2)

const intents = {
  informational: 'Tìm thông tin',
  commercial: 'Tìm hiểu dịch vụ',
  transactional: 'Có nhu cầu giao dịch',
  navigational: 'Tìm thương hiệu',
  unknown: 'Chưa xác định',
}

const signals = {
  quick_win: 'Cơ hội gần Top 10',
  ranking_opportunity: 'Cơ hội cải thiện vị trí',
  ctr_review: 'Cần xem xét CTR',
  insufficient_sample: 'Mẫu dữ liệu nhỏ',
}

const confidence = {
  higher_sample: 'Mẫu lớn hơn',
  limited: 'Mẫu hạn chế',
  insufficient: 'Chưa đủ mẫu',
}

function Metric({ label, value, detail }) {
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-3">
      <p className="text-xs font-medium text-slate-500">{label}</p>
      <p className="mt-2 text-2xl font-bold tabular-nums text-slate-900">
        {num(value)}
      </p>
      {detail && (
        <p className="mt-1 text-xs text-slate-500">{detail}</p>
      )}
    </div>
  )
}

function DataTable({ headers, children }) {
  return (
    <div className="max-h-[480px] overflow-auto">
      <table className="w-full text-left text-sm">
        <thead className="sticky top-0 bg-slate-50">
          <tr>
            {headers.map(header => (
              <th key={header} scope="col" className="p-3 font-semibold">
                {header}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>{children}</tbody>
      </table>
    </div>
  )
}

function CandidateSection({ title, result, children }) {
  const screened = result?.status === 'screened'
  const rows = result?.candidates || []

  return (
    <section className="space-y-3 rounded-xl border border-slate-200 p-4">
      <h4 className="font-bold">{title}</h4>

      {!screened ? (
        <p className="text-sm text-slate-500">
          Chưa đủ dữ liệu phù hợp để phân tích.
        </p>
      ) : rows.length === 0 ? (
        <p className="text-sm text-slate-500">
          Chưa phát hiện ứng viên đạt ngưỡng sàng lọc
          trong dữ liệu hiện có.
        </p>
      ) : children}
    </section>
  )
}

export default function SeoIntelligencePanel({ report }) {
  const [filter, setFilter] = useState('all')
  const [search, setSearch] = useState('')
  const [intent, setIntent] = useState('all')

  const summary = report?.summary
  const keywords = report?.keywords || []
  const coverage = report?.coverage || {}
  const cannibalization = report?.cannibalization
  const decay = report?.content_decay

  const visible = keywords.filter(row =>
    String(row.query || '').toLowerCase().includes(
      search.trim().toLowerCase()
    ) &&
    (intent === 'all' || row.intent?.type === intent) &&
    (
      filter === 'all' ||
      (
        row.signals?.includes(filter) &&
        (
          filter === 'insufficient_sample' ||
          row.confidence !== 'insufficient'
        )
      )
    )
  )

  return (
    <section className="space-y-4 rounded-xl border border-slate-200 p-4">
      <div>
        <h3 className="text-lg font-bold text-slate-900">
          SEO Intelligence
        </h3>
        <p className="mt-1 text-sm text-slate-500">
          Phân tích từ khóa, cơ hội tăng trưởng và chất lượng
          hiệu suất tìm kiếm tự nhiên.
        </p>
      </div>

      {!report?.available || !summary ? (
        <p className="rounded-lg bg-slate-50 p-4 text-sm text-slate-600">
          {report?.status === 'analysis_error'
            ? 'Bộ phân tích gặp lỗi. Các thống kê Google khác vẫn được giữ nguyên.'
            : 'Đang chờ dữ liệu Google Search Console hoàn tất xử lý.'}
        </p>
      ) : (
        <>
          {report.stale && (
            <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
              Dữ liệu phân tích đã quá hạn đồng bộ.
              Không nên sử dụng để kết luận xu hướng mới nhất.
            </p>
          )}

          <p className="text-xs text-slate-500">
            Kỳ phân tích: {report.start_date || '—'}
            {' – '}{report.end_date || '—'}
            {' · Dữ liệu Google đã hoàn tất xử lý'}
          </p>

          <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <Metric label="Từ khóa ghi nhận" value={summary.keywords} />
            <Metric label="Quick Wins" value={summary.quick_wins} detail="Vị trí 4–15, đủ ngưỡng mẫu" />
            <Metric label="Cơ hội cải thiện vị trí" value={summary.ranking_opportunities} />
            <Metric label="Cơ hội tăng CTR" value={summary.ctr_opportunities} />
            <Metric label="Từ khóa chưa đủ mẫu" value={summary.insufficient_sample} />
            <Metric
              label="Cạnh tranh từ khóa nội bộ"
              value={cannibalization?.status === 'screened'
                ? summary.cannibalization_candidates : null}
            />
            <Metric
              label="Nội dung suy giảm"
              value={decay?.status === 'screened'
                ? summary.decay_candidates : null}
            />
            <Metric label="Dòng từ khóa + URL" value={coverage.query_page_rows} />
          </div>

          {summary.keywords > 0 &&
            summary.insufficient_sample === summary.keywords && (
              <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
                Tất cả từ khóa hiện có đều chưa đủ ngưỡng mẫu.
                Chưa nên thay đổi nội dung chỉ dựa trên các tín hiệu này.
              </p>
            )}

          <section className="space-y-3 rounded-xl border border-slate-200 p-4">
            <h4 className="font-bold">Mục đích tìm kiếm</h4>

            <div className="grid grid-cols-2 gap-2 lg:grid-cols-5">
              {Object.entries(intents).map(([key, label]) => (
                <Metric
                  key={key}
                  label={label}
                  value={report.intent_distribution?.[key]}
                />
              ))}
            </div>

            <p className="text-xs text-slate-500">
              Phân loại theo quy tắc từ khóa, chưa xác minh
              mục đích tìm kiếm bằng kết quả SERP.
            </p>
          </section>

          <section className="space-y-3 rounded-xl border border-slate-200 p-4">
            <h4 className="font-bold">Phân tích từ khóa chi tiết</h4>

            <div className="flex flex-wrap gap-2">
              <input
                aria-label="Tìm từ khóa SEO"
                value={search}
                onChange={e => setSearch(e.target.value)}
                placeholder="Tìm từ khóa..."
                className="min-w-32 flex-1 rounded-lg border border-slate-200 px-3 py-2 text-sm"
              />

              <select
                aria-label="Lọc cơ hội SEO"
                value={filter}
                onChange={e => setFilter(e.target.value)}
                className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
              >
                <option value="all">Tất cả tín hiệu</option>
                {Object.entries(signals).map(([key, label]) => (
                  <option key={key} value={key}>{label}</option>
                ))}
              </select>

              <select
                aria-label="Lọc mục đích tìm kiếm"
                value={intent}
                onChange={e => setIntent(e.target.value)}
                className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
              >
                <option value="all">Tất cả mục đích</option>
                {Object.entries(intents).map(([key, label]) => (
                  <option key={key} value={key}>{label}</option>
                ))}
              </select>
            </div>

            <DataTable headers={[
              'Từ khóa', 'Hiển thị', 'Click', 'CTR',
              'Vị trí', 'Mục đích', 'Tín hiệu', 'Mức dữ liệu',
            ]}>
              {visible.map(row => (
                <tr key={row.query} className="border-b border-slate-100">
                  <td className="min-w-40 break-words p-3 font-medium">{row.query}</td>
                  <td className="p-3">{num(row.impressions)}</td>
                  <td className="p-3">{num(row.clicks)}</td>
                  <td className="p-3">{pct(row.ctr)}</td>
                  <td className="p-3">{decimal(row.position)}</td>
                  <td className="min-w-32 p-3">
                    {intents[row.intent?.type] || 'Chưa xác định'}
                    {row.intent?.ambiguous && (
                      <p className="text-xs text-slate-500">Nhiều mục đích</p>
                    )}
                  </td>
                  <td className="min-w-40 p-3">
                    {(row.signals || []).map(signal => (
                      <p key={signal} className="text-xs text-slate-600">
                        {signals[signal] || signal}
                      </p>
                    ))}
                  </td>
                  <td className="min-w-32 p-3">
                    {confidence[row.confidence] || '—'}
                  </td>
                </tr>
              ))}
            </DataTable>

            {!visible.length && (
              <p className="text-sm text-slate-500">
                Không có từ khóa phù hợp bộ lọc.
              </p>
            )}

            <p className="text-xs text-slate-500">
              Hiển thị {visible.length}/{keywords.length} từ khóa.
              Các tín hiệu chỉ dùng để sàng lọc, không dự báo thứ hạng.
            </p>
          </section>

          <CandidateSection
            title="Keyword Cannibalization – Cạnh tranh từ khóa nội bộ"
            result={cannibalization}
          >
            {(cannibalization?.candidates || []).map(row => (
              <div key={row.query} className="space-y-2 rounded-lg bg-slate-50 p-3">
                <p className="font-bold">{row.query}</p>
                <p className="text-xs text-slate-500">
                  Tổng hiển thị trong các dòng được xét: {num(row.impressions)}
                  {' · Tỷ trọng URL thứ hai: '}{pct(row.secondary_share)}
                </p>

                <DataTable headers={['URL', 'Hiển thị', 'Click', 'Vị trí']}>
                  {(row.pages || []).map(page => (
                    <tr key={page.page} className="border-b border-slate-100">
                      <td className="min-w-40 break-all p-3">{page.page}</td>
                      <td className="p-3">{num(page.impressions)}</td>
                      <td className="p-3">{num(page.clicks)}</td>
                      <td className="p-3">{decimal(page.position)}</td>
                    </tr>
                  ))}
                </DataTable>

                <p className="text-xs text-amber-700">
                  Cần kiểm tra thủ công. Nhiều URL cùng xuất hiện
                  không đồng nghĩa với cạnh tranh gây hại.
                </p>
              </div>
            ))}
          </CandidateSection>

          <CandidateSection
            title="Content Decay – Suy giảm hiệu suất nội dung"
            result={decay}
          >
            <DataTable headers={[
              'URL', 'Hiển thị kỳ trước', 'Hiển thị hiện tại',
              'Thay đổi hiển thị', 'Thay đổi click',
            ]}>
              {(decay?.candidates || []).map(row => (
                <tr key={row.page} className="border-b border-slate-100">
                  <td className="min-w-40 break-all p-3">{row.page}</td>
                  <td className="p-3">{num(row.previous?.impressions)}</td>
                  <td className="p-3">{num(row.current?.impressions)}</td>
                  <td className="p-3">{pct(row.impression_change)}</td>
                  <td className="p-3">{pct(row.click_change)}</td>
                </tr>
              ))}
            </DataTable>

            <p className="text-xs text-slate-500">
              Suy giảm hiệu suất chưa chứng minh nội dung đã lỗi thời.
              Cần xem xét nhu cầu tìm kiếm và các yếu tố khác.
            </p>
          </CandidateSection>

          <section className="space-y-2 rounded-xl bg-slate-50 p-4">
            <h4 className="font-bold">Độ bao phủ dữ liệu</h4>

            <div className="grid grid-cols-2 gap-2 text-sm">
              <p>Từ khóa: {num(coverage.query_rows)}</p>
              <p>Từ khóa + URL: {num(coverage.query_page_rows)}</p>
              <p>URL kỳ hiện tại: {num(coverage.current_page_rows)}</p>
              <p>URL kỳ trước: {num(coverage.previous_page_rows)}</p>
            </div>

            {(coverage.query_limit_reached ||
              coverage.advanced_limit_reached) && (
                <p className="text-sm text-amber-700">
                  Đã chạm giới hạn số dòng thu thập.
                </p>
              )}

            <p className="text-xs text-slate-500">
              Google có thể ẩn truy vấn ít lượt tìm kiếm hoặc
              truy vấn ẩn danh. Dữ liệu không bảo đảm đầy đủ.
              Lượt click Google không được tính mặc định là khách hàng.
            </p>
          </section>
        </>
      )}
    </section>
  )
}
