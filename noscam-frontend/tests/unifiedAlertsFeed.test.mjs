
import test from 'node:test'
import assert from 'node:assert/strict'
import { createUnifiedAlertsFeed } from '../src/utils/unifiedAlertsFeed.mjs'

const makeLoader = pages => async page => ({
  items: pages[page - 1] || [],
  lastPage: pages.length,
  total: pages.flat().length,
})

const item = (id, day) => ({
  id,
  published_at: `2026-12-${String(day).padStart(2, '0')}T00:00:00Z`,
})

test('merge descending across pagination', async () => {
  const feed = createUnifiedAlertsFeed({
    official: makeLoader([
      [item(1, 30), item(2, 28)],
      [item(3, 26)],
    ]),
    community: makeLoader([
      [item(1, 29), item(2, 27)],
      [item(3, 25)],
    ]),
  })

  const first = await feed.next(3)

  assert.deepEqual(first.rows.map(r => r.feedKey), [
    'official:1',
    'community:1',
    'official:2',
  ])

  const final = await feed.next(3)

  assert.equal(final.rows.length, 6)
  assert.equal(final.hasMore, false)
  assert.equal(final.total, 6)

  assert.deepEqual(final.rows.map(r => r.feedKey), [
    'official:1',
    'community:1',
    'official:2',
    'community:2',
    'official:3',
    'community:3',
  ])
})

test('empty source does not hide other source', async () => {
  const feed = createUnifiedAlertsFeed({
    official: makeLoader([[]]),
    community: makeLoader([[item(1, 30)]]),
  })

  const result = await feed.next()

  assert.equal(result.rows.length, 1)
  assert.equal(result.total, 1)
})

test('duplicate records do not repeat', async () => {
  const feed = createUnifiedAlertsFeed({
    official: makeLoader([
      [item(1, 30)],
      [item(1, 30), item(2, 29)],
    ]),
  })

  const result = await feed.next()

  assert.equal(result.rows.length, 2)
  assert.equal(result.hasMore, false)
})
