const timezone = 'Asia/Ho_Chi_Minh'

const dateFormatter = new Intl.DateTimeFormat('vi-VN', {
  timeZone: timezone,
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
})

const timeFormatter = new Intl.DateTimeFormat('vi-VN', {
  timeZone: timezone,
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
})

function parseDate(value) {
  if (!value) return null

  const date = new Date(value)

  return Number.isNaN(date.getTime()) ? null : date
}

export function vietnamDate(value) {
  const date = parseDate(value)
  return date ? dateFormatter.format(date) : ''
}

export function vietnamTime(value) {
  const date = parseDate(value)
  return date ? timeFormatter.format(date) : ''
}

export function vietnamDateTime(value) {
  const date = parseDate(value)

  return date
    ? `${timeFormatter.format(date)} - ${dateFormatter.format(date)}`
    : '—'
}

export function startsNewChatDay(messages, index) {
  const current = vietnamDate(messages[index]?.created_at)

  if (!current) return false
  if (index === 0) return true

  return current !== vietnamDate(messages[index - 1]?.created_at)
}
