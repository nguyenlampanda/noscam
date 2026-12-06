import { SITE_URL, SITE_NAME, HOME_SEO } from './site.mjs'
import { getSeoPage } from './pages.mjs'

export const publicPages = {
  '/social-services': {
    title: 'Tăng tương tác mạng xã hội – Bảng giá và đặt dịch vụ',
    description: 'Xem bảng giá và đặt dịch vụ tăng follow, like, view Facebook, TikTok, Instagram và các nền tảng tại NoScam.vn.',
  },
  '/digital-services': {
    title: 'Dịch vụ số và hỗ trợ tài khoản',
    description: 'Khám phá danh mục dịch vụ số và hỗ trợ tài khoản tại NoScam.vn.',
  },
  '/search': {
    title: 'Kiểm tra lừa đảo – Check Scam',
    description: 'Tra cứu thông tin cảnh báo và kiểm tra rủi ro giao dịch trực tuyến tại NoScam.vn.',
  },
  '/report': {
    title: 'Báo cáo lừa đảo',
    description: 'Gửi thông tin và bằng chứng về các trường hợp nghi ngờ lừa đảo.',
  },
  '/alerts': {
    title: 'Cảnh báo lừa đảo',
    description: 'Tham khảo các thông tin cảnh báo rủi ro giao dịch trực tuyến.',
  },
  '/community': {
    title: 'Cộng đồng NoScam',
    description: 'Chia sẻ thông tin và kinh nghiệm sử dụng dịch vụ trực tuyến.',
  },
  '/mediators': {
    title: 'Trung gian giao dịch',
    description: 'Tham khảo danh mục trung gian giao dịch tại NoScam.vn.',
  },
  '/guide': {
    title: 'Hướng dẫn sử dụng NoScam.vn',
    description: 'Hướng dẫn sử dụng các chức năng và dịch vụ trên NoScam.vn.',
  },
  '/about': {
    title: 'Giới thiệu NoScam.vn',
    description: 'Tìm hiểu nền tảng NoScam.vn và các dịch vụ trực tuyến.',
  },
}

export function resolveSeo(pathname) {
  const path = pathname.replace(/\/+$/, '') || '/'

  if (path === '/') {
    return {
      ...HOME_SEO,
      canonical: `${SITE_URL}/`,
      robots: 'index, follow',
    }
  }

  const landing = getSeoPage(path)

  if (landing) {
    return {
      ...landing,
      robots: landing.published
        ? 'index, follow'
        : 'noindex, follow',
    }
  }

  if (Object.hasOwn(publicPages, path)) {
    const page = publicPages[path]

    return {
      title: `${page.title} | ${SITE_NAME}`,
      description: page.description,
      canonical: `${SITE_URL}${path}`,
      robots: 'index, follow',
    }
  }

  return {
    title: SITE_NAME,
    description: HOME_SEO.description,
    canonical: null,
    robots: 'noindex, follow',
  }
}
