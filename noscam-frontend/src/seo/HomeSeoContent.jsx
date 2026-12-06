import { Link } from 'react-router-dom'
import { getPublishedSeoPages } from './pages.mjs'
import SeoContact from './SeoContact'


const platforms = [
  {
    name: 'Facebook',
    description:
      'Tăng follow Facebook, tăng lượt thích, lượt xem, bình luận và chia sẻ. Hỗ trợ phát triển trang cá nhân và Fanpage.',
  },
  {
    name: 'TikTok',
    description:
      'Dịch vụ tăng follow TikTok, tăng tim, lượt xem video và các hình thức tương tác trên TikTok.',
  },
  {
    name: 'Instagram',
    description:
      'Tăng follow Instagram (IG), lượt thích, lượt xem và tương tác nội dung Instagram.',
  },
  {
    name: 'YouTube',
    description:
      'Dịch vụ tăng người đăng ký YouTube và hỗ trợ phát triển kênh.',
  },
  {
    name: 'Threads',
    description:
      'Hỗ trợ tăng người theo dõi và tương tác nội dung trên Threads.',
  },
  {
    name: 'X (Twitter)',
    description:
      'Dịch vụ tăng follow Twitter và tương tác trên nền tảng X.',
  },
]

const questions = [
  {
    question: 'NoScam.vn cung cấp những dịch vụ gì?',
    answer:
      'NoScam.vn cung cấp dịch vụ mạng xã hội, dịch vụ số, tra cứu cảnh báo lừa đảo và hỗ trợ trung gian giao dịch. Danh mục dịch vụ đang hoạt động được cập nhật trực tiếp trên website.',
  },
  {
    question: 'Có thể sử dụng dịch vụ cho Fanpage lớn không?',
    answer:
      'Khách hàng có thể lựa chọn dịch vụ phù hợp với quy mô trang cá nhân, Fanpage hoặc kênh mạng xã hội. Với nhu cầu lớn, nên liên hệ hỗ trợ để kiểm tra khả năng đáp ứng.',
  },
  {
    question: 'Chi phí tăng follow, like và view là bao nhiêu?',
    answer:
      'Chi phí phụ thuộc vào nền tảng, loại dịch vụ, số lượng và máy chủ được lựa chọn. Giá được hiển thị tại khu vực đặt hàng.',
  },
  {
    question: 'NoScam.vn có hỗ trợ tài khoản bị khóa hoặc bị hack không?',
    answer:
      'Khách hàng có thể tham khảo thông tin hỗ trợ tài khoản, bảo mật và khôi phục quyền truy cập. Khả năng hỗ trợ phụ thuộc vào tình trạng tài khoản và quy định của từng nền tảng.',
  },
  {
    question: 'Có thể báo cáo tài khoản giả mạo hoặc lừa đảo không?',
    answer:
      'NoScam.vn có chức năng gửi báo cáo và tra cứu cảnh báo lừa đảo. Người dùng nên cung cấp thông tin chính xác, bằng chứng hợp lệ và sử dụng cơ chế báo cáo chính thức của nền tảng.',
  },
  {
    question: 'Dịch vụ tăng tương tác có bảo đảm không bị giảm không?',
    answer:
      'Không thể bảo đảm mọi chỉ số tương tác sẽ được duy trì vĩnh viễn. Kết quả phụ thuộc vào loại dịch vụ, điều kiện bảo hành và chính sách của từng mạng xã hội.',
  },
]

