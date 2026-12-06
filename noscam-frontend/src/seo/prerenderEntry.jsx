import React from 'react'
import { renderToString } from 'react-dom/server'
import { StaticRouter } from 'react-router-dom'

import SeoLandingPage from './SeoLandingPage'
import MarketingHomePage from '../pages/MarketingHomePage'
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
      <MarketingHomePage />
    </StaticRouter>
  )
}
