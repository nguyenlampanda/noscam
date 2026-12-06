import WebsiteAuditResults from './WebsiteAuditResults'
import { useEffect, useState } from 'react'
import adminService from '../../services/adminService'

const services = {
  nginx: 'Nginx',
  'php8.4-fpm': 'PHP 8.4 FPM',
  mariadb: 'MariaDB',
  cron: 'Cron',
  'noscam-queue': 'NoScam Queue',
  'noscam-reverb': 'Laravel Reverb',
}

const statuses = {
  403: 'Truy cập bị từ chối',
  404: 'Không tìm thấy trang',
  429: 'Vượt giới hạn request',
  500: 'Lỗi ứng dụng',
  502: 'Bad Gateway',
  503: 'Dịch vụ không khả dụng',
  504: 'Gateway Timeout',
  522: 'Connection Timeout',
  524: 'Cloudflare Timeout',
}

function AuditItem({ label, status }) {
  return (
    <div className="flex items-center justify-between gap-3 border-b py-3 text-sm">
      <span>{label}</span>
      <strong className={
        status === true
          ? 'text-emerald-600'
          : status === false
            ? 'text-amber-600'
            : 'text-slate-400'
      }>
        {status === true
          ? 'PASS'
          : status === false
            ? 'Cần kiểm tra'
            : 'Chưa có dữ liệu'}
      </strong>
    </div>
  )
}

export default function SystemMonitoringPanel() {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true
    let running = false

    async function load() {
      if (running || document.hidden) return

      running = true

      try {
        const result = await adminService.systemMonitoring()

        if (active) {
          setData(result.data)
          setError('')
        }
      } catch {
        if (active) {
          setError('Không thể cập nhật System Monitoring.')
        }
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

  const system = data?.system
  const snapshot = system?.snapshot
  const ssl = snapshot?.origin_ssl
  const security = data?.security
  const audit = data?.audit
  const fresh = system?.available && !system?.stale && !error

  return (
    <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">

      <div>
        <h2 className="text-xl font-bold">
          System Monitoring
        </h2>

        <p className="mt-1 text-xs text-slate-500">
          Trạng thái tiến trình VPS và cảnh báo hệ thống.
        </p>
      </div>

      {error && (
        <p role="alert" className="text-sm text-red-600">
          {error}
        </p>
      )}

      {!fresh && (
        <div className="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">
          Chưa có snapshot mới từ VPS.
          Không sử dụng dữ liệu cũ để xác nhận hệ thống đang hoạt động.
        </div>
      )}

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {Object.entries(services).map(([key, label]) => {
          const service = snapshot?.services?.find(
            item => item.name === key
          )

          const healthy =
            fresh && service?.active_state === 'active'

          return (
            <div key={key} className="rounded-xl border border-slate-200 p-4">
              <h3 className="font-bold">{label}</h3>

              <p className={
                'mt-2 text-sm font-bold ' +
                (healthy
                  ? 'text-emerald-600'
                  : 'text-slate-500')
              }>
                {!fresh
                  ? 'Chưa xác minh'
                  : healthy
                    ? 'Hoạt động'
                    : service?.active_state || 'Unknown'}
              </p>

              {fresh && service?.memory_bytes != null && (
                <p className="mt-1 text-xs text-slate-500">
                  RAM: {
                    (service.memory_bytes / 1048576).toFixed(1)
                  } MB
                </p>
              )}

              {fresh && service?.restarts != null && (
                <p className="mt-1 text-xs text-slate-500">
                  Restarts: {service.restarts}
                </p>
              )}
            </div>
          )
        })}
      </div>

      <div className="rounded-xl border border-slate-200 p-4">
        <h3 className="font-bold">Website Audit</h3>

        <AuditItem
          label="Laravel Scheduler đã cấu hình"
          status={fresh
            ? snapshot?.scheduler_configured
            : null}
        />

        <AuditItem
          label="SSL tại origin còn trên 14 ngày"
          status={fresh && ssl
            ? ssl.days_remaining > 14
            : null}
        />

        <AuditItem
          label="Cloudflare đã cấu hình"
          status={audit?.cloudflare_configured}
        />

        <AuditItem
          label="Dữ liệu Cloudflare còn mới"
          status={audit
            ? !audit.traffic_stale
            : null}
        />

        {fresh && ssl && (
          <p className="mt-3 text-sm text-slate-600">
            SSL còn {ssl.days_remaining} ngày.
          </p>
        )}

        {fresh && snapshot?.warnings?.map(
          (warning, index) => (
            <p
              key={index}
              className="mt-2 text-sm text-amber-700"
            >
              {warning}
            </p>
          )
        )}
      </div>

      <WebsiteAuditResults
        result={error ? null : data?.website_audit}
      />

      <div className="rounded-xl border border-slate-200 p-4">
        <h3 className="font-bold">
          Security Monitoring – 24 giờ
        </h3>

        <p className="my-2 text-xs text-slate-500">
          Dữ liệu Cloudflare ước tính.
          HTTP lỗi không đồng nghĩa với tấn công.
          Đã thu thập {security?.snapshots ?? 0}/288
          khoảng dữ liệu.
        </p>

        {Object.entries(statuses).map(([code, label]) => (
          <div
            key={code}
            className="flex justify-between gap-3 border-b py-3 text-sm"
          >
            <span>HTTP {code} – {label}</span>

            <strong>
              {security?.http_statuses == null
                ? '—'
                : Number(
                    security.http_statuses[code] ?? 0
                  ).toLocaleString('vi-VN')}
            </strong>
          </div>
        ))}

        <p className="mt-3 text-xs text-slate-500">
          Firewall Events chưa khả dụng qua API hiện tại.
          Các số liệu trên chỉ phản ánh những khoảng đã thu thập.
        </p>
      </div>

    </section>
  )
}
