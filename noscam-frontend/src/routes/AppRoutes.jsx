import OfficialAlertDetailPage from '../pages/Alerts/OfficialAlertDetailPage'
import {
  lazy,
  Suspense,
} from 'react'
import { Route, Routes, Navigate, useLocation } from 'react-router-dom'

import ProtectedAdminRoute from '../components/admin/ProtectedAdminRoute'
import { PageLoading } from '../components/ui/NoScamUI'
import AppLayout from '../layouts/AppLayout'
import SeoManager from '../seo/SeoManager'

import { SEO_PAGES, getPublishedSeoPages } from '../seo/pages.mjs'

import SitePopupViewer from '../components/popups/SitePopupViewer'

const AdminWebsiteSettingsPage = lazy(() =>
  import('../pages/Admin/AdminWebsiteSettingsPage')
)

const SeoLandingPage = lazy(() =>
  import('../seo/SeoLandingPage')
)

const CommunityPage = lazy(() =>
  import('../pages/Community/CommunityPage')
)

const AdminCommunityPage = lazy(() =>
  import('../pages/Admin/AdminCommunityPage')
)

const HomePage = lazy(() =>
  import(
    '../pages/Home/HomePage'
  ),
)

const SearchPage = lazy(() =>
  import(
    '../pages/Search/SearchPage'
  ),
)

const ReportPage = lazy(() =>
  import(
    '../pages/Report/ReportPage'
  ),
)

const AlertsPage = lazy(() =>
  import(
    '../pages/Alerts/AlertsPage'
  ),
)

const GuidePage = lazy(() =>
  import(
    '../pages/Guide/GuidePage'
  ),
)

const AboutPage = lazy(() =>
  import(
    '../pages/About/AboutPage'
  ),
)

const MediatorsPage = lazy(() =>
  import(
    '../pages/Mediators/MediatorsPage'
  ),
)

const MediatorDetailPage = lazy(() =>
  import(
    '../pages/Mediators/MediatorDetailPage'
  ),
)

const AdminMediatorsPage = lazy(() =>
  import(
    '../pages/Admin/AdminMediatorsPage'
  ),
)

// NOSCAM_HEADER_MANAGER_V1
const AdminHeaderPage = lazy(() =>
  import('../pages/Admin/AdminHeaderPage')
)

const AdminFinancePage = lazy(() =>
  import('../pages/Admin/AdminFinancePage')
)

const AdminDashboardPage = lazy(() =>
  import(
    '../pages/Admin/AdminDashboardPage'
  ),
)

const AdminLoginPage = lazy(() =>
  import(
    '../pages/Admin/AdminLoginPage'
  ),
)

const AdminExchangePage = lazy(() =>
  import('../pages/Admin/AdminExchangePage'),
)

const AdminSocialPage = lazy(() =>
  import(
    '../pages/Admin/AdminSocialPage'
  ),
)

const AdminCustomServicesPage = lazy(() =>
  import('../pages/Admin/AdminCustomServicesPage')
)

const AdminSocialServicesPage = lazy(() =>
  import(
    '../pages/Admin/AdminSocialServicesPage'
  ),
)

const AdminReportsPage = lazy(() =>
  import(
    '../pages/Admin/AdminReportsPage'
  ),
)

const AdminReportDetailPage =
  lazy(() =>
    import(
      '../pages/Admin/AdminReportDetailPage'
    ),
  )

function RouteLoading() {
  return <PageLoading message="Đang tải NoScam.vn..." />
}

const AdminSocialOrdersPage = lazy(() =>
  import('../pages/Admin/AdminSocialOrdersPage')
)

const AdminSocialCustomersPage = lazy(() =>
  import('../pages/Admin/AdminSocialCustomersPage'),
)


const LoginPage = lazy(() =>
  import('../pages/LoginPage')
)

const RegisterPage = lazy(() =>
  import('../pages/RegisterPage')
)

const MarketingHomePage = lazy(() =>
  import('../pages/MarketingHomePage')
)

const SocialServicesPage = lazy(() =>
  import('../pages/SocialServicesPage')
)

// NOSCAM_DIGITAL_LEGACY_REDIRECT_V1
function LegacyDigitalServicesRedirect() {
  const location = useLocation()
  const params = new URLSearchParams(location.search)
  const oldPlatform = String(params.get('platform') || '').toLowerCase()

  if (oldPlatform === 'sms' || oldPlatform === 'news') {
    params.set('platform', oldPlatform)
    params.delete('category')
  } else {
    if (oldPlatform && oldPlatform !== 'digital') {
      params.set('digital_platform', oldPlatform)
    }

    if (params.has('category')) {
      params.set('digital_category', params.get('category'))
      params.delete('category')
    }

    params.set('platform', 'digital')
  }

  return (
    <Navigate
      to={'/social-services?' + params.toString() + location.hash}
      replace
    />
  )
}

const DigitalServiceDetailPage = lazy(() =>
  import('../pages/DigitalServiceDetailPage')
)

const MyDigitalOrdersPage = lazy(() =>
  import('../pages/MyDigitalOrdersPage')
)

const GuestDigitalOrderLookupPage = lazy(() =>
  import('../pages/GuestDigitalOrderLookupPage')
)

const ExchangePage = lazy(() =>
  import('../pages/Exchange/ExchangePage')
)

const CustomerSpendingPage = lazy(() =>
  import('../pages/CustomerSpendingPage')
)

const WalletPage = lazy(() =>
  import('../pages/WalletPage')
)

const MyOrdersPage = lazy(() =>
  import('../pages/MyOrdersPage')
)

const ProfilePage = lazy(() =>
  import('../pages/ProfilePage')
)


