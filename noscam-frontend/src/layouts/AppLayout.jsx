import { PublicWebsiteFeaturesProvider } from '../components/PublicWebsiteFeatures'
import { PublicWebsiteSettingsProvider } from '../components/PublicWebsiteSettings'
import WebsiteNotice from '../components/WebsiteNotice'
import PwaStatus from '../pwa/PwaStatus'
import WebsiteVisitTracker from '../components/WebsiteVisitTracker'
import LivePresenceTracker from '../components/LivePresenceTracker'
import { Outlet } from 'react-router-dom'

import Header from '../components/layout/Header'
import Footer from '../components/layout/Footer'
import CustomerChat from '../components/chat/CustomerChat'

function AppLayout() {
  return (
    <PublicWebsiteSettingsProvider>
      <PublicWebsiteFeaturesProvider>
      <div className="flex min-h-screen flex-col bg-white text-slate-900">
      <Header />
      <WebsiteNotice />
      <PwaStatus />

      <main className="flex-1">
        <WebsiteVisitTracker />
        <LivePresenceTracker />
        <Outlet />
      </main>

      <Footer />
      <CustomerChat />
    </div>
    </PublicWebsiteFeaturesProvider>
    </PublicWebsiteSettingsProvider>
  )
}

export default AppLayout