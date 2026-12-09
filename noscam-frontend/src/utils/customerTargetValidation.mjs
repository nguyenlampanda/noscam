const platformHosts = {
  facebook: ['facebook.com', 'fb.com', 'fb.watch'],
  instagram: ['instagram.com'],
  tiktok: ['tiktok.com'],
  youtube: ['youtube.com', 'youtu.be'],
  threads: ['threads.net', 'threads.com'],
  twitter: ['twitter.com', 'x.com'],
  telegram: ['t.me', 'telegram.me'],
  shopee: ['shopee.vn', 'shopee.com'],
}

const platformNames = {
  facebook: 'Facebook',
  instagram: 'Instagram',
  tiktok: 'TikTok',
  youtube: 'YouTube',
  threads: 'Threads',
  twitter: 'X / Twitter',
  telegram: 'Telegram',
  shopee: 'Shopee',
}

function matchesHost(host, domain) {
  return host === domain ||
    host.endsWith(`.${domain}`)
}

export function validateCustomerTarget(
  value,
  platform = '',
  category = ''
) {
  const target = String(value || '').trim()

  if (!target) {
    return {
      valid: false,
      empty: true,
      message: 'Vui lòng nhập đường dẫn.',
    }
  }

  let url

  try {
    url = new URL(target)
  } catch {
    return {
      valid: false,
      message: 'Vui lòng nhập đường dẫn đầy đủ bắt đầu bằng https://.',
    }
  }

  if (
    !['http:', 'https:'].includes(url.protocol) ||
    url.username ||
    url.password ||
    !url.hostname.includes('.') ||
    /\s/.test(target)
  ) {
    return {
      valid: false,
      message: 'Định dạng đường dẫn không hợp lệ.',
    }
  }

  const host = url.hostname.toLowerCase()
  const path = url.pathname

  const detected = Object.keys(platformHosts).find(
    key => platformHosts[key].some(
      domain => matchesHost(host, domain)
    )
  )

  const expected = String(platform || '').toLowerCase()
  const type = String(category || '').toLowerCase()

  if (platformHosts[expected] && detected !== expected) {
    return {
      valid: false,
      message: `Vui lòng nhập đường dẫn ${platformNames[expected]}.`,
    }
  }

  if (
    detected &&
    path === '/' &&
    !url.search &&
    !['youtu.be', 'fb.watch'].includes(host)
  ) {
    return {
      valid: false,
      message: 'Vui lòng nhập link tài khoản hoặc nội dung cụ thể.',
    }
  }

  if (
    detected === 'tiktok' &&
    type === 'follow' &&
    /\/(video|photo)\//i.test(path)
  ) {
    return {
      valid: true,
      warning: true,
      message: 'Bạn đang nhập link bài đăng. Dịch vụ follow thường cần link trang cá nhân.',
    }
  }

  if (
    detected === 'instagram' &&
    type === 'follow' &&
    /^\/(p|reel|reels|stories)\//i.test(path)
  ) {
    return {
      valid: true,
      warning: true,
      message: 'Bạn đang nhập link bài đăng thay vì trang cá nhân.',
    }
  }

  if (
    detected === 'youtube' &&
    type === 'follow' &&
    (
      host === 'youtu.be' ||
      /^\/(watch|shorts|live)(\/|$)/i.test(path)
    )
  ) {
    return {
      valid: true,
      warning: true,
      message: 'Dịch vụ đăng ký kênh thường cần đường dẫn kênh YouTube.',
    }
  }

  return {
    valid: true,
    detected,
    message: detected
      ? `Định dạng link ${platformNames[detected]} hợp lệ.`
      : 'Định dạng đường dẫn hợp lệ.',
  }
}