const AdminDigitalTabsPage = lazy(() =>
  import('../pages/Admin/AdminDigitalTabsPage')
)

const AdminDigitalServicesPage = lazy(() =>
  import('../pages/Admin/AdminDigitalServicesPage')
)

const AdminDigitalOrdersPage = lazy(() =>
  import('../pages/Admin/AdminDigitalOrdersPage')
)

const AdminChatPage = lazy(() =>
  import('../pages/Admin/AdminChatPage')
)

const AdminPopupsPage = lazy(() =>
  import('../pages/Admin/AdminPopupsPage')
)

const AdminControlCenterPage = lazy(() =>
  import('../pages/Admin/AdminControlCenterPage')
)

const AdminSeoPage = lazy(() =>
  import('../pages/Admin/AdminSeoPage')
)

function PublicLayout() {
  return (
    <>
      <AppLayout />
      <SitePopupViewer />
    </>
  )
}

function AppRoutes() {
  return (
    <Suspense
      fallback={<RouteLoading />}
    >
      <SeoManager />
      <Routes>
        <Route
          element={<PublicLayout />}
        >
          {(import.meta.env.DEV
            ? SEO_PAGES
            : getPublishedSeoPages()
          ).map(page => (
            <Route
              key={page.path}
              path={page.path}
              element={<SeoLandingPage page={page} />}
            />
          ))}

          <Route
            path="/"
            element={<MarketingHomePage />}
          />

          <Route
            path="/home"
            element={<HomePage />}
          />

          <Route
            path="/search"
            element={<SearchPage />}
          />

          <Route
            path="/community"
            element={<CommunityPage />}
          />

          <Route
            path="/report"
            element={<ReportPage />}
          />

          <Route
            path="/alerts"
            element={<AlertsPage />}
          />

          <Route
            path="/alerts/official/:id"
            element={<OfficialAlertDetailPage />}
          />


          <Route
            path="/mediators"
            element={<MediatorsPage />}
          />

          <Route
            path="/mediators/:code"
            element={<MediatorDetailPage />}
          />

          <Route
            path="/guide"
            element={<GuidePage />}
          />

          <Route
            path="/about"
            element={<AboutPage />}
          />

          <Route
            path="/social-services"
            element={<SocialServicesPage />}
          />

          <Route
            path="/digital-services"
            element={<LegacyDigitalServicesRedirect />}
          />

          <Route
            path="/digital-services/:id"
            element={<DigitalServiceDetailPage />}
          />

          <Route
            path="/digital/guest/lookup"
            element={<GuestDigitalOrderLookupPage />}
          />
        <Route
            path="/my-digital-orders"
            element={<MyDigitalOrdersPage />}
          />

          <Route
            path="/exchange"
            element={<ExchangePage />}
          />

          <Route
            path="/spending"
            element={<CustomerSpendingPage />}
          />

          <Route
            path="/wallet"
            element={<WalletPage />}
          />

          <Route
            path="/profile"
            element={<ProfilePage />}
          />

          <Route
            path="/my-orders"
            element={<MyOrdersPage />}
          />

          <Route
            path="/login"
            element={<LoginPage />}
          />

          <Route
            path="/register"
            element={<RegisterPage />}
          />
        </Route>

        <Route
          path="/admin/login"
          element={
            <AdminLoginPage />
          }
        />

        <Route
          path="/admin/website-settings"
          element={
            <ProtectedAdminRoute adminOnly>
              <AdminWebsiteSettingsPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/header"
          element={
            <ProtectedAdminRoute>
              <AdminHeaderPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/finance"
          element={
            <ProtectedAdminRoute>
              <AdminFinancePage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin"
          element={
            <ProtectedAdminRoute>
              <AdminDashboardPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/mediators"
          element={
            <ProtectedAdminRoute>
              <AdminMediatorsPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/exchange"
          element={
            <ProtectedAdminRoute>
              <AdminExchangePage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/social"
          element={
            <ProtectedAdminRoute>
              <AdminSocialPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/social/providers"
          element={
            <ProtectedAdminRoute>
              <AdminSocialPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/social/custom-services"
          element={
            <ProtectedAdminRoute>
              <AdminCustomServicesPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/social/services"
          element={
            <ProtectedAdminRoute>
              <AdminSocialServicesPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/social/orders"
          element={
            <ProtectedAdminRoute>
              <AdminSocialOrdersPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/social/customers"
          element={
            <ProtectedAdminRoute>
              <AdminSocialCustomersPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/users"
          element={
            <ProtectedAdminRoute>
              <AdminSocialCustomersPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/popups"
          element={
            <ProtectedAdminRoute>
              <AdminPopupsPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/control-center"
          element={
            <ProtectedAdminRoute adminOnly>
              <AdminControlCenterPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/seo"
          element={
            <ProtectedAdminRoute adminOnly>
              <AdminSeoPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/community"
          element={
            <ProtectedAdminRoute>
              <AdminCommunityPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/reports"
          element={
            <ProtectedAdminRoute>
              <AdminReportsPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/reports/:id"
          element={
            <ProtectedAdminRoute>
              <AdminReportDetailPage />
            </ProtectedAdminRoute>
          }
        />
        <Route
          path="/admin/digital/services"
          element={
            <ProtectedAdminRoute>
              <AdminDigitalTabsPage />
            </ProtectedAdminRoute>
          }
        />

        <Route
          path="/admin/digital/orders"
          element={<Navigate to="/admin/digital/services" replace />}
        />

        <Route
          path="/admin/chat"
          element={
            <ProtectedAdminRoute>
              <AdminChatPage />
            </ProtectedAdminRoute>
          }
        />

      </Routes>
    </Suspense>
  )
}

export default AppRoutes
