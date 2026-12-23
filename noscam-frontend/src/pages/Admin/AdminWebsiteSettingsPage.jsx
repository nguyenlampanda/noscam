import { useEffect, useRef, useState } from 'react'
import AdminNav from '../../components/admin/AdminNav'
import { getAdminToken } from '../../services/adminService'
import { websiteSettingsService as service } from '../../services/websiteSettingsService'

const definitions = [
  {"key": "features.registration", "label": "Cho phép đăng ký tài khoản", "group": "features", "type": "boolean"},
  {"key": "features.orders", "label": "Cho phép tiếp nhận đơn hàng mới", "group": "features", "type": "boolean"},
  {"key": "features.social", "label": "Cho phép đặt đơn mạng xã hội", "group": "features", "type": "boolean"},
  {"key": "features.digital", "label": "Cho phép đặt đơn Digital", "group": "features", "type": "boolean"},
  {"key": "features.custom", "label": "Cho phép đặt đơn dịch vụ tùy chỉnh", "group": "features", "type": "boolean"},
  {"key": "features.topup_requests", "label": "Cho phép tạo yêu cầu nạp tiền", "group": "features", "type": "boolean"},
  {"key": "features.community", "label": "Cho phép đăng nội dung cộng đồng", "group": "features", "type": "boolean"},
  {"key": "features.customer_chat", "label": "Cho phép khách gửi tin nhắn", "group": "features", "type": "boolean"},
  {"key": "maintenance.active", "label": "Tạm ngừng tiếp nhận yêu cầu mới", "group": "operation", "type": "boolean"},
  {"key": "schedule.maintenance", "label": "Bảo trì hệ thống", "group": "schedules", "type": "string", "max": 39, "schedule": true},
  {"key": "schedule.registration", "label": "Cho phép đăng ký tài khoản", "group": "schedules", "type": "string", "max": 39, "schedule": true},
  {"key": "schedule.orders", "label": "Cho phép tiếp nhận đơn hàng mới", "group": "schedules", "type": "string", "max": 39, "schedule": true},
  {"key": "schedule.social", "label": "Cho phép đặt đơn mạng xã hội", "group": "schedules", "type": "string", "max": 39, "schedule": true},
  {"key": "schedule.digital", "label": "Cho phép đặt đơn Digital", "group": "schedules", "type": "string", "max": 39, "schedule": true},
  {"key": "schedule.custom", "label": "Cho phép đặt đơn dịch vụ tùy chỉnh", "group": "schedules", "type": "string", "max": 39, "schedule": true},
  {"key": "schedule.topup_requests", "label": "Cho phép tạo yêu cầu nạp tiền", "group": "schedules", "type": "string", "max": 39, "schedule": true},
  {"key": "schedule.community", "label": "Cho phép đăng nội dung cộng đồng", "group": "schedules", "type": "string", "max": 39, "schedule": true},
  {"key": "schedule.customer_chat", "label": "Cho phép khách gửi tin nhắn", "group": "schedules", "type": "string", "max": 39, "schedule": true},
  {
    key: 'notice.message',
    label: 'Nội dung thông báo',
    group: 'notice',
    max: 500,
    type: 'string',
  },
  {
    key: 'notice.enabled',
    label: 'Hiển thị thông báo',
    group: 'notice',
    type: 'boolean',
  },
  {
    key: 'wallet.instructions',
    label: 'Hướng dẫn nạp tiền bổ sung',
    group: 'wallet',
    max: 1000,
    type: 'string',
  },
  {
    key: 'orders.instructions',
    label: 'Lưu ý bổ sung khi đặt đơn',
    group: 'orders',
    max: 1000,
    type: 'string',
  },
  {
    key: 'support.message',
    label: 'Nội dung hướng dẫn hỗ trợ',
    group: 'support',
    max: 1000,
    type: 'string',
  },
  {
    key: 'maintenance.message',
    label: 'Nội dung thông báo bảo trì',
    group: 'maintenance',
    max: 1000,
    type: 'string',
  },
]

const groups = [
  { key: 'features', label: 'Điều khiển tính năng' },
  { key: 'operation', label: 'Chế độ bảo trì' },
  { key: 'schedules', label: 'Hẹn giờ tự động' },
  { key: 'notice', label: 'Thông báo chung' },
  { key: 'wallet', label: 'Ví khách hàng' },
  { key: 'orders', label: 'Đặt đơn' },
  { key: 'support', label: 'Hỗ trợ' },
  { key: 'maintenance', label: 'Bảo trì' },
]


