import {
  formatMetric,
  journeyAlerts,
} from './seoJourneyMetrics.mjs'

const sourceNames = {
  google_organic: 'Google tự nhiên',
  paid_search: 'Tìm kiếm trả phí',
  paid_social: 'Quảng cáo mạng xã hội',
  google: 'Google (nguồn cũ)',
  direct: 'Trực tiếp',
  instagram: 'Instagram',
  facebook: 'Facebook',
  tiktok: 'TikTok',
  youtube: 'YouTube',
  bing: 'Bing',
  other: 'Nguồn khác',
}

const ctaNames = {
  service: 'Xem dịch vụ',
  zalo: 'Zalo',
  phone: 'Điện thoại',
}

const positionNames = {
  top: 'Đầu bài',
  pricing: 'Bảng giá',
  bottom: 'Cuối bài',
}

function Metric({ label, value, suffix, note }) {
  return (
    <div className="min-w-0 rounded-xl border border-slate-200 bg-white p-4">
      <div className="text-sm text-slate-500">
        {label}
      </div>

      <div className="mt-2 break-words text-2xl font-semibold tabular-nums text-slate-900">
        {formatMetric(value, suffix)}
      </div>

      {note && (
        <div className="mt-2 text-xs leading-relaxed text-slate-500">
          {note}
        </div>
      )}
    </div>
  )
}

function AlertPanel({ alerts }) {
  return (
    <section
      className="rounded-xl border border-slate-200 bg-white p-4"
      aria-label="Cảnh báo chất lượng dữ liệu SEO"
    >
      <h3 className="font-semibold text-slate-900">
        Cảnh báo và chất lượng dữ liệu
      </h3>

      <p className="mt-1 text-xs text-slate-500">
        Tự đánh giá theo báo cáo hiện tại, không gửi thông báo bên ngoài.
      </p>

      {alerts.length === 0 ? (
        <p className="mt-3 text-sm text-slate-600">
          Không phát hiện vấn đề theo các điều kiện kiểm tra hiện có.
        </p>
      ) : (
        <div className="mt-3 space-y-2">
          {alerts.map(alert => (
            <div
              key={alert.id}
              className={
                alert.level === 'warning'
                  ? 'rounded-lg border border-amber-200 bg-amber-50 p-3'
                  : 'rounded-lg border border-slate-200 bg-slate-50 p-3'
              }
            >
              <div className="text-sm font-medium text-slate-900">
                {alert.title}
              </div>

              <p className="mt-1 text-xs leading-relaxed text-slate-600">
                {alert.detail}
              </p>
            </div>
          ))}
        </div>
      )}
    </section>
  )
}

