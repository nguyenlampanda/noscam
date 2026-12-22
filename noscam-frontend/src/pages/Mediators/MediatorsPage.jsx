import AvatarLightbox from '../../components/AvatarLightbox'
import {
  useEffect,
  useState,
} from 'react'
import { motion } from 'motion/react'
import { Link } from 'react-router-dom'

import Container from '../../components/layout/Container'
import mediatorService from '../../services/mediatorService'

function money(value) {
  return `${Number(
    value || 0,
  ).toLocaleString('vi-VN')}đ`
}

function MediatorsPage() {
  // NOSCAM_PAGINATION_V2
  const [items, setItems] =
    useState([])
  const [page, setPage] = useState(1)
  const [totalPages, setTotalPages] = useState(1)
  const [totalItems, setTotalItems] = useState(0)

  const [search, setSearch] =
    useState('')

  const [loading, setLoading] =
    useState(true)

  const [loadError, setLoadError] =
    useState('')


  useEffect(() => {
    const timer = setTimeout(
      async () => {
        setLoading(true)
        setLoadError('')

        try {
          const response =
            await mediatorService
              .list(search, page)

          const payload = response?.data || {}
          const list = Array.isArray(payload.data)
            ? payload.data
            : Array.isArray(payload)
              ? payload
              : []

          setItems(list)
          const total = Number(payload.total)
          const last = Number(payload.last_page)

          setTotalPages(
            Number.isFinite(last) && last > 0
              ? last
              : 1
          )
          setTotalItems(
            Number.isFinite(total) && total >= 0
              ? total
              : list.length
          )
        } catch {
          setLoadError(
            'Không thể tải danh sách trung gian. Vui lòng thử lại sau.'
          )
        } finally {
          setLoading(false)
        }
      },
      250,
    )

    return () =>
      clearTimeout(timer)
  }, [search, page])

  useEffect(() => {
    setPage(1)
  }, [search])

  return (
    <>
      <section className="relative overflow-hidden border-b border-slate-200 bg-slate-50 py-14 sm:py-20">
        <div className="noscam-grid absolute inset-0 opacity-40" />

        <Container>
          <motion.div
            initial={{
              opacity: 0,
              y: 20,
            }}
            animate={{
              opacity: 1,
              y: 0,
            }}
            className="relative mx-auto max-w-4xl text-center"
          >
            <p className="text-xs font-black uppercase tracking-[0.2em] text-blue-600">
              NOSCAM TRUNG GIAN
            </p>

            <h1 className="mt-4 text-4xl font-black tracking-[-0.04em] text-slate-950 sm:text-5xl">
              Hồ sơ trung gian
            </h1>

            <p className="mx-auto mt-5 max-w-2xl text-sm leading-7 text-slate-500 sm:text-base">
              Tra cứu hồ sơ, thông tin đối chiếu và số tiền cọc NoScam đang ghi nhận trước khi giao dịch.
            </p>

            <input
              value={search}
              onChange={(event) =>
                setSearch(
                  event.target.value,
                )
              }
              placeholder="Tên, mã NS-TG, SĐT, STK, Facebook..."
              className="mx-auto mt-8 w-full max-w-2xl rounded-2xl border border-slate-200 bg-white px-5 py-4 text-sm shadow-lg shadow-slate-950/5 outline-none focus:border-blue-500"
            />
          </motion.div>
        </Container>
      </section>

      <section className="py-12 sm:py-16">
        <Container>
          {loading ? (
            <div
              role="status"
              className="mx-auto flex min-h-[146px] max-w-2xl items-center justify-center rounded-3xl border border-dashed border-slate-200 px-4 py-6 text-center text-slate-400"
            >
              Đang tải hồ sơ...
            </div>
          ) : loadError && items.length === 0 ? (
            <div
              role="alert"
              className="mx-auto flex min-h-[146px] max-w-2xl items-center justify-center rounded-3xl border border-red-200 bg-red-50 px-4 py-6 text-center text-sm text-red-700"
            >
              {loadError}
            </div>
          ) : items.length === 0 ? (
            <div className="mx-auto flex min-h-[146px] max-w-2xl items-center justify-center rounded-3xl border border-dashed border-slate-200 px-4 py-6 text-center text-slate-500">
              Chưa tìm thấy hồ sơ phù hợp.
            </div>
          ) : (
            <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
              {items.map(
                (item, index) => (
                  <motion.div
                    key={item.id}
                    initial={{
                      opacity: 0,
                      y: 20,
                    }}
                    animate={{
                      opacity: 1,
                      y: 0,
                    }}
                    transition={{
                      delay:
                        index * 0.05,
                    }}
                    whileHover={{
                      y: -4,
                    }}
                    className="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm"
                  >
                    <div className="flex items-start justify-between gap-3">
                      <div>
                        {item.avatar_url && <AvatarLightbox src={item.avatar_url} alt="" className="mb-3 h-16 w-16 rounded-full border border-slate-100 object-cover" />}
                        <span className="rounded-full bg-emerald-50 px-3 py-1 text-xs font-black text-emerald-700">
                          {item.status ===
                          'active'
                            ? 'Đang hoạt động'
                            : 'Tạm ngưng'}
                        </span>

                        <h2 className="mt-4 text-xl font-black text-slate-950">
                          {item.name}
                        </h2>

                        <p className="mt-1 text-xs font-black text-blue-600">
                          {item.code}
                        </p>
                      </div>
                    </div>

                    <div className="mt-6 rounded-2xl bg-slate-50 p-4">
                      <p className="text-xs font-bold text-slate-400">
                        Tiền cọc đang ghi nhận
                      </p>

                      <p className="mt-1 text-2xl font-black text-emerald-600">
                        {money(
                          item
                            .deposit_balance,
                        )}
                      </p>
                    </div>

                    <Link
                      to={`/mediators/${item.code}`}
                      className="mt-6 inline-flex text-sm font-black text-blue-600"
                    >
                      Xem hồ sơ →
                    </Link>
                  </motion.div>
                ),
              )}
            </div>
          )}

          {!loading && loadError && items.length > 0 && (
            <div
              role="alert"
              className="mx-auto mt-4 max-w-2xl rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
            >
              {loadError}
            </div>
          )}

          {!loading && totalPages > 1 && (
            <nav aria-label="Phân trang trung gian" className="mt-8 flex flex-col items-center gap-3">
              <p className="text-sm text-slate-500">
                Trang {page}/{totalPages} · {totalItems} hồ sơ
              </p>
              <div className="flex flex-wrap items-center justify-center gap-2">
                <button type="button" disabled={page <= 1}
                  onClick={() => setPage(p => Math.max(1, p - 1))}
                  className="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold disabled:opacity-40">
                  ‹ Trước
                </button>
                {Array.from({ length: totalPages }, (_, i) => i + 1)
                  .filter(n => n === 1 || n === totalPages || Math.abs(n - page) <= 1)
                  .reduce((result, n, i, pages) => {
                    if (i && n - pages[i - 1] > 1) result.push('dots-' + n)
                    result.push(n)
                    return result
                  }, [])
                  .map(n => typeof n === 'string' ? (
                    <span key={n} className="px-1 text-slate-400">...</span>
                  ) : (
                    <button key={n} type="button"
                      aria-current={page === n ? 'page' : undefined}
                      onClick={() => setPage(n)}
                      className={'min-w-10 rounded-xl border px-3 py-2 text-sm font-bold ' +
                        (page === n
                          ? 'border-blue-600 bg-blue-600 text-white'
                          : 'border-slate-200 bg-white text-slate-700')}>
                      {n}
                    </button>
                  ))}
                <button type="button" disabled={page >= totalPages}
                  onClick={() => setPage(p => Math.min(totalPages, p + 1))}
                  className="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold disabled:opacity-40">
                  Tiếp ›
                </button>
              </div>
            </nav>
          )}

          <p className="mx-auto mt-10 max-w-3xl text-center text-xs leading-5 text-slate-400">
            Số tiền cọc là số tiền NoScam đang ghi nhận tại thời điểm hiển thị. Thông tin này không phải cam kết rằng mọi giao dịch với trung gian đều không có rủi ro.
          </p>
        </Container>
      </section>
    </>
  )
}

export default MediatorsPage
