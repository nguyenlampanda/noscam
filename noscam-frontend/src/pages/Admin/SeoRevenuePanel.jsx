const number = value =>
  new Intl.NumberFormat('vi-VN').format(Number(value ?? 0))

const money = value => `${number(value)} đ`

const percent = value =>
  value == null ? '—' : `${number(value)}%`

function Metric({ label, value }) {
  return (
    <div className="min-w-0 rounded-xl border border-slate-200 bg-white p-4">
      <p className="text-xs font-medium text-slate-500">
        {label}
      </p>
      <p className="mt-2 break-words text-xl font-semibold text-slate-900">
        {value}
      </p>
    </div>
  )
}

export default function SeoRevenuePanel({ attribution }) {
  const data = attribution?.data

  if (!attribution?.available || !data) {
    return (
      <section className="rounded-xl border border-slate-200 bg-white p-4">
        <h3 className="font-semibold text-slate-900">
          Chuyển đổi và doanh số SEO
        </h3>
        <p className="mt-2 text-sm text-slate-500">
          Chưa có dữ liệu attribution hoặc hệ thống thống kê đang gián đoạn.
        </p>
      </section>
    )
  }

  const categories = [
    ['social', 'Dịch vụ mạng xã hội'],
    ['digital', 'Dịch vụ số'],
    ['custom', 'SMS và báo chí'],
  ]

  return (
    <section className="space-y-4 rounded-xl border border-slate-200 bg-white p-4">
      <div>
        <h3 className="font-semibold text-slate-900">
          Chuyển đổi và doanh số SEO
        </h3>
        <p className="mt-1 text-xs leading-relaxed text-slate-500">
          Nhóm khách đăng ký từ nguồn Google trong {data.days} ngày
          gần nhất. Doanh số của nhóm được tính từ lúc đăng ký
          đến hiện tại.
        </p>
      </div>

      <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <Metric
          label="Phiên Google tự nhiên ghi nhận"
          value={number(data.observed_google_sessions)}
        />
        <Metric
          label="Khách đăng ký từ Google tự nhiên"
          value={number(data.registered_customers)}
        />
        <Metric
          label="Khách đã nạp tiền"
          value={number(data.deposited_customers)}
        />
        <Metric
          label="Khách đã thanh toán"
          value={number(data.paying_customers)}
        />
        <Metric
          label="Tỷ lệ khách đăng ký đã nạp"
          value={percent(data.deposit_conversion_pct)}
        />
        <Metric
          label="Tỷ lệ khách đăng ký đã mua"
          value={percent(data.buyer_conversion_pct)}
        />
        <Metric
          label="Tổng tiền nạp ghi nhận"
          value={money(data.deposit_vnd)}
        />
        <Metric
          label="Digital chuyển khoản"
          value={money(data.digital_bank_vnd)}
        />
      </div>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <Metric
          label="Tổng doanh số thanh toán"
          value={money(data.gross_vnd)}
        />
        <Metric
          label="Tổng hoàn tiền qua ví"
          value={money(data.refund_vnd)}
        />
        <Metric
          label="Doanh số sau hoàn tiền"
          value={money(data.net_vnd)}
        />
      </div>

      <div className="overflow-x-auto rounded-lg border border-slate-200">
        <table className="w-full min-w-[560px] text-left text-sm">
          <thead className="bg-slate-50 text-xs text-slate-600">
            <tr>
              <th className="p-3">Dịch vụ</th>
              <th className="p-3 text-right">Doanh số</th>
              <th className="p-3 text-right">Hoàn tiền</th>
              <th className="p-3 text-right">Sau hoàn</th>
            </tr>
          </thead>
          <tbody>
            {categories.map(([key, label]) => {
              const row = data.breakdown?.[key] ?? {}

              return (
                <tr key={key} className="border-t border-slate-100">
                  <td className="p-3">{label}</td>
                  <td className="p-3 text-right whitespace-nowrap">
                    {money(row.gross_vnd)}
                  </td>
                  <td className="p-3 text-right whitespace-nowrap">
                    {money(row.refund_vnd)}
                  </td>
                  <td className="p-3 text-right whitespace-nowrap">
                    {money(row.net_vnd)}
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>

      <div>
        <h4 className="mb-2 text-sm font-semibold text-slate-800">
          Trang đích tạo đăng ký
        </h4>

        {data.landing_pages?.length ? (
          <div className="divide-y divide-slate-100">
            {data.landing_pages.map(row => (
              <div
                key={row.landing_page}
                className="flex items-start justify-between gap-3 py-2 text-sm"
              >
                <span className="min-w-0 break-all text-slate-600">
                  {row.landing_page}
                </span>
                <span className="shrink-0 font-medium">
                  {number(row.registrations)}
                </span>
              </div>
            ))}
          </div>
        ) : (
          <p className="text-sm text-slate-500">
            Chưa ghi nhận khách đăng ký từ Google.
          </p>
        )}
      </div>

      <p className="text-xs leading-relaxed text-slate-500">
        Chỉ tính tài khoản có attribution Google tự nhiên theo
        cơ chế tracking V2 khi đăng ký. Không gán nguồn SEO
        cho dữ liệu Google lịch sử chưa phân biệt quảng cáo.
        Không cộng tiền nạp vào doanh số, không tính đơn SMS
        chưa trừ tiền. Tiền nạp bao gồm các khoản nạp thủ công
        được hệ thống ghi nhận. Doanh số có thể bao gồm số dư
        khuyến mãi đã sử dụng, không phải lợi nhuận hoặc tiền mặt
        thực thu. Không bao gồm khách mua Digital không đăng ký.
        Nguồn Google được nhận diện từ trình duyệt, không phải
        số lượt nhấp do Search Console xác nhận.
      </p>
    </section>
  )
}
