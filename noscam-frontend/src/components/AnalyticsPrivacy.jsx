import { useState } from 'react'

export default function AnalyticsPrivacy() {
  const [disabled, setDisabled] = useState(() => {
    try {
      return localStorage.getItem(
        'noscam_analytics_optout'
      ) === '1'
    } catch {
      return true
    }
  })

  const [error, setError] = useState(false)

  function toggle() {
    try {
      const next = !disabled

      localStorage.setItem(
        'noscam_analytics_optout',
        next ? '1' : '0'
      )

      if (next) {
        sessionStorage.removeItem(
          'noscam_analytics_session'
        )
      }

      setDisabled(next)
      setError(false)
    } catch {
      setError(true)
    }
  }

  return (
    <details className="my-3 text-xs">
      <summary className="cursor-pointer font-medium">
        Quyền riêng tư và thống kê truy cập
      </summary>

      <div className="mt-2 max-w-2xl space-y-2">
        <p>
          NoScam sử dụng mã phiên truy cập, nhóm trang,
          nguồn truy cập và thời gian hoạt động để
          thống kê, cải thiện website. Trên các bài viết,
          hệ thống còn thống kê lượt bấm nút dịch vụ,
          Zalo và gọi điện, không ghi nội dung liên hệ.
        </p>

        <p>
          Dữ liệu phiên được lưu khoảng 30 ngày kể từ
          lần hoạt động cuối; dữ liệu lượt bấm được lưu
          khoảng 30 ngày kể từ thời điểm ghi nhận.
          Bạn có thể tắt cả hai loại thống kê trên
          trình duyệt này.
        </p>

        <p>
          Lựa chọn này không tắt nhật ký bảo mật,
          xử lý giao dịch hoặc thống kê mạng Cloudflare.
        </p>

        <button
          type="button"
          onClick={toggle}
          aria-pressed={disabled}
          className="rounded-lg border px-3 py-2"
        >
          {disabled
            ? 'Bật thống kê truy cập'
            : 'Tắt thống kê truy cập'}
        </button>

        <p>
          {disabled
            ? 'Thống kê phiên: Đã tắt'
            : 'Thống kê phiên: Đang bật'}
        </p>

        {error && (
          <p>Không thể lưu lựa chọn trên trình duyệt.</p>
        )}
      </div>
    </details>
  )
}
