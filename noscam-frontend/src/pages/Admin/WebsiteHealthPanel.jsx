import { useEffect, useState } from 'react'
import adminService from '../../services/adminService'

const number = value =>
  value == null
    ? 'Chưa có dữ liệu'
    : Number(value).toLocaleString('vi-VN')

const bytes = value =>
  value == null
    ? 'Chưa có dữ liệu'
    : `${(value / 1048576).toFixed(1)} MB`

const percent = value =>
  value == null ? 'Chưa có dữ liệu' : `${value}%`

function Item({ label, value, note }) {
  return (
    <div className="rounded-xl border border-slate-200 p-4">
      <div className="text-xs font-semibold text-slate-500">
        {label}
      </div>

      <div className="mt-2 break-words text-xl font-bold text-slate-900">
        {value}
      </div>

      {note && (
        <div className="mt-2 text-xs text-slate-500">
          {note}
        </div>
      )}
    </div>
  )
}

function Usage({ label, value, note }) {
  return (
    <div className="rounded-xl border border-slate-200 p-4">
      <div className="flex justify-between gap-2 text-sm">
        <strong>{label}</strong>
        <strong>{percent(value)}</strong>
      </div>

      <div className="mt-3 h-2 rounded-full bg-slate-100">
        {value != null && (
          <div
            className={`h-full rounded-full ${
              value >= 85 ? 'bg-red-500'
              : value >= 75 ? 'bg-amber-500'
              : 'bg-emerald-500'
            }`}
            style={{
              width: `${Math.min(100, Math.max(0, value))}%`,
            }}
          />
        )}
      </div>

      <p className="mt-3 text-xs text-slate-500">{note}</p>
    </div>
  )
}

export default function WebsiteHealthPanel({ compact = false }) {
  const [data, setData] = useState(null)
  const [error, setError] = useState(false)

  useEffect(() => {
    let active = true
    let running = false

    async function load() {
      if (running || document.hidden) return
      running = true

      try {
        const result = await adminService.websiteHealth()

        if (active) {
          setData(result.data)
          setError(false)
        }
      } catch {
        if (active) setError(true)
      } finally {
        running = false
      }
    }

    load()

    const timer = window.setInterval(load, 60000)

    document.addEventListener('visibilitychange', load)

    return () => {
      active = false
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', load)
    }
  }, [])

  const server = data?.server
  const queue = data?.queue
  const business = data?.business

  return (
    <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">

      <div>
        <h2 className="text-xl font-bold">
          Sức khỏe hệ thống
        </h2>

        <p className="mt-1 text-xs text-slate-500">
          {data?.checked_at
            ? `Kiểm tra: ${new Date(data.checked_at).toLocaleString('vi-VN')}`
            : 'Đang tải dữ liệu'}
        </p>

        {server?.environment && (
          <p className="mt-2 text-xs font-bold text-blue-600">
            Môi trường: {server.environment}
          </p>
        )}
      </div>

      {error && (
        <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700">
          Không thể cập nhật. Dữ liệu cũ có thể đã lỗi thời.
        </p>
      )}

      <div className="grid gap-3 sm:grid-cols-2">
        <Usage
          label="RAM"
          value={server?.memory_used_percent}
          note={`Khả dụng: ${bytes(server?.memory_available_bytes)} / ${bytes(server?.memory_total_bytes)}`}
        />

        <Usage
          label="Ổ cứng"
          value={server?.disk_used_percent}
          note={`Còn trống: ${bytes(server?.disk_free_bytes)}`}
        />
      </div>

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Item
          label="CPU Load 1 phút"
          value={number(server?.load_average?.[0])}
          note={`CPU logic: ${number(server?.cpu_count)}`}
        />

        <Item
          label="Uptime"
          value={server?.uptime_seconds == null
            ? 'Chưa có dữ liệu'
            : `${(server.uptime_seconds / 86400).toFixed(1)} ngày`}
        />

        <Item
          label="Database"
          value={data?.database?.status === 'reachable'
            ? 'Kết nối được'
            : 'Chưa xác định'}
          note={data?.database?.latency_ms == null
            ? null
            : `${data.database.latency_ms} ms`}
        />

        <Item
          label="Queue đang chờ"
          value={number(queue?.pending)}
        />

        <Item
          label="Queue đã được nhận"
          value={number(queue?.reserved)}
        />

        <Item
          label="Queue lỗi trong 24h"
          value={number(queue?.failed_24h)}
        />

        <Item
          label="Tổng Queue lỗi lưu trong DB"
          value={number(queue?.failed_total)}
        />
      </div>

      {!compact && (
      <>
      <h3 className="font-bold">Hoạt động kinh doanh hôm nay</h3>

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {[
          ['Khách đăng ký', business?.registrations_today],
          ['Đơn Social', business?.social_orders_today],
          ['Đơn Digital', business?.digital_orders_today],
          ['Đơn SMS / News', business?.custom_orders_today],
          ['Yêu cầu nạp tiền', business?.topup_requests_today],
        ].map(([label, value]) => (
          <Item key={label} label={label} value={number(value)} />
        ))}
      </div>

      <p className="text-xs text-slate-500">
        Số đơn được tạo, không phải số đơn hoàn thành.
        Yêu cầu nạp tiền không đồng nghĩa đã thanh toán.
      </p>

      <h3 className="font-bold">Ví nhà cung cấp</h3>

      <div className="divide-y rounded-xl border">
        {data?.providers == null ? (
          <p className="p-4 text-sm text-slate-500">
            Chưa có dữ liệu.
          </p>
        ) : data.providers.map(provider => (
          <div
            key={provider.id}
            className="flex flex-wrap justify-between gap-3 p-4"
          >
            <div>
              <strong>{provider.name}</strong>

              <p className="text-xs text-slate-500">
                Đồng bộ: {provider.wallet_checked_at || 'Chưa có'}
              </p>

              <p className="text-xs text-slate-500">
                Nhóm ví: {provider.wallet_group || 'Chưa xác định'}
              </p>
            </div>

            <strong>
              {provider.wallet_balance_vnd == null
                ? 'Chưa có dữ liệu'
                : `${number(provider.wallet_balance_vnd)} đ`}
            </strong>
          </div>
        ))}
      </div>

      </>
      )}

      <h3 className="font-bold">Cảnh báo hệ thống</h3>

      {!data ? (
        <p className="text-sm text-slate-500">
          Chưa kiểm tra.
        </p>
      ) : data.warnings.length ? (
        data.warnings.map(warning => (
          <div
            key={warning}
            className="rounded-xl bg-amber-50 p-3 text-sm text-amber-800"
          >
            {warning}
          </div>
        ))
      ) : (
        <div className="rounded-xl bg-slate-50 p-3 text-sm text-slate-600">
          Chưa phát hiện cảnh báo theo các chỉ số đang kiểm tra.
        </div>
      )}

      <p className="text-xs text-slate-400">
        Trạng thái tiến trình Nginx, PHP-FPM, Cron, Queue worker
        và Reverb sẽ được bổ sung bằng bộ thu thập trên VPS.
      </p>
    </section>
  )
}
