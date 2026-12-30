import { useEffect, useState } from 'react'
import IntelligenceV2Tools from './IntelligenceV2Tools'
import apiClient from '../../services/apiClient'
import adminService, { getAdminToken } from '../../services/adminService'

const names = {
  mps: 'Bộ Công an',
  hatinh: 'Trang thông tin điện tử Công an tỉnh Hà Tĩnh',
  nghean: 'Trang Thông tin điện tử Công an tỉnh Nghệ An',
  hcm_press: 'Chuyên trang Công an TP.HCM',
  cantho: 'Công an TP. Cần Thơ',
  cantho_warning: 'Công an Cần Thơ',
}

const categories = {
  bank: 'Ngân hàng',
  job: 'Việc làm',
  investment: 'Đầu tư',
  website: 'Website',
  impersonation: 'Giả mạo',
  other: 'Cảnh báo',
}

const outcomes = {
  ok: 'Thành công',
  error: 'Lỗi kết nối hoặc xử lý',
  no_matching_items: 'Không có bài phù hợp',
  busy: 'Đang đồng bộ',
  disabled: 'Đã tắt',
}

const button = 'rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold transition-colors hover:bg-slate-50 disabled:opacity-50'
const primary = 'rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white transition-colors hover:bg-blue-700 disabled:opacity-50'

function auth() {
  return {
    headers: { Authorization: `Bearer ${getAdminToken()}` },
  }
}

function formatDate(value) {
  if (!value) return 'Chưa đồng bộ'
  const date = new Date(value.replace(' ', 'T'))
  return Number.isNaN(date.getTime())
    ? value
    : date.toLocaleString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh' })
}

function NoticeEditor({ item, busy, action }) {
  const [title, setTitle] = useState(item.title || item.source_title)
  const [summary, setSummary] = useState(item.summary || item.ai_summary || '')

  return (
    <article className="space-y-3 rounded-xl border border-slate-200 bg-white p-4">
      <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500">
        <span className="font-semibold text-blue-700">{names[item.source_key]}</span>
        <span>{categories[item.category]}</span>
        {item.status === 'approved' && item.reviewed_by == null && (
          <span className="rounded-md bg-emerald-50 px-2 py-1 font-semibold text-emerald-700">
            Tự động đăng
          </span>
        )}
        <a href={item.source_url} target="_blank" rel="noopener noreferrer"
          className="ml-auto font-semibold text-blue-600 hover:underline">
          Đọc nguồn gốc ↗
        </a>
      </div>

      <p className="text-sm font-bold text-slate-900">{item.source_title}</p>

      <form className="space-y-2" onSubmit={event => {
        event.preventDefault()
        action(item.id, { status: 'approved', title: title.trim(), summary: summary.trim() })
      }}>
        <label className="block text-xs font-semibold text-slate-600">
          Tiêu đề công khai
          <input value={title} onChange={e => setTitle(e.target.value)}
            required maxLength={180}
            className="mt-1 w-full rounded-lg border border-slate-200 p-2 text-sm" />
        </label>

        <label className="block text-xs font-semibold text-slate-600">
          Tóm tắt (không bắt buộc)
          <textarea value={summary} onChange={e => setSummary(e.target.value)}
            maxLength={500} rows={3}
            placeholder="Đọc nguồn và viết tóm tắt bằng lời của bạn..."
            className="mt-1 w-full rounded-lg border border-slate-200 p-2 text-sm" />
        </label>

        <div className="flex justify-end gap-2">
          {item.status !== 'rejected' && (
            <button type="button" disabled={busy} className={button}
              onClick={() => action(item.id, {status:'rejected'})}>
              {item.status === 'approved' ? 'Gỡ công khai' : 'Từ chối'}
            </button>
          )}
          <button disabled={busy || !title.trim()}
            className={primary}>
            {item.status === 'approved' ? 'Cập nhật' : 'Duyệt công khai'}
          </button>
        </div>
      </form>
    </article>
  )
}

