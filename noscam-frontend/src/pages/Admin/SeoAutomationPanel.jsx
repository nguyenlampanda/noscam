import { useEffect, useState } from 'react'
import admin from '../../services/adminService'

const date = value => value
  ? new Date(typeof value === 'number' ? value * 1000 : value).toLocaleString('vi-VN')
  : 'Chưa có'
const button = 'rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold hover:bg-slate-50 disabled:opacity-50'
const list = 'max-h-64 space-y-2 overflow-auto py-3 text-sm'
const events = {
  source_unavailable: 'Nguồn bị chặn hoặc không khả dụng', source_unverified: 'Đã tải nguồn, chưa đủ bằng chứng được duyệt',
  target_unavailable: 'Bài đích chưa công khai hoặc đã có nháp', daily_limit: 'Đã đạt giới hạn ngày',
  approve: 'Đã duyệt', approved: 'Đã duyệt', reject: 'Từ chối', publish: 'Xuất bản', published: 'Đã xuất bản',
  rollback: 'Khôi phục', rolled_back: 'Đã khôi phục', hold: 'Cần đánh giá', research: 'Đã đồng bộ', manual_review: 'Cần duyệt', rejected: 'Bị từ chối',
  planner: 'Lập dàn ý', writer: 'Viết bài', reviewer: 'Kiểm duyệt',
  rate_wait: 'Chờ giới hạn tốc độ', quota_blocked: 'Đã chặn theo hạn mức',
  prompt_limit: 'Yêu cầu quá dài', held: 'Đang giữ', blocked: 'Chưa đủ điều kiện',
  awaiting_evidence: 'Chờ bằng chứng', resolve_overlap: 'Kiểm tra trùng lặp',
  draft_exists: 'Đã có nháp', research_new: 'Nghiên cứu mới', review_update: 'Ưu tiên cập nhật',
  error_gsc: 'Lỗi cache GSC', error_inventory: 'Lỗi dữ liệu bài viết hoặc GSC', error_generation: 'Lỗi tạo nháp',
}
const label = 'cursor-pointer py-2 font-semibold'

