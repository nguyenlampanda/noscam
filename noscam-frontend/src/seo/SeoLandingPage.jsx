import { Link } from 'react-router-dom'
import { getServiceLink } from './serviceLinks.mjs'
import { getSeoContent } from './content.mjs'
import SeoContact from './SeoContact'
import { SITE_CONTACT } from './site.mjs'
import { getPublishedSeoPages } from './pages.mjs'

function ArticleParagraphs({ value }) {
  return String(value || '')
    .trim()
    .split(/\r?\n\s*\r?\n/)
    .filter(Boolean)
    .map((paragraph, index) => (
      <p
        key={index}
        className="mt-3 whitespace-pre-line break-words leading-8 text-slate-600"
      >
        {paragraph}
      </p>
    ))
}

export default function SeoLandingPage({ page }) {
  const content = getSeoContent(page)
  const related = getPublishedSeoPages()
    .filter(item =>
      item.path !== page.path &&
      item.group === page.group
    )
    .slice(0, 8)

  return (
    <div className="mx-auto max-w-6xl px-4 py-8 sm:px-6">
      <nav
        aria-label="Đường dẫn điều hướng"
        className="mb-5 flex flex-wrap gap-2 text-sm text-slate-500"
      >
        <Link to="/" className="hover:text-blue-600">
          Trang chủ
        </Link>

        <span aria-hidden="true">/</span>

        <span aria-current="page">
          {page.heading}
        </span>
      </nav>

      <article data-seo-slug={page.slug} className="rounded-2xl border border-slate-200 bg-white p-6 sm:p-10">
        <h1 className="text-2xl font-black text-slate-950 sm:text-4xl">
          {page.heading}
        </h1>

        <p className="mt-4 text-base leading-8 text-slate-600">
          {page.description}
        </p>

        {!page.published && (
          <p className="mt-4 rounded-xl bg-slate-100 p-4 text-sm text-slate-600">
            Nội dung đang được hoàn thiện.
          </p>
        )}

        <div className="mt-6 flex flex-wrap gap-3">
          {page.group !== 'guide' && (
            <Link
              to={getServiceLink(page)}
              data-seo-cta="service"
              data-seo-position="top"
              className="rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white hover:bg-blue-700"
            >
              Xem bảng giá và đặt dịch vụ
            </Link>
          )}

          <a
            href={SITE_CONTACT.zaloUrl}
            data-seo-cta="zalo"
            data-seo-position="top"
            target="_blank"
            rel="noopener noreferrer"
            className="rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white hover:bg-blue-700"
          >
            Liên hệ Zalo – {SITE_CONTACT.displayPhone}
          </a>

          <a
            href={`tel:${SITE_CONTACT.phone}`}
            data-seo-cta="phone"
            data-seo-position="top"
            className="rounded-xl border border-blue-200 px-5 py-3 text-sm font-bold text-blue-700 hover:bg-blue-50"
          >
            Gọi điện tư vấn
          </a>
        </div>

        {content && (
          <div className="mt-10 space-y-8">
            <nav
              aria-label="Mục lục bài viết"
              className="rounded-xl border border-slate-200 bg-slate-50 p-5"
            >
              <h2 className="text-lg font-black text-slate-900">
                Mục lục bài viết
              </h2>

              <ol className="mt-3 list-decimal space-y-2 pl-5 text-sm text-blue-700">
                {content.sections.map(([heading], index) => (
                  <li key={index}>
                    <a href={`#section-${index + 1}`}>
                      {heading}
                    </a>
                  </li>
                ))}
                <li>
                  <a href="#cau-hoi-thuong-gap">
                    Câu hỏi thường gặp
                  </a>
                </li>
                <li>
                  <a href="#lien-he">Liên hệ tư vấn</a>
                </li>
              </ol>
            </nav>

            {content.sections.map(([heading, body], index) => (
              <section
                key={heading}
                id={`section-${index + 1}`}
                className="scroll-mt-24"
              >
                <h2 className="text-xl font-black text-slate-900">
                  {heading}
                </h2>
                <ArticleParagraphs value={body} />
              </section>
            ))}

            <section
              id="cau-hoi-thuong-gap"
              className="scroll-mt-24"
            >
              <h2 className="text-xl font-black text-slate-900">
                Câu hỏi thường gặp
              </h2>

              <div className="mt-4 space-y-3">
                {content.faq.map(([question, answer]) => (
                  <details
                    key={question}
                    className="rounded-xl border border-slate-200 p-4"
                  >
                    <summary className="cursor-pointer font-bold text-slate-800">
                      {question}
                    </summary>
                    <ArticleParagraphs value={answer} />
                  </details>
                ))}
              </div>
            </section>
          </div>
        )}

        {related.length > 0 && (
          <section className="mt-10">
            <h2 className="text-xl font-black text-slate-900">
              Nội dung liên quan
            </h2>

            <div className="mt-4 grid gap-3 sm:grid-cols-2">
              {related.map(item => (
                <Link
                  key={item.path}
                  to={item.path}
                  className="rounded-xl border border-slate-200 p-4 font-semibold text-blue-700 hover:bg-blue-50"
                >
                  {item.heading}
                </Link>
              ))}
            </div>
          </section>
        )}
        <div id="lien-he" className="scroll-mt-24">
          {page.group !== 'guide' && (
            <Link
              to={getServiceLink(page)}
              data-seo-cta="service"
              data-seo-position="bottom"
              className="mt-8 inline-flex rounded-xl bg-blue-600 px-5 py-3 font-bold text-white hover:bg-blue-700"
            >
              Xem bảng giá và đặt dịch vụ
            </Link>
          )}

          <SeoContact />
        </div>
      </article>
    </div>
  )
}
