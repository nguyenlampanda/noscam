import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { normalizeResourceCategory, resourceBrandKey, resourceCategoryLabel } from '../src/services/resourceBrands.mjs'
const assets = JSON.parse(readFileSync(new URL('../src/assets/resource-brand-assets.json', import.meta.url)))

test('supplier aliases map to recognizable brands', () => {
  for (const [category, expected] of [['chat-gpt','chatgpt'],['cusor','cursor'],['capcut','capcut-pro'],['VPN','vpn-fake-ip']]) {
    assert.equal(normalizeResourceCategory(category), expected)
  }
  assert.equal(resourceCategoryLabel('chat-gpt'), 'ChatGPT')
})
test('mixed product groups resolve to specific brands', () => {
  for (const [category, name, expected] of [['vpn','Nord VPN 1 month','nordvpn'],['proxy','9 Proxy','9proxy'],['meitu-wink','Wink premium','wink'],['other','Google Drive 2TB','driver'],['veo','Google Flow credits','google-flow'],['software','Microsoft 365 Family','microsoft-365']]) {
    assert.equal(resourceBrandKey(category, name), expected)
    assert.ok(assets[expected])
  }
})
test('known category takes precedence and unknowns do not invent a logo', () => {
  assert.equal(resourceBrandKey('chatgpt','Alternative to Claude'), 'chatgpt')
  assert.equal(resourceBrandKey('proxy','IPv4 USA'), 'proxy')
  assert.equal(resourceBrandKey('__proto__','test'), 'other')
  assert.equal(resourceBrandKey('muse','Muse AI'), 'muse')
  assert.equal(Object.hasOwn(assets,'muse'), false)
})
test('all 46 asset entries come from local embedded image data with attribution', () => {
  assert.equal(Object.keys(assets).length, 46)
  for (const asset of Object.values(assets)) {
    assert.ok(asset.label && asset.source.startsWith('https://'))
    assert.match(asset.src, /^data:image\/(svg\+xml|png);base64,/)
    assert.ok(Buffer.from(asset.src.split(',')[1], 'base64').length > 30)
  }
})
