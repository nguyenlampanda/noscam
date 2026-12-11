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

function SeoCtaPanel({ data }) {
  if (!data?.available) {
    return (
      <div className="rounded-xl border border-slate-200 p-4">
        <h4 className="font-semibold text-slate-900">
          Lượt bấm CTA bài SEO
        </h4>
        <p className="mt-2 text-sm text-slate-500">
          Dữ liệu CTA chưa sẵn sàng.
        </p>
      </div>
    )
  }

  const totals = data.totals ?? {}
  const google = data.google_totals ?? {}

  const types = [
    ['service', 'Xem giá / đặt dịch vụ'],
    ['zalo', 'Liên hệ Zalo'],
    ['phone', 'Gọi Hotline'],
  ]

  const positions = [
    ['top', 'Đầu bài'],
    ['pricing', 'Bảng giá'],
    ['bottom', 'Cuối bài'],
  ]

  function positionClicks(position, cta) {
    return data.positions?.find(
      row => row.position === position && row.cta === cta
    )?.clicks ?? 0
  }

  return (
    <div className="space-y-4 rounded-xl border border-slate-200 p-4">
      <div>
        <h4 className="font-semibold text-slate-900">
          Lượt bấm CTA bài SEO
        </h4>

        <p className="mt-1 text-xs leading-relaxed text-slate-500">
          Dữ liệu ghi nhận trong tối đa {data.effective_days} ngày
          gần nhất, kể từ khi hệ thống bắt đầu thu thập.
          Không bao gồm traffic nội bộ được nhận diện.
        </p>

        {data.requested_days > data.effective_days && (
          <p className="mt-2 text-xs text-amber-700">
            Dữ liệu CTA chỉ lưu 30 ngày, không đủ toàn bộ kỳ
            {` ${data.requested_days} ngày`} đang chọn.
          </p>
        )}
      </div>

      <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <Metric
          label="Tổng lượt bấm CTA"
          value={number(data.total_clicks)}
        />
        <Metric
          label="Lượt bấm từ Google tự nhiên"
          value={number(data.google_organic_clicks)}
        />
        <Metric
          label="Phiên có bấm CTA"
          value={number(data.clicked_sessions)}
        />
        <Metric
          label="Phiên Google có bấm CTA"
          value={number(data.google_clicked_sessions)}
        />
      </div>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        {types.map(([key, label]) => (
          <div
            key={key}
            className="rounded-lg border border-slate-200 p-3"
          >
            <p className="text-xs text-slate-500">{label}</p>
            <p className="mt-1 text-xl font-semibold">
              {number(totals[key])}
            </p>
            <p className="mt-1 text-xs text-slate-500">
              Google tự nhiên: {number(google[key])}
            </p>
          </div>
        ))}
      </div>

      <div className="overflow-x-auto rounded-lg border border-slate-200">
        <table className="w-full min-w-[460px] text-left text-sm">
          <thead className="bg-slate-50 text-xs text-slate-600">
            <tr>
              <th className="p-3">Vị trí CTA</th>
              <th className="p-3 text-right">Dịch vụ</th>
              <th className="p-3 text-right">Zalo</th>
              <th className="p-3 text-right">Hotline</th>
            </tr>
          </thead>
          <tbody>
            {positions.map(([key, label]) => (
              <tr key={key} className="border-t border-slate-100">
                <td className="p-3">{label}</td>
                {types.map(([cta]) => (
                  <td key={cta} className="p-3 text-right">
                    {number(positionClicks(key, cta))}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <h5 className="text-sm font-semibold text-slate-800">
        Hiệu quả CTA theo bài viết
      </h5>

      <div className="overflow-x-auto rounded-lg border border-slate-200">
        <table className="w-full min-w-[680px] text-left text-sm">
          <thead className="bg-slate-50 text-xs text-slate-600">
            <tr>
              <th className="p-3">Trang SEO</th>
              <th className="p-3 text-right">Tổng</th>
              <th className="p-3 text-right">Dịch vụ</th>
              <th className="p-3 text-right">Zalo</th>
              <th className="p-3 text-right">Hotline</th>
              <th className="p-3 text-right">Google</th>
            </tr>
          </thead>
          <tbody>
            {(data.pages ?? []).map(row => (
              <tr
                key={row.page}
                className="border-t border-slate-100"
              >
                <td className="p-3 break-all">{row.page}</td>
                <td className="p-3 text-right">{number(row.clicks)}</td>
                <td className="p-3 text-right">{number(row.service)}</td>
                <td className="p-3 text-right">{number(row.zalo)}</td>
                <td className="p-3 text-right">{number(row.phone)}</td>
                <td className="p-3 text-right">
                  {number(row.google_organic)}
                </td>
              </tr>
            ))}

            {!data.pages?.length && (
              <tr>
                <td
                  colSpan={6}
                  className="p-4 text-center text-slate-500"
                >
                  Chưa ghi nhận lượt bấm CTA.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      <p className="text-xs leading-relaxed text-slate-500">
        Lượt bấm không đồng nghĩa với cuộc gọi thành công,
        tin nhắn Zalo, khách đăng ký, đơn hàng hoặc doanh thu.
        Nguồn truy cập được nhận diện từ phiên trình duyệt.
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

      <SeoCtaPanel data={data.cta} />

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
