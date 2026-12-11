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
    "heading": "Bảng giá dịch vụ lượt theo dõi đa nền tảng",
    "title": "Dịch vụ tăng follow đa nền tảng, bảng giá | NoScam.vn",
    "description": "So sánh danh mục follow Facebook, Instagram, TikTok, YouTube, Threads và Twitter X tại NoScam.vn.",
    "keywords": "tăng follow, dịch vụ tăng follow, bảng giá follow, mua follower, tăng người theo dõi mạng xã hội"
  },
  "tang-follow-facebook": {
    "heading": "Dịch vụ tăng follow Facebook và bảng giá trực tuyến",
    "title": "Tăng follow Facebook, bảng giá lượt theo dõi | NoScam.vn",
    "description": "Tham khảo bảng giá follow Facebook, giới hạn số lượng và điều kiện từng kênh tại NoScam.vn trước khi đặt dịch vụ.",
    "keywords": "tăng follow Facebook, tăng sub Facebook, mua follow Facebook, giá follow Facebook, lượt theo dõi Facebook"
  },
  "tang-follow-tiktok": {
    "heading": "Dịch vụ tăng follow TikTok và bảng giá trực tuyến",
    "title": "Tăng follow TikTok, bảng giá người theo dõi | NoScam.vn",
    "description": "Tham khảo các kênh follow TikTok, đơn giá và giới hạn đặt dịch vụ tại NoScam.vn.",
    "keywords": "tăng follow TikTok, mua follow TikTok, giá follow TikTok, tăng follower TikTok, người theo dõi TikTok"
  },
  "tang-follow-instagram": {
    "heading": "Tăng follow Instagram và bảng giá dịch vụ trực tuyến",
    "title": "Dịch vụ tăng follow Instagram, bảng giá follow IG | NoScam.vn",
    "description": "Tham khảo các kênh tăng follow Instagram tại NoScam.vn, so sánh giá, số lượng tối thiểu và điều kiện dịch vụ trước khi đặt.",
    "keywords": "tăng follow Instagram, tăng follow IG, mua follow Instagram, giá follow Instagram, dịch vụ tăng follow Instagram, follow Instagram Việt Nam"
  },
  "tang-like-facebook": {
    "heading": "Dịch vụ tăng like Facebook và bảng giá trực tuyến",
    "title": "Tăng like Facebook, bảng giá lượt thích bài viết | NoScam.vn",
    "description": "Xem bảng giá lượt thích Facebook, lựa chọn kênh và kiểm tra điều kiện dịch vụ trước khi đặt tại NoScam.vn.",
    "keywords": "tăng like Facebook, mua like Facebook, tăng like bài viết, giá like Facebook, lượt thích Facebook"
  },
  "tang-like-tiktok": {
    "heading": "Dịch vụ lượt thích TikTok và bảng giá trực tuyến",
    "title": "Tăng like TikTok, bảng giá lượt thích video | NoScam.vn",
    "description": "Xem giá like TikTok, điều kiện từng kênh và giới hạn số lượng trước khi đặt tại NoScam.vn.",
    "keywords": "tăng like TikTok, mua like TikTok, giá like TikTok, tăng tim TikTok, lượt thích TikTok"
  },
  "tang-like-instagram": {
    "heading": "Tăng like Instagram và bảng giá lượt thích",
    "title": "Dịch vụ tăng like Instagram, bảng giá like IG | NoScam.vn",
    "description": "Tham khảo bảng giá like Instagram, các kênh lượt thích và giới hạn số lượng tại NoScam.vn. Kiểm tra điều kiện trước khi đặt dịch vụ.",
    "keywords": "tăng like Instagram, tăng like IG, mua like Instagram, giá like Instagram, like Instagram Việt Nam, dịch vụ tăng like Instagram"
  },
  "tang-view-facebook": {
    "heading": "Dịch vụ lượt xem video Facebook và bảng giá",
    "title": "Tăng view Facebook, bảng giá lượt xem video | NoScam.vn",
    "description": "Tham khảo giá view Facebook, giới hạn số lượng và định dạng video được hỗ trợ tại NoScam.vn.",
    "keywords": "tăng view Facebook, mua view Facebook, tăng view video Facebook, giá view Facebook, lượt xem Facebook"
  },
  "tang-view-tiktok": {
    "heading": "Dịch vụ lượt xem TikTok và bảng giá trực tuyến",
    "title": "Tăng view TikTok, bảng giá lượt xem video | NoScam.vn",
    "description": "Tham khảo giá view TikTok, giới hạn số lượng và điều kiện dịch vụ lượt xem video tại NoScam.vn.",
    "keywords": "tăng view TikTok, mua view TikTok, giá view TikTok, tăng lượt xem TikTok, view video TikTok"
  },
  "tang-view-instagram": {
    "heading": "Tăng view Instagram Reels và bảng giá trực tuyến",
    "title": "Dịch vụ tăng view Instagram Reels, bảng giá lượt xem | NoScam.vn",
    "description": "Tham khảo bảng giá dịch vụ lượt xem Instagram Reels tại NoScam.vn. Kiểm tra số lượng, định dạng nội dung và điều kiện trước khi đặt.",
    "keywords": "tăng view Instagram, tăng view Instagram Reels, mua view IG, giá view Instagram, dịch vụ tăng lượt xem Reels"
  },
  "tang-sub-youtube": {
    "heading": "Dịch vụ lượt đăng ký YouTube và bảng giá trực tuyến",
    "title": "Tăng sub YouTube, bảng giá lượt đăng ký kênh | NoScam.vn",
    "description": "Tham khảo bảng giá sub YouTube, giới hạn số lượng và điều kiện dịch vụ tại NoScam.vn.",
    "keywords": "tăng sub YouTube, mua sub YouTube, giá sub YouTube, tăng subscriber YouTube, lượt đăng ký YouTube"
  },
  "tang-follow-threads": {
    "heading": "Dịch vụ tăng follow Threads và bảng giá",
    "title": "Tăng follow Threads, bảng giá người theo dõi | NoScam.vn",
    "description": "Tham khảo giá follow Threads, giới hạn số lượng và điều kiện từng kênh tại NoScam.vn.",
    "keywords": "tăng follow Threads, mua follow Threads, giá follow Threads, follower Threads, lượt theo dõi Threads"
  },
  "tang-follow-twitter": {
    "heading": "Dịch vụ tăng follow Twitter (X) và bảng giá",
    "title": "Tăng follow Twitter X, bảng giá lượt theo dõi | NoScam.vn",
    "description": "Tham khảo giá follower Twitter X, giới hạn số lượng và điều kiện dịch vụ tại NoScam.vn.",
    "keywords": "tăng follow Twitter, tăng follow X, mua follow Twitter, giá follow Twitter, follower X"
  },
  "mo-khoa-facebook": {
    "heading": "Dịch vụ mở khóa Facebook bị khóa, vô hiệu hóa và đình chỉ",
    "title": "Dịch vụ mở khóa Facebook bị vô hiệu hóa, checkpoint | NoScam.vn",
    "description": "Facebook bị khóa, checkpoint hoặc vô hiệu hóa? NoScam.vn hỗ trợ đánh giá tình trạng tài khoản chính chủ, tư vấn khả năng khôi phục và báo giá theo từng trường hợp.",
    "keywords": "dịch vụ mở khóa Facebook, mở khóa FB, mở khóa nick Facebook, Facebook bị vô hiệu hóa, Facebook bị đình chỉ, mở khóa checkpoint Facebook, chi phí mở khóa Facebook, khôi phục tài khoản Facebook chính chủ"
  },
  "mo-khoa-tiktok": {
    "heading": "Dịch vụ mở khóa TikTok chính chủ",
    "title": "Dịch vụ mở khóa TikTok bị đình chỉ, cấm tài khoản | NoScam.vn",
    "description": "TikTok bị đình chỉ, cấm tài khoản, hạn chế LIVE hoặc mất quyền truy cập? Liên hệ NoScam.vn để đánh giá tình trạng và phạm vi hỗ trợ.",
    "keywords": "dịch vụ mở khóa TikTok, TikTok bị đình chỉ, TikTok bị cấm tài khoản, khôi phục kênh TikTok, TikTok bị khóa"
  },
  "mo-khoa-instagram": {
    "heading": "Dịch vụ mở khóa Instagram chính chủ",
    "title": "Dịch vụ mở khóa Instagram bị đình chỉ, vô hiệu hóa | NoScam.vn",
    "description": "Instagram bị đình chỉ, vô hiệu hóa hoặc mất quyền đăng nhập? Liên hệ NoScam.vn để đánh giá hồ sơ, chi phí và phạm vi hỗ trợ.",
    "keywords": "dịch vụ mở khóa Instagram, Instagram bị đình chỉ, Instagram bị vô hiệu hóa, lấy lại tài khoản IG, khôi phục Instagram"
  },
  "lay-lai-facebook-bi-hack": {
    "heading": "Dịch vụ lấy lại Facebook bị hack chính chủ",
    "title": "Lấy lại Facebook bị hack, hỗ trợ khôi phục | NoScam.vn",
    "description": "Facebook bị hack, đổi mật khẩu, email hoặc số điện thoại? Liên hệ NoScam.vn để đánh giá tình trạng, phạm vi hỗ trợ và chi phí khôi phục.",
    "keywords": "dịch vụ lấy lại Facebook bị hack, Facebook bị đổi email, Facebook bị đổi số điện thoại, khôi phục Facebook chính chủ"
  },
  "khoi-phuc-tai-khoan": {
    "heading": "Dịch vụ khôi phục tài khoản mạng xã hội",
    "title": "Dịch vụ khôi phục tài khoản mạng xã hội chính chủ | NoScam.vn",
    "description": "Mất quyền truy cập Facebook, Instagram hoặc TikTok? NoScam.vn hỗ trợ phân loại nhu cầu và đánh giá khả năng khôi phục tài khoản chính chủ.",
    "keywords": "dịch vụ khôi phục tài khoản mạng xã hội, lấy lại tài khoản chính chủ, hỗ trợ mất quyền truy cập, khôi phục tài khoản online"
  },
  "bao-mat-tai-khoan": {
    "heading": "Dịch vụ bảo mật tài khoản mạng xã hội chính chủ",
    "title": "Dịch vụ bảo mật tài khoản Facebook, Instagram, TikTok | NoScam.vn",
    "description": "Đánh giá rủi ro bảo mật Facebook, Instagram, TikTok và quyền quản trị tài sản kinh doanh. Liên hệ NoScam.vn để được tư vấn phạm vi hỗ trợ.",
    "keywords": "dịch vụ bảo mật tài khoản, bảo mật Facebook, bảo mật Instagram, bảo mật TikTok, bảo vệ tài khoản mạng xã hội, bảo mật Fanpage"
  },
  "report-facebook": {
    "heading": "Dịch vụ hỗ trợ báo cáo vi phạm Facebook",
    "title": "Report Facebook lừa đảo, giả mạo | NoScam.vn",
    "description": "Facebook hoặc Fanpage giả mạo, mạo danh thương hiệu, có dấu hiệu lừa đảo? Liên hệ NoScam.vn để đánh giá bằng chứng và hỗ trợ báo cáo hợp lệ.",
    "keywords": "dịch vụ report Facebook, báo cáo Fanpage lừa đảo, report Facebook giả mạo, báo cáo tài khoản mạo danh, báo cáo vi phạm Facebook"
  },
  "report-tiktok": {
    "heading": "Dịch vụ hỗ trợ báo cáo vi phạm TikTok",
    "title": "Dịch vụ report TikTok giả mạo, video vi phạm | NoScam.vn",
    "description": "TikTok giả mạo cá nhân, thương hiệu hoặc sử dụng trái phép video? Liên hệ NoScam.vn để đánh giá bằng chứng và phạm vi báo cáo hợp lệ.",
    "keywords": "dịch vụ report TikTok, báo cáo tài khoản TikTok giả mạo, report video TikTok, báo cáo TikTok lừa đảo, báo cáo vi phạm TikTok"
  },
  "report-instagram": {
    "heading": "Dịch vụ hỗ trợ báo cáo vi phạm Instagram",
    "title": "Report Instagram lừa đảo, giả mạo | NoScam.vn",
    "description": "Hỗ trợ đánh giá tài khoản Instagram giả mạo, sao chép hình ảnh và mạo danh cửa hàng. Liên hệ NoScam.vn để xác định phạm vi báo cáo hợp lệ.",
    "keywords": "dịch vụ report Instagram, báo cáo Instagram giả mạo, report IG, báo cáo tài khoản Instagram mạo danh, báo cáo hình ảnh Instagram"
  },
  "dich-vu-dang-bao": {
    "heading": "Dịch vụ đăng báo PR và bảng giá đăng bài trực tuyến",
    "title": "Dịch vụ đăng báo PR, bảng giá booking bài viết | NoScam.vn",
    "description": "Tham khảo bảng giá đăng báo PR tại NoScam.vn. Lựa chọn website, xác nhận nội dung và điều kiện xuất bản trước khi đặt dịch vụ.",
    "keywords": "dịch vụ đăng báo, đăng báo PR, booking báo chí, bảng giá đăng báo, đăng bài PR, dịch vụ truyền thông thương hiệu"
  },
  "dich-vu-sms": {
    "heading": "Dịch vụ SMS thông báo và chăm sóc khách hàng",
    "title": "Dịch vụ gửi SMS, bảng giá gói tin nhắn | NoScam.vn",
    "description": "Tham khảo bảng giá gói SMS tại NoScam.vn. Đặt dịch vụ trực tuyến hoặc liên hệ xác nhận nội dung, phạm vi gửi và điều kiện tiếp nhận.",
    "keywords": "dịch vụ SMS, dịch vụ gửi tin nhắn SMS, SMS chăm sóc khách hàng, SMS thông báo, bảng giá SMS, gửi SMS doanh nghiệp"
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
