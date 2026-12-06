import React from 'react'
import { renderToString } from 'react-dom/server'
import { StaticRouter } from 'react-router-dom'

import SeoLandingPage from './SeoLandingPage'
import HomeSeoContent from './HomeSeoContent'
import { SEO_PAGES } from './pages.mjs'
import { getSeoContent } from './content.mjs'
import {
  SITE_URL,
  SITE_NAME,
  SITE_IMAGE,
} from './site.mjs'

export {
  SEO_PAGES,
  getSeoContent,
  SITE_URL,
  SITE_NAME,
  SITE_IMAGE,
}

export function renderSeoPage(page) {
  return renderToString(
    <StaticRouter location={page.path}>
      <SeoLandingPage page={page} />
    </StaticRouter>
  )
}


export function renderHomePage() {
  return renderToString(
    <StaticRouter location="/">
      <main>
        <div className="mx-auto max-w-6xl px-4 pt-8">
          <h1 className="text-2xl font-black text-slate-900 sm:text-3xl">
            Tăng tương tác mạng xã hội
          </h1>

          <p className="mt-3 text-sm leading-7 text-slate-600">
            NoScam.vn cung cấp dịch vụ tăng follow, like,
            view và các giải pháp phát triển mạng xã hội.
          </p>
        </div>

        <HomeSeoContent />
      </main>
    </StaticRouter>
  )
}
