import {
  vietnamDate,
  vietnamTime,
  vietnamDateTime,
} from '../../utils/vietnamDateTime'

export function ChatDayDivider({ value }) {
  const date = vietnamDate(value)

  if (!date) return null

  return (
    <div className="my-3 flex items-center gap-3">
      <div className="h-px flex-1 bg-slate-200" />
      <span className="rounded-full bg-slate-200/70 px-3 py-1 text-[11px] font-semibold text-slate-600">
        {date}
      </span>
      <div className="h-px flex-1 bg-slate-200" />
    </div>
  )
}

export function ChatTimestamp({ value, mine }) {
  const time = vietnamTime(value)

  if (!time) return null

  return (
    <time
      dateTime={value}
      title={vietnamDateTime(value)}
      className={`mt-1 block text-right text-[10px] leading-4 ${
        mine ? 'text-blue-100' : 'text-slate-500'
      }`}
    >
      {time}
    </time>
  )
}
