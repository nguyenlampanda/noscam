import { SITE_URL, SITE_NAME } from './site.mjs'

export function createPageSchema(page) {
  if (!page?.slug || !page?.canonical) {
    return null
  }

  return {
    '@context': 'https://schema.org',
    '@graph': [
      {
        '@type': 'Article',
        '@id': `${page.canonical}#article`,
        headline: page.heading,
        description: page.description,
        inLanguage: 'vi-VN',
        mainEntityOfPage: {
          '@type': 'WebPage',
          '@id': page.canonical,
        },
        author: {
          '@type': 'Organization',
          '@id': `${SITE_URL}/#organization`,
          name: SITE_NAME,
          url: `${SITE_URL}/`,
        },
        publisher: {
          '@id': `${SITE_URL}/#organization`,
        },
      },
      {
        '@type': 'BreadcrumbList',
        itemListElement: [
          {
            '@type': 'ListItem',
            position: 1,
            name: 'Trang chủ',
            item: `${SITE_URL}/`,
          },
          {
            '@type': 'ListItem',
            position: 2,
            name: page.heading,
            item: page.canonical,
          },
        ],
      },
    ],
  }
}

export function serializeSchema(schema) {
  return JSON.stringify(schema)
    .replaceAll('<', '\\u003c')
}
