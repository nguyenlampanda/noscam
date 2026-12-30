import { Link as NoticeDetailLink } from 'react-router-dom'
import './AlertsCompact.css'

import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { motion, useReducedMotion } from 'motion/react'

import Container from '../../components/layout/Container'
import AlertEvidenceGallery from '../../components/risk/AlertEvidenceGallery'
import apiClient from '../../services/apiClient'
import { getAlerts } from '../../services/alertsService'
import { createUnifiedAlertsFeed } from '../../utils/unifiedAlertsFeed.mjs'

const sources = {
  mps: 'Bộ Công an',
  hatinh: 'Trang thông tin điện tử Công an tỉnh Hà Tĩnh',
  nghean: 'Trang Thông tin điện tử Công an tỉnh Nghệ An',
  hcm_press: 'Chuyên trang Công an TP.HCM',
  cantho: 'Công an TP. Cần Thơ',
  cantho_warning: 'Công an Cần Thơ',
}

const categories = {
  bank: 'Ngân hàng',
  job: 'Việc làm',
  investment: 'Đầu tư',
  website: 'Website',
  impersonation: 'Giả mạo',
  other: 'Cảnh báo',
}

const types = [
  ['all', 'Mọi loại'],
  ['phone', 'Số điện thoại'],
  ['bank', 'Tài khoản ngân hàng'],
  ['website', 'Website'],
  ['social', 'Mạng xã hội'],
  ['shop', 'Shop'],
  ['rental', 'Phòng trọ'],
  ['job', 'Tuyển dụng'],
]

const risks = [
  ['all', 'Mọi mức rủi ro'],
  ['high', 'Rủi ro cao'],
  ['medium', 'Rủi ro trung bình'],
  ['low', 'Rủi ro thấp'],
]

const sorts = [
  ['latest', 'Mới cập nhật'],
  ['risk', 'Điểm rủi ro cao'],
  ['reports', 'Nhiều báo cáo'],
]


function AlertFilters({ category, risk, sort, onChange, onReset }) {
  const [open, setOpen] = useState(false)
  const root = useRef(null)
  const trigger = useRef(null)

  const count =
    Number(category !== 'all') +
    Number(risk !== 'all') +
    Number(sort !== 'latest')

  useEffect(() => {
    if (!open) return

    const pointer = event => {
      if (!root.current?.contains(event.target)) setOpen(false)
    }

    const keyboard = event => {
      if (event.key === 'Escape') {
        setOpen(false)
        trigger.current?.focus()
      }
    }

    document.addEventListener('pointerdown', pointer)
    document.addEventListener('keydown', keyboard)

    return () => {
      document.removeEventListener('pointerdown', pointer)
      document.removeEventListener('keydown', keyboard)
    }
  }, [open])

  return (
    <div className="ns-alert-filter" ref={root}>
      <button
        ref={trigger}
        type="button"
        aria-expanded={open}
        aria-controls="alert-filter-menu"
        className={`ns-alert-filter-trigger ${open || count ? 'is-active' : ''}`}
        onClick={() => setOpen(v => !v)}
      >
        <svg viewBox="0 0 24 24" fill="none"
          stroke="currentColor" strokeWidth="1.7"
          width="15" height="15" aria-hidden="true">
          <path d="M4 7h16M7 12h10M10 17h4"
            strokeLinecap="round"/>
        </svg>

        Bộ lọc {count > 0 && <span className="ns-filter-count">{count}</span>}

        <svg viewBox="0 0 24 24" fill="none"
          stroke="currentColor" strokeWidth="1.7"
          width="14" height="14" aria-hidden="true"
          className={open ? 'ns-chevron is-open' : 'ns-chevron'}>
          <path d="m6 9 6 6 6-6"/>
        </svg>
      </button>

      {open && (
        <div className="ns-alert-filter-menu" id="alert-filter-menu">

          <div className="ns-filter-header">
            <strong>Bộ lọc cảnh báo</strong>
            <button type="button" onClick={onReset}>Đặt lại</button>
          </div>

          {[
            ['category', category, types, 'Loại dữ liệu'],
            ['risk', risk, risks, 'Mức rủi ro'],
            ['sort', sort, sorts, 'Sắp xếp'],
          ].map(([key, value, options, label]) => (
            <fieldset key={key} className={`ns-filter-group ns-filter-${key}`}>

              <legend>{label}</legend>

              <div className="ns-filter-options">
                {options.map(([v, text]) => (
                  <button
                    type="button"
                    key={v}
                    aria-pressed={v === value}
                    className={v === value ? 'is-selected' : ''}
                    onClick={() => onChange(key, v)}
                  >
                    {text}
                    {key === 'sort' && v === value && <span>✓</span>}
                  </button>
                ))}
              </div>

            </fieldset>
          ))}

          <button type="button"
            className="ns-filter-done"
            onClick={() => {
              setOpen(false)
              trigger.current?.focus()
            }}>
            Xong
          </button>

        </div>
      )}
    </div>
  )
}

