import {
  getInstallPrompt,
  clearInstallPrompt,
  wasInstalled,
} from './installPrompt'
import { useEffect, useState } from 'react'

function isStandalone() {
  return (
    window.matchMedia(
      '(display-mode: standalone)'
    ).matches ||
    navigator.standalone === true
  )
}

function isAppleMobile() {
  return (
    /iPhone|iPad|iPod/i.test(navigator.userAgent) ||
    (
      navigator.platform === 'MacIntel' &&
      navigator.maxTouchPoints > 1
    )
  )
}

export default function PwaStatus() {
  const [ready, setReady] = useState(false)
  const [online, setOnline] = useState(true)
  const [installed, setInstalled] = useState(false)
  const [apple, setApple] = useState(false)
  const [prompt, setPrompt] = useState(null)
  const [instructions, setInstructions] = useState(false)
  const [update, setUpdate] = useState(false)
  const [installing, setInstalling] = useState(false)
  const [installError, setInstallError] = useState('')

  useEffect(() => {
    if (!import.meta.env.PROD) return

    let active = true

    const syncOnline = () => {
      setOnline(navigator.onLine)
    }

    const syncInstalled = () => {
      setInstalled(isStandalone() || wasInstalled())
    }

    const display = window.matchMedia(
      '(display-mode: standalone)'
    )

    const capturePrompt = () => {
      setPrompt(getInstallPrompt())
      setInstallError('')
    }

    const onInstalled = () => {
      setInstalled(true)
      setPrompt(null)
      setInstructions(false)
      setInstallError('')
    }

    const onUpdate = () => {
      setUpdate(true)
    }

    syncOnline()
    syncInstalled()
    setApple(isAppleMobile())
    capturePrompt()
    setReady(true)

    window.addEventListener('online', syncOnline)
    window.addEventListener('offline', syncOnline)
    window.addEventListener(
      'noscam-pwa-install-ready',
      capturePrompt
    )
    window.addEventListener(
      'appinstalled',
      onInstalled
    )
    window.addEventListener(
      'noscam-pwa-update',
      onUpdate
    )

    display.addEventListener(
      'change',
      syncInstalled
    )

    if ('serviceWorker' in navigator) {
      navigator.serviceWorker
        .getRegistration('/')
        .then(registration => {
          if (
            active &&
            registration?.waiting &&
            navigator.serviceWorker.controller
          ) {
            setUpdate(true)
          }
        })
        .catch(() => {})
    }

    return () => {
      active = false

      window.removeEventListener(
        'online',
        syncOnline
      )
      window.removeEventListener(
        'offline',
        syncOnline
      )
      window.removeEventListener(
        'noscam-pwa-install-ready',
        capturePrompt
      )
      window.removeEventListener(
        'appinstalled',
        onInstalled
      )
      window.removeEventListener(
        'noscam-pwa-update',
        onUpdate
      )

      display.removeEventListener(
        'change',
        syncInstalled
      )
    }
  }, [])

  async function install() {
    if (!prompt || installing) return

    setInstalling(true)
    setInstallError('')

    try {
      await prompt.prompt()
      const result = await prompt.userChoice

      if (result.outcome === 'accepted') {
        setInstructions(false)
      }
    } catch {
      setInstallError(
        'Không thể mở cửa sổ cài đặt. ' +
        'Vui lòng sử dụng menu của trình duyệt.'
      )
    } finally {
      clearInstallPrompt()
      setPrompt(null)
      setInstalling(false)
    }
  }

  if (!ready) return null

  const canInstall = !installed && (prompt || apple)

  if (
    online &&
    !update &&
    !canInstall &&
    !installError
  ) {
    return null
  }

  return (
    <section
      data-noscam-pwa-status
      aria-label="Trạng thái ứng dụng NoScam"
      className="border-b border-slate-200 bg-slate-50"
    >
      <div className="mx-auto max-w-7xl px-3 py-2 sm:px-5">
        {!online && (
          <div
            role="alert"
            className="rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900"
          >
            <strong>Đang mất kết nối Internet.</strong>
            {' '}Thông tin đang hiển thị có thể chưa
            được cập nhật. Nếu vừa gửi đơn hoặc thanh
            toán, hãy kiểm tra lịch sử khi có mạng
            trước khi thực hiện lại.
          </div>
        )}

        {update && (
          <div
            role="status"
            className="my-1 rounded-xl bg-blue-50 px-3 py-2 text-sm text-blue-900"
          >
            <strong>Đã có phiên bản NoScam mới.</strong>
            {' '}Phiên bản mới sẽ được kích hoạt sau
            khi bạn hoàn tất giao dịch và đóng tất cả
            cửa sổ NoScam đang mở.
          </div>
        )}

        {canInstall && (
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div className="flex min-w-0 items-center gap-2">
              <img
                src="/pwa/icon-192.png"
                alt=""
                width="32"
                height="32"
                className="h-8 w-8 rounded-lg"
              />
              <div>
                <p className="text-sm font-semibold">
                  NoScam.vn
                </p>
                <p className="text-xs text-slate-500">
                  Truy cập nhanh như ứng dụng
                </p>
              </div>
            </div>

            <button
              type="button"
              disabled={!online || installing}
              onClick={
                prompt
                  ? install
                  : () => setInstructions(v => !v)
              }
              aria-expanded={
                prompt ? undefined : instructions
              }
              className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white disabled:opacity-50"
            >
              {installing
                ? 'Đang cài đặt...'
                : 'Cài ứng dụng'}
            </button>
          </div>
        )}

        {instructions && apple && !installed && (
          <div className="mt-2 rounded-xl border border-slate-200 bg-white p-3 text-sm">
            <p className="font-semibold">
              Cài NoScam trên iPhone hoặc iPad
            </p>
            <ol className="mt-2 list-decimal space-y-1 pl-5 text-slate-600">
              <li>Mở noscam.vn bằng Safari.</li>
              <li>Nhấn nút Chia sẻ.</li>
              <li>Chọn Thêm vào MH chính.</li>
              <li>Nhấn Thêm để hoàn tất.</li>
            </ol>
            <button
              type="button"
              onClick={() => setInstructions(false)}
              className="mt-3 text-sm font-semibold text-slate-700"
            >
              Đóng hướng dẫn
            </button>
          </div>
        )}

        {installError && (
          <p role="status" className="text-sm text-slate-600">
            {installError}
          </p>
        )}
      </div>
    </section>
  )
}
