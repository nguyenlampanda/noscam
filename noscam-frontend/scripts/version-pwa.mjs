import { createHash } from 'node:crypto'
import {
  readFileSync,
  writeFileSync,
  readdirSync,
} from 'node:fs'
import { join } from 'node:path'

const root = 'dist'
const hash = createHash('sha256')

function addFile(file) {
  hash.update(file)
  hash.update(readFileSync(file))
}

for (const file of [
  'index.html',
  'spa.html',
  'manifest.webmanifest',
  'service-worker.js',
  'pwa/offline.html',
  'pwa/offline.js',
  'pwa/icon-192.png',
  'pwa/icon-512.png',
  'pwa/apple-touch-icon.png',
]) {
  addFile(join(root, file))
}

for (const file of readdirSync(
  join(root, 'assets')
).sort()) {
  addFile(join(root, 'assets', file))
}

const version = hash.digest('hex').slice(0, 20)

const worker = join(root, 'service-worker.js')

const source = readFileSync(worker, 'utf8')

const marker = "'noscam-pwa-v1'"

if (!source.includes(marker)) {
  throw new Error('Missing PWA cache version marker')
}

writeFileSync(
  worker,
  source.replace(
    marker,
    `'noscam-pwa-${version}'`
  )
)

console.log('PWA build version:', version)
console.log('PWA cache versioning: PASS')
