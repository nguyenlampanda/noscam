// Keep the original payloads and namespaced keys: IDs can overlap between APIs.
export function mergeOrderHistories(social, custom, query = '') {
  const keyword = String(query).trim().toLocaleLowerCase('vi')
  const dateValue = item => {
    const date = Date.parse(item.created_at)
    return Number.isFinite(date) ? date : -Infinity
  }
  return [
    ...social.map(item => ({ item, source: 'social', key: `social:${item.id}` })),
    ...custom.map(item => ({ item, source: 'custom', key: `custom:${item.id}` })),
  ].filter(({ item, source }) => {
    if (!keyword) return true
    return [
      item.code, item.target, item.service?.name, item.service?.platform,
      item.service_name, item.platform, item.website_domain, item.published_url,
      source === 'custom' ? 'Dịch vụ khác' : 'Mạng xã hội',
    ].filter(Boolean).join(' ').toLocaleLowerCase('vi').includes(keyword)
  }).sort((a, b) => {
    const left = dateValue(a.item)
    const right = dateValue(b.item)
    if (left !== right) return left > right ? -1 : 1
    return a.key.localeCompare(b.key)
  })
}
