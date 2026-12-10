import { SITE_URL } from './site.mjs'

const entries = [
  {
    slug: 'tang-follow',
    heading: 'Tăng follow mạng xã hội',
    description: 'Tìm hiểu các lựa chọn tăng người theo dõi Facebook, TikTok, Instagram và những nền tảng mạng xã hội tại NoScam.vn.',
    group: 'social',
    category: 'follow',
  },
  {
    slug: 'tang-follow-facebook',
    heading: 'Tăng follow Facebook',
    description: 'Tham khảo dịch vụ tăng follow FB, tăng người theo dõi trang cá nhân và Fanpage Facebook tại NoScam.vn.',
    group: 'social',
    platform: 'facebook',
    category: 'follow',
  },
  {
    slug: 'tang-follow-tiktok',
    heading: 'Tăng follow TikTok',
    description: 'Tham khảo các lựa chọn tăng người theo dõi TikTok, phát triển kênh và bảng giá tại NoScam.vn.',
    group: 'social',
    platform: 'tiktok',
    category: 'follow',
  },
  {
    slug: 'tang-follow-instagram',
    heading: 'Tăng follow Instagram',
    description: 'Tìm hiểu dịch vụ tăng follow IG, tăng followers Instagram và các lựa chọn phát triển tài khoản.',
    group: 'social',
    platform: 'instagram',
    category: 'follow',
  },
  {
    slug: 'tang-like-facebook',
    heading: 'Tăng like Facebook',
    description: 'Tham khảo các lựa chọn tăng lượt thích và tương tác bài viết Facebook tại NoScam.vn.',
    group: 'social',
    platform: 'facebook',
    category: 'like',
  },
  {
    slug: 'tang-like-tiktok',
    heading: 'Tăng like và tim TikTok',
    description: 'Tìm hiểu các lựa chọn tăng lượt thích video TikTok và chi phí dịch vụ.',
    group: 'social',
    platform: 'tiktok',
    category: 'like',
  },
  {
    slug: 'tang-like-instagram',
    heading: 'Tăng like Instagram',
    description: 'Tham khảo các lựa chọn tăng lượt thích bài viết Instagram và bảng giá dịch vụ IG.',
    group: 'social',
    platform: 'instagram',
    category: 'like',
  },
  {
    slug: 'tang-view-facebook',
    heading: 'Tăng view Facebook',
    description: 'Tìm hiểu các lựa chọn tăng lượt xem nội dung video trên Facebook.',
    group: 'social',
    platform: 'facebook',
    category: 'view',
  },
  {
    slug: 'tang-view-tiktok',
    heading: 'Tăng view TikTok',
    description: 'Tham khảo các lựa chọn tăng lượt xem video TikTok tại NoScam.vn.',
    group: 'social',
    platform: 'tiktok',
    category: 'view',
  },
  {
    slug: 'tang-view-instagram',
    heading: 'Tăng view Instagram',
    description: 'Tìm hiểu các lựa chọn tăng lượt xem nội dung Instagram và Reels.',
    group: 'social',
    platform: 'instagram',
    category: 'view',
  },
  {
    slug: 'tang-sub-youtube',
    heading: 'Tăng sub YouTube',
    description: 'Tham khảo dịch vụ tăng người đăng ký YouTube và các lựa chọn phát triển kênh.',
    group: 'social',
    platform: 'youtube',
    category: 'follow',
  },
  {
    slug: 'tang-follow-threads',
    heading: 'Tăng follow Threads',
    description: 'Tìm hiểu các lựa chọn tăng người theo dõi và phát triển tài khoản Threads.',
    group: 'social',
    platform: 'threads',
    category: 'follow',
  },
  {
    slug: 'tang-follow-twitter',
    heading: 'Tăng follow Twitter và X',
    description: 'Tham khảo các lựa chọn tăng người theo dõi trên nền tảng X, trước đây là Twitter.',
    group: 'social',
    platform: 'twitter',
    category: 'follow',
  },
  {
    slug: 'mo-khoa-facebook',
    heading: 'Hướng dẫn mở khóa Facebook',
    description: 'Tìm hiểu cách xử lý Facebook bị khóa, bị vô hiệu hóa và khôi phục quyền truy cập hợp lệ.',
    group: 'guide',
    platform: 'facebook',
  },
  {
    slug: 'mo-khoa-tiktok',
    heading: 'Hướng dẫn mở khóa TikTok',
    description: 'Tìm hiểu cách kháng nghị và khôi phục quyền truy cập tài khoản TikTok.',
    group: 'guide',
    platform: 'tiktok',
  },
  {
    slug: 'mo-khoa-instagram',
    heading: 'Hướng dẫn mở khóa Instagram',
    description: 'Hướng dẫn xử lý tài khoản IG bị khóa, vô hiệu hóa hoặc mất quyền truy cập.',
    group: 'guide',
    platform: 'instagram',
  },
  {
    slug: 'lay-lai-facebook-bi-hack',
    heading: 'Cách lấy lại Facebook bị hack',
    description: 'Hướng dẫn khôi phục tài khoản Facebook thuộc quyền sở hữu và bảo vệ thông tin đăng nhập.',
    group: 'guide',
    platform: 'facebook',
  },
  {
    slug: 'khoi-phuc-tai-khoan',
    heading: 'Khôi phục tài khoản mạng xã hội',
    description: 'Tìm hiểu cách khôi phục quyền truy cập tài khoản Facebook, TikTok và Instagram.',
    group: 'guide',
  },
  {
    slug: 'bao-mat-tai-khoan',
    heading: 'Bảo mật tài khoản mạng xã hội',
    description: 'Hướng dẫn bảo vệ tài khoản, xác thực hai yếu tố và phòng tránh đánh cắp thông tin.',
    group: 'guide',
  },
  {
    slug: 'report-facebook',
    heading: 'Hướng dẫn report Facebook',
    description: 'Cách báo cáo tài khoản giả mạo, lừa đảo và nội dung vi phạm trên Facebook.',
    group: 'guide',
    platform: 'facebook',
  },
  {
    slug: 'report-tiktok',
    heading: 'Hướng dẫn report TikTok',
    description: 'Tìm hiểu cách báo cáo nội dung vi phạm và tài khoản giả mạo trên TikTok.',
    group: 'guide',
    platform: 'tiktok',
  },
  {
    slug: 'report-instagram',
    heading: 'Hướng dẫn report Instagram',
    description: 'Hướng dẫn báo cáo tài khoản IG giả mạo, lừa đảo và nội dung vi phạm.',
    group: 'guide',
    platform: 'instagram',
  },
  {
    slug: 'dich-vu-dang-bao',
    heading: 'Dịch vụ đăng báo và PR',
    description: 'Tìm hiểu giải pháp đăng bài báo chí, truyền thông và xây dựng thương hiệu.',
    group: 'digital',
    platform: 'news',
  },
  {
    slug: 'dich-vu-sms',
    heading: 'Dịch vụ SMS',
    description: 'Tìm hiểu thông tin và các lựa chọn dịch vụ SMS tại NoScam.vn.',
    group: 'digital',
    platform: 'sms',
  },
]

