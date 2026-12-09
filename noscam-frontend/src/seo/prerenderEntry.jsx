import SocialServicesPage from '../pages/SocialServicesPage'
import DigitalServicesPage from '../pages/DigitalServicesPage'
import SearchPage from '../pages/Search/SearchPage'
import ReportPage from '../pages/Report/ReportPage'
import AlertsPage from '../pages/Alerts/AlertsPage'
import CommunityPage from '../pages/Community/CommunityPage'
import MediatorsPage from '../pages/Mediators/MediatorsPage'
import GuidePage from '../pages/Guide/GuidePage'
import AboutPage from '../pages/About/AboutPage'
import React from 'react'
import { renderToString } from 'react-dom/server'
import { StaticRouter } from 'react-router-dom'
import { Routes, Route } from 'react-router-dom'
import AppLayout from '../layouts/AppLayout'

import { NoScamUIProvider } from '../components/ui/NoScamUI'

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


// NOSCAM_PUBLIC_PAGE_PRERENDER_V2

const publicPageComponents = {
  '/social-services': SocialServicesPage,
  '/digital-services': DigitalServicesPage,
  '/search': SearchPage,
  '/report': ReportPage,
  '/alerts': AlertsPage,
  '/community': CommunityPage,
  '/mediators': MediatorsPage,
  '/guide': GuidePage,
  '/about': AboutPage,
}

export function renderPublicPage(path) {
  const Component = publicPageComponents[path]

  if (!Component) {
    throw new Error(`Unknown public page: ${path}`)
  }

  return renderToString(
    <StaticRouter location={path}>
      <NoScamUIProvider>
        <Routes>
          <Route element={<AppLayout />}>
            <Route path={path} element={<Component />} />
          </Route>
        </Routes>
      </NoScamUIProvider>
    </StaticRouter>
  )
}
