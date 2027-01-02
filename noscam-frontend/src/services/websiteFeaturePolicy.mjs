export const FEATURE_KEYS = [
  'maintenance.active',
  'features.registration',
  'features.orders',
  'features.social',
  'features.digital',
  'features.custom',
  'features.topup_requests',
  'features.community',
  'features.customer_chat',
]

export function normalizeFeatures(data) {
  if (!data || typeof data !== 'object' || Array.isArray(data)) {
    return null
  }

  if (Object.keys(data).length !== FEATURE_KEYS.length) {
    return null
  }

  if (!FEATURE_KEYS.every(key => typeof data[key] === 'boolean')) {
    return null
  }

  return Object.fromEntries(
    FEATURE_KEYS.map(key => [key, data[key]])
  )
}

let snapshot = null
let verifiedAt = 0

export function setFeatureSnapshot(data) {
  snapshot = normalizeFeatures(data)
  verifiedAt = snapshot ? Date.now() : 0
  return snapshot
}

export function getFeatureSnapshot() {
  if (!verifiedAt || Date.now() - verifiedAt >= 90000) {
    return null
  }

  return snapshot
}

export function featureBlocked(values, feature) {
  return values?.['maintenance.active'] === true ||
    values?.['features.' + feature] === false
}

export function featureMessage(values, feature) {
  if (values?.['maintenance.active'] === true) {
    return 'Website đang bảo trì. Vui lòng thử lại sau.'
  }

  const messages = {
    registration: 'Đăng ký tài khoản đang tạm ngừng.',
    orders: 'Tạo đơn hàng mới đang tạm ngừng.',
    social: 'Đặt đơn mạng xã hội đang tạm ngừng.',
    digital: 'Đặt dịch vụ Digital đang tạm ngừng.',
    custom: 'Đặt dịch vụ tùy chỉnh đang tạm ngừng.',
    topup_requests: 'Nạp tiền đang tạm ngừng. Vui lòng không chuyển khoản.',
    community: 'Tương tác cộng đồng đang tạm ngừng.',
    customer_chat: 'Gửi tin nhắn đang tạm ngừng.',
  }

  return messages[feature] ||
    'Chức năng đang tạm ngừng. Vui lòng thử lại sau.'
}

export function guardedFeature(endpoint, method) {
  if (String(method).toUpperCase() !== 'POST') {
    return null
  }

  const path = String(endpoint).split('?')[0].replace(/\/+$/, '')

  const exact = {
    '/auth/register': 'registration',
    '/social/orders': 'social',
    '/digital/orders': 'digital',
    '/digital/resources/checkout': 'digital',
    '/digital/guest/orders': 'digital',
    '/custom-service-orders': 'custom',
    '/wallet/topups': 'topup_requests',
    '/community/posts': 'community',
    '/community-feedback': 'community',
    '/chat/messages': 'customer_chat',
  }

  if (Object.hasOwn(exact, path)) {
    return exact[path]
  }

  if (/^\/community\/posts\/\d+\/(comments|like)$/.test(path)) {
    return 'community'
  }

  return null
}

export function assertFeatureRequest(endpoint, method) {
  const feature = guardedFeature(endpoint, method)
  const values = getFeatureSnapshot()

  if (!feature || !featureBlocked(values, feature)) {
    return
  }

  const error = new Error(featureMessage(values, feature))
  error.code = 'CLIENT_FEATURE_DISABLED'
  throw error
}
