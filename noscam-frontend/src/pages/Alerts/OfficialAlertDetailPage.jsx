import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import apiClient from '../../services/apiClient'
import './OfficialAlertDetailPage.css'

const categories = {
  bank: 'Ngân hàng',
  job: 'Việc làm',
  investment: 'Đầu tư',
  website: 'Website',
  impersonation: 'Giả mạo',
  other: 'Cảnh báo',
}

const advice = {
  bank: 'Kiểm tra giao dịch qua ứng dụng ngân hàng chính thức.',
  job: 'Không chuyển tiền đặt cọc để nhận việc khi chưa xác minh.',
  investment: 'Cảnh giác với cam kết lợi nhuận cao hoặc bảo đảm sinh lời.',
  website: 'Kiểm tra tên miền trước khi đăng nhập hoặc cung cấp thông tin.',
  impersonation: 'Xác minh danh tính qua một kênh liên hệ chính thức.',
}

export default function OfficialAlertDetailPage() {
  const { id } = useParams()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [retry, setRetry] = useState(0)
  const [shared, setShared] = useState(false)

  useEffect(() => {
    const controller = new AbortController()
    let active = true
    setData(null)
    setError(null)
    setShared(false)

    apiClient.get(`/intelligence/notices/${encodeURIComponent(id)}`, {
      signal: controller.signal,
    }).then(result => {
      if (active) setData(result)
    }).catch(err => {
      if (active && err.name !== 'AbortError') {
        setError({ id, status: err.status })
      }
    })

    return () => {
      active = false
      controller.abort()
    }
  }, [id, retry])

  const notice = String(data?.notice?.id) === id ? data.notice : null

  useEffect(() => {
    if (!notice) return

    const title = `${notice.title} | NoScam.vn`
    const description = (notice.summary || notice.title).slice(0, 155)
    const url = `https://noscam.vn/alerts/official/${notice.id}`

    document.title = title

    const meta = (attr, key, content) => {
      let node = document.head.querySelector(`meta[${attr}="${key}"]`)
      if (!node) {
        node = document.createElement('meta')
        node.setAttribute(attr, key)
        document.head.appendChild(node)
      }
      node.content = content
    }

    meta('name', 'description', description)
    meta('name', 'robots', 'index, follow')
    meta('property', 'og:title', title)
    meta('property', 'og:description', description)
    meta('property', 'og:url', url)
    meta('property', 'og:type', 'article')
    meta('name', 'twitter:title', title)
    meta('name', 'twitter:description', description)

    let canonical = document.head.querySelector('link[rel="canonical"]')
    if (!canonical) {
      canonical = document.createElement('link')
      canonical.rel = 'canonical'
      document.head.appendChild(canonical)
    }
    canonical.href = url
  }, [notice])

  const share = async () => {
    const url = `https://noscam.vn/alerts/official/${notice.id}`
    try {
      await navigator.clipboard.writeText(url)
      setShared(true)
    } catch {
      setShared(false)
      window.prompt('Sao chép liên kết cảnh báo:', url)
    }
  }

  if (!notice) {
    return (
      <main className="oad-page">
        <Link to="/alerts">← Cảnh báo</Link>
        <div className="oad-card" role="status">
          {error?.id === id ? (
            <>
              <p>{error.status === 404
                ? 'Cảnh báo không còn công khai.'
                : 'Không thể tải cảnh báo.'}</p>
              {error.status !== 404 && (
                <button onClick={() => setRetry(n => n + 1)}>Thử lại</button>
              )}
            </>
          ) : 'Đang tải cảnh báo…'}
        </div>
      </main>
    )
  }

  return (
    <main className="oad-page">
      <Link className="oad-back" to="/alerts">← Tất cả cảnh báo</Link>

      <article className="oad-card">
        <div className="oad-meta">
          <strong>Nguồn chính thống</strong>
          <span>{categories[notice.category] || 'Cảnh báo'}</span>
        </div>

        <h1>{notice.title}</h1>

        <div className="oad-byline">
          {notice.source_name}
          {' · Cập nhật tại NoScam: '}
          {new Date(notice.published_at).toLocaleDateString('vi-VN', {
            timeZone: 'Asia/Ho_Chi_Minh',
          })}
        </div>

        {notice.summary && (
          <p className="oad-summary">{notice.summary}</p>
        )}

        <div className="oad-actions">
          <a className="oad-primary" href={notice.source_url}
            target="_blank" rel="noopener noreferrer">
            Đọc nguồn gốc ↗
          </a>
          <button onClick={share}>
            {shared ? 'Đã sao chép link' : 'Sao chép link chia sẻ'}
          </button>
        </div>

        <section className="oad-advice">
          <h2>Khuyến nghị phòng tránh chung</h2>
          <ul>
            <li>{advice[notice.category] || 'Xác minh thông tin trước khi giao dịch.'}</li>
            <li>Không cung cấp mật khẩu hoặc mã OTP cho người khác.</li>
            <li>Lưu bằng chứng và liên hệ cơ quan có thẩm quyền khi nghi ngờ lừa đảo.</li>
          </ul>
        </section>

        <p className="oad-disclaimer">
          NoScam dẫn nguồn để hỗ trợ phòng tránh lừa đảo.
          Vui lòng đọc bài viết gốc để biết thông tin đầy đủ.
        </p>
      </article>

      {data.related?.length > 0 && (
        <section className="oad-card">
          <h2>Cảnh báo liên quan</h2>
          {data.related.map(item => (
            <Link key={item.id} className="oad-related"
              to={`/alerts/official/${item.id}`}>
              <span>{item.title}</span><span aria-hidden="true">→</span>
            </Link>
          ))}
        </section>
      )}
    </main>
  )
}