export function IntelligenceAdminPanel() {
  const [allowed, setAllowed] = useState(false)
  const [selected, setSelected] = useState([])
  const [open, setOpen] = useState(false)
  const [data, setData] = useState(null)
  const [status, setStatus] = useState('pending')
  const [page, setPage] = useState(1)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    let active = true
    adminService.me().then(result => {
      if (active) setAllowed(result?.data?.user?.role === 'admin')
    }).catch(() => {})
    return () => { active = false }
  }, [])

  async function load() {
    const result = await apiClient.get(
      `/admin/intelligence?status=${status}&page=${page}`, auth()
    )
    setData(result)
  }

  useEffect(() => {
    if (!allowed || !open) return
    let active = true
    apiClient.get(`/admin/intelligence?status=${status}&page=${page}`, auth())
      .then(result => { if (active) setData(result) })
      .catch(err => { if (active) setError(err.message) })
    return () => { active = false }
  }, [allowed, open, status, page])

  async function run(callback) {
    if (busy) return
    setBusy(true)
    setError('')
    setMessage('')
    try {
      const result = await callback()
      setMessage(result?.result
        ? `${outcomes[result.result] || result.result} · ${result.added || 0} cảnh báo mới`
        : typeof result?.added === 'number'
          ? `${result.added} cảnh báo mới`
          : 'Đã cập nhật.')
      await load()
    } catch (err) {
      setError(err.message || 'Không thể thực hiện thao tác.')
    } finally {
      setBusy(false)
    }
  }

  useEffect(() => { setSelected([]) }, [status, page])

  const selectedVisible = selected.filter(id =>
    data?.notices?.data?.some(item => item.id === id && item.status === 'pending')
  )

  if (!allowed) return null

  return (
    <section className="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="text-base font-bold text-slate-900">NoScam Auto Intelligence</h2>
          <p className="text-xs text-slate-500">Tự động đăng cảnh báo chính thống đủ điều kiện</p>
        </div>
        <button type="button" className={primary} onClick={() => setOpen(!open)}>
          {open ? 'Thu gọn' : 'Quản lý nguồn cảnh báo'}
        </button>
      </div>

      {open && (
        <div className="mt-4 space-y-4">
          <IntelligenceV2Tools
            selected={selectedVisible}
            ready={selectedVisible.length > 0}
            refresh={load}
          />
          {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
          {message && <p role="status" className="text-sm text-emerald-700">{message}</p>}
          {!data && !error && <p role="status" className="text-sm">Đang tải...</p>}

          <div className="grid gap-2 md:grid-cols-2">
            {data?.sources?.map(source => (
              <div key={source.key} className="rounded-xl border border-slate-200 bg-white p-3">
                <div className="flex justify-between gap-2">
                  <a href={source.url} rel="noopener noreferrer" target="_blank"
                    className="text-sm font-bold text-slate-900">{source.name}</a>
                  <span className={source.enabled ? 'text-xs text-emerald-700' : 'text-xs text-slate-500'}>
                    {source.enabled ? 'Tự động đăng' : 'Đang tắt'}
                  </span>
                </div>
                <p className="my-2 text-xs text-slate-500">
                  {formatDate(source.last_sync_at)} · {outcomes[source.last_result] || 'Chưa chạy'}
                </p>
                <div className="flex gap-2">
                  <button disabled={busy} className={button} onClick={() => {
                    if (!source.enabled && !window.confirm(
                      'Xác nhận nguồn cho phép sử dụng tự động cho NoScam?'
                    )) return
                    run(() => apiClient.patch(`/admin/intelligence/sources/${source.key}`, {
                      enabled: !source.enabled,
                      permission_confirmed: !source.enabled,
                    }, auth()))
                  }}>{source.enabled ? 'Tắt' : 'Bật nguồn'}</button>
                  <button disabled={busy || !source.enabled} className={button}
                    onClick={() => run(() => apiClient.post(
                      `/admin/intelligence/sources/${source.key}/sync`, {}, auth()
                    ))}>Đồng bộ ngay</button>
                </div>
              </div>
            ))}
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <button disabled={busy} className={button} onClick={() => run(
              () => apiClient.post('/admin/intelligence/history', {}, auth())
            )}>Nhập cảnh báo lịch sử</button>
            <span className="ml-auto text-xs font-semibold text-slate-600">
              {data?.pending ?? 0} chờ duyệt
            </span>
          </div>

          <div className="flex flex-wrap gap-2">
            {[['pending','Chờ duyệt'],['approved','Đã công khai'],['rejected','Từ chối']].map(([key,label]) => (
              <button disabled={busy} key={key}
                className={status === key ? primary : button}
                onClick={() => { setData(null); setStatus(key); setPage(1) }}>
                {label}
              </button>
            ))}
          </div>

          {data?.notices?.data?.length === 0 && (
            <p className="py-3 text-center text-sm text-slate-500">Chưa có cảnh báo.</p>
          )}

          {data?.notices?.data?.map(item => (
            <div key={item.id}>
              {item.status === 'pending' && (
                <label className="mb-2 flex items-center gap-2 text-xs text-slate-600">
                  <input type="checkbox"
                    checked={selected.includes(item.id)}
                    disabled={busy || (selected.length >= 10 && !selected.includes(item.id))}
                    onChange={e => setSelected(ids => e.target.checked
                      ? [...ids, item.id]
                      : ids.filter(id => id !== item.id))}
                  />
                  Chọn bản nháp #{item.id}
                  {item.ai_summary && <span className="text-emerald-700">Có bản nháp AI · cần kiểm tra</span>}
                </label>
              )}
              <NoticeEditor key={`${item.id}-${item.updated_at}`} item={item} busy={busy}
                action={(id, payload) => run(() => apiClient.patch(
                  `/admin/intelligence/notices/${id}`, payload, auth()
                ))} />
            </div>
          ))}

          <div className="flex items-center justify-between">
            <button className={button} disabled={busy || page <= 1}
              onClick={() => setPage(p => p-1)}>Trang trước</button>
            <span className="text-xs text-slate-500">Trang {page}</span>
            <button className={button} disabled={busy || page >= (data?.notices?.last_page || 1)}
              onClick={() => setPage(p => p+1)}>Trang sau</button>
          </div>
        </div>
      )}
    </section>
  )
}