function formatDate(value) {
  const date = new Date(value || '')
  return Number.isNaN(date.getTime()) ? '' :
    date.toLocaleDateString('vi-VN', {
      timeZone: 'Asia/Ho_Chi_Minh',
    })
}

function officialUrl(item) {
  try {
    const url = new URL(item.source_url)
    const hosts = ({
      mps: ['www.bocongan.gov.vn', 'bocongan.gov.vn'],
      cantho: ['congan.cantho.gov.vn'],
      cantho_warning: ['congan.cantho.gov.vn'],
      hatinh: ['congan.hatinh.gov.vn'],
      nghean: ['congan.nghean.gov.vn'],
      hcm_press: ['congan.com.vn', 'www.congan.com.vn'],
    })[item.source_key] || []

    return sources[item.source_key] &&
      url.protocol === 'https:' &&
      !url.username && !url.password && !url.port &&
      hosts.includes(url.hostname)
      ? url.href
      : null
  } catch {
    return null
  }
}

function OfficialRow({ item }) {
  const url = officialUrl(item)

  return (
    <article className="ns-official-row flex items-start gap-3 rounded-xl border border-slate-200 border-l-[3px] border-l-blue-600 bg-white px-4 py-3.5 transition-colors hover:bg-blue-50/30 sm:px-5">
      <div className="ns-official-icon flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#eaf2ff] text-blue-700">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" className="h-5 w-5" aria-hidden="true">
          <path d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6l-8-3Z"/>
          <path d="m8.5 12 2.5 2.5 4.5-5"/>
        </svg>
      </div>
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
          <span className="font-semibold text-blue-700">Chính thống</span>
          <span className="text-slate-500">{sources[item.source_key] || 'Nguồn cảnh báo'}</span>
          <span className="text-slate-400">· {categories[item.category] || 'Cảnh báo'}</span>
        </div>

        <h2 className="mt-1.5 break-words text-sm font-semibold leading-6 text-slate-950 sm:text-[15px]">
          {url ? (
            <a href={url} target="_blank" rel="noopener noreferrer" className="hover:text-blue-700">
              {item.title}
            </a>
          ) : item.title}
        </h2>

        {item.summary && (
          <p className="mt-1 break-words text-sm leading-6 text-slate-600">
            {item.summary}
          </p>
        )}

        <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs">
          <time className="text-slate-500">
            Cập nhật {formatDate(item.published_at)}
          </time>

          {url && (
            <><NoticeDetailLink to={`/alerts/official/${item.id}`} className="font-semibold text-blue-700 hover:underline">Xem chi tiết →</NoticeDetailLink> <a href={url} target="_blank" rel="noopener noreferrer" className="font-semibold text-blue-700 hover:underline">
              Đọc nguồn gốc ↗
            </a></>
          )}
        </div>
      </div>
    </article>
  )
}

