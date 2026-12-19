import { Link } from 'react-router-dom'

export default function AdminChatLink({
  customerId,
  socialOrderId,
  digitalOrderCode,
}) {
  const id = Number(customerId)

  if (!Number.isSafeInteger(id) || id <= 0) return null

  const params = new URLSearchParams({ customer: String(id) })

  if (socialOrderId) {
    params.set('social_order', String(socialOrderId))
  }

  if (digitalOrderCode) {
    params.set('digital_order', String(digitalOrderCode))
  }

  return (
    <Link
      to={`/admin/chat?${params.toString()}`}
      onClick={event => event.stopPropagation()}
      className="mt-1 inline-flex rounded-lg bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-100"
    >
      Nhắn tin
    </Link>
  )
}
