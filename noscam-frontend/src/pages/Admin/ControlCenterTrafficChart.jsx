import { useState } from 'react'

const HOUR = 3600000

const parseUTC = value => {
  if (!value) return NaN
  const text = String(value).replace(' ', 'T')
  return Date.parse(
    /(?:Z|[+-]\d{2}:\d{2})$/i.test(text)
      ? text
      : `${text}Z`
  )
}

const number = value =>
  Number(value).toLocaleString('vi-VN')

const time = (value, date = false) =>
  new Intl.DateTimeFormat('vi-VN', {
    timeZone: 'Asia/Ho_Chi_Minh',
    hour: '2-digit',
    minute: '2-digit',
    ...(date ? {
      day: '2-digit',
      month: '2-digit',
    } : {}),
  }).format(new Date(value))

export default function ControlCenterTrafficChart({
  traffic,
}) {
  const [hovered, setHovered] = useState(null)

  const start = parseUTC(traffic?.period_start)
  const end = parseUTC(traffic?.period_end)
  const hours = Number(traffic?.hours || 24)

  if (
    !Number.isFinite(start) ||
    !Number.isFinite(end) ||
    end <= start
  ) {
    return (
      <div className="cc-empty">
        Đang chờ dữ liệu biểu đồ.
      </div>
    )
  }

  const step = hours <= 6
    ? 5 * 60000
    : hours <= 24
      ? HOUR
      : hours <= 168
        ? 6 * HOUR
        : 24 * HOUR

  const first = Math.floor(start / step) * step
  const values = new Map()

  for (const [key, raw] of Object.entries(
    traffic.series || {}
  )) {
    const timestamp = parseUTC(key)
    const value = Number(raw)

    if (
      !Number.isFinite(timestamp) ||
      !Number.isFinite(value) ||
      value < 0
    ) continue

    const bucket = Math.floor(timestamp / step) * step

    values.set(
      bucket,
      (values.get(bucket) || 0) + value
    )
  }

  const points = []

  for (let t = first; t < end; t += step) {
    points.push({
      time: t,
      value: values.has(t) ? values.get(t) : null,
    })
  }

  const max = Math.max(
    1,
    ...points.map(p => p.value ?? 0)
  )

  const magnitude = 10 ** Math.floor(
    Math.log10(max)
  )

  const ceiling =
    Math.ceil(max / magnitude) * magnitude

  const width = 1000
  const height = 280
  const left = 70
  const right = 20
  const top = 20
  const bottom = 45
  const plotWidth = width - left - right
  const plotHeight = height - top - bottom
  const base = top + plotHeight
  const slot = plotWidth / points.length

  const barWidth = Math.min(
    26,
    Math.max(1, slot * 0.62)
  )

  const active = hovered?.start === start &&
    hovered?.end === end
      ? points[hovered.index]
      : null

  const tickIndexes = [...new Set(
    Array.from(
      { length: Math.min(6, points.length) },
      (_, i) => Math.round(
        i * (points.length - 1) /
        Math.max(1, Math.min(6, points.length) - 1)
      )
    )
  )]

  return (
    <div className="cc-chart">
      <div className="cc-chart-summary">
        <div>
          <span>Requests đã thu thập</span>
          <strong>
            {traffic.totals == null
              ? '—'
              : number(traffic.totals.requests)}
          </strong>
        </div>

        <div>
          <span>Độ phủ dữ liệu</span>
          <strong>
            {number(traffic.coverage_percent || 0)}%
          </strong>
        </div>

        <div>
          <span>Độ phân giải</span>
          <strong>
            {hours <= 6
              ? '5 phút'
              : hours <= 24
                ? '1 giờ'
                : hours <= 168
                  ? '6 giờ'
                  : '1 ngày'}
          </strong>
        </div>
      </div>

      <div className="cc-chart-scroll">
        <svg
          viewBox={`0 0 ${width} ${height}`}
          role="img"
          aria-label="Biểu đồ số request theo thời gian"
          onMouseLeave={() => setHovered(null)}
        >
          {[0, 1, 2, 3, 4].map(i => {
            const y = top + plotHeight * i / 4
            const value = ceiling * (1 - i / 4)

            return (
              <g key={i}>
                <line
                  x1={left}
                  x2={width - right}
                  y1={y}
                  y2={y}
                  stroke="#e2e8f0"
                  strokeDasharray={i === 4 ? '' : '4 4'}
                />
                <text
                  x={left - 12}
                  y={y + 4}
                  textAnchor="end"
                  fill="#64748b"
                  fontSize="11"
                >
                  {number(value)}
                </text>
              </g>
            )
          })}

          {points.map((point, index) => {
            const x = left + index * slot
            const barHeight = point.value == null
              ? 0
              : point.value / ceiling * plotHeight

            const selected =
              active && hovered.index === index

            return (
              <g key={point.time}>
                {point.value == null ? (
                  <rect
                    x={x + (slot - barWidth) / 2}
                    y={base - 5}
                    width={barWidth}
                    height={5}
                    rx="1"
                    fill="#e2e8f0"
                  />
                ) : (
                  <rect
                    x={x + (slot - barWidth) / 2}
                    y={base - Math.max(2, barHeight)}
                    width={barWidth}
                    height={Math.max(2, barHeight)}
                    rx="2"
                    fill={selected ? '#1d4ed8' : '#3b82f6'}
                  />
                )}

                <rect
                  x={x}
                  y={top}
                  width={slot}
                  height={plotHeight}
                  fill={selected
                    ? 'rgba(37,99,235,.06)'
                    : 'transparent'}
                  onMouseEnter={() =>
                    setHovered({ start, end, index })
                  }
                  onClick={() =>
                    setHovered({ start, end, index })
                  }
                >
                  <title>
                    {time(point.time, true)}: {
                      point.value == null
                        ? 'Chưa thu thập'
                        : `${number(point.value)} request`
                    }
                  </title>
                </rect>
              </g>
            )
          })}

          {tickIndexes.map(index => (
            <text
              key={index}
              x={left + (index + .5) * slot}
              y={base + 25}
              textAnchor="middle"
              fontSize="11"
              fill="#64748b"
            >
              {time(points[index].time, hours > 6)}
            </text>
          ))}
        </svg>
      </div>

      <div className="cc-chart-tooltip" aria-live="polite">
        {active ? (
          <>
            <strong>{time(active.time, true)}</strong>
            <span>
              {active.value == null
                ? 'Chưa thu thập dữ liệu'
                : `${number(active.value)} requests đã thu thập`}
            </span>
          </>
        ) : (
          <span>
            Rê chuột hoặc chạm vào biểu đồ để xem chi tiết.
          </span>
        )}
      </div>

      <div className="cc-chart-legend">
        <span>
          <i style={{ background: '#3b82f6' }} />
          Đã thu thập
        </span>
        <span>
          <i style={{ background: '#e2e8f0' }} />
          Thiếu dữ liệu
        </span>
        <span>GMT+7 · Việt Nam</span>
      </div>

      <p className="cc-chart-note">
        Các cột chỉ cộng dữ liệu đã thu thập.
        Một cột có dữ liệu không đồng nghĩa toàn bộ
        khoảng thời gian đó đã được thu thập đầy đủ.
        Không tự điền số 0 vào khoảng còn thiếu.
      </p>
    </div>
  )
}
