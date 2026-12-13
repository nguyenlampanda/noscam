import test from 'node:test'
import assert from 'node:assert/strict'

import {
  formatMetric,
  journeyAlerts,
} from '../src/pages/Admin/seoJourneyMetrics.mjs'

const performance = {
  available: true,
  stale: false,
}

function fixture(overrides = {}) {
  return {
    available: true,
    all_sources: {
      cta_sessions: 50,
    },
    google_organic: {
      cta_sessions: 30,
    },
    coverage: {
      customer_accounts_created: 100,
      attribution_coverage_pct: 80,
    },
    ...overrides,
  }
}

function ids(journey, gsc = performance) {
  return journeyAlerts(journey, gsc)
    .map(item => item.id)
}

test('null and undefined are not zero', () => {
  assert.equal(formatMetric(null), '—')
  assert.equal(formatMetric(undefined), '—')
})

test('real zero remains zero', () => {
  assert.equal(formatMetric(0), '0')
  assert.equal(formatMetric(0, '%'), '0%')
})

test('invalid values are unavailable', () => {
  for (const value of [
    NaN, Infinity, -1, '0', false,
  ]) {
    assert.equal(formatMetric(value), '—')
  }
})

test('unavailable journey does not create zero CTA alert', () => {
  const result = ids({ available: false })

  assert.ok(result.includes('journey-unavailable'))
  assert.ok(!result.includes('no-cta'))
})

test('empty CTA data is informational', () => {
  const result = ids(fixture({
    all_sources: { cta_sessions: 0 },
  }))

  assert.ok(result.includes('no-cta'))
  assert.ok(!result.includes('limited-cta'))
})

test('small sample warning', () => {
  const result = ids(fixture({
    all_sources: { cta_sessions: 12 },
  }))

  assert.ok(result.includes('limited-cta'))
})

test('30 sessions is not a small sample under configured rule', () => {
  const result = ids(fixture({
    all_sources: { cta_sessions: 30 },
  }))

  assert.ok(!result.includes('limited-cta'))
})

test('no Google CTA does not imply no Google traffic', () => {
  const result = ids(fixture({
    google_organic: { cta_sessions: 0 },
  }))

  assert.ok(result.includes('no-google-cta'))
})

test('low attribution coverage', () => {
  const result = ids(fixture({
    coverage: {
      customer_accounts_created: 100,
      attribution_coverage_pct: 40,
    },
  }))

  assert.ok(result.includes('low-attribution'))
})

test('low account sample does not trigger coverage warning', () => {
  const result = ids(fixture({
    coverage: {
      customer_accounts_created: 5,
      attribution_coverage_pct: 20,
    },
  }))

  assert.ok(!result.includes('low-attribution'))
})

test('missing coverage is not low coverage', () => {
  const result = ids(fixture({
    coverage: {
      customer_accounts_created: 100,
      attribution_coverage_pct: null,
    },
  }))

  assert.ok(!result.includes('low-attribution'))
})

test('stale GSC warning', () => {
  assert.ok(ids(fixture(), {
    available: true,
    stale: true,
  }).includes('gsc-stale'))
})

test('unavailable GSC warning', () => {
  assert.ok(ids(fixture(), {
    available: false,
  }).includes('gsc-unavailable'))
})

test('healthy fixture has no alerts', () => {
  assert.deepEqual(ids(fixture()), [])
})
