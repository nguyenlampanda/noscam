import { sourceLabel, pageLabel, sharePercent } from './controlCenterLabels.mjs'
import { useEffect, useState } from 'react'
import adminService from '../../services/adminService'

const number = value =>
  value == null
    ? '—'
    : Number(value).toLocaleString('vi-VN')


function Metric({ label, value, note }) {
  return (
    <div className="rounded-xl border border-slate-200 p-4">
      <p className="text-xs font-semibold text-slate-500">
        {label}
      </p>

      <p className="mt-2 text-3xl font-bold text-slate-900">
        {number(value)}
      </p>

      {note && (
        <p className="mt-2 text-xs text-slate-500">
          {note}
        </p>
      )}
    </div>
  )
}

function Breakdown({ title, rows, field, total }) {
  const max = Math.max(
    1,
    ...(rows || []).map(row => Number(row.sessions))
  )

  return (
    <div className="rounded-xl border border-slate-200 p-4">
      <h3 className="mb-4 font-bold">{title}</h3>

      {!rows?.length && (
        <p className="text-sm text-slate-500">
          Chưa có dữ liệu
        </p>
      )}

      <div className="space-y-4">
        {rows?.map(row => (
          <div key={row[field]}>
            <div className="mb-1 flex justify-between gap-3 text-sm">
              <span className="break-all">
                {field === 'source'
                  ? sourceLabel(row[field])
                  : pageLabel(row[field])}
              </span>

              <div className="cc-breakdown-value">
              <strong>{number(row.sessions)}</strong>
              {sharePercent(row.sessions, total) !== null && (
                <span>
                  {number(sharePercent(row.sessions, total))}%
                </span>
              )}
            </div>
            </div>

            <div className="h-2 rounded-full bg-slate-100">
              <div
                className="h-full rounded-full bg-blue-500"
                style={{
                  width: `${Math.min(100, sharePercent(row.sessions, total) ?? Number(row.sessions) / max * 100)}%`,
                }}
              />
            </div>
          </div>
        ))}
      </div>
    </div>
  )
}

export default function CustomerAnalyticsPanel() {
  const [data, setData] = useState(null)
  const [excluded, setExcluded] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [browserError, setBrowserError] = useState('')

  async function loadBrowser() {
    const result = await adminService.internalBrowser()

    setExcluded(result.data.excluded)
  }

  useEffect(() => {
    let active = true
    let running = false

    async function load() {
      if (running || document.hidden) return

      running = true

      try {
        const result =
          await adminService.customerAnalytics()

        if (active) {
          setData(result.data)
          setError('')
        }
      } catch {
        if (active) {
          setError('Không thể cập nhật thống kê khách hàng.')
        }
      } finally {
        running = false
      }
    }

    load()

    loadBrowser().catch(() => {
      if (active) {
        setBrowserError(
          'Không thể kiểm tra trạng thái trình duyệt.'
        )
      }
    })

    const timer = window.setInterval(load, 60000)

    document.addEventListener(
      'visibilitychange',
      load,
    )

    return () => {
      active = false
      window.clearInterval(timer)

      document.removeEventListener(
        'visibilitychange',
        load,
      )
    }
  }, [])

  async function toggleBrowser() {
    setBusy(true)
    setBrowserError('')

    try {
      if (excluded) {
        await adminService.includeBrowser()
      } else {
        await adminService.excludeBrowser()
      }

      await loadBrowser()
    } catch {
      setBrowserError(
        'Không thể thay đổi trạng thái trình duyệt.'
      )
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">

      <div>
        <h2 className="text-xl font-bold">
          Thống kê khách hàng
        </h2>

        <p className="mt-1 text-xs text-slate-500">
          Thống kê phiên trình duyệt, không phải số người thật
          đã được xác minh.
        </p>

        {data?.checked_at && (
          <p className="mt-1 text-xs text-slate-500">
            Cập nhật: {
              new Date(data.checked_at).toLocaleString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh' })
            }
          </p>
        )}
      </div>

      <div className="rounded-xl border border-blue-200 bg-blue-50 p-4">

        <div className="flex flex-wrap items-center justify-between gap-3">

          <div>
            <h3 className="font-bold">
              Trình duyệt nội bộ
            </h3>

            <p className="mt-1 text-sm">
              {excluded === null
                ? 'Chưa xác định trạng thái'
                : excluded
                  ? 'Đang loại trừ trình duyệt này'
                  : 'Chưa đánh dấu trình duyệt này'}
            </p>
          </div>

          <button
            type="button"
            disabled={busy || excluded === null}
            onClick={toggleBrowser}
            className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
          >
            {busy
              ? 'Đang xử lý...'
              : excluded
                ? 'Bỏ loại trừ trình duyệt'
                : 'Loại trừ trình duyệt này'}
          </button>

        </div>

        <p className="mt-3 text-xs text-slate-600">
          Duy trì loại trừ khi thay đổi Wi-Fi hoặc IP.
          Không áp dụng cho trình duyệt khác.
        </p>

        {browserError && (
          <p role="alert" className="mt-2 text-sm text-red-600">
            {browserError}
          </p>
        )}
      </div>

      {error && (
        <p role="alert" className="text-sm text-red-600">
          {error}
        </p>
      )}

      <div className="grid gap-3 sm:grid-cols-2">

        <Metric
          label="Phiên hoạt động trong 5 phút"
          value={data?.active_sessions}
          note="Không phải số người online chính xác"
        />

        <Metric
          label="Phiên hoạt động trong 24 giờ"
          value={data?.sessions_24h}
          note="Không tính truy cập nội bộ đã nhận diện"
        />

      </div>

      <div className="grid gap-4 lg:grid-cols-2">

        <Breakdown
          title="Trang được truy cập"
          rows={data?.pages}
          field="page"
            total={data?.sessions_24h}
        />

        <Breakdown
          title="Nguồn truy cập"
          rows={data?.sources}
          field="source"
            total={data?.sessions_24h}
        />

      </div>

      <p className="text-xs text-slate-500">
        Chỉ thu thập trên các trang công khai được hỗ trợ.
        Không lưu IP thô, URL query hoặc nội dung nhập liệu.
        Dữ liệu được tổng hợp theo phiên trình duyệt.
      </p>

    </section>
  )
}
