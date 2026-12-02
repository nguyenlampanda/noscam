import { Link } from 'react-router-dom'
import PlatformIcon from '../../social/PlatformIcon'

const formatter = new Intl.NumberFormat('vi-VN', {
  maximumFractionDigits: 4,
})

function format(value, monetary = false) {
  if (value == null || !Number.isFinite(Number(value))) {
    return '—'
  }

  return formatter.format(Number(value)) + (monetary ? 'đ' : '')
}

function Metric({ label, value, monetary = false, tone = '' }) {
  return (
    <div className="min-w-0 rounded-xl border border-slate-200 bg-white p-3">
      <div className="text-xs font-medium text-slate-500">
        {label}
      </div>
      <div className={`mt-1 break-words text-base font-black tabular-nums ${tone || 'text-slate-900'}`}>
        {format(value, monetary)}
      </div>
    </div>
  )
}

export default function CustomServiceFinancePanel({
  summary,
  loading = false,
  error = '',
}) {
  const total = summary?.total

  const counts = [
    ['Tổng đơn', 'total_orders'],
    ['Chờ xử lý', 'pending_orders'],
    ['Đang xử lý', 'processing_orders'],
    ['Hoàn thành', 'completed_orders'],
    ['Đã hủy', 'cancelled_orders'],
  ]

  const metrics = [
    ['Tổng tiền thanh toán', 'gross_payments', 'text-blue-700'],
    ['Tiền hoàn khách', 'refunded_amount', 'text-red-600'],
    ['Tiền sau hoàn', 'net_payments', 'text-slate-900'],
    ['Doanh thu đơn hoàn thành', 'completed_revenue', 'text-blue-700'],
    ['Giá vốn đơn hoàn thành', 'completed_recorded_cost', 'text-orange-700'],
    ['Lợi nhuận gộp ước tính', 'completed_estimated_profit', 'text-emerald-700'],
    ['Tiền đơn chưa hoàn thành', 'outstanding_payments', 'text-blue-700'],
    ['Giá vốn cần chuẩn bị', 'outstanding_estimated_cost', 'text-orange-700'],
    ['Lợi nhuận dự kiến đơn chờ', 'outstanding_estimated_profit', 'text-emerald-700'],
  ]

  return (
    <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-3 sm:p-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-base font-black text-slate-900">
            Tài chính dịch vụ khác
          </h2>
          <p className="mt-1 text-xs text-slate-500">
            SMS và Lên báo
          </p>
        </div>

        <Link
          to="/admin/social/custom-services"
          className="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-bold text-blue-700 hover:bg-blue-100"
        >
          Quản lý dịch vụ
        </Link>
      </div>

      {loading ? (
        <p className="text-sm text-slate-500">
          Đang cập nhật số liệu...
        </p>
      ) : error || !total ? (
        <p className="text-sm text-slate-500">
          Chưa tải được thống kê dịch vụ khác.
        </p>
      ) : (
        <>
          <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
            {counts.map(([label, key]) => (
              <Metric
                key={key}
                label={label}
                value={total[key]}
              />
            ))}
          </div>

          <div className="grid grid-cols-2 gap-2 lg:grid-cols-3">
            {metrics.map(([label, key, tone]) => (
              <Metric
                key={key}
                label={label}
                value={total[key]}
                monetary
                tone={
                  key.includes('profit') && Number(total[key]) < 0
                    ? 'text-red-600'
                    : tone
                }
              />
            ))}
          </div>

          <div className="grid gap-3 md:grid-cols-2">
            {[
              ['sms', 'SMS'],
              ['news', 'Lên báo'],
            ].map(([platform, label]) => {
              const item = summary.platforms?.[platform]

              return (
                <div
                  key={platform}
                  className="rounded-xl border border-slate-200 p-4"
                >
                  <div className="mb-3 flex items-center gap-2">
                    <PlatformIcon
                      platform={platform}
                      className="h-8 w-8"
                    />
                    <div className="font-black text-slate-900">
                      {label}
                    </div>
                  </div>

                  <div className="space-y-2 text-sm">
                    {[
                      ['Tổng đơn', 'total_orders', false],
                      ['Chờ xử lý', 'pending_orders', false],
                      ['Đang xử lý', 'processing_orders', false],
                      ['Hoàn thành', 'completed_orders', false],
                      ['Đã hủy', 'cancelled_orders', false],
                      ['Tiền thanh toán', 'gross_payments', true],
                      ['Tiền hoàn khách', 'refunded_amount', true],
                      ['Doanh thu hoàn thành', 'completed_revenue', true],
                      ['Giá vốn hoàn thành', 'completed_recorded_cost', true],
                      ['Lợi nhuận ước tính', 'completed_estimated_profit', true],
                      ['Giá vốn cần chuẩn bị', 'outstanding_estimated_cost', true],
                    ].map(([name, key, monetary]) => (
                      <div
                        key={key}
                        className="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 last:border-0"
                      >
                        <span className="text-xs text-slate-500">
                          {name}
                        </span>
                        <span className="text-right font-bold tabular-nums text-slate-900">
                          {format(item?.[key], monetary)}
                        </span>
                      </div>
                    ))}
                  </div>
                </div>
              )
            })}
          </div>

          <div className="rounded-lg bg-slate-50 p-3 text-xs leading-6 text-slate-500">
            Thống kê theo ngày tạo đơn.
            Giá vốn lấy theo cấu hình tại thời điểm đặt hàng,
            chưa phải chi phí thực trả đã xác minh.
            Không cộng các khoản này lần nữa vào dòng tiền ví
            hoặc số tiền thiếu hụt nhà cung cấp API.
          </div>
        </>
      )}
    </section>
  )
}
