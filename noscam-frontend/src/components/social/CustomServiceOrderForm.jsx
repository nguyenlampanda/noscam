import { FeatureUnavailable, useFeatureAvailability } from '../PublicWebsiteFeatures'
import ScrollableList from '../ui/ScrollableList'
import PlatformIcon from './PlatformIcon'
import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import customerService from '../../services/customerService'

const money = value =>
  Number(value || 0).toLocaleString('vi-VN', {
    maximumFractionDigits: 4,
  }) + 'đ'

const inputClass =
  'w-full rounded-2xl border border-slate-200 bg-white px-4 py-4 outline-none transition focus:border-blue-500 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400'

function normalizePhone(raw) {
  const cleaned = String(raw || '').trim().replace(/[\s().-]+/g, '')
  const match = cleaned.match(/^(?:0|\+?84)([35789]\d{8})$/)
  return match ? `0${match[1]}` : ''
}

export default function CustomServiceOrderForm({
  platform,
  services,
  loading,
  loadError,
  balance,
  onBalanceChange,
}) {
  const customAvailability = useFeatureAvailability('custom')
  const [selectedId, setSelectedId] = useState('')
  const [target, setTarget] = useState('')
  const [quantity, setQuantity] = useState('1')
  const [recipientConsent, setRecipientConsent] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [confirming, setConfirming] = useState(false)

  const lock = useRef(false)
  const pending = useRef(null)

  const isNews = platform === 'news'
  const isSms = platform === 'sms'
  const isFixedOne = isNews || isSms

  const available = services.filter(
    service => service.platform === platform
  )

  const selected = available.find(
    service => String(service.id) === selectedId
  )

  const numericQuantity = isFixedOne ? 1 : Number(quantity)

  const total = selected
    ? Number(selected.sell_price) * numericQuantity
    : 0

  const validQuantity =
    selected &&
    Number.isInteger(numericQuantity) &&
    numericQuantity >= Number(selected.min_quantity) &&
    numericQuantity <= Number(selected.max_quantity)

  const insufficient =
    balance !== null && total > balance

  useEffect(() => {
    setConfirming(false)
  }, [selectedId, target, quantity, recipientConsent])

  useEffect(() => {
    setSelectedId('')
    setTarget('')
    setQuantity('1')
    setRecipientConsent(false)
    setError('')
    setNotice('')
    setConfirming(false)
  }, [platform])

  function chooseService(value) {
    const service = available.find(
      item => String(item.id) === value
    )

    setSelectedId(value)
    setQuantity(
      isFixedOne ? '1' : String(service?.min_quantity || 1)
    )
    setError('')
    setNotice('')
  }

  async function refreshWalletBalance() {
    try {
      const wallet = await customerService.wallet()
      const raw = wallet?.data?.balance
      const amount = Number(raw)

      onBalanceChange(
        raw !== null &&
        raw !== undefined &&
        raw !== '' &&
        Number.isFinite(amount)
          ? amount
          : null
      )
    } catch {
      onBalanceChange(null)
    }
  }

  async function submitDirect(orderQty, consentFlag) {
    if (customAvailability.blocked) {
      setError(customAvailability.message)
      return
    }
    if (!selected || lock.current) return

    lock.current = true
    setBusy(true)
    setError('')
    setNotice('')

    const phone = normalizePhone(target)
    const fingerprint = JSON.stringify([
      selected.id,
      phone,
      orderQty,
      consentFlag,
    ])

    const storageKey = 'noscam-custom-pending-order'

    try {
      let previous = pending.current

      try {
        previous = previous || JSON.parse(
          sessionStorage.getItem(storageKey) || 'null'
        )
      } catch {
        // Storage may be unavailable.
      }

      const key = previous?.fingerprint === fingerprint
        ? previous.key
        : crypto.randomUUID()

      pending.current = { fingerprint, key }

      try {
        sessionStorage.setItem(
          storageKey,
          JSON.stringify(pending.current)
        )
      } catch {
        // Keep in-memory idempotency key.
      }

      const payload = {
        service_id: selected.id,
        target: phone,
        quantity: orderQty,
        idempotency_key: key,
      }

      if (isSms) {
        payload.recipient_consent = consentFlag
      }

      const response = await customerService.createCustomOrder(payload)

      pending.current = null

      try {
        sessionStorage.removeItem(storageKey)
      } catch {
        // Storage may be unavailable.
      }

      setConfirming(false)
      setNotice(
        response?.message ||
          (response?.data?.code
            ? `Đặt đơn thành công: ${response.data.code}`
            : 'Đặt đơn thành công.')
      )

      setTarget('')
      if (isSms) {
        setRecipientConsent(false)
      }

      window.dispatchEvent(
        new Event('noscam-customer-updated')
      )

      await refreshWalletBalance()
    } catch (err) {
      setError(err.message || 'Không tạo được đơn hàng.')
      setConfirming(false)
    } finally {
      lock.current = false
      setBusy(false)
    }
  }

  async function handlePrimaryAction() {
    if (customAvailability.blocked) {
      setError(customAvailability.message)
      return
    }
    setError('')
    setNotice('')

    if (busy || lock.current) return

    if (!selected) {
      setError(isNews ? 'Vui lòng chọn báo.' : 'Vui lòng chọn gói SMS.')
      return
    }

    const phone = normalizePhone(target)

    if (!phone) {
      setError(
        isNews
          ? 'Vui lòng nhập số điện thoại / Zalo hợp lệ.'
          : 'Vui lòng nhập số điện thoại người nhận hợp lệ.'
      )
      return
    }

    if (isSms && !recipientConsent) {
      setError('Vui lòng tick xác nhận người nhận đã đồng ý nhận tin nhắn.')
      return
    }

    if (!validQuantity || !Number.isFinite(total) || total <= 0) {
      setError('Thông tin dịch vụ không hợp lệ.')
      return
    }

    if (balance === null) {
      setError('Chưa kiểm tra được số dư ví.')
      return
    }

    if (insufficient) {
      setError('Số dư ví không đủ.')
      return
    }

    // SMS creates a pending order without immediate wallet debit and skips confirmation popup.
    if (isSms) {
      await submitDirect(1, true)
      return
    }

    setConfirming(true)
  }

  return (
    <div className="space-y-5" id="chon-loai-dich-vu">
      <div>
        <label className="mb-2 block text-sm font-black text-slate-700">
          {isNews ? '2. Chọn báo' : '2. Chọn dịch vụ SMS'}
        </label>

        {loading ? (
          <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-sm text-slate-500">
            Đang tải dịch vụ...
          </div>
        ) : available.length === 0 ? (
          <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-sm text-slate-500">
            Chưa có dịch vụ khả dụng.
          </div>
        ) : (
          <div className="space-y-2 rounded-2xl border border-slate-200 bg-slate-50/50 p-3">
            <p className="px-1 pb-1 text-xs font-medium text-slate-500">
              Chọn một dịch vụ để tiếp tục đặt hàng.
            </p>

            <ScrollableList
              key={JSON.stringify(available.map(item => item.id))}
            >
              {available.map(item => {
                const active = selectedId === String(item.id)

                return (
                  <button
                    type="button"
                    key={item.id}
                    disabled={busy || loading || Boolean(loadError)}
                    aria-pressed={active}
                    onClick={() => chooseService(String(item.id))}
                    className={`group flex w-full min-w-0 flex-wrap items-start gap-x-3 gap-y-2 rounded-xl border p-3 text-left transition-all duration-200 disabled:cursor-not-allowed disabled:opacity-50 ${
                      active
                        ? 'border-blue-400 bg-blue-50 ring-1 ring-blue-200'
                        : 'border-slate-200 bg-white hover:border-blue-100 hover:bg-blue-50/50'
                    }`}
                  >
                    <span className={`mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${
                      active ? 'bg-blue-100' : 'bg-slate-50'
                    }`}>
                      <PlatformIcon
                        platform={item.platform}
                        className="h-5 w-5"
                      />
                    </span>

                    <div className="min-w-0 flex-1 basis-[calc(100%-3.25rem)] sm:basis-auto">
                      <div className={`break-words text-sm font-black leading-5 ${
                        active ? 'text-blue-700' : 'text-slate-900'
                      }`}>
                        {item.name}
                      </div>

                      {isNews && item.website_domain && (
                        <div className="mt-1 break-all text-xs font-semibold text-blue-600">
                          {item.website_domain}
                        </div>
                      )}

                      <div className="mt-1 flex flex-wrap items-center gap-2 text-[11px] font-semibold text-slate-400">
                        {isFixedOne ? (
                          <span className="rounded-md bg-slate-100 px-2 py-1">
                            {isNews ? '1 bài / đơn' : '1 gói / đơn'}
                          </span>
                        ) : (
                          <>
                            <span className="rounded-md bg-slate-100 px-2 py-1">
                              Min {Number(item.min_quantity).toLocaleString('vi-VN')}
                            </span>

                            <span className="rounded-md bg-slate-100 px-2 py-1">
                              Max {Number(item.max_quantity).toLocaleString('vi-VN')}
                            </span>
                          </>
                        )}
                      </div>
                    </div>

                    <div className="ml-auto flex w-full items-center justify-end gap-2 border-t border-slate-100 pt-2 text-right sm:ml-3 sm:block sm:w-auto sm:border-0 sm:pt-0">
                      <div className="text-sm font-black text-blue-600">
                        {money(item.sell_price)}
                      </div>

                      <div className="text-[11px] font-medium text-slate-400">
                        / {isNews ? 'bài' : 'gói'}
                      </div>

                      {active && (
                        <span className="mt-2 ml-auto flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[10px] font-black text-white">
                          ✓
                        </span>
                      )}
                    </div>
                  </button>
                )
              })}
            </ScrollableList>
          </div>
        )}
      </div>

      {loadError && (
        <div className="rounded-xl bg-red-50 p-3 text-sm text-red-700">
          {loadError}
        </div>
      )}

      {selected?.description && (
        <div className="whitespace-pre-wrap rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm leading-6 text-blue-900">
          {selected.description}
        </div>
      )}

      <div>
        <label className="mb-2 block text-sm font-black text-slate-700">
          {isNews
            ? '3. Số điện thoại / Zalo liên hệ'
            : '3. Số điện thoại người nhận'}
        </label>

        <input
          type="tel"
          inputMode="tel"
          autoComplete="off"
          maxLength={30}
          className={inputClass}
          placeholder="Nhập số điện thoại"
          value={target}
          disabled={busy || !selected}
          onChange={e => setTarget(e.target.value)}
        />
      </div>

      <div>
        <label className="mb-2 block text-sm font-black text-slate-700">
          4. Số lượng
        </label>

        <input
          type="number"
          className={inputClass}
          value={isFixedOne ? '1' : quantity}
          min={isFixedOne ? 1 : selected?.min_quantity || 1}
          max={isFixedOne ? 1 : selected?.max_quantity || 1}
          readOnly={isFixedOne}
          disabled={busy || !selected}
          step={1}
          onChange={e => {
            if (isFixedOne || !selected) return
            const value = e.target.value

            if (value === '') {
              setQuantity('')
              return
            }

            const number = Number(value)

            if (Number.isInteger(number) && number >= 0) {
              setQuantity(String(
                Math.min(number, Number(selected.max_quantity))
              ))
            }
          }}
          onBlur={() => {
            if (!isFixedOne && selected) {
              setQuantity(String(
                Math.max(
                  Number(selected.min_quantity),
                  Math.min(
                    Number(selected.max_quantity),
                    Number(quantity) || 0
                  )
                )
              ))
            }
          }}
        />

        <p className="mt-2 text-xs text-slate-500">
          {isNews
            ? 'Số lượng cố định: 1 bài / đơn hàng.'
            : isSms
              ? 'Số lượng cố định: 1 gói / đơn hàng.'
              : selected
                ? `Tối thiểu ${selected.min_quantity} — Tối đa ${selected.max_quantity}`
                : 'Vui lòng chọn dịch vụ.'}
        </p>
      </div>

      {isSms && (
        <label className="flex cursor-pointer items-start gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700">
          <input
            type="checkbox"
            checked={recipientConsent}
            disabled={busy || !selected}
            onChange={e => setRecipientConsent(e.target.checked)}
            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
          />
          <span>
            Tôi xác nhận <strong>người nhận đã đồng ý</strong> nhận tin nhắn và tôi chịu trách nhiệm về nội dung gửi. Đơn sẽ ở trạng thái chờ xử lý và <strong>ví chỉ bị trừ khi admin xác minh &amp; kích hoạt</strong>.
          </span>
        </label>
      )}

      <div className="space-y-3 rounded-2xl border border-slate-200 bg-slate-50 p-4">
        <div className="flex justify-between gap-3 text-sm">
          <span className="text-slate-500">Đơn giá</span>
          <strong>{money(selected?.sell_price)}</strong>
        </div>

        <div className="flex justify-between gap-3 text-sm">
          <span className="text-slate-500">Số dư ví</span>
          <strong>
            {balance === null ? 'Chưa xác định' : money(balance)}
          </strong>
        </div>

        <div className="flex items-center justify-between gap-3 border-t border-slate-200 pt-3">
          <span className="font-black">
            {isSms ? 'Giá trị gói (trừ khi kích hoạt)' : 'Tổng thanh toán'}
          </span>

          <strong className="text-xl text-blue-600">
            {money(validQuantity ? total : 0)}
          </strong>
        </div>
      </div>

      {isSms && (
        <div className="rounded-xl border border-blue-200 bg-blue-50 p-3 text-xs leading-5 text-blue-800">
          Đơn SMS tạo ở trạng thái <strong>Chờ xử lý</strong>, chưa trừ ví ngay. Sau khi admin xác minh người nhận đồng ý và kích hoạt đơn, hệ thống mới trừ ví.
        </div>
      )}

      {insufficient && (
        <div className="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">
          Số dư không đủ.{' '}
          <Link to="/wallet" className="font-bold underline">
            Nạp thêm tiền
          </Link>
        </div>
      )}

      {error && (
        <div role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700">
          {error}
        </div>
      )}

      {notice && (
        <div role="status" className="rounded-xl bg-green-50 p-3 text-sm font-bold text-green-700">
          {notice}
        </div>
      )}

      {confirming && isNews ? (
        <div className="space-y-3 rounded-2xl border border-blue-200 bg-blue-50 p-4">
          <div className="font-black text-blue-900">
            Xác nhận đặt đơn
          </div>

          <div className="space-y-1 text-sm">
            <p>Dịch vụ: {selected?.name}</p>
            <p>Liên hệ: {target}</p>
            <p>Số lượng: 1</p>
            <p>Thanh toán: {money(total)}</p>
          </div>

          <FeatureUnavailable feature="custom" />
          <div className="grid grid-cols-2 gap-2">
            <button
              type="button"
              disabled={busy}
              onClick={() => setConfirming(false)}
              className="rounded-xl border bg-white p-3 font-bold"
            >
              Hủy
            </button>

            <button
              type="button"
              disabled={busy || customAvailability.blocked}
              onClick={() => submitDirect(1, false)}
              className="rounded-xl bg-blue-600 p-3 font-bold text-white disabled:opacity-50"
            >
              {busy ? 'Đang xử lý...' : 'Xác nhận'}
            </button>
          </div>
        </div>
      ) : (
        <>
        <FeatureUnavailable feature="custom" />
        <button
          type="button"
          disabled={
            customAvailability.blocked ||
            busy ||
            !selected ||
            !validQuantity ||
            insufficient ||
            balance === null ||
            (isSms && !recipientConsent)
          }
          onClick={handlePrimaryAction}
          className="w-full rounded-2xl bg-blue-600 px-4 py-4 font-black text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
        >
          {busy ? 'Đang xử lý...' : 'Đặt đơn ngay'}
        </button>
        </>
      )}
    </div>
  )
}
