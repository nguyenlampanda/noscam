import { FeatureUnavailable, useFeatureAvailability } from '../components/PublicWebsiteFeatures'
import { PublicSettingText } from '../components/PublicWebsiteSettings'
import { lazy as lazyDigital, Suspense as DigitalSuspense } from 'react'
import CustomerHomepage from '../components/customer-homepage/CustomerHomepage'
import useCustomerSession from '../components/customer-homepage/useCustomerSession'
import {
  saveOrderDraft,
  readOrderDraft,
  clearOrderDraft,
} from '../utils/customerOrderDraft.mjs'
import { validateCustomerTarget } from '../utils/customerTargetValidation.mjs'
import CustomServiceOrderForm from '../components/social/CustomServiceOrderForm'
import { readServiceFilters } from '../seo/serviceLinks.mjs'
import { useLocation } from 'react-router-dom'
import {
  useEffect,
  useMemo,
  useRef,
  useState,
} from 'react'
import {
  Link,
  useNavigate,
} from 'react-router-dom'
import {
  AnimatePresence,
  motion,
  useReducedMotion,
} from 'motion/react'
import PlatformIcon from '../components/social/PlatformIcon'
import './SocialServiceRecommendation.css'
import ScrollableList from '../components/ui/ScrollableList'
import SocialGuideModal from '../components/social/SocialGuideModal'
import customerService, {
  getCustomerToken,
} from '../services/customerService'

function readWalletBalance(response) {
  const value = response?.data?.balance
  if (value === null || value === undefined || value === '') {
    return null
  }
  const amount = Number(value)
  return Number.isFinite(amount) && amount >= 0 ? amount : null
}

function money(value) {
  return `${Math.round(
    Number(value || 0),
  ).toLocaleString('vi-VN')}đ`
}

function moneyUnit(value) {
  const amount = Number(value || 0)

  if (!Number.isFinite(amount)) return '0đ'

  return `${amount.toLocaleString('vi-VN', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 6,
  })}đ`
}

function createKey() {
  if (
    typeof crypto !== 'undefined' &&
    crypto.randomUUID
  ) {
    return crypto.randomUUID()
  }

  return `${Date.now()}-${Math.random()
    .toString(36)
    .slice(2)}`
}

function isFacebookLikeService(service) {
  if (!service) return false

  const platform = String(service.platform || '').toLowerCase()
  const category = String(service.category || '').toLowerCase()
  const code = String(service.code || '').toUpperCase()
  const name = String(service.name || '').toUpperCase()

  return (
    platform === 'facebook' &&
    (
      category === 'like' ||
      category === 'reaction' ||
      code.includes('BUFF_LIKE') ||
      name.includes('BUFF LIKE')
    )
  )
}

function getOrderKey(serviceId, target, quantity, options = {}, promotion = '') {
  const fingerprint = JSON.stringify([
    String(serviceId),
    String(target).trim(),
    Number(quantity),
    options.reaction || '',
    options.comments || '',
    ...(promotion ? [promotion] : []),
  ])

  const storageKey = 'noscam-social-pending-order'

  try {
    const previous = JSON.parse(
      sessionStorage.getItem(storageKey) || 'null',
    )

    if (
      previous?.fingerprint === fingerprint &&
      previous?.key
    ) {
      return previous.key
    }

    const key = createKey()

    sessionStorage.setItem(
      storageKey,
      JSON.stringify({ fingerprint, key }),
    )

    return key
  } catch {
    return createKey()
  }
}

const DigitalServicesPage = lazyDigital(
  () => import('./DigitalServicesPage')
)

// NOSCAM_DIGITAL_MERGE_V1
const platformLabels = {
  digital: 'Dịch vụ khác',
  sms: 'SMS',
  news: 'Lên báo',
  facebook: 'Facebook',
  instagram: 'Instagram',
  tiktok: 'TikTok',
  threads: 'Threads',
  youtube: 'YouTube',
  telegram: 'Telegram',
  twitter: 'X (Twitter)',
  discord: 'Discord',
  spotify: 'Spotify',
  soundcloud: 'SoundCloud',
  pinterest: 'Pinterest',
  linkedin: 'LinkedIn',
  twitch: 'Twitch',
  reddit: 'Reddit',
  snapchat: 'Snapchat',
  whatsapp: 'WhatsApp',
  zalo: 'Zalo',
  other: 'Khác',
}

const platformOptions = Object.entries(platformLabels).map(
  ([value, label]) => ({ value, label })
)

const categoryLabels = {
  follow: 'Follow / Followers',
  like: 'Like',
  view: 'View',
  comment: 'Comment',
  share: 'Share',
  repost: 'Repost',
  reaction: 'Reaction',
  member: 'Member',
  save: 'Save',
  other: 'Khác',
}


// NOSCAM_SOCIAL_ANIMATIONS_V1
// NOSCAM_INTERACTION_UI_V2
function AnimatedCategoryIcon({ category, className = '' }) {
  const type = String(category || '').toLowerCase()

  const paths = {
    follow: (
      <>
        <circle cx="10" cy="8" r="3" />
        <path d="M4 20v-2a6 6 0 0 1 12 0v2" />
        <path d="M19 8v6M16 11h6" />
      </>
    ),
    like: (
      <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z" />
    ),
    repost: (
      <>
        <path d="M4 7h14l-3-3m3 3-3 3" />
        <path d="M20 17H6l3-3m-3 3 3 3" />
      </>
    ),
    share: (
      <>
        <path d="M12 16V3m0 0L7 8m5-5 5 5" />
        <path d="M5 14v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5" />
      </>
    ),
    comment: (
      <>
        <path d="M20 11.5a8 8 0 0 1-8 8 8.5 8.5 0 0 1-3.5-.8L4 20l1.3-4.5A8 8 0 1 1 20 11.5Z" />
        <path d="M8 12h.01M12 12h.01M16 12h.01" strokeWidth="3" strokeLinecap="round" />
      </>
    ),
    view: (
      <>
        <path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6S2 12 2 12Z" />
        <circle cx="12" cy="12" r="3" />
      </>
    ),
    reaction: (
      <>
        <circle cx="12" cy="12" r="9" />
        <path d="M8 14c1 3 7 3 8 0M8.5 9h.01M15.5 9h.01" />
      </>
    ),
    member: (
      <>
        <circle cx="9" cy="8" r="3" />
        <path d="M3 20v-2a6 6 0 0 1 12 0v2M17 5a3 3 0 0 1 0 6M18 15a5 5 0 0 1 3 5" />
      </>
    ),
    save: (
      <path d="M6 3h12v18l-6-4-6 4V3Z" />
    ),
  }

  return (
    <motion.span
      className={`inline-flex items-center justify-center ${className}`}
      initial={false}
      whileHover={{ scale: 1.12, rotate: type === 'share' ? 8 : 0 }}
      whileTap={{ scale: 0.88 }}
      transition={{ type: 'spring', stiffness: 380, damping: 18 }}
      aria-hidden="true"
    >
      <svg
        width="26"
        height="26"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth="1.9"
        strokeLinecap="round"
        strokeLinejoin="round"
      >
        {paths[type] || <circle cx="12" cy="12" r="8" />}
      </svg>
    </motion.span>
  )
}


// NOSCAM_CHANNEL_REACTION_V3
function supportsChannelReaction(service) {
  if (!service) return false

  const code = String(service.code || '').toUpperCase()
  const name = String(service.name || '').toUpperCase()
  const platform = String(service.platform || '').toLowerCase()

  if (platform !== 'facebook') return false

  // Kênh 4 chỉ hỗ trợ LIKE.
  if (
    code === 'FACEBOOK_LIKE_BUFF_LIKE_VIET_KENH_4' ||
    (name.includes('BUFF LIKE') && /KÊNH\s*4\b/.test(name))
  ) {
    return false
  }

  // Kênh 1 hỗ trợ 7 cảm xúc.
  if (
    code === 'FACEBOOK_LIKE_BUFF_LIKE_KENH_1' ||
    (name.includes('BUFF LIKE') && /KÊNH\s*1\b/.test(name))
  ) {
    return true
  }

  return isFacebookLikeService(service)
}

export default function SocialServicesPage() {
  const token = useCustomerSession()

  return (
    <SocialServicesContent
      key={token || 'guest'}
      customerSessionToken={token}
    />
  )
}

