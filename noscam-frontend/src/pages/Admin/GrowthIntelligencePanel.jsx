import { useEffect, useState } from 'react'
import { adminService } from '../../services/adminService'

const periods = [
  ['today', 'Hôm nay'],
  ['yesterday', 'Hôm qua'],
  ['7', '7 ngày'],
  ['30', '30 ngày'],
  ['90', '90 ngày'],
]

const sourceLabels = {
  google_organic: 'Google tự nhiên',
  paid_search: 'Quảng cáo tìm kiếm',
  google: 'Google (nguồn cũ)',
  paid_social: 'Quảng cáo mạng xã hội',
  instagram: 'Instagram',
  facebook: 'Facebook',
  tiktok: 'TikTok',
  youtube: 'YouTube',
  zalo: 'Zalo',
  bing: 'Bing',
  direct: 'Trực tiếp',
  other: 'Nguồn khác',
  unattributed: 'Chưa xác định',
}

const number = value =>
  value == null || !Number.isFinite(Number(value))
    ? '—'
    : Number(value).toLocaleString('vi-VN')

const money = value =>
  value == null ? '—' : `${number(value)} đ`

const percent = value =>
  value == null ? '—' : `${number(value)}%`

const dateTime = value =>
  value
    ? new Date(value).toLocaleString('vi-VN', {
        timeZone: 'Asia/Ho_Chi_Minh',
      })
    : '—'

const panel =
  'rounded-2xl border border-slate-200 bg-white p-4 sm:p-5'

function Metric({ label, value, note }) {
  return (
    <div className="min-w-0 rounded-xl border border-slate-200 p-4">
      <div className="text-sm font-medium text-slate-600">
        {label}
      </div>

      <div className="mt-2 break-words text-2xl font-bold text-slate-900">
        {value}
      </div>

      {note && (
        <div className="mt-2 text-xs text-slate-600">
          {note}
        </div>
      )}
    </div>
  )
}

function Bar({ label, value, total }) {
  const width = total > 0
    ? Math.max(0, Math.min(100, Number(value) * 100 / total))
    : 0

  return (
    <div>
      <div className="mb-1 flex items-center justify-between gap-3 text-sm">
        <span className="break-all text-slate-700">
          {label}
        </span>

        <span className="shrink-0 font-semibold">
          {number(value)}
        </span>
      </div>

      <div className="h-2 overflow-hidden rounded-full bg-slate-100">
        <div
          className="h-full rounded-full bg-blue-600"
          style={{ width: `${width}%` }}
        />
      </div>
    </div>
  )
}

function LandingTable({ rows, registration = false }) {
  return (
    <div className="divide-y divide-slate-100">
      {rows.length === 0 && (
        <p className="py-4 text-sm text-slate-600">
          Chưa có dữ liệu trong khoảng thời gian này.
        </p>
      )}

      {rows.map(row => (
        <div
          key={registration ? row.landing_page : row.page}
          className="flex items-center justify-between gap-4 py-3 text-sm"
        >
          <span className="min-w-0 break-all text-slate-700">
            {registration ? row.landing_page : row.page}
          </span>

          <span className="shrink-0 font-semibold">
            {number(
              registration ? row.registrations : row.sessions
            )}
          </span>
        </div>
      ))}
    </div>
  )
}

