export function normalizeServiceText(value) {
  return String(value ?? '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/đ/g, 'd')
    .trim()
}

export function servicePrice(service) {
  const price = Number(service?.sell_price_per_1000)

  return Number.isFinite(price) && price > 0
    ? price
    : null
}

export function filterCustomerServices(
  services,
  {
    search = '',
    sort = 'default',
    budget = '',
  } = {}
) {
  const words = normalizeServiceText(search)
    .split(/\s+/)
    .filter(Boolean)

  const limit = Number(budget)

  const result = services.filter(item => {
    const text = normalizeServiceText([
      item.name,
      item.code,
      item.description,
    ].join(' '))

    if (!words.every(word => text.includes(word))) {
      return false
    }

    if (budget !== '' && Number.isFinite(limit) && limit > 0) {
      const price = servicePrice(item)

      if (price === null || price > limit) {
        return false
      }
    }

    return true
  })

  if (['price_asc', 'price_desc'].includes(sort)) {
    result.sort((a, b) => {
      const x = servicePrice(a)
      const y = servicePrice(b)

      if (x === null && y === null) return 0
      if (x === null) return 1
      if (y === null) return -1

      return sort === 'price_asc'
        ? x - y
        : y - x
    })
  }

  return result
}