export function IntelligencePublicPanel() {
  const [data, setData] = useState(null)
  const [page, setPage] = useState(1)

  useEffect(() => {
    const controller = new AbortController()
    apiClient.get(`/intelligence/notices?page=${page}`, {
      signal: controller.signal,
    }).then(setData).catch(() => {})
    return () => controller.abort()
  }, [page])

  if (!data?.data?.length) return null

  return (
    <section className="mb-5 rounded-xl border border-slate-200 bg-white p-4">
      <div className="mb-4 flex items-center justify-between gap-2">
        <h2 className="text-lg font-bold text-slate-900">Cảnh báo chính thống</h2>
        <span className="text-xs text-slate-500">{data.total} cảnh báo</span>
      </div>

      <div className="grid gap-3 md:grid-cols-2">
        {data.data.map(item => (
          <article key={item.id} className="rounded-lg border border-slate-200 p-3">
            <div className="mb-2 text-xs font-semibold text-blue-700">
              {names[item.source_key]} · {categories[item.category]}
            </div>
            <h3 className="text-sm font-bold text-slate-950">{item.title}</h3>
            {item.summary && (
              <p className="my-2 whitespace-pre-line text-sm text-slate-600">{item.summary}</p>
            )}
            <div className="flex flex-wrap justify-between gap-2 text-xs">
              <span className="text-slate-500">Cập nhật: {formatDate(item.published_at)}</span>
              <a href={item.source_url} target="_blank" rel="noopener noreferrer"
                className="font-semibold text-blue-600 hover:underline">Nguồn gốc ↗</a>
            </div>
          </article>
        ))}
      </div>

      {data.last_page > 1 && (
        <div className="mt-3 flex justify-between">
          <button className={button} disabled={page <= 1}
            onClick={() => setPage(p => p-1)}>Trang trước</button>
          <button className={button} disabled={page >= data.last_page}
            onClick={() => setPage(p => p+1)}>Trang sau</button>
        </div>
      )}
    </section>
  )
}
