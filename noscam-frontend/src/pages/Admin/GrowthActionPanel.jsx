
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import apiClient from '../../services/apiClient'
import { adminService, getAdminToken } from '../../services/adminService'
import {
  customerActions, seoActions, sourceHealth,
} from '../../utils/growthActions.mjs'

const fmt = value => value == null
  ? '—' : Number(value).toLocaleString('vi-VN')

const styles = {
  healthy: ['Hoạt động', 'text-emerald-700'],
  disabled: ['Đang tắt', 'text-slate-500'],
  error: ['Lỗi nguồn', 'text-red-700'],
  never: ['Chưa đồng bộ', 'text-amber-700'],
  stale: ['Quá hạn đồng bộ', 'text-amber-700'],
  empty: ['Không có bài phù hợp', 'text-slate-600'],
  unknown: ['Cần kiểm tra', 'text-amber-700'],
}

function Row({ label, value }) {
  return (
    <div className="flex items-center justify-between gap-2 py-2 text-sm">
      <span className="text-slate-600">{label}</span>
      <strong className="tabular-nums text-slate-900">{value}</strong>
    </div>
  )
}

export default function GrowthActionPanel({ onTabChange }) {
  const [data, setData] = useState({})
  const [refresh, setRefresh] = useState(0)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    let active = true
    const controller = new AbortController()
    setLoading(true)

    Promise.allSettled([
      adminService.growthAnalytics('30'),
      adminService.searchConsole(28),
      apiClient.get('/admin/intelligence?status=pending', {
        headers: { Authorization: `Bearer ${getAdminToken()}` },
        signal: controller.signal,
      }),
    ]).then(([growth, seo, intel]) => {
      if (!active) return

      const report = growth.status === 'fulfilled'
        ? [growth.value, growth.value?.data, growth.value?.data?.data]
            .find(x => x?.cohort && x?.retention)
        : null

      setData({
        customers: customerActions(report),
        seo: seo.status === 'fulfilled'
          ? seoActions(seo.value?.data?.intelligence) : null,
        seoDecay: seo.status === 'fulfilled' &&
          !seo.value?.data?.intelligence?.stale &&
          seo.value?.data?.intelligence?.content_decay?.status === 'screened'
            ? seo.value.data.intelligence.content_decay.candidates?.length ?? null
            : null,
        seoCannibalization: seo.status === 'fulfilled' &&
          !seo.value?.data?.intelligence?.stale &&
          seo.value?.data?.intelligence?.cannibalization?.status === 'screened'
            ? seo.value.data.intelligence.cannibalization.candidates?.length ?? null
            : null,
        sources: intel.status === 'fulfilled'
          ? sourceHealth(intel.value?.sources) : null,
        pending: intel.status === 'fulfilled'
          ? intel.value?.pending : null,
      })

      setLoading(false)
    })

    return () => {
      active = false
      controller.abort()
    }
  }, [refresh])

  const button =
    'text-sm font-semibold text-blue-700 hover:underline'
  const column =
    'min-w-0 rounded-xl border border-slate-200 bg-white p-3'

  return (
    <section className="mb-4 space-y-3">
      <header className="flex items-center justify-between gap-3">
        <h2 className="text-lg font-bold text-slate-900">
          Việc cần xử lý
        </h2>
        <button type="button" disabled={loading}
          onClick={() => setRefresh(n => n + 1)}
          className="rounded-lg border px-3 py-2 text-xs font-semibold disabled:opacity-50">
          {loading ? 'Đang tải…' : 'Làm mới'}
        </button>
      </header>

      <div className="grid gap-3 xl:grid-cols-3">
        <section className={column}>
          <h3 className="font-bold text-blue-700">Chăm sóc khách hàng</h3>
          <p className="mt-1 text-xs text-slate-500">
            Nhóm khách đăng ký trong 30 ngày
          </p>
          <Row label="Chưa nạp ví" value={fmt(data.customers?.notDeposited)} />
          <Row label="Chưa mua hàng" value={fmt(data.customers?.notPurchased)} />
          <Row label="Khách mua lại trong kỳ" value={fmt(data.customers?.repeatBuyers)} />
          {!loading && !data.customers && (
            <p className="text-xs text-amber-700">Chưa đủ dữ liệu khách hàng.</p>
          )}
          <button className={button} onClick={() => onTabChange('customers')}>
            Phân tích khách hàng →
          </button>
        </section>

        <section className={column}>
          <h3 className="font-bold text-emerald-700">Cơ hội SEO</h3>
          <p className="mt-1 text-xs text-slate-500">
            Search Console · 28 ngày
          </p>
          {data.seo?.map(row => (
            <Row key={row.query} label={row.query}
              value={row.position == null ? '—' : Number(row.position).toFixed(1)} />
          ))}
          {!loading && (
            data.seo === null ?
              <p className="py-3 text-xs text-amber-700">
                Dữ liệu Google chưa khả dụng hoặc quá hạn.
              </p> :
            data.seo?.length === 0 ?
              <p className="py-3 text-xs text-slate-500">
                Chưa có từ khóa đạt ngưỡng cơ hội nhanh.
              </p> : null
          )}
          <Row label="Nội dung suy giảm cần xem" value={fmt(data.seoDecay)} />
          <Row label="Từ khóa có nguy cơ cạnh tranh nội bộ" value={fmt(data.seoCannibalization)} />
          <button className={button} onClick={() => onTabChange('seo')}>
            Xem phân tích SEO →
          </button>
        </section>

        <section className={column}>
          <h3 className="font-bold text-amber-800">Nguồn cảnh báo</h3>
          {data.sources?.map(item => (
            <div key={item.key} className="flex justify-between gap-2 py-2 text-xs">
              <span className="break-words text-slate-700">
                {item.name}
              </span>
              <strong className={'shrink-0 ' + styles[item.status][1]}>
                {styles[item.status][0]}
              </strong>
            </div>
          ))}
          {!loading && !data.sources && (
            <p className="py-3 text-xs text-amber-700">
              Không tải được nguồn cảnh báo.
            </p>
          )}
          <Row label="Cảnh báo chờ duyệt" value={fmt(data.pending)} />
          <Link className={button} to="/admin/reports">
            Quản lý cảnh báo →
          </Link>
        </section>
      </div>
    </section>
  )
}
