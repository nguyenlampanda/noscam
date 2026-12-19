import { useEffect, useState } from 'react'

export default function PwaStatus() {
  const [ready, setReady] = useState(false)
  const [online, setOnline] = useState(true)

  useEffect(() => {
    if (!import.meta.env.PROD) return

    const syncOnline = () => {
      setOnline(navigator.onLine)
    }

    syncOnline()
    setReady(true)

    window.addEventListener('online', syncOnline)
    window.addEventListener('offline', syncOnline)

    return () => {
      window.removeEventListener('online', syncOnline)
      window.removeEventListener('offline', syncOnline)
    }
  }, [])

  if (!ready || online) return null

  return (
    <section
      data-noscam-pwa-status
      aria-label="Trạng thái ứng dụng NoScam"
      className="border-b border-slate-200 bg-slate-50"
    >
      <div className="mx-auto max-w-7xl px-3 py-2 sm:px-5">
        <div
          role="alert"
          className="rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900"
        >
          <strong>Đang mất kết nối Internet.</strong>
          {' '}Thông tin đang hiển thị có thể chưa
          được cập nhật. Nếu vừa gửi đơn hoặc thanh
          toán, hãy kiểm tra lịch sử khi có mạng
          trước khi thực hiện lại.
        </div>
      </div>
    </section>
  )
}
