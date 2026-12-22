import apiClient from './apiClient'
import { readAuthToken, saveAuthToken, clearAuthToken } from './authExpiry'

const TOKEN_KEY = 'noscam_customer_token'

export function getCustomerToken() {
  return readAuthToken(TOKEN_KEY)
}

export function setCustomerToken(token) {
  saveAuthToken(TOKEN_KEY, token)
  if (typeof window !== 'undefined') {
    window.dispatchEvent(
      new Event('noscam-customer-session-changed')
    )
  }
}

export function removeCustomerToken() {
  clearAuthToken(TOKEN_KEY)
  if (typeof window !== 'undefined') {
    window.dispatchEvent(
      new Event('noscam-customer-session-changed')
    )
  }
}

function authOptions() {
  const token = getCustomerToken()

  return {
    headers: {
      Authorization: `Bearer ${token}`,
    },
  }
}

async function customerRequest(callback) {
  const requestToken = getCustomerToken()

  try {
    return await callback()
  } catch (error) {
    if (
      error?.status === 401 &&
      requestToken === getCustomerToken()
    ) {
      removeCustomerToken()
    }

    throw error
  }
}

const customerService = {

  async homepage(signal) {
    return customerRequest(() =>
      apiClient.get('/customer/homepage', {
        ...authOptions(), signal,
      }),
    )
  },

  async preferences(signal) {
    return customerRequest(() =>
      apiClient.get('/customer/preferences', {
        ...authOptions(), signal,
      }),
    )
  },

  async favoriteService(id) {
    return customerRequest(() =>
      apiClient.put(
        `/customer/preferences/favorites/${encodeURIComponent(id)}`,
        {},
        authOptions(),
      ),
    )
  },

  async unfavoriteService(id) {
    return customerRequest(() =>
      apiClient.delete(
        `/customer/preferences/favorites/${encodeURIComponent(id)}`,
        authOptions(),
      ),
    )
  },

  async saveCustomerLink(data) {
    return customerRequest(() =>
      apiClient.post(
        '/customer/preferences/links',
        data,
        authOptions(),
      ),
    )
  },

  async deleteCustomerLink(id) {
    return customerRequest(() =>
      apiClient.delete(
        `/customer/preferences/links/${encodeURIComponent(id)}`,
        authOptions(),
      ),
    )
  },

  async recordRecentService(id) {
    return customerRequest(() =>
      apiClient.put(
        `/customer/preferences/recent/${encodeURIComponent(id)}`,
        {},
        authOptions(),
      ),
    )
  },

  async clearRecentServices() {
    return customerRequest(() =>
      apiClient.delete(
        '/customer/preferences/recent',
        authOptions(),
      ),
    )
  },


  async spendingAnalytics(filters = {}, signal) {
    const query = new URLSearchParams(filters)

    return customerRequest(() =>
      apiClient.get(
        `/customer/spending-analytics?${query.toString()}`,
        { ...authOptions(), signal },
      ),
    )
  },


  async careNotifications(page = 1, signal) {
    return customerRequest(() =>
      apiClient.get(
        `/customer-care/notifications?page=${encodeURIComponent(page)}`,
        { ...authOptions(), signal },
      ),
    )
  },

  async careUnreadCount(signal) {
    return customerRequest(() =>
      apiClient.get(
        '/customer-care/unread-count',
        { ...authOptions(), signal },
      ),
    )
  },

  async careMarkRead(id) {
    return customerRequest(() =>
      apiClient.post(
        `/customer-care/notifications/${encodeURIComponent(id)}/read`,
        {},
        authOptions(),
      ),
    )
  },

  async careMarkAllRead() {
    return customerRequest(() =>
      apiClient.post(
        '/customer-care/notifications/read-all',
        {},
        authOptions(),
      ),
    )
  },

  async careOrderTimeline(id, page = 1, signal) {
    return customerRequest(() =>
      apiClient.get(
        `/social/orders/${encodeURIComponent(id)}/timeline?page=${encodeURIComponent(page)}`,
        { ...authOptions(), signal },
      ),
    )
  },



  async cancelSocialOrder(orderId) {
    return customerRequest(() =>
      apiClient.post(
        `/social/orders/${encodeURIComponent(orderId)}/cancel`,
        {},
        authOptions(),
      ),
    )
  },


  async register(data) {
    let analyticsSession = null

    try {
      if (
        !localStorage.getItem('noscam_admin_token') &&
        localStorage.getItem('noscam_analytics_optout') !== '1'
      ) {
        const visitor = JSON.parse(
          sessionStorage.getItem('noscam_analytics_session')
        )

        if (
          visitor?.id &&
          visitor.version === 2 &&
          Number.isFinite(visitor.last) &&
          Date.now() - visitor.last >= 0 &&
          Date.now() - visitor.last <= 1800000
        ) {
          analyticsSession = visitor.id
        }
      }
    } catch {
      // Registration remains available without analytics.
    }

    const response = await apiClient.post(
      '/auth/register',
      {
        ...data,
        analytics_session: analyticsSession,
      },
    )

    const token = response?.data?.token

    if (!token) {
      throw new Error(
        'Máy chủ không trả về token.',
      )
    }

    setCustomerToken(token)

    return response.data
  },

  async login(username, password) {
    const response = await apiClient.post(
      '/auth/login',
      {
        username: username.trim(),
        password,
      },
    )

    const token = response?.data?.token

    if (!token) {
      throw new Error(
        'Máy chủ không trả về token.',
      )
    }

    setCustomerToken(token)

    return response.data
  },

  async me(signal) {
    return customerRequest(() =>
      apiClient.get(
        '/auth/me',
        { ...authOptions(), signal },
      ),
    )
  },

  async logout() {
    try {
      if (getCustomerToken()) {
        await apiClient.post(
          '/auth/logout',
          undefined,
          authOptions(),
        )
      }
    } finally {
      removeCustomerToken()
    }
  },

  async services({
    platform = '',
    category = '',
    search = '',
  } = {}) {
    const params = new URLSearchParams()

    if (platform) {
      params.set('platform', platform)
    }

    if (category) {
      params.set('category', category)
    }

    if (search.trim()) {
      params.set('search', search.trim())
    }

    const query = params.toString()

    return apiClient.get(
      `/social/services${
        query ? `?${query}` : ''
      }`,
    )
  },

  async profile() {
    return customerRequest(() =>
      apiClient.get(
        '/profile',
        authOptions(),
      ),
    )
  },

  async updateProfile(data) {
    return customerRequest(() =>
      apiClient.put(
        '/profile',
        data,
        authOptions(),
      ),
    )
  },

  async changePassword(data) {
    return customerRequest(() =>
      apiClient.put(
        '/profile/password',
        data,
        authOptions(),
      ),
    )
  },

  async wallet(signal) {
    return customerRequest(() =>
      apiClient.get(
        '/wallet',
        { ...authOptions(), signal },
      ),
    )
  },

  async transactions() {
    return customerRequest(() =>
      apiClient.get(
        '/wallet/transactions',
        authOptions(),
      ),
    )
  },

  async topups() {
    return customerRequest(() =>
      apiClient.get(
        '/wallet/topups',
        authOptions(),
      ),
    )
  },

  async createTopup(data) {
    return customerRequest(() =>
      apiClient.post(
        '/wallet/topups',
        data,
        authOptions(),
      ),
    )
  },

  async orders(page = 1) {
    return customerRequest(() =>
      apiClient.get(
        `/social/orders?page=${encodeURIComponent(page)}`,
        authOptions(),
      ),
    )
  },

  async digitalOrders(page = 1) {
    return customerRequest(() =>
      apiClient.get(
        `/digital/orders?page=${encodeURIComponent(page)}`,
        authOptions(),
      ),
    )
  },

  async digitalOrder(id) {
    return customerRequest(() =>
      apiClient.get(
        `/digital/orders/${encodeURIComponent(id)}`,
        authOptions(),
      ),
    )
  },

  async createDigitalOrder(data) {
    return customerRequest(() =>
      apiClient.post(
        '/digital/orders',
        data,
        authOptions(),
      ),
    )
  },

  async createGuestDigitalOrder(data) {
    return apiClient.post(
      '/digital/guest/orders',
      data,
    )
  },

  async respondGuestDigitalQuote(orderId, quoteId, lookupToken, action) {
    return apiClient.post(
      `/digital/guest/orders/${encodeURIComponent(orderId)}/quotes/${encodeURIComponent(quoteId)}/respond`,
      { lookup_token: lookupToken, action },
    )
  },

  async lookupGuestDigitalOrder(orderId, lookupToken) {
    return apiClient.post(
      `/digital/guest/orders/${encodeURIComponent(orderId)}/lookup`,
      { lookup_token: lookupToken },
    )
  },

  async customServices(platform = '') {
    const query = platform
      ? `?platform=${encodeURIComponent(platform)}`
      : ''

    return apiClient.get(`/custom-services${query}`)
  },

  async customOrders(page = 1) {
    return customerRequest(() =>
      apiClient.get(
        `/custom-service-orders?page=${encodeURIComponent(page)}`,
        authOptions(),
      ),
    )
  },

  async customOrder(id) {
    return customerRequest(() =>
      apiClient.get(
        `/custom-service-orders/${encodeURIComponent(id)}`,
        authOptions(),
      ),
    )
  },

  async createCustomOrder(data) {
    return customerRequest(() =>
      apiClient.post(
        '/custom-service-orders',
        data,
        authOptions(),
      ),
    )
  },

  async quoteSocialPromotion(data) {
    return customerRequest(() =>
      apiClient.post(
        '/social/orders/promotion-quote',
        data,
        authOptions(),
      ),
    )
  },

  async createOrder(data) {
    return customerRequest(() =>
      apiClient.post(
        '/social/orders',
        data,
        authOptions(),
      ),
    )
  },
}

export default customerService
