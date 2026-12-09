import { spawnSync } from 'node:child_process'
import { mkdtempSync, rmSync } from 'node:fs'
import { resolve, join } from 'node:path'

const temporary = resolve('.seo-render-tmp')
const vite = resolve('node_modules/vite/bin/vite.js')

function run(args) {
  const result = spawnSync(
    process.execPath,
    args,
    { stdio: 'inherit' }
  )

  if (result.error) {
    throw result.error
  }

  if (result.status !== 0) {
    throw new Error(
      `Build step failed: ${args.join(' ')}`
    )
  }
}

try {
  run([vite, 'build'])

  run([
    vite,
    'build',
    '--ssr',
    'src/seo/prerenderEntry.jsx',
    '--outDir',
    temporary,
    '--emptyOutDir',
  ])

  run(['scripts/prerender-seo.mjs'])

  run(['scripts/check-production-build.mjs'])

  run(['scripts/version-pwa.mjs'])

  console.log('AUTOMATIC SEO BUILD SUCCESS')
} finally {
  rmSync(temporary, {
    recursive: true,
    force: true,
  })
}