function SocialServicesContent({ customerSessionToken }) {
  const topupAvailability = useFeatureAvailability('topup_requests')
  const socialAvailability = useFeatureAvailability('social')
  const [customServices, setCustomServices] = useState([])
  const [customLoading, setCustomLoading] = useState(true)
  const [customLoadError, setCustomLoadError] = useState('')

  useEffect(() => {
    let active = true

    customerService.customServices()
      .then(response => {
        if (!active) return

        if (!Array.isArray(response?.data)) {
          throw new Error('Dữ liệu dịch vụ không hợp lệ.')
        }

        setCustomServices(response.data)
      })
      .catch(error => {
        if (active) {
          setCustomLoadError(
            error.message || 'Không tải được dịch vụ.'
          )
        }
      })
      .finally(() => {
        if (active) setCustomLoading(false)
      })

    return () => {
      active = false
    }
  }, [])

  // NOSCAM_SOCIAL_GUIDE_V2
  const [guideOpen, setGuideOpen] = useState(false)
  const navigate = useNavigate()
  const location = useLocation()
  // NOSCAM_SOCIAL_MOTION_V3
  const reduceMotion = useReducedMotion()
  const rise = (delay = 0) => reduceMotion
    ? { initial: false, animate: { opacity: 1 } }
    : {
        initial: { opacity: 0, y: 18 },
        animate: { opacity: 1, y: 0 },
        transition: { duration: 0.42, delay, ease: [0.22, 1, 0.36, 1] },
      }
  const hoverLift = reduceMotion
    ? {}
    : { whileHover: { y: -3 }, whileTap: { scale: 0.985 } }

  const [services, setServices] =
    useState([])

  const [platform, setPlatform] =
    useState(() => readServiceFilters(location.search).platform)

  const [category, setCategory] =
    useState(() => readServiceFilters(location.search).category)

  const [categoryOpen, setCategoryOpen] =
    useState(false)

  const [selectedId, setSelectedId] =
    useState('')

  const [serviceOpen, setServiceOpen] =
    useState(false)

  const [target, setTarget] =
    useState('')

  const [comments, setComments] = useState('')
  const [reaction, setReaction] = useState('LIKE')

  const [quantity, setQuantity] =
    useState('')

  const [balance, setBalance] =
    useState(null)

  const [loading, setLoading] =
    useState(true)

  const [submitting, setSubmitting] =
    useState(false)

  const [error, setError] =
    useState('')

  const [confirmOpen, setConfirmOpen] =
    useState(false)

  const [invalidFields, setInvalidFields] = useState([])
  const [promotionCode, setPromotionCode] = useState('')
  const [promotionQuote, setPromotionQuote] = useState(null)
  const [promotionError, setPromotionError] = useState('')
  const [promotionLoading, setPromotionLoading] = useState(false)
  const promotionRequestRef = useRef(0)

  useEffect(() => {
    if (!invalidFields.length) return
    const timer = setTimeout(() => setInvalidFields([]), 3000)
    return () => clearTimeout(timer)
  }, [invalidFields])

  function highlightInvalid(fields) {
    setInvalidFields([...fields])
    requestAnimationFrame(() => {
      const first = fields[0]
      const element = document.querySelector(
        '[data-order-field="' + first + '"]'
      )
      element?.scrollIntoView({
        behavior: reduceMotion ? 'auto' : 'smooth',
        block: 'center'
      })
    })
  }

  const isLoggedIn = Boolean(customerSessionToken)

  const [depositUser, setDepositUser] = useState(null)

  useEffect(() => {
    let active = true

    if (!isLoggedIn) {
      setDepositUser(null)
      return undefined
    }

    customerService.me()
      .then((response) => {
        if (!active) return
        setDepositUser(response?.data?.user || response?.data || null)
      })
      .catch(() => {
        if (active) setDepositUser(null)
      })

    return () => {
      active = false
    }
  }, [customerSessionToken])

  useEffect(() => {
    let active = true

    async function load() {
      setLoading(true)
      setError('')

      try {
        const response =
          await customerService.services({})

        if (!active) return

        setServices(
          response?.data || [],
        )
      } catch (err) {
        if (active) {
          setError(
            err?.message ||
              'Không tải được dịch vụ.',
          )
        }
      } finally {
        if (active) {
          setLoading(false)
        }
      }
    }

    load()

    return () => {
      active = false
    }
  }, [])

  useEffect(() => {
    let active = true

    if (!isLoggedIn) {
      setBalance(null)
      return undefined
    }

    customerService
      .wallet()
      .then((response) => {
        if (!active) return

        setBalance(readWalletBalance(response))
      })
      .catch(() => {
        if (active) {
          setBalance(null)
        }
      })

    return () => {
      active = false
    }
  }, [customerSessionToken])

  const availablePlatforms =
    useMemo(() => {
      const values = [
        ...new Set(
          services
            .map((item) =>
              String(item.platform || '').trim().toLowerCase()
            )
            .filter(Boolean)
        ),
      ]

      return [...new Set([...values.filter(value => value !== 'digital'), 'sms', 'news', 'digital'])].map((value) => ({
        value,
        label: platformLabels[value] ||
          value.charAt(0).toUpperCase() + value.slice(1),
      }))
    }, [services])

  const platformServices =
    useMemo(() => {
      if (!platform) return []

      return services.filter(
        (item) =>
          item.platform === platform,
      )
    }, [services, platform])

  const availableCategories =
    useMemo(() => {
      return [
        ...new Set(
          platformServices
            .map(
              (item) =>
                String(
                  item.category ||
                    'other',
                ).toLowerCase(),
            )
            .filter(Boolean),
        ),
      ]
    }, [platformServices])

  const categoryServices =
    useMemo(() => {
      if (
        !platform ||
        !category
      ) {
        return []
      }

      return platformServices.filter(
        (item) =>
          String(
            item.category ||
              'other',
          ).toLowerCase() ===
          category,
      )
    }, [
      platformServices,
      platform,
      category,
    ])

  // NOSCAM_CUSTOMER_SERVICE_TOOLS_V2
  useEffect(() => {
  }, [platform, category])


  const selected = useMemo(
    () =>
      services.find(
        (item) =>
          String(item.id) ===
          String(selectedId),
      ),
    [services, selectedId],
  )


  // NOSCAM_CUSTOMER_RECENT_SERVICE_V1
  useEffect(() => {
    if (!customerSessionToken || !selected?.id) return

    const token = customerSessionToken
    const id = selected.id

    const timer = window.setTimeout(async () => {
      if (getCustomerToken() !== token) return

      try {
        await customerService.recordRecentService(id)

        if (getCustomerToken() === token) {
          window.dispatchEvent(
            new Event('noscam-customer-preferences-updated')
          )
        }
      } catch {
        // Optional personalization must not block ordering.
      }
    }, 800)

    return () => window.clearTimeout(timer)
  }, [customerSessionToken, selected?.id])

  // NOSCAM_CUSTOMER_DRAFT_V2
  const draftUserId = isLoggedIn ? depositUser?.id : null
  const [draftNotice, setDraftNotice] = useState('')
  const [availableDraft, setAvailableDraft] = useState(null)

  useEffect(() => {
    setAvailableDraft(
      draftUserId ? readOrderDraft(draftUserId) : null
    )
    setDraftNotice('')
  }, [draftUserId])

  function persistCurrentDraft() {
    if (!draftUserId || !selected) return

    const saved = saveOrderDraft(draftUserId, {
      serviceId: selected.id,
      platform,
      category,
      target,
      quantity,
      comments,
      reaction,
    })

    setDraftNotice(saved
      ? 'Đã lưu đơn nháp trong phiên trình duyệt.'
      : 'Không thể lưu đơn nháp trên trình duyệt này.'
    )

    if (saved) {
      setAvailableDraft(readOrderDraft(draftUserId))
    }
  }

  // NOSCAM_RESTORE_URL_GUARD_V1
  function restoreCurrentDraft() {
    if (
      submitting ||
      orderSubmittingRef.current ||
      confirmOpen ||
      depositQrOpen
    ) return

    const draft = readOrderDraft(draftUserId)

    if (!draft) {
      setAvailableDraft(null)
      setDraftNotice('Không còn đơn nháp khả dụng.')
      return
    }

    const service = services.find(
      item => String(item.id) === draft.serviceId
    )

    if (!service) {
      setDraftNotice('Dịch vụ đã lưu hiện không còn khả dụng.')
      return
    }

    appliedUrlFiltersRef.current =
      readServiceFilters(location.search)

    setPlatform(service.platform)
    setCategory(service.category)
    setSelectedId(String(service.id))
    setServiceOpen(false)
    setCategoryOpen(false)
    setTarget(draft.target)
    setQuantity(draft.quantity)
    setComments(draft.comments)
    setReaction(draft.reaction)
    setError('')
    setInvalidFields([])
    setDraftNotice(
      'Đã khôi phục. Vui lòng kiểm tra giá và số lượng hiện tại.'
    )
  }

  const requiresComments =
    String(selected?.category || '')
      .trim()
      .toLowerCase() === 'comment'

  const commentLines = comments
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean)

  const numericQuantity = requiresComments
    ? commentLines.length
    : Number(quantity) || 0

  const total = useMemo(() => {
    if (
      !selected ||
      numericQuantity <= 0
    ) {
      return 0
    }

    return (
      Number(
        selected.sell_price_per_1000,
      ) *
      numericQuantity /
      1000
    )
  }, [
    selected,
    numericQuantity,
  ])

  const activePromotion =
    promotionQuote &&
    promotionQuote.code === promotionCode.trim().toUpperCase() &&
    promotionQuote.serviceId === selected?.id &&
    promotionQuote.quantity === numericQuantity &&
    promotionQuote.sessionToken === customerSessionToken &&
    Math.abs(Number(promotionQuote.original_amount) - total) < 0.0001
      ? promotionQuote
      : null

  const payableTotal = activePromotion
    ? Number(activePromotion.paid_amount)
    : total

  const checkoutInsufficient =
    balance === null || payableTotal > balance

  const [depositQrOpen, setDepositQrOpen] = useState(false)

  const insufficient =
    isLoggedIn &&
    balance !== null &&
    total > balance

  const missingAmount =
    insufficient
      ? total - balance
      : 0

  const depositUsername = String(depositUser?.username || '').trim()
  const depositContent = /^[A-Za-z0-9_.-]{1,50}$/.test(depositUsername)
    ? `SEVQR NOSCAM ${depositUsername}`
    : ''
  const depositAmount = Math.max(10000, Math.ceil(missingAmount))
  const depositQrUrl = depositContent && depositAmount <= 100000000
    ? `https://img.vietqr.io/image/ICB-888838906789-compact2.png?${new URLSearchParams({
        amount: String(depositAmount),
        addInfo: depositContent,
        accountName: 'NGUYEN LAM',
      }).toString()}`
    : ''


  // NOSCAM_QR_DEPOSIT_AUTO_REFRESH_V1
  const [depositNotice, setDepositNotice] = useState('')
  const depositTotalRef = useRef(total)

  useEffect(() => {
    depositTotalRef.current = total
  }, [total])

  useEffect(() => {
    if (!depositQrOpen || !isLoggedIn) return

    let active = true
    let timer
    let baseline = null
    const token = getCustomerToken()

    setDepositNotice('Đang chờ xác nhận chuyển khoản...')

    async function checkDeposit() {
      try {
        const response = await customerService.wallet()

        if (!active || getCustomerToken() !== token) return

        const currentBalance = readWalletBalance(response)
        const rawDeposited = response?.data?.total_deposited

        if (
          currentBalance === null ||
          rawDeposited == null ||
          String(rawDeposited).trim() === '' ||
          !Number.isFinite(Number(rawDeposited))
        ) {
          throw new Error('Wallet data unavailable')
        }

        const deposited = Number(rawDeposited)

        if (baseline === null) {
          baseline = deposited
        }

        setBalance(currentBalance)

        if (currentBalance >= depositTotalRef.current) {
          active = false
          setDepositQrOpen(false)

          window.dispatchEvent(
            new Event('noscam-customer-updated')
          )

          window.dispatchEvent(
            new Event('noscam-wallet-deposit-check')
          )

          return
        }

        if (deposited > baseline) {
          baseline = deposited

          window.dispatchEvent(
            new Event('noscam-customer-updated')
          )

          window.dispatchEvent(
            new Event('noscam-wallet-deposit-check')
          )

          setDepositNotice(
            'Đã nhận tiền. Bạn vẫn cần nạp thêm để đủ số dư đặt hàng.'
          )
        }
      } catch {
        if (active) {
          setDepositNotice(
            'Đang kết nối lại. Vui lòng không chuyển khoản lần nữa.'
          )
        }
      } finally {
        if (active && getCustomerToken() === token) {
          timer = window.setTimeout(checkDeposit, 3000)
        }
      }
    }

    checkDeposit()

    return () => {
      active = false
      window.clearTimeout(timer)
    }
  }, [depositQrOpen, isLoggedIn])

  const categoryMeta = {
    follow: {
      label: 'Follow / Followers',
      icon: '♟',
      color: 'blue',
      description:
        'Tăng người theo dõi cho tài khoản, trang hoặc kênh.',
    },
    like: {
      label: 'Like',
      icon: '♥',
      color: 'pink',
      description:
        'Tăng lượt thích cho bài viết, ảnh hoặc video.',
    },
    view: {
      label: 'View',
      icon: '▶',
      color: 'purple',
      description:
        'Tăng lượt xem cho video, reel hoặc story.',
    },
    comment: {
      label: 'Comment',
      icon: '●',
      color: 'cyan',
      description:
        'Tăng bình luận cho bài viết hoặc video.',
    },
    repost: {
      label: 'Repost',
      icon: '↻',
      color: 'cyan',
      description:
        'Tăng lượt đăng lại bài viết hoặc video.',
    },
    share: {
      label: 'Share',
      icon: '↗',
      color: 'orange',
      description:
        'Tăng lượt chia sẻ.',
    },
    reaction: {
      label: 'Reaction',
      icon: '♥',
      color: 'amber',
      description:
        'Tăng lượt cảm xúc.',
    },
    member: {
      label: 'Member',
      icon: '♙',
      color: 'emerald',
      description:
        'Tăng thành viên cho nhóm hoặc cộng đồng.',
    },
    save: {
      label: 'Save',
      icon: '★',
      color: 'violet',
      description:
        'Tăng lượt lưu nội dung.',
    },
    other: {
      label: 'Khác',
      icon: '＋',
      color: 'slate',
      description:
        'Các dịch vụ tương tác khác.',
    },
  }

  function categoryColors(value) {
    const color =
      getCategoryMeta(value).color

    const colors = {
      blue: {
        icon: 'bg-blue-100 text-blue-600',
        active: 'bg-blue-50',
        text: 'text-blue-600',
        badge: 'bg-blue-100 text-blue-600',
        check: 'bg-blue-600',
      },
      pink: {
        icon: 'bg-pink-100 text-pink-600',
        active: 'bg-pink-50',
        text: 'text-pink-600',
        badge: 'bg-pink-100 text-pink-600',
        check: 'bg-pink-500',
      },
      purple: {
        icon: 'bg-purple-100 text-purple-600',
        active: 'bg-purple-50',
        text: 'text-purple-600',
        badge: 'bg-purple-100 text-purple-600',
        check: 'bg-purple-600',
      },
      cyan: {
        icon: 'bg-cyan-100 text-cyan-600',
        active: 'bg-cyan-50',
        text: 'text-cyan-600',
        badge: 'bg-cyan-100 text-cyan-600',
        check: 'bg-cyan-600',
      },
      orange: {
        icon: 'bg-orange-100 text-orange-600',
        active: 'bg-orange-50',
        text: 'text-orange-600',
        badge: 'bg-orange-100 text-orange-600',
        check: 'bg-orange-500',
      },
      amber: {
        icon: 'bg-amber-100 text-amber-600',
        active: 'bg-amber-50',
        text: 'text-amber-600',
        badge: 'bg-amber-100 text-amber-600',
        check: 'bg-amber-500',
      },
      emerald: {
        icon: 'bg-emerald-100 text-emerald-600',
        active: 'bg-emerald-50',
        text: 'text-emerald-600',
        badge: 'bg-emerald-100 text-emerald-600',
        check: 'bg-emerald-600',
      },
      violet: {
        icon: 'bg-violet-100 text-violet-600',
        active: 'bg-violet-50',
        text: 'text-violet-600',
        badge: 'bg-violet-100 text-violet-600',
        check: 'bg-violet-600',
      },
      slate: {
        icon: 'bg-slate-100 text-slate-600',
        active: 'bg-slate-50',
        text: 'text-slate-700',
        badge: 'bg-slate-100 text-slate-600',
        check: 'bg-slate-600',
      },
    }

    return colors[color] || colors.slate
  }

  function getCategoryMeta(value) {
    return (
      categoryMeta[value] || {
        label:
          categoryLabels[value] ||
          value,
        icon: '＋',
        description:
          'Dịch vụ tương tác.',
      }
    )
  }

  function categoryCount(value) {
    return platformServices.filter(
      (item) =>
        String(
          item.category ||
            'other',
        ).toLowerCase() ===
        value,
    ).length
  }

  function changePlatform(value) {
    const params = new URLSearchParams(location.search)
    const urlPlatform = params.get('platform')

    if (value === 'digital' || urlPlatform === 'digital') {
      params.delete('category')
      params.delete('digital_platform')
      params.delete('digital_category')

      if (value === 'digital') {
        params.set('platform', 'digital')
      } else {
        params.delete('platform')
      }

      const query = params.toString()
      const search = query ? '?' + query : ''

      if (search !== location.search) {
        appliedUrlFiltersRef.current = readServiceFilters(search)

        navigate(
          location.pathname + search + location.hash,
          { replace: true, state: location.state }
        )
      }
    }

    setPlatform(value)
    setCategory('')
    setCategoryOpen(false)
    setServiceOpen(false)
    setSelectedId('')
    setTarget('')
    setComments('')
    setReaction('LIKE')
    setQuantity('')
    setError('')
  }

  function changeCategory(value) {
    setCategory(value)
    setCategoryOpen(false)
    setServiceOpen(false)
    setSelectedId('')
    setTarget('')
    setComments('')
    setReaction('LIKE')
    setQuantity('')
    setError('')
  }

  function changeService(value) {
    setSelectedId(value)
    setServiceOpen(false)
    setTarget('')
    setComments('')
    setReaction('LIKE')
    setError('')

    const service =
      services.find(
        (item) =>
          String(item.id) ===
          String(value),
      )

    setQuantity(
      service
        ? String(
            service.min_quantity ||
              1,
          )
        : '',
    )
  }

  function getServiceUnit(service) {
    const name = String(
      service?.name || service?.title || ''
    ).toLowerCase()

    if (/follow|follower|theo dõi/.test(name)) return 'follow'
    if (/like|thích/.test(name)) return 'like'
    if (/view|xem/.test(name)) return 'view'
    if (/comment|bình luận/.test(name)) return 'comment'
    if (/repost|đăng lại/.test(name)) return 'repost'
    if (/share|chia sẻ/.test(name)) return 'share'
    if (/save|lưu bài/.test(name)) return 'save'
    if (/subscribe|subscriber|đăng ký/.test(name)) return 'subscribe'
    if (/reaction|cảm xúc/.test(name)) return 'reaction'
    if (/member|thành viên/.test(name)) return 'member'
    if (/vote|bình chọn/.test(name)) return 'vote'
    if (/click|nhấp/.test(name)) return 'click'

    return 'lượt'
  }


  // NOSCAM_CUSTOMER_TARGET_VALIDATION_V2
  const targetValidation = validateCustomerTarget(
    target,
    platform,
    category,
  )

  function prepareOrder(event) {
    if (platform === 'digital' || platform === 'sms' || platform === 'news') {
      event.preventDefault()
      return
    }

    event.preventDefault()

    if (
      submitting ||
      orderSubmittingRef.current ||
      confirmOpen ||
      depositQrOpen
    ) return

    setError('')

    if (!isLoggedIn) {
      navigate('/login')
      return
    }

    const invalid = []

    if (!selected) invalid.push('service')
    if (
      !target.trim() ||
      !targetValidation.valid
    ) invalid.push('target')
    if (requiresComments && commentLines.length === 0) {
      invalid.push('comments')
    }

    if (selected && (
      !Number.isSafeInteger(numericQuantity) ||
      numericQuantity < Number(selected.min_quantity) ||
      numericQuantity > Number(selected.max_quantity)
    )) {
      invalid.push('quantity')
    }

    if (invalid.length) {
      highlightInvalid(invalid)
    }

    if (!selected) {
      setError(
        'Vui lòng chọn dịch vụ.',
      )
      return
    }

    if (!target.trim()) {
      setError(
        'Vui lòng nhập link, username hoặc ID.',
      )
      return
    }

    if (requiresComments && commentLines.length === 0) {
      setError('Vui lòng nhập nội dung bình luận.')
      return
    }

    if (!Number.isSafeInteger(numericQuantity)) {
      setError('Số lượng phải là số nguyên hợp lệ.')
      return
    }

    if (
      numericQuantity <
        Number(
          selected.min_quantity,
        ) ||
      numericQuantity >
        Number(
          selected.max_quantity,
        )
    ) {
      setError(
        `Số lượng phải từ ${Number(
          selected.min_quantity,
        ).toLocaleString(
          'vi-VN',
        )} đến ${Number(
          selected.max_quantity,
        ).toLocaleString(
          'vi-VN',
        )}.`,
      )
      return
    }

    if (balance === null) {
      setError(
        'Không kiểm tra được số dư.',
      )
      return
    }

    if (
      !targetValidation.valid
    ) {
      highlightInvalid(['target'])
      setError(targetValidation.message)
      return
    }

    promotionRequestRef.current += 1
    setPromotionCode('')
    setPromotionQuote(null)
    setPromotionError('')
    setPromotionLoading(false)
    setConfirmOpen(true)
  }

  const [adminNotice, setAdminNotice] =
    useState(false)
  const [orderResult, setOrderResult] = useState(null)
  const orderSubmittingRef = useRef(false)

  // NOSCAM_WALLET_RECOVERY_V1187
  const [walletRecovering, setWalletRecovering] = useState(false)
  const [walletRecoveryError, setWalletRecoveryError] = useState('')
  const walletRecoveryRef = useRef(null)

  useEffect(() => {
    return () => {
      const pending = walletRecoveryRef.current
      walletRecoveryRef.current = null
      pending?.abort()
    }
  }, [customerSessionToken])

  useEffect(() => {
    setWalletRecovering(false)
    setWalletRecoveryError('')
  }, [customerSessionToken])

  async function recoverOrderWallet() {
    const requestToken = getCustomerToken()

    if (
      !requestToken ||
      requestToken !== customerSessionToken ||
      submitting ||
      orderSubmittingRef.current ||
      walletRecoveryRef.current ||
      orderResult?.type !== 'success' ||
      orderResult.balance !== null
    ) return

    const controller = new AbortController()
    walletRecoveryRef.current = controller

    setWalletRecovering(true)
    setWalletRecoveryError('')

    const sameAccount = () =>
      walletRecoveryRef.current === controller &&
      getCustomerToken() === requestToken

    let timer

    try {
      const timeout = new Promise((_, reject) => {
        timer = setTimeout(() => {
          reject(new Error('WALLET_RECOVERY_TIMEOUT'))
          controller.abort()
        }, 10000)
      })

      const response = await Promise.race([
        customerService.wallet(controller.signal),
        timeout,
      ])

      if (!sameAccount()) return

      const value = readWalletBalance(response)

      if (!Number.isFinite(value) || value < 0) {
        throw new Error('INVALID_WALLET_BALANCE')
      }

      setBalance(value)

      setOrderResult(current =>
        current?.type === 'success'
          ? { ...current, balance: value }
          : current
      )

      setWalletRecoveryError('')
    } catch {
      if (sameAccount()) {
        setBalance(null)
        setWalletRecoveryError(
          'Chưa thể cập nhật số dư. Vui lòng thử lại.'
        )
      }
    } finally {
      clearTimeout(timer)

      if (walletRecoveryRef.current === controller) {
        walletRecoveryRef.current = null
        setWalletRecovering(false)
      }
    }
  }


  // NOSCAM_SEO_FILTER_SYNC_V1
  const appliedUrlFiltersRef = useRef(
    readServiceFilters(location.search)
  )

  useEffect(() => {
    const next = readServiceFilters(location.search)
    const previous = appliedUrlFiltersRef.current

    if (
      previous.platform === next.platform &&
      previous.category === next.category
    ) {
      return
    }

    // Never reset an order during confirmation,
    // submission or an open deposit QR dialog.
    if (
      submitting ||
      orderSubmittingRef.current ||
      confirmOpen ||
      depositQrOpen
    ) {
      return
    }

    appliedUrlFiltersRef.current = next

    // Preserve the current form when its filters
    // already match the requested URL.
    if (
      platform === next.platform &&
      category === next.category
    ) {
      return
    }

    setPlatform(next.platform)
    setCategory(next.category)
    setCategoryOpen(false)
    setServiceOpen(false)
    setSelectedId('')
    setTarget('')
    setComments('')
    setReaction('LIKE')
    setQuantity('')
    setError('')
    setInvalidFields([])
  }, [
    location.search,
    platform,
    category,
    submitting,
    confirmOpen,
    depositQrOpen,
  ])


  // NOSCAM_CUSTOMER_REORDER_RESTORE_V2
  const consumedReorderRef = useRef(null)

  useEffect(() => {
    const draft = location.state?.customerReorderDraft

    if (!draft || loading || !draftUserId) return

    if (
      submitting ||
      orderSubmittingRef.current ||
      confirmOpen ||
      depositQrOpen
    ) return

    if (consumedReorderRef.current === location.key) return

    consumedReorderRef.current = location.key

    const service = services.find(
      item => String(item.id) === String(draft.serviceId)
    )

    if (!service) {
      setDraftNotice(
        'Dịch vụ của đơn cũ hiện không còn khả dụng.'
      )
      setError(
        'Vui lòng chọn một dịch vụ khác để tiếp tục.'
      )
    } else {
      appliedUrlFiltersRef.current =
        readServiceFilters(location.search)

      setPlatform(service.platform)
      setCategory(service.category)
      setSelectedId(String(service.id))
      setServiceOpen(false)
      setCategoryOpen(false)
      setTarget(String(draft.target || ''))
      setQuantity(String(draft.quantity || ''))
      setComments(String(draft.comments || ''))
      setReaction(draft.reaction || 'LIKE')
      setError('')
      setInvalidFields([])
      setDraftNotice(
        'Đã điền thông tin đơn cũ. Vui lòng kiểm tra giá, số lượng và xác nhận lại.'
      )
    }

    const nextState = { ...location.state }
    delete nextState.customerReorderDraft

    navigate(
      location.pathname + location.search + location.hash,
      {
        replace: true,
        state: nextState,
      }
    )
  }, [
    location.key,
    location.state,
    location.pathname,
    location.search,
    location.hash,
    loading,
    draftUserId,
    services,
    navigate,
    submitting,
    confirmOpen,
    depositQrOpen,
  ])


  function clearPromotion(value = '') {
    promotionRequestRef.current += 1
    setPromotionCode(value)
    setPromotionQuote(null)
    setPromotionError('')
    setPromotionLoading(false)
  }

  async function applyPromotion() {
    const code = promotionCode.trim().toUpperCase()
    if (!selected || submitting || promotionLoading) return

    if (!code) {
      setPromotionError('Vui lòng nhập mã khuyến mãi.')
      return
    }

    const token = customerSessionToken
    const requestId = ++promotionRequestRef.current
    const serviceId = selected.id
    const quantity = numericQuantity

    setPromotionQuote(null)
    setPromotionError('')
    setPromotionLoading(true)

    const isCurrent = () =>
      promotionRequestRef.current === requestId &&
      Boolean(token) &&
      getCustomerToken() === token

    try {
      const response = await customerService.quoteSocialPromotion({
        service_id: serviceId,
        quantity,
        promotion_code: code,
      })

      if (!isCurrent()) return

      const quote = response?.data?.data ?? response?.data ?? response

      if (
        quote?.code !== code ||
        !Number.isFinite(Number(quote.paid_amount)) ||
        Number(quote.paid_amount) <= 0 ||
        Number(quote.discount_amount) <= 0 ||
        Math.abs(Number(quote.original_amount) - total) >= 0.0001
      ) {
        throw new Error('Giá dịch vụ đã thay đổi. Vui lòng kiểm tra lại.')
      }

      setPromotionCode(code)
      setPromotionQuote({
        ...quote,
        serviceId,
        quantity,
        sessionToken: token,
      })
    } catch (err) {
      if (isCurrent()) {
        setPromotionError(err?.message || 'Không thể áp dụng mã.')
      }
    } finally {
      if (isCurrent()) setPromotionLoading(false)
    }
  }

  async function confirmOrder() {
    if (socialAvailability.blocked) return


    async function readOrderWalletWithTimeout() {
      const controller = new AbortController()
      let timer

      try {
        const timeout = new Promise((_, reject) => {
          timer = setTimeout(() => {
            reject(new Error('ORDER_WALLET_TIMEOUT'))
            controller.abort()
          }, 10000)
        })

        return await Promise.race([
          customerService.wallet(controller.signal),
          timeout,
        ])
      } finally {
        clearTimeout(timer)
      }
    }
    const requestToken = customerSessionToken
    const sameOrderAccount = () =>
      Boolean(requestToken) &&
      getCustomerToken() === requestToken

    if (!sameOrderAccount()) return

    if (
      orderSubmittingRef.current ||
      submitting ||
      !selected
    ) {
      return
    }

    if (
      promotionLoading ||
      checkoutInsufficient ||
      balance === null
    ) return

    if (
      !Number.isSafeInteger(numericQuantity) ||
      numericQuantity < Number(selected.min_quantity) ||
      numericQuantity > Number(selected.max_quantity) ||
      !target.trim() ||
      !targetValidation.valid
    ) {
      setConfirmOpen(false)
      setError('Thông tin đặt hàng không hợp lệ. Vui lòng kiểm tra lại.')
      return
    }

    if (promotionCode.trim() && !activePromotion) {
      setPromotionError('Vui lòng áp dụng hoặc bỏ mã trước khi đặt đơn.')
      return
    }

    if (
      activePromotion &&
      Date.parse(activePromotion.ends_at) <= Date.now()
    ) {
      setPromotionQuote(null)
      setPromotionError('Mã đã hết hạn.')
      return
    }

    orderSubmittingRef.current = true
    setOrderResult(null)
    setSubmitting(true)
    setError('')

    try {
      const isFacebookReaction =
        supportsChannelReaction(selected)

      const orderOptions = {
        ...(requiresComments
          ? { comments: commentLines.join('\n') }
          : {}),
        ...(isFacebookReaction
          ? { reaction }
          : {}),
      }

      if (!sameOrderAccount()) return

      await customerService.createOrder({
        service_id: selected.id,
        expected_sell_price_per_1000:
          Number(selected.sell_price_per_1000).toFixed(4),
        ...orderOptions,
        ...(activePromotion
          ? {
              promotion_code: activePromotion.code,
              expected_paid_amount: Number(
                activePromotion.paid_amount
              ).toFixed(4),
            }
          : {}),
        target: target.trim(),
        quantity:
          numericQuantity,
        idempotency_key:
          getOrderKey(
            selected.id,
            target,
            numericQuantity,
            orderOptions,
            activePromotion?.code || '',
          ),
      })

      if (!sameOrderAccount()) return

      try {
        sessionStorage.removeItem(
          'noscam-social-pending-order',
        )
      } catch {
        // Storage không khả dụng.
      }

      window.dispatchEvent(
        new Event(
          'noscam-customer-updated',
        ),
      )

      setConfirmOpen(false)

      // NOSCAM_ORDER_RESPONSE_V1185
      // The order has succeeded. Do not wait for the wallet
      // request before showing the confirmed result.
      setBalance(null)

      clearOrderDraft(draftUserId)
      setAvailableDraft(null)
      setDraftNotice('')

      setOrderResult({
        type: 'success',
        balance: null,
      })

      // Keep the submission lock until the wallet is verified.
      // The result dialog is allowed to render during this time.
      try {
        if (!sameOrderAccount()) return

        const walletResponse = await readOrderWalletWithTimeout()

        if (!sameOrderAccount()) return

        const walletValue = readWalletBalance(walletResponse)
        setBalance(walletValue)

        setOrderResult(current =>
          current?.type === 'success'
            ? { ...current, balance: walletValue }
            : current
        )
      } catch {
        if (sameOrderAccount()) {
          setBalance(null)
        }
        // A wallet failure must not change the order result.
      }
    } catch (err) {
      if (!sameOrderAccount()) return

      setConfirmOpen(false)

      const message =
        err?.message ||
        'Không tạo được đơn.'

      if (
        message.includes(
          'Vui lòng liên hệ Admin',
        )
      ) {
        setError('')
        setAdminNotice(true)
      } else {
        setError(message)
        const uncertain = !err?.status || Number(err.status) >= 500
        setOrderResult({
          type: 'error',
          message: uncertain
            ? 'Chưa xác định được kết quả tạo đơn. Vui lòng kiểm tra lịch sử đơn hàng hoặc liên hệ hỗ trợ trước khi thử lại, để tránh đặt trùng.'
            : message,
        })
      }

      try {
        if (!sameOrderAccount()) return

        const response =
          await readOrderWalletWithTimeout()

        if (!sameOrderAccount()) return

        setBalance(readWalletBalance(response))
      } catch {
        // Giữ lỗi đặt đơn.
      }
    } finally {
      orderSubmittingRef.current = false
      setSubmitting(false)
    }
  }

  return (
    <>
      <main className="bg-white min-h-screen px-3 py-3 sm:px-5 sm:py-4">
        <div className="mx-auto max-w-6xl">


          {customerSessionToken && (
            <CustomerHomepage
              key={customerSessionToken}
              token={customerSessionToken}
              services={services}
              selected={selected}
              target={target}
              platform={platform}
              locked={submitting || confirmOpen || depositQrOpen}
              onSelectService={(id) => {
                if (
                  submitting ||
                  orderSubmittingRef.current ||
                  confirmOpen ||
                  depositQrOpen
                ) return

                const service = services.find(
                  item => String(item.id) === String(id)
                )

                if (!service) return

                if (String(selected?.id) === String(service.id)) {
                  document.getElementById('tao-don')
                    ?.scrollIntoView({ block: 'start' })
                  return
                }

                if (
                  (target.trim() || comments.trim() || String(quantity || '').trim()) &&
                  !window.confirm('Chọn dịch vụ khác sẽ xóa nội dung đơn đang nhập. Tiếp tục?')
                ) return

                appliedUrlFiltersRef.current =
                  readServiceFilters(location.search)

                setPlatform(service.platform)
                setCategory(service.category)
                setSelectedId(String(service.id))
                setServiceOpen(false)
                setCategoryOpen(false)
                setTarget('')
                setQuantity('')
                setComments('')
                setReaction('LIKE')
                setError('')
                setInvalidFields([])

                document.getElementById('tao-don')
                  ?.scrollIntoView({ block: 'start' })
              }}
              onUseLink={(value) => {
                if (
                  submitting ||
                  orderSubmittingRef.current ||
                  confirmOpen ||
                  depositQrOpen ||
                  !selected
                ) return

                if (
                  target.trim() &&
                  target !== value &&
                  !window.confirm('Thay link đang nhập bằng link đã lưu?')
                ) return

                setTarget(String(value))
                setInvalidFields([])

                document.querySelector('[data-order-field="target"]')
                  ?.scrollIntoView({ block: 'center' })
              }}
            />
          )}

  {/* NOSCAM SOCIAL COMPACT HEADER V1 */}
          <section className="rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <h1 className="text-lg font-black tracking-tight text-slate-900 sm:text-xl">
                Tăng tương tác mạng xã hội
              </h1>

              <button
                type="button"
                onClick={() => {
                  if (!isLoggedIn) {
                    navigate('/login')
                    return
                  }
                  setGuideOpen(true)
                }}
                className="inline-flex min-h-10 items-center gap-1.5 rounded-lg px-2 text-xs font-semibold text-slate-500 transition hover:bg-slate-50 hover:text-blue-600 sm:text-sm"
              >
                <svg
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  strokeWidth="1.8"
                  className="h-4 w-4"
                  aria-hidden="true"
                >
                  <circle cx="12" cy="12" r="9" />
                  <path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 2-3 4M12 17h.01" />
                </svg>
                Hướng dẫn
              </button>
            </div>

            <div className="mt-2 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div className="flex min-w-0 items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50 px-3 py-2 sm:px-4">
                <div className="flex min-w-0 items-center gap-3">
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
                      {isLoggedIn ? 'Số dư ví' : 'Tài khoản'}
                    </div>
                    <div className="break-all text-base font-black tabular-nums text-blue-700 sm:text-lg">
                      {isLoggedIn
                        ? balance === null ? '...' : money(balance)
                        : 'Chưa đăng nhập'}
                    </div>
                  </div>
                </div>

                <Link
                  to={isLoggedIn ? '/wallet' : '/login'}
                  className="inline-flex min-h-9 shrink-0 items-center justify-center rounded-lg bg-blue-600 px-3 text-xs font-bold text-white transition hover:bg-blue-700 sm:text-sm"
                >
                  {isLoggedIn ? '+ Nạp tiền' : 'Đăng nhập'}
                </Link>
              </div>

              <div className="grid grid-cols-2 gap-2 lg:flex">
                <a
                  href="#tao-don"
                  className="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-blue-600 px-3 text-xs font-bold text-white transition hover:bg-blue-700 sm:px-5 sm:text-sm"
                >
                  <span aria-hidden="true">＋</span>
                  Tạo đơn hàng
                </a>

                <Link
                  to="/my-orders"
                  className="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-600 sm:px-5 sm:text-sm"
                >
                  <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.8"
                    className="h-4 w-4"
                    aria-hidden="true"
                  >
                    <rect x="5" y="3" width="14" height="18" rx="2" />
                    <path d="M9 8h6M9 12h6M9 16h4" />
                  </svg>
                  Xem đơn hàng
                </Link>
              </div>
            </div>
          </section>




          <motion.form
            noValidate
                    id="tao-don"
            {...rise(0.09)}
            onSubmit={(event) => {
              if (guideOpen) {
                event.preventDefault()
                event.stopPropagation()
                return
              }
              prepareOrder(event)
            }}
            className="relative isolate mt-3 min-h-[540px] max-[374px]:min-h-[640px] scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:min-h-[520px] sm:p-5"
          >
            {(loading || error) && (
              <div className="mb-3 min-h-[58px]">
                {error && (
                  <div
                    role="alert"
                    className="rounded-2xl border border-red-100 bg-red-50 p-4 font-semibold text-red-600"
                  >
                    {error}
                  </div>
                )}
              </div>
            )}

            <FeatureUnavailable feature="social" className="mb-3" />
            {/* NOSCAM_ORDER_LOGIN_GATE_V1 */}
            <fieldset
              disabled={!isLoggedIn}
              className={
                !isLoggedIn
                  ? 'min-w-0 pointer-events-none select-none opacity-35 blur-[1.5px]'
                  : 'min-w-0'
              }
            >



            {loading ? (
              <div
                role="status"
                aria-live="polite"
                className="flex min-h-[400px] items-center justify-center rounded-2xl bg-slate-50 p-6 text-center text-sm text-slate-500"
              >
                Đang tải dịch vụ...
              </div>
            ) : (
              <div className="space-y-6">
                <div>
                  <label className="mb-3 block text-sm font-black text-slate-700">
                    1. Chọn nền tảng
                  </label>

                  <div className="grid grid-cols-3 gap-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 sm:gap-3">
                    {availablePlatforms.map(
                      (item) => {
                        const active =
                          platform ===
                          item.value

                        const count =
                          (item.value === 'sms' || item.value === 'news'
                            ? customServices
                            : services).filter(
                            (service) =>
                              service.platform ===
                              item.value,
                          ).length

                        return (
                          <motion.button
                            type="button"
                            key={item.value}
                            {...rise(0.13 + platformOptions.findIndex((p) => p.value === item.value) * 0.055)}
                            {...(reduceMotion ? {} : {
                              whileHover: { y: -4, scale: 1.015, boxShadow: '0 12px 28px rgba(15,23,42,0.10)' },
                              whileTap: { scale: 0.98 },
                            })}
                            onClick={() => {
                              changePlatform(item.value)
                              window.setTimeout(() => {
                                const target = document.getElementById('chon-loai-dich-vu')
                                if (target) {
                                  const top = target.getBoundingClientRect().top
                                    + window.scrollY - 360
                                  window.scrollTo({
                                    top: Math.max(0, top),
                                    behavior: 'smooth',
                                  })
                                }
                              }, 180)
                            }}
                            className={`relative flex min-w-0 flex-col items-center justify-center gap-2 rounded-xl border p-2 text-center transition sm:flex-row sm:justify-start sm:gap-3 sm:rounded-2xl sm:p-4 sm:text-left ${
                              active
                                ? item.value === 'digital'
                                  ? 'border-blue-500 bg-blue-50 ring-1 ring-blue-500/10'
                                  : item.value === 'facebook'
                                  ? 'border-[#1877F2] bg-blue-50 shadow-md'
                                  : item.value === 'instagram'
                                    ? 'border-pink-500 bg-pink-50 shadow-md'
                                    : 'border-slate-950 bg-slate-100 shadow-md'
                                : 'border-slate-200 bg-white hover:border-blue-200'
                            }`}
                          >
                            <span
                              className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:h-12 sm:w-12 sm:rounded-2xl ${
                                active
                                  ? 'bg-white'
                                  : 'bg-slate-50'
                              }`}
                            >
                              <motion.span
                                className="inline-flex"
                                animate={reduceMotion ? { scale: 1 } : active ? { scale: [1, 1.12, 1] } : { scale: 1 }}
                                transition={{ duration: 0.4 }}
                              >
                                {item.value === 'digital' ? (
                                  <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="1.8"
                                    className="h-7 w-7 text-blue-600"
                                    aria-hidden="true"
                                  >
                                    <rect x="3" y="3" width="7" height="7" rx="2" />
                                    <rect x="14" y="3" width="7" height="7" rx="2" />
                                    <rect x="3" y="14" width="7" height="7" rx="2" />
                                    <rect x="14" y="14" width="7" height="7" rx="2" />
                                  </svg>
                                ) : (
                                  <PlatformIcon
                                    platform={item.value}
                                    className="h-7 w-7"
                                  />
                                )}
                              </motion.span>
                            </span>

                            <div className="min-w-0">
                              <div
                                className={`font-black ${
                                  active
                                    ? 'text-blue-600'
                                    : 'text-slate-950'
                                }`}
                              >
                                {item.label}
                              </div>

                              <div className="mt-0.5 text-xs font-semibold text-slate-400">
                                {item.value === 'digital'
                                  ? 'Hỗ trợ tài khoản'
                                  : `${count} dịch vụ`}
                              </div>
                            </div>

                            {active && (
                              <span className="absolute right-3 top-3 flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[10px] font-black text-white">
                                ✓
                              </span>
                            )}
                          </motion.button>
                        )
                      },
                    )}
                  </div>
                </div>

                {platform === 'digital' ? (
                  null
                ) : platform === 'sms' || platform === 'news' ? (
                  <CustomServiceOrderForm
                    key={platform}
                    platform={platform}
                    services={customServices}
                    loading={customLoading}
                    loadError={customLoadError}
                    balance={balance}
                    onBalanceChange={setBalance}
                  />
                ) : (
                  <>
<div className="relative z-30">
                  <label id="chon-loai-dich-vu" className="mb-2 block text-sm font-black text-slate-700">
                    2. Loại dịch vụ
                  </label>

                  <button
                    type="button"
                    disabled={!platform}
                    onClick={() => {
                      if (platform) {
                        setCategoryOpen(
                          (value) => !value,
                        )
                      }
                    }}
                    className={`flex w-full items-center justify-between rounded-2xl border bg-white p-4 text-left transition ${
                      categoryOpen
                        ? 'border-blue-500 ring-4 ring-blue-50'
                        : 'border-slate-200 hover:border-blue-300'
                    } ${
                      !platform
                        ? 'cursor-not-allowed bg-slate-50 opacity-60'
                        : ''
                    }`}
                  >
                    {category ? (
                      <div className="flex min-w-0 items-center gap-3">
                        <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-xl font-black ${categoryColors(category).icon}`}>
                          <AnimatedCategoryIcon category={category} />
                        </span>

                        <div className="min-w-0">
                          <div className="font-black text-slate-950">
                            {
                              getCategoryMeta(
                                category,
                              ).label
                            }
                          </div>

                          <div className="mt-0.5 truncate text-xs font-medium text-slate-400">
                            {
                              getCategoryMeta(
                                category,
                              ).description
                            }
                          </div>
                        </div>
                      </div>
                    ) : (
                      <div className="flex items-center gap-3">
                        <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-50 text-lg text-slate-400">
                          ◫
                        </span>

                        <div>
                          <div className="font-bold text-slate-500">
                            {platform
                              ? 'Chọn loại dịch vụ'
                              : 'Chọn nền tảng trước'}
                          </div>

                          {platform && (
                            <div className="mt-0.5 text-xs text-slate-400">
                              Follow, Like, View, Comment...
                            </div>
                          )}
                        </div>
                      </div>
                    )}

                    <motion.span
                      animate={{
                        rotate:
                          categoryOpen
                            ? 180
                            : 0,
                      }}
                      className="ml-4 shrink-0 text-sm font-black text-slate-400"
                    >
                      ▼
                    </motion.span>
                  </button>

                  <AnimatePresence>
                    {categoryOpen &&
                      platform && (
                        <motion.div
                          initial={{
                            opacity: 0,
                            y: -8,
                            scale: 0.99,
                          }}
                          animate={{
                            opacity: 1,
                            y: 0,
                            scale: 1,
                          }}
                          exit={{
                            opacity: 0,
                            y: -8,
                            scale: 0.99,
                          }}
                          transition={{
                            duration: 0.16,
                          }}
                          className="absolute left-0 right-0 top-[calc(100%+8px)] z-50 overflow-hidden rounded-2xl border border-slate-200 bg-white p-2 shadow-2xl"
                        >
                          <div className="max-h-80 overflow-y-auto">
                            {availableCategories.map(
                              (value) => {
                                const meta =
                                  getCategoryMeta(
                                    value,
                                  )

                                const active =
                                  category ===
                                  value

                                const colors =
                                  categoryColors(
                                    value,
                                  )

                                return (
                                  <motion.button
                                    type="button"
                                    key={value}
                                    {...(reduceMotion ? {} : {
                                      initial: { opacity: 0, x: -8 },
                                      animate: { opacity: 1, x: 0 },
                                      transition: { duration: 0.2, delay: Math.min(availableCategories.indexOf(value), 8) * 0.025 },
                                      whileHover: { x: 3 },
                                      whileTap: { scale: 0.99 },
                                    })}
                                    onClick={() =>
                                      changeCategory(
                                        value,
                                      )
                                    }
                                    className={`group mb-2 flex w-full items-center gap-3 rounded-2xl border px-4 py-3.5 text-left transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md ${
                                      active
                                         ? `${colors.active} border-blue-200 shadow-sm`
                                         : 'border-slate-100 bg-white hover:border-slate-200 hover:bg-slate-50'
                                    }`}
                                  >
                                    <span
                                      className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:h-12 sm:w-12 sm:rounded-2xl transition-transform duration-200 group-hover:scale-105 ${
                                        active
                                          ? `${colors.icon} shadow-sm`
                                          : colors.icon
                                      }`}
                                    >
                                      <AnimatedCategoryIcon category={value} />
                                    </span>

                                    <div className="min-w-0 flex-1 basis-[calc(100%-3.25rem)]">
                                      <div
                                        className={`text-sm font-extrabold tracking-tight ${
                                          active
                                            ? colors.text
                                            : 'text-slate-900'
                                        }`}
                                      >
                                        {
                                          meta.label
                                        }
                                      </div>

                                      <div className="mt-1 truncate text-xs leading-5 text-slate-500">
                                        {
                                          meta.description
                                        }
                                      </div>
                                    </div>

                                    <div className="ml-3 flex shrink-0 items-center gap-3">
                                      <span
                                        className={`rounded-full px-2.5 py-1 text-[11px] font-bold ${colors.badge}`}
                                      >
                                        {categoryCount(
                                          value,
                                        )}{' '}
                                        dịch vụ
                                      </span>

                                      {active && (
                                        <span className={`flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-black text-white ${colors.check}`}>
                                          ✓
                                        </span>
                                      )}
                                    </div>
                                  </motion.button>
                                )
                              },
                            )}
                          </div>
                        </motion.div>
                      )}
                  </AnimatePresence>
                </div>


                <div className="relative z-20">
                  {/* NOSCAM_VISIBLE_SERVICE_CARDS_V2 */}
                  {draftUserId && (availableDraft || draftNotice) && (
                    <div className="mb-3 rounded-xl border border-blue-100 bg-blue-50 p-3">
                      {availableDraft && (
                        <div className="flex flex-wrap items-center gap-3">
                          <button
                            type="button"
                            disabled={loading || submitting}
                            onClick={restoreCurrentDraft}
                            className="rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white disabled:opacity-50"
                          >
                            Khôi phục đơn nháp
                          </button>
                          <button
                            type="button"
                            onClick={() => {
                              clearOrderDraft(draftUserId)
                              setAvailableDraft(null)
                              setDraftNotice('Đã xóa đơn nháp.')
                            }}
                            className="text-xs font-bold text-slate-500"
                          >
                            Xóa đơn nháp
                          </button>
                        </div>
                      )}
                      {draftNotice && (
                        <p role="status" className="mt-2 text-xs text-blue-800">
                          {draftNotice}
                        </p>
                      )}
                    </div>
                  )}


                  <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <label className="text-sm font-black text-slate-700">
                      3. Dịch vụ
                    </label>

                    {category && (
                      <span className="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700">
                        {categoryServices.length} dịch vụ
                      </span>
                    )}
                  </div>

                  {!category ? (
                    <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-sm text-slate-500">
                      Vui lòng chọn loại dịch vụ ở bước 2.
                    </div>
                  ) : categoryServices.length === 0 ? (
                    <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-sm text-slate-500">
                      Chưa có dịch vụ khả dụng.
                    </div>
                  ) : (
                    <div className="space-y-2 rounded-2xl border border-slate-200 bg-slate-50/50 p-3">
                      <p className="px-1 pb-1 text-xs font-medium text-slate-500">
                        Chọn một dịch vụ để tiếp tục đặt hàng.
                      </p>
                      {categoryServices.length === 0 && (
                        <div className="rounded-xl bg-white p-4 text-center text-sm text-slate-500">
                          Không tìm thấy dịch vụ phù hợp. Hãy thử thay đổi bộ lọc.
                        </div>
                      )}
                      <ScrollableList
                        key={JSON.stringify(categoryServices.map(item => item.id))}
                      >
                        {categoryServices.map(
                              (item) => {
                                // NOSCAM_SERVICE_RECOMMENDATION_V4
                                const recommended =
                                  item.is_recommended === true ||
                                  item.is_recommended === 1 ||
                                  item.is_recommended === '1'

                                const active =
                                  String(
                                    selectedId,
                                  ) ===
                                  String(
                                    item.id,
                                  )

                                const colors =
                                  categoryColors(
                                    category,
                                  )

                                return (
                                  <motion.button
                                    type="button"
                                    key={item.id}
                                    {...(reduceMotion ? {} : {
                                      initial: { opacity: 0, y: 6 },
                                      animate: { opacity: 1, y: 0 },
                                      transition: { duration: 0.18 },
                                      whileHover: { x: 3 },
                                      whileTap: { scale: 0.99 },
                                    })}
                                    onClick={() =>
                                      changeService(
                                        String(
                                          item.id,
                                        ),
                                      )
                                    }
                                    className={`group flex w-full min-w-0 flex-wrap items-start gap-x-3 gap-y-2 rounded-xl border border-slate-200 bg-white p-3 text-left transition-all duration-200 hover:border-blue-100 hover:bg-blue-50/50 ${
                                      active
                                        ? colors.active
                                        : 'hover:bg-slate-50'
                                    }`}
                                  >
                                    <span
                                      className={`mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${
                                        active
                                          ? colors.icon
                                          : 'bg-slate-50'
                                      }`}
                                    >
                                      <PlatformIcon
                                        platform={
                                          item.platform
                                        }
                                        className="h-5 w-5"
                                      />
                                    </span>

                                    <div className="min-w-0 flex-1 basis-[calc(100%-3.25rem)] sm:basis-auto">
                                      <div
                                        className={`text-sm font-black leading-5 ${
                                          active
                                            ? colors.text
                                            : 'text-slate-900'
                                        }`}
                                      >
                                        {recommended && (
                                          <span className="noscam-recommendation-label">
                                            KHUYÊN DÙNG
                                          </span>
                                        )}
                                        {item.name}
                                      </div>

                                      <div className="mt-1 flex flex-wrap items-center gap-2 text-[11px] font-semibold text-slate-400">
                                        <span className="rounded-md bg-slate-100 px-2 py-1">
                                          Min{' '}
                                          {Number(
                                            item.min_quantity,
                                          ).toLocaleString(
                                            'vi-VN',
                                          )}
                                        </span>

                                        <span className="rounded-md bg-slate-100 px-2 py-1">
                                          Max{' '}
                                          {Number(
                                            item.max_quantity,
                                          ).toLocaleString(
                                            'vi-VN',
                                          )}
                                        </span>
                                      </div>
                                    </div>

                                    <div className="ml-auto flex w-full items-center justify-end gap-2 border-t border-slate-100 pt-2 text-right sm:ml-3 sm:block sm:w-auto sm:border-0 sm:pt-0">
                                      <div
                                        className={`text-sm font-black ${
                                          active
                                            ? colors.text
                                            : 'text-blue-600'
                                        }`}
                                      >
                                        {Number(item.sell_price_per_1000) > 0
                                          ? moneyUnit(Number(item.sell_price_per_1000) / 1000)
                                          : 'Liên hệ Admin'}
                                      </div>

                                      <div className="text-[10px] font-bold text-slate-400">
                                        / {getServiceUnit(item)}
                                      </div>

                                      {active && (
                                        <span
                                          className={`mt-2 ml-auto flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-black text-white ${colors.check}`}
                                        >
                                          ✓
                                        </span>
                                      )}
                                    </div>
                                  </motion.button>
                                )
                              },
                            )}
                      </ScrollableList>
                    </div>
                  )}
                </div>

                <AnimatePresence mode="wait">
                {selected && (
                  <motion.div
                    key={String(selected.id)}
                    {...rise(0)}
                    exit={reduceMotion ? undefined : { opacity: 0, y: -8 }}
                    className="space-y-6"
                  >
                    <div>
                      <label className="mb-2 block text-sm font-black text-slate-700">
                        4. Link
                      </label>

                      <input data-order-field="target"
                        required
                        value={target}
                        onChange={(e) =>
                          setTarget(
                            e.target.value,
                          )
                        }
                        placeholder="Nhập đường dẫn https://..."
                        aria-describedby="customer-target-feedback"

                        className={`w-full rounded-2xl border px-4 py-4 outline-none transition ${invalidFields.includes("target") ? 'border-red-500 bg-red-50 ring-2 ring-red-200' : 'border-slate-200 focus:border-blue-500'}`}
                      />
                      {target.trim() && (
                        <div
                          id="customer-target-feedback"
                          aria-live="polite"
                          className={`mt-2 rounded-lg px-3 py-2 text-xs font-semibold ${
                            !targetValidation.valid
                              ? 'bg-red-50 text-red-700'
                              : targetValidation.warning
                                ? 'bg-amber-50 text-amber-700'
                                : 'bg-emerald-50 text-emerald-700'
                          }`}
                        >
                          {targetValidation.message}
                          {targetValidation.valid &&
                            !targetValidation.warning && (
                            <span className="mt-1 block font-normal">
                              Chưa xác minh tài khoản hoặc nội dung có công khai hay không.
                            </span>
                          )}
                        </div>
                      )}

                        {invalidFields.includes('target') && (
                          <p className="mt-2 text-sm font-semibold text-red-600">
                            {!target.trim()
                              ? 'Vui lòng nhập link.'
                              : 'Link không hợp lệ. Vui lòng nhập đường dẫn đầy đủ.'}
                          </p>
                        )}
                    </div>
                    {supportsChannelReaction(selected) && (
                        <div>
                          <label className="mb-2 block text-sm font-black text-slate-700">
                            5. Chọn cảm xúc Facebook
                          </label>
                          <div className="grid grid-cols-4 gap-2 sm:grid-cols-7">
                            {[
                              ['LIKE', '👍', 'Thích'],
                              ['LOVE', '❤️', 'Yêu thích'],
                              ['CARE', '🥰', 'Thương thương'],
                              ['HAHA', '😆', 'Haha'],
                              ['WOW', '😮', 'Wow'],
                              ['SAD', '😢', 'Buồn'],
                              ['ANGRY', '😡', 'Giận'],
                            ].map(([value, emoji, label]) => (
                              <button
                                key={value}
                                type="button"
                                onClick={() => setReaction(value)}
                                aria-pressed={reaction === value}
                                className={`rounded-xl border p-2 text-center transition ${
                                  reaction === value
                                    ? 'border-blue-500 bg-blue-50 ring-2 ring-blue-200'
                                    : 'border-slate-200 bg-white'
                                }`}
                              >
                                <span className="block text-2xl">{emoji}</span>
                                <span className="block text-xs font-semibold">{label}</span>
                              </button>
                            ))}
                          </div>
                        </div>
                      )}

                    {requiresComments && (
                      <div>
                        <label className="mb-2 block text-sm font-black text-slate-700">
                          5. Nội dung bình luận
                        </label>

                        <textarea data-order-field="comments"
                          value={comments}
                          onChange={(e) => setComments(e.target.value)}
                          rows={6}
                          placeholder={"Mỗi dòng là một bình luận..."}
                          className={`w-full rounded-2xl border px-4 py-4 outline-none transition ${invalidFields.includes("comments") ? 'border-red-500 bg-red-50 ring-2 ring-red-200' : 'border-slate-200 focus:border-blue-500'}`}
                        />

                        <p className="mt-2 text-sm font-semibold text-blue-600">
                          Đã nhập: {commentLines.length} bình luận
                        </p>
                      </div>
                    )}



                    {selected?.description?.trim() && (
                      <div className="rounded-2xl border border-blue-100 bg-blue-50/70 p-4">
                        <div className="mb-2 text-sm font-black text-blue-800">
                          Ghi chú dịch vụ
                        </div>

                        <p className="whitespace-pre-wrap break-words text-sm leading-6 text-slate-700">
                          {selected.description}
                        </p>
                      </div>
                    )}

                    <div>
                      <label className="mb-2 block text-sm font-black text-slate-700">
                        5. Số lượng
                      </label>

                      <input data-order-field="quantity"
                        required
                        type="number"
                        step="1"
                        inputMode="numeric"
                        aria-invalid={invalidFields.includes('quantity')}
                        min={
                          selected.min_quantity
                        }
                        max={
                          selected.max_quantity
                        }
                        value={
                            requiresComments
                              ? numericQuantity
                              : quantity
                          }
                          readOnly={requiresComments}
                        onChange={(e) =>
                          setQuantity(
                            e.target.value,
                          )
                        }
                        className={`w-full rounded-2xl border px-4 py-4 outline-none transition ${invalidFields.includes("quantity") ? 'border-red-500 bg-red-50 ring-2 ring-red-200' : 'border-slate-200 focus:border-blue-500'}`}
                      />
                        {invalidFields.includes('quantity') && (
                          <p className="mt-2 text-sm font-semibold text-red-600">
                            {!Number.isSafeInteger(numericQuantity)
                              ? 'Số lượng phải là số nguyên hợp lệ.'
                              : numericQuantity < Number(selected.min_quantity)
                              ? `Số lượng tối thiểu là ${Number(selected.min_quantity).toLocaleString('vi-VN')} lượt.`
                              : `Số lượng tối đa là ${Number(selected.max_quantity).toLocaleString('vi-VN')} lượt.`}
                          </p>
                        )}

                      <div className="mt-2 flex justify-between text-xs font-semibold text-slate-400">
                        <span>
                          Min:{' '}
                          {Number(
                            selected.min_quantity,
                          ).toLocaleString(
                            'vi-VN',
                          )}
                        </span>

                        <span>
                          Max:{' '}
                          {Number(
                            selected.max_quantity,
                          ).toLocaleString(
                            'vi-VN',
                          )}
                        </span>
                      </div>
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                      <div className="flex items-center justify-between gap-4">
                        <span className="font-bold text-slate-500">
                          Đơn giá / 1 {getServiceUnit(selected)}
                        </span>

                        <span className="font-black">
                          {Number(selected.sell_price_per_1000) > 0
                            ? moneyUnit(Number(selected.sell_price_per_1000) / 1000)
                            : 'Liên hệ Admin'}
                        </span>
                      </div>

                      <div className="mt-3 flex items-center justify-between gap-4">
                        <span className="font-bold text-slate-500">
                          Số lượng
                        </span>

                        <span className="font-black">
                          {numericQuantity.toLocaleString(
                            'vi-VN',
                          )}
                        </span>
                      </div>

                      <div className="mt-4 border-t border-slate-200 pt-4">
                        <div className="flex items-center justify-between gap-4">
                          <span className="text-lg font-black">
                            Tổng tiền
                          </span>

                          <motion.span
                            key={money(total)}
                            initial={reduceMotion ? false : { opacity: 0.5, y: 5 }}
                            animate={{ opacity: 1, y: 0 }}
                            transition={{ duration: 0.2 }}
                            className="text-3xl font-black text-blue-600"
                            aria-live="polite"
                          >
                            {money(total)}
                          </motion.span>
                        </div>
                      </div>

                      {isLoggedIn &&
                        balance !==
                          null && (
                          <div className="mt-4 flex items-center justify-between border-t border-slate-200 pt-4">
                            <span className="text-sm font-semibold text-slate-500">
                              Số dư hiện tại
                            </span>

                            <span className="font-black">
                              {money(
                                balance,
                              )}
                            </span>
                          </div>
                        )}
                    </div>


                    {insufficient && (
                      <div className="rounded-2xl border border-red-100 bg-red-50 p-5">
                        <div className="font-black text-red-600">
                          Số dư không đủ
                        </div>

                        <div className="mt-1 text-sm text-red-500">
                          Bạn còn thiếu{' '}
                          <strong>
                            {money(
                              missingAmount,
                            )}
                          </strong>
                          .
                        </div>

                        <button
                          type="button"
                          disabled={topupAvailability.blocked}
                          onClick={() => {
                            if (!topupAvailability.blocked) setDepositQrOpen(true)
                          }}
                          className="mt-3 inline-flex rounded-xl bg-red-600 px-4 py-2.5 text-sm font-black text-white"
                        >
                          Nạp {money(depositAmount)}
                        </button>
                        {missingAmount < 10000 && (
                          <p className="mt-2 text-xs text-red-500">
                            Mức nạp tối thiểu là 10.000 đ.
                            Số tiền dư sau khi đặt đơn vẫn được giữ trong ví.
                          </p>
                        )}
                      </div>
                    )}

                    <PublicSettingText
                      settingKey="orders.instructions"
                      label="Lưu ý bổ sung khi đặt đơn"
                    />

                    {!isLoggedIn ? (
                      <button
                        type="submit"
                        className="w-full rounded-2xl bg-blue-600 px-5 py-4 font-black text-white transition hover:bg-blue-700"
                      >
                        Đăng nhập để đặt đơn
                      </button>
                    ) : insufficient ? (
                      <button
                        type="submit"
                        disabled={submitting || socialAvailability.blocked}
                        className="w-full rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-bold text-blue-700 disabled:opacity-50"
                      >
                        Tiếp tục / Nhập mã khuyến mãi
                      </button>
                    ) : (
                      <button
                        type="submit"
                        disabled={submitting || socialAvailability.blocked}
                        className="w-full rounded-2xl bg-blue-600 px-5 py-4 text-base font-black text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-40"
                      >
                        Tiếp tục đặt đơn
                      </button>
                    )}
                  </motion.div>
                )}
                </AnimatePresence>

                  </>
                )}
</div>
            )}

            </fieldset>

            {!isLoggedIn && (
              <div
                className="absolute inset-0 z-30 flex items-start justify-center rounded-[24px] bg-white/30 px-4 pt-16 sm:px-6 sm:pt-20"
                aria-label="Yêu cầu đăng nhập để tạo đơn hàng"
              >
                <div className="w-full max-w-md rounded-3xl border border-blue-100 bg-white p-6 text-center shadow-[0_20px_70px_rgba(15,23,42,0.15)] sm:p-8">
                  <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
                    <svg
                      xmlns="http://www.w3.org/2000/svg"
                      viewBox="0 0 24 24"
                      fill="none"
                      stroke="currentColor"
                      strokeWidth="1.8"
                      strokeLinecap="round"
                      strokeLinejoin="round"
                      className="h-7 w-7"
                    >
                      <rect x="4" y="10" width="16" height="11" rx="2" />
                      <path d="M8 10V7a4 4 0 0 1 8 0v3" />
                    </svg>
                  </div>

                  <h2 className="mt-4 text-xl font-black text-slate-950">
                    Đăng nhập để tạo đơn hàng
                  </h2>

                  <p className="mt-2 text-sm leading-6 text-slate-500">
                    Vui lòng đăng nhập hoặc đăng ký tài khoản NoScam.vn
                    để chọn dịch vụ và đặt hàng.
                  </p>

                  <div className="mt-6 grid grid-cols-2 gap-3">
                    <Link
                      to="/login"
                      className="flex min-h-12 items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-sm font-bold text-white transition hover:bg-blue-700"
                    >
                      Đăng nhập
                    </Link>

                    <Link
                      to="/register"
                      className="flex min-h-12 items-center justify-center rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-bold text-blue-700 transition hover:bg-blue-100"
                    >
                      Đăng ký
                    </Link>
                  </div>

                  <p className="mt-4 text-xs text-slate-600">
                    Đăng nhập để mở khóa toàn bộ chức năng tạo đơn.
                  </p>
                </div>
              </div>
            )}
</motion.form>

          {platform === 'digital' && (
            <div id="chon-loai-dich-vu" className="min-w-0">
            <DigitalSuspense
              fallback={
                <div
                  role="status"
                  className="rounded-xl border border-slate-200 bg-white p-6 text-center text-sm text-slate-500"
                >
                  Đang tải dịch vụ...
                </div>
              }
            >
              <DigitalServicesPage embedded />
            </DigitalSuspense>
            </div>
          )}
        </div>
      {adminNotice && (
        <div className="fixed inset-0 z-[99999] flex items-center justify-center bg-slate-950/60 p-4">
          <div className="w-full max-w-sm rounded-3xl bg-white p-6 shadow-2xl">
            <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-50 text-2xl font-black text-amber-600">
              !
            </div>

            <h2 className="mt-5 text-2xl font-black text-slate-950">
              Không thể đặt hàng
            </h2>

            <p className="mt-2 text-sm font-medium leading-6 text-slate-500">
              Dịch vụ hiện chưa thể xử lý.
              Vui lòng liên hệ Admin để được hỗ trợ.
            </p>

            <button
              type="button"
              onClick={() =>
                setAdminNotice(false)
              }
              className="mt-6 w-full rounded-2xl bg-slate-950 px-4 py-3 font-black text-white transition hover:bg-slate-800"
            >
              Đã hiểu
            </button>
          </div>
        </div>
      )}

      </main>

      <AnimatePresence>
        {confirmOpen &&
          selected && (
            <motion.div
              initial={reduceMotion ? false : { opacity: 0 }}
              animate={{ opacity: 1 }}
              exit={reduceMotion ? undefined : { opacity: 0 }}
              className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-5 backdrop-blur-sm"
              onClick={() => {
                if (!submitting) {
                  setConfirmOpen(
                    false,
                  )
                }
              }}
            >
              <motion.div
                initial={reduceMotion ? false : { opacity: 0, scale: 0.96, y: 15 }}
                animate={{ opacity: 1, scale: 1, y: 0 }}
                exit={reduceMotion ? undefined : { opacity: 0, scale: 0.96, y: 15 }}
                onClick={(e) =>
                  e.stopPropagation()
                }
                className="max-h-[90dvh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-4 shadow-xl sm:p-5"
              >
                <div className="flex items-center gap-3">
                  <span className="flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-50">
                    <PlatformIcon
                      platform={
                        selected.platform
                      }
                      className="h-7 w-7"
                    />
                  </span>

                  <div>
                    <div className="text-xs font-black uppercase text-blue-600">
                      Xác nhận đơn hàng
                    </div>

                    <div className="mt-1 text-xl font-black">
                      Kiểm tra thông tin
                    </div>
                  </div>
                </div>

                <div className="mt-5 space-y-3">
                  <div className="rounded-2xl bg-slate-50 p-4">
                    <div className="text-xs font-bold text-slate-400">
                      DỊCH VỤ
                    </div>

                    <div className="mt-1 font-black">
                      {selected.name}
                    </div>
                  </div>

                  <div className="rounded-2xl bg-slate-50 p-4">
                    <div className="text-xs font-bold text-slate-400">
                      LINK / USERNAME / ID
                    </div>

                    {/^https?:\/\/[^\s]+$/i.test(target.trim()) ? (
                      <a
                        href={target.trim()}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="mt-1 block break-all font-bold text-blue-600 underline underline-offset-2 hover:text-blue-800"
                      >
                        {target}
                      </a>
                    ) : (
                      <div className="mt-1 break-all font-bold">
                        {target}
                      </div>
                    )}
                  </div>

                  <div className="grid grid-cols-2 gap-3">
                    <div className="rounded-2xl bg-slate-50 p-4">
                      <div className="text-xs font-bold text-slate-400">
                        SỐ LƯỢNG
                      </div>

                      <div className="mt-1 text-lg font-black">
                        {numericQuantity.toLocaleString(
                          'vi-VN',
                        )}
                      </div>
                    </div>

                    <div className="rounded-2xl bg-blue-50 p-4">
                      <div className="text-xs font-bold text-blue-400">
                        THANH TOÁN
                      </div>

                      <div className="mt-1 text-lg font-black text-blue-600">
                        {money(payableTotal)}
                      </div>
                    </div>
                  </div>
                </div>


                <div className="mt-3 space-y-2 rounded-xl border border-slate-200 p-3">
                  <label htmlFor="social-promotion-code" className="text-xs font-bold text-slate-700">
                    Mã khuyến mãi
                  </label>
                  <div className="flex gap-2">
                    <input
                      id="social-promotion-code"
                      value={promotionCode}
                      maxLength={64}
                      autoComplete="off"
                      placeholder="Nhập mã khuyến mãi"
                      disabled={submitting}
                      onChange={event => clearPromotion(event.target.value.toUpperCase())}
                      className="min-w-0 flex-1 rounded-xl border border-slate-200 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500"
                    />
                    <button
                      type="button"
                      disabled={submitting || promotionLoading || !promotionCode.trim()}
                      onClick={applyPromotion}
                      className="shrink-0 rounded-xl bg-blue-600 px-3 py-2 text-xs font-bold text-white hover:bg-blue-700 disabled:opacity-50"
                    >
                      {promotionLoading ? 'Đang kiểm tra...' : 'Áp dụng'}
                    </button>
                  </div>

                  {promotionError && (
                    <p role="alert" className="text-xs text-red-600">{promotionError}</p>
                  )}

                  {promotionCode && (
                    <button
                      type="button"
                      disabled={submitting}
                      onClick={() => clearPromotion()}
                      className="text-xs font-bold text-slate-500 hover:text-red-600"
                    >
                      Bỏ mã
                    </button>
                  )}

                  {activePromotion && (
                    <div className="space-y-2 rounded-lg bg-slate-50 p-3 text-sm">
                      <div className="text-xs font-bold text-emerald-600">
                        Đã áp dụng {activePromotion.code}
                      </div>
                      <div className="flex justify-between gap-2">
                        <span className="text-slate-500">Giá gốc</span>
                        <strong>{money(activePromotion.original_amount)}</strong>
                      </div>
                      <div className="flex justify-between gap-2">
                        <span className="text-slate-500">Giảm giá</span>
                        <strong className="text-emerald-600">-{money(activePromotion.discount_amount)}</strong>
                      </div>
                      <div className="flex justify-between gap-2 border-t border-slate-200 pt-2">
                        <span className="font-bold">Thực thanh toán</span>
                        <strong className="text-blue-700">{money(payableTotal)}</strong>
                      </div>
                    </div>
                  )}
                </div>

                {checkoutInsufficient && (
                  <div className="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                    Số dư chưa đủ để thanh toán. Bạn có thể áp dụng mã hoặc quay lại để nạp thêm.
                  </div>
                )}

                <div className="mt-3 rounded-2xl border border-blue-100 bg-blue-50/60 p-4">
                  <div className="flex justify-between gap-3 text-sm">
                    <span className="text-slate-600">Số dư hiện tại</span>
                    <strong>
                      {balance === null ? 'Chưa xác định' : money(balance)}
                    </strong>
                  </div>
                  <div className="mt-2 flex justify-between gap-3 text-sm">
                    <span className="text-slate-600">Dự kiến sau thanh toán</span>
                    <strong className="text-blue-600">
                      {balance === null ? 'Chưa xác định' : money(balance - payableTotal)}
                    </strong>
                  </div>
                </div>

                <FeatureUnavailable feature="social" className="mt-4" />
                <div className="mt-6 grid grid-cols-2 gap-3">
                  <button
                    type="button"
                    disabled={
                      submitting
                    }
                    onClick={() =>
                      setConfirmOpen(
                        false,
                      )
                    }
                    className="rounded-2xl border border-slate-200 px-4 py-3.5 font-black"
                  >
                    Quay lại
                  </button>

                  <button
                    type="button"
                    disabled={socialAvailability.blocked || submitting || promotionLoading || checkoutInsufficient || Boolean(promotionCode.trim() && !activePromotion)}
                    onClick={
                      confirmOrder
                    }
                    className="rounded-2xl bg-blue-600 px-4 py-3.5 font-black text-white disabled:opacity-50"
                  >
                    {submitting
                      ? 'Đang đặt...'
                      : 'Xác nhận đặt'}
                  </button>
                </div>
              </motion.div>
            </motion.div>
          )}
      </AnimatePresence>

      {submitting && !orderResult && (
        <div
          className="fixed inset-0 z-[300] flex items-center justify-center bg-[#0b1736a8] p-5"
          role="dialog"
          aria-modal="true"
          aria-label="Đang xử lý đơn hàng"
        >
          <div className="w-full max-w-[400px] rounded-[22px] bg-white px-7 py-9 text-center shadow-2xl">
            <div className="mb-5 flex items-center justify-center gap-2.5 text-[23px] font-extrabold">
              <span className="grid h-11 w-11 place-items-center rounded-[13px] bg-gradient-to-br from-[#175cff] to-cyan-500 text-2xl text-white">
                N
              </span>
              <span>NoScam<span className="text-[#175cff]">.vn</span></span>
            </div>
            <div className="mx-auto h-[42px] w-[42px] motion-safe:animate-spin rounded-full border-4 border-[#dce8ff] border-t-[#175cff]" />
            <div role="status" aria-live="polite" aria-atomic="true" className="mt-5 text-[19px] font-extrabold">
              Đang xử lý đơn hàng
            </div>
            <p className="mt-2 text-sm leading-relaxed text-slate-500">
              Hệ thống đang gửi và kiểm tra đơn hàng.
              Vui lòng không gửi yêu cầu nhiều lần.
            </p>
            <div className="mt-6 h-1.5 overflow-hidden rounded-full bg-[#e9eef7]">
              <div className="h-full w-1/3 motion-safe:animate-pulse rounded-full bg-gradient-to-r from-[#175cff] to-cyan-500" />
            </div>
          </div>
        </div>
      )}

      {orderResult && (
        <div
          className="fixed inset-0 z-[300] flex items-center justify-center bg-slate-950/60 p-5"
          role="dialog"
          aria-modal="true"
          aria-label="Kết quả đặt hàng"
        >
          <div className="max-h-[90dvh] w-full max-w-md overflow-y-auto overscroll-contain rounded-[24px] bg-white p-5 text-center shadow-2xl sm:p-7">
            <div className={`mx-auto grid h-14 w-14 place-items-center rounded-full text-2xl font-black ${
              orderResult.type === 'success'
                ? 'bg-emerald-100 text-emerald-700'
                : 'bg-rose-100 text-rose-700'
            }`}>
              {orderResult.type === 'success' ? '✓' : '!'}
            </div>
            <h2 role="status" aria-live="polite" aria-atomic="true" className="mt-4 text-xl font-black">
              {orderResult.type === 'success'
                ? 'Đặt hàng thành công'
                : 'Chưa xác nhận được đơn hàng'}
            </h2>
            <p className="mt-2 text-sm leading-relaxed text-slate-600">
              {orderResult.type === 'success'
                ? submitting
                  ? 'Đơn hàng đã được ghi nhận. Hệ thống đang cập nhật số dư ví.'
                  : orderResult.balance === null
                    ? 'Đơn hàng đã được ghi nhận. Vui lòng kiểm tra lại số dư ví trước khi đặt đơn tiếp theo.'
                    : 'Đơn hàng đã được ghi nhận. Bạn có thể tiếp tục đặt hàng tại đây.'
                : orderResult.message}
            </p>
            {orderResult.type === 'success' && (
              <div role="status" aria-live="polite" aria-atomic="true" className="mt-4 rounded-xl bg-blue-50 p-4 text-sm">
                Số dư ví sau mua:
                <strong className="ml-2 text-blue-600">
                  {submitting || walletRecovering
                    ? 'Đang cập nhật...'
                    : orderResult.balance === null
                      ? 'Chưa cập nhật được'
                      : money(orderResult.balance)}
                </strong>
              </div>
            )}
            {orderResult.type === 'success' &&
              orderResult.balance === null &&
              !submitting && (
                <div className="mt-3 space-y-2">
                  <button
                    type="button"
                    disabled={walletRecovering}
                    onClick={recoverOrderWallet}
                    className="min-h-11 w-full rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-bold text-blue-700 disabled:cursor-wait disabled:opacity-60"
                  >
                    {walletRecovering
                      ? 'Đang cập nhật số dư...'
                      : 'Cập nhật lại số dư'}
                  </button>
                  {walletRecoveryError && (
                    <p role="alert" className="text-sm text-red-600">
                      {walletRecoveryError}
                    </p>
                  )}
                </div>
              )}
            <button
              type="button"
              disabled={submitting || walletRecovering}
              onClick={() => {
                if (!submitting && !walletRecovering) {
                  setWalletRecoveryError('')
                  setOrderResult(null)
                }
              }}
              className="mt-6 min-h-11 w-full rounded-xl bg-blue-600 px-5 py-3 font-bold text-white disabled:cursor-wait disabled:opacity-60"
            >
              {submitting
                ? 'Đang cập nhật số dư'
                : orderResult.type === 'success' && orderResult.balance !== null
                  ? 'Tiếp tục đặt hàng'
                  : 'Đóng'}
            </button>
          </div>
        </div>
      )}

      {depositQrOpen && topupAvailability.blocked && (
        <div className="fixed inset-x-3 bottom-4 z-50 mx-auto max-w-md">
          <FeatureUnavailable feature="topup_requests" />
          <button type="button" onClick={() => setDepositQrOpen(false)}
            className="mt-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold">
            Đóng
          </button>
        </div>
      )}
      {depositQrOpen && !topupAvailability.blocked && (
        <div
          className="fixed inset-0 z-[350] flex items-center justify-center bg-slate-950/65 p-3 sm:p-5"
          role="dialog"
          aria-modal="true"
          aria-label="Nạp tiền VietinBank"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) setDepositQrOpen(false)
          }}
        >
          <div className="max-h-[90dvh] w-full max-w-md overscroll-contain overflow-y-auto rounded-3xl bg-white p-4 shadow-2xl sm:p-7">
            <div className="flex items-center justify-between gap-3">
              <h2 className="text-xl font-black text-slate-950">
                Nạp tiền VietinBank
              </h2>
              <button
                type="button"
                onClick={() => setDepositQrOpen(false)}
                className="rounded-xl bg-slate-100 px-3 py-2 font-bold text-slate-600"
                aria-label="Đóng"
              >
                ✕
              </button>
            </div>
            {depositQrUrl ? (
              <>
                <img
                  src={depositQrUrl}
                  alt="QR VietinBank nạp tiền NoScam"
                  className="mx-auto mt-4 w-full max-w-[300px] rounded-2xl border border-slate-100"
                />
                <div className="mt-3 text-center text-3xl font-black text-blue-600">
                  {money(depositAmount)}
                </div>
                <div className="mt-4 rounded-2xl bg-slate-50 p-4 text-sm">
                  <p><strong>Ngân hàng:</strong> VietinBank</p>
                  <p className="mt-2"><strong>Chủ tài khoản:</strong> NGUYEN LAM</p>
                  <p className="mt-2"><strong>Số tài khoản:</strong> 888838906789</p>
                  <p className="mt-2 break-all">
                    <strong>Nội dung:</strong> {depositContent}
                  </p>
                </div>
                <div className="mt-4 grid grid-cols-2 gap-3">
                  <button
                    type="button"
                    onClick={() => navigator.clipboard.writeText('888838906789')}
                    className="rounded-xl bg-slate-100 px-3 py-3 text-sm font-bold"
                  >
                    Sao chép STK
                  </button>
                  <button
                    type="button"
                    onClick={() => navigator.clipboard.writeText(depositContent)}
                    className="rounded-xl bg-blue-600 px-3 py-3 text-sm font-bold text-white"
                  >
                    Sao chép nội dung
                  </button>
                </div>
                {missingAmount < 10000 && (
                  <p className="mt-3 text-center text-xs text-amber-700">
                    Số tiền nạp tối thiểu là 10.000đ.
                  </p>
                )}
                <div className="mt-4 rounded-2xl border border-blue-200 bg-blue-50 p-4">
                  <div
                    role="status"
                    aria-live="polite"
                    className="flex items-center gap-2 text-xs font-bold text-blue-700"
                  >
                    <span className="h-4 w-4 shrink-0 animate-spin rounded-full border-2 border-blue-200 border-t-blue-600" />
                    {depositNotice || 'Đang chờ xác nhận chuyển khoản...'}
                  </div>

                  <div className="mt-3 text-sm font-black text-blue-950">
                    Lưu ý sau khi chuyển khoản
                  </div>

                  <ul className="mt-2 space-y-1.5 text-xs leading-5 text-blue-900">
                    <li>• Giữ nguyên nội dung chuyển khoản.</li>
                    <li>• Chuyển khoản xong, vui lòng đợi hệ thống xác nhận.</li>
                    <li>• Không cần tải lại trang hoặc chuyển khoản lần nữa.</li>
                    <li>• Cửa sổ sẽ tự động đóng khi số dư đã đủ.</li>
                    <li>• Bạn có thể tiếp tục đặt hàng ngay sau đó.</li>
                  </ul>
                </div>
              </>
            ) : (
              <p className="mt-6 text-sm text-red-600">
                Không thể tạo QR. Vui lòng kiểm tra tài khoản đăng nhập hoặc số tiền.
              </p>
            )}
          </div>
        </div>
      )}

      <SocialGuideModal
        open={guideOpen}
        onClose={() => setGuideOpen(false)}
        platform={platform}
        category={category}
        selectedId={selectedId}
        target={target}
        quantity={quantity}
        categoryOpen={categoryOpen}
        serviceOpen={serviceOpen}
        requiresComments={requiresComments}
        comments={comments}
      />
    </>
  )
}
