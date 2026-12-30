import { FeatureUnavailable, useFeatureAvailability } from '../components/PublicWebsiteFeatures'
import { PublicSettingText } from '../components/PublicWebsiteSettings'
import {
  useCallback,
  useEffect,
  useMemo,
  useRef,
  useState,
} from 'react'
import { Link } from 'react-router-dom'
import { motion } from 'motion/react'
import './WalletCompact.css'
// NOSCAM_COMPACT_WALLET_V1
import customerService, { getCustomerToken } from '../services/customerService'
import useCustomerSession from '../components/customer-homepage/useCustomerSession'

const BANK = {
  name: 'Techcombank',
  bankId: 'TCB',
  accountNumber: '999321',
  accountName: 'NGUYEN LAM',
}

function money(value) {
  if (
    value === null ||
    value === undefined ||
    (typeof value !== 'number' && typeof value !== 'string') ||
    String(value).trim() === '' ||
    !Number.isFinite(Number(value))
  ) return 'Chưa cập nhật'

  return `${Math.round(
    Number(value),
  ).toLocaleString('vi-VN')}đ`
}

function walletAmountError(value) {
  if (value === '') return ''

  const amount = Number(value)

  if (!Number.isSafeInteger(amount)) {
    return 'Vui lòng nhập số tiền nguyên hợp lệ.'
  }

  if (amount < 10000) {
    return 'Vui lòng nhập số tiền từ 10.000 VNĐ trở lên.'
  }

  if (amount > 100000000) {
    return 'Số tiền nạp tối đa là 100.000.000 VNĐ.'
  }

  return ''
}

function CopyButton({
  value,
  children = 'Copy',
}) {
  const [copied, setCopied] =
    useState(false)

  const [copyError, setCopyError] = useState(false)
  const copyTimer = useRef(null)
  const copyVersion = useRef(0)

  useEffect(() => {
    return () => {
      copyVersion.current++
      clearTimeout(copyTimer.current)
    }
  }, [])

  async function copy() {
    const version = ++copyVersion.current

    clearTimeout(copyTimer.current)
    setCopied(false)
    setCopyError(false)

    try {
      await navigator.clipboard.writeText(String(value))

      if (version !== copyVersion.current) return

      setCopied(true)
    } catch {
      if (version !== copyVersion.current) return

      setCopyError(true)
    }

    copyTimer.current = setTimeout(() => {
      if (version !== copyVersion.current) return

      setCopied(false)
      setCopyError(false)
    }, 2500)
  }

  return (
    <button
      type="button"
      onClick={copy}
      className="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black transition hover:bg-blue-50 hover:text-blue-600"
    >
      <span aria-live="polite">
        {copied
          ? 'Đã copy'
          : copyError
            ? 'Hãy sao chép thủ công'
            : children}
      </span>
    </button>
  )
}

async function readWalletResource(request) {
  let timer

  try {
    return await Promise.race([
      Promise.resolve().then(request),
      new Promise((_, reject) => {
        timer = setTimeout(() => {
          reject(new Error('WALLET_READ_TIMEOUT'))
        }, 10000)
      }),
    ])
  } finally {
    clearTimeout(timer)
  }
}

export default function WalletPage() {
  const customerSessionToken = useCustomerSession()

  if (!customerSessionToken) {
    return (
      <main className="min-h-[70vh] bg-white px-3 py-4 sm:px-5">
        <section className="mx-auto max-w-6xl rounded-2xl border border-slate-200 bg-white p-4 text-center shadow-sm">
          <p role="status" className="text-sm text-slate-500">
            Vui lòng đăng nhập để xem thông tin ví.
          </p>
          <Link to="/login" className="mt-3 inline-flex min-h-11 items-center rounded-xl bg-blue-600 px-4 text-sm font-bold text-white">
            Đăng nhập
          </Link>
        </section>
      </main>
    )
  }

  return (
    <WalletPageContent
      key={customerSessionToken}
      customerSessionToken={customerSessionToken}
    />
  )
}

