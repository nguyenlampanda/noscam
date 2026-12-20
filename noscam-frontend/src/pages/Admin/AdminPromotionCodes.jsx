import { useEffect, useState } from 'react'
import { adminService } from '../../services/adminService'

const card = 'rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4'
const input = 'min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-blue-500'
const primary = 'inline-flex min-h-10 items-center justify-center rounded-xl bg-blue-600 px-3 text-xs font-bold text-white transition hover:bg-blue-700 disabled:opacity-50 sm:text-sm'
const secondary = 'inline-flex min-h-9 items-center justify-center rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 hover:bg-blue-50 disabled:opacity-50'
const money = v => Number(v || 0).toLocaleString('vi-VN', { maximumFractionDigits: 4 }) + ' đ'
const localTime = v => v ? v.replace('T', ' ') : '—'
const payload = r => Array.isArray(r?.data) ? r : r?.data
const scopes = {
  social: 'Dịch vụ mạng xã hội',
  digital: 'Dịch vụ số',
  custom: 'Dịch vụ riêng',
  order: 'Tất cả đơn hàng',
  topup: 'Nạp ví',
}
const statuses = {
  active: 'Đang hoạt động',
  disabled: 'Tạm tắt',
  expired: 'Hết hạn',
  scheduled: 'Chưa bắt đầu',
  exhausted: 'Hết lượt',
}
const blank = () => ({
  code: '', scope: 'social',
  discount_type: 'percent', discount_value: '10',
  min_amount: '0', max_discount: '',
  max_total_uses: '', max_uses_per_user: '1',
  audience: 'all', service_ids: '',
  duration_value: '3', duration_unit: 'days',
})

function Field({ label, children }) {
  return <label className="block min-w-0 space-y-1">
    <span className="text-xs font-medium text-slate-600">{label}</span>
    {children}
  </label>
}

function Pager({ data, busy, onPage }) {
  if (!data || data.last_page <= 1) return null
  return <div className="flex items-center justify-between gap-2 text-xs">
    <button className={secondary} disabled={busy || data.current_page <= 1}
      onClick={() => onPage(data.current_page - 1)}>Trang trước</button>
    <span>{data.current_page}/{data.last_page}</span>
    <button className={secondary} disabled={busy || data.current_page >= data.last_page}
      onClick={() => onPage(data.current_page + 1)}>Trang sau</button>
  </div>
}

function Countdown({ item }) {
  const [now, setNow] = useState(Date.now)
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000)
    return () => clearInterval(timer)
  }, [])
  if (item.duration_seconds != null && !item.activated_at) {
    return <span>Chưa kích hoạt</span>
  }
  const start = Date.parse(item.starts_at)
  const end = Date.parse(item.ends_at)
  if (!Number.isFinite(end)) return null
  if (now >= end) return <span>Đã hết hạn</span>
  if (!item.is_enabled) return <span>Đang tạm tắt</span>
  if (item.remaining_uses === 0) return <span>Đã hết lượt</span>
  const waiting = now < start
  const seconds = Math.max(0, Math.floor(((waiting ? start : end) - now) / 1000))
  const d = Math.floor(seconds / 86400)
  const h = Math.floor(seconds % 86400 / 3600)
  const m = Math.floor(seconds % 3600 / 60)
  const s = seconds % 60
  return <span>{waiting ? 'Bắt đầu sau: ' : 'Còn: '}{d} ngày {h}h {m}p {s}s</span>
}

