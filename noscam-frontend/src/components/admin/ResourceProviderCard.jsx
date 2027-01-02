import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import apiClient from '../../services/apiClient'
import { getAdminToken } from '../../services/adminService'

const endpoint = '/admin/digital/resources'
const auth = () => ({ headers: { Authorization: `Bearer ${getAdminToken()}` } })
const button = 'rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50'
const primary = 'rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50'
const money = value => `${Number(value).toLocaleString('vi-VN')}đ`

export default function ResourceProviderCard({ refreshing = false }) {
  const [data, setData] = useState(null)
  const [editing, setEditing] = useState(false)
  const [apiKey, setApiKey] = useState('')
  const [balance, setBalance] = useState(null)
  const [busy, setBusy] = useState('')
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')

  const load = useCallback(async () => {
    try {
      setData(await apiClient.get(`${endpoint}/configuration`, auth()))
    } catch {
      setError('Không tải được cấu hình TrungTamMMO. Kiểm tra backend và migration.')
    }
  }, [])

  useEffect(() => { if (!refreshing) load() }, [load, refreshing])

  async function run(action, task) {
    setBusy(action)
    setError('')
    setMessage('')
    try {
      await task()
      await load()
    } catch (err) {
      setError(err?.data?.message || err.message || 'Thao tác không thành công.')
    } finally {
      setBusy('')
    }
  }

  function save(event) {
    event.preventDefault()
    if (!apiKey.trim() || !data?.can_change_key) return
    const key = apiKey.trim()
    setApiKey('')
    run('save', async () => {
      const result = await apiClient.put(`${endpoint}/configuration`, { api_key: key }, auth())
      setBalance(result.balance)
      setEditing(false)
      setMessage('Đã xác minh và lưu API Key.')
    })
  }

  const metrics = [
    ['Số dư API', balance == null ? 'Chưa cập nhật' : money(balance), 'Ví TrungTamMMO'],
    ['Tỷ giá', '1', '1 VND → VND'],
    ['Hệ số giá', '×1', 'Giá nhập bằng VND'],
    ['Tài nguyên nguồn', data?.total ?? '—', data?.synced_at ? `Đồng bộ: ${data.synced_at}` : 'Chưa đồng bộ'],
    ['Đơn hàng', data?.orders ?? '—', data?.purchases_enabled ? 'Mua tự động đang bật' : 'Mua tự động đang tắt'],
  ]

  return (
    <section className="provider-row-v18 min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white">
      <div className="p-6">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-3">
              <h3 className="text-xl font-black text-slate-950">TrungTamMMO</h3>
              <span className={`rounded-full px-3 py-1 text-xs font-bold ${data?.configured ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}>{data ? data.configured ? 'Đã cấu hình' : 'Chưa cấu hình' : 'Đang kiểm tra'}</span>
            </div>
            <p className="mt-2 break-all text-sm text-slate-500">https://trungtammmo.vn/api/external/resources</p>
          </div>
          <button type="button" className={button} disabled={!!busy} onClick={() => { setEditing(v => !v); setApiKey('') }}>{editing ? 'Đóng' : 'Cấu hình'}</button>
        </div>

        <div className="provider-metrics-v18 mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
          {metrics.map(([label, value, note]) => <div key={label} className="min-w-0 rounded-2xl bg-slate-50 p-4"><div className="text-xs font-bold uppercase tracking-wide text-slate-400">{label}</div><div className="mt-1 break-words text-lg font-black text-slate-950">{value}</div><div className="mt-1 break-words text-xs text-slate-500">{note}</div></div>)}
        </div>

        <div className="mt-3 flex flex-wrap items-center gap-2">
          <button type="button" className={primary} disabled={!data?.configured || !!busy} onClick={() => run('test', async () => {
            const result = await apiClient.get(`${endpoint}/balance`, auth())
            setBalance(result.balance)
            setMessage('Kết nối TrungTamMMO thành công.')
          })}>{busy === 'test' ? 'Đang kiểm tra...' : 'Test kết nối'}</button>
          <button type="button" className={button} disabled={!data?.configured || !!busy} onClick={() => run('sync', async () => {
            const result = await apiClient.post(`${endpoint}/sync`, {}, auth())
            setMessage(`Đã đồng bộ ${result.synced} sản phẩm.`)
          })}>{busy === 'sync' ? 'Đang đồng bộ...' : 'Đồng bộ dịch vụ'}</button>
          <Link className={button} to="/admin/social/services?tab=resources">Quản lý kho</Link>
        </div>

        {editing && <form onSubmit={save} className="mt-4 space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
          <label className="block text-sm font-semibold text-slate-800" htmlFor="resource-provider-key">API Key TrungTamMMO</label>
          <input id="resource-provider-key" type="password" autoComplete="new-password" value={apiKey} maxLength={512} required disabled={!data?.can_change_key || !!busy} onChange={e => setApiKey(e.target.value)} placeholder={data?.configured ? 'Nhập key mới để thay thế' : 'Nhập API Key'} className="w-full max-w-2xl rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-2 focus:outline-blue-600 disabled:opacity-50" />
          <p className="text-xs text-slate-600">{data?.can_change_key ? 'Key được xác minh bằng API số dư và mã hóa khi lưu; không hiển thị lại.' : 'Cần tắt mua tự động và xử lý hết đơn đang chờ trước khi đổi key.'}</p>
          <button type="submit" className={primary} disabled={!data?.can_change_key || !apiKey.trim() || !!busy}>{busy === 'save' ? 'Đang xác minh...' : 'Xác minh và lưu'}</button>
        </form>}
        {error && <div role="alert" className="mt-3 text-sm font-semibold text-red-700">{error}</div>}
        {message && <div role="status" className="mt-3 text-sm font-semibold text-emerald-700">{message}</div>}
      </div>
    </section>
  )
}
