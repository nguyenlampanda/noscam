export function validNumber(value) {
  return typeof value === 'number' &&
    Number.isFinite(value) &&
    value >= 0
}

export function formatMetric(value, suffix = '') {
  if (!validNumber(value)) return '—'

  return new Intl.NumberFormat('vi-VN', {
    maximumFractionDigits: 2,
  }).format(value) + suffix
}

export function journeyAlerts(journey, performance) {
  const alerts = []

  if (journey?.available !== true) {
    alerts.push({
      id: 'journey-unavailable',
      level: 'warning',
      title: 'Chưa có báo cáo Customer Journey',
      detail: 'Dữ liệu chưa khả dụng. Không quy đổi thành 0.',
    })
  } else {
    const all = journey.all_sources || {}
    const google = journey.google_organic || {}
    const coverage = journey.coverage || {}

    if (all.cta_sessions === 0) {
      alerts.push({
        id: 'no-cta',
        level: 'info',
        title: 'Chưa ghi nhận phiên nhấn CTA',
        detail: 'Chưa đủ dữ liệu đánh giá hiệu quả CTA. Không kết luận tracking bị lỗi.',
      })
    } else if (
      validNumber(all.cta_sessions) &&
      all.cta_sessions < 30
    ) {
      alerts.push({
        id: 'limited-cta',
        level: 'info',
        title: 'Mẫu CTA còn nhỏ',
        detail: 'Có dưới 30 phiên nhấn CTA. Tỷ lệ chuyển đổi chỉ mang tính tham khảo.',
      })
    }

    if (
      google.cta_sessions === 0 &&
      all.cta_sessions > 0
    ) {
      alerts.push({
        id: 'no-google-cta',
        level: 'info',
        title: 'Chưa ghi nhận CTA từ Google tự nhiên',
        detail: 'Không đồng nghĩa với việc website không có traffic Google.',
      })
    }

    if (
      validNumber(coverage.customer_accounts_created) &&
      coverage.customer_accounts_created >= 20 &&
      validNumber(coverage.attribution_coverage_pct) &&
      coverage.attribution_coverage_pct < 50
    ) {
      alerts.push({
        id: 'low-attribution',
        level: 'warning',
        title: 'Độ bao phủ attribution thấp',
        detail: 'Dưới 50% tài khoản mới có nguồn được ghi nhận. Không suy rộng kết quả cho toàn bộ khách hàng.',
      })
    }
  }

  if (performance?.stale === true) {
    alerts.push({
      id: 'gsc-stale',
      level: 'warning',
      title: 'Dữ liệu Google Search Console đã cũ',
      detail: 'Báo cáo đang sử dụng dữ liệu cache chưa được cập nhật.',
    })
  } else if (
    !performance ||
    performance.available === false
  ) {
    alerts.push({
      id: 'gsc-unavailable',
      level: 'info',
      title: 'Dữ liệu Google Search Console chưa khả dụng',
      detail: 'Chưa thể đánh giá xu hướng tìm kiếm từ báo cáo này.',
    })
  }

  return alerts
}
