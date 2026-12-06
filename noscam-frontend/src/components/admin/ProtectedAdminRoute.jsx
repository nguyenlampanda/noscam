import AdminFloatingChat from './AdminFloatingChat'
import {
  useEffect,
  useState,
} from 'react'

import {
  Navigate,
} from 'react-router-dom'

import {
  adminService,
  getAdminToken,
} from '../../services/adminService'

function ProtectedAdminRoute({
  children,
  adminOnly = false,
}) {
  const [status, setStatus] =
    useState(
      getAdminToken()
        ? 'checking'
        : 'guest',
    )

  useEffect(() => {
    let active = true

    if (!getAdminToken()) {
      // oxlint-disable-next-line react/set-state-in-effect
      setStatus('guest')

      return () => {
        active = false
      }
    }

    async function verify() {
      try {
        const result = await adminService.me()

        if (!active) return

        if (adminOnly && result?.data?.user?.role !== 'admin') {
          setStatus('forbidden')
          return
        }

        if (active) {
          setStatus(
            'authenticated',
          )
        }
      } catch {
        if (active) {
          setStatus('guest')
        }
      }
    }

    verify()

    return () => {
      active = false
    }
  }, [adminOnly])

  // NOSCAM_AUTH_48H_ADMIN_ROUTE
  useEffect(() => {
    const onExpired = (event) => {
      if (event.detail?.key === 'noscam_admin_token') {
        setStatus('guest')
      }
    }

    window.addEventListener('noscam-auth-expired', onExpired)
    return () => {
      window.removeEventListener('noscam-auth-expired', onExpired)
    }
  }, [])

  if (
    status === 'checking'
  ) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-slate-50">
        <div className="rounded-2xl border border-slate-200 bg-white px-6 py-5 text-sm font-medium text-slate-500 shadow-sm">
          Đang kiểm tra phiên
          đăng nhập...
        </div>
      </div>
    )
  }

  if (status === 'guest') {
    return (
      <Navigate
        to="/admin/login"
        replace
      />
    )
  }

  if (status === 'forbidden') {
    return (
      <div className="flex min-h-screen items-center justify-center bg-slate-50 p-6">
        <div className="rounded-2xl border bg-white p-6 text-center">
          <h1 className="text-xl font-bold">Không có quyền truy cập</h1>
          <p className="my-3 text-sm text-slate-600">
            Chỉ Admin mới có quyền truy cập chức năng này.
          </p>
          <button
            className="rounded-xl bg-blue-600 px-4 py-2 text-white"
            onClick={() => window.history.back()}
          >
            Quay lại
          </button>
        </div>
      </div>
    )
  }

  return <>{children}<AdminFloatingChat /></>
}

export default ProtectedAdminRoute