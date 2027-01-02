import { useSearchParams } from 'react-router-dom'
import DigitalResourceCatalog from '../../components/admin/DigitalResourceCatalog'
import SocialFilterSelect from '../../components/ui/SocialFilterSelect'
import SmartMappingButton from '../../components/admin/social/SmartMappingButton'


function getProviderDescriptionForSale(item) {
  const descriptionKeys = [
    'description',
    'service_description',
    'channel_description',
    'desc',
    'service_desc',
    'details',
    'detail',
    'note',
    'notes',
    'content',
    'info',
    'information',
    'instructions',
    'instruction',
  ]
  function parseJSON(value) {
    if (typeof value !== 'string') return value

    const text = value.trim()

    if (!text.startsWith('{') && !text.startsWith('[')) {
      return value
    }

    try {
      return JSON.parse(text)
    } catch {
      return value
    }
  }

  function findDescription(root) {
    const queue = [root]
    const visited = new Set()
    let inspected = 0

    while (queue.length && inspected < 100) {
      inspected += 1
      const current = parseJSON(queue.shift())

      if (!current || typeof current !== 'object') continue
      if (visited.has(current)) continue

      visited.add(current)

      for (const key of descriptionKeys) {
        const value = current[key]

        if (typeof value === 'string' && value.trim()) {
          return value.trim()
        }
      }

      for (const [key, value] of Object.entries(current)) {
        if (/key|token|secret|password|credential|authorization/i.test(key)) {
          continue
        }

        if (value && typeof value === 'object') {
          queue.push(value)
        } else if (
          typeof value === 'string' &&
          /^[\s]*[\[{]/.test(value)
        ) {
          queue.push(parseJSON(value))
        }
      }
    }

    return ''
  }

  const description = findDescription({
    provider_description: item?.provider_description,
    provider_data: item?.provider_data,
  })

  function formatDescription(value) {
    if (typeof value !== 'string') return ''

    const withBreaks = value
      .replace(/<br\s*\/?>/gi, '\n')
      .replace(/<\/(?:p|div|li)>/gi, '\n')
      .replace(/<li\b[^>]*>/gi, '- ')
      .replace(/<[^>]*>/g, '')

    const textarea = document.createElement('textarea')
    textarea.innerHTML = withBreaks

    return textarea.value
      .replace(/\n{3,}/g, '\n\n')
      .trim()
  }

  return formatDescription(description).slice(0, 5000)
}

function ProviderDescription({ item }) {
  const descriptionKeys = [
    'description',
    'service_description',
    'channel_description',
    'desc',
    'service_desc',
    'details',
    'detail',
    'note',
    'notes',
    'content',
    'info',
    'information',
    'instructions',
    'instruction',
  ]

  function parseJSON(value) {
    if (typeof value !== 'string') return value

    const text = value.trim()

    if (!text.startsWith('{') && !text.startsWith('[')) {
      return value
    }

    try {
      return JSON.parse(text)
    } catch {
      return value
    }
  }

  function findDescription(root) {
    const queue = [root]
    const visited = new Set()
    let inspected = 0

    while (queue.length && inspected < 100) {
      inspected += 1
      const current = parseJSON(queue.shift())

      if (!current || typeof current !== 'object') continue
      if (visited.has(current)) continue

      visited.add(current)

      for (const key of descriptionKeys) {
        const value = current[key]

        if (typeof value === 'string' && value.trim()) {
          return value.trim()
        }
      }

      for (const [key, value] of Object.entries(current)) {
        if (/key|token|secret|password|credential|authorization/i.test(key)) {
          continue
        }

        if (value && typeof value === 'object') {
          queue.push(value)
        } else if (
          typeof value === 'string' &&
          /^[\s]*[\[{]/.test(value)
        ) {
          queue.push(parseJSON(value))
        }
      }
    }

    return ''
  }

  const description = findDescription({
    provider_description: item.provider_description,
    provider_data: item.provider_data,
  })


  function formatDescription(value) {
    if (typeof value !== 'string') return ''

    const withBreaks = value
      .replace(/<br\s*\/?>/gi, '\n')
      .replace(/<\/(?:p|div|li)>/gi, '\n')
      .replace(/<li\b[^>]*>/gi, '- ')
      .replace(/<[^>]*>/g, '')

    const textarea = document.createElement('textarea')
    textarea.innerHTML = withBreaks

    return textarea.value
      .replace(/\n{3,}/g, '\n\n')
      .trim()
  }

  const readableDescription = formatDescription(description)

  if (!description) {
    return (
      <div className="text-xs leading-5 text-slate-400">
        Chưa có mô tả
      </div>
    )
  }

  return (
    
    <div className="w-full whitespace-pre-wrap break-words text-xs leading-5 text-slate-700">
      {readableDescription}
    </div>

  )
}


import NoScamSelect from '../../components/ui/NoScamSelect'
import { useNoScamUI } from '../../components/ui/NoScamUI'
import {
  useCallback,
  useEffect,
  useState,
} from 'react'

import {
  motion,
  AnimatePresence,
} from 'framer-motion'

import AdminNav from '../../components/admin/AdminNav'
import SocialAdminNav from '../../components/admin/social/SocialAdminNav'
import adminService from '../../services/adminService'

function money(value) {
  return new Intl.NumberFormat(
    'vi-VN',
    {
      maximumFractionDigits: 4,
    },
  ).format(
    Number(value || 0),
  )
}


function vnd(value) {
  return `${new Intl.NumberFormat(
    'vi-VN',
    {
      maximumFractionDigits: 0,
    },
  ).format(Number(value || 0))}đ`
}

function profitAmount(
  sellPrice,
  costPrice,
) {
  return (
    Number(sellPrice || 0) -
    Number(costPrice || 0)
  )
}

function profitPercent(
  sellPrice,
  costPrice,
) {
  const cost =
    Number(costPrice || 0)

  if (cost <= 0) {
    return 0
  }

  return (
    profitAmount(
      sellPrice,
      cost,
    ) /
    cost *
    100
  )
}

function ProviderBadge({
  provider,
}) {
  const names = {
    vietnamfb: 'VietnamFB',
    nganhangsub: 'NganHangSub',
    hacklike17: 'HackLike17',
    bufflikenhanh_v2: 'BuffLikeNhanh V2',
  }

  return (
    <span className="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">
      {names[provider?.driver] ||
        provider?.name ||
        'Provider'}
    </span>
  )
}

function MapModal({ item, onClose, onDone }) {
  const sourceName = item.provider_service_name || ''
  const source = sourceName.toLowerCase()

  // Tự nhận diện từ tên dịch vụ gốc của API.
  const detectedPlatform =
    /\bthreads?\b/i.test(source) ? 'threads' :
    /\byou\s*tube\b/i.test(source) ? 'youtube' :
    /\btelegram\b/i.test(source) ? 'telegram' :
    /\btwitter\b|\bx\s*\(twitter\)/i.test(source) ? 'twitter' :
    /\bdiscord\b/i.test(source) ? 'discord' :
    /\bspotify\b/i.test(source) ? 'spotify' :
    /\bsoundcloud\b/i.test(source) ? 'soundcloud' :
    /\bpinterest\b/i.test(source) ? 'pinterest' :
    /\blinkedin\b/i.test(source) ? 'linkedin' :
    /\btwitch\b/i.test(source) ? 'twitch' :
    /\breddit\b/i.test(source) ? 'reddit' :
    /\bsnapchat\b/i.test(source) ? 'snapchat' :
    /\bwhatsapp\b/i.test(source) ? 'whatsapp' :
    /\bzalo\b/i.test(source) ? 'zalo' :
    /instagram|\big\b/i.test(source) ? 'instagram' :
    /tiktok|tik tok/i.test(source) ? 'tiktok' :
    /facebook|\bfb\b/i.test(source) ? 'facebook' :
    'other'

  const detectedCategory =
    /\bfollow(?:ers?|ing)?\b/i.test(source) ? 'follow' :
    /\bcomments?\b/i.test(source) ? 'comment' :
    /\breposts?\b/i.test(source) ? 'repost' :
    /\bshares?\b/i.test(source) ? 'share' :
    /\bviews?\b|\bwatch\b/i.test(source) ? 'view' :
    /\breactions?\b|\breact\b/i.test(source) ? 'reaction' :
    /\blikes?\b/i.test(source) ? 'like' :
    /\bmembers?\b/i.test(source) ? 'member' :
    /\bsaves?\b|\bfavou?rites?\b/i.test(source) ? 'save' :
    'other'

  const [platform, setPlatform] = useState(detectedPlatform)
  const [category, setCategory] = useState(detectedCategory)
  const [name, setName] = useState(sourceName)
  const [description, setDescription] = useState(() => getProviderDescriptionForSale(item))
  const [price, setPrice] = useState('')
  const [priceFocused, setPriceFocused] = useState(false)

  const [noscamManualLimitMin, setNoscamManualLimitMin] = useState(
    String(item.min_quantity ?? '')
  )
  const [noscamManualLimitMax, setNoscamManualLimitMax] = useState(
    String(item.max_quantity ?? '')
  )
  const [busy, setBusy] = useState(false)
  const [saved, setSaved] = useState(null)
  const [confirming, setConfirming] = useState(false)
  const isVietnamFbV2 =
    String(item.provider?.driver || '').toLowerCase() === 'vietnamfb_v2'
  const [error, setError] = useState('')

  // Gia von da quy doi sang VND / 1000 luot.
  const cost1000 = Number(
    item.cost_price_vnd ?? item.cost_price_per_1000 ?? 0
  )
  const cost1 = cost1000 / 1000

  // Hiển thị giá vốn mỗi lượt từ chuỗi giá vốn / 1000.
  // Dịch dấu thập phân, không làm tròn.
  const formatCostPerTurn = () =>
    new Intl.NumberFormat('vi-VN', {
      maximumFractionDigits: 6,
    }).format(cost1) + 'đ'


  const sell1 = Number(price)
  const profit1 = sell1 - cost1

  const format = (value) =>
    new Intl.NumberFormat('vi-VN', {
      maximumFractionDigits: 0,
    }).format(Number(value || 0))

  const formatPercent = (value) =>
    new Intl.NumberFormat('vi-VN', {
      maximumFractionDigits: 2,
    }).format(Number(value || 0))

  function submit() {
    setError('')

    if (item.social_service_id || item.service?.id) {
      setError('Dịch vụ API này đã được đưa lên bán.')
      return
    }

    if (!name.trim()) {
      setError('Vui lòng nhập tên dịch vụ.')
      return
    }

    if (platform === 'other' || category === 'other') {
      setError('Vui lòng xác nhận nền tảng và loại dịch vụ.')
      return
    }

    if (
      price.trim() === '' ||
      !Number.isFinite(sell1) ||
      sell1 <= cost1
    ) {
      setError(
        `Giá bán phải cao hơn giá vốn ${formatCostPerTurn()}/lượt.`
      )
      return
    }

    const min = Number(noscamManualLimitMin)
    const max = Number(noscamManualLimitMax)

    if (
      noscamManualLimitMin.trim() === '' ||
      noscamManualLimitMax.trim() === '' ||
      !Number.isSafeInteger(min) ||
      !Number.isSafeInteger(max) ||
      min < 1 ||
      max < min
    ) {
      setError('Vui lòng nhập Min và Max hợp lệ (Min ≥ 1, Max ≥ Min).')
      return
    }

    setConfirming(true)
  }

  const [mappingRecommended, setMappingRecommended] = useState(false)

  // NOSCAM_ADMIN_RECOMMENDATION_V1
  async function confirmSubmit() {
    if (busy) return

    const min = Number(noscamManualLimitMin)
    const max = Number(noscamManualLimitMax)

    if (
      !Number.isSafeInteger(min) ||
      !Number.isSafeInteger(max) ||
      min < 1 ||
      max < min
    ) {
      setConfirming(false)
      setError('Min / Max không hợp lệ. Vui lòng kiểm tra lại.')
      return
    }

    setConfirming(false)
    setBusy(true)

    try {
      await adminService.mapSocialProviderService(item.id, {
        platform,
        category,
        name: name.trim(),
        description: description.trim() || null,
        sell_price_per_1000: Number((sell1 * 1000).toFixed(4)),
        min_quantity: min,
        max_quantity: max,
        priority: Number(item.priority ?? 100),
        is_active: true,
        is_recommended: mappingRecommended,
      })

      setSaved({
        name: name.trim(),
        provider: item.provider?.name || item.provider?.code || item.provider_code || 'Nhà cung cấp',
        platform,
        category,
        cost1,
        cost1000,
        sell1,
        min,
        max,
        profit1,
      })
      try {
        await onDone()
      } catch (refreshError) {
        console.error('Đã lưu dịch vụ nhưng không tải lại được danh sách:', refreshError)
      }
    } catch (err) {
      setError(
        err?.data?.message ||
        err?.message ||
        'Không thể đưa dịch vụ lên bán.'
      )
    } finally {
      setBusy(false)
    }
  }

  const fieldClass =
    'w-full rounded-xl border border-slate-200 bg-white px-4 py-3 outline-none focus:border-blue-400'

  if (confirming) {
    const row = (label, value) => (
      <div className="flex justify-between gap-4 border-b border-slate-100 py-2 text-sm">
        <span className="text-slate-500">{label}</span>
        <strong className="text-right text-slate-900">{value}</strong>
      </div>
    )

    return (
      <motion.div
        className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/40 p-4 backdrop-blur-sm"
        initial={{ opacity: 0 }}
        animate={{ opacity: 1 }}
      >
        <motion.div
          className="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-3xl bg-white p-6 shadow-2xl"
          initial={{ opacity: 0, y: 15 }}
          animate={{ opacity: 1, y: 0 }}
        >
          <h2 className="text-xl font-black">
            Xác nhận đưa lên bán
          </h2>
          <p className="mt-2 text-sm text-slate-500">
            Kiểm tra thông tin trước khi đăng bán dịch vụ.
          </p>

          <div className="mt-4 space-y-3">
            <div className="rounded-2xl border border-slate-200 bg-slate-50 p-4">
              <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                Thông tin dịch vụ
              </p>
              <p className="mt-2 text-base font-black leading-6 text-slate-900">
                {name.trim()}
              </p>
              <p className="mt-2 text-xs font-medium text-slate-500">
                {item.provider?.name || item.provider_code || 'Nhà cung cấp'}
                {' · '}{platform}{' · '}{category}
              </p>
              <p className="mt-2 text-xs text-slate-500">
                Giới hạn: {format(Number(noscamManualLimitMin))}
                {' – '}
                {format(Number(noscamManualLimitMax))} lượt
              </p>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div className="rounded-2xl border border-blue-100 bg-blue-50 p-4">
                <p className="text-xs font-bold text-blue-600">
                  Giá vốn / lượt
                </p>
                <p className="mt-2 text-xl font-black text-blue-800">
                  {formatCostPerTurn()}
                </p>
              </div>
              <div className="rounded-2xl border border-violet-100 bg-violet-50 p-4">
                <p className="text-xs font-bold text-violet-600">
                  Giá bán / lượt
                </p>
                <p className="mt-2 text-xl font-black text-violet-800">
                  {vnd(sell1)}
                </p>
              </div>
            </div>

            <div className="rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
              <p className="text-xs font-bold text-emerald-700">
                Lợi nhuận dự kiến / 1.000 lượt
              </p>
              <div className="mt-2 flex flex-wrap items-center justify-between gap-2">
                <p className="text-2xl font-black text-emerald-700">
                  {vnd(profit1 * 1000)}
                </p>
                <span className="rounded-full bg-white px-3 py-1 text-sm font-black text-emerald-700">
                  {sell1 > 0
                    ? `${formatPercent((profit1 / sell1) * 100)}%`
                    : '0%'}
                </span>
              </div>
            </div>

            <div className="rounded-2xl border border-slate-200 bg-white p-4">
              <div className="space-y-3 text-sm">
                <div className="flex justify-between gap-3">
                  <span className="text-slate-500">Doanh thu / 1.000 lượt</span>
                  <strong className="text-slate-900">{vnd(sell1 * 1000)}</strong>
                </div>
                <div className="flex justify-between gap-3">
                  <span className="text-slate-500">Giá vốn / 1.000 lượt</span>
                  <strong className="text-slate-900">{vnd(cost1000)}</strong>
                </div>
              </div>
            </div>
          </div>



          <div className="mt-6 grid grid-cols-2 gap-3">
            <button
              type="button"
              onClick={() => setConfirming(false)}
              className="rounded-xl border border-slate-200 px-4 py-3 font-bold"
            >
              Hủy
            </button>
            <button
              type="button"
              disabled={busy}
              onClick={confirmSubmit}
              className="rounded-xl bg-blue-600 px-4 py-3 font-bold text-white disabled:opacity-50"
            >
              Xác nhận đưa lên bán
            </button>
          </div>
        </motion.div>
      </motion.div>
    )
  }

  if (saved) {
    const platformLabel = {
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
    }[saved.platform] || saved.platform

    const categoryLabel = {
      like: 'Like',
      follow: 'Follow',
      comment: 'Comment',
      share: 'Share',
      repost: 'Repost',
      view: 'View',
      reaction: 'Reaction',
      member: 'Member',
      save: 'Save',
    }[saved.category] || saved.category

    const detail = (label, value) => (
      <div className="flex justify-between gap-4 border-b border-slate-100 py-2 text-sm">
        <span className="text-slate-500">{label}</span>
        <strong className="text-right text-slate-900">{value}</strong>
      </div>
    )

    return (
      <motion.div
        className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/40 p-4 backdrop-blur-sm"
        initial={{ opacity: 0 }}
        animate={{ opacity: 1 }}
      >
        <motion.div
          className="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-3xl bg-white p-6 shadow-2xl"
          initial={{ opacity: 0, y: 15 }}
          animate={{ opacity: 1, y: 0 }}
        >
          <div className="mb-4 text-center">
            <div className="text-4xl text-emerald-600">✓</div>
            <h2 className="mt-2 text-xl font-black text-emerald-700">
              Đã lưu mapping dịch vụ thành công!
            </h2>
            <p className="mt-1 text-sm text-slate-500">
              Dịch vụ đã được lưu vào NoScam.vn
            </p>
          </div>

          <div className="space-y-3">
            <div className="rounded-2xl border border-slate-200 bg-slate-50 p-4">
              <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                Dịch vụ đã đăng bán
              </p>
              <p className="mt-2 text-base font-black leading-6 text-slate-900">
                {saved.name}
              </p>
              <p className="mt-2 text-xs font-medium text-slate-500">
                {saved.provider} · {platformLabel} · {categoryLabel}
              </p>
              <div className="mt-3 flex flex-wrap items-center gap-2">
                <span className="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-700">
                  Đang bán
                </span>
                <span className="rounded-full bg-white px-3 py-1 text-xs font-semibold text-slate-600">
                  Min / Max: {format(saved.min)} – {format(saved.max)}
                </span>
              </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div className="rounded-2xl border border-blue-100 bg-blue-50 p-4">
                <p className="text-xs font-bold text-blue-600">
                  Giá vốn / lượt
                </p>
                <p className="mt-2 text-xl font-black text-blue-800">
                  {formatCostPerTurn()}
                </p>
              </div>
              <div className="rounded-2xl border border-violet-100 bg-violet-50 p-4">
                <p className="text-xs font-bold text-violet-600">
                  Giá bán / lượt
                </p>
                <p className="mt-2 text-xl font-black text-violet-800">
                  {vnd(saved.sell1)}
                </p>
              </div>
            </div>

            <div className="rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
              <p className="text-xs font-bold text-emerald-700">
                Lợi nhuận dự kiến / 1.000 lượt
              </p>
              <div className="mt-2 flex flex-wrap items-center justify-between gap-2">
                <p className="text-2xl font-black text-emerald-700">
                  {vnd(saved.profit1 * 1000)}
                </p>
                <span className="rounded-full bg-white px-3 py-1 text-sm font-black text-emerald-700">
                  {saved.sell1 > 0
                    ? `${formatPercent((saved.profit1 / saved.sell1) * 100)}%`
                    : '0%'}
                </span>
              </div>
            </div>

            <div className="rounded-2xl border border-slate-200 bg-white p-4">
              <div className="space-y-3 text-sm">
                <div className="flex justify-between gap-3">
                  <span className="text-slate-500">
                    Doanh thu / 1.000 lượt
                  </span>
                  <strong className="text-slate-900">
                    {vnd(saved.sell1 * 1000)}
                  </strong>
                </div>
                <div className="flex justify-between gap-3">
                  <span className="text-slate-500">
                    Giá vốn / 1.000 lượt
                  </span>
                  <strong className="text-slate-900">
                    {vnd(saved.cost1000)}
                  </strong>
                </div>
              </div>
            </div>
          </div>

          <button
            type="button"
            onClick={onClose}
            className="mt-5 w-full rounded-xl bg-blue-600 px-5 py-3.5 font-bold text-white"
          >
            Hoàn tất
          </button>
        </motion.div>
      </motion.div>
    )
  }

  return (
    <motion.div
      className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/40 p-4 backdrop-blur-sm"
      initial={{ opacity: 0 }}
      animate={{ opacity: 1 }}
      exit={{ opacity: 0 }}
    >
      <motion.div
        className="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-3xl bg-white p-6 shadow-2xl"
        initial={{ opacity: 0, y: 15 }}
        animate={{ opacity: 1, y: 0 }}
        exit={{ opacity: 0, y: 15 }}
      >
        <div className="flex items-start justify-between gap-4">
          <div>
            <h2 className="text-xl font-black text-slate-950">
              Đưa lên bán
            </h2>
            <div className="mt-2">
              <ProviderBadge provider={item.provider} />
            </div>
          </div>

          <button
            type="button"
            onClick={onClose}
            disabled={busy}
            className="rounded-xl bg-slate-100 px-4 py-2 font-bold"
          >
            ×
          </button>
        </div>

        <div className="mt-5 rounded-xl bg-slate-50 p-4">
          <div className="text-xs font-bold text-slate-500">
            Tên dịch vụ gốc từ API
          </div>
          <div className="mt-1 break-words font-semibold">
            {sourceName}
          </div>
          <div className="mt-1 text-xs text-slate-500">
            ID: {item.provider_service_id}
          </div>
        </div>


        <label className="mt-4 flex cursor-pointer items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3">
          <input
            type="checkbox"
            checked={mappingRecommended}
            onChange={(e) => setMappingRecommended(e.target.checked)}
            disabled={busy}
            className="mt-1 h-4 w-4 accent-red-600"
          />
          <span>
            <span className="inline-block rounded bg-red-600 px-2 py-1 text-xs font-bold text-white">
              KHUYÊN DÙNG
            </span>
            <span className="mt-1 block text-xs text-slate-600">
              Hiển thị nhãn khuyên dùng cho khách hàng.
            </span>
          </span>
        </label>

        <div className="mt-5 grid gap-4 sm:grid-cols-2">
          <label className="grid gap-2">
            <span className="text-sm font-bold">Nền tảng</span>
            <SocialFilterSelect
              value={platform}
              onChange={(e) => setPlatform(e.target.value)}
              className={fieldClass}
            >
              <option value="other">Chưa xác định / Website / Khác</option>
              <option value="facebook">Facebook</option>
              <option value="instagram">Instagram</option>
              <option value="tiktok">TikTok</option>
              <option value="threads">Threads</option>
              <option value="youtube">YouTube</option>
              <option value="telegram">Telegram</option>
              <option value="twitter">X (Twitter)</option>
              <option value="discord">Discord</option>
              <option value="spotify">Spotify</option>
              <option value="soundcloud">SoundCloud</option>
              <option value="pinterest">Pinterest</option>
              <option value="linkedin">LinkedIn</option>
              <option value="twitch">Twitch</option>
              <option value="reddit">Reddit</option>
              <option value="snapchat">Snapchat</option>
              <option value="whatsapp">WhatsApp</option>
              <option value="zalo">Zalo</option>
            </SocialFilterSelect>
          </label>

          <label className="grid gap-2">
            <span className="text-sm font-bold">Loại dịch vụ</span>
            <SocialFilterSelect
              value={category}
              onChange={(e) => setCategory(e.target.value)}
              className={fieldClass}
            >
              <option value="other">Chưa xác định</option>
              <option value="follow">Follow</option>
              <option value="like">Like</option>
              <option value="comment">Comment</option>
              <option value="view">View</option>
              <option value="share">Share</option>
              <option value="repost">Repost</option>
              <option value="reaction">Reaction</option>
              <option value="member">Member</option>
              <option value="save">Save</option>
            </SocialFilterSelect>
          </label>
        </div>

        <p className="mt-2 text-xs text-slate-500">
          Tự nhận diện từ tên API. Có thể chỉnh lại nếu cần.
        </p>

        <label className="mt-5 grid gap-2">
          <span className="text-sm font-bold">
            Tên khách hàng nhìn thấy
          </span>
          <input
            value={name}
            onChange={(e) => setName(e.target.value)}
            maxLength={255}
            className={fieldClass}
          />
        </label>

        <div className="mt-5 grid gap-3 sm:grid-cols-2">
          <div className="rounded-xl bg-blue-50 p-4">
            <div className="text-xs font-bold text-blue-600">
              Giá vốn / 1 lượt
            </div>
            <div className="mt-1 text-xl font-black text-blue-800">
              {formatCostPerTurn()}
            </div>
            <div className="mt-1 text-xs font-semibold text-blue-600">
              {vnd(cost1000)} / 1.000 lượt
            </div>
          </div>

          <div className="rounded-xl bg-slate-50 p-4">
            <div className="text-xs font-bold text-slate-500">
              Min / Max từ API
            </div>
            <div className="mt-1 font-bold">
              {format(item.min_quantity ?? 1)}
              {' – '}
              {format(item.max_quantity ?? 1000000)}
            </div>
          </div>
        </div>

        <div className="mt-5 grid gap-3 sm:grid-cols-2">
          <label className="grid gap-2">
            <span className="text-sm font-bold">
              Min bán cho khách
            </span>
            <input
              type="number"
              min="1"
              value={noscamManualLimitMin}
              onChange={(e) => setNoscamManualLimitMin(e.target.value)}
              placeholder="Nhập Min"
              className={fieldClass}
            />
          </label>

          <label className="grid gap-2">
            <span className="text-sm font-bold">
              Max bán cho khách
            </span>
            <input
              type="number"
              min="1"
              value={noscamManualLimitMax}
              onChange={(e) => setNoscamManualLimitMax(e.target.value)}
              placeholder="Nhập Max"
              className={fieldClass}
            />
          </label>
        </div>

        <p className="mt-2 text-xs text-amber-700">
          Nếu API không cung cấp Min/Max, hãy xác minh với
          nhà cung cấp trước khi nhập giới hạn bán.
        </p>

        <label className="mt-5 grid gap-2">
          <span className="text-sm font-bold">
            Giá bán / 1 lượt (VND)
          </span>
          <input
            type="text"
            inputMode="numeric"
            value={
              priceFocused || price === ''
                ? price
                : `${new Intl.NumberFormat('vi-VN', {
                    maximumFractionDigits: 0,
                  }).format(Number(price))}đ`
            }
            onFocus={() => setPriceFocused(true)}
            onBlur={() => setPriceFocused(false)}
            onChange={(e) => {
              const raw = e.target.value.replace(/[^0-9]/g, '')
              setPrice(raw)
            }}
            placeholder="Ví dụ: 300đ"
            className={fieldClass}
          />
        </label>

        {price !== '' && Number.isFinite(sell1) && (
          <div className={`mt-3 rounded-xl p-3 text-sm font-bold ${
            profit1 > 0
              ? 'bg-emerald-50 text-emerald-700'
              : 'bg-red-50 text-red-700'
          }`}>
            Lãi dự kiến: {format(profit1)}đ/lượt
            {' · '}
            {sell1 > 0
              ? `Biên lợi nhuận: ${formatPercent((profit1 / sell1) * 100)}%`
              : 'Chưa có tỷ lệ'}
          </div>
        )}
        {price !== '' && Number.isFinite(sell1) && (
          <div className="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
            <div className="mb-3 font-black text-slate-800">
              Dự kiến cho 1.000 lượt
            </div>
            <div className="space-y-2">
              <div className="flex justify-between gap-3">
                <span>Doanh thu (1.000 lượt)</span>
                <strong>{vnd(sell1 * 1000)}</strong>
              </div>
              <div className="flex justify-between gap-3">
                <span>Giá vốn (1.000 lượt)</span>
                <strong>{vnd(cost1000)}</strong>
              </div>
              <div className="flex justify-between gap-3 text-emerald-700">
                <span className="font-bold">Lãi dự kiến</span>
                <strong>{vnd(profit1 * 1000)}</strong>
              </div>
              <div className="flex justify-between gap-3">
                <span>Biên lợi nhuận</span>
                <strong>
                  {sell1 > 0
                    ? `${formatPercent((profit1 / sell1) * 100)}%`
                    : 'Chưa có tỷ lệ'}
                </strong>
              </div>
            </div>
          </div>
        )}


        <label className="mt-5 grid gap-2">
          <span className="text-sm font-bold">
            Ghi chú hiển thị cho khách
          </span>
          <textarea
            rows={4}
            value={description}
            onChange={(e) => setDescription(e.target.value)}
            maxLength={5000}
            placeholder="Tỷ lệ tụt, tốc độ, bảo hành, lưu ý..."
            className={fieldClass}
          />
        </label>

        {error && (
          <div className="mt-4 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-600">
            {error}
          </div>
        )}

        <button
          type="button"
          disabled={busy}
          onClick={submit}
          className="mt-6 w-full rounded-xl bg-blue-600 px-5 py-3.5 font-black text-white disabled:opacity-50"
        >
          {busy ? 'Đang lưu...' : 'Đưa lên bán'}
        </button>
      </motion.div>
    </motion.div>
  )
}


function PriceModal({ item, onClose, onDone }) {
  const service = item.service || {}
  // Gia von da quy doi sang VND / 1000 luot.
  const cost1000 = Number(
    item.cost_price_vnd ?? item.cost_price_per_1000 ?? 0
  )
  const cost1 = cost1000 / 1000

  const [name, setName] = useState(service.name || '')
  const [platform, setPlatform] = useState(service.platform || 'other')
  const [category, setCategory] = useState(service.category || 'other')
  const [description, setDescription] = useState(service.description || '')
  const [price, setPrice] = useState(
    service.sell_price_per_1000 == null
      ? ''
      : String(Number(service.sell_price_per_1000) / 1000)
  )
  const [min, setMin] = useState(
    String(service.min_quantity ?? item.min_quantity ?? 1)
  )
  const [max, setMax] = useState(
    String(service.max_quantity ?? item.max_quantity ?? 1000000)
  )
  const [active, setActive] = useState(Boolean(service.is_active))
  const [recommended, setRecommended] = useState(
    Boolean(service.is_recommended)
  )
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  const field =
    'w-full rounded-xl border border-slate-200 px-4 py-3 ' +
    'outline-none focus:border-blue-500 bg-white'

  const price1 = Number(price)
  const providerMin = Number(item.min_quantity ?? 1)
  const providerMax = Number(item.max_quantity ?? 1000000)

  async function save() {
    setError('')

    if (!service.id || !service.code) {
      setError('Thiếu ID hoặc mã dịch vụ. Không thể lưu.')
      return
    }

    if (!name.trim() || !category.trim()) {
      setError('Vui lòng nhập tên và loại dịch vụ.')
      return
    }

    const originalPrice1000 = Number(service.sell_price_per_1000)
    const newPrice1000 = Number((price1 * 1000).toFixed(4))
    const priceChanged =
      service.sell_price_per_1000 == null ||
      Math.abs(newPrice1000 - originalPrice1000) > 0.0001

    if (
      price.trim() === '' ||
      !Number.isFinite(price1) ||
      (priceChanged && price1 <= cost1)
    ) {
      setError(
        'Giá bán / 1 phải lớn hơn giá vốn ' +
        cost1.toLocaleString('vi-VN', {
          maximumFractionDigits: 6
        }) + 'đ.'
      )
      return
    }

    const minNumber = Number(min)
    const maxNumber = Number(max)

    if (
      !Number.isInteger(minNumber) ||
      !Number.isInteger(maxNumber) ||
      minNumber < providerMin ||
      maxNumber > providerMax ||
      maxNumber < minNumber
    ) {
      setError(
        'Min/Max phải nằm trong giới hạn Provider: ' +
        providerMin.toLocaleString('vi-VN') +
        ' – ' +
        providerMax.toLocaleString('vi-VN')
      )
      return
    }

    setBusy(true)
    try {
      await adminService.updateSocialService(service.id, {
        code: service.code,
        platform,
        category: category.trim(),
        name: name.trim(),
        description: description.trim() || null,
        min_quantity: minNumber,
        max_quantity: maxNumber,
        ...(priceChanged
          ? { sell_price_per_1000: newPrice1000 }
          : {}),
        is_active: active,
        is_recommended: recommended,
        sort_order: Number(service.sort_order ?? 0)
      })
      await onDone()
      onClose()
    } catch (err) {
      setError(
        err?.data?.message ||
        err?.message ||
        'Không thể cập nhật dịch vụ.'
      )
    } finally {
      setBusy(false)
    }
  }

  return (
    <motion.div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4"
      initial={{ opacity: 0 }}
      animate={{ opacity: 1 }}
      exit={{ opacity: 0 }}
    >
      <motion.div
        className="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-3xl bg-white p-6 shadow-2xl"
        initial={{ opacity: 0, y: 20 }}
        animate={{ opacity: 1, y: 0 }}
        exit={{ opacity: 0, y: 20 }}
      >
        <div className="mb-5 flex items-start justify-between gap-4">
          <div>
            <h2 className="text-xl font-black text-slate-950">
              Chỉnh sửa dịch vụ
            </h2>
            <p className="mt-1 text-xs text-slate-500">
              Dịch vụ nguồn: {item.provider_service_name}
            </p>
            <p className="text-xs text-slate-400">
              ID nguồn: {item.provider_service_id}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            disabled={busy}
            className="rounded-xl border px-3 py-2"
          >
            Đóng
          </button>
        </div>


        <label className="mt-4 flex cursor-pointer items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3">
          <input
            type="checkbox"
            checked={recommended}
            onChange={(e) => setRecommended(e.target.checked)}
            disabled={busy}
            className="mt-1 h-4 w-4 accent-red-600"
          />
          <span>
            <span className="inline-block rounded bg-red-600 px-2 py-1 text-xs font-bold text-white">
              KHUYÊN DÙNG
            </span>
            <span className="mt-1 block text-xs text-slate-600">
              Hiển thị nhãn khuyên dùng cho khách hàng.
            </span>
          </span>
        </label>

        <div className="grid gap-4 sm:grid-cols-2">
          <label className="sm:col-span-2 space-y-1">
            <span className="text-sm font-bold">Tên hiển thị cho khách</span>
            <input
              className={field}
              value={name}
              maxLength={255}
              onChange={(e) => setName(e.target.value)}
            />
          </label>

          <label className="space-y-1">
            <span className="text-sm font-bold">Nền tảng</span>
            <SocialFilterSelect
              className={field}
              value={platform}
              onChange={(e) => setPlatform(e.target.value)}
            >
              <option value="other">Chưa xác định / Website / Khác</option>
              <option value="facebook">Facebook</option>
              <option value="instagram">Instagram</option>
              <option value="tiktok">TikTok</option>
              <option value="threads">Threads</option>
              <option value="youtube">YouTube</option>
              <option value="telegram">Telegram</option>
              <option value="twitter">X (Twitter)</option>
              <option value="discord">Discord</option>
              <option value="spotify">Spotify</option>
              <option value="soundcloud">SoundCloud</option>
              <option value="pinterest">Pinterest</option>
              <option value="linkedin">LinkedIn</option>
              <option value="twitch">Twitch</option>
              <option value="reddit">Reddit</option>
              <option value="snapchat">Snapchat</option>
              <option value="whatsapp">WhatsApp</option>
              <option value="zalo">Zalo</option>
            </SocialFilterSelect>
          </label>

          <label className="space-y-1">
            <span className="text-sm font-bold">Loại dịch vụ</span>
            <SocialFilterSelect
              className={field}
              value={category}
              onChange={(e) => setCategory(e.target.value)}
            >
              {![
                'follow', 'like', 'view', 'comment', 'share',
                'reaction', 'member', 'save', 'repost', 'other'
              ].includes(category) && (
                <option value={category}>{category}</option>
              )}
              <option value="follow">Follow</option>
              <option value="like">Like</option>
              <option value="view">View</option>
              <option value="comment">Comment</option>
              <option value="share">Share</option>
              <option value="repost">Repost</option>
              <option value="reaction">Reaction</option>
              <option value="member">Member</option>
              <option value="save">Save</option>
              <option value="other">Khác</option>
            </SocialFilterSelect>
          </label>

          <label className="space-y-1">
            <span className="text-sm font-bold">Giá bán / 1 (VND)</span>
            <input
              type="number"
              min="0"
              step="any"
              className={field}
              value={price}
              onChange={(e) => setPrice(e.target.value)}
            />
            <span className="block text-xs text-slate-500">
              Giá vốn: {cost1.toLocaleString('vi-VN', {
                maximumFractionDigits: 6
              })}đ / 1
            </span>
          </label>

          <label className="space-y-1">
            <span className="text-sm font-bold">Trạng thái</span>
            <SocialFilterSelect
              className={field}
              value={active ? '1' : '0'}
              onChange={(e) => setActive(e.target.value === '1')}
            >
              <option value="1">Đang bán</option>
              <option value="0">Tạm ngừng bán</option>
            </SocialFilterSelect>
          </label>

          <label className="space-y-1">
            <span className="text-sm font-bold">Số lượng tối thiểu</span>
            <input
              type="number"
              step="1"
              className={field}
              value={min}
              onChange={(e) => setMin(e.target.value)}
            />
          </label>

          <label className="space-y-1">
            <span className="text-sm font-bold">Số lượng tối đa</span>
            <input
              type="number"
              step="1"
              className={field}
              value={max}
              onChange={(e) => setMax(e.target.value)}
            />
          </label>

          <label className="sm:col-span-2 space-y-1">
            <span className="text-sm font-bold">
              Mô tả / Ghi chú hiển thị cho khách
            </span>
            <textarea
              rows={5}
              maxLength={5000}
              className={field}
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              placeholder="Thông tin tốc độ, bảo hành, tỷ lệ tụt..."
            />
          </label>
        </div>

        {error && (
          <div className="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-700">
            {error}
          </div>
        )}

        <button
          type="button"
          disabled={busy}
          onClick={save}
          className="mt-5 w-full rounded-xl bg-blue-600 px-5 py-3 font-bold text-white disabled:opacity-50"
        >
          {busy ? 'Đang lưu...' : 'Lưu thay đổi'}
        </button>
      </motion.div>
    </motion.div>
  )
}

const SOURCE_PLATFORMS = [
  ['facebook', 'Facebook', 'bg-blue-100 text-blue-700'],
  ['instagram', 'Instagram', 'bg-pink-100 text-pink-700'],
  ['tiktok', 'TikTok', 'bg-slate-900 text-white'],
  ['threads', 'Threads', 'bg-slate-800 text-white'],
  ['youtube', 'YouTube', 'bg-red-100 text-red-700'],
  ['telegram', 'Telegram', 'bg-sky-100 text-sky-700'],
  ['twitter', 'X / Twitter', 'bg-slate-800 text-white'],
  ['discord', 'Discord', 'bg-indigo-100 text-indigo-700'],
  ['spotify', 'Spotify', 'bg-green-100 text-green-700'],
  ['soundcloud', 'SoundCloud', 'bg-orange-100 text-orange-700'],
  ['pinterest', 'Pinterest', 'bg-red-100 text-red-700'],
  ['linkedin', 'LinkedIn', 'bg-blue-100 text-blue-800'],
  ['twitch', 'Twitch', 'bg-purple-100 text-purple-700'],
  ['reddit', 'Reddit', 'bg-orange-100 text-orange-700'],
  ['snapchat', 'Snapchat', 'bg-yellow-100 text-yellow-800'],
  ['whatsapp', 'WhatsApp', 'bg-green-100 text-green-700'],
  ['zalo', 'Zalo', 'bg-blue-100 text-blue-700'],
  ['shopee', 'Shopee', 'bg-orange-100 text-orange-700'],
  ['google', 'Google / Maps', 'bg-green-100 text-green-700'],
  ['capcut', 'CapCut Pro', 'bg-slate-900 text-white'],
  ['seo', 'Traffic & SEO', 'bg-teal-100 text-teal-700'],
  ['other', 'Chưa xác định', 'bg-slate-100 text-slate-500'],
]

const SOURCE_INTERACTION_TYPES = [
  ['follow', 'Follow / Theo dõi'],
  ['like', 'Like / Tim'],
  ['comment', 'Comment / Bình luận'],
  ['like_comment', 'Like bình luận'],
  ['view', 'View / Lượt xem'],
  ['share', 'Share / Chia sẻ'],
  ['live', 'Livestream / Mắt live'],
  ['like_live', 'Tim livestream'],
  ['reaction', 'Reaction / Cảm xúc'],
  ['save', 'Save / Yêu thích'],
  ['member', 'Member / Thành viên'],
  ['repost', 'Repost / Đăng lại'],
  ['watch_time', 'Watch Time / Giờ xem'],
  ['review', 'Review / Đánh giá'],
  ['pk', 'PK Live'],
  ['verification', 'Tích xanh'],
  ['bot_start', 'Bot Start'],
  ['other', 'Khác'],
]

function SourceInteractionBadges({ item }) {
  const types = item.source_interaction_types || ['other']

  return (
    <>
      {types.map((type) => {
        const label = SOURCE_INTERACTION_TYPES.find(
          ([key]) => key === type
        )?.[1] || 'Khác'

        return (
          <span key={type} className="mb-2 inline-flex rounded-lg bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-800">
            {label}
          </span>
        )
      })}
    </>
  )
}

function SourcePlatformBadge({ item }) {
  const platform = SOURCE_PLATFORMS.find(
    ([key]) => key === item.source_platform
  ) || SOURCE_PLATFORMS[SOURCE_PLATFORMS.length - 1]

  return (
    <span className={`mb-2 inline-flex rounded-lg px-2.5 py-1 text-xs font-bold ${platform[2]}`}>
      {platform[1]}
    </span>
  )
}

export default function AdminSocialServicesPage() {
  const [searchParams, setSearchParams] = useSearchParams()
  const activeTab = searchParams.get('tab') === 'resources' ? 'resources' : 'social'
  function selectTab(tab) {
    setSearchParams(current => {
      const next = new URLSearchParams(current)
      if (tab === 'resources') next.set('tab', 'resources')
      else next.delete('tab')
      return next
    })
  }
  const { confirm } = useNoScamUI()
  const [items, setItems] =
    useState([])

  const [services, setServices] =
    useState([])

  const [providers, setProviders] =
    useState([])

  const [meta, setMeta] =
    useState({})

  const [loading, setLoading] =
    useState(true)

  const [error, setError] =
    useState('')

  const [selected, setSelected] =
    useState(null)

  const [priceSelected, setPriceSelected] =
    useState(null)

  const [search, setSearch] =
    useState('')

  const [sourcePlatform, setSourcePlatform] = useState('')
  const [sourceInteraction, setSourceInteraction] = useState('')

  const [providerId, setProviderId] =
    useState('')

  const [mapped, setMapped] =
    useState('false')

  const [availability, setAvailability] =
    useState('available')

  const [page, setPage] =
    useState(1)

  const load = useCallback(
    async () => {
      setLoading(true)
      setError('')

      try {
        const [
          sourceResponse,
          serviceResponse,
          providerResponse,
        ] = await Promise.all([
          adminService
            .getSocialProviderServices({
              providerId,
              platform: sourcePlatform,
              interactionType: sourceInteraction,
              mapped,
              providerAvailability: availability,
              search,
              page,
              perPage: 50,
            }),

          adminService
            .getSocialServices(),

          adminService
            .getSocialProviders(),
        ])

        const source =
          sourceResponse?.data?.data
            ? sourceResponse.data
            : sourceResponse

        const servicePayload =
          serviceResponse?.data?.data
            ? serviceResponse.data
            : serviceResponse

        const providerPayload =
          Array.isArray(
            providerResponse?.data,
          )
            ? providerResponse.data
            : providerResponse

        setItems(
          Array.isArray(source?.data)
            ? source.data
            : [],
        )

        setMeta({
          current_page:
            source?.current_page || 1,
          last_page:
            source?.last_page || 1,
          total:
            source?.total || 0,
        })

        setServices(
          Array.isArray(
            servicePayload?.data,
          )
            ? servicePayload.data
            : Array.isArray(
                servicePayload,
              )
              ? servicePayload
              : [],
        )

        setProviders(
          Array.isArray(
            providerPayload,
          )
            ? providerPayload
            : Array.isArray(
                providerPayload?.data,
              )
              ? providerPayload.data
              : [],
        )
      } catch (err) {
        setError(
          err?.data?.message ||
            err?.message ||
            'Không tải được dịch vụ.',
        )
      } finally {
        setLoading(false)
      }
    },
    [
      mapped,
      page,
      providerId,
      sourcePlatform,
      sourceInteraction,
      search,
      availability,
    ],
  )

  useEffect(() => {
    if (activeTab !== 'social') return
    const timer =
      setTimeout(load, 250)

    return () =>
      clearTimeout(timer)
  }, [load, activeTab])

  async function toggle(item) {
    try {
      await adminService
        .updateSocialProviderService(
          item.id,
          {
            is_active:
              !item.is_active,
          },
        )

      await load()
    } catch (err) {
      setError(
        err?.data?.message ||
          err?.message ||
          'Không cập nhật được.',
      )
    }
  }

  async function unmap(item) {
    if (
      !await confirm(
        'Bỏ dịch vụ nguồn này khỏi dịch vụ đang bán?',
      )
    ) {
      return
    }

    try {
      await adminService
        .unmapSocialProviderService(
          item.id,
        )

      await load()
    } catch (err) {
      setError(
        err?.data?.message ||
          err?.message ||
          'Không bỏ map được.',
      )
    }
  }

  return (
    <div className="min-h-screen bg-slate-50">
      <AdminNav />

      <main className="admin-business-compact-v14 mx-auto w-full min-w-0 max-w-none px-3 py-3 sm:px-4">
        <div>


          <h1 className="text-lg font-black tracking-tight text-slate-950">
            Quản lý dịch vụ
          </h1>


        </div>

        <SocialAdminNav />

        <nav aria-label="Nhóm dịch vụ quản lý" className="mt-3 flex flex-wrap gap-1 rounded-xl border border-slate-200 bg-white p-1.5">
          {[['social', 'Dịch vụ Social'], ['resources', 'Tài nguyên']].map(([tab, label]) => (
            <button key={tab} type="button" aria-pressed={activeTab === tab}
              onClick={() => selectTab(tab)}
              className={`rounded-lg px-3 py-2 text-xs font-semibold focus-visible:outline-2 focus-visible:outline-blue-600 ${activeTab === tab ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'}`}>
              {label}
            </button>
          ))}
        </nav>

        {activeTab === 'resources' ? (
          <div className="mt-3 min-w-0"><DigitalResourceCatalog /></div>
        ) : (<>
        <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
          <input
            value={search}
            onChange={(e) => {
              setSearch(
                e.target.value,
              )
              setPage(1)
            }}
            placeholder="Tìm tên hoặc ID dịch vụ..."
            className="h-9 w-full min-w-0 rounded-lg border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
          />

          <SocialFilterSelect
            value={providerId}
            onChange={(e) => {
              setProviderId(
                e.target.value,
              )
              setPage(1)
            }}
            className="h-9 w-full min-w-0 rounded-lg border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
          >
            <option value="">
              Tất cả nhà cung cấp
            </option>

            {providers.map(
              (provider) => (
                <option
                  key={provider.id}
                  value={provider.id}
                >
                  {provider.name}
                </option>
              ),
            )}
          </SocialFilterSelect>

          <SocialFilterSelect
            value={sourcePlatform}
            onChange={(e) => {
              setSourcePlatform(e.target.value)
              setPage(1)
            }}
            className="h-9 w-full min-w-0 rounded-lg border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700"
          >
            <option value="">Tất cả nền tảng</option>
            {SOURCE_PLATFORMS.map(([key, label]) => (
              <option key={key} value={key}>{label}</option>
            ))}
          </SocialFilterSelect>

          <SocialFilterSelect
            value={sourceInteraction}
            onChange={(e) => {
              setSourceInteraction(e.target.value)
              setPage(1)
            }}
            className="h-9 w-full min-w-0 rounded-lg border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700"
          >
            <option value="">Tất cả loại tương tác</option>
            {SOURCE_INTERACTION_TYPES.map(([key, label]) => (
              <option key={key} value={key}>{label}</option>
            ))}
          </SocialFilterSelect>

          <SocialFilterSelect
            value={mapped}
            onChange={(e) => {
              setMapped(
                e.target.value,
              )
              setPage(1)
            }}
            className="h-9 w-full min-w-0 rounded-lg border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
          >
            <option value="">
              Tất cả trạng thái
            </option>
            <option value="false">
              Chưa map
            </option>
            <option value="true">
              Đã map
            </option>
          </SocialFilterSelect>

          <SocialFilterSelect
            value={availability}
            onChange={(e) => {
              setAvailability(e.target.value)
              setPage(1)
            }}
            className="h-9 w-full min-w-0 rounded-lg border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
          >
            <option value="">Tất cả trạng thái API</option>
            <option value="available">Đang cung cấp</option>
            <option value="unavailable">Ngưng cung cấp</option>
            <option value="unknown">Chưa xác minh</option>
          </SocialFilterSelect>
        </div>

        <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
          <div className="text-sm font-semibold text-slate-500">
            Tìm thấy{' '}
            <strong className="text-slate-950">
              {meta.total || 0}
            </strong>{' '}
            dịch vụ nguồn
          </div>

          <div className="text-sm font-semibold text-slate-400">
            Trang {meta.current_page || 1}
            {' / '}
            {meta.last_page || 1}
          </div>
        </div>

        {error && (
          <div className="mt-3 rounded-2xl border border-red-100 bg-red-50 p-4 text-sm font-semibold text-red-600">
            {error}
          </div>
        )}

        <div className="mt-3 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
          <div
              className="overflow-x-auto"
              style={{ width: '100%', maxWidth: '100%', overflowX: 'auto', WebkitOverflowScrolling: 'touch' }}
            >
            <table
                style={{ minWidth: '1080px', width: '100%', tableLayout: 'fixed' }}
                className="w-full min-w-[1080px] table-fixed text-left text-xs"
              >
              <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-400">
                <tr>
                  <th className="px-2 py-2 w-[7%] ">Provider</th>
                  <th className="px-2 py-2 w-[20%] ">Dịch vụ nguồn</th>
                  <th className="px-2 py-2 w-[12%] ">Mô tả</th>
                  <th className="px-2 py-2 w-[7%] ">Giá API</th>

                  <th className="px-2 py-2 w-[8%] ">Giá vốn VND</th>
                  <th className="px-2 py-2 w-[9%]">Giá bán / 1.000</th>
                  <th className="px-2 py-2 w-[10%] ">Min / Max</th>
                  <th className="px-2 py-2 w-[5%] ">Map</th>
                  <th className="px-2 py-2 w-[7%] ">Admin bật/tắt</th>
                  <th className="px-2 py-2 w-[8%] ">Trạng thái API</th>
                  <th className="px-2 py-2 w-[7%] text-right">Thao tác</th>
                </tr>
              </thead>

              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td
                      colSpan="11"
                      className="px-5 py-16 text-center font-semibold text-slate-400"
                    >
                      Đang tải...
                    </td>
                  </tr>
                ) : items.length === 0 ? (
                  <tr>
                    <td
                      colSpan="11"
                      className="px-5 py-16 text-center font-semibold text-slate-400"
                    >
                      Không có dịch vụ.
                    </td>
                  </tr>
                ) : (
                  items.map((item) => (
                    <tr
                      key={item.id}
                      className="hover:bg-slate-50/70"
                    >
                      <td className="px-2 py-2 align-middle break-words">
                        <ProviderBadge
                          provider={item.provider}
                        />
                      </td>

                      <td className="px-2 py-2 align-middle break-words">
                        <div className="flex flex-wrap items-center gap-x-1.5">
                          <SourcePlatformBadge item={item} />
                          <SourceInteractionBadges item={item} />
                        </div>
                        <div className="max-w-sm font-bold text-slate-900">
                          {item.provider_service_name}
                        </div>

                        <div className="mt-1 text-xs font-semibold text-slate-400">
                          ID {item.provider_service_id}
                        </div>

                        {item.is_mapped && (
                          <SmartMappingButton item={item} />
                        )}

                        
                      </td>

                      
                      <td className="px-2 py-2 align-middle break-words">
                        <div className="min-w-0 break-words"><ProviderDescription item={item} /></div>
                      </td>

                      <td className="px-2 py-2 align-middle break-words">
                        <div className="font-black text-slate-900">
                          {vnd(
                            item.cost_price_vnd ??
                              (Number(item.cost_price_per_1000 || 0) *
                               Number(item.exchange_rate_to_vnd || 1))
                          )}
                        </div>

                        {Number(
                          item.price_multiplier || 1,
                        ) !== 1 && (
                          <div className="mt-1 text-xs font-semibold text-slate-400">
                            Hệ số ×
                            {Number(
                              item.price_multiplier,
                            ).toLocaleString(
                              'vi-VN',
                            )}
                          </div>
                        )}
                      </td>

                      <td className="px-2 py-2 align-middle break-words">
                        <div className="font-black text-blue-700">
                          {vnd(
                            item.cost_price_vnd ??
                              item.cost_price_per_1000,
                          )}
                        </div>

                        {Number(
                          item.exchange_rate_to_vnd || 1,
                        ) !== 1 && (
                          <div className="mt-1 text-xs font-semibold text-slate-400">
                            Rate{' '}
                            {money(
                              item.exchange_rate_to_vnd,
                            )}
                          </div>
                        )}
                      </td>
                      <td className="px-2 py-2 align-middle break-words">
                        {item.is_mapped &&
                        item.service?.sell_price_per_1000 != null ? (
                          <div className="font-black text-emerald-700">
                            {vnd(item.service.sell_price_per_1000)}
                          </div>
                        ) : (
                          <span className="text-xs font-semibold text-slate-400">
                            Chưa có giá bán
                          </span>
                        )}
                      </td>


                      <td className="px-2 py-2 text-xs font-semibold text-slate-600">
                        {money(item.min_quantity)}
                        {' / '}
                        {money(item.max_quantity)}
                      </td>

                      <td className="px-2 py-2 align-middle break-words">
                        {item.is_mapped ? (
                          <div>
                            <span className="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-bold text-blue-700">
                              Đã map
                            </span>

                            <div className="mt-2 max-w-[180px] text-xs font-semibold text-slate-500">
                              {item.service?.name}
                            </div>
                          </div>
                        ) : (
                          <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-500">
                            Chưa map
                          </span>
                        )}
                      </td>

                      <td className="px-2 py-2 align-middle break-words">
                        <button
                          type="button"
                          onClick={() =>
                            toggle(item)
                          }
                          className={`rounded-full px-3 py-1.5 text-xs font-bold ${
                            item.is_active
                              ? 'bg-emerald-50 text-emerald-700'
                              : 'bg-red-50 text-red-600'
                          }`}
                        >
                          {item.is_active
                            ? 'Đang bật'
                            : 'Đang tắt'}
                        </button>
                      </td>

                      <td className="px-2 py-2 align-middle break-words">
                        <span
                          className={`rounded-full px-3 py-1.5 text-xs font-bold ${
                            item.provider_availability === 'available'
                              ? 'bg-emerald-50 text-emerald-700'
                              : item.provider_availability === 'unavailable'
                                ? 'bg-red-50 text-red-600'
                                : 'bg-slate-100 text-slate-600'
                          }`}
                        >
                          {item.provider_availability === 'available'
                            ? 'Đang cung cấp'
                            : item.provider_availability === 'unavailable'
                              ? 'Ngưng cung cấp'
                              : 'Chưa xác minh'}
                        </span>
                        <div className="mt-2 text-xs text-slate-400">
                          {item.last_synced_at
                            ? new Date(item.last_synced_at).toLocaleString('vi-VN')
                            : 'Chưa đồng bộ'}
                        </div>
                      </td>

                      <td className="px-2 py-2 align-middle break-words">
                        <div className="flex justify-end gap-2">
                          {!item.is_mapped && (
                            <button
                              type="button"
                              onClick={() =>
                                setSelected(
                                  item,
                                )
                              }
                              className="rounded-xl bg-blue-600 px-3 py-2 text-xs font-bold text-white"
                            >
                              Đưa lên bán
                            </button>
                          )}

                          {item.is_mapped && (
                            <>
                              <button
                                type="button"
                                onClick={() =>
                                  setPriceSelected(
                                    item,
                                  )
                                }
                                className="rounded-xl bg-emerald-600 px-3 py-2 text-xs font-bold text-white transition hover:bg-emerald-700"
                              >
                                Chỉnh sửa
                              </button>

                              <button
                                type="button"
                                onClick={() =>
                                  unmap(item)
                                }
                                className="rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600"
                              >
                                Bỏ map
                              </button>
                            </>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>

        <div className="mt-3 flex justify-end gap-2">
          <button
            type="button"
            disabled={
              Number(meta.current_page) <=
              1
            }
            onClick={() =>
              setPage((value) =>
                Math.max(
                  1,
                  value - 1,
                ),
              )
            }
            className="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold disabled:opacity-40"
          >
            Trước
          </button>

          <button
            type="button"
            disabled={
              Number(meta.current_page) >=
              Number(meta.last_page)
            }
            onClick={() =>
              setPage(
                (value) =>
                  value + 1,
              )
            }
            className="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold disabled:opacity-40"
          >
            Sau
          </button>
        </div>
        </>)}
      </main>

      <AnimatePresence>
        {activeTab === 'social' && selected && (
          <MapModal
            key={selected.id}
            item={selected}
            services={services}
            onClose={() =>
              setSelected(null)
            }
            onDone={load}
          />
        )}

        {activeTab === 'social' && priceSelected && (
          <PriceModal
            item={priceSelected}
            onClose={() =>
              setPriceSelected(null)
            }
            onDone={load}
          />
        )}
      </AnimatePresence>
    </div>
  )
}
