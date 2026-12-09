export function customerOrderProgress(order) {
  const status = String(order?.status || '').toLowerCase()

  if (status === 'completed') return 100

  if ([
    'cancelled',
    'canceled',
    'failed',
    'pending'
  ].includes(status)) {
    return null
  }

  if (!['processing', 'in_progress', 'partial'].includes(status)) {
    return null
  }

  const quantity = Number(order?.quantity)
  const raw = order?.remains

  if (
    raw === null ||
    raw === undefined ||
    !['number', 'string'].includes(typeof raw) ||
    String(raw).trim() === ''
  ) {
    return null
  }

  const remains = Number(raw)

  if (
    !Number.isInteger(quantity) ||
    quantity <= 0 ||
    !Number.isInteger(remains) ||
    remains < 0 ||
    remains > quantity
  ) {
    return null
  }

  return Math.floor(
    ((quantity - remains) / quantity) * 100
  )
}

export function customerProgressLabel(order) {
  const progress = customerOrderProgress(order)

  if (progress !== null) {
    return `${progress}%`
  }

  const labels = {
    pending: 'Chờ xử lý',
    processing: 'Đang cập nhật tiến độ',
    in_progress: 'Đang cập nhật tiến độ',
    partial: 'Chưa có số liệu',
    cancelled: 'Đã hủy',
    canceled: 'Đã hủy',
    failed: 'Không thành công',
  }

  return labels[order?.status] || 'Chưa có số liệu'
}