export default function HomeSeoContent() {

  const publishedPages = getPublishedSeoPages()

  return (
    <section
      aria-labelledby="noscam-seo-heading"
      className="mx-auto my-8 max-w-6xl px-3 sm:px-5"
    >
      <div className="rounded-2xl border border-slate-200 bg-white p-5 sm:p-8">
        <h2
          id="noscam-seo-heading"
          className="text-xl font-black text-slate-900 sm:text-2xl"
        >
          NoScam.vn – Giải pháp phát triển mạng xã hội
        </h2>

        <p className="mt-4 text-sm leading-7 text-slate-600">
          NoScam.vn hướng đến trở thành nền tảng dịch vụ
          mạng xã hội uy tín tại Việt Nam, hỗ trợ khách hàng
          cá nhân, nhà sáng tạo nội dung, doanh nghiệp
          và các đơn vị truyền thông.
        </p>

        <p className="mt-3 text-sm leading-7 text-slate-600">
          Hệ thống cung cấp nhiều lựa chọn tăng follow,
          like, view và tương tác trên các nền tảng phổ biến,
          với bảng giá được hiển thị trực tiếp và quy trình
          đặt hàng trực tuyến.
        </p>

        <h2 className="mt-8 text-lg font-black text-slate-900">
          Dịch vụ mạng xã hội tại NoScam.vn
        </h2>

        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {platforms.map((platform) => (
            <article
              key={platform.name}
              className="rounded-xl border border-slate-200 p-4"
            >
              <h3 className="font-bold text-slate-900">
                Dịch vụ {platform.name}
              </h3>

              <p className="mt-2 text-sm leading-6 text-slate-600">
                {platform.description}
              </p>
            </article>
          ))}
        </div>

        <h2 className="mt-8 text-lg font-black text-slate-900">
          Hỗ trợ tài khoản và bảo vệ thương hiệu
        </h2>

        <p className="mt-3 text-sm leading-7 text-slate-600">
          Tìm hiểu các phương án mở khóa Facebook, mở khóa
          TikTok, mở khóa Instagram, khôi phục tài khoản
          bị hack, bảo mật tài khoản và báo cáo nội dung
          giả mạo hoặc vi phạm theo quy định của nền tảng.
        </p>

        <div className="mt-4 flex flex-wrap gap-2">
          {[
            ['Dịch vụ số', '/digital-services'],
            ['Kiểm tra lừa đảo', '/search'],
            ['Gửi báo cáo', '/report'],
            ['Hướng dẫn', '/guide'],
            ['Trung gian giao dịch', '/mediators'],
            ['Giới thiệu NoScam.vn', '/about'],
          ].map(([label, path]) => (
            <Link
              key={path}
              to={path}
              className="rounded-lg border border-blue-100 bg-blue-50 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-100"
            >
              {label}
            </Link>
          ))}
        </div>

        {publishedPages.length > 0 && (
          <section className="mt-8">
            <h2 className="text-lg font-black text-slate-900">
              Dịch vụ và hướng dẫn mạng xã hội
            </h2>

            <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {publishedPages.map(page => (
                <Link
                  key={page.path}
                  to={page.path}
                  className="rounded-xl border border-slate-200 p-4 hover:border-blue-400"
                >
                  <h3 className="font-bold text-blue-700">
                    {page.heading}
                  </h3>

                  <p className="mt-2 text-sm leading-6 text-slate-600">
                    {page.description}
                  </p>
                </Link>
              ))}
            </div>
          </section>
        )}

        <h2 className="mt-8 text-lg font-black text-slate-900">
          Câu hỏi thường gặp
        </h2>

        <div className="mt-4 space-y-2">
          {questions.map((item) => (
            <details
              key={item.question}
              className="rounded-xl border border-slate-200 p-4"
            >
              <summary className="cursor-pointer text-sm font-bold text-slate-800">
                {item.question}
              </summary>

              <p className="mt-3 text-sm leading-7 text-slate-600">
                {item.answer}
              </p>
            </details>
          ))}
        </div>
        {/* NOSCAM_DYNAMIC_BLOG_LINK_V1 */}
      <section className="my-6 rounded-2xl border border-blue-100 bg-blue-50 p-5">
        <h2 className="text-xl font-bold text-slate-900">
          Blog và kiến thức mạng xã hội
        </h2>
        <p className="my-3 text-sm leading-7 text-slate-600">
          Khám phá các bài viết hướng dẫn, kiến thức bảo mật
          tài khoản và kinh nghiệm sử dụng dịch vụ mạng xã hội.
        </p>
        <a
          href="/blog"
          className="inline-block rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
        >
          Xem tất cả bài viết
        </a>
      </section>

      <SeoContact />
      </div>
    </section>
  )
}
