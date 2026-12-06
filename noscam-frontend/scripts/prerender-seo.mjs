import { publicPages, resolveSeo } from '../src/seo/resolveSeo.mjs'
import { createPageSchema, serializeSchema } from '../src/seo/schema.mjs'
import assert from 'node:assert/strict'

import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  existsSync,
} from 'node:fs'

import { resolve, join } from 'node:path'

import {
  SEO_PAGES,
  getSeoContent,
  renderSeoPage,
  renderHomePage,
  SITE_URL,
  SITE_NAME,
  SITE_IMAGE,
} from '../.seo-render-tmp/prerenderEntry.js'

const preview = process.argv.includes('--preview')

const dist = resolve('dist')

const output = preview
  ? resolve('dist-seo-preview')
  : dist

const template = readFileSync(
  join(dist, 'index.html'),
  'utf8'
)

const pages = preview
  ? SEO_PAGES
  : SEO_PAGES.filter(page => page.published)

function escapeHtml(value) {
  return String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;')
}

function replaceRequired(html, pattern, replacement) {
  assert(pattern.test(html), `Missing HTML marker: ${pattern}`)

  return html.replace(pattern, () => replacement)
}

function createHtml(page) {
  const title = escapeHtml(page.title)
  const description = escapeHtml(page.description)
  const canonical = escapeHtml(page.canonical)

  const robots = preview || !page.published
    ? 'noindex, follow'
    : 'index, follow'

  let html = template

  html = replaceRequired(
    html,
    /<title>[\s\S]*?<\/title>/i,
    `<title>${title}</title>`
  )

  const meta = [
    ['name', 'description', description],
    ['property', 'og:type', 'article'],
    ['property', 'og:title', title],
    ['property', 'og:description', description],
    ['property', 'og:url', canonical],
    ['name', 'twitter:title', title],
    ['name', 'twitter:description', description],
  ]

  for (const [attribute, key, value] of meta) {
    const pattern = new RegExp(
      `<meta\\s+${attribute}="${key}"[^>]*>`,
      'i'
    )

    html = replaceRequired(
      html,
      pattern,
      `<meta ${attribute}="${key}" content="${value}" />`
    )
  }

  html = replaceRequired(
    html,
    /<link\s+rel="canonical"[^>]*>/i,
    `<link rel="canonical" href="${canonical}" />`
  )

  html = html.replace(
    /<meta\s+name="robots"[^>]*>/gi,
    ''
  )

  const schema = createPageSchema(page)
  const jsonLd = serializeSchema(schema)

  html = replaceRequired(
    html,
    /<\/head>/i,
    `<meta name="robots" content="${robots}" />
<script id="seo-page-schema" type="application/ld+json">${jsonLd}</script>
</head>`
  )

  const rendered = renderSeoPage(page)

  assert(rendered.includes('<h1'))
  assert(rendered.includes('<h2'))
  assert(rendered.includes('0909.172.556'))

  html = replaceRequired(
    html,
    /<div id="root"><\/div>/,
    `<div id="root">${rendered}</div>`
  )

  return html
}

mkdirSync(output, { recursive: true })

assert.equal(SEO_PAGES.length, 24)

for (const page of pages) {
  assert.match(page.slug, /^[a-z0-9-]+$/)

  const content = getSeoContent(page)

  assert(content)
  assert(content.sections.length >= 9)
  assert(content.faq.length >= 4)

  const directory = join(output, page.slug)

  mkdirSync(directory, { recursive: true })

  const file = join(directory, 'index.html')

  const html = createHtml(page)

  writeFileSync(file, html, 'utf8')

  assert(existsSync(file))

  assert.equal(
    (html.match(/<h1(?:\s|>)/gi) || []).length,
    1
  )

  assert(html.includes(escapeHtml(page.canonical)))

  assert(html.includes(
    preview || !page.published
      ? 'content="noindex, follow"'
      : 'content="index, follow"'
  ))

  console.log(
    `PASS: ${page.path} | ${Buffer.byteLength(html)} bytes`
  )
}

