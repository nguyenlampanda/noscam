import AdminChatLink from '../../components/chat/AdminChatLink'
import DigitalOrderAttachments from '../../components/digital/DigitalOrderAttachments'
import NoScamSelect from '../../components/ui/NoScamSelect'
import { useNoScamUI } from '../../components/ui/NoScamUI'
import { useCallback, useEffect, useRef, useState } from 'react'
import AdminNav from '../../components/admin/AdminNav'
import apiClient from '../../services/apiClient'
import { getAdminToken } from '../../services/adminService'

const endpoint = '/admin/digital/orders'

const statusOptions = [
  ['', 'Tất cả trạng thái'],
  ['pending', 'Chờ xử lý'],
  ['processing', 'Đang xử lý'],
  ['in_progress', 'Đang thực hiện'],
  ['completed', 'Hoàn thành'],
  ['cancelled', 'Đã hủy'],
  ['rejected', 'Từ chối'],
  ['failed', 'Thất bại'],
]

const paymentOptions = [
  ['', 'Tất cả thanh toán'],
  ['unpaid', 'Chưa thanh toán'],
  ['pending', 'Đang chờ thanh toán'],
  ['paid', 'Đã thanh toán'],
  ['refunded', 'Đã hoàn tiền'],
]

function labelFor(options, value) {
  return options.find(([key]) => key === value)?.[1] || value || '—'
}

function OrderBadge({ value, payment = false }) {
  const tones = payment
    ? {
        paid: 'bg-emerald-100 text-emerald-800',
        unpaid: 'bg-amber-100 text-amber-800',
        pending: 'bg-yellow-100 text-yellow-800',
        refunded: 'bg-violet-100 text-violet-800',
      }
    : {
        pending: 'bg-amber-100 text-amber-800',
        processing: 'bg-blue-100 text-blue-800',
        in_progress: 'bg-sky-100 text-sky-800',
        completed: 'bg-emerald-100 text-emerald-800',
        cancelled: 'bg-slate-100 text-slate-700',
        rejected: 'bg-rose-100 text-rose-800',
        failed: 'bg-red-100 text-red-800',
      }

  const options = payment ? paymentOptions : statusOptions

  return (
    <span className={`inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold ${tones[value] || 'bg-slate-100 text-slate-700'}`}>
      {labelFor(options, value)}
    </span>
  )
}

function money(value) {
  if (value === null || value === undefined) return 'Chờ báo giá'
  return `${Number(value).toLocaleString('vi-VN')}đ`
}

function dateTime(value) {
  if (!value) return '—'
  const date = new Date(value)
  return Number.isNaN(date.getTime())
    ? '—'
    : date.toLocaleString('vi-VN')
}

function auth() {
  const token = getAdminToken()
  if (!token) throw new Error('Vui lòng đăng nhập Admin.')
  return {
    headers: {
      Authorization: `Bearer ${token}`,
    },
  }
}

function Field({ label, children }) {
  return (
    <div className="rounded-xl bg-slate-50 p-3">
      <div className="mb-1 text-xs font-semibold text-slate-500">
        {label}
      </div>
      <div className="break-words text-sm font-semibold text-slate-800">
        {children ?? '—'}
      </div>
    </div>
  )
}


// NOSCAM_ADMIN_ZALO_LINK_V1
function digitalOrderCode(id) {
  if (id === null || id === undefined || id === '') return '—'
  return `NSD-${String(id).padStart(6, '0')}`
}

function ZaloLink({ phone }) {
  const value = String(phone ?? '').trim()
  const digits = value.replace(/[^0-9]/g, '')
  const normalized = digits.startsWith('84') && digits.length === 11
    ? '0' + digits.slice(2)
    : digits

  if (!/^0[0-9]{9}$/.test(normalized)) {
    return <span className="text-slate-400">{value || '—'}</span>
  }

  return (
    <a
      href={`https://zalo.me/${normalized}`}
      target="_blank"
      rel="noopener noreferrer"
      title="Mở Zalo để tìm khách hàng"
      className="inline-flex items-center gap-1 font-bold text-blue-600 underline-offset-4 transition hover:text-blue-800 hover:underline"
    >
      {value}
      <span aria-hidden="true">↗</span>
    </a>
  )
}

