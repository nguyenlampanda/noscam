
export function createUnifiedAlertsFeed(loaders, startPages = {}) {
  const streams = Object.entries(loaders).map(([kind, load]) => ({
    kind,
    load,
    page: startPages[kind] || 1,
    buffer: [],
    done: false,
    total: null,
  }))

  const rows = []
  const seen = new Set()

  const timestamp = (item) =>
    Date.parse(
      item.feedUpdatedAt ||
      item.published_at ||
      item.lastReportAt ||
      ''
    ) || 0

  async function fill(stream, signal) {
    while (!stream.buffer.length && !stream.done) {
      signal?.throwIfAborted()

      const result = await stream.load(stream.page, signal)

      signal?.throwIfAborted()

      stream.total = result.total
      stream.done = stream.page >= result.lastPage
      stream.page++

      stream.buffer = result.items.map(item => ({
        ...item,
        sourceKind: stream.kind,
        feedKey: `${stream.kind}:${item.id}`,
      }))
    }
  }

  async function next(limit = 12, signal) {
    const target = rows.length + limit

    while (rows.length < target) {
      for (const stream of streams) {
        await fill(stream, signal)
      }

      const available = streams.filter(s => s.buffer.length)

      if (!available.length) break

      available.sort((a, b) =>
        timestamp(b.buffer[0]) - timestamp(a.buffer[0])
      )

      const item = available[0].buffer.shift()

      if (!seen.has(item.feedKey)) {
        seen.add(item.feedKey)
        rows.push(item)
      }
    }

    return snapshot()
  }

  function snapshot() {
    return {
      rows: [...rows],
      total: streams.every(s => s.total !== null)
        ? streams.reduce((sum, s) => sum + Number(s.total), 0)
        : null,
      hasMore: streams.some(s => !s.done || s.buffer.length > 0),
    }
  }

  return { next, snapshot }
}
