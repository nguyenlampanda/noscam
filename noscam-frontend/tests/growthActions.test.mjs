
import test from 'node:test'
import assert from 'node:assert/strict'
import {
  cohortGap, customerActions, seoActions, sourceHealth,
} from '../src/utils/growthActions.mjs'

test('cohort counts remain accurate', () => {
  assert.equal(cohortGap(100, 30), 70)
  assert.equal(cohortGap(10, 11), null)
  assert.equal(cohortGap(null, 5), null)
  assert.equal(customerActions(null), null)
})

test('never fabricate SEO data', () => {
  assert.equal(seoActions(null), null)
  assert.equal(seoActions({available: true, stale: true}), null)
  assert.deepEqual(seoActions({available: true, keywords: []}), [])
})

test('source health handles failures and expired sync', () => {
  const now = Date.parse('2026-12-31T01:00:00Z')
  const result = sourceHealth([
    {enabled: false},
    {enabled: true, last_result: 'error'},
    {enabled: true, last_result: 'ok',
     last_sync_at: '2026-12-31T00:00:00Z'},
    {enabled: true, last_result: 'ok',
     last_sync_at: '2026-12-30T20:00:00Z'},
  ], now)

  assert.deepEqual(result.map(x => x.status),
    ['disabled', 'error', 'healthy', 'stale'])
})