export default function SeoAutomationPanel() {
  const [data, setData] = useState(null)
  const [draft, setDraft] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [hidden, setHidden] = useState(false)

  async function load(action, setter = setData) {
    setBusy(true)
    setError('')
    try {
      setter(await action())
    } catch (e) {
      if (e?.status === 403) setHidden(true)
      else setError('Không thể cập nhật SEO Automation. Dữ liệu hiển thị có thể đã cũ.')
    } finally {
      setBusy(false)
    }
  }

  async function review(action) {
    const prompts = {
      approve: 'Bạn đã đối chiếu từng thông tin với bằng chứng, kiểm tra trùng lặp, rủi ro và giải quyết cảnh báo của reviewer?',
      reject: 'Từ chối bản nháp này?',
      publish: 'Xuất bản nội dung đã duyệt lên website ngay?',
      rollback: 'Khôi phục phiên bản trước? Bài mới sẽ trở về nháp.',
    }
    if (!window.confirm(prompts[action])) return
    await load(async () => {
      setDraft(await admin.reviewSeoDraft(draft, action))
      return admin.seoAutomation()
    })
  }

  useEffect(() => { load(admin.seoAutomation) }, [])
  if (hidden) return null
  const r = data?.resources
  const stats = data && [
    ['Engine', data.paused ? 'Tạm dừng' : !data.enabled ? 'Đã tắt' : events[data.stage] || 'Nghiên cứu'],
    ['Lượt gọi hôm nay', (data.quota?.requests ?? '—') + ' / 30'],
    ['Token hôm nay', (data.quota?.tokens ?? '—') + ' / 60.000'],
    ['Ổ đĩa', (r.disk_used_percent ?? '—') + '%'],
    ['RAM khả dụng', r.available_ram_bytes == null ? '—' : Math.floor(r.available_ram_bytes / 1048576) + ' MiB'],
    ['Tải / CPU', r.load_per_cpu ?? '—'],
  ]
  return <section className="min-w-0 space-y-3 rounded-2xl border border-slate-200 bg-white p-4 text-slate-800 [overflow-wrap:anywhere]">
    <div className="flex flex-wrap items-center gap-2">
      <h2 className="mr-auto text-lg font-bold">SEO Automation</h2>
      <button className={button} disabled={busy} onClick={() => load(admin.seoAutomation)}>Làm mới</button>
      <button className={button + ' text-red-700'} disabled={busy || !data || data.paused}
        onClick={() => load(admin.pauseSeoAutomation)}>Tạm dừng engine</button>
    </div>
    {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
    {data && <>
      <dl className="grid grid-cols-2 gap-2 md:grid-cols-3 xl:grid-cols-6">
        {stats.map(([name, value]) => <div className="rounded-xl bg-slate-50 p-3" key={name}>
          <dt className="text-xs text-slate-600">{name}</dt><dd className="mt-1 font-bold">{value}</dd>
        </div>)}
      </dl>
      <div className="space-y-1 text-sm text-slate-600">
        <p>Google Search Console · Cache 28 ngày · {data.gsc?.query_rows ?? '—'} truy vấn · Đồng bộ {date(data.cache_checked_at)}</p>
        <p>Engine cập nhật {date(data.updated_at)} · Xác nhận Free Plan đến {date(data.free_until)}</p>
        <p>Tạo nháp {data.generation_configured ? 'đã cấu hình' : 'đã tắt'} · Tự xuất bản đã tắt · Ngân sách 0 ₫</p>
        <p className="text-amber-800">{[r.status, ...r.reasons, data.circuit.reason].filter(Boolean).join(' · ')}</p>
      </div>
      <div className="grid gap-3 lg:grid-cols-3">
        <details><summary className={label}>Hàng đợi ({data.queue.length})</summary>
          <ul className={list}>{data.queue.map(q => <li key={q.id}>{q.topic} · {events[q.action] || q.action} {q.target} {q.reason && '· ' + (events[q.reason] || q.reason)}</li>)}</ul>
        </details>
        <details><summary className={label}>Bản nháp ({data.drafts.length})</summary>
          <ul className={list}>{data.drafts.map(d => <li key={d.id}>{d.topic} · {events[d.status] || d.status}{' '}
            <button className={button} disabled={busy} onClick={() => load(() => admin.seoAutomationDraft(d.id), setDraft)}>Xem bản nháp</button>
          </li>)}</ul>
        </details>
        <details><summary className={label}>Lịch sử và lỗi</summary>
          <ul className={list}>{data.history.map((h,i) => <li key={i} className={h.event.startsWith('error') ? 'text-red-700' : ''}>{date(h.time)} · {events[h.event] || h.event}</li>)}</ul>
        </details>
      </div>
      {draft && <article className="space-y-3 rounded-xl bg-slate-50 p-4">
        <button className={button} onClick={() => setDraft(null)}>Đóng bản nháp</button>
        <h3 className="text-lg font-bold">{String(draft.body.title ?? draft.topic)}</h3>
        <p className="text-sm text-amber-800">{events[draft.status] || draft.status} · AI không xác minh sự thật</p>
        <p>{draft.target ? 'Cập nhật /' + draft.target : 'Bài mới'} · {date(draft.created_at)}</p>
        {Array.isArray(draft.body.sections) && draft.body.sections.map((section, i) =>
          Array.isArray(section) && <div key={i}>
            <h4 className="font-semibold">{String(section[0])}</h4>
            <p className="whitespace-pre-wrap">{String(section[1])}</p>
          </div>)}
        <details><summary className={label}>Nội dung đầy đủ, nguồn và kết quả kiểm tra</summary>
        <pre className="max-h-96 overflow-auto whitespace-pre-wrap text-sm">{JSON.stringify({ ...draft.body, sources: draft.evidence || draft.sources, checks: draft.inspection.issues, review: draft.review }, null, 2)}</pre></details>
        {data.manual_publish && <div className="flex flex-wrap gap-2">
          {draft.status === 'manual_review' && <button className={button} disabled={busy || !draft.evidence?.length || data.paused} onClick={() => review('approve')}>Xác nhận đã kiểm chứng</button>}
          {['approved', 'manual_review'].includes(draft.status) && <button className={button} disabled={busy} onClick={() => review('reject')}>Từ chối</button>}
          {draft.status === 'approved' && <button className={button} disabled={busy || data.paused} onClick={() => review('publish')}>Xuất bản thủ công</button>}
          {draft.status === 'published' && <button className={button} disabled={busy} onClick={() => review('rollback')}>Khôi phục</button>}
        </div>}
      </article>}
    </>}
  </section>
}
