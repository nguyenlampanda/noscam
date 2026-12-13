const platforms = new Set([
  'telegram',
  'digital',
  'facebook',
  'instagram',
  'tiktok',
  'threads',
  'youtube',
  'twitter',
  'sms',
  'news',
])

const categories = new Set([
  'follow',
  'like',
  'view',
  'comment',
  'share',
  'repost',
  'reaction',
  'member',
  'save',
])

const landingFilters = {
  '/tang-comment-facebook': ['facebook', 'comment'],
  '/tang-comment-instagram': ['instagram', 'comment'],
  '/tang-comment-tiktok': ['tiktok', 'comment'],
  '/tang-comment-youtube': ['youtube', 'comment'],
  '/tang-like-threads': ['threads', 'like'],
  '/tang-like-twitter': ['twitter', 'like'],
  '/tang-luu-instagram': ['instagram', 'save'],
  '/tang-luu-tiktok': ['tiktok', 'save'],
  '/tang-repost-instagram': ['instagram', 'repost'],
  '/tang-repost-threads': ['threads', 'repost'],
  '/tang-repost-tiktok': ['tiktok', 'repost'],
  '/tang-share-facebook': ['facebook', 'share'],
  '/tang-share-instagram': ['instagram', 'share'],
  '/tang-share-tiktok': ['tiktok', 'share'],
  '/tang-thanh-vien-facebook': ['facebook', 'member'],
  '/tang-view-telegram': ['telegram', 'view'],
  '/tang-view-twitter': ['twitter', 'view'],
  '/tang-follow-facebook': ['facebook', 'follow'],
  '/tang-follow-tiktok': ['tiktok', 'follow'],
  '/tang-follow-instagram': ['instagram', 'follow'],
  '/tang-like-facebook': ['facebook', 'like'],
  '/tang-like-tiktok': ['tiktok', 'like'],
  '/tang-like-instagram': ['instagram', 'like'],
  '/tang-view-facebook': ['facebook', 'view'],
  '/tang-view-tiktok': ['tiktok', 'view'],
  '/tang-view-instagram': ['instagram', 'view'],
  '/tang-sub-youtube': ['youtube', 'follow'],
  '/tang-follow-threads': ['threads', 'follow'],
  '/tang-follow-twitter': ['twitter', 'follow'],
  '/dich-vu-sms': ['sms', ''],
  '/dich-vu-dang-bao': ['news', ''],
}

export function readServiceFilters(search = '') {
  const params = new URLSearchParams(search)

  const rawPlatform = String(
    params.get('platform') || ''
  ).trim().toLowerCase()

  const rawCategory = String(
    params.get('category') || ''
  ).trim().toLowerCase()

  const platform = platforms.has(rawPlatform)
    ? rawPlatform
    : ''

  const category =
    platform &&
    platform !== 'sms' &&
    platform !== 'news' &&
    categories.has(rawCategory)
      ? rawCategory
      : ''

  return { platform, category }
}

export function getServiceLink(page) {
  const filter = landingFilters[page.path]

  if (!filter) {
    return page.group === 'social'
      ? '/social-services'
      : page.group === 'guide'
        ? '/guide'
        : '/social-services?platform=digital'
  }

  const [platform, category] = filter

  const params = new URLSearchParams({ platform })

  if (category) {
    params.set('category', category)
  }

  const destination = '/social-services'

  return `${destination}?${params.toString()}`
}
