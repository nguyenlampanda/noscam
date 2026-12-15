import {
  sourceLabel,
  sharePercent,
} from './controlCenterLabels.mjs'

const colors = {
  instagram: '#2563eb',
  direct: '#0d9488',
  google_organic: '#ca8a04',
  google: '#ca8a04',
  facebook: '#7c3aed',
  tiktok: '#334155',
  youtube: '#dc2626',
  zalo: '#0284c7',
  paid_search: '#ea580c',
  paid_social: '#db2777',
  bing: '#0891b2',
  other: '#94a3b8',
  unattributed: '#cbd5e1',
}

const number = value =>
  Number(value).toLocaleString('vi-VN')

export default function GrowthSourceChart({
  sources,
  total,
}) {
  const rows = (sources || [])
    .filter(row => Number(row.sessions) > 0)
    .sort((a, b) =>
      Number(b.sessions) - Number(a.sessions)
    )

  const sum = rows.reduce(
    (value, row) => value + Number(row.sessions),
    0,
  )

  const validTotal =
    Number(total) > 0 && sum === Number(total)

  if (!rows.length) return null

  return (
    <div className="cc-growth-source">
      <div className="cc-growth-source-header">
        <div>
          <h3>Phân bổ nguồn truy cập</h3>
          <p>Tỷ trọng theo phiên ghi nhận</p>
        </div>

        <strong>{number(total ?? sum)} phiên</strong>
      </div>

      {validTotal && (
        <div
          className="cc-growth-stacked"
          role="img"
          aria-label="Biểu đồ phân bổ nguồn truy cập"
        >
          {rows.map(row => (
            <div
              key={row.source}
              title={`${sourceLabel(row.source)}: ${number(row.sessions)}`}
              style={{
                width: `${Number(row.sessions) / Number(total) * 100}%`,
                backgroundColor:
                  colors[row.source] || '#64748b',
              }}
            />
          ))}
        </div>
      )}

      <div className="cc-growth-source-list">
        {rows.map(row => {
          const percent = validTotal
            ? sharePercent(row.sessions, total)
            : null

          return (
            <div
              key={row.source}
              className="cc-growth-source-row"
            >
              <span
                className="cc-growth-source-dot"
                style={{
                  backgroundColor:
                    colors[row.source] || '#64748b',
                }}
              />

              <span>{sourceLabel(row.source)}</span>

              <strong>{number(row.sessions)}</strong>

              <span className="cc-growth-share">
                {percent === null
                  ? '—'
                  : `${number(percent)}%`}
              </span>
            </div>
          )
        })}
      </div>

      <p className="cc-growth-source-note">
        Phiên truy cập không phải số người duy nhất.
        Không bao gồm traffic Cloudflare thô.
      </p>
    </div>
  )
}