export default function AdminDigitalOrdersPage() {
  const { confirm } = useNoScamUI()
  const [items, setItems] = useState([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [orderStats, setOrderStats] = useState(null)
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [payment, setPayment] = useState('')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [reload, setReload] = useState(0)
  const [selected, setSelected] = useState(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [detailError, setDetailError] = useState('')
  const [history, setHistory] = useState([])
  const [nextStatus, setNextStatus] = useState('')
  const [statusNote, setStatusNote] = useState('')
  const [savingStatus, setSavingStatus] = useState(false)
  const [bankPayments, setBankPayments] = useState([])
  const [bankReference, setBankReference] = useState('')
  const [bankNote, setBankNote] = useState('')
  const [confirmingBank, setConfirmingBank] = useState(false)
  const [bankError, setBankError] = useState('')
  const [bankSuccess, setBankSuccess] = useState('')
  const [statusError, setStatusError] = useState('')
  const [statusSuccess, setStatusSuccess] = useState('')
  const requestRef = useRef(0)
  const dialogRef = useRef(null)
  const closeRef = useRef(null)
  const triggerRef = useRef(null)

  useEffect(() => {
    const controller = new AbortController()

    async function fetchOrders() {
      try {
        const params = new URLSearchParams()
        params.set('page', String(page))
        if (search) params.set('search', search)
        if (status) params.set('status', status)
        if (payment) params.set('payment_status', payment)

        const response = await apiClient.get(
          `${endpoint}?${params.toString()}`,
          { ...auth(), signal: controller.signal },
        )

        if (controller.signal.aborted) return

        if (!Array.isArray(response?.data)) {
          throw new Error('Dữ liệu danh sách không hợp lệ.')
        }

        setItems(response.data)
        setLastPage(Number(response.last_page || 1))
        setTotal(Number(response.total || 0))
        setOrderStats(response.stats ?? null)
        setError('')
      } catch (err) {
        if (!controller.signal.aborted) {
          setError(err?.message || 'Không thể tải danh sách đơn.')
        }
      } finally {
        if (!controller.signal.aborted) {
          setLoading(false)
        }
      }
    }

    fetchOrders()

    return () => controller.abort()
  }, [page, search, status, payment, reload])

  function applySearch(event) {
    event.preventDefault()
    setLoading(true)
    setError('')
    setPage(1)
    setSearch(searchInput.trim())
    setReload(value => value + 1)
  }

  async function openDetail(id) {
    triggerRef.current = document.activeElement
    const requestId = ++requestRef.current
    setSelected({ id })
    setDetailLoading(true)
    setDetailError('')
    setHistory([])
    setBankPayments([])
    setNextStatus('')
    setStatusNote('')
    setStatusError('')
    setStatusSuccess('')
    setBankReference('')
    setBankNote('')
    setBankError('')
    setBankSuccess('')

    try {
      const response = await apiClient.get(
        `${endpoint}/${id}`,
        auth(),
      )
      if (requestId !== requestRef.current) return
      if (!response?.data || Array.isArray(response.data)) {
        throw new Error('Dữ liệu chi tiết đơn không hợp lệ.')
      }
      setSelected({
        ...response.data,
        resource_order_code: response.resource_order_code,
        resource_request_key: response.resource_request_key,
        quotes: Array.isArray(response.quotes) ? response.quotes : [],
      })
      setBankPayments(
        Array.isArray(response.payments) ? response.payments : []
      )
      setHistory(Array.isArray(response.history) ? response.history : [])
    } catch (err) {
      if (requestId !== requestRef.current) return
      setDetailError(err?.message || 'Không thể tải chi tiết đơn.')
    } finally {
      if (requestId === requestRef.current) {
        setDetailLoading(false)
      }
    }
  }

  async function reconcileResource() {
    if (!selected?.id || savingStatus) return
    const id = selected.id
    setSavingStatus(true)
    setStatusError('')
    try {
      await apiClient.post(`${endpoint}/${id}/reconcile-resource`, {}, auth())
      await openDetail(id)
      setReload(value => value + 1)
    } catch (err) { setStatusError(err.message) } finally { setSavingStatus(false) }
  }

  async function updateOrderStatus(event) {
    event.preventDefault()

    if (!selected?.id || !nextStatus || savingStatus) return

    const id = selected.id
    const requestId = requestRef.current

    setSavingStatus(true)
    setStatusError('')
    setStatusSuccess('')

    try {
      await apiClient.patch(
        `${endpoint}/${id}/status`,
        {
          status: nextStatus,
          note: statusNote.trim() || null,
        },
        auth(),
      )

      if (requestId !== requestRef.current) return

      const response = await apiClient.get(
        `${endpoint}/${id}`,
        auth(),
      )

      if (requestId !== requestRef.current) return

      if (!response?.data || Array.isArray(response.data)) {
        throw new Error('Không thể tải lại chi tiết đơn.')
      }

      setSelected({
        ...response.data,
        quotes: Array.isArray(response.quotes) ? response.quotes : [],
      })
      setBankPayments(
        Array.isArray(response.payments) ? response.payments : []
      )
      setHistory(Array.isArray(response.history) ? response.history : [])
      setNextStatus('')
      setStatusNote('')
      setStatusSuccess('Đã cập nhật trạng thái thành công.')
      setLoading(true)
      setError('')
      setReload(value => value + 1)
    } catch (err) {
      if (requestId !== requestRef.current) return
      setStatusError(err?.message || 'Không thể cập nhật trạng thái.')
    } finally {
      if (requestId === requestRef.current) {
        setSavingStatus(false)
      }
    }
  }

  async function confirmBankPayment(event) {
    event.preventDefault()

    if (!selected?.id || confirmingBank || savingStatus) return

    const reference = bankReference.trim().toUpperCase()

    if (!/^[A-Z0-9][A-Z0-9._-]*$/.test(reference)) {
      setBankError('Mã giao dịch chỉ được chứa chữ, số, dấu chấm, gạch dưới hoặc gạch ngang.')
      return
    }

    if (!await confirm(
      `Bạn đã kiểm tra sao kê và xác nhận nhận đủ ${money(selected.amount_vnd)} cho đơn #${selected.id}?`
    )) return

    const id = selected.id
    const requestId = requestRef.current

    setConfirmingBank(true)
    setBankError('')
    setBankSuccess('')

    let confirmed = false

    try {
      await apiClient.post(
        `${endpoint}/${id}/confirm-bank-payment`,
        {
          bank_reference: reference,
          note: bankNote.trim() || null,
        },
        auth(),
      )

      confirmed = true

      const response = await apiClient.get(
        `${endpoint}/${id}`,
        auth(),
      )

      if (requestId !== requestRef.current) return

      setSelected({
        ...response.data,
        quotes: Array.isArray(response.quotes) ? response.quotes : [],
      })
      setBankPayments(
        Array.isArray(response.payments) ? response.payments : []
      )
      setHistory(Array.isArray(response.history) ? response.history : [])
      setBankReference('')
      setBankNote('')
      setBankSuccess('Đã xác nhận thanh toán chuyển khoản thành công.')
      setLoading(true)
      setError('')
      setReload(value => value + 1)
    } catch (err) {
      if (requestId !== requestRef.current) return

      setBankError(
        confirmed
          ? 'Đã gửi xác nhận thành công nhưng chưa tải lại được đơn. Hãy làm mới để kiểm tra, không xác nhận lần nữa.'
          : err?.message || 'Không thể xác nhận chuyển khoản.',
      )
    } finally {
      setConfirmingBank(false)
    }
  }

  const closeDetail = useCallback(() => {
    if (confirmingBank || savingStatus) return
    requestRef.current += 1
    setSelected(null)
    setBankPayments([])
    setDetailError('')
    setDetailLoading(false)
    setHistory([])
    setStatusError('')
    setStatusSuccess('')
    triggerRef.current?.focus?.()
  }, [confirmingBank, savingStatus])

  const isDetailOpen = Boolean(selected)

  useEffect(() => {
    if (!isDetailOpen) return

    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    closeRef.current?.focus()

    function onKeyDown(event) {
      if (event.key === 'Escape') {
        event.preventDefault()
        closeDetail()
        return
      }

      if (event.key !== 'Tab') return

      const focusable = dialogRef.current?.querySelectorAll(
        'button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
      )
      if (!focusable?.length) return

      const first = focusable[0]
      const last = focusable[focusable.length - 1]

      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
      }
    }

    document.addEventListener('keydown', onKeyDown)
    return () => {
      document.body.style.overflow = previousOverflow
      document.removeEventListener('keydown', onKeyDown)
    }
  }, [isDetailOpen, closeDetail])

  return (
    <div className="min-h-screen bg-slate-50">
      

      <main className="admin-compact-v16 admin-business-compact-v14 space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            
            <p className="mt-1 text-sm text-slate-500">
              
            </p>
          </div>
          
        </div>

        <section
          aria-label="Thống kê đơn dịch vụ số"
          className="grid grid-cols-2 gap-3 lg:grid-cols-4"
        >
          {[
            ['Tổng đơn hàng', 'total', 'border-slate-200 bg-slate-100 text-slate-800'],
            ['Chờ xử lý', 'pending', 'border-amber-200 bg-amber-50 text-amber-800'],
            ['Đang xử lý', 'processing', 'border-blue-200 bg-blue-50 text-blue-800'],
            ['Hoàn thành', 'completed', 'border-emerald-200 bg-emerald-50 text-emerald-800'],
          ].map(([label, key, tone]) => (
            <div
              key={key}
              className={`rounded-2xl border p-4 shadow-sm sm:p-5 ${tone}`}
            >
              <p className="text-xs font-bold sm:text-sm">{label}</p>
              <p className="mt-3 text-2xl font-black sm:text-3xl">
                {loading || !orderStats
                  ? '—'
                  : Number(orderStats[key] || 0).toLocaleString('vi-VN')}
              </p>
            </div>
          ))}
        </section>

        <form onSubmit={applySearch} className="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 md:grid-cols-[1fr_auto]">
          <input
            value={searchInput}
            onChange={event => setSearchInput(event.target.value)}
            placeholder="Tìm mã đơn, tên khách hàng hoặc dịch vụ..."
            className="min-w-0 rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-blue-500"
          />
          <button
            type="submit"
            className="rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white hover:bg-blue-700"
          >
            Tìm kiếm
          </button>
          <NoScamSelect
            value={status}
            onChange={event => {
              setLoading(true)
              setError('')
              setPage(1)
              setStatus(event.target.value)
            }}
            className="rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm"
          >
            {statusOptions.map(([value, label]) => (
              <option key={value} value={value}>{label}</option>
            ))}
          </NoScamSelect>
          <NoScamSelect
            value={payment}
            onChange={event => {
              setLoading(true)
              setError('')
              setPage(1)
              setPayment(event.target.value)
            }}
            className="rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm"
          >
            {paymentOptions.map(([value, label]) => (
              <option key={value} value={value}>{label}</option>
            ))}
          </NoScamSelect>
        </form>

        <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
          <div className="border-b border-slate-100 px-5 py-4 text-sm font-bold text-slate-700">
            Danh sách đơn ({total.toLocaleString('vi-VN')})
          </div>

          {error && (
            <p role="alert" className="m-5 rounded-xl bg-red-50 p-4 text-sm text-red-700">
              {error}
            </p>
          )}

          {loading ? (
            <p className="p-8 text-center text-sm text-slate-500">
              Đang tải đơn hàng...
            </p>
          ) : items.length === 0 ? (
            <p className="p-8 text-center text-sm text-slate-500">
              Không có đơn hàng phù hợp.
            </p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full min-w-[800px] text-left text-sm">
                <thead className="bg-slate-50 text-xs text-slate-500">
                  <tr>
                    {['Mã đơn', 'Khách hàng', 'Zalo', 'Dịch vụ', 'Giá', 'Xử lý', 'Thanh toán', 'Ngày tạo', ''].map(label => (
                      <th key={label} className="px-4 py-3 font-bold">
                        {label}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {items.map(item => (
                    <tr key={item.id} className="hover:bg-slate-50">
                      <td className="px-4 py-4 font-bold">{digitalOrderCode(item.id)}</td>
                      <td className="px-4 py-4">{item.user?.username ||
                          item.guest_name ||
                          (item.user_id ? `#${item.user_id}` : 'Khách vãng lai')}
                        <div>
                          <AdminChatLink
                            customerId={item.user_id ?? item.user?.id}
                            digitalOrderCode={digitalOrderCode(item.id)}
                          />
                        </div>
                      </td>
                       <td className="px-4 py-4 whitespace-nowrap">
                         <ZaloLink phone={item.request_data?.zalo_phone || item.request_data?.zalo} />
                       </td>
                      <td className="px-4 py-4">{item.service?.name || '—'}</td>
                      <td className="px-4 py-4">{money(item.amount_vnd)}</td>
                      <td className="px-4 py-4"><OrderBadge value={item.status} /></td>
                      <td className="px-4 py-4"><OrderBadge value={item.payment_status} payment /></td>
                      <td className="px-4 py-4">{dateTime(item.created_at)}</td>
                      <td className="px-4 py-4">
                        <button
                          type="button"
                          onClick={() => openDetail(item.id)}
                          className="whitespace-nowrap font-bold text-blue-600 hover:underline"
                        >
                          Xem chi tiết
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>

        <div className="flex items-center justify-between gap-4">
          <span className="text-sm text-slate-500">
            Trang {page}/{lastPage}
          </span>
          <div className="flex gap-2">
            <button
              type="button"
              disabled={loading || page <= 1}
              onClick={() => {
                setLoading(true)
                setError('')
                setPage(value => value - 1)
              }}
              className="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold disabled:opacity-40"
            >
              Trước
            </button>
            <button
              type="button"
              disabled={loading || page >= lastPage}
              onClick={() => {
                setLoading(true)
                setError('')
                setPage(value => value + 1)
              }}
              className="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold disabled:opacity-40"
            >
              Sau
            </button>
          </div>
        </div>
      </main>

      {selected && (
        <div
          className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-4"
          onMouseDown={event => {
            if (event.target === event.currentTarget) closeDetail()
          }}
        >
          <div
            ref={dialogRef}
            role="dialog"
            aria-modal="true"
            aria-labelledby="digital-order-dialog-title"
            className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-7"
          >
            <div className="mb-5 flex items-start justify-between gap-3">
              <div>
                <h2
                  id="digital-order-dialog-title"
                  className="text-xl font-black text-slate-950"
                >
                  Chi tiết đơn {digitalOrderCode(selected.id)}
                </h2>
                <p className="mt-1 text-xs text-slate-500">
                  Thông tin yêu cầu dịch vụ số
                </p>
              </div>
              <button
                ref={closeRef}
                type="button"
                onClick={closeDetail}
                aria-label="Đóng chi tiết"
                className="rounded-xl bg-slate-100 px-3 py-2 text-sm font-bold hover:bg-slate-200"
              >
                Đóng
              </button>
            </div>

            {detailLoading ? (
              <p className="py-8 text-center text-sm text-slate-500">
                Đang tải chi tiết...
              </p>
            ) : detailError ? (
              <p role="alert" className="rounded-xl bg-red-50 p-4 text-sm text-red-700">
                {detailError}
              </p>
            ) : (
              <div className="space-y-5">
                <div className="grid gap-3 sm:grid-cols-2">
                  <Field label="Khách hàng">
                    {selected.user?.username ||
                      selected.guest_name ||
                      (selected.user_id
                        ? `#${selected.user_id}`
                        : 'Khách vãng lai')}
                  </Field>
                  {!selected.user_id && (
                    <>
                      <Field label="Loại khách">Khách không đăng nhập</Field>
                      <Field label="Số điện thoại">
                        {selected.guest_phone || '—'}
                      </Field>
                      <Field label="Email">
                        {selected.guest_email || 'Không cung cấp'}
                      </Field>
                    </>
                  )}
                  <Field label="Số Zalo">
                    <ZaloLink
                      phone={
                        selected.request_data?.zalo_phone ||
                        selected.request_data?.zalo
                      }
                    />
                  </Field>
                  <Field label="Dịch vụ">{selected.service?.name}</Field>
                  <Field label="Trạng thái xử lý">
                    {labelFor(statusOptions, selected.status)}
                  </Field>
                  <Field label="Thanh toán">
                    {labelFor(paymentOptions, selected.payment_status)}
                  </Field>
                  <Field label="Giá">{money(selected.amount_vnd)}</Field>
                  <Field label="Ngày tạo">{dateTime(selected.created_at)}</Field>
                </div>

                <div>
                  <h3 className="mb-3 font-black text-slate-900">
                    Thông tin khách gửi
                  </h3>
                  <div className="grid gap-3">
                    {Object.entries(selected.request_data || {}).length ? (
                      Object.entries(selected.request_data)
                        .filter(([key]) => key !== '_attachments')
                        .map(([key, value]) => (
                        <Field key={key} label={key === 'zalo_phone' ? 'Số Zalo' : key}>
                          {key === 'zalo_phone' ? (
                            <ZaloLink phone={value} />
                          ) : typeof value === 'object' ? (
                            JSON.stringify(value)
                          ) : (
                            String(value ?? '—')
                          )}
                        </Field>
                      ))
                    ) : (
                      <p className="text-sm text-slate-500">
                        Không có thông tin bổ sung.
                      </p>
                    )}
                  </div>
                </div>

                <DigitalOrderAttachments
                  key={`admin-${selected.id}`}
                  order={selected}
                  admin
                  token={getAdminToken()}
                />

                <Field label="Ghi chú khách hàng">
                  {selected.customer_note || 'Không có'}
                </Field>

                <section className="rounded-2xl border border-emerald-200 bg-emerald-50/50 p-4">
                  <h3 className="mb-2 font-black text-slate-900">
                    Xác nhận thanh toán ngân hàng
                  </h3>

                  <p className="mb-4 text-sm text-slate-600">
                    Chỉ xác nhận sau khi đã kiểm tra giao dịch thực tế trong sao kê ngân hàng.
                    Không xác nhận dựa trên ảnh chuyển khoản của khách.
                  </p>

                  {selected.payment_status === 'paid' ? (
                    <p className="rounded-xl bg-white p-3 text-sm font-bold text-emerald-700">
                      Đơn hàng đã được thanh toán.
                    </p>
                  ) : (
                    selected.payment_status === 'unpaid' &&
                    ['pending', 'processing'].includes(selected.status) &&
                    selected.amount_vnd != null &&
                    Number.isSafeInteger(Number(selected.amount_vnd)) &&
                    Number(selected.amount_vnd) > 0 &&
                    (
                      selected.pricing_type !== 'quote' ||
                      selected.quotes?.some?.(
                        quote =>
                          quote.status === 'accepted' &&
                          Number(quote.amount_vnd) === Number(selected.amount_vnd)
                      )
                    ) && (
                      <form onSubmit={confirmBankPayment} className="space-y-3">
                        <label className="block text-sm font-semibold text-slate-700">
                          Mã giao dịch ngân hàng
                          <input
                            value={bankReference}
                            onChange={event => setBankReference(event.target.value)}
                            required
                            maxLength={255}
                            disabled={confirmingBank}
                            placeholder="Nhập mã giao dịch trên sao kê"
                            className="mt-1 w-full rounded-xl border border-slate-200 bg-white p-3 text-sm"
                          />
                        </label>

                        <label className="block text-sm font-semibold text-slate-700">
                          Ghi chú đối soát
                          <textarea
                            value={bankNote}
                            onChange={event => setBankNote(event.target.value)}
                            maxLength={5000}
                            rows={2}
                            disabled={confirmingBank}
                            className="mt-1 w-full rounded-xl border border-slate-200 bg-white p-3 text-sm"
                          />
                        </label>

                        <p className="text-sm font-bold text-slate-800">
                          Số tiền cần đối soát: {money(selected.amount_vnd)}
                        </p>

                        <button
                          type="submit"
                          disabled={confirmingBank || savingStatus || !bankReference.trim()}
                          className="rounded-xl bg-emerald-600 px-5 py-3 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-50"
                        >
                          {confirmingBank
                            ? 'Đang xác nhận...'
                            : 'Xác nhận đã nhận chuyển khoản'}
                        </button>
                      </form>
                    )
                  )}

                  {bankError && (
                    <p role="alert" className="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700">
                      {bankError}
                    </p>
                  )}

                  {bankSuccess && (
                    <p role="status" className="mt-3 rounded-xl bg-white p-3 text-sm font-bold text-emerald-700">
                      {bankSuccess}
                    </p>
                  )}
                </section>

                <section className="rounded-2xl border border-blue-100 bg-blue-50/40 p-4">
                  <h3 className="mb-3 font-black text-slate-900">
                    Cập nhật trạng thái
                  </h3>

                  {selected.provider_resource_id ? (<div className="space-y-2 text-sm text-slate-600"><p>Đơn tài nguyên · Trạng thái nguồn: {selected.resource_state}. Chỉ đối soát theo kết quả nguồn.</p>{selected.resource_order_code && <p>Mã nguồn: {selected.resource_order_code}</p>}{selected.resource_request_key && <p className="break-all">Mã đối soát: {selected.resource_request_key}</p>}{['submitting','unknown','processing'].includes(selected.resource_state) && <button type="button" disabled={savingStatus} onClick={reconcileResource} className="rounded-lg border border-blue-200 bg-white px-3 py-2 font-semibold text-blue-700 disabled:opacity-50">{savingStatus ? 'Đang đối soát…' : 'Đối soát với nguồn'}</button>}</div>) : ['pending', 'processing'].includes(selected.status) ? (
                    <form onSubmit={updateOrderStatus} className="space-y-3">
                      <label className="block text-sm font-semibold text-slate-700">
                        Trạng thái mới
                        <NoScamSelect
                          value={nextStatus}
                          onChange={event => setNextStatus(event.target.value)}
                          disabled={savingStatus}
                          required
                          className="mt-1 w-full rounded-xl border border-slate-200 bg-white p-3 text-sm"
                        >
                          <option value="">Chọn trạng thái</option>
                          {selected.status === 'pending' && (
                            <option value="processing">Đang xử lý</option>
                          )}
                          {selected.status === 'processing' &&
                            selected.payment_status === 'paid' && (
                              <option value="completed">Hoàn thành</option>
                            )}
                          <option value="cancelled">Đã hủy</option>
                        </NoScamSelect>
                      </label>

                      <label className="block text-sm font-semibold text-slate-700">
                        Ghi chú xử lý
                        <textarea
                          value={statusNote}
                          onChange={event => setStatusNote(event.target.value)}
                          maxLength={2000}
                          rows={3}
                          disabled={savingStatus}
                          placeholder="Nhập ghi chú nếu cần..."
                          className="mt-1 w-full rounded-xl border border-slate-200 bg-white p-3 text-sm"
                        />
                      </label>

                      <button
                        type="submit"
                        disabled={savingStatus || !nextStatus}
                        className="rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                      >
                        {savingStatus ? 'Đang lưu...' : 'Lưu trạng thái'}
                      </button>
                    </form>
                  ) : (
                    <p className="text-sm text-slate-600">
                      Đơn này không còn trạng thái xử lý có thể cập nhật.
                    </p>
                  )}

                  {statusError && (
                    <p role="alert" className="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700">
                      {statusError}
                    </p>
                  )}

                  {statusSuccess && (
                    <p role="status" className="mt-3 rounded-xl bg-green-50 p-3 text-sm text-green-700">
                      {statusSuccess}
                    </p>
                  )}
                </section>

                <section>
                  <h3 className="mb-3 font-black text-slate-900">
                    Lịch sử thanh toán ngân hàng ({bankPayments.length})
                  </h3>

                  {bankPayments.length === 0 ? (
                    <p className="rounded-xl bg-slate-50 p-4 text-sm text-slate-500">
                      Chưa có chuyển khoản ngân hàng được xác nhận.
                    </p>
                  ) : (
                    <div className="space-y-3">
                      {bankPayments.map(payment => (
                        <div
                          key={payment.id}
                          className="rounded-xl border border-emerald-200 bg-emerald-50/40 p-4 text-sm"
                        >
                          <p className="font-bold text-slate-900">
                            {money(payment.amount_vnd)} — {payment.status}
                          </p>
                          <p className="mt-1 break-all text-slate-700">
                            Mã giao dịch: {payment.bank_reference}
                          </p>
                          <p className="mt-1 text-slate-600">
                            Xác nhận bởi: {payment.confirmed_by_username || 'Admin'}
                          </p>
                          <p className="mt-1 text-slate-600">
                            Thời gian: {dateTime(payment.confirmed_at)}
                          </p>
                          {payment.note && (
                            <p className="mt-2 whitespace-pre-wrap break-words text-slate-700">
                              {payment.note}
                            </p>
                          )}
                        </div>
                      ))}
                    </div>
                  )}
                </section>

                <section>
                  <h3 className="mb-3 font-black text-slate-900">
                    Lịch sử xử lý ({history.length})
                  </h3>

                  {history.length === 0 ? (
                    <p className="rounded-xl bg-slate-50 p-4 text-sm text-slate-500">
                      Chưa có lịch sử thay đổi trạng thái.
                    </p>
                  ) : (
                    <div className="space-y-3">
                      {history.map(entry => (
                        <div
                          key={entry.id}
                          className="rounded-xl border border-slate-200 p-4 text-sm"
                        >
                          <p className="font-bold text-slate-800">
                            {labelFor(statusOptions, entry.old_status)}
                            {' → '}
                            {labelFor(statusOptions, entry.new_status)}
                          </p>
                          <p className="mt-1 text-slate-500">
                            {entry.admin_username || 'Admin'}
                            {' · '}
                            {dateTime(entry.created_at)}
                          </p>
                          {entry.note && (
                            <p className="mt-2 whitespace-pre-wrap break-words text-slate-700">
                              {entry.note}
                            </p>
                          )}
                        </div>
                      ))}
                    </div>
                  )}
                </section>
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  )
}