function Breakdown({ title, rows, label }) {
  const items = Array.isArray(rows) ? rows : []

  return (
    <section className="min-w-0 rounded-xl border border-slate-200 bg-white p-4">
      <h3 className="font-semibold text-slate-900">
        {title}
      </h3>

      {items.length === 0 ? (
        <p className="mt-3 text-sm text-slate-500">
          Chưa có lượt nhấn được ghi nhận.
        </p>
      ) : (
        <div className="mt-3 overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b text-left text-slate-500">
                <th scope="col" className="p-2">
                  Hạng mục
                </th>

                <th scope="col" className="p-2 text-right">
                  Lượt nhấn
                </th>

                <th scope="col" className="p-2 text-right">
                  Phiên
                </th>
              </tr>
            </thead>

            <tbody>
              {items.map((row, index) => (
                <tr
                  key={`${label(row)}-${index}`}
                  className="border-b border-slate-100"
                >
                  <td className="break-all p-2">
                    {label(row)}
                  </td>

                  <td className="p-2 text-right tabular-nums">
                    {formatMetric(row.clicks)}
                  </td>

                  <td className="p-2 text-right tabular-nums">
                    {formatMetric(row.sessions)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  )
}

export default function SeoJourneyPanel({
  attribution,
  performance,
}) {
  const journey = attribution?.available === true
    ? attribution?.data?.journey
    : null

  const alerts = journeyAlerts(journey, performance)

  if (journey?.available !== true) {
    return <AlertPanel alerts={alerts} />
  }

  const all = journey.all_sources || {}
  const google = journey.google_organic || {}
  const coverage = journey.coverage || {}

  return (
    <section
      className="space-y-4"
      aria-label="Hành trình khách hàng SEO"
    >
      <div>
        <h2 className="text-lg font-semibold text-slate-900">
          Hành trình khách hàng SEO
        </h2>

        <p className="mt-1 text-sm text-slate-500">
          Phân tích CTA và đăng ký được liên kết trong cùng phiên.
        </p>
      </div>

      <AlertPanel alerts={alerts} />

      <section className="space-y-3">
        <h3 className="font-semibold text-slate-800">
          CTA bài viết SEO — tất cả nguồn
        </h3>

        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <Metric
            label="Tổng lượt nhấn CTA"
            value={all.cta_clicks}
          />

          <Metric
            label="Phiên nhấn CTA"
            value={all.cta_sessions}
            note="Không tính trùng phiên trong kỳ."
          />

          <Metric
            label="Đăng ký sau CTA"
            value={all.linked_registrations}
            note="CTA phải xảy ra trước đăng ký."
          />

          <Metric
            label="Tỷ lệ đăng ký sau CTA"
            value={all.registration_conversion_pct}
            suffix="%"
            note="Trong các phiên CTA được quan sát."
          />
        </div>
      </section>

      <section className="space-y-3">
        <h3 className="font-semibold text-slate-800">
          Google Organic
        </h3>

        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <Metric
            label="Lượt nhấn CTA"
            value={google.cta_clicks}
          />

          <Metric
            label="Phiên nhấn CTA"
            value={google.cta_sessions}
          />

          <Metric
            label="Đăng ký có nguồn Google"
            value={google.attributed_registrations}
            note="Bao gồm đăng ký không nhấn CTA."
          />

          <Metric
            label="Đăng ký liên kết CTA"
            value={google.linked_registrations}
          />

          <Metric
            label="Tỷ lệ đăng ký sau CTA"
            value={google.registration_conversion_pct}
            suffix="%"
          />
        </div>
      </section>

      <section className="space-y-3">
        <h3 className="font-semibold text-slate-800">
          Độ bao phủ nguồn khách hàng
        </h3>

        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <Metric
            label="Tài khoản khách hàng mới"
            value={coverage.customer_accounts_created}
            note="Không bao gồm tài khoản admin."
          />

          <Metric
            label="Đăng ký có attribution"
            value={coverage.attributed_registrations}
          />

          <Metric
            label="Độ bao phủ attribution"
            value={coverage.attribution_coverage_pct}
            suffix="%"
          />
        </div>
      </section>

      <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <Breakdown
          title="CTA theo nguồn truy cập"
          rows={journey.sources}
          label={row => sourceNames[row.source] || row.source}
        />

        <Breakdown
          title="CTA theo vị trí nút"
          rows={journey.positions}
          label={row =>
            `${ctaNames[row.cta] || row.cta} · ${positionNames[row.position] || row.position}`
          }
        />
      </div>

      <Breakdown
        title="CTA theo bài viết SEO — tối đa 50 trang"
        rows={journey.pages}
        label={row => row.page}
      />

      <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs leading-relaxed text-slate-600">
        <p>
          Traffic nội bộ được nhận diện tại thời điểm thu thập
          không được tính vào CTA và attribution.
          Dữ liệu Cloudflare thô không được cộng vào khách hàng.
        </p>

        <p className="mt-2">
          Một phiên có thể xuất hiện ở nhiều bài viết hoặc vị trí CTA.
          Không cộng số phiên của từng dòng thành tổng phiên.
        </p>

        <p className="mt-2">
          Chỉ số tài khoản mới dùng để đo độ bao phủ nguồn,
          không phải số khách truy cập đã lọc IP.
          Không thể loại trừ hồi tố toàn bộ hoạt động nội bộ
          chưa được nhận diện trước đó.
        </p>

        <p className="mt-2">
          Liên kết cùng phiên không chứng minh CTA gây ra đăng ký.
          Báo cáo doanh số bên dưới sử dụng nhóm khách hàng
          có attribution khi đăng ký, không phải doanh thu riêng của CTA.
          Không theo dõi chéo thiết bị.
        </p>
      </div>
    </section>
  )
}
