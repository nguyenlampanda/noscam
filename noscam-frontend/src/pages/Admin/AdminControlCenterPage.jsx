import GrowthIntelligencePanel from './GrowthIntelligencePanel'
import GoogleTrafficOverview from './GoogleTrafficOverview'
import CustomerTrafficOverview from './CustomerTrafficOverview'
import './ControlCenter.css'
import ControlCenterTrafficChart from './ControlCenterTrafficChart'
import SearchConsolePanel from './SearchConsolePanel'
import SystemMonitoringPanel from './SystemMonitoringPanel'
import CustomerAnalyticsPanel from './CustomerAnalyticsPanel'
import { useEffect, useState } from 'react'
import AdminNav from '../../components/admin/AdminNav'
import adminService from '../../services/adminService'

const number = value =>
  value == null
    ? 'Chưa có dữ liệu'
    : Number(value).toLocaleString('vi-VN')

const panel =
  'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm'

const button =
  'rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700 disabled:opacity-50'

const field =
  'w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-blue-500'

const periods = [
  [1, '1 giờ'],
  [6, '6 giờ'],
  [24, '24 giờ'],
  [168, '7 ngày'],
  [720, '30 ngày'],
]

function formatTime(value) {
  if (!value) return 'Chưa đồng bộ'

  const date = new Date(
    value.includes('T')
      ? value
      : value.replace(' ', 'T') + 'Z'
  )

  return date.toLocaleString('vi-VN', {
    timeZone: 'Asia/Ho_Chi_Minh',
  })
}

function Metric({ label, value, note }) {
  return (
    <div className={panel}>
      <div className="text-sm font-semibold text-slate-500">
        {label}
      </div>

      <div className="mt-3 break-words text-2xl font-bold text-slate-900">
        {value}
      </div>

      <div className="mt-2 text-xs leading-relaxed text-slate-400">
        {note}
      </div>
    </div>
  )
}

function Breakdown({ title, data, coverage, expected }) {
  const rows = Object.entries(data || {})
    .sort((a, b) => b[1] - a[1])
    .slice(0, 10)

  const total = Object.values(data || {})
    .reduce((sum, value) => sum + Number(value), 0)

  return (
    <section className={panel}>
      <h2 className="font-bold text-slate-900">
        {title}
      </h2>

      <p className="mt-1 text-xs text-slate-400">
        Khoảng dữ liệu: {coverage ?? 0}/{expected ?? 0}
      </p>

      {data == null ? (
        <p className="mt-5 text-sm text-slate-400">
          Chưa có dữ liệu hoặc API không khả dụng.
        </p>
      ) : rows.length === 0 ? (
        <p className="mt-5 text-sm text-slate-400">
          Không có request trong nhóm này.
        </p>
      ) : (
        <div className="mt-5 space-y-4">
          {rows.map(([name, count]) => (
            <div key={name}>
              <div className="mb-1.5 flex justify-between gap-3 text-sm">
                <span className="break-all text-slate-600">
                  {name === 'Unclassified'
                    ? 'Chưa phân loại'
                    : name}
                </span>

                <strong>{number(count)}</strong>
              </div>

              <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                <div
                  className="h-full rounded-full bg-blue-500"
                  style={{
                    width: `${total ? count / total * 100 : 0}%`,
                  }}
                />
              </div>
            </div>
          ))}
        </div>
      )}
    </section>
  )
}

import WebsiteHealthPanel from './WebsiteHealthPanel'

