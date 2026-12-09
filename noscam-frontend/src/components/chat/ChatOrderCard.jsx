import { Link } from 'react-router-dom'

const statuses = {
  pending: 'Chờ xử lý',
  processing: 'Đang xử lý',
  in_progress: 'Đang chạy',
  completed: 'Hoàn thành',
  partial: 'Hoàn thành một phần',
  cancelled: 'Đã hủy',
  failed: 'Thất bại',
  waiting_balance: 'Chờ xử lý',
}

function formatNumber(value) {
  if (value === null || value === undefined || value === '') {
    return '—'
  }

  const number = Number(value)

  return Number.isFinite(number)
    ? number.toLocaleString('vi-VN', {
        maximumFractionDigits: 2,
      })
    : '—'
}

export default function ChatOrderCard({
  order,
  admin = false,
  draft = false,
  onRemove,
  disabled = false,
  unavailable = false,
}) {
  if (!order || typeof order !== 'object') return null

  const id = Number(order.id)

  if (!Number.isSafeInteger(id) || id <= 0) return null

  return (
    <div
      data-chat-order-card={id}
      data-chat-order-draft={draft ? 'true' : 'false'}
      className="my-1 min-w-0 rounded-xl border border-blue-200 bg-white p-3 text-left text-xs text-slate-700 shadow-sm"
    >
      <div className="flex items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="text-[10px] font-semibold uppercase tracking-wide text-blue-600">
            {draft ? 'Đơn hàng đính kèm' : 'Thông tin đơn hàng'}
          </p>
          <p className="mt-1 break-all text-sm font-bold text-slate-900">
            {order.code}
          </p>
        </div>

        {draft && (
          <button
            type="button"
            disabled={disabled}
            onClick={onRemove}
            aria-label="Gỡ đơn hàng đính kèm"
            className="shrink-0 rounded-lg border border-slate-200 px-2 py-1 text-slate-500 hover:bg-slate-100 disabled:opacity-50"
          >
            Gỡ
          </button>
        )}
      </div>

      <p className="mt-2 break-words font-medium text-slate-800">
        {order.service_name || 'Dịch vụ mạng xã hội'}
      </p>

      <div className="mt-2 space-y-1 border-t border-slate-100 pt-2">
        <div className="flex justify-between gap-2">
          <span>Số lượng</span>
          <strong>{formatNumber(order.quantity)}</strong>
        </div>

        <div className="flex justify-between gap-2">
          <span>Giá đơn hàng</span>
          <strong>{formatNumber(order.sell_amount)}đ</strong>
        </div>

        <div className="flex justify-between gap-2">
          <span>Trạng thái</span>
          <strong className="text-right text-blue-700">
            {statuses[order.status] || 'Chưa xác định'}
          </strong>
        </div>
      </div>

      {!draft && (
        <>
          <p className="mt-2 text-[10px] leading-relaxed text-slate-500">
            Thông tin tại thời điểm gửi tin nhắn.
          </p>

          {unavailable ? (
            <p className="mt-2 text-slate-500">
              Đơn hàng không còn khả dụng.
            </p>
          ) : (
            <Link
              to={admin
                ? `/admin/social/orders?chat_order=${id}`
                : `/my-orders?order=${id}`}
              className="mt-2 block rounded-lg bg-blue-50 px-2 py-2 text-center font-bold text-blue-700 hover:bg-blue-100"
            >
              Xem chi tiết đơn hàng →
            </Link>
          )}
        </>
      )}
    </div>
  )
}
