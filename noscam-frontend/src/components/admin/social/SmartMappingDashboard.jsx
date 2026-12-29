import { useEffect, useState } from 'react'
import { adminService } from '../../../services/adminService'
import SmartMappingButton from './SmartMappingButton'
import './SmartMappingCompact.css'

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

const filters = [
  ['all', 'Tất cả'],
  ['urgent', 'Ngừng cung cấp'],
  ['verification', 'Cần xác minh'],
  ['suggested', 'Chờ duyệt'],
  ['approved', 'Chờ kích hoạt'],
  ['enabled', 'Đang tự động'],
  ['no_candidate', 'Chưa có dự phòng'],
]

function matchesFilter(item, filter) {
  if (filter === 'urgent') return item.provider_availability === 'unavailable'
  if (filter === 'suggested') return ['suggested', 'urgent'].includes(item.status) && Number(item.eligible_count) > 0
  if (filter === 'verification') return item.status === 'verification' ||
    (item.status === 'urgent' && Number(item.suggestion_count) > 0 && !Number(item.eligible_count))
  if (filter === 'no_candidate') return item.status === 'no_candidate' ||
    (item.status === 'urgent' && !Number(item.suggestion_count))
  return item.status === filter
}

export default function SmartMappingDashboard() {
  const [page, setPage] = useState(1)
  const [filter, setFilter] = useState('all')
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [expanded, setExpanded] = useState(false)

  const refresh = () => setRevision(value => value + 1)
  const serverPage = filter === 'all' ? page : 1

  function changeFilter(value) {
    if (value === filter) return
    setPage(1)
    setFilter(value)
    setError('')
    setLoading(true)
  }

  useEffect(() => {
    let active = true
    let running = false

    async function load() {
      if (running) return
      running = true

      try {
        async function fetchPage(number) {
          const response = await adminService.getSmartMappingDashboard(number)
          const payload = response?.data?.meta ? response.data : response
          if (!payload?.meta || !Array.isArray(payload.data)) {
            throw new Error('Dữ liệu Smart Mapping không hợp lệ.')
          }
          return payload
        }

        const payload = await fetchPage(serverPage)
        if (!active) return
        if (filter !== 'all') {
          // The API paginates before calculating eligibility. Scan all server
          // pages only for an explicit filter; never filter one page silently.
          const items = new Map(payload.data.map(item => [item.id, item]))
          const last = Number(payload.meta.last_page)
          if (!Number.isSafeInteger(last) || last < 1) throw new Error('Phân trang không hợp lệ.')
          for (let number = 2; number <= last; number++) {
            if (!active) return
            const next = await fetchPage(number)
            if (!active) return
            if (Number(next.meta.last_page) !== last || Number(next.meta.total) !== Number(payload.meta.total)) {
              throw new Error('Danh sách vừa thay đổi. Bấm Làm mới để kiểm tra lại.')
            }
            next.data.forEach(item => items.set(item.id, item))
          }
          if (items.size !== Number(payload.meta.total)) {
            throw new Error('Danh sách vừa thay đổi. Bấm Làm mới để kiểm tra lại.')
          }
          payload.data = [...items.values()]
        }

        if (active) {
          setResult({...payload, queryFilter: filter})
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
      if (document.visibilityState === 'visible' && filter === 'all') load()
    }, 60000)

    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [serverPage, revision, filter])

  const matchingResult = result?.queryFilter === filter ? result : null
  const queriedRows = matchingResult?.data || []
  const selectedRows = filter === 'all' ? queriedRows : queriedRows.filter(item => matchesFilter(item, filter))
  const totalPages = Math.max(1, Math.ceil(selectedRows.length / 10))
  const shownPage = filter === 'all' ? page : Math.min(page, totalPages)
  const rows = filter === 'all' ? selectedRows : selectedRows.slice((shownPage - 1) * 10, shownPage * 10)
  const meta = !matchingResult ? null : filter === 'all' ? matchingResult.meta : {
    ...matchingResult.meta, total: selectedRows.length, current_page: shownPage, last_page: totalPages,
  }
  const trackedTotal = result?.meta?.total

  return (
    <section className="sm-ui-dashboard">
      <div className="sm-ui-toolbar">
        <div>
          <h2 className="text-sm font-bold text-slate-950">
            Smart Mapping
          </h2>
          <p className="mt-1 text-xs text-slate-500">
            {trackedTotal != null ? `${trackedTotal} mapping đang theo dõi` : 'Theo dõi server dự phòng'}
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
        <div className="sm-ui-table">
          <div className="sm-ui-filters" role="group" aria-label="Lọc Smart Mapping">
            {filters.map(([key, label]) => (
              <button key={key} type="button" data-filter={key}
                aria-pressed={filter === key} onClick={() => changeFilter(key)}>
                {label}
              </button>
            ))}
            {filter !== 'all' && matchingResult && !error && (
              <span className="sm-ui-filter-count">{meta.total} kết quả</span>
            )}
          </div>
          {filter !== 'all' && !loading && matchingResult && (
            <p className="sm-ui-filter-note">Đã lọc toàn bộ danh sách · Bấm Làm mới để cập nhật.</p>
          )}
          {error && (
            <p role="alert" className="rounded-lg bg-red-50 p-2 text-xs text-red-700">
              {error}
            </p>
          )}

          {loading && (!matchingResult || filter !== 'all') && (
            <p role="status" className="py-3 text-xs text-slate-500">
              {filter === 'all' ? 'Đang kiểm tra dịch vụ...' : 'Đang kiểm tra tất cả các trang...'}
            </p>
          )}

          {!loading && !error && rows.length === 0 && (
            <p className="py-3 text-xs text-slate-500">
              {filter === 'all' ? 'Chưa có mapping đang hoạt động cần theo dõi.' : 'Không có dịch vụ phù hợp bộ lọc.'}
            </p>
          )}

          {rows.length > 0 && (
            <div className="sm-ui-columns sm-ui-tablehead" aria-hidden="true">
              <span>Dịch vụ / Provider</span><span>Giá hiện tại / 1.000</span>
              <span>Server thay thế / 1.000</span><span>Trạng thái</span><span>Thao tác</span>
            </div>
          )}
          {rows.map(item => {
            const status = statuses[item.status] || statuses.verification
            const proposal = item.proposal
            return (
              <article key={item.id} className="sm-ui-columns sm-ui-row"
                data-status={item.provider_availability === 'unavailable' ? 'urgent' : item.status}>
                <div className="sm-ui-service">
                  <h3>{item.service?.name || item.provider_service_name}</h3>
                  <p>{item.provider?.name} · ID {item.provider_service_id}</p>
                  {item.provider_availability === 'unavailable' && (
                    <strong className="sm-ui-down">Server gốc ngừng cung cấp</strong>
                  )}
                </div>
                <div className="sm-ui-prices">
                  <div><span>Vốn</span><b>{money(item.cost_price_vnd)}</b></div>
                  <div><span>Bán</span><b>{money(item.service?.sell_price_per_1000)}</b></div>
                </div>
                <div className="sm-ui-proposal">
                  {proposal ? <>
                    <strong>{proposal.provider_service_name}</strong>
                    <div className="sm-ui-proposal-prices">
                      <span>Vốn <b>{money(proposal.cost_per_1000)}</b></span>
                      <span>Bán <b>{money(proposal.suggested_sell_per_1000)}</b></span>
                    </div>
                    <p>{item.suggestion_count} đề xuất · {item.eligible_count} đủ điều kiện duyệt</p>
                    {proposal.mapped_service_name && <p>Đang mapping: {proposal.mapped_service_name}</p>}
                    {Number(item.eligible_count) === 0 && proposal.manual_limits_blockers?.length > 0 && (
                      <details className="sm-ui-blockers">
                        <summary>{proposal.manual_limits_diagnostics?.[0] || proposal.manual_limits_blockers[0]}</summary>
                        <ul>{[...new Set([...(proposal.manual_limits_diagnostics || []), ...proposal.manual_limits_blockers])].map(reason =>
                          <li key={reason}>{reason}</li>
                        )}</ul>
                      </details>
                    )}
                  </> : <span className="sm-ui-muted">Chưa có server tương tự</span>}
                </div>
                <div><span className={`sm-ui-status ${status[1]}`}>{status[0]}</span></div>
                <div className="sm-ui-action">
                  <SmartMappingButton item={item} buttonLabel={proposal ? "Xem và duyệt" : "Xem chi tiết"} onChanged={refresh} />
                </div>
              </article>
            )
          })}

          {meta && meta.last_page > 1 && (
            <div className="flex flex-wrap items-center justify-between gap-2">
              <button
                type="button"
                disabled={shownPage <= 1 || loading}
                onClick={() => setPage(shownPage - 1)}
                className="rounded-lg border px-3 py-2 text-xs disabled:opacity-50"
              >
                Trang trước
              </button>

              <span className="text-xs text-slate-500">
                {meta.current_page} / {meta.last_page}
              </span>

              <button
                type="button"
                disabled={shownPage >= meta.last_page || loading}
                onClick={() => setPage(shownPage + 1)}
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
