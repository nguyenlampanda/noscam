
const validCount = value =>
  value !== null && value !== undefined &&
  value !== '' && Number.isSafeInteger(Number(value)) &&
  Number(value) >= 0

export function cohortGap(total, done) {
  if (!validCount(total) || !validCount(done)) return null
  return Number(done) <= Number(total)
    ? Number(total) - Number(done)
    : null
}

export function customerActions(report) {
  const c = report?.cohort
  if (!c) return null

  return {
    notDeposited: cohortGap(c.registered, c.depositors),
    notPurchased: cohortGap(c.registered, c.buyers),
    repeatBuyers: validCount(report?.retention?.repeat_buyers)
      ? Number(report.retention.repeat_buyers) : null,
  }
}

export function seoActions(report) {
  if (!report?.available || report.stale ||
      !Array.isArray(report.keywords)) return null

  return report.keywords
    .filter(row => row.signals?.includes('quick_win'))
    .sort((a, b) => Number(b.impressions) - Number(a.impressions))
    .slice(0, 5)
}

export function sourceHealth(sources, now = Date.now()) {
  if (!Array.isArray(sources)) return null

  return sources.map(source => {
    const last = Date.parse(source.last_sync_at)
    let status = 'healthy'

    if (!source.enabled) status = 'disabled'
    else if (source.last_result === 'error') status = 'error'
    else if (!Number.isFinite(last)) status = 'never'
    else if (now - last > 3 * 60 * 60 * 1000) status = 'stale'
    else if (source.last_result === 'no_matching_items') status = 'empty'
    else if (source.last_result !== 'ok') status = 'unknown'

    return { ...source, status }
  })
}
