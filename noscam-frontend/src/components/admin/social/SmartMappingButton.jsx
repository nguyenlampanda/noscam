import React, {
  useEffect,
  useId,
  useRef,
  useState,
} from 'react'

import { adminService } from '../../../services/adminService'
import './SmartMappingCompact.css'

const formatMoney = (value) =>
  `${Number(value || 0).toLocaleString('vi-VN')}đ`

const formatNumber = (value) =>
  Number(value || 0).toLocaleString('vi-VN')

const defaultLoad = (id) =>
  adminService.getSmartMappingSuggestions(id)

export default function SmartMappingButton({
  item,
  loadSuggestions = defaultLoad,
  buttonLabel = 'Tìm dịch vụ tương tự',
  onChanged,
}) {
  const dialogRef = useRef(null)
  const requestRef = useRef(0)
  const headingId = useId()

  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [results, setResults] = useState([])
  const [rule, setRule] = useState(null)
  const [approving, setApproving] = useState(false)
  const [approvalMessage, setApprovalMessage] = useState('')
  const [prices, setPrices] = useState({})
  const [ranges, setRanges] = useState({})

  function selectedRange(result) {
    const saved = Number(rule?.backup_source_id) === Number(result.id)
      ? rule?.manual_limits?.backup : null
    return {
      min: ranges[result.id]?.min ?? String(saved?.min_quantity ?? result.known_min_quantity ?? ''),
      max: ranges[result.id]?.max ?? String(saved?.max_quantity ?? result.known_max_quantity ?? ''),
    }
  }

  function changeRange(result, key, value) {
    setRanges(previous => ({
      ...previous, [result.id]: {...selectedRange(result), ...previous[result.id], [key]: value},
    }))
  }

  function validRange(result) {
    const {min, max} = selectedRange(result)
    const a = Number(min), b = Number(max)
    return /^\d+$/.test(min) && /^\d+$/.test(max) &&
      Number.isSafeInteger(a) && Number.isSafeInteger(b) &&
      a >= 1 && b >= a && b <= 100000000 &&
      (result.known_min_quantity == null || a >= Number(result.known_min_quantity)) &&
      (result.known_max_quantity == null || b <= Number(result.known_max_quantity))
  }

  function suggestedPrice(result) {
    const value = result.suggested_sell_per_1000
    if (value != null && Number.isFinite(Number(value))) {
      return Number(value)
    }

    return Math.round((
      Number(result.cost_per_1000) +
      Number(result.sell_per_1000) -
      Number(result.old_cost_per_1000)
    ) * 10000) / 10000
  }

  function selectedPrice(result) {
    const saved = Number(rule?.backup_source_id) === Number(result.id) ? rule?.pricing?.backup_sell_price_per_1000 : null
    return prices[result.id] ?? String(saved ?? suggestedPrice(result))
  }

  function validPrice(result) {
    const raw = String(selectedPrice(result))
    const price = Number(raw)

    return /^\d+(\.\d{1,4})?$/.test(raw) &&
      Number.isFinite(price) &&
      price <= 99999999999 &&
      Math.round((price - Number(result.cost_per_1000)) * 10000) > 0
  }

  useEffect(() => {
    return () => {
      requestRef.current += 1
    }
  }, [])

  function close() {
    requestRef.current += 1
    dialogRef.current?.close()
  }

  async function open() {
    if (!dialogRef.current) return

    if (!dialogRef.current.open) {
      dialogRef.current.showModal()
    }

    const requestId = ++requestRef.current

    setLoading(true)
    setError('')
    setResults([])
    setPrices({})
    setRanges({})
    setRule(null)
    setApprovalMessage('')
    setApproving(false)

    try {
      const response = await loadSuggestions(item.id)

      const list =
        response?.data?.data ??
        response?.data ??
        response

      if (!Array.isArray(list)) {
        throw new Error('Dữ liệu đề xuất không hợp lệ.')
      }

      if (requestId === requestRef.current) {
        setResults(list)
        setRule(response?.data?.rule ?? response?.rule ?? null)
      }
    } catch (err) {
      if (requestId === requestRef.current) {
        setError(
          err?.data?.message ||
          err?.message ||
          'Không tải được danh sách đề xuất.',
        )
      }
    } finally {
      if (requestId === requestRef.current) {
        setLoading(false)
      }
    }
  }

  async function approve(result) {
    if (
      !result.manual_limits_token ||
      !validPrice(result) || !validRange(result) ||
      approving ||
      Number(rule?.enabled) === 1
    ) return

    const range = selectedRange(result)
    const price = Number(selectedPrice(result))

    if (!window.confirm(
      `Duyệt ${result.provider_service_name} với giá bán ${formatMoney(price)}/1.000? Min/Max: ${range.min}–${range.max}. Chưa bật tự động.`
    )) return

    const requestId = requestRef.current

    setApproving(true)
    setApprovalMessage('')

    try {
      const response = await adminService.approveSmartMapping(
        item.id,
        {
          backup_source_id: result.id,
          approval_token: result.manual_limits_token,
          backup_min_quantity: Number(range.min),
          backup_max_quantity: Number(range.max),
          backup_sell_price_per_1000: price,
        },
      )

      onChanged?.()

      if (requestId === requestRef.current) {
        setRule(response?.data?.data ?? response?.data ?? response)
        setApprovalMessage(
          'Đã lưu server, giá bán và Min/Max. Chưa bật tự động.',
        )
      }
    } catch (err) {
      if (requestId === requestRef.current) {
        setApprovalMessage(
          err?.data?.message ||
          err?.message ||
          'Không lưu được cấu hình. Vui lòng tải lại đề xuất.',
        )
      }
    } finally {
      if (requestId === requestRef.current) {
        setApproving(false)
      }
    }
  }

  async function toggleAutomation() {
    if (!rule || approving) return

    const next = Number(rule.enabled) !== 1

    if (next && !window.confirm(
      rule.pricing?.version === 2
        ? `Bật tự động? Khi dùng server dự phòng, giá bán là ${formatMoney(rule.pricing.backup_sell_price_per_1000)}/1.000. Khi khôi phục server gốc, giá trở về ${formatMoney(rule.pricing.original_sell_price_per_1000)}/1.000.`
        : 'Bật cấu hình dự phòng cũ với giá bán không đổi?',
    )) return

    const requestId = requestRef.current

    setApproving(true)
    setApprovalMessage('')

    try {
      const response = await adminService.setSmartMappingEnabled(
        item.id,
        next,
      )

      onChanged?.()

      if (requestId === requestRef.current) {
        setRule(response?.data?.data ?? response?.data ?? response)
        setApprovalMessage(
          next
            ? 'Đã bật Smart Mapping và Auto Restore.'
            : 'Đã tắt chuyển nguồn tự động.',
        )
      }
    } catch (err) {
      if (requestId === requestRef.current) {
        setApprovalMessage(
          err?.data?.message ||
          err?.message ||
          'Không cập nhật được cấu hình.',
        )
      }
    } finally {
      if (requestId === requestRef.current) {
        setApproving(false)
      }
    }
  }

  return (
    <>
      <button
        type="button"
        onClick={open}
        className="sm-ui-open"
      >
        {buttonLabel}
      </button>

      <dialog
        ref={dialogRef}
        aria-labelledby={headingId}
        onClose={() => {
          requestRef.current += 1
          setLoading(false)
        }}
        className="sm-ui-dialog"
      >
        <div className="sm-ui-dialog-header">
          <div className="min-w-0">
            <h2
              id={headingId}
              className="text-base font-black"
            >
              Dịch vụ tương tự
            </h2>

            <p className="mt-1 break-words text-xs text-slate-500">
              Chỉ tìm trong {item.provider?.name || 'provider hiện tại'}
            </p>
          </div>

          <button
            type="button"
            onClick={close}
            className="shrink-0 rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
          >
            Đóng
          </button>
        </div>

        <div className="sm-ui-body">
          <section className="sm-ui-origin">
            <div className="text-xs font-semibold text-slate-500">
              Server đang mapping
            </div>

            <div className="mt-1 break-words text-sm font-bold">
              {item.provider_service_name}
            </div>

            <div className="mt-1 text-xs text-slate-500">
              ID: {item.provider_service_id}
            </div>

            <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
              <div>
                <div className="text-xs text-slate-500">
                  Giá vốn / 1.000
                </div>

                <div className="text-sm font-black">
                  {formatMoney(item.cost_price_vnd)}
                </div>
              </div>

              <div>
                <div className="text-xs text-slate-500">
                  Giá bán / 1.000
                </div>

                <div className="text-sm font-black text-emerald-700">
                  {formatMoney(item.service?.sell_price_per_1000)}
                </div>
              </div>
            </div>
          </section>

          {item.service?.name && (
            <section className="sm-ui-sales-copy">
              <h3 className="text-xs font-bold text-slate-700">
                Nội dung bán hàng hiện tại
              </h3>
              <p className="mt-1 break-words text-sm font-semibold">
                {item.service.name}
              </p>
              {item.service.description && (
                <p className="mt-2 whitespace-pre-wrap break-words text-xs text-slate-600">
                  {item.service.description}
                </p>
              )}

            </section>
          )}

          {rule && (
            <div className="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs leading-relaxed">
              <div className="font-bold">Cấu hình dự phòng</div>
              <div className="mt-1">
                {Number(rule.enabled) === 1
                  ? 'Đã bật tự động'
                  : 'Đã lưu — chưa bật tự động'}
              </div>

              {rule.pricing?.version === 2 && (
                <div className="mt-3 grid grid-cols-2 gap-2">
                  <div>
                    <p className="text-slate-500">Giá bán gốc</p>
                    <p className="font-bold">
                      {formatMoney(rule.pricing.original_sell_price_per_1000)}
                    </p>
                  </div>
                  <div>
                    <p className="text-slate-500">Giá dự phòng đã duyệt</p>
                    <p className="font-bold">
                      {formatMoney(rule.pricing.backup_sell_price_per_1000)}
                    </p>
                  </div>
                  <div>
                    <p className="text-slate-500">Lãi gộp gốc</p>
                    <p className="font-bold">
                      {formatMoney(rule.pricing.original_margin_per_1000)}
                    </p>
                  </div>
                  <div>
                    <p className="text-slate-500">Lãi gộp đã duyệt</p>
                    <p className="font-bold">
                      {formatMoney(rule.pricing.approved_margin_per_1000)}
                    </p>
                  </div>
                </div>
              )}


              {rule.manual_limits?.backup && (
                <p className="mt-3 rounded-lg bg-slate-100 p-3 text-sm font-bold">
                  Min/Max đã duyệt: {formatNumber(rule.manual_limits.backup.min_quantity)} – {formatNumber(rule.manual_limits.backup.max_quantity)}
                </p>
              )}

              {Number(rule.primary_source_id) === Number(item.id) && (
                <button
                  type="button"
                  onClick={toggleAutomation}
                  disabled={approving}
                  className="mt-3 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-slate-700 disabled:opacity-50"
                >
                  {Number(rule.enabled) === 1
                    ? 'Tắt chuyển nguồn tự động'
                    : 'Bật chuyển nguồn tự động'}
                </button>
              )}
            </div>
          )}

          {approvalMessage && (
            <div
              role="status"
              className="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm"
            >
              {approvalMessage}
            </div>
          )}

          {loading && (
            <div
              role="status"
              className="py-10 text-center text-sm text-slate-500"
            >
              Đang tìm dịch vụ tương tự...
            </div>
          )}

          {!loading && error && (
            <div
              role="alert"
              className="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700"
            >
              {error}

              <button
                type="button"
                onClick={open}
                className="mt-3 block rounded-lg border border-red-200 bg-white px-3 py-2 text-xs font-bold"
              >
                Thử lại
              </button>
            </div>
          )}

          {!loading && !error && results.length === 0 && (
            <div className="rounded-xl border border-slate-200 p-5 text-center">
              <div className="text-sm font-bold">
                Không tìm thấy dịch vụ phù hợp
              </div>

              <p className="mt-2 text-xs text-slate-500">
                Hệ thống không đề xuất server khác provider
                hoặc server không tương thích.
              </p>
            </div>
          )}

          {!loading && !error && results.length > 0 && (
            <>
              <div className="flex items-center justify-between gap-2">
                <h3 className="text-sm font-black">
                  {results.length} đề xuất
                </h3>

                <span className="text-xs text-slate-500">
                  {results.filter(r => r.manual_limits_token).length} có thể duyệt
                </span>
              </div>

              <div className="sm-ui-candidates">
                {results.map((result) => (
                  <article
                    key={result.id}
                    className="sm-ui-candidate"
                    data-tone={Number(rule?.backup_source_id) === Number(result.id) ? 'saved' : result.manual_limits_token ? 'eligible' : 'blocked'}
                  >
                    <div className="sm-ui-candidate-header">
                      <div className="min-w-0">
                        <div className="break-words text-base font-black text-slate-950">
                          {result.provider_service_name}
                        </div>

                        <div className="mt-1 text-xs text-slate-500">
                          ID: {result.provider_service_id}
                        </div>
                        <span className="sm-ui-candidate-status">
                          {Number(rule?.backup_source_id) === Number(result.id)
                            ? 'Đã lưu dự phòng'
                            : result.manual_limits_token ? 'Có thể duyệt' : 'Cần xác minh'}
                        </span>
                      </div>

                      <div className="shrink-0 text-right">
                        <div className="text-base font-black text-slate-900">
                          {result.score}/100
                        </div>

                        <div className="text-xs text-slate-500">
                          Điểm tương đồng
                        </div>
                      </div>
                    </div>

                    <div className="sm-ui-metrics">
                      <div>
                        <div className="text-xs text-slate-500">
                          Giá vốn mới / 1.000
                        </div>

                        <div className="break-words text-sm font-black">
                          {formatMoney(result.cost_per_1000)}
                        </div>
                      </div>

                      <div>
                        <div className="text-xs text-slate-500">
                          Giá bán đề xuất
                        </div>

                        <div className="break-words text-sm font-black">
                          {formatMoney(suggestedPrice(result))}
                        </div>
                      </div>

                      <div>
                        <div className="text-xs text-slate-500">
                          Lãi gộp / 1.000
                        </div>

                        <div
                          className={`break-words text-sm font-black ${
                            Number(selectedPrice(result)) - Number(result.cost_per_1000) > 0
                              ? 'text-emerald-700'
                              : 'text-red-600'
                          }`}
                        >
                          {formatMoney(Number(selectedPrice(result)) - Number(result.cost_per_1000))}
                        </div>
                      </div>
                    </div>

                    <div className="sm-ui-price-editor">
                      <p className="text-xs text-slate-600">
                        {result.mapped_service_id
                          ? `Đang mapping: ${result.mapped_service_name || result.mapped_service_id}. Không chuyển quyền sở hữu mapping này.`
                          : 'Server chưa được mapping.'}
                      </p>

                      <label className="block text-xs font-bold text-slate-700">
                        Giá bán dự phòng / 1.000 (VND)
                        <input
                          type="number"
                          min="0"
                          step="0.0001"
                          max="99999999999"
                          value={selectedPrice(result)}
                          disabled={approving || Number(rule?.enabled) === 1}
                          onChange={event => setPrices(previous => ({
                            ...previous,
                            [result.id]: event.target.value,
                          }))}
                          className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        />
                      </label>

                      <button
                        type="button"
                        disabled={approving || Number(rule?.enabled) === 1}
                        onClick={() => setPrices(previous => ({
                          ...previous,
                          [result.id]: String(suggestedPrice(result)),
                        }))}
                        className="text-xs font-semibold text-slate-600 underline"
                      >
                        Dùng lại giá đề xuất
                      </button>

                      <p className="text-xs text-slate-600">
                        Lãi gộp gốc: {formatMoney(
                          result.old_gross_profit_per_1000 ??
                          (Number(result.sell_per_1000) - Number(result.old_cost_per_1000))
                        )}
                      </p>

                      <p className="text-xs text-slate-600">
                        Chênh lệch lãi gộp: {formatMoney(
                          Number(selectedPrice(result)) -
                          Number(result.cost_per_1000) -
                          Number(result.old_gross_profit_per_1000 ??
                            (Number(result.sell_per_1000) - Number(result.old_cost_per_1000)))
                        )}
                      </p>

                      {!validPrice(result) && (
                        <p role="alert" className="text-xs text-red-700">
                          Giá bán phải lớn hơn giá vốn và có tối đa 4 chữ số thập phân.
                        </p>
                      )}
                    </div>

                    <div className="sm-ui-limits">
                      <p className="text-sm font-bold">Giới hạn số lượng dự phòng</p>
                      <div className="mt-2 grid grid-cols-2 gap-3">
                        {['min', 'max'].map(key => (
                          <label key={key} className="min-w-0 text-xs font-bold text-slate-700">
                            {key === 'min' ? 'Min' : 'Max'}
                            <input type="number" inputMode="numeric" min="1" max="100000000" step="1"
                              value={selectedRange(result)[key]}
                              placeholder={key === 'min' ? 'Nhập Min' : 'Nhập Max'}
                              disabled={approving || Number(rule?.enabled) === 1}
                              onChange={event => changeRange(result, key, event.target.value)}
                              className="mt-1 block w-full min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold"
                            />
                          </label>
                        ))}
                      </div>
                      <p className="mt-2 text-xs text-slate-600">
                        Provider: {result.known_min_quantity ?? 'Chưa rõ'} – {result.known_max_quantity ?? 'Chưa rõ'}
                      </p>
                      {!validRange(result) && <p role="alert" className="mt-1 text-xs text-red-700">Nhập Min/Max hợp lệ, không vượt giới hạn đã biết.</p>}
                      {validRange(result) && <p className="mt-1 text-xs text-emerald-700">Áp dụng khi sử dụng server dự phòng.</p>}
                    </div>

                    {result.reasons?.length > 0 && (
                      <ul className="sm-ui-reasons list-disc space-y-1 pl-4 text-xs text-slate-600">
                        {result.reasons.map((reason, index) => (
                          <li key={index}>{reason}</li>
                        ))}
                      </ul>
                    )}

                    {result.warnings?.length > 0 && (
                      <div className="sm-ui-warnings rounded-lg border border-amber-200 bg-amber-50 p-2.5">
                        <div className="text-xs font-bold text-amber-800">
                          Cần kiểm tra
                        </div>

                        <ul className="mt-1 list-disc space-y-1 pl-4 text-xs text-amber-800">
                          {result.warnings.map((warning, index) => (
                            <li key={index}>{warning}</li>
                          ))}
                        </ul>
                      </div>
                    )}
                    {result.manual_limits_blockers?.length > 0 && (
                      <div className="sm-ui-diagnostic mt-3 space-y-1 text-xs">
                        <strong className="sm-ui-diagnostic-title">Lý do chưa thể duyệt</strong>
                        {[...new Set([...(result.manual_limits_diagnostics || []), ...result.manual_limits_blockers])].map(blocker => (
                          <div key={blocker}>{blocker}</div>
                        ))}
                      </div>
                    )}

                    <button
                      type="button"
                      disabled={
                        approving ||
                        !result.manual_limits_token ||
                        !validPrice(result) || !validRange(result) ||
                        Number(rule?.enabled) === 1
                      }
                      onClick={() => approve(result)}
                      className="sm-ui-approve"
                    >
                      {approving
                        ? 'Đang lưu...'
                        : Number(rule?.backup_source_id) === Number(result.id)
                          ? 'Cập nhật giá và Min/Max'
                          : 'Duyệt server, giá và Min/Max'}
                    </button>
                  </article>
                ))}
              </div>
            </>
          )}

          <p className="text-xs leading-relaxed text-slate-500">
            Điểm tương đồng chỉ dùng để xếp hạng.
            Chưa xác nhận chất lượng thực tế và chưa thay đổi mapping.
          </p>
        </div>
      </dialog>
    </>
  )
}