function CommunityRow({ item }) {
  const searchUrl = `/search?q=${encodeURIComponent(item.value)}`

  return (
    <article className="ns-community-row rounded-xl border border-slate-200 border-l-[3px] border-l-red-500 bg-white px-4 py-3.5 transition-colors hover:bg-slate-50 sm:px-5">
      <div className="ns-community-layout flex flex-col gap-3 sm:flex-row sm:items-center">
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2 text-xs">
            <span className="font-semibold text-red-700">Báo cáo đã duyệt</span>
            <span className="text-slate-500">· {item.type}</span>
          </div>

          <h2 className="mt-1.5 break-all text-base font-bold text-slate-950">
            <Link to={searchUrl} className="hover:text-blue-700">
              {item.value}
            </Link>
          </h2>

          <p className={`mt-1 text-xs leading-5 text-slate-600 ${
            /^Hệ thống ghi nhận\s+\d+\s+báo cáo đã duyệt liên quan đến thông tin này\.$/u.test(item.description || '')
              ? 'ns-alert-boilerplate'
              : ''
          }`}>
            {item.description}
          </p>

          <div className="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-500">
            <span>{item.reports} báo cáo</span>
            {item.time && <span>Cập nhật {item.time}</span>}
          </div>
        </div>

        <div className="ns-community-actions flex flex-wrap items-center justify-between gap-3">
          <div className="ns-community-evidence [&_img]:!h-12 [&_img]:!w-12">
            <AlertEvidenceGallery images={item.publicImages || []}/>
          </div>

          <Link to={searchUrl}
            className="inline-flex min-h-9 items-center rounded-lg bg-slate-950 px-3 text-xs font-semibold text-white transition hover:bg-blue-700">
            Tra cứu →
          </Link>
        </div>
      </div>
    </article>
  )
}

function Feed({ source, category, risk, sort, initialPage }) {
  const reducedMotion = useReducedMotion()
  const session = useRef(null)

  const [result, setResult] = useState({
    rows: [], total: null, hasMore: true,
  })

  const [busy, setBusy] = useState(true)
  const [error, setError] = useState('')

  const more = useCallback(async () => {
    const current = session.current

    if (!current || current.busy) return

    current.busy = true
    setBusy(true)
    setError('')

    try {
      const next = await current.feed.next(12, current.controller.signal)

      if (session.current === current) {
        setResult(next)
      }
    } catch (err) {
      if (session.current === current && err.name !== 'AbortError') {
        setResult(current.feed.snapshot())
        setError(err.message || 'Không thể tải cảnh báo.')
      }
    } finally {
      current.busy = false

      if (session.current === current) {
        setBusy(false)
      }
    }
  }, [])

  useEffect(() => {
    const loaders = {}

    if (source !== 'community') {
      loaders.official = async (page, signal) => {
        const data = await apiClient.get(
          `/intelligence/notices?page=${page}`,
          { signal }
        )

        if (!Array.isArray(data?.data)) {
          throw new Error('Dữ liệu nguồn chính thống chưa sẵn sàng.')
        }

        return {
          items: data.data,
          lastPage: data.last_page || 1,
          total: data.total ?? data.data.length,
        }
      }
    }

    if (source !== 'official') {
      loaders.community = async (page, signal) => {
        const data = await getAlerts({
          category, risk, sort, page, perPage: 12,
        }, { signal })

        return {
          items: data.alerts,
          lastPage: data.pagination.lastPage,
          total: data.pagination.total,
        }
      }
    }

    const current = {
      feed: createUnifiedAlertsFeed(loaders, {
        community: initialPage,
      }),
      controller: new AbortController(),
      busy: false,
    }

    session.current = current

    setResult({ rows: [], total: null, hasMore: true })
    more()

    return () => {
      session.current = null
      current.controller.abort()
    }
  }, [source, category, risk, sort, initialPage, more])

  return (
    <>
      <div className="ns-alert-counter mb-3 flex items-center justify-between gap-2 text-xs text-slate-500">
        <span>
          {result.total === null
            ? 'Danh sách cảnh báo'
            : `${result.total} cảnh báo`}
        </span>
        {!!result.rows.length && (
          <span>Đang hiển thị {result.rows.length}</span>
        )}
      </div>

      <div className="ns-alert-list space-y-2.5">
        {result.rows.map(item => (
          <motion.div
            key={item.feedKey}
            initial={reducedMotion ? false : { opacity: 0, y: 5 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: reducedMotion ? 0 : 0.18 }}
          >
            {item.sourceKind === 'official'
              ? <OfficialRow item={item}/>
              : <CommunityRow item={item}/>}
          </motion.div>
        ))}
      </div>

      {busy && (
        <p role="status" className="py-8 text-center text-sm text-slate-500">
          Đang tải cảnh báo...
        </p>
      )}

      {error && (
        <div role="alert" className="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
          {error}
          <button onClick={more} className="ml-3 font-semibold underline">
            Thử lại
          </button>
        </div>
      )}

      {!busy && !error && !result.rows.length && (
        <div className="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">
          Chưa có cảnh báo phù hợp.
        </div>
      )}

      {!busy && !error && result.hasMore && (
        <button onClick={more} className="mt-4 min-h-11 w-full rounded-xl border border-slate-200 bg-white text-sm font-semibold text-blue-700 transition hover:border-blue-300 hover:bg-blue-50">
          Xem thêm cảnh báo
        </button>
      )}
    </>
  )
}

