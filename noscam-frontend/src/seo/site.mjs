export const SITE_URL = 'https://noscam.vn'

export const SITE_NAME = 'NoScam.vn'

export const SITE_IMAGE = `${SITE_URL}/brand-share-v1.jpg`
export const SITE_LOGO = `${SITE_URL}/brand-logo-v1.png`

export const HOME_SEO = {
  title: 'NoScam.vn – Tăng Follow, Like, View & Dịch Vụ Mạng Xã Hội',
  description: 'NoScam.vn cung cấp dịch vụ mạng xã hội: tăng follow, like, view Facebook, Instagram, TikTok và YouTube. Bảng giá minh bạch, đặt hàng trực tuyến.',
  path: '/',
}

export const ORGANIZATION_SCHEMA = {
  '@context': 'https://schema.org',
  '@type': 'Organization',
  '@id': `${SITE_URL}/#organization`,
  name: SITE_NAME,
  alternateName: 'NoScam',
  url: `${SITE_URL}/`,
  logo: SITE_LOGO,
  description: HOME_SEO.description,
  sameAs: [
    'https://web.facebook.com/profile.php?id=100066606453594',
    'https://www.instagram.com/tangfollowuytin.dayne/',
  ],
  telephone: '+84909172556',
  contactPoint: {
    '@type': 'ContactPoint',
    telephone: '+84909172556',
    contactType: 'customer support',
    availableLanguage: ['vi'],
  },
}

export const WEBSITE_SCHEMA = {
  '@context': 'https://schema.org',
  '@type': 'WebSite',
  '@id': `${SITE_URL}/#website`,
  name: SITE_NAME,
  alternateName: 'NoScam',
  url: `${SITE_URL}/`,
  inLanguage: 'vi-VN',
  publisher: {
    '@id': `${SITE_URL}/#organization`,
  },
}

export const SITE_CONTACT = {
  phone: '0909172556',
  displayPhone: '0909.172.556',
  zaloUrl: 'https://zalo.me/0909172556',
  facebookUrl: 'https://web.facebook.com/profile.php?id=100066606453594',
  instagramUrl: 'https://www.instagram.com/tangfollowuytin.dayne/',
  website: 'https://noscam.vn',
}
