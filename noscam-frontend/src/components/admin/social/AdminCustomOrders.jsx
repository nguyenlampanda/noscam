import { useEffect, useRef, useState } from 'react'
import { adminService } from '../../../services/adminService'
import PlatformIcon from '../../social/PlatformIcon'

const statuses = {
  pending: 'Chờ xử lý',
  in_progress: 'Đang xử lý',
  completed: 'Hoàn thành',
  cancelled: 'Đã hủy',
}

const statusColors = {
  pending: 'bg-amber-50 text-amber-700',
  in_progress: 'bg-blue-50 text-blue-700',
  completed: 'bg-green-50 text-green-700',
  cancelled: 'bg-red-50 text-red-700',
}

const money = value =>
  Number(value || 0).toLocaleString('vi-VN', {
    maximumFractionDigits: 4,
  }) + 'đ'

const date = value =>
  value ? new Date(value).toLocaleString('vi-VN') : '—'

const inputClass =
  'w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500'

const buttonClass =
  'rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold disabled:opacity-40'

function statusLabel(order) {
  if (order.status !== 'cancelled') {
    return statuses[order.status] || order.status
  }

  const refunded = Number(order.refunded_amount || 0)
  const paid = Number(order.sell_amount || 0)

  if (paid > 0 && refunded >= paid) {
    return 'Đã hủy và hoàn tiền'
  }

  if (refunded > 0) {
    return 'Đã hủy - Hoàn một phần'
  }

  return order.platform === 'sms'
    ? 'Đã hủy - Chưa trừ ví'
    : 'Đã hủy - Chưa hoàn tiền'
}

