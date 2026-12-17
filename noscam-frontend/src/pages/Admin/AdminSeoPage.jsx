import SeoAutomationPanel from './SeoAutomationPanel'
import { useEffect, useState } from 'react'
import adminService from '../../services/adminService'

const blank = () => ({
  slug: '',
  heading: '',
  title: '',
  description: '',
  keywords: '',
  category: 'blog',
  sections: [['', '']],
  faq: [],
  status: 'draft',
})

const fieldClass =
  'w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-blue-500'

const primary =
  'rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50'

const secondary =
  'rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 disabled:opacity-50'

export default function AdminSeoPage() {
  const [rows, setRows] = useState([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [query, setQuery] = useState('')
  const [status, setStatus] = useState('')
  const [editor, setEditor] = useState(null)
  const [preview, setPreview] = useState(false)
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    let active = true

    async function load() {
      setLoading(true)
      setError('')

      try {
        const result = await adminService.seoArticles({
          page,
          ...(query ? { q: query } : {}),
          ...(status ? { status } : {}),
        })

        if (!active) return

        setRows(result.data || [])
        setTotal(result.total || 0)
        setLastPage(result.last_page || 1)
      } catch (e) {
        if (active) setError(e.message || 'Không thể tải bài viết.')
      } finally {
        if (active) setLoading(false)
      }
    }

    load()

    return () => {
      active = false
    }
  }, [page, query, status, revision])

  function change(key, value) {
    setEditor(old => ({ ...old, [key]: value }))
  }

  function changePair(key, index, position, value) {
    setEditor(old => ({
      ...old,
      [key]: old[key].map((pair, i) =>
        i === index
          ? pair.map((text, j) => j === position ? value : text)
          : pair
      ),
    }))
  }

  async function openArticle(id) {
    setBusy(true)
    setError('')

    try {
      const result = await adminService.seoArticle(id)
      setEditor(result.data)
      setPreview(false)
    } catch (e) {
      setError(e.message || 'Không thể mở bài viết.')
    } finally {
      setBusy(false)
    }
  }

  async function save(e) {
    e.preventDefault()

    if (busy) return

    setBusy(true)
    setError('')
    setNotice('')

    try {
      const payload = {
        slug: editor.slug,
        heading: editor.heading,
        title: editor.title,
        description: editor.description,
        keywords: editor.keywords || '',
        category: editor.category,
        sections: editor.sections,
        faq: editor.faq,
      }

      const result = editor.id
        ? await adminService.updateSeoArticle(editor.id, {
            ...payload,
            version: editor.version,
          })
        : await adminService.createSeoArticle(payload)

      setEditor(result.data)
      setNotice(result.data.status === 'published'
        ? 'Đã cập nhật bài viết đang xuất bản.'
        : 'Đã lưu bản nháp.')
      setRevision(v => v + 1)
    } catch (e) {
      setError(e.message || 'Không thể lưu bài viết.')
    } finally {
      setBusy(false)
    }
  }

  async function remove(row) {
    if (busy || row.status !== 'draft' || row.first_published_at) return

    if (!window.confirm(`Xóa bản nháp "${row.heading}"?`)) return

    setBusy(true)
    setError('')

    try {
      await adminService.deleteSeoArticle(row.id, row.version)
      setEditor(null)
      setNotice('Đã xóa bản nháp.')
      setPage(1)
      setRevision(v => v + 1)
    } catch (e) {
      setError(e.message || 'Không thể xóa bài viết.')
    } finally {
      setBusy(false)
    }
  }

  async function changePublication(row) {
    if (busy) return

    const publish = row.status === 'draft'

    const message = publish
      ? `Xuất bản bài viết "${row.heading}"?`
      : `Ngừng xuất bản bài viết "${row.heading}"?`

    if (!window.confirm(message)) return

    setBusy(true)
    setError('')
    setNotice('')

    try {
      const result = publish
        ? await adminService.publishSeoArticle(row.id, row.version)
        : await adminService.unpublishSeoArticle(row.id, row.version)

      setEditor(old => old?.id === row.id ? result.data : old)

      setNotice(publish
        ? 'Đã xuất bản bài viết.'
        : 'Đã ngừng xuất bản bài viết.')

      setRevision(v => v + 1)
    } catch (e) {
      setError(e.message || 'Không thể thay đổi trạng thái xuất bản.')
    } finally {
      setBusy(false)
    }
  }

  function renderPairs(key, label) {
    return (
      <section className="space-y-3">
        <div className="flex items-center justify-between">
          <h3 className="font-bold text-slate-800">{label}</h3>
          <button
            type="button"
            className={secondary}
            onClick={() => change(key, [...editor[key], ['', '']])}
          >
            + Thêm
          </button>
        </div>

        {editor[key].map((pair, index) => (
          <div key={index} className="space-y-2 rounded-xl border border-slate-200 p-3">
            <div className="flex items-center justify-between">
              <span className="text-xs font-bold text-slate-500">
                {label} {index + 1}
              </span>
              <button
                type="button"
                className="text-xs font-semibold text-red-600"
                onClick={() => change(
                  key,
                  editor[key].filter((_, i) => i !== index)
                )}
              >
                Xóa
              </button>
            </div>

            <input
              required
              className={fieldClass}
              placeholder={key === 'faq' ? 'Câu hỏi' : 'Tiêu đề H2'}
              value={pair[0]}
              onChange={e => changePair(key, index, 0, e.target.value)}
            />

            <textarea
              required
              rows={key === 'faq' ? 3 : 7}
              className={fieldClass}
              placeholder={key === 'faq' ? 'Câu trả lời' : 'Nội dung'}
              value={pair[1]}
              onChange={e => changePair(key, index, 1, e.target.value)}
            />
          </div>
        ))}
      </section>
    )
  }

  return (
    <div className="mx-auto max-w-7xl space-y-5 p-3 sm:p-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-black text-slate-900">
            SEO &amp; Blog
          </h1>
          <p className="mt-1 text-sm text-slate-500">
            Quản lý nội dung và tối ưu công cụ tìm kiếm.
          </p>
        </div>

        <button
          className={primary}
          disabled={busy}
          onClick={() => {
            if (editor && !window.confirm('Tạo bài mới? Các thay đổi chưa lưu sẽ mất.')) return
            setEditor(blank())
            setPreview(false)
            setError('')
            setNotice('')
          }}
        >
          + Tạo bài viết
        </button>
      </div>

      {!editor && <SeoAutomationPanel />}

      {error && (
        <div role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700">
          {error}
        </div>
      )}

      {notice && (
        <div role="status" className="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-700">
          {notice}
        </div>
      )}

      {editor ? (
        <div className="space-y-5 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-lg font-bold">
              {editor.id ? 'Chỉnh sửa bài viết' : 'Bài viết mới'}
            </h2>

            <div className="flex gap-2">
              <button
                className={secondary}
                onClick={() => setPreview(v => !v)}
              >
                {preview ? 'Chỉnh sửa' : 'Xem trước'}
              </button>

              <button
                className={secondary}
                disabled={busy}
                onClick={() => {
                  if (window.confirm('Đóng trình chỉnh sửa? Các thay đổi chưa lưu sẽ mất.')) {
                    setEditor(null)
                  }
                }}
              >
                Đóng
              </button>
            </div>
          </div>

          {preview ? (
            <article className="mx-auto max-w-3xl space-y-5">
              <div className="rounded-xl border p-4">
                <p className="text-xs text-slate-500">Xem trước kết quả tìm kiếm</p>
                <p className="mt-2 text-sm text-emerald-700">
                  https://noscam.vn/{editor.slug}
                </p>
                <p className="text-xl text-blue-700">{editor.title}</p>
                <p className="text-sm text-slate-600">{editor.description}</p>
              </div>

              <h1 className="text-3xl font-black">{editor.heading}</h1>
              <p>{editor.description}</p>

              {editor.sections.map(([heading, body], i) => (
                <section key={i}>
                  <h2 className="mb-2 text-xl font-bold">{heading}</h2>
                  <p className="whitespace-pre-wrap leading-7">{body}</p>
                </section>
              ))}

              {editor.faq.map(([question, answer], i) => (
                <details key={i} className="rounded-xl border p-3">
                  <summary className="font-bold">{question}</summary>
                  <p className="mt-2 whitespace-pre-wrap">{answer}</p>
                </details>
              ))}

              <div className="rounded-xl bg-blue-50 p-4">
                <strong>Liên hệ NoScam.vn</strong>
                <p>Zalo: 0909.172.556</p>
              </div>
            </article>
          ) : (
            <form onSubmit={save} className="space-y-5">
              <fieldset disabled={busy} className="space-y-4">
                {[
                  ['heading', 'Tiêu đề bài viết (H1)', 255],
                  ['slug', 'Đường dẫn URL', 160],
                  ['title', 'Tiêu đề SEO', 255],
                  ['description', 'Meta description', 500],
                  ['keywords', 'Từ khóa mục tiêu', 2000],
                ].map(([key, label, max]) => (
                  <label key={key} className="block space-y-1">
                    <span className="text-sm font-semibold">{label}</span>

                    {key === 'description' ? (
                      <textarea
                        required
                        rows={3}
                        maxLength={max}
                        className={fieldClass}
                        value={editor[key] || ''}
                        onChange={e => change(key, e.target.value)}
                      />
                    ) : (
                      <input
                        required={key !== 'keywords'}
                        readOnly={key === 'slug' && Boolean(editor.first_published_at)}
                        maxLength={max}
                        className={fieldClass}
                        value={editor[key] || ''}
                        onChange={e => change(key, e.target.value)}
                      />
                    )}

                    <span className="block text-xs text-slate-400">
                      {(editor[key] || '').length}/{max}
                    </span>
                  </label>
                ))}

                <label className="block space-y-1">
                  <span className="text-sm font-semibold">Danh mục</span>
                  <select
                    className={fieldClass}
                    value={editor.category}
                    onChange={e => change('category', e.target.value)}
                  >
                    <option value="social">Mạng xã hội</option>
                    <option value="guide">Hướng dẫn</option>
                    <option value="digital">Dịch vụ số</option>
                    <option value="blog">Blog</option>
                  </select>
                </label>

                {renderPairs('sections', 'Nội dung')}
                {renderPairs('faq', 'FAQ')}

                <button type="submit" className={primary}>
                  {busy ? 'Đang lưu...' : editor.status === 'published'
                    ? 'Cập nhật bài viết'
                    : 'Lưu bản nháp'}
                </button>
              </fieldset>

              <p className="text-xs text-slate-500">
                {editor.first_published_at
                  ? 'URL đã được khóa vì bài viết từng xuất bản.'
                  : 'Lưu bản nháp, đóng trình chỉnh sửa và chọn Xuất bản trong danh sách.'}
              </p>
            </form>
          )}
        </div>
      ) : (
        <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-4">
          <div className="flex flex-wrap gap-2">
            <div className="min-w-48 flex-1">
              <input
                className={fieldClass}
                placeholder="Tìm kiếm bài viết..."
                value={query}
                onChange={e => {
                  setQuery(e.target.value)
                  setPage(1)
                }}
              />
            </div>

            <select
              className="rounded-xl border border-slate-200 px-3 text-sm"
              value={status}
              onChange={e => {
                setStatus(e.target.value)
                setPage(1)
              }}
            >
              <option value="">Tất cả trạng thái</option>
              <option value="draft">Bản nháp</option>
              <option value="published">Đã xuất bản</option>
            </select>
          </div>

          <p className="text-sm text-slate-500">
            {loading ? 'Đang tải...' : `Tổng kết quả: ${total}`}
          </p>

          {!loading && rows.map(row => (
            <div
              key={row.id}
              className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-3"
            >
              <div className="min-w-0 flex-1">
                <p className="font-bold text-slate-800">{row.heading}</p>
                <p className="break-all text-xs text-slate-500">/{row.slug}</p>
                <span className={`mt-2 inline-block rounded-full px-2 py-1 text-xs ${
                  row.status === 'published'
                    ? 'bg-emerald-50 text-emerald-700'
                    : 'bg-amber-50 text-amber-700'
                }`}>
                  {row.status === 'published' ? 'Đã xuất bản' : 'Bản nháp'}
                </span>
              </div>

              <div className="flex gap-2">
                <button
                  className={secondary}
                  disabled={busy}
                  onClick={() => openArticle(row.id)}
                >
                  Chỉnh sửa
                </button>

                {row.status === 'published' && (
                  <a
                    className={secondary}
                    href={`/${row.slug}`}
                    target="_blank"
                    rel="noopener noreferrer"
                  >
                    Xem bài viết
                  </a>
                )}

                <button
                  className={row.status === 'draft' ? primary : secondary}
                  disabled={busy}
                  onClick={() => changePublication(row)}
                >
                  {row.status === 'draft' ? 'Xuất bản' : 'Gỡ bài'}
                </button>

                <button
                  className="rounded-xl bg-red-50 px-3 py-2 text-sm font-semibold text-red-600 disabled:opacity-50"
                  disabled={busy || row.status !== 'draft' || Boolean(row.first_published_at)}
                  onClick={() => remove(row)}
                >
                  Xóa
                </button>
              </div>
            </div>
          ))}

          <div className="flex items-center justify-between">
            <button
              className={secondary}
              disabled={page <= 1 || loading}
              onClick={() => setPage(p => p - 1)}
            >
              Trang trước
            </button>

            <span className="text-sm">{page}/{lastPage}</span>

            <button
              className={secondary}
              disabled={page >= lastPage || loading}
              onClick={() => setPage(p => p + 1)}
            >
              Trang sau
            </button>
          </div>
        </div>
      )}
    </div>
  )
}
