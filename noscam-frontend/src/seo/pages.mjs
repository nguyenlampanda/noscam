import { SITE_URL, SITE_NAME } from './site.mjs'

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

export const SEO_PAGES = entries.map(page => ({
  ...page,
  path: `/${page.slug}`,
  title: `${page.heading} | ${SITE_NAME}`,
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
