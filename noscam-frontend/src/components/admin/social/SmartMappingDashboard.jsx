import { useEffect, useState } from 'react'
import { adminService } from '../../../services/adminService'
import SmartMappingButton from './SmartMappingButton'

const money = value =>
  value == null
    ? '—'
    : `${Number(value).toLocaleString('vi-VN')}đ`

const statuses = {
  urgent: ['Cần duyệt gấp', 'text-red-700 bg-red-50'],
  suggested: ['Có đề xuất', 'text-blue-700 bg-blue-50'],
  verification: ['Cần xác minh', 'text-amber-800 bg-amber-50'],
  approved: ['Chờ kích hoạt', 'text-blue-700 bg-blue-50'],
  enabled: ['Đang tự động', 'text-emerald-700 bg-emerald-50'],
  no_candidate: ['Chưa có dự phòng', 'text-slate-600 bg-slate-100'],
}

export default function SmartMappingDashboard() {
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [expanded, setExpanded] = useState(false)

  const refresh = () => setRevision(value => value + 1)

  useEffect(() => {
    let active = true
    let running = false

    async function load() {
      if (running) return
      running = true

      try {
        const response = await adminService.getSmartMappingDashboard(page)
        const payload = response?.data?.meta
          ? response.data
          : response

        if (!payload?.meta || !Array.isArray(payload.data)) {
          throw new Error('Dữ liệu Smart Mapping không hợp lệ.')
        }

        if (active) {
          setResult(payload)
          setError('')
        }
      } catch (err) {
        if (active) {
          setError(err?.message || 'Không tải được Smart Mapping.')
        }
      } finally {
        running = false
        if (active) setLoading(false)
      }
    }

    setLoading(true)
    load()

    const timer = window.setInterval(() => {
      if (document.visibilityState === 'visible') load()
    }, 60000)

    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [page, revision])

  const rows = result?.data || []
  const meta = result?.meta

  return (
    <section className="min-w-0 rounded-lg border border-slate-200 bg-white p-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="text-sm font-bold text-slate-950">
            Smart Mapping
          </h2>
          <p className="mt-1 text-xs text-slate-500">
            {meta ? `${meta.total} mapping đang theo dõi` : 'Theo dõi server dự phòng'}
          </p>
        </div>

        <div className="flex gap-2">
          <button
            type="button"
            onClick={refresh}
            disabled={loading}
            className="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 disabled:opacity-50"
          >
            Làm mới
          </button>

          <button
            type="button"
            aria-expanded={expanded}
            onClick={() => setExpanded(value => !value)}
            className="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700"
          >
            {expanded ? 'Thu gọn' : 'Mở rộng'}
          </button>
        </div>
      </div>

      {expanded && (
        <div className="mt-3 space-y-2">
          {error && (
            <p role="alert" className="rounded-lg bg-red-50 p-2 text-xs text-red-700">
              {error}
            </p>
          )}

          {loading && !result && (
            <p role="status" className="py-3 text-xs text-slate-500">
              Đang kiểm tra dịch vụ...
            </p>
          )}

          {!loading && !error && rows.length === 0 && (
            <p className="py-3 text-xs text-slate-500">
              Chưa có mapping đang hoạt động cần theo dõi.
            </p>
          )}

          {rows.map(item => {
            const status = statuses[item.status] || statuses.verification
            const proposal = item.proposal

            return (
              <article
                key={item.id}
                className="min-w-0 rounded-lg border border-slate-200 p-3"
              >
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div className="min-w-0 flex-1">
                    <h3 className="break-words text-sm font-bold text-slate-900">
                      {item.service?.name}
                    </h3>

                    <p className="mt-1 text-xs text-slate-500">
                      {item.provider?.name} · {item.provider_service_id}
                    </p>
                  </div>

                  <span className={`rounded-md px-2 py-1 text-xs font-bold ${status[1]}`}>
                    {status[0]}
                  </span>
                </div>

                {item.provider_availability === 'unavailable' && (
                  <p className="mt-2 text-xs font-bold text-red-700">
                    Server gốc ngừng cung cấp
                  </p>
                )}

                <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                  <div>
                    <p className="text-xs text-slate-500">Giá vốn gốc / 1.000</p>
                    <p className="break-words text-sm font-bold">{money(item.cost_price_vnd)}</p>
                  </div>

                  <div>
                    <p className="text-xs text-slate-500">Giá bán / 1.000</p>
                    <p className="break-words text-sm font-bold">{money(item.service?.sell_price_per_1000)}</p>
                  </div>

                  {proposal && (
                    <div>
                      <p className="text-xs text-slate-500">Giá vốn đề xuất</p>
                      <p className="break-words text-sm font-bold text-emerald-700">
                        {money(proposal.cost_per_1000)}
                      </p>
                    </div>
                  )}
                </div>

                {proposal && (
                  <div className="mt-2 border-t border-slate-100 pt-2 text-xs">
                    <p className="break-words font-semibold text-slate-700">
                      Đề xuất: {proposal.provider_service_name}
                    </p>

                    <p className="mt-1 text-slate-500">
                      {item.suggestion_count} server tương tự · {item.eligible_count} đủ điều kiện duyệt
                    </p>
                    {proposal.suggested_sell_per_1000 != null && (
                      <p className="mt-1 font-semibold text-slate-700">
                        Giá bán đề xuất: {money(proposal.suggested_sell_per_1000)} / 1.000
                      </p>
                    )}
                    {proposal.mapped_service_name && (
                      <p className="mt-1 break-words text-slate-500">
                        Đang mapping: {proposal.mapped_service_name}
                      </p>
                    )}
                  </div>
                )}

                <SmartMappingButton
                  item={item}
                  buttonLabel="Xem và duyệt"
                  onChanged={refresh}
                />
              </article>
            )
          })}

          {meta && meta.last_page > 1 && (
            <div className="flex flex-wrap items-center justify-between gap-2">
              <button
                type="button"
                disabled={page <= 1 || loading}
                onClick={() => setPage(value => value - 1)}
                className="rounded-lg border px-3 py-2 text-xs disabled:opacity-50"
              >
                Trang trước
              </button>

              <span className="text-xs text-slate-500">
                {meta.current_page} / {meta.last_page}
              </span>

              <button
                type="button"
                disabled={page >= meta.last_page || loading}
                onClick={() => setPage(value => value + 1)}
                className="rounded-lg border px-3 py-2 text-xs disabled:opacity-50"
              >
                Trang sau
              </button>
            </div>
          )}
        </div>
      )}
    </section>
  )
}
