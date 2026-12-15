export const trafficSourceLabels = Object.freeze({
  google: 'Google (nguồn cũ)',
  google_organic: 'Google tự nhiên',
  paid_search: 'Quảng cáo tìm kiếm',
  paid_social: 'Quảng cáo mạng xã hội',
  instagram: 'Instagram',
  facebook: 'Facebook',
  tiktok: 'TikTok',
  youtube: 'YouTube',
  zalo: 'Zalo',
  bing: 'Bing',
  direct: 'Trực tiếp',
  other: 'Nguồn khác',
  unattributed: 'Chưa xác định',
})

export const trafficPageLabels = Object.freeze({
  '/': 'Trang chủ',
  '/social-services': 'Dịch vụ mạng xã hội',
  '/digital-services': 'Dịch vụ số',
  '/login': 'Đăng nhập',
  '/register': 'Đăng ký',
  '/search': 'Tra cứu',
  '/report': 'Báo cáo lừa đảo',
  '/report-instagram': 'Báo cáo Instagram',
  '/alerts': 'Cảnh báo',
  '/community': 'Cộng đồng',
  '/mediators': 'Trung gian',
  '/exchange': 'Trao đổi',
  '/guide': 'Hướng dẫn',
  '/about': 'Giới thiệu',
  '/blog': 'Bài viết',
})

export function sourceLabel(value) {
  if (!value) return 'Chưa xác định'

  return Object.hasOwn(trafficSourceLabels, value)
    ? trafficSourceLabels[value]
    : String(value)
}

export function pageLabel(value) {
  if (!value) return 'Chưa xác định'

  return Object.hasOwn(trafficPageLabels, value)
    ? trafficPageLabels[value]
    : String(value)
}

export function sharePercent(value, total) {
  const numerator = Number(value)
  const denominator = Number(total)

  if (
    !Number.isFinite(numerator) ||
    !Number.isFinite(denominator) ||
    numerator < 0 ||
    denominator <= 0
  ) {
    return null
  }

  return Math.round(
    numerator / denominator * 10000
  ) / 100
}