export default function AdminPromotionCodes() {
  const [data, setData] = useState(null)
  const [form, setForm] = useState(blank)
  const [editing, setEditing] = useState(null)
  const [showForm, setShowForm] = useState(false)
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [history, setHistory] = useState(null)
  const [historyId, setHistoryId] = useState(null)
  const items = data?.data || []

  useEffect(() => {
    let active = true
    adminService.getPromotionCodes()
      .then(r => { if (active) setData(payload(r)) })
      .catch(e => { if (active) setError(e.message || 'Không tải được mã.') })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [])

  const set = (key, value) => setForm(p => ({ ...p, [key]: value }))
  const load = async (page = 1) => setData(payload(await adminService.getPromotionCodes(page)))
  const run = async fn => {
    if (busy) return
    setBusy(true)
    setError('')
    setMessage('')
    try {
      await fn()
    } catch (e) {
      const errors = e?.response?.data?.errors || e?.data?.errors
      setError(errors ? Object.values(errors).flat().join(' · ') : e.message || 'Thao tác thất bại.')
    } finally {
      setBusy(false)
    }
  }

  const reset = () => {
    setEditing(null)
    setForm(blank())
    setShowForm(false)
  }

  const edit = item => {
    setEditing(item)
    setForm({
      ...blank(),
      ...item,
      max_discount: item.max_discount ?? '',
      max_total_uses: item.max_total_uses ?? '',
      service_ids: (item.service_ids || []).join(', '),
      duration_value: item.duration_seconds
        ? String(item.duration_seconds / (item.duration_seconds % 86400 === 0 ? 86400 : 3600))
        : '3',
      duration_unit: item.duration_seconds && item.duration_seconds % 86400 !== 0
        ? 'hours' : 'days',
    })
    setShowForm(true)
  }

  const save = event => {
    event.preventDefault()
    run(async () => {
      const body = {
        code: form.code.trim().toUpperCase(),
        scope: form.scope,
        discount_type: form.discount_type,
        discount_value: Number(form.discount_value),
        min_amount: Number(form.min_amount),
        max_discount: form.max_discount === '' ? null : Number(form.max_discount),
        max_total_uses: form.max_total_uses === '' ? null : Number(form.max_total_uses),
        max_uses_per_user: Number(form.max_uses_per_user),
        audience: 'all',
        service_ids: form.scope === 'social' && form.service_ids.trim()
          ? form.service_ids.split(',').map(v => Number(v.trim())) : null,
        ...(!editing || (editing.duration_seconds != null && !editing.activated_at)
          ? {
              duration_seconds: Number(form.duration_value)
                * (form.duration_unit === 'days' ? 86400 : 3600),
            }
          : {}),
      }
      if (editing) {
        await adminService.updatePromotionCode(editing.id, body)
      } else {
        await adminService.createPromotionCode(body)
      }
      reset()
      await load()
      setMessage(editing
        ? 'Đã cập nhật mã khuyến mãi.'
        : body.scope === 'social'
          ? 'Đã tạo và kích hoạt mã. Có thể sao chép thông báo ngay.'
          : 'Đã tạo mã. Phạm vi này chưa hỗ trợ kích hoạt.')
    })
  }

  const toggle = item => {
    if (!window.confirm(`Xác nhận ${item.is_enabled ? 'tắt' : 'bật'} mã ${item.code}?`)) return
    run(async () => {
      await adminService.togglePromotionCode(item.id, !item.is_enabled)
      await load(data?.current_page || 1)
      setMessage('Đã cập nhật trạng thái.')
    })
  }

  const copy = item => run(async () => {
    if (!item.is_enabled || !['active', 'scheduled'].includes(item.status)
      || Date.parse(item.ends_at) <= Date.now() || item.remaining_uses === 0) {
      throw new Error('Mã chưa sẵn sàng để công bố.')
    }
    const benefit = item.discount_type === 'percent'
      ? `${Number(item.discount_value)}%` : money(item.discount_value)
    const lines = [
      '🎉 KHUYẾN MÃI NOSCAM.VN',
      `Mã: ${item.code}`,
      `Ưu đãi: ${item.scope === 'topup' ? 'Thưởng' : 'Giảm'} ${benefit}`,
      `Áp dụng: ${scopes[item.scope]}`,
      item.service_ids?.length ? `Chỉ áp dụng dịch vụ ID: ${item.service_ids.join(', ')}` : '',
      Number(item.min_amount) > 0
        ? `Đơn tối thiểu: ${money(item.min_amount)}`
        : 'Không yêu cầu giá trị đơn tối thiểu.',
      item.max_discount ? `Giảm tối đa: ${money(item.max_discount)}` : '',
      `Có hiệu lực đến: ${localTime(item.ends_at_vn)} (giờ Việt Nam)`,
      item.remaining_uses !== null
        ? `Còn ${item.remaining_uses} lượt sử dụng.` : '',
      `Mỗi khách: ${item.max_uses_per_user} lượt`,
      'Áp dụng khi còn lượt và đủ điều kiện.',
      'https://noscam.vn',
    ].filter(Boolean)
    await navigator.clipboard.writeText(lines.join('\n'))
    setMessage(`Đã sao chép thông báo mã ${item.code}.`)
  })

  const openHistory = (id, page = 1) => run(async () => {
    const response = await adminService.getPromotionCodeHistory(id, page)
    setHistory(payload(response))
    setHistoryId(id)
  })

  return <section className="space-y-3">
    <div className={card}>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="text-lg font-black text-slate-900">Mã khuyến mãi</h2>
          <p className="text-xs text-slate-500">Tự tạo mã, giới hạn lượt và thời gian áp dụng.</p>
        </div>
        <button className={primary} disabled={busy} onClick={() => {
          setEditing(null)
          setForm(blank())
          setShowForm(true)
        }}>+ Tạo mã</button>
      </div>
      <p className="mt-2 text-xs text-slate-500">
        Hiện chỉ kích hoạt được mã Social. Các phạm vi khác đang chờ tích hợp thanh toán.
      </p>
    </div>

    {error && <p role="alert" className="text-sm text-red-600">{error}</p>}
    {message && <p role="status" className="text-sm text-emerald-700">{message}</p>}

    {showForm && <form onSubmit={save} className={`${card} space-y-3`}>
      <h3 className="font-bold text-slate-900">{editing ? 'Chỉnh sửa mã' : 'Tạo mã mới'}</h3>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <Field label="Mã khuyến mãi">
          <input className={input} required minLength={3} maxLength={64}
            pattern="[A-Za-z0-9_-]{3,64}" value={form.code}
            disabled={!!editing?.uses}
            onChange={e => set('code', e.target.value.toUpperCase())}/>
        </Field>
        <Field label="Phạm vi">
          <select className={input} value={form.scope} disabled={!!editing?.uses}
            onChange={e => set('scope', e.target.value)}>
            {Object.entries(scopes).map(([k,v]) => <option key={k} value={k}>{v}</option>)}
          </select>
        </Field>
        <Field label="Loại ưu đãi">
          <select className={input} value={form.discount_type}
            onChange={e => set('discount_type', e.target.value)}>
            <option value="percent">Phần trăm (%)</option>
            <option value="fixed">Số tiền (VNĐ)</option>
          </select>
        </Field>
        {[
          ['discount_value', 'Mức ưu đãi', true, '0.0001'],
          ['min_amount', 'Giá trị tối thiểu (VNĐ)', true, '0'],
          ['max_discount', 'Ưu đãi tối đa (VNĐ)', false, '0.0001'],
          ['max_total_uses', 'Tổng lượt sử dụng', false, '1'],
          ['max_uses_per_user', 'Lượt mỗi khách', true, '1'],
        ].map(([key,label,required,min]) => <Field key={key} label={label}>
          <input className={input} type="number" min={min} required={required}
            step={key.includes('uses') ? '1' : '0.0001'}
            placeholder={required ? '' : 'Không giới hạn'}
            value={form[key]} onChange={e => set(key,e.target.value)}/>
        </Field>)}
        {form.scope === 'social' && <Field label="ID dịch vụ (bỏ trống = tất cả)">
          <input className={input} value={form.service_ids} placeholder="12, 15, 20"
            onChange={e => set('service_ids',e.target.value)}/>
        </Field>}
        {(!editing || (editing.duration_seconds != null && !editing.activated_at))
          ? <Field label="Thời hạn hiệu lực">
              <div className="grid grid-cols-2 gap-2">
                <input className={input} type="number" required min="1"
                  max={form.duration_unit === 'days' ? 365 : 8760}
                  step="1" value={form.duration_value}
                  onChange={e => set('duration_value', e.target.value)}/>
                <select className={input} value={form.duration_unit}
                  onChange={e => set('duration_unit', e.target.value)}>
                  <option value="hours">Giờ</option>
                  <option value="days">Ngày</option>
                </select>
              </div>
              <span className="text-xs text-slate-500">
                {editing
                  ? 'Tính từ lần bật mã đầu tiên.'
                  : form.scope === 'social'
                    ? 'Tự động kích hoạt và đếm ngược ngay khi tạo.'
                    : 'Chưa hỗ trợ kích hoạt phạm vi này.'}
              </span>
            </Field>
          : <p className="self-center text-xs text-slate-500">
              Thời hạn đã cố định, không tự gia hạn khi bật lại.
            </p>}
      </div>
      <div className="flex justify-end gap-2">
        <button type="button" className={secondary} disabled={busy} onClick={reset}>Hủy</button>
        <button className={primary} disabled={busy}>
          {busy ? 'Đang xử lý...' : editing ? 'Lưu mã'
            : form.scope === 'social' ? 'Tạo và kích hoạt' : 'Tạo mã'}
        </button>
      </div>
    </form>}

    {loading && <p className="text-sm text-slate-500">Đang tải...</p>}
    {!loading && data && !items.length && <p className={card}>Chưa có mã khuyến mãi.</p>}

    <div className="grid gap-3 xl:grid-cols-2">
      {items.map(item => <article key={item.id} className={`${card} min-w-0 space-y-2`}>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <span className="break-all font-black text-slate-900">{item.code}</span>
          <span className={`rounded-lg px-2 py-1 text-xs font-bold ${item.status === 'active' ? 'bg-blue-50 text-blue-700' : 'bg-slate-100 text-slate-600'}`}>
            {statuses[item.status] || item.status}
          </span>
        </div>
        <p className="break-words text-xs text-slate-500">{scopes[item.scope]}</p>
        <p className="text-xl font-black text-blue-700">
          {item.scope === 'topup' ? 'Thưởng ' : 'Giảm '}
          {item.discount_type === 'percent' ? `${Number(item.discount_value)}%` : money(item.discount_value)}
        </p>
        <p className="text-xs text-slate-500">
          Tối thiểu {money(item.min_amount)}
          {item.max_discount !== null && ` · Tối đa ${money(item.max_discount)}`}
        </p>
        <div className="rounded-xl border border-slate-100 bg-slate-50 p-2 text-xs">
          {item.duration_seconds != null && !item.activated_at
            ? <p>Hiệu lực {item.duration_seconds % 86400 === 0
                ? `${item.duration_seconds / 86400} ngày`
                : `${item.duration_seconds / 3600} giờ`} kể từ khi bật</p>
            : <p>Hết hạn: {localTime(item.ends_at_vn)}</p>}
          <p className="mt-1 font-bold text-blue-700"><Countdown item={item}/></p>
        </div>
        <div className="grid grid-cols-2 gap-2 text-xs">
          {[
            ['Lượt sử dụng', `${item.uses}/${item.max_total_uses ?? '∞'}`],
            ['Khách đã dùng', item.customers],
            ['Tổng giảm', money(item.discount_total)],
            ['Tổng thanh toán', money(item.paid_total)],
          ].map(([label,value]) => <div key={label} className="rounded-xl border border-slate-100 p-2">
            <p className="text-slate-500">{label}</p>
            <p className="break-all font-bold text-slate-900">{value}</p>
          </div>)}
        </div>
        <div className="grid grid-cols-3 gap-2">
          <button className={secondary} disabled={busy} onClick={() => edit(item)}>Sửa</button>
          <button className={secondary} disabled={busy} onClick={() => toggle(item)}>{item.is_enabled ? 'Tắt mã' : 'Bật mã'}</button>
          <button className={secondary} disabled={busy} onClick={() => openHistory(item.id)}>Lịch sử</button>
        </div>
        <button className={`${primary} w-full`} disabled={busy || !item.is_enabled || !['active','scheduled'].includes(item.status)}
          onClick={() => copy(item)}>Sao chép thông báo</button>
      </article>)}
    </div>

    <Pager data={data} busy={busy} onPage={page => run(() => load(page))}/>

    {history && <div className={`${card} space-y-3`}>
      <div className="flex items-center justify-between gap-2">
        <h3 className="font-bold">Lịch sử mã #{historyId}</h3>
        <button className={secondary} onClick={() => {setHistory(null); setHistoryId(null)}}>Đóng</button>
      </div>
      {!history.data?.length && <p className="text-sm text-slate-500">Chưa có lượt sử dụng.</p>}
      <div className="space-y-2">
        {history.data?.map(row => <div key={row.id} className="rounded-xl border border-slate-200 p-3 text-xs">
          <p className="font-bold">{row.customer_name || `Khách #${row.user_id}`} · {row.code_snapshot}</p>
          <p className="break-all text-slate-500">{row.customer_email}</p>
          <p>{row.reference_type} #{row.reference_id}</p>
          <p>{money(row.original_amount)} − {money(row.discount_amount)} = {money(row.paid_amount)}</p>
          {Number(row.bonus_amount) > 0 && <p>Tiền thưởng: {money(row.bonus_amount)}</p>}
          <p className="text-slate-500">{new Date(row.created_at).toLocaleString('vi-VN', {timeZone:'Asia/Ho_Chi_Minh'})}</p>
        </div>)}
      </div>
      <Pager data={history} busy={busy} onPage={page => openHistory(historyId,page)}/>
    </div>}
    <p className="text-xs text-slate-500">Thống kê tại thời điểm sử dụng mã, chưa trừ các khoản hoàn tiền.</p>
  </section>
}