function WalletPageContent({ customerSessionToken }) {
  const topup = useFeatureAvailability('topup_requests')
  const [activeTab, setActiveTab] = useState('topup')
  const [wallet, setWallet] =
    useState(null)

  const [user, setUser] =
    useState(null)

  const [
    transactions,
    setTransactions,
  ] = useState([])

  // NOSCAM_WALLET_HISTORY_PAGINATION_V2
  const [historyPage, setHistoryPage] = useState(1)
  const historyPageSize = 10

  const sortedHistory = useMemo(() => {
    return [...transactions].sort((a, b) => {
      const aTime = Date.parse(a.created_at || '') || 0
      const bTime = Date.parse(b.created_at || '') || 0

      if (aTime !== bTime) return bTime - aTime

      return Number(b.id || 0) - Number(a.id || 0)
    })
  }, [transactions])

  const historyTotalPages = Math.max(
    1,
    Math.ceil(sortedHistory.length / historyPageSize)
  )

  const safeHistoryPage = Math.min(
    historyPage,
    historyTotalPages
  )

  const visibleHistory = useMemo(() => {
    const start = (safeHistoryPage - 1) * historyPageSize

    return sortedHistory.slice(
      start,
      start + historyPageSize
    )
  }, [sortedHistory, safeHistoryPage])


  // NOSCAM_TOPUP_QR_V1
  const [amount, setAmount] =
    useState('')

  const [selectedBank, setSelectedBank] = useState('vietinbank')

  const vietinUsername = String(user?.username || '').trim()
  const vietinContent = /^[a-zA-Z0-9_.-]{1,50}$/.test(vietinUsername)
    ? `NOSCAM ${vietinUsername}`
    : ''

  // Chỉ bật khi backend SePay đã kiểm thử và triển khai.
  const vietinReady = true

  const [loading, setLoading] =
    useState(true)

  const [error, setError] =
    useState('')

  const requestVersion = useRef(0)
  const [historyAvailable, setHistoryAvailable] = useState(false)

  const load = useCallback(async () => {
    const version = ++requestVersion.current

    const isCurrent = () =>
      version === requestVersion.current &&
      getCustomerToken() === customerSessionToken

    if (!isCurrent()) return

    setLoading(true)
    setError('')
    setWallet(null)
    setUser(null)
    setTransactions([])
    setHistoryAvailable(false)

    const failures = []

    const read = async (request, apply, label) => {
      try {
        const response = await readWalletResource(request)

        if (isCurrent()) apply(response)
      } catch {
        failures.push(label)
      }
    }

    await Promise.all([
      read(
        () => customerService.wallet(),
        response => {
          const data = response?.data

          if (
            !data ||
            data.balance === null ||
            data.balance === undefined ||
            !['number', 'string'].includes(typeof data.balance) ||
            String(data.balance).trim() === '' ||
            !Number.isFinite(Number(data.balance))
          ) throw new Error('INVALID_WALLET')

          setWallet(data)
        },
        'số dư ví',
      ),
      read(
        () => customerService.transactions(),
        response => {
          if (
            !Array.isArray(response?.data) ||
            response.data.some(item =>
              !item || typeof item !== 'object' || Array.isArray(item)
            )
          ) throw new Error('INVALID_HISTORY')

          setTransactions(response.data)
          setHistoryAvailable(true)
        },
        'lịch sử giao dịch',
      ),
      read(
        () => customerService.me(),
        response => {
          const account = response?.data?.user

          if (
            !account ||
            typeof account.username !== 'string' ||
            !/^[a-zA-Z0-9_.-]{1,50}$/.test(account.username.trim())
          ) throw new Error('INVALID_ACCOUNT')

          setUser(account)
        },
        'thông tin tài khoản',
      ),
    ])

    if (!isCurrent()) return

    if (failures.length) {
      setError(`Chưa tải được ${failures.join(', ')}. Vui lòng thử lại.`)
    }

    setLoading(false)
  }, [customerSessionToken])

  useEffect(() => {
    load()

    return () => {
      requestVersion.current++
    }
  }, [load])

  const transferContent = selectedBank === 'vietinbank'
    ? (vietinContent ? `SEVQR ${vietinContent}` : '')
    : vietinContent

  const numericAmount =
    Number(amount) || 0

  const amountError = walletAmountError(amount)

  const qrUrl = useMemo(() => {
    if (
      !transferContent ||
      !Number.isInteger(numericAmount) ||
      numericAmount < 10000 ||
      numericAmount > 100000000
    ) return ''

    const bank = selectedBank === 'vietinbank'
      ? {
          bankId: 'ICB',
          accountNumber: '888838906789',
          accountName: 'NGUYEN LAM'
        }
      : BANK

    const params = new URLSearchParams({
      amount: String(numericAmount),
      addInfo: transferContent,
      accountName: bank.accountName
    })

    return `https://img.vietqr.io/image/${bank.bankId}-${bank.accountNumber}-compact2.png?${params.toString()}`
  }, [numericAmount, transferContent, selectedBank])

  // NOSCAM_WALLET_STATS_V3
  const comparisonValues = [
    wallet?.total_deposited,
    wallet?.total_spent,
    wallet?.total_refunded,
  ]

  const comparisonAvailable = comparisonValues.every(value =>
    value !== null &&
    value !== undefined &&
    String(value).trim() !== '' &&
    Number.isFinite(Number(value)) &&
    Number(value) >= 0
  )

  const comparisonMax = comparisonAvailable
    ? Math.max(1, ...comparisonValues.map(Number))
    : 1

  if (loading) {
    return (
      <main className="min-h-[70vh] bg-white px-3 py-4 sm:px-5">
        <div className="mx-auto max-w-6xl">
          <section className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <h1 className="text-lg font-black text-slate-900">
              Ví của tôi
            </h1>
            <div role="status" aria-live="polite" className="flex min-h-[120px] items-center justify-center gap-3 text-sm text-slate-500">
              <span aria-hidden="true" className="h-5 w-5 rounded-full border-2 border-slate-200 border-t-blue-600 motion-safe:animate-spin" />
              Đang tải thông tin ví...
            </div>
          </section>
        </div>
      </main>
    )
  }

  return (
    <main className="ns-wallet min-h-screen bg-white px-3 pb-20 pt-3 sm:px-5 sm:py-4">
      <div className="mx-auto max-w-6xl">
        <section className="ns-wallet-overview rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4">
          <h1 className="text-lg font-black tracking-tight text-slate-900 sm:text-xl">
            Ví của tôi
          </h1>

          <div className="ns-wallet-balance mt-3 flex min-w-0 items-center gap-3 rounded-xl border border-slate-100 bg-slate-50 px-3 py-2 sm:px-4">
            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-600">
              <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.8"
                className="h-5 w-5"
                aria-hidden="true"
              >
                <rect x="3" y="5" width="18" height="15" rx="3" />
                <path d="M3 9h18M16 14h2" />
              </svg>
            </div>

            <div className="min-w-0">
              <div className="text-[11px] font-medium text-slate-500">
                Số dư khả dụng
              </div>
              <div className="break-all text-base font-black tabular-nums text-blue-700 sm:text-lg">
                {money(wallet?.balance)}
              </div>
            </div>
          </div>
        </section>

        <div className="ns-wallet-tabs mt-3 grid grid-cols-2 gap-2">
          {[
            ['topup', 'Nạp ví'],
            ['stats', 'Thống kê'],
          ].map(([key, label]) => (
            <button
              key={key}
              type="button"
              aria-pressed={activeTab === key}
              onClick={() => setActiveTab(key)}
              className={`ns-wallet-tab inline-flex min-h-10 items-center justify-center rounded-xl border px-3 text-xs font-bold transition sm:text-sm ${
                activeTab === key
                  ? 'border-blue-600 bg-blue-600 text-white hover:bg-blue-700'
                  : 'border-slate-200 bg-white text-slate-700 hover:border-blue-200 hover:bg-blue-50 hover:text-blue-600'
              }`}
            >
              {label}
            </button>
          ))}
        </div>

        {error && (
          <div role="alert" className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-red-100 bg-red-50 p-3 text-sm font-semibold text-red-600">
            <span>{error}</span>
            <button
              type="button"
              onClick={load}
              className="inline-flex min-h-11 items-center rounded-xl border border-slate-200 bg-white px-4 font-bold text-slate-700 hover:bg-slate-50"
            >
              Tải lại thông tin
            </button>
          </div>
        )}

        {activeTab === 'topup' && topup.blocked ? (
          <FeatureUnavailable feature="topup_requests" className="mt-3" />
        ) : activeTab === 'topup' && !user ? (
          <section role="status" className="mt-3 rounded-2xl border border-slate-200 bg-white p-4 text-sm text-slate-600 shadow-sm">
            Chưa xác nhận được thông tin tài khoản. Vui lòng tải lại thông tin trước khi chuyển tiền.
          </section>
        ) : activeTab === 'topup' ? (
          <>
        <div className="ns-wallet-banks mt-3 grid grid-cols-2 gap-2">
          <button
            type="button"
            onClick={() => setSelectedBank('vietinbank')}
            aria-pressed={selectedBank === 'vietinbank'}
            className={`ns-wallet-bank min-w-0 rounded-xl border p-3 text-left transition ${
              selectedBank === 'vietinbank'
                ? 'border-emerald-500 bg-emerald-50'
                : 'border-slate-200 bg-white hover:border-emerald-200'
            }`}
          >
            <div className="flex flex-wrap items-center justify-between gap-1">
              <span className="text-sm font-black text-slate-900">
                VietinBank
              </span>
              <span className="rounded-full bg-emerald-100 px-2 py-1 text-[10px] font-black text-emerald-700">
                TỰ ĐỘNG
              </span>
            </div>
            <div className="mt-1 text-sm font-semibold text-emerald-700">
              Nạp tiền tự động
            </div>
          </button>
          <button
            type="button"
            onClick={() => setSelectedBank('techcombank')}
            aria-pressed={selectedBank === 'techcombank'}
            className={`ns-wallet-bank min-w-0 rounded-xl border p-3 text-left transition ${
              selectedBank === 'techcombank'
                ? 'border-blue-500 bg-blue-50'
                : 'border-slate-200 bg-white hover:border-blue-200'
            }`}
          >
            <div className="text-sm font-black text-slate-900">
              Techcombank
            </div>
            <div className="mt-1 text-sm text-slate-500">
              Nạp tiền thủ công
            </div>
          </button>

        </div>

          <div className="ns-wallet-notice mt-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs leading-5 text-amber-900 sm:text-sm">
            <strong>Lưu ý: Số tiền nạp tối thiểu là 10.000 VNĐ.</strong>
            <p>Vui lòng chuyển khoản đúng nội dung để được cộng tiền vào ví.</p>
          </div>

          <PublicSettingText
            settingKey="wallet.instructions"
            label="Hướng dẫn nạp tiền bổ sung"
            className="mt-3"
          />

          {amountError && (
            <p id="wallet-amount-error" role="alert" className="mt-2 text-xs font-semibold text-red-600">
              {amountError}
            </p>
          )}

        {selectedBank === 'techcombank' ? (
        <div className="ns-wallet-topup mt-3 grid gap-3 lg:grid-cols-2">
          <div className="ns-wallet-form rounded-2xl border border-slate-200 bg-white p-3 sm:p-5">
            <div className="text-sm font-black uppercase tracking-[0.15em] text-blue-600">
              Nạp tiền
            </div>

            <h2 className="mt-1 text-lg font-black">
              Nhập số tiền
            </h2>

            <p className="mt-2 text-sm text-slate-500">
              QR chuyển khoản sẽ được tạo tự động.
            </p>

            <label className="mt-3 block text-sm font-bold">
              Số tiền muốn nạp
            </label>

            <div className="relative mt-2">
              <input
                type="number"
                min="10000"
                max="100000000"
                step="1"
                inputMode="numeric"
                aria-invalid={Boolean(amountError)}
                aria-describedby={amountError ? 'wallet-amount-error' : undefined}
                aria-label="Số tiền muốn nạp"
                value={amount}
                onChange={(e) => {
                  setAmount(e.target.value)

                }}
                placeholder="10000"
                className="w-full rounded-2xl border border-slate-200 px-3 py-3 pr-10 text-lg font-black outline-none focus:border-blue-500"
              />

              <span className="absolute right-4 top-1/2 -translate-y-1/2 font-black text-slate-400">
                đ
              </span>
            </div>

            <div className="mt-3 grid grid-cols-3 gap-2">
              {[
                10000,
                50000,
                100000,
                200000,
                500000,
                1000000,
              ].map((value) => (
                <button
                  key={value}
                  type="button"
                  onClick={() => {
                    setAmount(String(value))

                  }}
                  className={`rounded-lg border px-2 py-2 text-xs font-bold transition ${
                    numericAmount === value
                      ? 'border-blue-500 bg-blue-50 text-blue-700'
                      : 'border-slate-100 bg-slate-50 text-slate-700 hover:bg-blue-50'
                  }`}
                >
                  {money(value)}
                </button>
              ))}
            </div>

            <div className="ns-wallet-bank-details mt-3 space-y-2">
              <div className="flex items-center justify-between rounded-xl bg-slate-50 p-3">
                <div>
                  <div className="text-xs font-bold text-slate-400">
                    NGÂN HÀNG
                  </div>
                  <div className="mt-3 flex min-w-0 items-center gap-3 sm:gap-4">
                    {/* NOSCAM_PRIORITY_INLINE_V7 */}
                    <div className="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-[#211A18] shadow-lg shadow-slate-900/15 sm:h-16 sm:w-16">
                      <svg
                        viewBox="0 0 64 64"
                        className="h-11 w-11 sm:h-12 sm:w-12"
                        role="img"
                        aria-label="Biểu tượng Priority"
                      >
                        <defs>
                          <linearGradient
                            id="wallet-priority-gold-v7"
                            x1="0%"
                            y1="0%"
                            x2="100%"
                            y2="100%"
                          >
                            <stop offset="0%" stopColor="#F0D4AA" />
                            <stop offset="55%" stopColor="#D5B18A" />
                            <stop offset="100%" stopColor="#AE835F" />
                          </linearGradient>
                        </defs>
                        <path
                          d="M5 32 23 14 41 32 23 50Z"
                          fill="url(#wallet-priority-gold-v7)"
                        />
                        <path
                          d="M23 32 41 14 59 32 41 50Z"
                          fill="url(#wallet-priority-gold-v7)"
                        />
                        <path
                          d="M23 32 32 23 41 32 32 41Z"
                          fill="#211A18"
                        />
                      </svg>
                    </div>

                    <div className="min-w-0">
                      <div className="text-base font-black text-slate-950 sm:text-lg">
                        Techcombank
                      </div>
                      <div className="mt-1 text-[10px] font-black tracking-[0.18em] text-[#A47B50] sm:text-xs">
                        PRIORITY MEMBER
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <div className="flex items-center justify-between gap-4 rounded-xl bg-slate-50 p-3">
                <div>
                  <div className="text-xs font-bold text-slate-400">
                    SỐ TÀI KHOẢN
                  </div>

                  <div className="mt-1 text-xl font-black">
                    999321
                  </div>
                </div>

                <CopyButton
                  value="999321"
                >
                  Copy STK
                </CopyButton>
              </div>

              <div className="flex items-center justify-between rounded-xl bg-slate-50 p-3">
                <div>
                  <div className="text-xs font-bold text-slate-400">
                    CHỦ TÀI KHOẢN
                  </div>

                  <div className="mt-1 font-black">
                    NGUYEN LAM
                  </div>
                </div>
              </div>

              <div className="flex items-center justify-between gap-4 rounded-2xl border border-blue-200 bg-blue-50 p-4">
                <div>
                  <div className="text-xs font-bold text-blue-500">
                    NỘI DUNG
                  </div>

                  <div className="mt-1 font-black text-blue-700">
                    {transferContent}
                  </div>
                </div>

                {transferContent && (
                  <CopyButton value={transferContent} />
                )}
              </div>
            </div>
          </div>

          <div className="ns-wallet-qr flex min-h-[180px] lg:min-h-[360px] items-center justify-center rounded-2xl border border-slate-200 bg-white p-3 sm:p-5">
            {qrUrl ? (
              <motion.div
                key={qrUrl}
                initial={{
                  opacity: 0,
                  scale: 0.96,
                }}
                animate={{
                  opacity: 1,
                  scale: 1,
                }}
                className="w-full text-center"
              >
                <div className="text-sm font-black uppercase tracking-[0.15em] text-blue-600">
                  Quét mã để chuyển khoản
                </div>

                <div className="ns-wallet-qr-image mx-auto mt-5 max-w-[360px] overflow-hidden rounded-3xl border border-slate-100 bg-white p-3 shadow-lg shadow-slate-950/5">
                  <img
                    src={qrUrl}
                    alt="QR chuyển khoản Techcombank"
                    className="w-full"
                  />
                </div>

                <div className="mt-5 text-3xl font-black text-blue-600">
                  {money(
                    numericAmount,
                  )}
                </div>

                <p className="mt-2 text-sm text-slate-500">
                  Techcombank • 999321
                </p>

                <p className="mt-1 text-sm font-bold text-slate-700">
                  {transferContent}
                </p>

                <div className="mx-auto mt-5 max-w-sm rounded-2xl bg-amber-50 p-4 text-sm leading-6 text-amber-800">
                  Kiểm tra đúng tên người nhận
                  <strong>
                    {' '}
                    NGUYEN LAM
                  </strong>{' '}
                  trước khi chuyển tiền.
                </div>
              </motion.div>
            ) : (
              <div className="text-center">
                <div className="ns-wallet-placeholder mx-auto flex h-24 w-24 items-center justify-center rounded-3xl bg-slate-100 text-4xl">
                  ▦
                </div>

                <h3 className="mt-5 text-xl font-black">
                  QR chuyển khoản
                </h3>

                <p className="mt-2 text-sm text-slate-400">
                  Nhập số tiền từ 10.000đ để tạo QR.
                </p>
              </div>
            )}
          </div>
        </div>
        ) : (
          <div className="ns-wallet-topup mt-3 grid gap-3 lg:grid-cols-2">
          <div className="ns-wallet-form rounded-2xl border border-slate-200 bg-white p-3 sm:p-5">
            <div className="text-sm font-black uppercase tracking-[0.15em] text-blue-600">
              Nạp tiền
            </div>

            <h2 className="mt-1 text-lg font-black">
              Nhập số tiền
            </h2>

            <p className="mt-2 text-sm text-slate-500">
              QR chuyển khoản sẽ được tạo tự động.
            </p>

            <label className="mt-3 block text-sm font-bold">
              Số tiền muốn nạp
            </label>

            <div className="relative mt-2">
              <input
                type="number"
                min="10000"
                max="100000000"
                step="1"
                inputMode="numeric"
                aria-invalid={Boolean(amountError)}
                aria-describedby={amountError ? 'wallet-amount-error' : undefined}
                aria-label="Số tiền muốn nạp"
                value={amount}
                onChange={(e) => {
                  setAmount(e.target.value)

                }}
                placeholder="10000"
                className="w-full rounded-2xl border border-slate-200 px-3 py-3 pr-10 text-lg font-black outline-none focus:border-blue-500"
              />

              <span className="absolute right-4 top-1/2 -translate-y-1/2 font-black text-slate-400">
                đ
              </span>
            </div>

            <div className="mt-3 grid grid-cols-3 gap-2">
              {[
                10000,
                50000,
                100000,
                200000,
                500000,
                1000000,
              ].map((value) => (
                <button
                  key={value}
                  type="button"
                  onClick={() => {
                    setAmount(String(value))

                  }}
                  className={`rounded-lg border px-2 py-2 text-xs font-bold transition ${
                    numericAmount === value
                      ? 'border-blue-500 bg-blue-50 text-blue-700'
                      : 'border-slate-100 bg-slate-50 text-slate-700 hover:bg-blue-50'
                  }`}
                >
                  {money(value)}
                </button>
              ))}
            </div>

            <div className="ns-wallet-bank-details mt-3 space-y-2">
              <div className="flex items-center justify-between rounded-xl bg-slate-50 p-3">
                <div>
                  <div className="text-xs font-bold text-slate-400">
                    NGÂN HÀNG
                  </div>
                  <div className="mt-3 flex min-w-0 items-center gap-3 sm:gap-4">
                    {/* NOSCAM_VIETIN_ICON_V1 */}
                    <div className="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white shadow-lg shadow-slate-900/10 ring-1 ring-slate-100 sm:h-16 sm:w-16">
                      <svg
                        viewBox="0 0 64 64"
                        className="h-11 w-11 sm:h-12 sm:w-12"
                        role="img"
                        aria-label="Biểu tượng VietinBank"
                      >
                        <circle
                          cx="32"
                          cy="32"
                          r="27"
                          fill="#0066A6"
                        />
                        <path
                          d="M14 24 L25 43 L33 43 L44 24 L36 24 L29 36 L22 24 Z"
                          fill="white"
                        />
                        <circle
                          cx="45"
                          cy="18"
                          r="9"
                          fill="#E32736"
                        />
                      </svg>
                    </div>

                    <div className="min-w-0">
                      <div className="text-base font-black text-slate-950 sm:text-lg">
                        VietinBank
                      </div>
                      <div className="mt-1 text-[10px] font-black tracking-[0.18em] text-[#0066A6] sm:text-xs">
                        NẠP TIỀN TỰ ĐỘNG
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <div className="flex items-center justify-between gap-4 rounded-xl bg-slate-50 p-3">
                <div>
                  <div className="text-xs font-bold text-slate-400">
                    SỐ TÀI KHOẢN
                  </div>

                  <div className="mt-1 text-xl font-black">
                    888838906789
                  </div>
                </div>

                <CopyButton
                  value="888838906789"
                >
                  Copy STK
                </CopyButton>
              </div>

              <div className="flex items-center justify-between rounded-xl bg-slate-50 p-3">
                <div>
                  <div className="text-xs font-bold text-slate-400">
                    CHỦ TÀI KHOẢN
                  </div>

                  <div className="mt-1 font-black">
                    NGUYEN LAM
                  </div>
                </div>
              </div>

              <div className="flex items-center justify-between gap-4 rounded-2xl border border-blue-200 bg-blue-50 p-4">
                <div>
                  <div className="text-xs font-bold text-blue-500">
                    NỘI DUNG
                  </div>

                  <div className="mt-1 font-black text-blue-700">
                    {transferContent}
                  </div>
                </div>

                {transferContent && (
                  <CopyButton value={transferContent} />
                )}
              </div>
            </div>
          </div>

          <div className="ns-wallet-qr flex min-h-[180px] lg:min-h-[360px] items-center justify-center rounded-2xl border border-slate-200 bg-white p-3 sm:p-5">
            {qrUrl ? (
              <motion.div
                key={qrUrl}
                initial={{
                  opacity: 0,
                  scale: 0.96,
                }}
                animate={{
                  opacity: 1,
                  scale: 1,
                }}
                className="w-full text-center"
              >
                <div className="text-sm font-black uppercase tracking-[0.15em] text-blue-600">
                  Quét mã để chuyển khoản
                </div>

                <div className="ns-wallet-qr-image mx-auto mt-5 max-w-[360px] overflow-hidden rounded-3xl border border-slate-100 bg-white p-3 shadow-lg shadow-slate-950/5">
                  <img
                    src={qrUrl}
                    alt="QR chuyển khoản VietinBank"
                    className="w-full"
                  />
                </div>

                <div className="mt-5 text-3xl font-black text-blue-600">
                  {money(
                    numericAmount,
                  )}
                </div>

                <p className="mt-2 text-sm text-slate-500">
                  VietinBank • 888838906789
                </p>

                <p className="mt-1 text-sm font-bold text-slate-700">
                  {transferContent}
                </p>


                {!vietinReady && (
                  <p className="mx-auto mt-3 max-w-sm rounded-2xl bg-amber-50 p-3 text-sm text-amber-800">
                    Nạp tự động chưa được kích hoạt.
                    Vui lòng chưa chuyển tiền thật.
                  </p>
                )}
<div className="mx-auto mt-5 max-w-sm rounded-2xl bg-amber-50 p-4 text-sm leading-6 text-amber-800">
                  Kiểm tra đúng tên người nhận
                  <strong>
                    {' '}
                    NGUYEN LAM
                  </strong>{' '}
                  trước khi chuyển tiền.
                </div>
              </motion.div>
            ) : (
              <div className="text-center">
                <div className="ns-wallet-placeholder mx-auto flex h-24 w-24 items-center justify-center rounded-3xl bg-slate-100 text-4xl">
                  ▦
                </div>

                <h3 className="mt-5 text-xl font-black">
                  QR chuyển khoản
                </h3>

                <p className="mt-2 text-sm text-slate-400">
                  Nhập số tiền từ 10.000đ để tạo QR.
                </p>
              </div>
            )}
          </div>
        </div>
        )}

          </>
        ) : (
          <>
        <div className="ns-wallet-stats mt-3 grid grid-cols-2 gap-2 lg:grid-cols-4">
          {[
            [
              'Số dư',
              wallet?.balance,
            ],
            [
              'Đã nạp',
              wallet?.total_deposited,
            ],
            [
              'Đã chi',
              wallet?.total_spent,
            ],
            [
              'Hoàn tiền',
              wallet?.total_refunded,
            ],
          ].map(
            ([label, value]) => (
              <motion.div
                key={label}
                whileHover={{
                  y: -3,
                }}
                className="ns-wallet-stat rounded-xl border border-slate-200 bg-white p-3"
              >
                <div className="text-sm font-semibold text-slate-400">
                  {label}
                </div>

                <div className="mt-1 text-lg font-black sm:text-xl">
                  {money(value)}
                </div>
                {label !== 'Số dư' && comparisonAvailable && (
                  <div
                    className="ns-wallet-stat-track"
                    title="So sánh với giá trị lớn nhất trong ba khoản nạp, chi và hoàn tiền"
                    aria-hidden="true"
                  >
                    <motion.span
                      initial={{ width: 0 }}
                      animate={{
                        width: `${Math.min(100, Number(value) / comparisonMax * 100)}%`
                      }}
                      transition={{ duration: 0.4 }}
                    />
                  </div>
                )}

              </motion.div>
            ),
          )}
        </div>

            <Link
              to="/spending"
              className="mt-3 flex items-center justify-center rounded-xl border border-blue-100 bg-blue-50 px-3 py-2.5 text-sm font-bold text-blue-700 hover:bg-blue-100"
            >
              Xem thống kê chi tiêu chi tiết
            </Link>
        {/* NOSCAM_WALLET_HISTORY_CSS_V4 */}
        <section className="ns-wallet-history mt-3 overflow-hidden rounded-2xl border border-slate-200 bg-white p-3 shadow-sm shadow-slate-900/5 sm:p-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>

              <h2 className="mt-1 text-xl font-black text-slate-950 sm:text-2xl">
                Lịch sử giao dịch
              </h2>
              <p className="mt-1 text-xs text-slate-500 sm:text-sm">
                Các khoản cộng và trừ tiền trong ví.
              </p>
            </div>

            <span className="rounded-full bg-blue-50 px-3 py-2 text-xs font-bold text-blue-700">
              {historyAvailable ? `${sortedHistory.length} giao dịch` : 'Chưa cập nhật'}
            </span>
          </div>

          <div className="ns-wallet-transactions mt-5 space-y-3">
            {!historyAvailable ? (
              <div role="status" className="rounded-2xl bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                Chưa tải được lịch sử giao dịch.
              </div>
            ) : sortedHistory.length === 0 ? (
              <div className="rounded-2xl bg-slate-50 px-4 py-12 text-center text-sm text-slate-400">
                Chưa có giao dịch.
              </div>
            ) : (
              visibleHistory.map((item, index) => {
                const incoming = item.direction === 'credit'

                return (
                  <motion.div
                    key={`${safeHistoryPage}-${item.id}`}
                    initial={{ opacity: 0, y: 14 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{
                      duration: 0.28,
                      delay: Math.min(index * 0.04, 0.28),
                    }}
                    whileHover={{ y: -2 }}
                    className="ns-wallet-transaction flex min-w-0 flex-col gap-3 rounded-2xl border border-slate-100 bg-slate-50/60 p-3 transition-colors duration-200 hover:border-blue-200 hover:bg-blue-50/40 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:p-4"
                  >
                    <div className="flex min-w-0 items-start gap-3">
                      <div className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-lg font-black ${
                        incoming
                          ? 'bg-emerald-50 text-emerald-600'
                          : 'bg-rose-50 text-rose-600'
                      }`}>
                        {incoming ? '+' : '−'}
                      </div>

                      <div className="min-w-0">
                        <div className="break-words text-sm font-bold leading-6 text-slate-900 sm:text-base">
                          {item.description || item.code}
                        </div>

                        <div className="mt-1 break-all text-xs text-slate-400">
                          {item.code}
                        </div>

                        {item.created_at && (
                          <div className="mt-1 text-xs text-slate-400">
                            {new Date(item.created_at).toLocaleString('vi-VN')}
                          </div>
                        )}
                      </div>
                    </div>

                    <div className={`shrink-0 self-end whitespace-nowrap text-base font-black sm:self-auto sm:text-lg ${
                      incoming
                        ? 'text-emerald-600'
                        : 'text-rose-600'
                    }`}>
                      {incoming ? '+' : '−'}
                      {money(item.amount)}
                    </div>
                  </motion.div>
                )
              })
            )}
          </div>

          {historyAvailable && sortedHistory.length > 0 && (
            <div className="mt-6 flex flex-col gap-4 border-t border-slate-100 pt-5 sm:flex-row sm:items-center sm:justify-between">
              <p className="text-center text-xs font-semibold text-slate-500 sm:text-left">
                Hiển thị{' '}
                {(safeHistoryPage - 1) * historyPageSize + 1}
                {' – '}
                {Math.min(
                  safeHistoryPage * historyPageSize,
                  sortedHistory.length
                )}
                {' / '}
                {sortedHistory.length} giao dịch
              </p>

              <div className="flex items-center justify-center gap-2">
                <button
                  type="button"
                  disabled={safeHistoryPage <= 1}
                  onClick={() =>
                    setHistoryPage((page) => Math.max(1, page - 1))
                  }
                  className="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 transition-all duration-200 hover:-translate-y-0.5 hover:border-blue-300 hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:translate-y-0"
                >
                  Trước
                </button>

                <span className="min-w-[85px] rounded-xl bg-slate-100 px-3 py-2.5 text-center text-sm font-black text-slate-800">
                  {safeHistoryPage} / {historyTotalPages}
                </span>

                <button
                  type="button"
                  disabled={safeHistoryPage >= historyTotalPages}
                  onClick={() =>
                    setHistoryPage((page) =>
                      Math.min(historyTotalPages, page + 1)
                    )
                  }
                  className="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white transition-all duration-200 hover:-translate-y-0.5 hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:translate-y-0"
                >
                  Sau
                </button>
              </div>
            </div>
          )}
        </section>
          </>
        )}


      </div>
    </main>
  )
}
