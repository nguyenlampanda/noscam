import AdminCustomOrders from '../../components/admin/social/AdminCustomOrders'
import { useEffect, useState } from 'react'
import AdminNav from '../../components/admin/AdminNav'
import SocialAdminNav from '../../components/admin/social/SocialAdminNav'
import PlatformIcon from '../../components/social/PlatformIcon'
import { adminService } from '../../services/adminService'

const labels = {
  sms: 'Gửi tin nhắn SMS',
  news: 'Lên báo',
}

const emptyForm = (platform = 'news') => ({
  platform,
  name: '',
  website_domain: '',
  description: '',
  cost_price: '0',
  sell_price: '',
  min_quantity: 1,
  max_quantity: 1,
  sort_order: 0,
  is_active: false,
})

const money = (value) =>
  Number(value || 0).toLocaleString('vi-VN', {
    maximumFractionDigits: 4,
  }) + 'đ'

const inputClass =
  'w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500'

const primaryClass =
  'rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700 disabled:opacity-50'

export default function AdminCustomServicesPage() {
  const [activeTab, setActiveTab] = useState('services')

  const [platform, setPlatform] = useState('news')
  const [services, setServices] = useState([])
  const [form, setForm] = useState(null)
  const [editing, setEditing] = useState(null)
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  async function load() {
    setLoading(true)
    try {
      const response = await adminService.getCustomServices()
      setServices(Array.isArray(response?.data) ? response.data : [])
    } catch (err) {
      setError(err.message || 'Không tải được dịch vụ.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    load()
  }, [])

  function openCreate() {
    setError('')
    setNotice('')
    setEditing(null)
    setForm(emptyForm(platform))
  }

  function openEdit(service) {
    setError('')
    setNotice('')
    setEditing(service.id)
    setForm({
      ...emptyForm(service.platform),
      ...service,
      is_active: Boolean(service.is_active),
    })
  }

  function update(key, value) {
    setForm((old) => ({ ...old, [key]: value }))
  }

  async function save(event) {
    event.preventDefault()
    if (busy || !form) return

    setBusy(true)
    setError('')
    setNotice('')

    const payload = {
      platform: form.platform,
      name: form.name.trim(),
      website_domain: form.platform === 'news'
        ? String(form.website_domain || '').trim()
        : null,
      description: form.description || '',
      cost_price: Number(form.cost_price),
      sell_price: Number(form.sell_price),
      min_quantity: form.platform === 'news'
        ? 1 : Number(form.min_quantity),
      max_quantity: form.platform === 'news'
        ? 1 : Number(form.max_quantity),
      sort_order: Number(form.sort_order),
      is_active: Boolean(form.is_active),
    }

    try {
      if (editing) {
        await adminService.updateCustomService(editing, payload)
      } else {
        await adminService.createCustomService(payload)
      }

      setNotice('Đã lưu dịch vụ thành công.')
      setForm(null)
      setEditing(null)
      await load()
    } catch (err) {
      setError(err.message || 'Không lưu được dịch vụ.')
    } finally {
      setBusy(false)
    }
  }

  async function remove(service) {
    if (busy) return
    if (!window.confirm(`Xóa dịch vụ "${service.name}"?`)) return

    setBusy(true)
    setError('')
    setNotice('')

    try {
      await adminService.deleteCustomService(service.id)
      setNotice('Đã xóa dịch vụ.')
      await load()
    } catch (err) {
      setError(err.message || 'Không xóa được dịch vụ.')
    } finally {
      setBusy(false)
    }
  }

  const filtered = services.filter(
    (service) => service.platform === platform
  )

  return (
    <div className="min-h-screen bg-slate-50">
      <AdminNav />

      <main className="admin-compact-v16 admin-business-compact-v14 mx-auto max-w-[1600px] px-3 py-6 sm:px-6">
        <h1 className="text-2xl font-black text-slate-950">
          Quản lý dịch vụ khác
        </h1>

        <p className="mt-1 text-sm text-slate-500">
          Quản lý dịch vụ độc lập với nhà cung cấp API.
        </p>

        <SocialAdminNav />

        <div className="mt-5 flex flex-wrap gap-2 rounded-2xl border border-slate-200 bg-white p-2">
          {[
            ['services', 'Quản lý dịch vụ'],
            ['orders', 'Quản lý đơn hàng'],
          ].map(([key, label]) => (
            <button
              type="button"
              key={key}
              disabled={busy}
              onClick={() => setActiveTab(key)}
              className={`rounded-xl px-4 py-3 text-sm font-bold transition ${
                activeTab === key
                  ? 'bg-blue-600 text-white'
                  : 'text-slate-600 hover:bg-slate-50'
              }`}
            >
              {label}
            </button>
          ))}
        </div>

        {activeTab === 'orders' ? (
          <AdminCustomOrders />
        ) : (
          <>


        <div className="mt-6 grid grid-cols-2 gap-3">
          {Object.entries(labels).map(([key, label]) => (
            <button
              type="button"
              key={key}
              onClick={() => {
                setPlatform(key)
                setForm(null)
                setEditing(null)
              }}
              disabled={busy}
              className={`flex items-center gap-3 rounded-2xl border p-4 text-left transition ${
                platform === key
                  ? 'border-blue-500 bg-blue-50'
                  : 'border-slate-200 bg-white'
              }`}
            >
              <PlatformIcon
                platform={key}
                className="h-9 w-9 shrink-0"
              />

              <div className="min-w-0">
                <div className="text-sm font-black text-slate-900">
                  {label}
                </div>

                <div className="text-xs text-slate-500">
                  {services.filter(s => s.platform === key).length}
                  {' dịch vụ'}
                </div>
              </div>
            </button>
          ))}
        </div>


        {error && (
          <div className="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-700">
            {error}
          </div>
        )}

        {notice && (
          <div className="mt-4 rounded-xl bg-green-50 p-3 text-sm text-green-700">
            {notice}
          </div>
        )}

        <section className="mt-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="font-black text-slate-900">
              {labels[platform]}
            </h2>

            <button
              type="button"
              className={primaryClass}
              disabled={busy}
              onClick={openCreate}
            >
              + Thêm dịch vụ
            </button>
          </div>

          {form && (
            <form
              onSubmit={save}
              className="mt-4 space-y-4 rounded-2xl border border-blue-100 bg-slate-50 p-4"
            >
              <h3 className="font-black text-slate-800">
                {editing ? 'Chỉnh sửa dịch vụ' : 'Thêm dịch vụ mới'}
              </h3>

              <label className="block space-y-1 text-sm font-semibold">
                <span>
                  {form.platform === 'news'
                    ? 'Tên báo / Gói đăng báo'
                    : 'Tên dịch vụ SMS'}
                </span>

                <input
                  className={inputClass}
                  required
                  maxLength={255}
                  value={form.name}
                  onChange={e => update('name', e.target.value)}
                />
              </label>

              {form.platform === 'news' && (
                <label className="block space-y-1 text-sm font-semibold">
                  <span>
                    Tên miền website
                    <span className="ml-1 text-red-500">*</span>
                  </span>

                  <input
                    className={inputClass}
                    required
                    maxLength={253}
                    placeholder="Ví dụ: abc.vn"
                    value={form.website_domain || ''}
                    onChange={e =>
                      update('website_domain', e.target.value)
                    }
                  />

                  <p className="text-xs font-normal text-slate-500">
                    Nhập tên miền chính thức của báo.
                    Ví dụ: abc.vn
                  </p>
                </label>
              )}

              <label className="block space-y-1 text-sm font-semibold">
                <span>Mô tả dịch vụ</span>

                <textarea
                  className={inputClass}
                  rows={5}
                  maxLength={20000}
                  value={form.description || ''}
                  onChange={e => update('description', e.target.value)}
                />
              </label>

              <div className="grid gap-3 sm:grid-cols-2">
                {[
                  ['cost_price', 'Giá vốn (VNĐ)'],
                  ['sell_price', 'Giá bán (VNĐ)'],
                ].map(([key, label]) => (
                  <label key={key} className="block space-y-1 text-sm font-semibold">
                    <span>{label}</span>

                    <input
                      className={inputClass}
                      type="number"
                      min={key === 'sell_price' ? '0.0001' : '0'}
                      max="1000000000"
                      step="0.0001"
                      required
                      value={form[key]}
                      onChange={e => update(key, e.target.value)}
                    />
                  </label>
                ))}
              </div>

              <div className="rounded-xl bg-emerald-50 p-3 text-sm font-bold text-emerald-700">
                Lợi nhuận dự kiến / đơn vị: {' '}
                {money(Number(form.sell_price) - Number(form.cost_price))}
              </div>

              {form.platform === 'sms' ? (
                <div className="grid grid-cols-2 gap-3">
                  {[
                    ['min_quantity', 'Số lượng tối thiểu'],
                    ['max_quantity', 'Số lượng tối đa'],
                  ].map(([key, label]) => (
                    <label key={key} className="block space-y-1 text-sm font-semibold">
                      <span>{label}</span>

                      <input
                        className={inputClass}
                        type="number"
                        min="1"
                        max="10000"
                        required
                        value={form[key]}
                        onChange={e => update(key, e.target.value)}
                      />
                    </label>
                  ))}
                </div>
              ) : (
                <div className="rounded-xl bg-blue-50 p-3 text-sm text-blue-700">
                  Số lượng cố định: 1 bài / đơn hàng.
                </div>
              )}

              <label className="block space-y-1 text-sm font-semibold">
                <span>Thứ tự hiển thị</span>

                <input
                  className={inputClass}
                  type="number"
                  min="0"
                  max="100000"
                  value={form.sort_order}
                  onChange={e => update('sort_order', e.target.value)}
                />
              </label>

              <label className="flex items-center gap-2 text-sm font-bold">
                <input
                  type="checkbox"
                  checked={form.is_active}
                  onChange={e => update('is_active', e.target.checked)}
                  className="h-4 w-4 accent-blue-600"
                />

                {form.platform === 'sms'
                  ? 'Hiển thị dịch vụ (chưa nhận đơn)'
                  : 'Mở bán dịch vụ'}
              </label>

              <div className="flex flex-wrap gap-2">
                <button
                  type="submit"
                  className={primaryClass}
                  disabled={busy}
                >
                  {busy ? 'Đang lưu...' : 'Lưu dịch vụ'}
                </button>

                <button
                  type="button"
                  disabled={busy}
                  onClick={() => setForm(null)}
                  className="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold"
                >
                  Hủy
                </button>
              </div>
            </form>
          )}

          {loading ? (
            <div className="py-10 text-center text-sm text-slate-400">
              Đang tải dịch vụ...
            </div>
          ) : filtered.length === 0 ? (
            <div className="py-10 text-center text-sm text-slate-400">
              Chưa có dịch vụ nào.
            </div>
          ) : (
            <div className="mt-4 overflow-x-auto">
              <table className="w-full min-w-[850px] text-left text-sm">
                <thead className="bg-slate-50 text-xs text-slate-500">
                  <tr>
                    {[
                      'Dịch vụ',
                      'Giá vốn',
                      'Giá bán',
                      'Lợi nhuận / đơn vị',
                      'Số lượng',
                      'Đơn hàng',
                      'Trạng thái',
                      'Thao tác',
                    ].map(label => (
                      <th key={label} className="p-3">
                        {label}
                      </th>
                    ))}
                  </tr>
                </thead>

                <tbody>
                  {filtered.map(service => (
                    <tr
                      key={service.id}
                      className="border-b border-slate-100"
                    >
                      <td className="p-3">
                        <div className="font-bold text-slate-900">
                          {service.name}
                        </div>

                        {service.website_domain && (
                          <div className="mt-1 break-all text-xs font-semibold text-blue-600">
                            {service.website_domain}
                          </div>
                        )}

                        <div className="text-xs text-slate-400">
                          {service.code}
                        </div>
                      </td>

                      <td className="p-3">
                        {money(service.cost_price)}
                      </td>

                      <td className="p-3 font-bold text-blue-600">
                        {money(service.sell_price)}
                      </td>

                      <td className="p-3 font-bold text-green-600">
                        {money(Number(service.sell_price) - Number(service.cost_price))}
                      </td>

                      <td className="p-3">
                        {service.platform === 'news'
                          ? '1'
                          : `${service.min_quantity} – ${service.max_quantity}`}
                      </td>

                      <td className="p-3">
                        {service.orders_count || 0}
                      </td>

                      <td className="p-3">
                        <span className={`rounded-full px-2 py-1 text-xs font-bold ${
                          service.is_active
                            ? 'bg-green-50 text-green-700'
                            : 'bg-slate-100 text-slate-500'
                        }`}>
                          {service.is_active
                            ? service.platform === 'sms'
                              ? 'Hiển thị'
                              : 'Đang bán'
                            : 'Đang ẩn'}
                        </span>
                      </td>

                      <td className="p-3">
                        <div className="flex gap-2">
                          <button
                            type="button"
                            disabled={busy}
                            onClick={() => openEdit(service)}
                            className="rounded-lg bg-blue-50 px-3 py-2 font-bold text-blue-700"
                          >
                            Sửa
                          </button>

                          <button
                            type="button"
                            disabled={busy}
                            onClick={() => remove(service)}
                            className="rounded-lg bg-red-50 px-3 py-2 font-bold text-red-700"
                          >
                            Xóa
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
          </>
        )}
      </main>
    </div>
  )
}
