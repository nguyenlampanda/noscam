export default function PromotionOrderSummary({ order }) {
  const redemption = order?.promotion_redemption
  const code = order?.promotion_code || redemption?.code_snapshot

  if (!code) return null

  const format = value =>
    Number(value || 0).toLocaleString('vi-VN', {
      maximumFractionDigits: 4,
    }) + ' đ'

  const original = order.original_amount ?? redemption?.original_amount
  const discount = order.discount_amount ?? redemption?.discount_amount
  const paid = redemption?.paid_amount ?? order.sell_amount

  return (
    <div className="my-3 space-y-2 rounded-xl border border-slate-200 bg-white p-3 text-xs">
      <div className="flex items-center justify-between gap-2">
        <span className="font-medium text-slate-500">Mã khuyến mãi</span>
        <span className="break-all rounded-lg bg-blue-50 px-2 py-1 font-bold text-blue-700">{code}</span>
      </div>
      <div className="flex justify-between gap-2">
        <span className="text-slate-500">Giá gốc</span>
        <span className="font-bold text-slate-700">{format(original)}</span>
      </div>
      <div className="flex justify-between gap-2">
        <span className="text-slate-500">Giảm giá</span>
        <span className="font-bold text-emerald-700">-{format(discount)}</span>
      </div>
      <div className="flex justify-between gap-2 border-t border-slate-100 pt-2">
        <span className="font-bold text-slate-700">Thực thanh toán ban đầu</span>
        <span className="font-black tabular-nums text-blue-700">{format(paid)}</span>
      </div>
    </div>
  )
}
