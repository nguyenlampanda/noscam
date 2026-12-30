import { useEffect, useState } from 'react'
import apiClient from '../../services/apiClient'
import { getAdminToken } from '../../services/adminService'

const btn = 'rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold hover:bg-slate-50 disabled:opacity-50'
const primary = 'rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white disabled:opacity-50'

const labels = {
  queued: 'Chờ xử lý',
  running: 'Đang xử lý',
  done: 'Hoàn tất',
  failed: 'Thất bại',
}

function auth() {
  return { headers: { Authorization: `Bearer ${getAdminToken()}` } }
}

export default function IntelligenceV2Tools({ selected, ready, refresh }) {
  const [start, setStart] = useState(36)
  const [pages, setPages] = useState(15)
  const [data, setData] = useState(null)
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  async function load() {
    setData(await apiClient.get('/admin/intelligence-v2/jobs', auth()))
  }

  useEffect(() => {
    let active = true
    let timer

    async function poll() {
      try {
        const result = await apiClient.get('/admin/intelligence-v2/jobs', auth())
        if (active) setData(result)
      } catch (err) {
        if (active) setError(err.message)
      } finally {
        if (active) timer = setTimeout(poll, 8000)
      }
    }

    poll()
    return () => { active = false; clearTimeout(timer) }
  }, [])

  async function run(endpoint, body) {
    if (busy) return

    setBusy(true)
    setError('')
    setMessage('')

    try {
      const result = await apiClient.post(endpoint, body, auth())

      setMessage(typeof result.queued === 'number'
        ? `Đã thêm ${result.queued} tác vụ vào hàng chờ.`
        : `Đã duyệt ${result.approved || 0} cảnh báo.`)

      await load()
      await refresh()
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }

  const counts = data?.counts || {}

  return (
    <div className="space-y-3 rounded-xl border border-slate-200 bg-white p-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex flex-wrap gap-3 text-xs text-slate-600">
          <strong>Hàng chờ tự động</strong>
          <span>{counts.queued || 0} chờ</span>
          <span className="text-blue-700">{counts.running || 0} đang chạy</span>
          <span className="text-red-600">{counts.failed || 0} lỗi</span>
        </div>
        <button className={btn} disabled={busy} onClick={async () => {
          try { await load(); await refresh() } catch (err) { setError(err.message) }
        }}>Làm mới</button>
      </div>

      <div className="flex flex-wrap items-center gap-2">
        <button className={primary} disabled={busy} onClick={() =>
          run('/admin/intelligence-v2/jobs', {action:'sync_all'})
        }>Đồng bộ tất cả nguồn</button>

        <label className="flex items-center gap-1 text-xs">
          Từ trang
          <input type="number" min={1} max={182} value={start}
            onChange={e => setStart(e.target.value)}
            className="w-20 rounded-lg border border-slate-200 p-2" />
        </label>

        <label className="flex items-center gap-1 text-xs">
          Số trang
          <input type="number" min={1} max={20} value={pages}
            onChange={e => setPages(e.target.value)}
            className="w-20 rounded-lg border border-slate-200 p-2" />
        </label>

        <button className={btn} disabled={busy} onClick={() =>
          run('/admin/intelligence-v2/jobs', {
            action:'backfill', start:Number(start), pages:Number(pages)
          })
        }>Quét lịch sử Cần Thơ</button>
      </div>

      <div className="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
        <span className="text-xs text-slate-600">{selected.length}/10 đã chọn</span>

        <button className={btn} disabled={busy || !selected.length || !data?.ai_ready}
          onClick={() => run('/admin/intelligence-v2/jobs', {
            action:'summary', ids:selected
          })}>
          Tạo tóm tắt AI
        </button>

        <button className={primary} disabled={busy || !ready || !selected.length}
          onClick={() => {
            if (!window.confirm('Xác nhận đã đọc nguồn gốc và kiểm tra nội dung tất cả cảnh báo đã chọn?')) return
            run('/admin/intelligence-v2/approve', {ids:selected, confirmed:true})
          }}>
          Duyệt hàng loạt
        </button>

        <span className={`text-xs ${data?.ai_ready ? 'text-emerald-700' : 'text-slate-500'}`}>
          {data?.ai_ready ? 'AI tùy chọn' : 'Không cần AI để đăng cảnh báo'}
        </span>
      </div>

      {message && <p role="status" className="text-xs text-emerald-700">{message}</p>}
      {error && <p role="alert" className="text-xs text-red-700">{error}</p>}

      {!!data?.recent?.length && (
        <details className="text-xs text-slate-600">
          <summary className="cursor-pointer font-semibold">Tác vụ gần đây</summary>
          <div className="mt-2 divide-y divide-slate-100">
            {data.recent.map(job => (
              <div key={job.id} className="flex flex-wrap justify-between gap-2 py-2">
                <span>#{job.id} · {job.kind === 'sync' ? `Quét ${job.target}, trang ${job.page}` : `AI · Bản nháp #${job.target}`}</span>
                <span>{labels[job.status]} {job.added ? `+${job.added}` : ''}</span>
                {job.message && <span>{job.message}</span>}
              </div>
            ))}
          </div>
        </details>
      )}
    </div>
  )
}