if (!preview) {
  const homeRendered = renderHomePage()

  assert(homeRendered.includes('<h1'))
  assert(homeRendered.includes('0909.172.556'))

  const homeHtml = replaceRequired(
    template,
    /<div id="root"><\/div>/,
    `<div id="root">${homeRendered}</div>`
  )

  assert.equal(
    (homeHtml.match(/<h1(?:\s|>)/gi) || []).length,
    1
  )

  assert.equal(
    (homeHtml.match(/<meta\s+name="robots"[^>]*>/gi) || []).length,
    1,
    'Homepage must have exactly one robots meta tag'
  )

  assert(
    /<meta\s+name="robots"\s+content="index, follow"[^>]*>/i.test(homeHtml),
    'Homepage robots must be index, follow'
  )

  writeFileSync(
    join(dist, 'index.html'),
    homeHtml,
    'utf8'
  )

  let spaHtml = template

  spaHtml = replaceRequired(
    spaHtml,
    /<title>[\s\S]*?<\/title>/i,
    '<title>NoScam.vn</title>'
  )

  spaHtml = spaHtml.replace(
    /<link\s+rel="canonical"[^>]*>/gi,
    ''
  )

  spaHtml = spaHtml.replace(
    /<meta\s+name="robots"[^>]*>/gi,
    ''
  )

  spaHtml = spaHtml.replace(
    /<meta\s+(?:name|property)="(?:description|og:[^"]+|twitter:[^"]+)"[^>]*>/gi,
    ''
  )

  spaHtml = spaHtml.replace(
    /<script\b[^>]*type="application\/ld\+json"[^>]*>[\s\S]*?<\/script>/gi,
    ''
  )

  spaHtml = replaceRequired(
    spaHtml,
    /<\/head>/i,
    '<meta name="robots" content="noindex, follow" />\n</head>'
  )

  assert(spaHtml.includes('<div id="root"></div>'))

  writeFileSync(
    join(dist, 'spa.html'),
    spaHtml,
    'utf8'
  )

  console.log('Homepage static HTML: PASS')
  console.log('Separate SPA fallback: PASS')

  for (const path of Object.keys(publicPages)) {
    assert.match(path, /^\/[a-z0-9-]+$/)

    const seo = resolveSeo(path)

    let html = template

    html = replaceRequired(
      html,
      /<title>[\s\S]*?<\/title>/i,
      `<title>${escapeHtml(seo.title)}</title>`
    )

    const meta = [
      ['name', 'description', seo.description],
      ['property', 'og:title', seo.title],
      ['property', 'og:description', seo.description],
      ['property', 'og:url', seo.canonical],
      ['name', 'twitter:title', seo.title],
      ['name', 'twitter:description', seo.description],
    ]

    for (const [attribute, key, value] of meta) {
      const pattern = new RegExp(
        `<meta\\s+${attribute}="${key}"[^>]*>`,
        'i'
      )

      html = replaceRequired(
        html,
        pattern,
        `<meta ${attribute}="${key}" content="${escapeHtml(value)}" />`
      )
    }

    html = replaceRequired(
      html,
      /<link\s+rel="canonical"[^>]*>/i,
      `<link rel="canonical" href="${escapeHtml(seo.canonical)}" />`
    )

    html = html.replace(
      /<meta\s+name="robots"[^>]*>/gi,
      ''
    )

    html = replaceRequired(
      html,
      /<\/head>/i,
      '<meta name="robots" content="index, follow" />\n</head>'
    )

    const directory = join(dist, path.slice(1))

    mkdirSync(directory, { recursive: true })

    writeFileSync(
      join(directory, 'index.html'),
      html,
      'utf8'
    )

    console.log(`Public metadata: ${path} PASS`)
  }

  const urls = [
    ...Object.keys(publicPages).map(
      path => resolveSeo(path).canonical
    ),
    `${SITE_URL}/`,
    ...pages.map(page => page.canonical),
  ]

  const sitemap =
    '<?xml version="1.0" encoding="UTF-8"?>\n' +
    '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' +
    urls.map(url =>
      `  <url><loc>${escapeHtml(url)}</loc></url>`
    ).join('\n') +
    '\n</urlset>\n'

  writeFileSync(
    join(dist, 'sitemap.xml'),
    sitemap,
    'utf8'
  )
}

console.log(`Mode: ${preview ? 'PREVIEW' : 'PRODUCTION'}`)
console.log(`Generated SEO pages: ${pages.length}`)
console.log('PRERENDER SUCCESS')


// NOSCAM_HOMEPAGE_INITIAL_CSS_V1
if (!preview) {
  const { readdirSync } = await import('node:fs')

  const styles = readdirSync(join(dist, 'assets'))
    .filter(name => /^MarketingHomePage-.*\.css$/.test(name))

  assert.equal(styles.length, 1, 'Homepage CSS asset missing or duplicated')

  const homeFile = join(dist, 'index.html')
  let html = readFileSync(homeFile, 'utf8')

  for (const style of styles) {
    if (!html.includes(`/assets/${style}`)) {
      assert(html.includes('</head>'))

      html = html.replace(
        '</head>',
        `  <link rel="stylesheet" href="/assets/${style}">\n</head>`
      )
    }
  }

  writeFileSync(homeFile, html, 'utf8')
  console.log('Homepage initial stylesheet: PASS')
}
