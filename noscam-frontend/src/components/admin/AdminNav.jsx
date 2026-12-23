import { useEffect, useRef, useState } from 'react'
import { NavLink, useNavigate, useLocation } from 'react-router-dom'
import './admin-compact.css'
import adminService from '../../services/adminService'
import chatService from '../../services/chatService'

const paths = {
  dashboard: 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
  orders: 'M4 7h16l-1 14H5L4 7z M8 8V6a4 4 0 0 1 8 0v2',
  users: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M22 21v-2a4 4 0 0 0-3-4 M16 3a4 4 0 0 1 0 8',
  wallet: 'M20 8V5H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16V8H4 M20 12h-6v5h6',
  chat: 'M21 11a9 9 0 0 1-9 9H3l2-5a9 9 0 1 1 16-4z',
  globe: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20z M2 12h20 M12 2c5 5 5 15 0 20 M12 2c-5 5-5 15 0 20',
  menu: 'M4 6h16 M4 12h16 M4 18h16',
  logout: 'M10 17l5-5-5-5 M15 12H3 M14 3h6v18h-6',
  chevron: 'M6 9l6 6 6-6',
  close: 'M6 6l12 12 M18 6L6 18',
}

function Icon({ name, className = 'h-5 w-5' }) {
  return (
    <svg
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.7"
      strokeLinecap="round"
      strokeLinejoin="round"
      className={className}
      aria-hidden="true"
    >
      <path d={paths[name]} />
    </svg>
  )
}

const groups = [
  {
    label: 'Tổng quan',
    items: [
      ['/admin', 'Dashboard', 'dashboard'],
      ['/admin/control-center', 'Control Center', 'dashboard'],
    ],
  },
  {
    label: 'Kinh doanh',
    items: [
      ['/admin/social/orders', 'Đơn hàng Social', 'orders'],
      ['/admin/digital/services', 'Dịch vụ số', 'orders'],
      ['/admin/social/services', 'Dịch vụ Social', 'menu'],
      ['/admin/social/providers', 'Nhà cung cấp', 'wallet'],
      ['/admin/social/custom-services', 'Dịch vụ khác', 'menu'],
      ['/admin/social', 'Tổng quan Social', 'dashboard'],
      ['/admin/users', 'Khách hàng', 'users'],
    ],
  },
  {
    label: 'Tài chính & hỗ trợ',
    items: [
      ['/admin/finance', 'Tài chính & khuyến mãi', 'wallet'],
      ['/admin/chat', 'Tin nhắn', 'chat'],
    ],
  },
  {
    label: 'Nội dung & cộng đồng',
    items: [
      ['/admin/seo', 'SEO & Blog', 'globe'],
      ['/admin/reports', 'Báo cáo', 'menu'],
      ['/admin/community', 'Cộng đồng', 'users'],
      ['/admin/mediators', 'Trung gian', 'users'],
      ['/admin/exchange', 'Tương tác chéo', 'globe'],
    ],
  },
  {
    label: 'Cài đặt',
    items: [
      ['/admin/popups', 'Thông báo', 'menu'],
      ['/admin/header', 'Quản lý Header', 'menu'],
      ['/admin/website-settings', 'Cấu hình website', 'menu'],
    ],
  },
]

function Badge({ count }) {
  if (!(count > 0)) return null

  return (
    <span
      aria-label={`${count} thông báo chưa đọc`}
      className="inline-flex min-h-[17px] min-w-[17px] shrink-0 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-black leading-none text-white shadow-sm"
    >
      {count > 99 ? '99+' : count}
    </span>
  )
}

const notificationSections = {
  '/admin/social/orders': 'orders',
  '/admin/finance': 'finance',
  '/admin/exchange': 'exchange',
  '/admin/reports': 'reports',
  '/admin/community': 'community',
  '/admin/digital/orders': 'digital_orders',
}

const countValue = value =>
  Math.max(0, Math.floor(Number(value) || 0))