const SEO_METADATA = {
  "tang-follow": {
    "heading": "Dịch vụ tăng follow mạng xã hội và bảng giá",
    "title": "Dịch vụ tăng follow Facebook, TikTok, Instagram | NoScam.vn",
    "description": "Xem danh mục và bảng giá dịch vụ tăng follow mạng xã hội tại NoScam.vn. Đặt dịch vụ trực tuyến hoặc liên hệ tư vấn."
  },
  "tang-follow-facebook": {
    "heading": "Dịch vụ tăng follow Facebook và bảng giá",
    "title": "Dịch vụ tăng follow Facebook – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng follow Facebook tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-follow-tiktok": {
    "heading": "Dịch vụ tăng follow TikTok và bảng giá",
    "title": "Dịch vụ tăng follow TikTok – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng follow TikTok tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-follow-instagram": {
    "heading": "Dịch vụ tăng follow Instagram và bảng giá",
    "title": "Dịch vụ tăng follow Instagram – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng follow Instagram tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-like-facebook": {
    "heading": "Dịch vụ tăng like Facebook và bảng giá",
    "title": "Dịch vụ tăng like Facebook – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng like Facebook tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-like-tiktok": {
    "heading": "Dịch vụ tăng like TikTok và bảng giá",
    "title": "Dịch vụ tăng like TikTok – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng like TikTok tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-like-instagram": {
    "heading": "Dịch vụ tăng like Instagram và bảng giá",
    "title": "Dịch vụ tăng like Instagram – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng like Instagram tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-view-facebook": {
    "heading": "Dịch vụ tăng view Facebook và bảng giá",
    "title": "Dịch vụ tăng view Facebook – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng view Facebook tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-view-tiktok": {
    "heading": "Dịch vụ tăng view TikTok và bảng giá",
    "title": "Dịch vụ tăng view TikTok – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng view TikTok tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-view-instagram": {
    "heading": "Dịch vụ tăng view Instagram và bảng giá",
    "title": "Dịch vụ tăng view Instagram – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng view Instagram tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-sub-youtube": {
    "heading": "Dịch vụ tăng sub YouTube và bảng giá",
    "title": "Dịch vụ tăng sub YouTube – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng sub YouTube tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-follow-threads": {
    "heading": "Dịch vụ tăng follow Threads và bảng giá",
    "title": "Dịch vụ tăng follow Threads – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng follow Threads tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "tang-follow-twitter": {
    "heading": "Dịch vụ tăng follow Twitter (X) và bảng giá",
    "title": "Dịch vụ tăng follow Twitter (X) – Bảng giá trực tuyến | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ tăng follow Twitter (X) tại NoScam.vn. Lựa chọn số lượng phù hợp, đặt dịch vụ hoặc liên hệ tư vấn trực tiếp."
  },
  "mo-khoa-facebook": {
    "heading": "Dịch vụ mở khóa Facebook và khôi phục tài khoản",
    "title": "Dịch vụ mở khóa Facebook bị vô hiệu hóa, checkpoint | NoScam.vn",
    "description": "Facebook bị khóa, vô hiệu hóa hoặc mất quyền đăng nhập? Liên hệ NoScam.vn để kiểm tra tình trạng, tư vấn xử lý và báo giá."
  },
  "mo-khoa-tiktok": {
    "heading": "Dịch vụ mở khóa TikTok và hỗ trợ tài khoản bị đình chỉ",
    "title": "Dịch vụ mở khóa TikTok bị cấm, đình chỉ tài khoản | NoScam.vn",
    "description": "TikTok bị cấm, đình chỉ hoặc hạn chế tài khoản? Liên hệ NoScam.vn để kiểm tra tình trạng và tư vấn phương án hỗ trợ."
  },
  "mo-khoa-instagram": {
    "heading": "Dịch vụ mở khóa Instagram và lấy lại tài khoản IG",
    "title": "Dịch vụ mở khóa Instagram bị đình chỉ, mất đăng nhập | NoScam.vn",
    "description": "Instagram bị đình chỉ, khóa tài khoản hoặc mất quyền truy cập? Liên hệ NoScam.vn để được kiểm tra và tư vấn dịch vụ."
  },
  "lay-lai-facebook-bi-hack": {
    "heading": "Dịch vụ hỗ trợ lấy lại Facebook bị hack",
    "title": "Lấy lại Facebook bị hack, mất email và số điện thoại | NoScam.vn",
    "description": "Facebook bị hack, đổi mật khẩu hoặc mất quyền quản trị Fanpage? Liên hệ NoScam.vn để được đánh giá và tư vấn khôi phục."
  },
  "khoi-phuc-tai-khoan": {
    "heading": "Dịch vụ hỗ trợ khôi phục tài khoản mạng xã hội",
    "title": "Khôi phục tài khoản Facebook, Instagram và TikTok | NoScam.vn",
    "description": "Mất quyền truy cập tài khoản mạng xã hội? Liên hệ NoScam.vn để được kiểm tra tình trạng và tư vấn dịch vụ khôi phục."
  },
  "bao-mat-tai-khoan": {
    "heading": "Dịch vụ tư vấn bảo mật tài khoản mạng xã hội",
    "title": "Tư vấn bảo mật Facebook, Instagram và TikTok | NoScam.vn",
    "description": "Cần bảo vệ tài khoản cá nhân, Fanpage hoặc tài khoản kinh doanh? Liên hệ NoScam.vn để được tư vấn bảo mật phù hợp."
  },
  "report-facebook": {
    "heading": "Dịch vụ hỗ trợ báo cáo Facebook vi phạm",
    "title": "Hỗ trợ report Facebook giả mạo, lừa đảo | NoScam.vn",
    "description": "Cần hỗ trợ báo cáo Fanpage giả mạo, tài khoản mạo danh và bài viết lừa đảo? Liên hệ NoScam.vn để được đánh giá bằng chứng và tư vấn."
  },
  "report-tiktok": {
    "heading": "Dịch vụ hỗ trợ báo cáo TikTok vi phạm",
    "title": "Hỗ trợ report TikTok giả mạo, lừa đảo | NoScam.vn",
    "description": "Cần hỗ trợ báo cáo kênh TikTok giả mạo và video có dấu hiệu vi phạm? Liên hệ NoScam.vn để được đánh giá bằng chứng và tư vấn."
  },
  "report-instagram": {
    "heading": "Dịch vụ hỗ trợ báo cáo Instagram vi phạm",
    "title": "Hỗ trợ report Instagram giả mạo, lừa đảo | NoScam.vn",
    "description": "Cần hỗ trợ báo cáo tài khoản IG giả mạo, mạo danh và nội dung vi phạm? Liên hệ NoScam.vn để được đánh giá bằng chứng và tư vấn."
  },
  "dich-vu-dang-bao": {
    "heading": "Dịch vụ đăng báo PR và truyền thông thương hiệu",
    "title": "Dịch vụ đăng báo PR – Bảng giá đăng bài báo chí | NoScam.vn",
    "description": "Tham khảo dịch vụ đăng báo PR tại NoScam.vn. Liên hệ tư vấn lựa chọn trang báo, nội dung, chi phí và thời gian đăng bài."
  },
  "dich-vu-sms": {
    "heading": "Dịch vụ SMS chăm sóc khách hàng",
    "title": "Dịch vụ gửi SMS – Tư vấn và bảng giá | NoScam.vn",
    "description": "Tham khảo dịch vụ SMS tại NoScam.vn. Liên hệ tư vấn nhu cầu gửi thông báo và chăm sóc khách hàng có sự đồng ý."
  }
}

export const SEO_PAGES = entries.map(page => ({
  ...page,
  ...SEO_METADATA[page.slug],
  path: `/${page.slug}`,
  canonical: `${SITE_URL}/${page.slug}`,
  published: false,
}))

export const SEO_PAGE_MAP = Object.fromEntries(
  SEO_PAGES.map(page => [page.path, page])
)

export function getSeoPage(pathname) {
  return Object.hasOwn(SEO_PAGE_MAP, pathname)
    ? SEO_PAGE_MAP[pathname]
    : null
}

export function getPublishedSeoPages() {
  return SEO_PAGES.filter(page => page.published)
}
