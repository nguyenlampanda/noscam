import { useCallback, useEffect, useState } from 'react'
import apiClient from '../../services/apiClient'
import ResourceBrandIcon from '../ui/ResourceBrandIcon'
import { resourceCategoryLabel } from '../../services/resourceBrands.mjs'
import { getAdminToken } from '../../services/adminService'

const endpoint = '/admin/digital/resources'
const auth = () => ({ headers: { Authorization: `Bearer ${getAdminToken()}` } })
const money = value => value == null ? '—' : `${Number(value).toLocaleString('vi-VN')} đ`
const field = 'min-h-10 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:outline-none'
const btn = 'rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold disabled:opacity-50'
export default function DigitalResourceCatalog() {
  const [open, setOpen] = useState(false)
  const [rows, setRows] = useState([])
  const [configured, setConfigured] = useState(false)
  const [search, setSearch] = useState('')
  const [category, setCategory] = useState('')
  const [availability, setAvailability] = useState('')
  const [categories, setCategories] = useState([])
  const [summary, setSummary] = useState(null)
  const [balance, setBalance] = useState(null)
  const [page, setPage] = useState(1)
  const [last, setLast] = useState(1)
  const [total, setTotal] = useState(0)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [editing, setEditing] = useState(null)
  const [form, setForm] = useState({})
  const load = useCallback(async () => {
    setBusy(true)
    setError('')
    try {
      const res = await apiClient.get(`${endpoint}?page=${page}&search=${encodeURIComponent(search)}&category=${encodeURIComponent(category)}&availability=${encodeURIComponent(availability)}`, auth())
      setRows(res.resources.data)
      setConfigured(res.configured)
      setCategories(res.categories ?? [])
      setSummary(res.summary ?? null)
      setLast(res.resources.last_page)
      setTotal(res.resources.total)
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }, [page, search, category, availability])

  useEffect(() => { if (open) load() }, [open, load])

  async function checkBalance() {
    setBusy(true)
    setError('')
    try {
      const res = await apiClient.get(`${endpoint}/balance`, auth())
      setBalance(res.balance)
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }
  async function sync() {
    setBusy(true)
    setError('')
    setMessage('')
    try {
      const res = await apiClient.post(`${endpoint}/sync`, {}, auth())
      setMessage(`Đã đồng bộ ${res.synced} sản phẩm.`)
      await load()
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }
  function edit(row) {
    setEditing(row.id)
    setForm({
      sell_vnd: row.sell_vnd ?? '',
      official_vnd: row.official_vnd ?? '',
      official_url: row.official_url ?? row.official_reference?.url ?? '',
      official_plan: row.official_plan ?? '',
      confirmed: false,
    })
    setError('')
  }
  async function publish(row) {
    if (!row.published && !window.confirm('Xác nhận bạn có quyền phân phối sản phẩm, đúng điều kiện giấy phép và giá bán. Sản phẩm sẽ hiện kể cả nếu hết hàng.')) return
    setBusy(true); setError(''); setMessage('')
    try {
      await apiClient.put(`${endpoint}/${row.id}/publication`, {published: !row.published, ...(!row.published ? {resale_authorized: true} : {})}, auth())
      setMessage(row.published ? 'Đã ẩn sản phẩm.' : 'Đã hiển thị sản phẩm.')
      await load()
    } catch (err) { setError(err.message) } finally { setBusy(false) }
  }
  async function save(event) {
    event.preventDefault()
    if (form.official_vnd && !form.confirmed) return
    setBusy(true)
    setError('')
    setMessage('')
    try {
      await apiClient.put(`${endpoint}/${editing}/pricing`, {
        sell_vnd: form.sell_vnd === '' ? null : Number(form.sell_vnd),
        official_vnd: form.official_vnd === '' ? null : Number(form.official_vnd),
        official_url: form.official_vnd ? form.official_url : null,
        official_plan: form.official_vnd ? form.official_plan : null,
        ...(form.official_vnd ? { official_confirmed: form.confirmed } : {}),
      }, auth())
      setEditing(null)
      setMessage('Đã lưu giá.')
      await load()
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }
  return (
    <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="text-lg font-bold text-slate-900">Kho tài nguyên TrungTamMMO</h2>
          <p className="text-sm text-slate-500">Giá nhập, giá chính hãng, giá bán và trạng thái hiển thị. Sản phẩm đã duyệt vẫn hiện khi hết hàng.</p>
        </div>
        <button type="button" className={btn} onClick={() => setOpen(v => !v)} aria-expanded={open}>{open ? 'Thu gọn' : 'Quản lý kho'}</button>
      </div>
      {open && <>
        {summary && <div className="flex flex-wrap gap-3 text-sm text-slate-600">
          <span>Toàn kho: <strong>{summary.total}</strong></span>
          <span>Còn hàng: <strong>{summary.available}</strong></span>
          <span>Tạm hết: <strong>{summary.total-summary.available}</strong></span>
          {summary.synced_at && <span>Đồng bộ: {summary.synced_at}</span>}
        </div>}
        <div className="flex flex-wrap items-center gap-2">
          <button className={btn} disabled={busy || !configured} onClick={checkBalance}>Kiểm tra ví nguồn</button>
          <span className={balance === 0 ? 'text-sm font-semibold text-red-700' : 'text-sm text-slate-600'}>{balance == null ? 'Chưa kiểm tra số dư' : money(balance)}</span>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <input aria-label="Tìm sản phẩm nguồn" placeholder="Tìm sản phẩm nguồn" className={`${field} sm:max-w-xs`} value={search} onChange={e => { setSearch(e.target.value); setPage(1) }}/>
          <select className={`${field} sm:max-w-48`} aria-label="Danh mục" value={category} onChange={e => { setCategory(e.target.value); setPage(1) }}>
            <option value="">Mọi danh mục</option>{categories.map(cat => <option key={cat} value={cat}>{cat}</option>)}
          </select>
          <select className={`${field} sm:max-w-40`} aria-label="Tồn kho" value={availability} onChange={e => { setAvailability(e.target.value); setPage(1) }}>
            <option value="">Mọi tồn kho</option><option value="available">Còn hàng</option><option value="unavailable">Tạm hết</option>
          </select>
          <button className={btn} onClick={load} disabled={busy}>Tải lại</button>
          <button className="rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white disabled:opacity-50" onClick={sync} disabled={busy || !configured}>Đồng bộ kho</button>
          <span className="text-sm text-slate-500">{total} sản phẩm</span>
        </div>
        {!configured && <p className="text-sm text-amber-800">Chưa cấu hình API Key nhà cung cấp trong backend.</p>}
        {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
        {message && <p role="status" className="text-sm text-emerald-700">{message}</p>}
        <div className="overflow-x-auto">
          <table className="w-full min-w-[800px] text-left text-sm">
            <thead className="border-b border-slate-200 text-xs font-semibold text-slate-500">
              <tr>{['Sản phẩm', 'Giá nhập', 'Chính hãng', 'Giá bán', 'Lãi gộp', 'Kho', ''].map((x,i) => <th key={i} className="p-3">{x}</th>)}</tr>
            </thead>
            <tbody>
              {rows.map(row => <tr key={row.id} className="border-b border-slate-100 align-top">
                <td className="max-w-64 p-3"><div className="flex items-start gap-2"><ResourceBrandIcon category={row.category} name={row.name} size={36}/><div className="min-w-0"><div className="break-words font-semibold text-slate-900">{row.name}</div><div className="break-all text-xs text-slate-500">{resourceCategoryLabel(row.category)} · {row.product_id}</div></div></div>
                  {row.review_reason && <p className="mt-1 text-xs text-amber-800">{row.review_reason}</p>}
                  {row.source_description && <details className="mt-1 text-xs text-slate-600"><summary className="cursor-pointer">Mô tả nguồn</summary><p className="max-h-48 overflow-auto whitespace-pre-wrap break-words">{row.source_description}</p></details>}
                </td>
                <td className="whitespace-nowrap p-3 font-semibold tabular-nums">{money(row.cost_vnd)}</td>
                <td className="max-w-60 p-3">
                  {row.official_vnd != null ? <><div className="font-semibold">{money(row.official_vnd)}</div><a className="text-xs text-blue-700 underline" href={row.official_url} target="_blank" rel="noreferrer">Nguồn giá đã nhập</a><div className="text-xs text-slate-500">{row.official_plan}</div></> :
                    <span className="text-xs text-slate-500">Chưa xác minh tương đương</span>}
                  {row.official_reference && <div className="mt-1 text-xs text-slate-600">
                    Tham khảo: {row.official_reference.plan} · {row.official_reference.price}
                    {row.official_reference.amount_vnd != null && <div className="mt-1 font-semibold text-slate-800">{row.official_reference.fx_rate ? '≈ ' : ''}{money(row.official_reference.amount_vnd)}</div>}
                    {row.official_reference.fx_rate && <a href={row.official_reference.fx_source} target="_blank" rel="noreferrer" className="text-blue-700 underline">Tỷ giá tham khảo {money(row.official_reference.fx_rate)}/USD · 02/01/2027</a>}
                    <div>{row.official_reference.terms}</div>
                    <a href={row.official_reference.url} target="_blank" rel="noreferrer" className="text-blue-700 underline">Hãng · {row.official_reference.checked_at}</a>
                  </div>}
                </td>
                <td className="whitespace-nowrap p-3">{money(row.sell_vnd)}</td>
                <td className={`whitespace-nowrap p-3 font-semibold ${Number(row.sell_vnd) < Number(row.cost_vnd) && row.sell_vnd != null ? 'text-red-700' : 'text-emerald-700'}`}>{row.sell_vnd == null ? '—' : money(Number(row.sell_vnd)-Number(row.cost_vnd))}</td>
                <td className="p-3">{row.available ? 'Còn hàng' : 'Tạm hết'}{row.stock != null && <div className="text-xs text-slate-500">{row.stock}</div>}</td>
                <td className="space-y-2 p-3"><button className={btn} onClick={() => edit(row)} disabled={busy}>Chỉnh giá</button><button className={btn} onClick={() => publish(row)} disabled={busy || (!row.published && (!!row.review_reason || row.sell_vnd == null || Number(row.sell_vnd) < Number(row.cost_vnd)))}>{row.published ? 'Ẩn sản phẩm' : 'Hiển thị'}</button><p className="text-xs text-slate-500">{row.published ? 'Đang hiển thị' : 'Chưa duyệt'}</p></td>
              </tr>)}
            </tbody>
          </table>
          {!rows.length && <p className="p-4 text-sm text-slate-500">{busy ? 'Đang tải...' : 'Chưa có sản phẩm phù hợp.'}</p>}
        </div>
        <div className="flex items-center gap-3 text-sm">
          <button className={btn} disabled={busy || page <= 1} onClick={() => setPage(v => v-1)}>Trước</button>{page}/{last}<button className={btn} disabled={busy || page >= last} onClick={() => setPage(v => v+1)}>Sau</button>
        </div>
        {editing !== null && <form onSubmit={save} className="space-y-3 rounded-xl border border-slate-200 p-4">
          <h3 className="font-semibold">Chỉnh giá · {rows.find(row => row.id === editing)?.name ?? editing}</h3>
          <label className="block text-sm">Giá bán (VND)<input className={field} type="number" min="1" max="1000000000000" step="1" value={form.sell_vnd} onChange={e => setForm(v => ({...v,sell_vnd:e.target.value}))}/></label>
          <label className="block text-sm">Giá chính hãng đã đối chiếu (VND)<input className={field} type="number" min="1" max="1000000000000" step="1" value={form.official_vnd} onChange={e => setForm(v => ({...v,official_vnd:e.target.value,confirmed:false}))}/></label>
          <label className="block text-sm">URL chính hãng<input className={field} type="url" required={!!form.official_vnd} value={form.official_url} onChange={e => setForm(v => ({...v,official_url:e.target.value,confirmed:false}))}/></label>
          <label className="block text-sm">Tên gói, khu vực, thời hạn và cách quy đổi (nếu có)<input className={field} required={!!form.official_vnd} maxLength={255} value={form.official_plan} onChange={e => setForm(v => ({...v,official_plan:e.target.value,confirmed:false}))}/></label>
          {form.official_vnd && <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={form.confirmed} onChange={e => setForm(v => ({...v,confirmed:e.target.checked}))}/>Tôi đã xác minh gói tương đương về thời hạn, quyền lợi và điều kiện thanh toán.</label>}
          <div className="flex gap-2"><button disabled={busy || (!!form.official_vnd && !form.confirmed)} className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-50">Lưu giá</button><button type="button" className={btn} onClick={() => setEditing(null)}>Hủy</button></div>
        </form>}
      </>}
    </section>
  )
}