export default function GrowthIntelligencePanel() {
  const [period, setPeriod] = useState('7')
  const [report, setReport] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [refresh, setRefresh] = useState(0)

  useEffect(() => {
    let cancelled = false

    setLoading(true)
    setError('')
    setReport(null)

    adminService.growthAnalytics(period)
      .then(response => {
        if (cancelled) return

        const data = [
          response,
          response?.data,
          response?.data?.data,
        ].find(item =>
          item?.cohort &&
          item?.traffic &&
          item?.financial &&
          item?.retention &&
          Array.isArray(item?.sources)
        )

        if (!data || data.period !== period) {
          throw new Error('Invalid growth response')
        }

        setReport(data)
      })
      .catch(() => {
        if (!cancelled) {
          setError('Không thể tải báo cáo tăng trưởng.')
        }
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [period, refresh])

  const traffic = report?.traffic
  const cohort = report?.cohort
  const financial = report?.financial
  const retention = report?.retention
  const sources = report?.sources || []

  return (
    <section className={panel}>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-slate-900">
            Growth Intelligence
          </h2>

          <p className="mt-1 text-sm text-slate-600">
            Nguồn khách hàng, chuyển đổi và doanh số
          </p>
        </div>

        <button
          type="button"
          disabled={loading}
          onClick={() => setRefresh(value => value + 1)}
          className="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold disabled:opacity-50"
        >
          Làm mới
        </button>
      </div>

      <div className="mt-4 flex flex-wrap gap-2">
        {periods.map(([value, label]) => (
          <button
            type="button"
            key={value}
            aria-pressed={period === value}
            onClick={() => setPeriod(value)}
            className={`rounded-lg px-3 py-2 text-sm font-semibold ${
              period === value
                ? 'bg-blue-700 text-white'
                : 'bg-slate-100 text-slate-700'
            }`}
          >
            {label}
          </button>
        ))}
      </div>

      {loading && (
        <p role="status" className="py-6 text-sm text-slate-600">
          Đang tải dữ liệu tăng trưởng...
        </p>
      )}

      {error && (
        <p role="alert" className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">
          {error}
        </p>
      )}

      {report && (
        <div className="mt-5 space-y-6">
          <p className="text-xs text-slate-600">
            {dateTime(report.start_at)} – {dateTime(report.end_at)}
            {' · Giờ Việt Nam (GMT+7)'}
          </p>

          {traffic.partial_history && (
            <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
              Dữ liệu phiên truy cập chỉ được lưu khoảng 30 ngày.
              Các kỳ vượt quá thời hạn lưu trữ không đầy đủ
              lịch sử truy cập và chuyển đổi.
            </p>
          )}

          <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <Metric
              label="Phiên truy cập ghi nhận"
              value={number(traffic.sessions)}
              note="Không phải số người duy nhất"
            />

            <Metric
              label="Phiên tạo đăng ký"
              value={number(traffic.converted_sessions)}
              note="Phiên có liên kết với tài khoản mới"
            />

            <Metric
              label="Tỷ lệ truy cập → đăng ký"
              value={percent(traffic.session_conversion_pct)}
              note="Chỉ tính đăng ký liên kết được với phiên"
            />

            <Metric
              label="Khách đăng ký"
              value={number(cohort.registered)}
            />

            <Metric
              label="Khách mới đã nạp"
              value={number(cohort.depositors)}
              note={percent(cohort.deposit_rate)}
            />

            <Metric
              label="Khách mới mua qua ví"
              value={number(cohort.buyers)}
              note={percent(cohort.buyer_rate)}
            />

            <Metric
              label="Khách có đơn MXH hoàn thành"
              value={number(retention.completed_social_buyers)}
            />

            <Metric
              label="Khách mua nhiều lần"
              value={number(retention.repeat_buyers)}
              note="Từ 2 đơn MXH hoàn thành trong kỳ"
            />

            <Metric
              label="Khách quay lại"
              value={number(retention.returning_buyers)}
              note="Đã có đơn MXH hoàn thành trước kỳ"
            />

            <Metric
              label="Độ phủ nguồn đăng ký"
              value={percent(cohort.coverage_pct)}
              note={`${number(cohort.unattributed)} khách chưa có nguồn`}
            />
          </div>

          <div className="grid gap-4 lg:grid-cols-2">
            <div className={panel}>
              <h3 className="font-bold">
                Nguồn truy cập
              </h3>

              <div className="mt-4 space-y-4">
                {sources
                  .filter(row => row.sessions > 0)
                  .map(row => (
                    <Bar
                      key={row.source}
                      label={sourceLabels[row.source] || row.source}
                      value={row.sessions}
                      total={traffic.sessions}
                    />
                  ))}

                {traffic.sessions === 0 && (
                  <p className="text-sm text-slate-600">
                    Chưa ghi nhận phiên truy cập.
                  </p>
                )}
              </div>
            </div>

            <div className={panel}>
              <h3 className="font-bold">
                Chuyển đổi nhóm khách mới
              </h3>

              <div className="mt-4 space-y-4">
                <Bar
                  label="Đăng ký"
                  value={cohort.registered}
                  total={cohort.registered}
                />

                <Bar
                  label="Đã nạp tiền"
                  value={cohort.depositors}
                  total={cohort.registered}
                />

                <Bar
                  label="Đã mua qua ví"
                  value={cohort.buyers}
                  total={cohort.registered}
                />
              </div>

              <p className="mt-4 text-xs text-slate-600">
                Các chỉ số được tính trên cùng nhóm đăng ký.
                Không giả định mọi khách mua đều phải tự nạp tiền.
              </p>
            </div>
          </div>

          <div>
            <h3 className="mb-3 font-bold">
              Hoạt động tài chính qua ví
            </h3>

            <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
              <Metric
                label="Tiền nạp"
                value={money(financial.deposit_vnd)}
              />

              <Metric
                label="Thanh toán đơn"
                value={money(financial.gross_vnd)}
              />

              <Metric
                label="Hoàn tiền"
                value={money(financial.refund_vnd)}
              />

              <Metric
                label="Doanh số ví sau hoàn"
                value={money(financial.net_vnd)}
              />
            </div>
          </div>

          <div className={panel}>
            <h3 className="font-bold">
              Hiệu quả từng nguồn khách hàng
            </h3>

            <p className="mt-2 text-xs text-slate-600">
              Doanh số trong kỳ được phân theo nguồn đăng ký
              ban đầu của khách hàng, gồm cả khách cũ.
              Tỷ lệ đăng ký chỉ tính các phiên có liên kết
              với tài khoản mới trong kỳ.
            </p>

            <div className="mt-4 overflow-x-auto">
              <table className="w-full min-w-[1250px] text-left text-sm">
                <thead className="bg-slate-50 text-slate-700">
                  <tr>
                    {[
                      'Nguồn',
                      'Phiên',
                      'Phiên tạo đăng ký',
                      'Tỷ lệ đăng ký',
                      'Đăng ký',
                      'Đã nạp',
                      'Đã mua',
                      'Tỷ lệ mua',
                      'Thanh toán',
                      'Hoàn tiền',
                      'Sau hoàn',
                    ].map(label => (
                      <th
                        key={label}
                        scope="col"
                        className="whitespace-nowrap px-3 py-3"
                      >
                        {label}
                      </th>
                    ))}
                  </tr>
                </thead>

                <tbody className="divide-y divide-slate-100">
                  {sources.map(row => (
                    <tr key={row.source}>
                      {[
                        sourceLabels[row.source] || row.source,
                        number(row.sessions),
                        number(row.converted_sessions),
                        percent(row.session_conversion_pct),
                        number(row.registrations),
                        number(row.depositors),
                        number(row.buyers),
                        percent(row.buyer_rate),
                        money(row.gross_vnd),
                        money(row.refund_vnd),
                        money(row.net_vnd),
                      ].map((value, index) => (
                        <td
                          key={index}
                          className="whitespace-nowrap px-3 py-3"
                        >
                          {value}
                        </td>
                      ))}
                    </tr>
                  ))}

                  {sources.length === 0 && (
                    <tr>
                      <td colSpan={11} className="p-4 text-slate-600">
                        Chưa có dữ liệu.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>

          <div className="grid gap-4 lg:grid-cols-2">
            <div className={panel}>
              <h3 className="font-bold">
                Trang đích theo phiên ghi nhận
              </h3>

              <LandingTable
                rows={report.landing_pages || []}
              />
            </div>

            <div className={panel}>
              <h3 className="font-bold">
                Trang đích tạo đăng ký
              </h3>

              <LandingTable
                registration
                rows={report.landing_registrations || []}
              />
            </div>
          </div>

          <div className="rounded-xl bg-slate-50 p-4 text-xs leading-relaxed text-slate-700">
            <h3 className="mb-2 font-bold">
              Phạm vi và chất lượng dữ liệu
            </h3>

            <p>
              Phiên truy cập được xác định theo trang đầu tiên
              còn lưu trong hệ thống, không phải số người thật duy nhất.
            </p>

            <p className="mt-2">
              Traffic nội bộ được loại trừ tại thời điểm thu thập.
              Không cộng dữ liệu Cloudflare thô vào báo cáo này.
            </p>

            <p className="mt-2">
              Tiền nạp không phải doanh thu. Doanh số ví sau hoàn
              không phải lợi nhuận kế toán và chưa bao gồm đầy đủ
              thanh toán trực tiếp dịch vụ số.
            </p>

            <p className="mt-2">
              Khách chưa có nguồn đăng ký được giữ riêng,
              không tự động gán thành nguồn trực tiếp.
            </p>

            <p className="mt-2">
              Dữ liệu truy cập có thể thiếu do thời hạn lưu trữ,
              trình chặn tracking hoặc khách không cung cấp referrer.
              Tỷ lệ chuyển đổi là tỷ lệ quan sát được,
              không đại diện cho toàn bộ khách truy cập.
              Chưa lưu tên chiến dịch UTM riêng biệt.
            </p>
          </div>
        </div>
      )}
    </section>
  )
}