export default function AdminNav({ seasonalTheme = 'default' }) {
  const navigate = useNavigate()
  const location = useLocation()
  const headerRef = useRef(null)
  const [openMenu, setOpenMenu] = useState(null)
  const [collapsed, setCollapsed] = useState(() => {
    try {
      return localStorage.getItem('noscam-admin-sidebar') === '1'
    } catch {
      return false
    }
  })
  const [notifications, setNotifications] = useState({})
  const [unread, setUnread] = useState(0)

  useEffect(() => {
    let active = true
    let running = false
    let refreshPending = false

    async function refreshCounts() {
      if (!active || running || document.visibilityState !== 'visible') return

      running = true

      try {
        await Promise.allSettled([
          adminService.getNotificationCounts().then(response => {
            const data = response?.data ?? response
            if (active && data) {
              setNotifications(data)
            }
          }),
          chatService.admin.unreadCount().then(response => {
            const data = response?.data ?? response
            if (active && data?.unread_count != null) {
              setUnread(countValue(data.unread_count))
            }
          }),
        ])
      } finally {
        running = false
        if (active && refreshPending) {
          refreshPending = false
          void refreshCounts()
        }
      }
    }

    async function initializeCounts() {
      const section = Object.entries(notificationSections).find(
        ([path]) =>
          location.pathname === path ||
          location.pathname.startsWith(path + '/')
      )?.[1]

      if (section && section !== 'orders') {
        try {
          await adminService.markNotificationsRead(section)
          if (active) {
            setNotifications(previous => ({
              ...previous,
              [section]: 0,
            }))
          }
        } catch (error) {
          console.warn('Không thể đánh dấu thông báo đã đọc', error)
        }
      }

      if (active) await refreshCounts()
    }

    function handleChatRead() {
      if (running) {
        refreshPending = true
      } else {
        void refreshCounts()
      }
    }

    window.addEventListener('noscam-chat-unread-refresh', handleChatRead)
    window.addEventListener('noscam-admin-notifications-refresh', handleChatRead)

    initializeCounts()

    const timer = window.setInterval(refreshCounts, 15000)
    document.addEventListener('visibilitychange', refreshCounts)
    window.addEventListener('focus', refreshCounts)

    return () => {
      active = false
      window.clearInterval(timer)
      window.removeEventListener('noscam-chat-unread-refresh', handleChatRead)
      window.removeEventListener('noscam-admin-notifications-refresh', handleChatRead)
      document.removeEventListener('visibilitychange', refreshCounts)
      window.removeEventListener('focus', refreshCounts)
    }
  }, [location.key])

  const counts = {
    '/admin/social/orders': countValue(notifications.orders),
    '/admin/finance': countValue(notifications.finance),
    '/admin/exchange': countValue(notifications.exchange),
    '/admin/reports': countValue(notifications.reports),
    '/admin/community': countValue(notifications.community),
    '/admin/digital/services': countValue(notifications.digital_orders),
    '/admin/chat': unread,
  }

  const totalCount = Object.values(counts)
    .reduce((sum, value) => sum + value, 0)

  const currentPath = location.pathname

  function isCurrent(to) {
    if (to === '/admin/users' && currentPath === '/admin/social/customers') return true
    if (to === '/admin/digital/services' && currentPath === '/admin/digital/orders') return true
    return currentPath === to ||
      (to !== '/admin' && to !== '/admin/social' &&
       currentPath.startsWith(to + '/'))
  }

  const currentTitle = groups.flatMap(group => group.items)
    .find(([to]) => isCurrent(to))?.[1] || 'Quản trị'

  function toggleCollapsed() {
    const next = !collapsed
    setCollapsed(next)
    try {
      localStorage.setItem('noscam-admin-sidebar', next ? '1' : '0')
    } catch {
      // Storage unavailable.
    }
  }

  useEffect(() => {
    setOpenMenu(null)
  }, [location.key])

  useEffect(() => {
    function handleOutside(event) {
      if (!headerRef.current?.contains(event.target)) {
        setOpenMenu(null)
      }
    }

    function handleEscape(event) {
      if (event.key === 'Escape') setOpenMenu(null)
    }

    document.addEventListener('pointerdown', handleOutside)
    document.addEventListener('keydown', handleEscape)

    return () => {
      document.removeEventListener('pointerdown', handleOutside)
      document.removeEventListener('keydown', handleEscape)
    }
  }, [])

  async function handleHeaderNavigation(event, destination) {
    const isOrdersPage =
      location.pathname === '/admin/social/orders' ||
      location.pathname.startsWith('/admin/social/orders/')

    const staysInOrders =
      destination === '/admin/social/orders' ||
      destination.startsWith('/admin/social/orders/')

    if (!isOrdersPage || staysInOrders) return

    if (
      event.defaultPrevented ||
      event.button !== 0 ||
      event.metaKey ||
      event.ctrlKey ||
      event.shiftKey ||
      event.altKey
    ) return

    event.preventDefault()

    try {
      await adminService.markNotificationsRead('orders')

      setNotifications(previous => ({
        ...previous,
        orders: 0,
      }))

      window.dispatchEvent(
        new Event('noscam-admin-notifications-refresh')
      )

      setOpenMenu(null)
      navigate(destination)
    } catch (error) {
      console.warn('Không thể đánh dấu đơn hàng đã đọc', error)
      navigate(destination)
    }
  }

  async function handleLogout() {
    try {
      await adminService.logout()
    } finally {
      navigate('/admin/login', { replace: true })
    }
  }

  return (
    <div
      ref={headerRef}
      className="noscam-admin-navigation"
      data-collapsed={collapsed ? 'true' : 'false'}
    >
      <header
        data-admin-season={seasonalTheme}
        className="noscam-admin-topbar noscam-admin-seasonal-nav"
      >
        <div className="flex min-w-0 items-center gap-2">
          <button
            type="button"
            className="admin-shell-button admin-mobile-toggle"
            aria-label="Mở menu quản trị"
            aria-expanded={openMenu === 'mobile'}
            aria-controls="admin-sidebar"
            onClick={() => setOpenMenu(value => value ? null : 'mobile')}
          >
            <Icon name="menu" className="h-5 w-5" />
            <Badge count={totalCount} />
          </button>
          <button
            type="button"
            className="admin-shell-button admin-desktop-toggle"
            aria-label={collapsed ? 'Mở rộng sidebar' : 'Thu gọn sidebar'}
            aria-expanded={!collapsed}
            onClick={toggleCollapsed}
          >
            <Icon name="menu" className="h-5 w-5" />
          </button>
          <span className="truncate text-sm font-bold text-slate-900">
            {currentTitle}
          </span>
        </div>
        <div className="flex shrink-0 items-center gap-1.5">
          <a href="/" className="admin-shell-button" title="Xem website">
            <Icon name="globe" className="h-4 w-4" />
            <span className="hidden sm:inline">Website</span>
          </a>
          <button
            type="button"
            className="admin-shell-button admin-logout"
            onClick={handleLogout}
            title="Đăng xuất"
            aria-label="Đăng xuất"
          >
            <Icon name="logout" className="h-4 w-4" />
            <span className="hidden sm:inline">Đăng xuất</span>
          </button>
        </div>
      </header>

      {openMenu === 'mobile' && (
        <button
          type="button"
          className="admin-sidebar-overlay"
          aria-label="Đóng menu"
          onClick={() => setOpenMenu(null)}
        />
      )}

      <aside
        id="admin-sidebar"
        className="noscam-admin-sidebar"
        data-mobile-open={openMenu === 'mobile' ? 'true' : 'false'}
      >
        <NavLink
          to="/admin"
          className="admin-sidebar-brand"
          onClick={event => {
            setOpenMenu(null)
            handleHeaderNavigation(event, '/admin')
          }}
        >
          <span className="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-blue-600 font-black text-white">N</span>
          <span className="admin-sidebar-label font-black text-slate-900">NoScam.vn</span>
        </NavLink>

        <button
          type="button"
          className="admin-sidebar-close"
          aria-label="Đóng menu"
          onClick={() => setOpenMenu(null)}
        >
          ×
        </button>

        <nav aria-label="Điều hướng quản trị" className="admin-sidebar-scroll">
          {groups.map(group => (
            <div key={group.label} className="admin-sidebar-group">
              <div className="admin-sidebar-heading">{group.label}</div>
              {group.items.map(([to, label, icon]) => (
                <NavLink
                  key={to}
                  to={to}
                  end={to === '/admin' || to === '/admin/social'}
                  title={label}
                  aria-label={label}
                  className={'admin-sidebar-link' + (isCurrent(to) ? ' is-active' : '')}
                  onClick={event => {
                    setOpenMenu(null)
                    handleHeaderNavigation(event, to)
                  }}
                >
                  <span className="admin-sidebar-icon">
                    <Icon name={icon} className="h-4 w-4" />
                  </span>
                  <span className="admin-sidebar-label">{label}</span>
                  <Badge count={counts[to]} />
                </NavLink>
              ))}
            </div>
          ))}
        </nav>
      </aside>
    </div>
  )
}