export default function AdminCustomOrders() {
  const [platform, setPlatform] = useState('')
  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)

  const [orders, setOrders] = useState([])
  const [pagination, setPagination] = useState({
    total: 0,
    current_page: 1,
    last_page: 1,
  })

  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [selected, setSelected] = useState(null)
  const [nextStatus, setNextStatus] = useState('')
  const [note, setNote] = useState('')
  const [publishedUrl, setPublishedUrl] = useState('')

  const lock = useRef(false)

  useEffect(() => {
    let active = true

    setLoading(true)
    setError('')

    adminService.getCustomOrders({
      platform,
      status,
      search: query,
      page,
      per_page: 30,
    })
      .then(response => {
        if (!active) return

        if (!Array.isArray(response?.data)) {
          throw new Error('Dữ liệu đơn hàng không hợp lệ.')
        }

        setOrders(response.data)

        setPagination({
          total: Number(response.total || 0),
          current_page: Number(response.current_page || 1),
          last_page: Number(response.last_page || 1),
        })
      })
      .catch(err => {
        if (active) {
          setOrders([])
          setError(err.message || 'Không tải được đơn hàng.')
        }
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [platform, status, query, page, revision])

  function reload() {
    setRevision(value => value + 1)
  }

  function openAction(order, action) {
    if (busy) return

    setSelected(order)
    setNextStatus(action)
    setNote(order.admin_note || '')
    setPublishedUrl(order.published_url || '')
    setError('')
    setNotice('')
  }

  async function submitAction() {
    if (!selected || !nextStatus || lock.current) return

    if (
      selected.platform === 'news' &&
      nextStatus === 'completed'
    ) {
      try {
        const url = new URL(publishedUrl.trim())
        const domain = String(
          selected.website_domain || ''
        ).toLowerCase()
        const host = url.hostname.toLowerCase()

        if (
          !['http:', 'https:'].includes(url.protocol) ||
          url.username ||
          url.password ||
          !domain ||
          (
            host !== domain &&
            !host.endsWith('.' + domain)
          )
        ) {
          throw new Error('Invalid article URL')
        }
      } catch {
        setError(
          'Vui lòng nhập link bài báo hợp lệ thuộc tên miền ' +
          (selected.website_domain || 'đã đặt') + '.'
        )
        return
      }
    }

    lock.current = true
    setBusy(true)
    setError('')
    setNotice('')

    try {
      const response =
        await adminService.updateCustomOrderStatus(
          selected.id,
          {
            status: nextStatus,
            admin_note: note.trim(),
            ...(selected.platform === 'news' &&
                nextStatus === 'completed'
              ? { published_url: publishedUrl.trim() }
              : {}),
          }
        )

      setNotice(
        response?.message || 'Cập nhật đơn thành công.'
      )

      setSelected(null)
      setNextStatus('')
      reload()
    } catch (err) {
      setError(err.message || 'Không cập nhật được đơn.')
    } finally {
      lock.current = false
      setBusy(false)
    }
  }

  const refundAmount = selected
    ? Math.max(
        0,
        Number(selected.sell_amount || 0) -
        Number(selected.refunded_amount || 0)
      )
    : 0

  return (
    <section className="mt-5 space-y-4">
      <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="text-lg font-black text-slate-950">
              Quản lý đơn hàng dịch vụ khác
            </h2>

            <p className="mt-1 text-xs text-slate-500">
              {loading
                ? 'Đang tải đơn hàng...'
                : `${pagination.total} đơn hàng theo bộ lọc`}
            </p>
          </div>

          <button
            type="button"
            disabled={loading || busy}
            onClick={reload}
            className={buttonClass}
          >
            Tải lại
          </button>
        </div>

        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <input
            className={inputClass}
            placeholder="Mã đơn, SĐT, website, username..."
            value={search}
            maxLength={100}
            onChange={e => setSearch(e.target.value)}
            onKeyDown={e => {
              if (e.key === 'Enter') {
                setPage(1)
                setQuery(search.trim())
              }
            }}
          />

          <select
            className={inputClass}
            value={platform}
            onChange={e => {
              setPlatform(e.target.value)
              setPage(1)
            }}
          >
            <option value="">Tất cả dịch vụ</option>
            <option value="sms">SMS</option>
            <option value="news">Lên báo</option>
          </select>

          <select
            className={inputClass}
            value={status}
            onChange={e => {
              setStatus(e.target.value)
              setPage(1)
            }}
          >
            <option value="">Tất cả trạng thái</option>

            {Object.entries(statuses).map(([key, label]) => (
              <option key={key} value={key}>
                {label}
              </option>
            ))}
          </select>

          <button
            type="button"
            onClick={() => {
              setPage(1)
              setQuery(search.trim())
            }}
            className="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white"
          >
            Tìm kiếm
          </button>
        </div>
      </div>

      {error && (
        <div role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700">
          {error}
        </div>
      )}

      {notice && (
        <div role="status" className="rounded-xl bg-green-50 p-3 text-sm font-bold text-green-700">
          {notice}
        </div>
      )}

      <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        {loading ? (
          <div className="p-12 text-center text-sm text-slate-400">
            Đang tải đơn hàng...
          </div>
        ) : orders.length === 0 ? (
          <div className="p-12 text-center text-sm text-slate-400">
            {error ? 'Không tải được danh sách.' : 'Chưa có đơn hàng.'}
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[1250px] text-left text-sm">
              <thead className="bg-slate-50 text-xs text-slate-500">
                <tr>
                  {[
                    'Mã đơn / Thời gian',
                    'Khách hàng',
                    'Dịch vụ',
                    'SĐT / Zalo',
                    'Số lượng',
                    'Thanh toán',
                    'Giá vốn dự kiến',
                    'Lợi nhuận dự kiến',
                    'Đã hoàn',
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
                {orders.map(order => (
                  <tr key={order.id} className="border-t border-slate-100 align-top">
                    <td className="p-3">
                      <div className="font-bold text-blue-700">
                        {order.code}
                      </div>

                      <div className="mt-1 text-xs text-slate-400">
                        {date(order.created_at)}
                      </div>
                    </td>

                    <td className="p-3">
                      <div className="font-bold">
                        {order.user?.username || `#${order.user_id}`}
                      </div>

                      <div className="text-xs text-slate-500">
                        {order.user?.name}
                      </div>
                    </td>

                    <td className="p-3">
                      <div className="flex items-center gap-2">
                        <PlatformIcon
                          platform={order.platform}
                          className="h-7 w-7 shrink-0"
                        />

                        <div>
                          <div className="font-bold">
                            {order.service_name}
                          </div>

                          {order.website_domain && (
                            <div className="mt-1 break-all text-xs font-semibold text-blue-600">
                              {order.website_domain}
                            </div>
                          )}

                          <div className="text-xs text-slate-400">
                            {order.platform === 'news' ? 'Lên báo' : 'SMS'}
                          </div>
                        </div>
                      </div>
                    </td>

                    <td className="p-3 font-semibold">
                      <div>{order.target}</div>
                      {order.platform === 'sms' && (
                        <div className={`mt-1 text-[11px] font-bold ${
                          order.recipient_consent_at ? 'text-emerald-700' : 'text-amber-700'
                        }`}>
                          {order.recipient_consent_at ? 'Đã tick đồng ý' : 'Chưa tick đồng ý'}
                        </div>
                      )}
                    </td>

                    <td className="p-3">
                      {order.quantity}
                    </td>

                    <td className="p-3 font-bold text-blue-600">
                      {money(order.sell_amount)}
                    </td>

                    <td className="p-3">
                      {money(order.cost_amount)}
                    </td>

                    <td className="p-3 font-bold text-green-700">
                      {money(order.profit_amount)}
                    </td>

                    <td className="p-3 font-bold text-orange-600">
                      {money(order.refunded_amount)}
                    </td>

                    <td className="p-3">
                      <span className={`inline-block rounded-lg px-2 py-1 text-xs font-bold ${
                        statusColors[order.status] || 'bg-slate-100'
                      }`}>
                        {statusLabel(order)}
                      </span>

                      {order.published_url &&
                       /^https?:\/\//i.test(order.published_url) && (
                        <a
                          href={order.published_url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="mt-2 block max-w-[240px] break-all text-xs font-bold text-blue-600 hover:underline"
                        >
                          Xem bài báo đã đăng
                        </a>
                      )}

                      {order.admin_note && (
                        <p className="mt-2 max-w-[220px] whitespace-pre-wrap break-words text-xs text-slate-500">
                          {order.admin_note}
                        </p>
                      )}

                      {order.processor && (
                        <p className="mt-1 text-xs text-slate-400">
                          Xử lý: {order.processor.username}
                        </p>
                      )}
                    </td>

                    <td className="p-3">
                      <div className="flex min-w-[140px] flex-col gap-2">
                        {order.status === 'pending' && (
                          <button
                            type="button"
                            disabled={busy}
                            onClick={() => openAction(order, 'in_progress')}
                            className="rounded-lg bg-blue-50 px-3 py-2 text-xs font-bold text-blue-700"
                          >
                            {order.platform === 'sms'
                              ? 'Xác minh & kích hoạt'
                              : 'Tiếp nhận đơn'}
                          </button>
                        )}

                        {order.status === 'in_progress' && (
                          <button
                            type="button"
                            disabled={busy}
                            onClick={() => openAction(order, 'completed')}
                            className="rounded-lg bg-green-50 px-3 py-2 text-xs font-bold text-green-700"
                          >
                            Hoàn thành
                          </button>
                        )}

                        {['pending', 'in_progress'].includes(order.status) && (
                          <button
                            type="button"
                            disabled={busy}
                            onClick={() => openAction(order, 'cancelled')}
                            className="rounded-lg bg-red-50 px-3 py-2 text-xs font-bold text-red-700"
                          >
                            Hủy đơn
                          </button>
                        )}

                        {['completed', 'cancelled'].includes(order.status) && (
                          <span className="text-xs text-slate-400">
                            Đơn đã kết thúc
                          </span>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 p-4">
          <span className="text-sm text-slate-500">
            Trang {pagination.current_page}/{pagination.last_page}
          </span>

          <div className="flex gap-2">
            <button
              type="button"
              disabled={loading || page <= 1}
              onClick={() => setPage(value => value - 1)}
              className={buttonClass}
            >
              Trang trước
            </button>

            <button
              type="button"
              disabled={loading || page >= pagination.last_page}
              onClick={() => setPage(value => value + 1)}
              className={buttonClass}
            >
              Trang sau
            </button>
          </div>
        </div>
      </div>

      {selected && (
        <div className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/50 p-4">
          <div
            role="dialog"
            aria-modal="true"
            aria-label="Xác nhận cập nhật đơn"
            className="max-h-[90vh] w-full max-w-lg space-y-4 overflow-y-auto rounded-2xl bg-white p-5 shadow-xl"
          >
            <h3 className="text-lg font-black">
              {nextStatus === 'cancelled'
                ? 'Xác nhận hủy đơn'
                : 'Xác nhận cập nhật đơn'}
            </h3>

            <div className="space-y-2 rounded-xl bg-slate-50 p-4 text-sm">
              <p>Mã đơn: <strong>{selected.code}</strong></p>
              <p>Dịch vụ: {selected.service_name}</p>

              {selected.website_domain && (
                <p className="break-all">
                  Website: <strong>{selected.website_domain}</strong>
                </p>
              )}

              {selected.platform === 'sms' && (
                <p>
                  Đồng ý người nhận:{' '}
                  <strong>
                    {selected.recipient_consent_at ? 'Đã xác nhận' : 'Chưa xác nhận'}
                  </strong>
                </p>
              )}

              <p>Trạng thái mới: {statuses[nextStatus]}</p>

              {selected.platform === 'sms' &&
               nextStatus === 'in_progress' && (
                <p className="font-bold text-blue-700">
                  Hệ thống sẽ trừ ví khách hàng: {money(selected.sell_amount)}
                </p>
              )}

              {nextStatus === 'cancelled' && (
                <p className="font-bold text-red-600">
                  {selected.platform === 'sms' && selected.status === 'pending'
                    ? 'Đơn SMS đang chờ xử lý (chưa trừ ví): hủy không phát sinh hoàn tiền.'
                    : `Số tiền dự kiến hoàn: ${money(refundAmount)}`}
                </p>
              )}
            </div>

            {nextStatus === 'cancelled' && (
              <p className="text-sm text-red-600">
                Không thể khôi phục đơn sau khi hủy.
              </p>
            )}

            {selected.platform === 'news' &&
             nextStatus === 'completed' && (
              <label className="block space-y-2 text-sm font-bold">
                <span>
                  Link bài báo đã đăng
                  <span className="ml-1 text-red-500">*</span>
                </span>

                <input
                  type="url"
                  maxLength={2048}
                  value={publishedUrl}
                  disabled={busy}
                  onChange={e => setPublishedUrl(e.target.value)}
                  className={inputClass}
                  placeholder={
                    'https://' +
                    (selected.website_domain || 'abc.vn') +
                    '/bai-viet'
                  }
                />

                <p className="break-all text-xs font-normal text-slate-500">
                  Link phải thuộc tên miền {selected.website_domain}.
                </p>
              </label>
            )}

            <label className="block space-y-2 text-sm font-bold">
              <span>Ghi chú xử lý</span>

              <textarea
                rows={4}
                maxLength={5000}
                value={note}
                disabled={busy}
                onChange={e => setNote(e.target.value)}
                className={inputClass}
                placeholder="Nhập ghi chú..."
              />
            </label>

            {error && (
              <div className="rounded-xl bg-red-50 p-3 text-sm text-red-700">
                {error}
              </div>
            )}

            <div className="grid grid-cols-2 gap-3">
              <button
                type="button"
                disabled={busy}
                onClick={() => setSelected(null)}
                className={buttonClass}
              >
                Quay lại
              </button>

              <button
                type="button"
                disabled={busy}
                onClick={submitAction}
                className={`rounded-xl px-4 py-3 text-sm font-bold text-white disabled:opacity-50 ${
                  nextStatus === 'cancelled'
                    ? 'bg-red-600'
                    : 'bg-blue-600'
                }`}
              >
                {busy ? 'Đang xử lý...' : 'Xác nhận'}
              </button>
            </div>
          </div>
        </div>
      )}
    </section>
  )
}
