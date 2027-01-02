import { useState } from 'react'
import { Link } from 'react-router-dom'
import apiClient from '../../services/apiClient'
import ResourceBrandIcon from '../ui/ResourceBrandIcon'
import { getCustomerToken } from '../../services/customerService'

const money = value => value == null ? 'Chưa định giá' : `${Number(value).toLocaleString('vi-VN')} ₫`
const labels = { available: 'Còn hàng', out_of_stock: 'Hết hàng', unavailable: 'Tạm ngừng mua' }

export default function ResourceCheckout({ service, blocked }) {
  const storageKey = `noscam-resource-checkout-${service.id}`
  const [key] = useState(() => {
    const value = sessionStorage.getItem(storageKey) || crypto.randomUUID()
    sessionStorage.setItem(storageKey, value)
    return value
  })
  const [email, setEmail] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [busy, setBusy] = useState(false)
  const [attempted, setAttempted] = useState(false)
  const [error, setError] = useState('')
  const [order, setOrder] = useState(null)
  const token = getCustomerToken()
  const available = service.availability === 'available' && !blocked
  async function submit(event) {
    event.preventDefault()
    if ((!available && !attempted) || busy || !confirmed || !token || order) return
    setBusy(true)
    setAttempted(true)
    setError('')
    try {
      const result = await apiClient.post('/digital/resources/checkout', {
        service_id: service.id, expected_price: Number(service.price_vnd), idempotency_key: key,
        ...(service.requires_email ? { email: email.trim() } : {}),
      }, { headers: { Authorization: `Bearer ${token}` } })
      if (!result?.data?.id) throw new Error('Chưa xác định kết quả, hãy kiểm tra lịch sử đơn.')
      setOrder(result.data)
      sessionStorage.removeItem(storageKey)
    } catch (err) {
      setError(`${err.message} Kiểm tra lịch sử đơn trước khi tạo đơn mới.`)
    } finally { setBusy(false) }
  }
  return <section className="mt-5 rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
    <div className="flex flex-wrap items-center justify-between gap-3">
      <div className="flex min-w-0 items-center gap-3"><ResourceBrandIcon category={service.category} name={service.name} size={58}/><h1 className="min-w-0 break-words text-xl font-bold text-slate-900 sm:text-2xl">{service.name}</h1></div>
      <span className={`rounded-md px-2 py-1 text-xs font-semibold ${available ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'}`}>{blocked ? 'Tạm ngừng mua' : labels[service.availability] || 'Tạm ngừng mua'}</span>
    </div>
    <div className="mt-4 flex flex-wrap items-baseline gap-3">
      <strong className="text-2xl text-blue-700">{money(service.price_vnd)}</strong>
      {service.official_vnd != null && <span className="text-sm text-slate-500">Giá chính hãng đã đối chiếu: {money(service.official_vnd)}</span>}
    </div>
    {service.description && <p className="mt-4 whitespace-pre-wrap text-sm text-slate-600">{service.description}</p>}
    {order ? <div role="status" className="mt-5 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-900">Đã tiếp nhận đơn #{order.id}. Theo dõi trạng thái và nhận hàng trong <Link className="font-bold underline" to="/my-digital-orders">Lịch sử đơn dịch vụ số</Link>.</div> : !available && !attempted ? <p className="mt-5 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">{service.availability === 'out_of_stock' ? 'Sản phẩm hiện hết hàng. Bạn có thể quay lại khi kho có hàng.' : 'Hiện chưa thể đặt mua sản phẩm này.'}</p> : !token ? <Link to="/login" className="mt-5 block rounded-xl bg-blue-600 px-4 py-3 text-center text-sm font-bold text-white">Đăng nhập để mua</Link> : <form onSubmit={submit} className="mt-5 space-y-4 border-t border-slate-100 pt-5">
      {service.requires_email && <label className="block text-sm font-medium text-slate-700">Email tài khoản nhận nâng cấp<input type="email" required maxLength={255} value={email} disabled={busy || attempted} onChange={e => setEmail(e.target.value)} className="mt-2 w-full rounded-xl border border-slate-200 p-3"/><span className="mt-1 block text-xs text-slate-500">Không nhập mật khẩu hoặc mã OTP.</span></label>}
      <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={confirmed} onChange={e => setConfirmed(e.target.checked)} disabled={busy}/><span>Tôi xác nhận mua 1 sản phẩm và thanh toán {money(service.price_vnd)} bằng ví NoScam.</span></label>
      {error && <p role="alert" className="break-words text-sm text-red-700">{error}</p>}
      <button type="submit" disabled={busy || !confirmed || (!available && !attempted)} className="w-full rounded-xl bg-blue-600 p-3 text-sm font-bold text-white disabled:opacity-50">{busy ? 'Đang xử lý…' : attempted ? 'Kiểm tra lại yêu cầu' : 'Thanh toán bằng ví'}</button>
      <Link className="block text-center text-sm text-blue-700 underline" to="/my-digital-orders">Kiểm tra lịch sử đơn</Link>
    </form>}
  </section>
}