function validSchedule(value) {
  if (value === '') return true

  if (typeof value !== 'string') return false

  const parts = value.split('/')

  if (parts.length !== 2) return false

  const validDate = part => {
    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/.test(part)) {
      return false
    }

    const date = new Date(part + 'Z')

    return Number.isFinite(date.getTime()) &&
      date.toISOString().slice(0, 19) === part
  }

  return parts.every(validDate) && parts[0] < parts[1]
}

function scheduleStatus(value, now = Date.now()) {
  if (!value) return 'Chưa đặt lịch'
  if (!validSchedule(value)) return 'Lịch chưa hợp lệ'

  const [start, end] = value.split('/')
  const from = Date.parse(start + '+07:00')
  const until = Date.parse(end + '+07:00')

  if (now < from) return 'Chờ đến giờ'
  if (now >= until) return 'Đã kết thúc'

  return 'Đang tạm ngừng'
}

function schedulePart(value) {
  if (!value) return ''
  return value.length === 16 ? value + ':00' : value
}

function characterCount(value) {
  return Array.from(value).length
}

const button =
  'inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-600 sm:px-5 sm:text-sm disabled:cursor-not-allowed disabled:opacity-50'

const primary =
  'inline-flex min-h-10 items-center justify-center rounded-xl bg-blue-600 px-3 text-xs font-bold text-white transition hover:bg-blue-700 sm:px-5 sm:text-sm disabled:cursor-not-allowed disabled:opacity-50'

const field =
  'mt-2 block min-h-10 w-full min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 font-normal outline-none focus:border-blue-300 focus:ring-2 focus:ring-blue-100'

const panel =
  'min-w-0 space-y-4 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4'

function normalize(data) {
  const result = {}

  for (const item of definitions) {
    const row = data?.[item.key]

    if (
      !row ||
      typeof row.value !== item.type ||
      (item.schedule && !validSchedule(row.value)) ||
      (item.type === 'string' &&
        characterCount(row.value) > item.max) ||
      !Number.isSafeInteger(row.version) ||
      row.version < 0
    ) {
      throw new Error(
        `Cấu hình không hợp lệ: ${item.label}`
      )
    }

    result[item.key] = row
  }

  return result
}

function makeDraft(settings) {
  return Object.fromEntries(
    definitions.map(({ key }) => [
      key,
      settings[key].value,
    ])
  )
}

function displayValue(value) {
  if (typeof value === 'boolean') {
    return value ? 'Bật' : 'Tắt'
  }

  return String(value ?? '') || '(Trống)'
}

