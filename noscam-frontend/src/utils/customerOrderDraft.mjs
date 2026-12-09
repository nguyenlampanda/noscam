const PREFIX = 'noscam-social-draft-v2:'
const TTL = 24 * 60 * 60 * 1000

function storageKey(userId) {
  const id = String(userId ?? '')

  return /^[1-9]\d*$/.test(id)
    ? PREFIX + id
    : null
}

export function normalizeOrderDraft(value) {
  if (!value || typeof value !== 'object') return null

  const serviceId = String(value.serviceId ?? '')

  if (!/^[1-9]\d*$/.test(serviceId)) return null

  const reaction = String(value.reaction || 'LIKE')

  return {
    serviceId,
    platform: String(value.platform || '').slice(0, 50),
    category: String(value.category || '').slice(0, 50),
    target: String(value.target || '').slice(0, 2000),
    quantity: String(value.quantity ?? '').slice(0, 20),
    comments: String(value.comments || '').slice(0, 100000),
    reaction: [
      'LIKE', 'LOVE', 'CARE', 'HAHA',
      'WOW', 'SAD', 'ANGRY'
    ].includes(reaction) ? reaction : 'LIKE',
  }
}

export function saveOrderDraft(userId, value) {
  const key = storageKey(userId)
  const draft = normalizeOrderDraft(value)

  if (!key || !draft) return false

  try {
    sessionStorage.setItem(key, JSON.stringify({
      ...draft,
      savedAt: Date.now(),
    }))
    return true
  } catch {
    return false
  }
}

export function readOrderDraft(userId) {
  const key = storageKey(userId)

  if (!key) return null

  try {
    const value = JSON.parse(sessionStorage.getItem(key))
    const age = Date.now() - Number(value?.savedAt)

    if (!Number.isFinite(age) || age < 0 || age > TTL) {
      sessionStorage.removeItem(key)
      return null
    }

    return normalizeOrderDraft(value)
  } catch {
    return null
  }
}

export function clearOrderDraft(userId) {
  const key = storageKey(userId)

  if (!key) return

  try {
    sessionStorage.removeItem(key)
  } catch {
    // Storage unavailable.
  }
}

export function draftFromOrder(order) {
  return normalizeOrderDraft({
    serviceId: order?.social_service_id || order?.service?.id,
    platform: order?.service?.platform,
    category: order?.service?.category,
    target: order?.target,
    quantity: order?.quantity,
    comments: order?.order_options?.comments,
    reaction: order?.order_options?.reaction,
  })
}