export default function AlertsPage() {
  const [params, setParams] = useSearchParams()

  const read = (key, options) =>
    options.some(([value]) => value === params.get(key))
      ? params.get(key)
      : options[0][0]

  const category = read('category', types)
  const risk = read('risk', risks)
  const sort = read('sort', sorts)

  const legacy = category !== 'all' ||
    risk !== 'all' || sort !== 'latest' ||
    params.has('page')

  const requested = params.get('source')

  const source = ['all', 'official', 'community'].includes(requested)
    ? requested
    : legacy ? 'community' : 'all'

  const initialPage = source === 'community'
    ? Math.max(1, parseInt(params.get('page'), 10) || 1)
    : 1

  function changeSource(value) {
    const next = new URLSearchParams()

    if (value !== 'all') next.set('source', value)

    setParams(next)
  }

  function changeFilter(key, value) {
    const next = new URLSearchParams(params)
    next.set('source', 'community')
    next.delete('page')

    if (value === 'all' || value === 'latest') next.delete(key)
    else next.set(key, value)

    setParams(next)
  }

  const filters = source === 'community'
    ? { category, risk, sort }
    : { category: 'all', risk: 'all', sort: 'latest' }

  const feedKey = JSON.stringify([source, filters, initialPage])

  return (
    <section className="ns-alert-page min-h-[70vh] bg-[#f5f7fa] py-5 sm:py-8">
      <Container>
        <div className="mx-auto max-w-[1100px]">
          <header className="ns-alert-heading mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
              <h1 className="text-xl font-bold tracking-tight text-slate-950 sm:text-2xl">
                Cảnh báo lừa đảo
              </h1>
              <p className="ns-alert-subtitle mt-1 text-xs text-slate-500 sm:text-sm">
                Cảnh báo chính thống và báo cáo cộng đồng.
              </p>
            </div>

            <Link to="/report" className="inline-flex min-h-10 items-center rounded-lg bg-blue-600 px-4 text-xs font-semibold text-white hover:bg-blue-700">
              + Gửi báo cáo
            </Link>
          </header>


          <div className="ns-alert-toolbar">

            <nav className="ns-alert-tabs" aria-label="Nguồn cảnh báo">
              {[
                ['all', 'Tất cả'],
                ['official', 'Chính thống'],
                ['community', 'Cộng đồng'],
              ].map(([key, label]) => (
                <button
                  key={key}
                  type="button"
                  aria-pressed={source === key}
                  onClick={() => changeSource(key)}
                  className={source === key ? 'is-active' : ''}
                >
                  {label}
                </button>
              ))}
            </nav>

            {source === 'community' && (
              <AlertFilters
                category={category}
                risk={risk}
                sort={sort}
                onChange={changeFilter}
                onReset={() => setParams(
                  new URLSearchParams({source: 'community'})
                )}
              />
            )}

          </div>

          <Feed
            key={feedKey}
            source={source}
            {...filters}
            initialPage={initialPage}
          />

          <p className="mt-5 text-xs leading-5 text-slate-500">
            Cảnh báo chính thống được dẫn nguồn để phòng ngừa lừa đảo.
            Báo cáo cộng đồng không phải kết luận pháp lý về cá nhân hoặc tổ chức.
          </p>
        </div>
      </Container>
    </section>
  )
}
