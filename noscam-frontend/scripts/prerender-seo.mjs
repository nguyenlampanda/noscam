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

// Isolated anonymous storage for build-time rendering.
// Never read browser credentials or persist authentication data.
function createAnonymousStorage() {
  return Object.freeze({
    getItem() { return null },
    setItem() {},
    removeItem() {},
    clear() {},
    key() { return null },
    length: 0,
  })
}

for (const name of ['localStorage', 'sessionStorage']) {
  Object.defineProperty(globalThis, name, {
    configurable: true,
    value: createAnonymousStorage(),
  })
}

const {
  SEO_PAGES,
  getSeoContent,
  renderSeoPage,
  renderHomePage,
  renderPublicPage,
  SITE_URL,
  SITE_NAME,
  SITE_IMAGE,
} = await import('../.seo-render-tmp/prerenderEntry.js')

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


// NOSCAM_STATIC_MOTION_V1
// Static HTML must display content without waiting for animations.
// Client-side React rendering retains the original Motion behavior.
function normalizeStaticMotion(html) {
  let opacityCount = 0
  let transformCount = 0

  const result = html.replace(
    /(<[a-z][^<>]*?\sstyle=")([^"]*)(")/gi,
    (match, start, style, end) => {
      const declarations = style.split(';')
      const hidden = declarations.some(
        value => /^\s*opacity:\s*0(?:\.0+)?\s*$/i.test(value)
      )

      const translated = declarations.some(
        value => /^\s*transform:\s*.*translate[XY]?\(/i.test(value)
      )

      if (!hidden || !translated) {
        return match
      }

      const normalized = declarations.map(value => {
        if (/^\s*opacity:\s*0(?:\.0+)?\s*$/i.test(value)) {
          opacityCount++
          return 'opacity:1'
        }

        if (/^\s*transform:\s*.*translate[XY]?\(/i.test(value)) {
          transformCount++
          return 'transform:none'
        }

        return value
      }).join(';')

      return start + normalized + end
    }
  )

  return {
    html: result,
    opacityCount,
    transformCount,
  }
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

  const renderedPublicPages = new Map()
  const renderFailures = []

  for (const path of Object.keys(publicPages)) {
    try {
      const rendered = renderPublicPage(path)

      assert(
        rendered.trim().length > 100,
        `Empty public page: ${path}`
      )

      renderedPublicPages.set(path, rendered)

      const h1 = (rendered.match(/<h1(?:\s|>)/gi) || []).length
      const links = (rendered.match(/<a\s/gi) || []).length

      console.log(
        `SSR PASS: ${path} | H1=${h1} | links=${links} | bytes=${Buffer.byteLength(rendered)}`
      )
    } catch (error) {
      renderFailures.push(path)
      console.error(`SSR FAIL: ${path} | ${error.message}`)
      console.error(
        String(error.stack || '').split('\n').slice(0, 5).join('\n')
      )
    }
  }

  console.log(
    `Public SSR results: ${renderedPublicPages.size}/${Object.keys(publicPages).length}`
  )

  assert.equal(
    renderFailures.length,
    0,
    `SSR failures: ${renderFailures.join(', ')}`
  )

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

    const normalized = normalizeStaticMotion(
      renderedPublicPages.get(path)
    )

    const rendered = normalized.html

    console.log(
      `Static motion ${path}: opacity=${normalized.opacityCount}, transforms=${normalized.transformCount}`
    )

    assert(
      rendered.trim().length > 100,
      `Empty public page: ${path}`
    )

    assert(
      !rendered.includes('BAILOUT_TO_CLIENT_SIDE_RENDERING'),
      `Client-only rendering: ${path}`
    )

    html = replaceRequired(
      html,
      /<div id="root"><\/div>/,
      `<div id="root">${rendered}</div>`
    )

    const directory = join(dist, path.slice(1))

    mkdirSync(directory, { recursive: true })

    writeFileSync(
      join(directory, 'index.html'),
      html,
      'utf8'
    )

    console.log(`Public prerender: ${path} PASS`)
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


// NOSCAM_PUBLIC_INITIAL_CSS_V2
if (!preview) {
  const { readdirSync } = await import('node:fs')

  const assets = readdirSync(join(dist, 'assets'))

  const pageStyles = {
    search: 'SearchPage',
    community: 'CommunityPage',
  }

  for (const [slug, prefix] of Object.entries(pageStyles)) {
    const styles = assets.filter(
      name => name.startsWith(`${prefix}-`) && name.endsWith('.css')
    )

    assert.equal(
      styles.length,
      1,
      `Missing or duplicated CSS for ${slug}`
    )

    const file = join(dist, slug, 'index.html')
    let html = readFileSync(file, 'utf8')

    for (const style of styles) {
      const href = `/assets/${style}`

      if (!html.includes(href)) {
        html = replaceRequired(
          html,
          /<\/head>/i,
          `<link rel="stylesheet" href="${href}">\n</head>`
        )
      }
    }

    writeFileSync(file, html, 'utf8')

    console.log(`Initial CSS: /${slug} PASS`)
  }
}
