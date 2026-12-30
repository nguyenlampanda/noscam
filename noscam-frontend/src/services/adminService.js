import apiClient, {
  API_BASE_URL,
} from './apiClient'
import { readAuthToken, saveAuthToken, clearAuthToken } from './authExpiry'

const TOKEN_KEY =
  'noscam_admin_token'

export function getAdminToken() {
  return readAuthToken(TOKEN_KEY)
}

export function setAdminToken(token) {
  saveAuthToken(TOKEN_KEY, token)
}

export function removeAdminToken() {
  clearAuthToken(TOKEN_KEY)
}

function authOptions() {
  const token =
    getAdminToken()

  return {
    headers: {
      Authorization:
        `Bearer ${token}`,
    },
  }
}

async function adminRequest(
  callback,
) {
  try {
    return await callback()
  } catch (error) {
    if (
      error?.status === 401 ||
      error?.status === 403
    ) {
      removeAdminToken()
    }

    throw error
  }
}

export const adminService = {

  liveUsers(signal) {
    if (!getAdminToken()) {
      const error = new Error('Phiên đăng nhập đã hết hạn.')
      error.status = 401
      return Promise.reject(error)
    }

    return apiClient.get(
      '/admin/live-users',
      {
        ...authOptions(),
        signal,
      },
    )
  },

  systemMonitoring() {
    return adminRequest(() =>
      apiClient.get(
        '/admin/control-center/system',
        authOptions(),
      ),
    )
  },

  growthAnalytics(period = '7') {
    return adminRequest(() =>
      apiClient.get(
        `/admin/control-center/growth?period=${encodeURIComponent(period)}`,
        authOptions(),
      ),
    )
  },

  customerAnalytics() {
    return adminRequest(() =>
      apiClient.get(
        '/admin/control-center/customers',
        authOptions(),
      ),
    )
  },

  internalBrowser() {
    return adminRequest(() =>
      apiClient.get(
        '/admin/control-center/internal-browser',
        authOptions(),
      ),
    )
  },

  excludeBrowser() {
    return adminRequest(() =>
      apiClient.post(
        '/admin/control-center/internal-browser',
        {},
        authOptions(),
      ),
    )
  },

  includeBrowser() {
    return adminRequest(() =>
      apiClient.delete(
        '/admin/control-center/internal-browser',
        authOptions(),
      ),
    )
  },

  websiteHealth() {
    return adminRequest(() =>
      apiClient.get(
        '/admin/control-center/health',
        authOptions(),
      ),
    )
  },

  recentSearchConsole() {
    return adminRequest(() =>
      apiClient.get(
        '/admin/control-center/search-console/recent',
        authOptions(),
      ),
    )
  },

  searchConsole(days = 28) {
    return adminRequest(() =>
      apiClient.get(
        `/admin/control-center/search-console?days=${encodeURIComponent(days)}`,
        authOptions(),
      ),
    )
  },

  controlCenterTraffic(hours = 24) {
    return adminRequest(() =>
      apiClient.get(
        `/admin/control-center/traffic?hours=${hours}`,
        authOptions(),
      ),
    )
  },

  internalTraffic() {
    return adminRequest(() =>
      apiClient.get(
        '/admin/control-center/internal-traffic',
        authOptions(),
      ),
    )
  },

  excludeCurrentIp() {
    return adminRequest(() =>
      apiClient.post(
        '/admin/control-center/internal-traffic/exclude-current',
        {},
        authOptions(),
      ),
    )
  },

  addExcludedIp(data) {
    return adminRequest(() =>
      apiClient.post(
        '/admin/control-center/internal-traffic/ips',
        data,
        authOptions(),
      ),
    )
  },

  deleteExcludedIp(id) {
    return adminRequest(() =>
      apiClient.delete(
        `/admin/control-center/internal-traffic/ips/${encodeURIComponent(id)}`,
        authOptions(),
      ),
    )
  },





  seoArticles(query = {}) {
    const params = new URLSearchParams(query)
    return adminRequest(() =>
      apiClient.get(
        `/admin/seo/articles?${params}`,
        authOptions(),
      ),
    )
  },

  seoArticle(id) {
    return adminRequest(() =>
      apiClient.get(
        `/admin/seo/articles/${encodeURIComponent(id)}`,
        authOptions(),
      ),
    )
  },

  createSeoArticle(data) {
    return adminRequest(() =>
      apiClient.post(
        '/admin/seo/articles',
        data,
        authOptions(),
      ),
    )
  },

  updateSeoArticle(id, data) {
    return adminRequest(() =>
      apiClient.put(
        `/admin/seo/articles/${encodeURIComponent(id)}`,
        data,
        authOptions(),
      ),
    )
  },

  deleteSeoArticle(id, version) {
    return adminRequest(() =>
      apiClient.delete(
        `/admin/seo/articles/${encodeURIComponent(id)}?version=${encodeURIComponent(version)}`,
        authOptions(),
      ),
    )
  },

  publishSeoArticle(id, version) {
    return adminRequest(() =>
      apiClient.post(
        `/admin/seo/articles/${encodeURIComponent(id)}/publish`,
        { version },
        authOptions(),
      ),
    )
  },

  unpublishSeoArticle(id, version) {
    return adminRequest(() =>
      apiClient.post(
        `/admin/seo/articles/${encodeURIComponent(id)}/unpublish`,
        { version },
        authOptions(),
      ),
    )
  },


  async getCustomServices(platform = '') {
    const query = platform
      ? `?platform=${encodeURIComponent(platform)}`
      : ''

    return adminRequest(() =>
      apiClient.get(
        `/admin/custom-services${query}`,
        authOptions(),
      ),
    )
  },

  async createCustomService(data) {
    return adminRequest(() =>
      apiClient.post(
        '/admin/custom-services',
        data,
        authOptions(),
      ),
    )
  },

  async updateCustomService(id, data) {
    return adminRequest(() =>
      apiClient.put(
        `/admin/custom-services/${encodeURIComponent(id)}`,
        data,
        authOptions(),
      ),
    )
  },

  async deleteCustomService(id) {
    return adminRequest(() =>
      apiClient.delete(
        `/admin/custom-services/${encodeURIComponent(id)}`,
        authOptions(),
      ),
    )
  },

  async getCustomOrders(filters = {}) {
    const query = new URLSearchParams()

    Object.entries(filters).forEach(([key, value]) => {
      if (value !== '' && value !== null && value !== undefined) {
        query.set(key, String(value))
      }
    })

    return adminRequest(() =>
      apiClient.get(
        `/admin/custom-service-orders?${query.toString()}`,
        authOptions(),
      ),
    )
  },

  async getCustomOrder(id) {
    return adminRequest(() =>
      apiClient.get(
        `/admin/custom-service-orders/${encodeURIComponent(id)}`,
        authOptions(),
      ),
    )
  },

  async updateCustomOrderStatus(id, data) {
    return adminRequest(() =>
      apiClient.patch(
        `/admin/custom-service-orders/${encodeURIComponent(id)}/status`,
        data,
        authOptions(),
      ),
    )
  },


  async login(
    email,
    password,
  ) {
    const response =
      await apiClient.post(
        '/admin/login',
        {
          email:
            email.trim(),

          password,
        },
      )

    const token =
      response?.data?.token

    if (!token) {
      throw new Error(
        'Máy chủ không trả về token đăng nhập.',
      )
    }

    setAdminToken(token)

    return response.data
  },

  async me() {
    return adminRequest(
      () =>
        apiClient.get(
          '/admin/me',
          authOptions(),
        ),
    )
  },

  async logout() {
    try {
      if (getAdminToken()) {
        await apiClient.post(
          '/admin/logout',
          undefined,
          authOptions(),
        )
      }
    } catch {
      // Vẫn xóa token local nếu server
      // không còn nhận phiên hiện tại.
    } finally {
      removeAdminToken()
    }
  },

  getPromotionCodes(page = 1) {
    return adminRequest(() =>
      apiClient.get(`/admin/finance/promotion-codes?page=${page}`, authOptions()),
    )
  },

  createPromotionCode(data) {
    return adminRequest(() =>
      apiClient.post('/admin/finance/promotion-codes', data, authOptions()),
    )
  },

  updatePromotionCode(id, data) {
    return adminRequest(() =>
      apiClient.put(`/admin/finance/promotion-codes/${id}`, data, authOptions()),
    )
  },

  togglePromotionCode(id, is_enabled) {
    return adminRequest(() =>
      apiClient.patch(`/admin/finance/promotion-codes/${id}/toggle`, { is_enabled }, authOptions()),
    )
  },

  getPromotionCodeHistory(id, page = 1) {
    return adminRequest(() =>
      apiClient.get(`/admin/finance/promotion-codes/${id}/history?page=${page}`, authOptions()),
    )
  },

  async getFinancePromotions() {
    return adminRequest(() =>
      apiClient.get('/admin/finance/promotions', authOptions()),
    )
  },

  async createFinancePromotion(data) {
    return adminRequest(() =>
      apiClient.post('/admin/finance/promotions', data, authOptions()),
    )
  },

  async updateFinancePromotion(id, data) {
    return adminRequest(() =>
      apiClient.put(`/admin/finance/promotions/${id}`, data, authOptions()),
    )
  },

  async toggleFinancePromotion(id, is_enabled) {
    return adminRequest(() =>
      apiClient.patch(
        `/admin/finance/promotions/${id}/toggle`,
        { is_enabled },
        authOptions(),
      ),
    )
  },

  async getFinanceSummary(params = {}) {
    const query = new URLSearchParams()
    if (params.from) query.set('from', params.from)
    if (params.to) query.set('to', params.to)
    if (params.topups_page) query.set('topups_page', String(params.topups_page))

    return adminRequest(() =>
      apiClient.get(
        `/admin/finance/summary${query.toString() ? '?' + query.toString() : ''}`,
        authOptions(),
      ),
    )
  },

  async getNotificationCounts() {
    return adminRequest(() =>
      apiClient.get('/admin/notifications', authOptions())
    )
  },

  async markNotificationsRead(section, orderId = null) {
    return adminRequest(() =>
      apiClient.post(
        '/admin/notifications/read',
        { section, ...(orderId != null ? { order_id: orderId } : {}) },
        authOptions(),
      )
    )
  },

  async getDashboard(params = {}) {
    const query = new URLSearchParams()
    if (params.from) query.set('from', params.from)
    if (params.to) query.set('to', params.to)
    return adminRequest(
      () => apiClient.get(
        `/admin/dashboard${query.toString() ? '?' + query.toString() : ''}`,
        authOptions(),
      ),
    )
  },

  async getReports(
    status = 'pending',
    search = '',
    page = 1,
  ) {
    const params =
      new URLSearchParams()

    params.set(
      'status',
      status,
    )

    params.set(
      'page',
      String(page),
    )

    if (search.trim()) {
      params.set(
        'search',
        search.trim(),
      )
    }

    return adminRequest(
      () =>
        apiClient.get(
          `/admin/reports?${params.toString()}`,
          authOptions(),
        ),
    )
  },

  async getReport(id) {
    return adminRequest(
      () =>
        apiClient.get(
          `/admin/reports/${id}`,
          authOptions(),
        ),
    )
  },

  async updateReportStatus(
    id,
    status,
  ) {
    return adminRequest(
      () =>
        apiClient.patch(
          `/admin/reports/${id}/status`,
          { status },
          authOptions(),
        ),
    )
  },

  async getMediators(
    search = '',
    page = 1,
    status = '',
  ) {
    const params =
      new URLSearchParams()

    params.set(
      'page',
      String(page),
    )

    if (search.trim()) {
      params.set(
        'search',
        search.trim(),
      )
    }

    if (status) {
      params.set(
        'status',
        status,
      )
    }

    return adminRequest(
      () =>
        apiClient.get(
          `/admin/mediators?${params.toString()}`,
          authOptions(),
        ),
    )
  },

  async getMediator(id) {
    return adminRequest(
      () =>
        apiClient.get(
          `/admin/mediators/${id}`,
          authOptions(),
        ),
    )
  },

  async createMediator(data) {
    return adminRequest(
      () =>
        apiClient.post(
          '/admin/mediators',
          data,
          authOptions(),
        ),
    )
  },

  async updateMediator(
    id,
    data,
  ) {
    return adminRequest(
      () =>
        apiClient.put(
          `/admin/mediators/${id}`,
          data,
          authOptions(),
        ),
    )
  },

  async uploadMediatorAvatar(id, file) {
    const body = new FormData()
    body.append('avatar', file)
    return adminRequest(() => apiClient.post(
      `/admin/mediators/${id}/avatar`, body, authOptions()
    ))
  },

  async deleteMediatorAvatar(id) {
    return adminRequest(() => apiClient.delete(
      `/admin/mediators/${id}/avatar`, authOptions()
    ))
  },

  async addMediatorDeposit(
    id,
    data,
  ) {
    return adminRequest(
      () =>
        apiClient.post(
          `/admin/mediators/${id}/deposits`,
          data,
          authOptions(),
        ),
    )
  },

  async getSocialDashboard() {
    return adminRequest(
      () =>
        apiClient.get(
          '/admin/social/dashboard',
          authOptions(),
        ),
    )
  },

  async getSocialProviders() {
    return adminRequest(
      () =>
        apiClient.get(
          '/admin/social/providers',
          authOptions(),
        ),
    )
  },

  async updateSocialProvider(
    id,
    data,
  ) {
    return adminRequest(
      () =>
        apiClient.put(
          `/admin/social/providers/${id}`,
          data,
          authOptions(),
        ),
    )
  },

  async testSocialProvider(id) {
    return adminRequest(
      () =>
        apiClient.post(
          `/admin/social/providers/${id}/test`,
          undefined,
          authOptions(),
        ),
    )
  },

  async refreshSocialProviderBalance(id) {
    return adminRequest(
      () =>
        apiClient.post(
          `/admin/social/providers/${id}/refresh-balance`,
          undefined,
          authOptions(),
        ),
    )
  },

  async syncSocialProvider(id) {
    return adminRequest(
      () =>
        apiClient.post(
          `/admin/social/providers/${id}/sync`,
          undefined,
          authOptions(),
        ),
    )
  },

  async getSocialServices(
    platform = '',
    search = '',
  ) {
    const params =
      new URLSearchParams()

    if (platform) {
      params.set(
        'platform',
        platform,
      )
    }

    if (search.trim()) {
      params.set(
        'search',
        search.trim(),
      )
    }

    const query =
      params.toString()

    return adminRequest(
      () =>
        apiClient.get(
          `/admin/social/services${query ? `?${query}` : ''}`,
          authOptions(),
        ),
    )
  },

  async getSocialProviderServices({
    providerId = '',
    platform = '',
    interactionType = '',
    mapped = '',
    providerAvailability = '',
    active = '',
    search = '',
    page = 1,
    perPage = 50,
  } = {}) {
    const params =
      new URLSearchParams()


    if (platform) {
      params.set('platform', platform)
    }

    if (interactionType) {
      params.set('interaction_type', interactionType)
    }

    if (providerAvailability) {
      params.set(
        'provider_availability',
        providerAvailability,
      )
    }

    params.set(
      'page',
      String(page),
    )

    params.set(
      'per_page',
      String(perPage),
    )

    if (providerId) {
      params.set(
        'provider_id',
        String(providerId),
      )
    }

    if (mapped !== '') {
      params.set(
        'mapped',
        String(mapped),
      )
    }

    if (active !== '') {
      params.set(
        'active',
        String(active),
      )
    }

    if (search.trim()) {
      params.set(
        'search',
        search.trim(),
      )
    }

    return adminRequest(
      () =>
        apiClient.get(
          `/admin/social/provider-services?${params.toString()}`,
          authOptions(),
        ),
    )
  },

  async getSmartMappingDashboard(page = 1) {
    return adminRequest(
      () => apiClient.get(
        `/admin/social/smart-mapping/dashboard?page=${encodeURIComponent(page)}`,
        authOptions(),
      ),
    )
  },

  async getSmartMappingSuggestions(id) {
    return adminRequest(
      () =>
        apiClient.get(
          `/admin/social/provider-services/${id}/smart-mapping`,
          authOptions(),
        ),
    )
  },

  async approveSmartMapping(id, data) {
    return adminRequest(
      () =>
        apiClient.post(
          `/admin/social/provider-services/${id}/smart-mapping/approve`,
          data,
          authOptions(),
        ),
    )
  },

  async setSmartMappingEnabled(id, enabled) {
    return adminRequest(
      () =>
        apiClient.patch(
          `/admin/social/provider-services/${id}/smart-mapping/enabled`,
          { enabled },
          authOptions(),
        ),
    )
  },

  async updateSocialProviderService(
    id,
    data,
  ) {
    return adminRequest(
      () =>
        apiClient.patch(
          `/admin/social/provider-services/${id}`,
          data,
          authOptions(),
        ),
    )
  },

  async mapSocialProviderService(
    id,
    data,
  ) {
    return adminRequest(
      () =>
        apiClient.post(
          `/admin/social/provider-services/${id}/map`,
          data,
          authOptions(),
        ),
    )
  },

  async unmapSocialProviderService(
    id,
  ) {
    return adminRequest(
      () =>
        apiClient.delete(
          `/admin/social/provider-services/${id}/map`,
          authOptions(),
        ),
    )
  },

  async createSocialService(data) {
    return adminRequest(
      () =>
        apiClient.post(
          '/admin/social/services',
          data,
          authOptions(),
        ),
    )
  },

  async updateSocialService(
    id,
    data,
  ) {
    return adminRequest(
      () =>
        apiClient.put(
          `/admin/social/services/${id}`,
          data,
          authOptions(),
        ),
    )
  },

  async getSocialAuditOrders({ page = 1 } = {}) {
    return adminRequest(
      () =>
        apiClient.get(
          `/admin/social/orders/audit?page=${encodeURIComponent(page)}`,
          authOptions(),
        ),
    )
  },

  async resolveSocialOrderReconciliation(id, data) {
    return adminRequest(
      () => apiClient.post(
        `/admin/social/orders/${id}/reconcile`,
        data,
        authOptions(),
      ),
    )
  },

  async getSocialOrderReconciliationPreview(id) {
    return adminRequest(
      () => apiClient.get(
        `/admin/social/orders/${id}/reconcile-preview`,
        authOptions(),
      ),
    )
  },

  async getSocialOrderResolutions(id, page = 1) {
    return adminRequest(
      () => apiClient.get(
        `/admin/social/orders/${id}/resolutions?page=${page}`,
        authOptions(),
      ),
    )
  },

  async getSocialOrderAudits(id, page = 1) {
    return adminRequest(
      () => apiClient.get(
        `/admin/social/orders/${id}/audits?page=${page}`,
        authOptions(),
      ),
    )
  },

  async createSocialOrderAudit(id, data) {
    return adminRequest(
      () => apiClient.post(
        `/admin/social/orders/${id}/audits`,
        data,
        authOptions(),
      ),
    )
  },

  async getSocialOrders({
    status = '',
    search = '',
    page = 1,
    orderId = null,
    promotion = '',
  } = {}) {
    const params = new URLSearchParams()

    if (orderId !== null) {
      params.set('order_id', String(orderId))
    }

    if (status) {
      params.set('status', status)
    }

    if (search.trim()) {
      params.set('search', search.trim())
    }

    if (promotion) {
      params.set('promotion', promotion)
    }

    params.set('page', String(page))

    return adminRequest(
      () =>
        apiClient.get(
          `/admin/social/orders?${params.toString()}`,
          authOptions(),
        ),
    )
  },

  async retrySocialOrderApi(id, data) {
    return adminRequest(() => apiClient.post(
      `/admin/social/orders/${id}/retry-api`,
      data,
      authOptions(),
    ))
  },

  async cancelSocialOrderManually(id, reason) {
    return adminRequest(() => apiClient.post(
      `/admin/social/orders/${id}/cancel-manual`,
      { reason, confirmation: 'CONFIRM_MANUAL_REFUND' },
      authOptions(),
    ))
  },

  async cancelSocialOrderWithoutRefund(id, reason) {
    return adminRequest(() => apiClient.post(
      `/admin/social/orders/${id}/cancel-no-refund`,
      { reason, confirmation: 'CANCEL_NO_REFUND' },
      authOptions(),
    ))
  },

  async cancelSocialOrder(id, reason = '') {
    return adminRequest(
      () =>
        apiClient.post(
          `/admin/social/orders/${id}/cancel`,
          { reason },
          authOptions(),
        ),
    )
  },

  async getEvidence(id) {
    const token =
      getAdminToken()

    if (!token) {
      const error =
        new Error(
          'Phiên đăng nhập Admin không hợp lệ.',
        )

      error.status = 401

      throw error
    }

    let response

    try {
      response =
        await fetch(
          `${API_BASE_URL}/admin/evidences/${id}`,
          {
            headers: {
              Accept: '*/*',

              Authorization:
                `Bearer ${token}`,
            },
          },
        )
    } catch {
      throw new Error(
        'Không thể kết nối tới máy chủ để tải evidence.',
      )
    }

    if (!response.ok) {
      if (
        response.status === 401 ||
        response.status === 403
      ) {
        removeAdminToken()
      }

      const error =
        new Error(
          response.status === 401
            ? 'Phiên đăng nhập đã hết hạn.'
            : response.status === 403
              ? 'Bạn không có quyền xem evidence.'
              : response.status === 404
                ? 'Không tìm thấy evidence.'
                : 'Không thể tải evidence.',
        )

      error.status =
        response.status

      throw error
    }

    return response.blob()
  },

  async updateSocialOrderStatus(
    id,
    status,
    extra = {},
  ) {
    return adminRequest(
      () =>
        apiClient.patch(
          `/admin/social/orders/${id}/status`,
          { ...extra, status },
          authOptions(),
        ),
    )
  },

  async getSocialCustomers({
    search = '',
    page = 1,
  } = {}) {
    const params = new URLSearchParams()

    if (search.trim()) {
      params.set('search', search.trim())
    }

    params.set('page', String(page))

    return adminRequest(
      () =>
        apiClient.get(
          `/admin/social/customers?${params.toString()}`,
          authOptions(),
        ),
    )
  },

  async getSocialCustomer(id) {
    return adminRequest(
      () =>
        apiClient.get(
          `/admin/social/customers/${id}`,
          authOptions(),
        ),
    )
  },

  /* NOSCAM_ADMIN_USERS_V1 */
  async updateSocialCustomerProfile(id, payload) {
    return adminRequest(() =>
      apiClient.put(
        `/admin/social/customers/${id}/profile`,
        payload,
        authOptions(),
      ),
    )
  },

  async revokeSocialCustomerSessions(id) {
    return adminRequest(() =>
      apiClient.post(
        `/admin/social/customers/${id}/revoke-sessions`,
        {},
        authOptions(),
      ),
    )
  },

  async adjustSocialCustomerWallet(
    id,
    {
      direction,
      amount,
      note = '',
    },
  ) {
    return adminRequest(
      () =>
        apiClient.post(
          `/admin/social/customers/${id}/wallet`,
          {
            direction,
            amount,
            note,
          },
          authOptions(),
        ),
    )
  },

  async getSocialTopups({
    status = '',
    search = '',
  } = {}) {
    const params =
      new URLSearchParams()

    if (status) {
      params.set('status', status)
    }

    if (search.trim()) {
      params.set(
        'search',
        search.trim(),
      )
    }

    const query = params.toString()

    return adminRequest(
      () =>
        apiClient.get(
          `/admin/social/topups${
            query ? `?${query}` : ''
          }`,
          authOptions(),
        ),
    )
  },

  async manualCreditSocialWallet({
    username,
    amount,
    note = '',
  }) {
    return adminRequest(
      () =>
        apiClient.post(
          '/admin/social/topups/manual-credit',
          {
            username,
            amount,
            note,
          },
          authOptions(),
        ),
    )
  },

  async approveSocialTopup(id) {
    return adminRequest(
      () =>
        apiClient.post(
          `/admin/social/topups/${id}/approve`,
          undefined,
          authOptions(),
        ),
    )
  },

  async rejectSocialTopup(
    id,
    note = '',
  ) {
    return adminRequest(
      () =>
        apiClient.post(
          `/admin/social/topups/${id}/reject`,
          { note },
          authOptions(),
        ),
    )
  },

}

export default adminService