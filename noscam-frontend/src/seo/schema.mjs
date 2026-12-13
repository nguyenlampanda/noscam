import {
  SITE_URL,
  SITE_NAME,
  SITE_IMAGE,
  ORGANIZATION_SCHEMA,
} from './site.mjs'

const siteRoot = `${SITE_URL.replace(/\/+$/, '')}/`

const organizationId = `${siteRoot}#organization`
const websiteId = `${siteRoot}#website`

const serviceGroups = new Set([
  'social',
  'digital',
])

const serviceSlugPattern =
  /^(tang-|mo-khoa-|lay-lai-|khoi-phuc-|bao-mat-|report-|dich-vu-)/

function isServicePage(page) {
  if (page.group === 'guide') {
    return false
  }

  return (
    serviceGroups.has(page.group) ||
    serviceSlugPattern.test(page.slug)
  )
}

export function createPageSchema(page) {
  if (!page?.slug || !page?.canonical) {
    return null
  }

  const canonical = page.canonical
  const pageId = `${canonical}#webpage`
  const breadcrumbId = `${canonical}#breadcrumb`

  const service = isServicePage(page)

  const entityId = service
    ? `${canonical}#service`
    : `${canonical}#article`

  const {
    '@context': organizationContext,
    ...organization
  } = ORGANIZATION_SCHEMA

  const website = {
    '@type': 'WebSite',
    '@id': websiteId,
    name: SITE_NAME,
    alternateName: 'NoScam',
    url: siteRoot,
    inLanguage: 'vi-VN',
    publisher: {
      '@id': organizationId,
    },
  }

  const webpage = {
    '@type': 'WebPage',
    '@id': pageId,
    url: canonical,
    name: page.heading,
    description: page.description,
    inLanguage: 'vi-VN',
    isPartOf: {
      '@id': websiteId,
    },
    breadcrumb: {
      '@id': breadcrumbId,
    },
    mainEntity: {
      '@id': entityId,
    },
  }

  const entity = service
    ? {
        '@type': 'Service',
        '@id': entityId,
        name: page.heading,
        description: page.description,
        url: canonical,
        provider: {
          '@id': organizationId,
        },
        mainEntityOfPage: {
          '@id': pageId,
        },
      }
    : {
        '@type': 'Article',
        '@id': entityId,
        headline: page.heading,
        image: [SITE_IMAGE],
        description: page.description,
        inLanguage: 'vi-VN',
        mainEntityOfPage: {
          '@id': pageId,
        },
        author: {
          '@id': organizationId,
        },
        publisher: {
          '@id': organizationId,
        },
      }

  const breadcrumb = {
    '@type': 'BreadcrumbList',
    '@id': breadcrumbId,
    itemListElement: [
      {
        '@type': 'ListItem',
        position: 1,
        name: 'Trang chủ',
        item: siteRoot,
      },
      {
        '@type': 'ListItem',
        position: 2,
        name: 'Blog',
        item: `${siteRoot}blog`,
      },
      {
        '@type': 'ListItem',
        position: 3,
        name: page.heading,
        item: canonical,
      },
    ],
  }

  return {
    '@context': 'https://schema.org',
    '@graph': [
      organization,
      website,
      webpage,
      entity,
      breadcrumb,
    ],
  }
}

export function serializeSchema(schema) {
  return JSON.stringify(schema)
    .replaceAll('<', '\\u003c')
}
