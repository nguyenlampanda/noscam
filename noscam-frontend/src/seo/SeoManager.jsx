import { createPageSchema, serializeSchema } from './schema.mjs'
import { useEffect } from 'react'
import { useLocation } from 'react-router-dom'
import { resolveSeo } from './resolveSeo.mjs'
import {
  SITE_IMAGE,
  ORGANIZATION_SCHEMA,
  WEBSITE_SCHEMA,
} from './site.mjs'

function setMeta(attribute, key, value) {
  const selector = `meta[${attribute}="${key}"]`

  let element = document.head.querySelector(selector)

  if (value == null) {
    element?.remove()
    return
  }

  if (!element) {
    element = document.createElement('meta')
    element.setAttribute(attribute, key)
    document.head.appendChild(element)
  }

  element.setAttribute('content', value)
}

export default function SeoManager() {
  const { pathname } = useLocation()

  useEffect(() => {
    const serverAlert = document.head.querySelector(
      'meta[name="noscam-alert-rendered"]'
    )

    if (serverAlert?.content === pathname) return

    serverAlert?.remove()

    const seo = resolveSeo(pathname)

    document.title = seo.title

    const siteSchemas = [
      ORGANIZATION_SCHEMA,
      WEBSITE_SCHEMA,
    ]

    for (const siteSchema of siteSchemas) {
      const existing = Array.from(
        document.head.querySelectorAll(
          'script[type="application/ld+json"]'
        )
      ).find(element => {
        try {
          const data = JSON.parse(element.textContent)

          return data['@id'] === siteSchema['@id'] ||
            data['@graph']?.some(
              item => item['@id'] === siteSchema['@id']
            )
        } catch {
          return false
        }
      })

      if (!existing && seo.canonical) {
        const element = document.createElement('script')

        element.type = 'application/ld+json'
        element.textContent = serializeSchema(siteSchema)

        document.head.appendChild(element)
      }
    }


    const schema = seo.published
      ? createPageSchema(seo)
      : null

    let schemaElement = document.getElementById(
      'seo-page-schema'
    )

    if (!schema) {
      schemaElement?.remove()
    } else {
      if (!schemaElement) {
        schemaElement = document.createElement('script')
        schemaElement.id = 'seo-page-schema'
        schemaElement.type = 'application/ld+json'
        document.head.appendChild(schemaElement)
      }

      schemaElement.textContent = serializeSchema(schema)
    }


    setMeta('name', 'description', seo.description)
    setMeta('name', 'robots', seo.robots)

    setMeta('property', 'og:type', seo.published ? 'article' : 'website')
    setMeta('property', 'og:locale', 'vi_VN')
    setMeta('property', 'og:site_name', 'NoScam.vn')
    setMeta('name', 'twitter:card', 'summary_large_image')

    setMeta('property', 'og:title', seo.title)
    setMeta('property', 'og:description', seo.description)
    setMeta('property', 'og:url', seo.canonical)
    setMeta('property', 'og:image', SITE_IMAGE)

    setMeta('name', 'twitter:title', seo.title)
    setMeta('name', 'twitter:description', seo.description)
    setMeta('name', 'twitter:image', SITE_IMAGE)

    let canonical = document.head.querySelector(
      'link[rel="canonical"]'
    )

    if (!seo.canonical) {
      canonical?.remove()
      return
    }

    if (!canonical) {
      canonical = document.createElement('link')
      canonical.rel = 'canonical'
      document.head.appendChild(canonical)
    }

    canonical.href = seo.canonical
  }, [pathname])

  return null
}
