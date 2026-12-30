import test from 'node:test'
import assert from 'node:assert/strict'
import { mergeOrderHistories } from '../src/utils/mergeOrderHistories.mjs'

const social = [{ id: 1, code: 'NS-1', created_at: '2026-12-30T01:00:00Z', service: { name: 'TikTok Like', platform: 'tiktok' } },
  { id: 2, code: 'NS-2', created_at: '2026-12-29T01:00:00Z', target: 'https://example.test/profile' }]
const custom = [{ id: 1, code: 'CS-1', created_at: '2026-12-30T02:00:00Z', service_name: 'Gói SMS', platform: 'sms' },
  { id: 2, code: 'CS-2', created_at: 'invalid', website_domain: 'example.test' }]

test('merged feeds use newest-first order and namespaced ids', () => {
  const result = mergeOrderHistories(social, custom)
  assert.deepEqual(result.map(row => row.key), ['custom:1', 'social:1', 'social:2', 'custom:2'])
  assert.equal(result[0].item, custom[0])
  assert.equal(result[1].item, social[0])
})
test('search matches both types, target, website and code', () => {
  assert.deepEqual(mergeOrderHistories(social, custom, ' sms ').map(row => row.key), ['custom:1'])
  assert.deepEqual(mergeOrderHistories(social, custom, 'TIKTOK').map(row => row.key), ['social:1'])
  assert.deepEqual(mergeOrderHistories(social, custom, 'example.test').map(row => row.key), ['social:2', 'custom:2'])
  assert.deepEqual(mergeOrderHistories(social, custom, 'NS-2').map(row => row.key), ['social:2'])
})
test('handles empty or unavailable source without mutating payloads', () => {
  assert.deepEqual(mergeOrderHistories([], []), [])
  assert.equal(mergeOrderHistories([], custom).length, custom.length)
  assert.equal(mergeOrderHistories(social, [], 'unmatched').length, 0)
  assert.deepEqual(custom.map(row => row.code), ['CS-1', 'CS-2'])
})
test('same timestamp and invalid dates retain deterministic order', () => {
  const rows = [{ id: 9, created_at: null }, { id: 3, created_at: null }]
  assert.deepEqual(mergeOrderHistories(rows, []).map(row => row.key), ['social:3','social:9'])
})