export default function AdminControlCenterPage() {
  const [tab, setTab] = useState('overview')
  const [hours, setHours] = useState(24)

  const tabs = [
    ['overview', 'Tổng quan'],
    ['traffic', 'Truy cập'],
    ['cloudflare', 'Cloudflare'],
    ['growth', 'Tăng trưởng'],
    ['customers', 'Khách hàng'],
    ['seo', 'SEO Google'],
    ['server', 'Máy chủ'],
    ['security', 'Bảo mật & Audit'],
  ]

  const showTraffic =
    tab === 'overview' || tab === 'traffic' || tab === 'cloudflare'

  const [traffic, setTraffic] = useState(null)
  const [internal, setInternal] = useState(null)
  const [ip, setIp] = useState('')
  const [label, setLabel] = useState('')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    let active = true
    let running = false

    async function load() {
      if (running || document.hidden) return

      running = true

      try {
        const result =
          await adminService.controlCenterTraffic(hours)

        if (active) {
          setTraffic(result.data)
          setError('')
        }
      } catch {
        if (active) {
          setError(
            'Không thể cập nhật traffic. Dữ liệu cũ có thể đã lỗi thời.'
          )
        }
      } finally {
        running = false
      }
    }

    load()

    const timer = window.setInterval(load, 60000)

    document.addEventListener('visibilitychange', load)

    return () => {
      active = false
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', load)
    }
  }, [hours, revision])

  useEffect(() => {
    let active = true

    adminService.internalTraffic()
      .then(result => {
        if (active) setInternal(result.data)
      })
      .catch(() => {
        if (active) {
          setNotice('Không thể tải danh sách IP nội bộ.')
        }
      })

    return () => {
      active = false
    }
  }, [revision])

  async function mutate(action) {
    if (busy) return

    setBusy(true)
    setNotice('')

    try {
      const result = await action()

      setNotice(result.message || 'Đã cập nhật.')
      setRevision(value => value + 1)
      return true
    } catch (e) {
      setNotice(e.message || 'Không thể cập nhật.')
      return false
    } finally {
      setBusy(false)
    }
  }

  const currentTraffic =
    traffic?.hours === hours ? traffic : null

  const totals = currentTraffic?.totals
  const groups = currentTraffic?.groups || {}

  const botGroups = groups.verified_bot_categories

  const verifiedBots = botGroups == null
    ? null
    : Object.entries(botGroups)
        .filter(([name]) => name !== 'Unclassified')
        .reduce((sum, [, count]) => sum + count, 0)

  const breakdowns = [
    ['countries', 'Quốc gia'],
    ['devices', 'Thiết bị'],
    ['browsers', 'Trình duyệt'],
    ['operating_systems', 'Hệ điều hành'],
    ['verified_bot_categories', 'Phân loại bot Cloudflare'],
    ['http_statuses', 'HTTP Status'],
    ['cache_statuses', 'Trạng thái Cache'],
    ['content_types', 'Loại nội dung'],
  ]

  return (
    <div className="min-h-screen bg-slate-50">
      <AdminNav />

      <main className="cc-dashboard mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6">

        <section className="cc-hero">
          <div className="text-xs font-bold uppercase tracking-widest text-blue-300">
            NoScam Monitoring
          </div>

          <h1 className="mt-2 text-2xl font-bold sm:text-3xl">
            Control Center
          </h1>

          <p className="mt-2 text-sm text-slate-300">
            Giám sát traffic, khách truy cập và tình trạng website.
          </p>

          <div className="mt-5 text-xs text-slate-400">
            Giám sát hệ thống và tăng trưởng kinh doanh
          </div>
        </section>

        <nav className="cc-tabs" aria-label="Control Center">
          {tabs.map(([value, text]) => (
            <button
              key={value}
              type="button"
              aria-pressed={tab === value}
              className={tab === value ? 'cc-tab active' : 'cc-tab'}
              onClick={() => setTab(value)}
            >
              {text}
            </button>
          ))}
        </nav>

        {(tab === 'overview' || tab === 'traffic') && (
          <div className="space-y-4">
            {tab === 'overview' && (
              <GoogleTrafficOverview compact />
            )}
            <CustomerTrafficOverview compact={tab === 'overview'} />

            {tab === 'traffic' && (
              <button
                type="button"
                onClick={() => setTab('seo')}
                className="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700"
              >
                Xem từ khóa và hiệu suất từng URL →
              </button>
            )}

            <div className="rounded-xl border border-slate-200 bg-slate-100 p-4">
              <h2 className="font-bold text-slate-900">
                Thống kê mạng Cloudflare
              </h2>

              <p className="mt-1 text-xs text-slate-600">
                Dữ liệu mạng và request thô, không phải
                số khách hàng thực tế.
              </p>
            </div>
          </div>
        )}


        {tab === 'cloudflare' && (
        <>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap gap-2">
            {periods.map(([value, text]) => (
              <button
                key={value}
                onClick={() => setHours(value)}
                className={`rounded-xl px-4 py-2 text-sm font-bold ${
                  hours === value
                    ? 'bg-blue-600 text-white'
                    : 'border border-slate-200 bg-white text-slate-600'
                }`}
              >
                {text}
              </button>
            ))}
          </div>

          <button
            className={button}
            onClick={() => setRevision(value => value + 1)}
          >
            Làm mới
          </button>
        </div>

        {error && (
          <div role="alert" className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
            {error}
          </div>
        )}

        <section className={panel}>
          <div className="flex flex-wrap justify-between gap-2 text-sm">
            <strong>Độ đầy đủ dữ liệu</strong>

            <span>
              {currentTraffic?.snapshots ?? 0}/
              {currentTraffic?.expected_snapshots ?? hours * 12}
              {' '}khoảng 5 phút
            </span>
          </div>

          <div className="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
            <div
              className="h-full bg-blue-600"
              style={{
                width: `${currentTraffic?.coverage_percent ?? 0}%`,
              }}
            />
          </div>

          <p className="mt-3 text-xs text-slate-500">
            Đồng bộ gần nhất: {formatTime(currentTraffic?.latest_snapshot)}
          </p>

          <p className="mt-2 text-xs text-amber-700">
            Dữ liệu đang tích lũy. Số liệu Cloudflare có thể là
            ước tính. Traffic gốc và traffic đã lọc IP được thống kê riêng.
          </p>
        </section>

        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <Metric
            label="Requests đã thu thập"
            value={number(totals?.requests)}
            note="Bao gồm traffic nội bộ và bot"
          />

          <Metric
            label="Lượt truy cập Cloudflare"
            value={number(totals?.visits)}
            note="Không phải số người thật duy nhất"
          />

          <Metric
            label="Băng thông"
            value={totals
              ? `${(totals.bandwidth_bytes / 1048576).toFixed(2)} MB`
              : 'Chưa có dữ liệu'}
            note="Dữ liệu phản hồi từ Cloudflare"
          />

          <Metric
            label="Bot đã xác minh"
            value={number(verifiedBots)}
            note="Request thuộc nhóm bot Cloudflare xác minh"
          />

          <Metric
            label="Chưa phân loại"
            value={number(botGroups?.Unclassified)}
            note="Không mặc định là người thật"
          />

          <Metric
            label="Khách truy cập thật"
            value="Chưa đo"
            note="Xem phiên trình duyệt tại tab Khách hàng"
          />

          <Metric
            label="Request đã lọc IP"
            value={number(currentTraffic?.filtered_totals?.requests)}
            note={`Loại trừ ${currentTraffic?.excluded_ip_count ?? 0} IP · ${currentTraffic?.filtered_snapshots ?? 0}/${currentTraffic?.expected_snapshots ?? hours * 12} khoảng dữ liệu`}
          />

          <Metric
            label="Visits đã lọc IP"
            value={number(currentTraffic?.filtered_totals?.visits)}
            note="Không đồng nghĩa số người thật"
          />

          <Metric
            label="Traffic đáng ngờ"
            value="Chưa đo"
            note="Bot Score không khả dụng"
          />
        </div>

        <section className={panel}>
          <h2 className="font-bold">
            Biểu đồ request theo thời gian
          </h2>

          <ControlCenterTrafficChart
            traffic={currentTraffic}
          />
        </section>

        </>
        )}

        {tab === 'customers' && (
        <>
        <section className={panel}>
          <h2 className="text-lg font-bold">
            Quản lý traffic nội bộ
          </h2>

          <p className="mt-2 text-sm text-slate-500">
            Quản lý IP của quản trị viên và các thiết bị kiểm thử.
            Danh sách được áp dụng khi đồng bộ Cloudflare. Dữ liệu lịch sử chỉ được cộng nếu dùng cùng danh sách IP.
          </p>

          <div className="mt-5 flex flex-wrap items-center justify-between gap-4 rounded-xl bg-slate-50 p-4">
            <div>
              <div className="text-xs font-bold text-slate-500">
                IP hiện tại
              </div>

              <div className="mt-1 break-all font-mono font-bold">
                {internal?.current_ip || 'Chưa xác định'}
              </div>

              <div className="mt-1 text-xs text-slate-500">
                {internal?.current_ip_excluded
                  ? 'Đã nằm trong danh sách loại trừ'
                  : 'Chưa nằm trong danh sách loại trừ'}
              </div>
            </div>

            <button
              className={button}
              disabled={
                busy ||
                !internal?.current_ip ||
                internal?.current_ip_excluded
              }
              onClick={() =>
                mutate(() => adminService.excludeCurrentIp())
              }
            >
              Thêm IP hiện tại
            </button>
          </div>

          <form
            className="mt-4 grid gap-3 sm:grid-cols-3"
            onSubmit={async event => {
              event.preventDefault()

              const ok = await mutate(() =>
                adminService.addExcludedIp({ ip, label })
              )

              if (ok) {
                setIp('')
                setLabel('')
              }
            }}
          >
            <input
              className={field}
              placeholder="IPv4 hoặc IPv6"
              aria-label="Địa chỉ IP"
              value={ip}
              onChange={event => setIp(event.target.value)}
              required
            />

            <input
              className={field}
              placeholder="Tên thiết bị hoặc ghi chú"
              aria-label="Ghi chú"
              value={label}
              maxLength={120}
              onChange={event => setLabel(event.target.value)}
              required
            />

            <button className={button} disabled={busy}>
              Thêm IP
            </button>
          </form>

          {notice && (
            <p role="status" className="mt-3 text-sm text-slate-600">
              {notice}
            </p>
          )}

          <div className="mt-5 divide-y">
            {(internal?.excluded_ips || []).map(item => (
              <div
                key={item.id}
                className="flex items-center justify-between gap-3 py-3"
              >
                <div className="min-w-0">
                  <div className="break-all font-mono text-sm font-bold">
                    {item.ip}
                  </div>

                  <div className="break-words text-xs text-slate-500">
                    {item.label}
                  </div>
                </div>

                <button
                  disabled={busy}
                  className="rounded-lg bg-red-50 px-3 py-2 text-xs font-bold text-red-600"
                  onClick={() => {
                    if (window.confirm('Xóa IP khỏi danh sách loại trừ?')) {
                      mutate(() =>
                        adminService.deleteExcludedIp(item.id)
                      )
                    }
                  }}
                >
                  Xóa
                </button>
              </div>
            ))}
          </div>
        </section>

        <CustomerAnalyticsPanel />
        </>
        )}

        {tab === 'traffic' && (
        <div className="grid gap-4 md:grid-cols-2">
          {breakdowns.map(([key, title]) => (
            <Breakdown
              key={key}
              title={title}
              data={groups[key]}
              coverage={currentTraffic?.group_coverage?.[key]}
              expected={currentTraffic?.expected_snapshots}
            />
          ))}
        </div>

        )}

        {tab === 'growth' && (
          <GrowthIntelligencePanel />
        )}

        {tab === 'seo' && <SearchConsolePanel />}

        {(tab === 'overview' || tab === 'server') && (
          <WebsiteHealthPanel compact={tab === 'overview'} />
        )}

        {tab === 'security' && <SystemMonitoringPanel />}



      </main>
    </div>
  )
}