export default function AdminWebsiteSettingsPage() {
  const [settings, setSettings] = useState(null)
  const [draft, setDraft] = useState({})
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(true)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')
  const [history, setHistory] = useState(null)
  const [historyKey, setHistoryKey] = useState('')
  const [uncertain, setUncertain] = useState(false)
  const [restoreId, setRestoreId] = useState(null)
  const [group, setGroup] = useState('notice')
  const [clock, setClock] = useState(Date.now)

  useEffect(() => {
    const timer = setInterval(() => setClock(Date.now()), 1000)
    return () => clearInterval(timer)
  }, [])
  const [sessionInvalid, setSessionInvalid] = useState(false)
  const [sessionToken] = useState(() => getAdminToken())
  const sessionInvalidRef = useRef(false)

  const locked = useRef(false)
  const mounted = useRef(false)

  useEffect(() => {
    function verifySession() {
      if (
        sessionInvalidRef.current ||
        (sessionToken && getAdminToken() === sessionToken)
      ) return

      sessionInvalidRef.current = true
      setSessionInvalid(true)
      setSettings(null)
      setDraft({})
      setReason('')
      setHistory(null)
      setHistoryKey('')
      setRestoreId(null)
      setSuccess('')
      setUncertain(false)
      setError('Phiên quản trị đã thay đổi. Hãy tải lại trang.')
      setBusy(false)
    }

    verifySession()

    const timer = setInterval(verifySession, 500)

    window.addEventListener('storage', verifySession)
    window.addEventListener('focus', verifySession)
    document.addEventListener(
      'visibilitychange', verifySession
    )
    window.addEventListener(
      'noscam-auth-expired', verifySession
    )

    return () => {
      clearInterval(timer)
      window.removeEventListener('storage', verifySession)
      window.removeEventListener('focus', verifySession)
      document.removeEventListener(
        'visibilitychange', verifySession
      )
      window.removeEventListener(
        'noscam-auth-expired', verifySession
      )
    }
  }, [sessionToken])

  useEffect(() => {
    let active = true
    mounted.current = true
    const token = sessionToken

    if (!token || getAdminToken() !== token) {
      setBusy(false)
      return () => {
        active = false
        mounted.current = false
      }
    }

    service.list(sessionToken)
      .then(data => {
        if (
          !active ||
          sessionInvalidRef.current ||
          getAdminToken() !== token
        ) return

        const next = normalize(data)
        setSettings(next)
        setDraft(makeDraft(next))
      })
      .catch(err => {
        if (
          active &&
          !sessionInvalidRef.current &&
          getAdminToken() === token
        ) setError(err.message)
      })
      .finally(() => {
        if (active) setBusy(false)
      })

    return () => {
      active = false
      mounted.current = false
    }
  }, [sessionToken])

  async function run(action, mutation = false) {
    if (
      locked.current ||
      busy ||
      sessionInvalidRef.current ||
      !sessionToken ||
      getAdminToken() !== sessionToken
    ) return

    locked.current = true
    setBusy(true)
    setError('')
    setSuccess('')

    const token = sessionToken

    const current = () =>
      mounted.current &&
      !sessionInvalidRef.current &&
      getAdminToken() === token

    try {
      await action(current)
    } catch (err) {
      if (!current()) return

      setError(
        err.status === 409
          ? 'Cấu hình đã thay đổi. Hãy tải lại trước khi tiếp tục.'
          : err.message
      )

      if (mutation) setUncertain(true)
    } finally {
      locked.current = false

      if (mounted.current) setBusy(false)
    }
  }

  function reload() {
    return run(async current => {
      const next = normalize(await service.list(sessionToken))

      if (!current()) return

      setSettings(next)
      setDraft(makeDraft(next))
      setReason('')
      setHistory(null)
      setRestoreId(null)
      setUncertain(false)
      setSuccess('Đã tải cấu hình hiện tại.')
    })
  }

  function save(key) {
    if (
      !settings ||
      uncertain ||
      !reason.trim() ||
      draft[key] === settings[key].value
    ) return

    const definition = definitions.find(
      item => item.key === key
    )

    if (
      !definition ||
      (definition.type === 'string' &&
        characterCount(draft[key]) > definition.max)
    ) {
      setError('Nội dung vượt quá giới hạn cho phép.')
      return
    }

    if (definition.schedule && !validSchedule(draft[key])) {
      setError('Hãy chọn thời gian bắt đầu và kết thúc hợp lệ.')
      return
    }

    if (
      key === 'notice.enabled' &&
      draft[key] &&
      !settings['notice.message'].value.trim()
    ) {
      setError(
        'Hãy lưu nội dung thông báo trước khi bật.'
      )
      return
    }

    if (
      key === 'notice.message' &&
      settings['notice.enabled'].value &&
      !draft[key].trim()
    ) {
      setError(
        'Hãy tắt thông báo trước khi xóa nội dung.'
      )
      return
    }

    return run(async current => {
      const result = await service.update(
        key,
        draft[key],
        settings[key].version,
        reason.trim(),
        sessionToken
      )

      if (!current()) return

      if (
        result?.key !== key ||
        result.value !== draft[key] ||
        result.changed !== true ||
        !Number.isSafeInteger(result.version) ||
        result.version !== settings[key].version + 1
      ) {
        throw new Error(
          'Chưa xác nhận được kết quả lưu.'
        )
      }

      setSettings(old => ({
        ...old,
        [key]: {
          ...old[key],
          value: result.value,
          version: result.version,
        },
      }))

      setReason('')
      setHistory(null)
      setRestoreId(null)
      setSuccess('Đã lưu cấu hình.')
    }, true)
  }

  function loadHistory(key, page = 1) {
    return run(async current => {
      const data = await service.history(key, page, sessionToken)

      if (!current()) return

      if (
        !Array.isArray(data?.data) ||
        !Number.isSafeInteger(data.current_page) ||
        !Number.isSafeInteger(data.last_page) ||
        data.current_page < 1 ||
        data.last_page < 1 ||
        data.current_page > data.last_page ||
        data.data.length > 30 ||
        new Set(data.data.map(row => row?.id)).size !==
          data.data.length ||
        !data.data.every(row =>
          row &&
          Number.isSafeInteger(row.id) &&
          row.id > 0 &&
          Number.isSafeInteger(row.version) &&
          row.version > 0 &&
          Number.isSafeInteger(row.actor_id) &&
          row.actor_id > 0 &&
          typeof row.reason === 'string' &&
          typeof row.created_at === 'string' &&
          typeof row.before_value ===
            typeof settings[key].value &&
          typeof row.after_value ===
            typeof settings[key].value
        )
      ) {
        throw new Error('Lịch sử không hợp lệ.')
      }

      setHistoryKey(key)
      setHistory(data)
      setRestoreId(null)
    })
  }

  function restore() {
    if (
      uncertain ||
      !restoreId ||
      !settings?.[historyKey] ||
      !reason.trim()
    ) return

    const revision = history?.data?.find(
      row => row.id === restoreId
    )

    if (
      !revision ||
      typeof revision.before_value !==
        typeof settings[historyKey].value
    ) {
      setError('Phiên bản khôi phục không hợp lệ.')
      return
    }

    const previous = settings[historyKey]
    const expectedChanged =
      previous.value !== revision.before_value

    return run(async current => {
      const result = await service.restore(
        historyKey,
        restoreId,
        settings[historyKey].version,
        reason.trim(),
        sessionToken
      )

      if (!current()) return

      if (
        result?.key !== historyKey ||
        result.value !== revision.before_value ||
        result.changed !== expectedChanged ||
        !Number.isSafeInteger(result.version) ||
        result.version !==
          previous.version + (expectedChanged ? 1 : 0)
      ) {
        throw new Error(
          'Chưa xác nhận được kết quả khôi phục.'
        )
      }

      setSettings(old => ({
        ...old,
        [historyKey]: {
          ...old[historyKey],
          value: result.value,
          version: result.version,
        },
      }))

      setDraft(old => ({
        ...old,
        [historyKey]: result.value,
      }))

      setReason('')
      setHistory(null)
      setRestoreId(null)

      setSuccess(
        result.changed
          ? 'Đã khôi phục và tạo phiên bản mới.'
          : 'Giá trị hiện tại đã giống phiên bản cần khôi phục.'
      )
    }, true)
  }

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900">
      <AdminNav />

      <main className="mx-auto min-w-0 max-w-6xl space-y-3 px-3 py-3 sm:px-5 sm:py-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-lg font-black tracking-tight text-slate-900 sm:text-xl">
              Cấu hình website
            </h1>

            <p className="mt-1 text-sm text-slate-500">
              Quản lý nội dung, tính năng, bảo trì và lịch sử cấu hình.
            </p>
          </div>

          <button
            className={button}
            disabled={busy}
            onClick={sessionInvalid
              ? () => window.location.reload()
              : reload}
          >
            {sessionInvalid
              ? 'Tải lại trang'
              : 'Tải lại cấu hình'}
          </button>
        </div>

        {busy && (
          <p role="status" className="text-sm text-slate-500">
            Đang xử lý...
          </p>
        )}

        {error && (
          <p role="alert" className="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            {error}
          </p>
        )}

        {success && (
          <p role="status" className="rounded-xl border border-slate-200 bg-white p-3 text-sm">
            {success}
          </p>
        )}

        {uncertain && (
          <p role="alert" className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm">
            Hãy tải lại cấu hình để xác minh kết quả.
            Không gửi lại yêu cầu khi chưa rõ trạng thái.
          </p>
        )}

        {settings && !sessionInvalid && (
          <>
            <nav
              aria-label="Nhóm cấu hình"
              className="flex flex-wrap gap-2"
            >
              {groups.map(item => (
                <button
                  key={item.key}
                  type="button"
                  aria-pressed={group === item.key}
                  className={group === item.key
                    ? primary
                    : button}
                  disabled={busy}
                  onClick={() => {
                    setGroup(item.key)
                    setHistory(null)
                    setRestoreId(null)
                    setReason('')
                    setError('')
                    setSuccess('')
                  }}
                >
                  {item.label}
                </button>
              ))}
            </nav>

            <section className={panel}>
              <h2 className="font-bold">
                {groups.find(item => item.key === group)?.label}
              </h2>

              {['wallet', 'orders', 'support', 'maintenance'].includes(group) && (
                <p className="text-sm text-slate-500">
                  Nội dung bổ sung được hiển thị
                  trên website sau khi lưu và đồng bộ.
                  Không thay đổi quy tắc giao dịch.
                </p>
              )}

              {group === 'features' && (
                <p className="text-sm text-slate-500">
                  Tắt tính năng sẽ chặn yêu cầu mới tương ứng.
                  Công tắc tiếp nhận đơn hàng áp dụng cho cả ba nhóm đơn.
                  Không ảnh hưởng đến xử lý đơn cũ và hoàn tiền.
                </p>
              )}

              {group === 'operation' && (
                <p className="text-sm text-slate-500">
                  Bảo trì tạm ngừng các yêu cầu mới được kiểm soát.
                  Khách vẫn có thể đăng nhập, xem số dư và lịch sử.
                  Webhook ngân hàng và xử lý đơn cũ vẫn hoạt động.
                </p>
              )}

              {group === 'schedules' && (
                <p className="text-sm text-slate-500">
                  Tất cả thời gian theo giờ Việt Nam (GMT+7).
                  Khi hết lịch, hệ thống trở về trạng thái công tắc thủ công.
                  Mỗi tính năng hỗ trợ một khoảng thời gian.
                </p>
              )}

              {group === 'notice' && (
              <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                <p className="mb-2 text-xs font-semibold text-slate-500">
                  Xem trước bản nháp
                </p>

                <p className="whitespace-pre-wrap break-words text-sm">
                  {draft['notice.enabled'] &&
                   draft['notice.message']?.trim()
                    ? draft['notice.message']
                    : 'Thông báo không hiển thị'}
                </p>
              </div>
              )}

              <label className="block text-sm font-semibold">
                Lý do thay đổi

                <input
                  className={field}
                  value={reason}
                  maxLength={500}
                  disabled={busy}
                  onChange={e => setReason(e.target.value)}
                  placeholder="Nhập lý do trước khi lưu"
                />
              </label>

              {definitions
                .filter(item => item.group === group)
                .map(item => (
                <div
                  key={item.key}
                  className="space-y-3 border-t border-slate-100 pt-4"
                >
                  <label className="block text-sm font-semibold">
                    {item.label}

                    {item.schedule ? (
                      <span className="block space-y-2">
                        {['Bắt đầu', 'Kết thúc'].map((label, index) => (
                          <span key={label} className="block">
                            <span className="text-xs text-slate-500">
                              {label}
                            </span>
                            <input
                              type="datetime-local"
                              step="1"
                              aria-label={`${item.label} - ${label}`}
                              data-setting-key={item.key}
                              data-schedule-part={index}
                              className={field}
                              disabled={busy || uncertain}
                              value={(draft[item.key] || '').split('/')[index] || ''}
                              onChange={e => {
                                const value = schedulePart(e.target.value)
                                setDraft(old => {
                                  const parts = (old[item.key] || '/').split('/')
                                  parts[index] = value
                                  return {
                                    ...old,
                                    [item.key]: parts.every(part => !part)
                                      ? ''
                                      : parts.join('/'),
                                  }
                                })
                              }}
                            />
                          </span>
                        ))}
                        <button
                          type="button"
                          className={button}
                          disabled={busy || uncertain || !draft[item.key]}
                          onClick={() => setDraft(old => ({
                            ...old,
                            [item.key]: '',
                          }))}
                        >
                          Xóa lịch
                        </button>
                      </span>
                    ) : item.type === 'boolean' ? (
                      <select
                        aria-label={item.label}
                        data-setting-key={item.key}
                        className={field}
                        value={String(draft[item.key])}
                        disabled={busy || uncertain}
                        onChange={e => setDraft(old => ({
                          ...old,
                          [item.key]: e.target.value === 'true',
                        }))}
                      >
                        <option value="false">Tắt</option>
                        <option value="true">Bật</option>
                      </select>
                    ) : (
                      <textarea
                        aria-label={item.label}
                        data-setting-key={item.key}
                        className={field}
                        rows={4}
                        disabled={busy || uncertain}
                        value={draft[item.key]}
                        onChange={e => setDraft(old => ({
                          ...old,
                          [item.key]: Array.from(
                            e.target.value
                          ).slice(0, item.max).join(''),
                        }))}
                      />
                    )}
                  </label>

                  {item.schedule && (
                    <div className="space-y-1 text-xs text-slate-500">
                      <p>Lịch đã lưu: {scheduleStatus(settings[item.key].value, clock)}</p>
                      {draft[item.key] !== settings[item.key].value && (
                        <p>Bản nháp: {scheduleStatus(draft[item.key], clock)}</p>
                      )}
                    </div>
                  )}

                  {item.type === 'string' && !item.schedule && (
                    <p className="text-xs text-slate-500">
                      {characterCount(draft[item.key])}/{item.max} ký tự
                    </p>
                  )}

                  <p className="text-xs text-slate-500">
                    Phiên bản: {settings[item.key].version}
                    {' · '}
                    {draft[item.key] === settings[item.key].value
                      ? 'Đã lưu'
                      : 'Chưa lưu'}
                  </p>

                  <div className="flex flex-wrap gap-2">
                    <button
                      className={primary}
                      disabled={
                        busy ||
                        uncertain ||
                        !reason.trim() ||
                        (item.schedule && !validSchedule(draft[item.key])) ||
                        draft[item.key] === settings[item.key].value
                      }
                      onClick={() => save(item.key)}
                    >
                      Lưu cấu hình
                    </button>

                    <button
                      className={button}
                      disabled={busy}
                      onClick={() => loadHistory(item.key)}
                    >
                      Xem lịch sử
                    </button>
                  </div>
                </div>
              ))}
            </section>

            {history && (
              <section className={panel}>
                <h2 className="font-bold">
                  Lịch sử — {definitions.find(
                    item => item.key === historyKey
                  )?.label}
                </h2>

                {!history.data.length && (
                  <p className="text-sm text-slate-500">
                    Chưa có thay đổi.
                  </p>
                )}

                {history.data.map(row => (
                  <div
                    key={row.id}
                    className="space-y-2 rounded-xl border border-slate-200 p-3 text-sm"
                  >
                    <p className="text-xs text-slate-500">
                      Phiên bản {row.version}
                      {' · '}{row.created_at}
                      {' · Admin #'}{row.actor_id}
                    </p>

                    <p className="whitespace-pre-wrap break-words">
                      Trước: {displayValue(row.before_value)}
                    </p>

                    <p className="whitespace-pre-wrap break-words">
                      Sau: {displayValue(row.after_value)}
                    </p>

                    <p className="break-words">
                      Lý do: {row.reason}
                    </p>

                    <button
                      className={button}
                      disabled={busy || uncertain}
                      onClick={() => setRestoreId(row.id)}
                    >
                      Khôi phục giá trị trước
                    </button>

                    {restoreId === row.id && (
                      <div className="space-y-2 rounded-xl bg-slate-50 p-3">
                        <p>
                          Xác nhận khôi phục:
                          {' '}{displayValue(row.before_value)}
                        </p>

                        <label className="block">
                          Lý do khôi phục

                          <input
                            aria-label="Lý do khôi phục"
                            className={field}
                            value={reason}
                            maxLength={500}
                            disabled={busy}
                            onChange={e => setReason(e.target.value)}
                          />
                        </label>

                        <div className="flex flex-wrap gap-2">
                          <button
                            className={primary}
                            disabled={
                              busy ||
                              uncertain ||
                              !reason.trim()
                            }
                            onClick={restore}
                          >
                            Xác nhận khôi phục
                          </button>

                          <button
                            className={button}
                            disabled={busy}
                            onClick={() => setRestoreId(null)}
                          >
                            Hủy
                          </button>
                        </div>
                      </div>
                    )}
                  </div>
                ))}

                <div className="flex flex-wrap items-center gap-3">
                  <button
                    className={button}
                    disabled={busy || history.current_page <= 1}
                    onClick={() => loadHistory(
                      historyKey,
                      history.current_page - 1
                    )}
                  >
                    Trước
                  </button>

                  <span className="text-sm">
                    {history.current_page}/{history.last_page}
                  </span>

                  <button
                    className={button}
                    disabled={
                      busy ||
                      history.current_page >= history.last_page
                    }
                    onClick={() => loadHistory(
                      historyKey,
                      history.current_page + 1
                    )}
                  >
                    Tiếp
                  </button>
                </div>
              </section>
            )}
          </>
        )}
      </main>
    </div>
  )
}
