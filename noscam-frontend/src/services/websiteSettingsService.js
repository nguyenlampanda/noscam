import apiClient from './apiClient'
import {
  getAdminToken,
  removeAdminToken,
} from './adminService'

const base = '/admin/website-settings'

async function request(method, path, body, expectedToken) {
  const token = getAdminToken()

  if (!token || (expectedToken && token !== expectedToken)) {
    throw new Error('Phiên đăng nhập đã hết hạn.')
  }

  const controller = new AbortController()
  const timer = setTimeout(() => controller.abort(), 15000)

  const options = {
    signal: controller.signal,
    headers: {
      Authorization: `Bearer ${token}`,
    },
  }

  try {
    const result = method === 'get'
      ? await apiClient.get(path, options)
      : await apiClient[method](path, body, options)

    if (getAdminToken() !== token) {
      throw new Error('Phiên đăng nhập đã thay đổi.')
    }

    if (!result || !Object.hasOwn(result, 'data')) {
      throw new Error('Phản hồi cấu hình không hợp lệ.')
    }

    return result.data
  } catch (error) {
    if (
      error.status === 401 &&
      getAdminToken() === token
    ) {
      removeAdminToken()
      window.dispatchEvent(
        new CustomEvent('noscam-auth-expired', {
          detail: { key: 'noscam_admin_token' },
        })
      )
    }

    if (error.name === 'AbortError') {
      throw new Error(
        'Yêu cầu quá thời gian. Hãy tải lại để kiểm tra kết quả.'
      )
    }

    throw error
  } finally {
    clearTimeout(timer)
  }
}

export const websiteSettingsService = {
  list(expectedToken) {
    return request('get', base, undefined, expectedToken)
  },

  update(key, value, version, reason, expectedToken) {
    return request(
      'put',
      `${base}/${encodeURIComponent(key)}`,
      {
        value,
        expected_version: version,
        reason,
      },
      expectedToken
    )
  },

  history(key, page = 1, expectedToken) {
    return request(
      'get',
      `${base}/${encodeURIComponent(key)}/history?page=${page}`,
      undefined,
      expectedToken
    )
  },

  restore(key, revisionId, version, reason, expectedToken) {
    return request(
      'post',
      `${base}/${encodeURIComponent(key)}/restore`,
      {
        revision_id: revisionId,
        expected_version: version,
        reason,
      },
      expectedToken
    )
  },
}
