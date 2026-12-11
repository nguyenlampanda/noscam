import { SITE_CONTACT } from './site.mjs'

export default function SeoContact() {
  return (
    <section
      aria-labelledby="seo-contact-heading"
      className="mt-10 rounded-2xl border border-blue-200 bg-blue-50 p-5 sm:p-8"
    >
      <p className="text-xs font-black uppercase tracking-widest text-blue-600">
        NOSCAM.VN
      </p>

      <h2
        id="seo-contact-heading"
        className="mt-2 text-xl font-black text-slate-900 sm:text-2xl"
      >
        Liên hệ tư vấn và hỗ trợ dịch vụ
      </h2>

      <p className="mt-4 text-sm leading-7 text-slate-700 sm:text-base">
        Bạn đang cần tư vấn giải pháp phát triển trang cá nhân,
        Fanpage, kênh TikTok, Instagram, YouTube hoặc các dịch vụ
        mạng xã hội? Hãy liên hệ NoScam.vn để trao đổi về nhu cầu,
        chi phí và phương án phù hợp.
      </p>

      <div className="mt-5 rounded-xl border border-blue-100 bg-white p-5">
        <h3 className="font-black text-slate-900">
          Thông tin liên hệ NoScam.vn
        </h3>

        <div className="mt-4 space-y-3 text-sm text-slate-700">
          <p>
            <strong>Zalo / Hotline: </strong>
            <a
              href={`tel:${SITE_CONTACT.phone}`}
              className="text-lg font-black text-blue-700"
            >
              {SITE_CONTACT.displayPhone}
            </a>
          </p>

          <p>
            <strong>Website: </strong>
            <a
              href={SITE_CONTACT.website}
              className="font-bold text-blue-700 hover:underline"
            >
              NoScam.vn
            </a>
          </p>

          <p>
            <strong>Hỗ trợ: </strong>
            Tư vấn dịch vụ, bảng giá, quy trình đặt hàng
            và các vấn đề phát sinh trong quá trình sử dụng.
          </p>
        </div>

        <div className="mt-5 grid gap-3 sm:grid-cols-2">
          <a
            href={SITE_CONTACT.zaloUrl}
            data-seo-cta="zalo"
            data-seo-position="bottom"
            target="_blank"
            rel="noopener noreferrer"
            className="rounded-xl bg-blue-600 px-5 py-3.5 text-center text-sm font-black text-white transition hover:bg-blue-700"
          >
            Chat Zalo – {SITE_CONTACT.displayPhone}
          </a>

          <a
            href={`tel:${SITE_CONTACT.phone}`}
            data-seo-cta="phone"
            data-seo-position="bottom"
            className="rounded-xl border border-blue-200 bg-white px-5 py-3.5 text-center text-sm font-black text-blue-700 transition hover:bg-blue-50"
          >
            Gọi điện tư vấn
          </a>
        </div>
      </div>

      <p className="mt-4 text-xs leading-6 text-slate-500">
        Để bảo vệ tài khoản, khách hàng không nên cung cấp
        mật khẩu, mã OTP hoặc mã khôi phục cho người khác.
      </p>
    </section>
  )
}
