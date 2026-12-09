import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import customerService, {
  getCustomerToken,
} from '../../services/customerService'

const statusLabels = {
  pending: 'Chờ xử lý',
  processing: 'Đang xử lý',
  in_progress: 'Đang chạy',
  completed: 'Hoàn thành',
  partial: 'Hoàn thành một phần',
  cancelled: 'Đã hủy',
  canceled: 'Đã hủy',
  failed: 'Thất bại',
}

const buttonClass =
  'rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 hover:border-blue-300 hover:text-blue-700 disabled:opacity-50'

const inputClass =
  'min-w-0 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-blue-500'

function Panel({ title, action, children }) {
  return (
    <section className="min-w-0 rounded-2xl border border-slate-200 bg-white p-3 sm:p-4">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-sm font-extrabold text-slate-900">
          {title}
        </h3>
        {action}
      </div>
      {children}
    </section>
  )
}

function Empty({ children }) {
  return (
    <p className="rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-500">
      {children}
    </p>
  )
}

function ServiceRow({
  item,
  favorite,
  available,
  busy,
  onSelect,
  onFavorite,
}) {
  return (
    <div className="flex min-w-0 items-center gap-2 border-b border-slate-100 py-2.5 last:border-0">
      <button
        type="button"
        disabled={!available || busy}
        onClick={() => onSelect(item.id)}
        className="min-w-0 flex-1 text-left disabled:opacity-50"
      >
        <div className="break-words text-sm font-semibold text-slate-800">
          {item.name}
        </div>
        <div className="mt-1 text-xs text-slate-500">
          {item.platform}
          {item.order_count != null
            ? ` · ${item.order_count} đơn`
            : ''}
          {!available ? ' · Tạm ngừng' : ''}
        </div>
      </button>

      <button
        type="button"
        disabled={busy || (!available && !favorite)}
        aria-pressed={favorite}
        aria-label={
          favorite
            ? `Bỏ yêu thích ${item.name}`
            : `Yêu thích ${item.name}`
        }
        onClick={() => onFavorite(item.id)}
        className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border text-xl disabled:opacity-50 ${
          favorite
            ? 'border-rose-200 bg-rose-50 text-rose-600'
            : 'border-slate-200 text-slate-400'
        }`}
      >
        {favorite ? '♥' : '♡'}
      </button>
    </div>
  )
}

export default function CustomerHomepage({
  token,
  services,
  selected,
  target,
  platform,
  onSelectService,
  onUseLink,
  locked,
}) {
  const [overview, setOverview] = useState(null)
  const [preferences, setPreferences] = useState(null)
  const [expanded, setExpanded] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [refresh, setRefresh] = useState(0)
  const [linkForm, setLinkForm] = useState(false)
  const [label, setLabel] = useState('')
  const [savedTarget, setSavedTarget] = useState('')
  const [savedPlatform, setSavedPlatform] = useState('')

  const alive = useRef(false)
  const mutationLock = useRef(false)
  const preferenceSequence = useRef(0)

  async function loadPreferences(signal) {
    const sequence = ++preferenceSequence.current

    const response = await customerService.preferences(signal)

    if (
      sameAccount() &&
      sequence === preferenceSequence.current &&
      !signal?.aborted
    ) {
      setPreferences(response?.data || null)
    }
  }


  function sameAccount() {
    return alive.current && getCustomerToken() === token
  }

  useEffect(() => {
    alive.current = true
    return () => {
      alive.current = false
    }
  }, [])

  useEffect(() => {
    const update = () => setRefresh(value => value + 1)

    window.addEventListener(
      'noscam-customer-updated',
      update,
    )

    return () => window.removeEventListener(
      'noscam-customer-updated',
      update,
    )
  }, [])

  useEffect(() => {
    const controller = new AbortController()
    let active = true

    customerService.homepage(controller.signal)
      .then(response => {
        if (active && sameAccount()) {
          setOverview(response?.data || null)
        }
      })
      .catch(err => {
        if (active && sameAccount()) {
          setError(err?.message || 'Không tải được tổng quan.')
        }
      })

    loadPreferences(controller.signal)
      .catch(err => {
        if (active && sameAccount()) {
          setError(err?.message || 'Không tải được dữ liệu cá nhân.')
        }
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [token, refresh])


  useEffect(() => {
    let active = true
    let controller

    const update = async () => {
      controller?.abort()
      controller = new AbortController()

      try {
        if (!active || !sameAccount()) return

        await loadPreferences(controller.signal)
      } catch {
        // Keep the last successful preferences.
      }
    }

    window.addEventListener(
      'noscam-customer-preferences-updated',
      update,
    )

    return () => {
      active = false
      controller?.abort()
      window.removeEventListener(
        'noscam-customer-preferences-updated',
        update,
      )
    }
  }, [token])

  const favorites = preferences?.favorites || []
  const recent = preferences?.recent_services || []
  const links = preferences?.saved_links || []

  const favoriteIds = new Set(
    favorites.map(item => String(item.id)),
  )

  const availableIds = new Set(
    services.map(item => String(item.id)),
  )

  async function mutate(action, message) {
    if (
      mutationLock.current ||
      !sameAccount() ||
      locked
    ) return false

    mutationLock.current = true
    preferenceSequence.current++
    setBusy(true)
    setError('')
    setNotice('')

    try {
      await action()

      if (!sameAccount()) return false

      await loadPreferences()

      if (!sameAccount()) return false
      setNotice(message)

      return true
    } catch (err) {
      if (sameAccount()) {
        setError(err?.message || 'Không thể lưu thay đổi.')
      }
      return false
    } finally {
      mutationLock.current = false
      if (sameAccount()) setBusy(false)
    }
  }

  function toggleFavorite(id) {
    const exists = favoriteIds.has(String(id))

    return mutate(
      () => exists
        ? customerService.unfavoriteService(id)
        : customerService.favoriteService(id),
      exists
        ? 'Đã bỏ dịch vụ yêu thích.'
        : 'Đã lưu dịch vụ yêu thích.',
    )
  }

  function selectService(id) {
    if (
      !sameAccount() ||
      locked ||
      !availableIds.has(String(id))
    ) return

    onSelectService(id)
  }

  function openLinkForm(useCurrent = false) {
    setLabel('')
    setSavedTarget(useCurrent ? String(target || '') : '')
    setSavedPlatform(useCurrent ? String(platform || '') : '')
    setLinkForm(true)
    setExpanded(true)
  }

  async function submitLink(event) {
    event.preventDefault()

    const ok = await mutate(
      () => customerService.saveCustomerLink({
        label: label.trim(),
        target: savedTarget.trim(),
        platform: savedPlatform || null,
      }),
      'Đã lưu link.',
    )

    if (ok) {
      setLinkForm(false)
      setLabel('')
      setSavedTarget('')
    }
  }

  function renderServices(items) {
    return items.map(item => (
      <ServiceRow
        key={item.id}
        item={item}
        favorite={favoriteIds.has(String(item.id))}
        available={availableIds.has(String(item.id))}
        busy={busy || locked || !preferences}
        onSelect={selectService}
        onFavorite={toggleFavorite}
      />
    ))
  }

  const active = overview?.active_orders

  const totalActive = active
    ? Number(active.social || 0)
      + Number(active.digital || 0)
      + Number(active.custom || 0)
    : null

  if (!token || getCustomerToken() !== token) return null

  return (
    <section
      data-customer-homepage
      className="my-3 rounded-2xl border border-blue-100 bg-blue-50/40 p-3 sm:p-4"
    >
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-sm font-extrabold text-slate-900 sm:text-base">
          Tiện ích của bạn
        </h2>

        <button
          type="button"
          aria-expanded={expanded}
          onClick={() => setExpanded(value => !value)}
          className={buttonClass}
        >
          {expanded ? 'Thu gọn' : 'Mở rộng'}
        </button>
      </div>

      <div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
        <Link
          to="/my-orders"
          className="rounded-xl border border-slate-200 bg-white p-3"
        >
          <div className="text-xs text-slate-500">
            Đơn chưa kết thúc
          </div>
          <div className="mt-1 text-lg font-black text-blue-700">
            {totalActive ?? '...'}
          </div>
        </Link>

        <Link
          to="/spending"
          className="rounded-xl border border-slate-200 bg-white p-3"
        >
          <div className="text-xs text-slate-500">
            Thống kê
          </div>
          <div className="mt-1 text-sm font-bold text-blue-700">
            Chi tiêu
          </div>
        </Link>

        <button
          type="button"
          onClick={() => setExpanded(true)}
          className="rounded-xl border border-slate-200 bg-white p-3 text-left"
        >
          <div className="text-xs text-slate-500">
            Yêu thích
          </div>
          <div className="mt-1 text-sm font-bold text-rose-600">
            {preferences ? favorites.length : '...'} dịch vụ
          </div>
        </button>

        <button
          type="button"
          onClick={() => openLinkForm()}
          className="rounded-xl border border-slate-200 bg-white p-3 text-left"
        >
          <div className="text-xs text-slate-500">
            Link đã lưu
          </div>
          <div className="mt-1 text-sm font-bold text-blue-700">
            + Thêm link
          </div>
        </button>
      </div>

      {selected && (
        <div className="mt-3 flex flex-wrap gap-2">
          <button
            type="button"
            disabled={busy || locked || !preferences}
            onClick={() => toggleFavorite(selected.id)}
            className={buttonClass}
          >
            {favoriteIds.has(String(selected.id))
              ? '♥ Bỏ yêu thích dịch vụ đang chọn'
              : '♡ Lưu dịch vụ đang chọn'}
          </button>

          {target?.trim() && (
            <button
              type="button"
              disabled={busy || locked}
              onClick={() => openLinkForm(true)}
              className={buttonClass}
            >
              Lưu link đang nhập
            </button>
          )}
        </div>
      )}

      {error && (
        <div role="alert" className="mt-3 text-xs text-red-700">
          {error}
          <button
            type="button"
            onClick={() => {
              setError('')
              setRefresh(value => value + 1)
            }}
            className="ml-2 font-bold underline"
          >
            Thử lại
          </button>
        </div>
      )}

      {notice && (
        <p role="status" className="mt-3 text-xs text-emerald-700">
          {notice}
        </p>
      )}

      {expanded && (
        <div className="mt-3 grid min-w-0 gap-3 lg:grid-cols-2">
          <Panel title="Dịch vụ yêu thích">
            {!preferences
              ? <Empty>Đang tải...</Empty>
              : favorites.length
                ? renderServices(favorites)
                : <Empty>Chưa có dịch vụ yêu thích.</Empty>}
          </Panel>

          <Panel title="Dịch vụ thường sử dụng">
            {!overview
              ? <Empty>Đang tải...</Empty>
              : overview.frequent_services?.length
                ? renderServices(overview.frequent_services)
                : <Empty>Chưa có lịch sử sử dụng dịch vụ.</Empty>}
          </Panel>

          <Panel
            title="Dịch vụ đã xem gần đây"
            action={recent.length > 0 && (
              <button
                type="button"
                disabled={busy || locked}
                onClick={() => mutate(
                  () => customerService.clearRecentServices(),
                  'Đã xóa lịch sử xem.',
                )}
                className={buttonClass}
              >
                Xóa lịch sử
              </button>
            )}
          >
            {!preferences
              ? <Empty>Đang tải...</Empty>
              : recent.length
                ? renderServices(recent)
                : <Empty>Chưa có dịch vụ xem gần đây.</Empty>}
          </Panel>

          <Panel title="Link thường sử dụng">
            {linkForm && (
              <form
                onSubmit={submitLink}
                className="mb-3 space-y-2 rounded-xl bg-slate-50 p-3"
              >
                <label className="block text-xs font-semibold">
                  Tên gợi nhớ
                  <input
                    required
                    maxLength={100}
                    value={label}
                    onChange={e => setLabel(e.target.value)}
                    className={inputClass}
                    placeholder="Instagram cá nhân"
                  />
                </label>

                <label className="block text-xs font-semibold">
                  Link hoặc tên tài khoản
                  <input
                    required
                    maxLength={2000}
                    value={savedTarget}
                    onChange={e => setSavedTarget(e.target.value)}
                    className={inputClass}
                  />
                </label>

                <label className="block text-xs font-semibold">
                  Nền tảng
                  <select
                    value={savedPlatform}
                    onChange={e => setSavedPlatform(e.target.value)}
                    className={inputClass}
                  >
                    <option value="">Không phân loại</option>
                    {[...new Set([
                      ...services.map(item => item.platform),
                      savedPlatform,
                    ].filter(Boolean))].map(value => (
                      <option key={value} value={value}>
                        {value}
                      </option>
                    ))}
                  </select>
                </label>

                <div className="flex gap-2">
                  <button
                    disabled={busy || locked}
                    type="submit"
                    className="rounded-lg bg-blue-600 px-4 py-2 text-xs font-bold text-white disabled:opacity-50"
                  >
                    Lưu link
                  </button>

                  <button
                    type="button"
                    onClick={() => setLinkForm(false)}
                    className={buttonClass}
                  >
                    Đóng
                  </button>
                </div>
              </form>
            )}

            {!preferences
              ? <Empty>Đang tải...</Empty>
              : !links.length
                ? <Empty>Chưa có link đã lưu.</Empty>
                : links.map(item => (
                  <div
                    key={item.id}
                    className="border-b border-slate-100 py-3 last:border-0"
                  >
                    <div className="break-words text-sm font-bold">
                      {item.label}
                    </div>

                    <div className="mt-1 break-all text-xs text-slate-500">
                      {item.target}
                    </div>

                    <div className="mt-2 flex flex-wrap gap-2">
                      <button
                        type="button"
                        disabled={
                          locked ||
                          busy ||
                          !selected ||
                          Boolean(
                            item.platform &&
                            item.platform !== platform
                          )
                        }
                        onClick={() => {
                          if (sameAccount()) {
                            onUseLink(item.target)
                          }
                        }}
                        className={buttonClass}
                      >
                        Dùng link
                      </button>

                      <button
                        type="button"
                        disabled={busy || locked}
                        onClick={() => mutate(
                          () => customerService.deleteCustomerLink(item.id),
                          'Đã xóa link.',
                        )}
                        className={buttonClass}
                      >
                        Xóa
                      </button>
                    </div>
                  </div>
                ))}
          </Panel>

          <Panel
            title="Đơn hàng gần đây"
            action={
              <Link
                to="/my-orders"
                className="text-xs font-bold text-blue-600"
              >
                Xem tất cả
              </Link>
            }
          >
            {!overview
              ? <Empty>Đang tải...</Empty>
              : !overview.recent_social_orders?.length
                ? <Empty>Chưa có đơn hàng.</Empty>
                : overview.recent_social_orders.map(order => (
                  <Link
                    key={order.id}
                    to={`/my-orders?order=${order.id}`}
                    className="block border-b border-slate-100 py-3 last:border-0"
                  >
                    <div className="flex flex-wrap justify-between gap-2">
                      <span className="text-sm font-bold text-blue-700">
                        {order.code}
                      </span>
                      <span className="text-xs text-slate-500">
                        {statusLabels[order.status] || order.status}
                      </span>
                    </div>

                    <div className="mt-1 break-words text-xs text-slate-600">
                      {order.service_name || 'Dịch vụ mạng xã hội'}
                    </div>
                  </Link>
                ))}
          </Panel>
        </div>
      )}
    </section>
  )
}
