import { servicePrice } from '../../utils/customerServiceFilters.mjs'

function money(value) {
  return new Intl.NumberFormat('vi-VN', {
    maximumFractionDigits: 4,
  }).format(value) + ' đ'
}

export default function CustomerServiceTools({
  search,
  setSearch,
  sort,
  setSort,
  budget,
  setBudget,
  services,
  compareIds,
  setCompareIds,
  onSelect,
}) {
  const compared = services.filter(item =>
    compareIds.includes(String(item.id))
  )

  function toggle(id) {
    const key = String(id)

    setCompareIds(previous => {
      if (previous.includes(key)) {
        return previous.filter(value => value !== key)
      }

      return previous.length < 3
        ? [...previous, key]
        : previous
    })
  }

  return (
    <div className="mb-3 space-y-3">
      <div className="rounded-2xl border border-slate-200 bg-white p-3">
        <label className="mb-2 block text-xs font-bold text-slate-600">
          Tìm dịch vụ phù hợp
        </label>

        <input
          type="search"
          value={search}
          onChange={event => setSearch(event.target.value)}
          placeholder="Tìm theo tên, mã, mô tả..."
          aria-label="Tìm kiếm dịch vụ"
          className="w-full rounded-xl border border-slate-200 px-3 py-3 text-sm outline-none focus:border-blue-500"
        />

        <div className="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
          <select
            value={sort}
            onChange={event => setSort(event.target.value)}
            aria-label="Sắp xếp dịch vụ"
            className="min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm"
          >
            <option value="default">Sắp xếp mặc định</option>
            <option value="price_asc">Giá thấp đến cao</option>
            <option value="price_desc">Giá cao đến thấp</option>
          </select>

          <input
            type="number"
            min="1"
            step="1"
            value={budget}
            onChange={event => setBudget(event.target.value)}
            placeholder="Giá tối đa / 1.000 lượt"
            aria-label="Giá tối đa trên 1000 lượt"
            className="min-w-0 rounded-xl border border-slate-200 px-3 py-2.5 text-sm"
          />
        </div>

        {(search || budget || sort !== 'default') && (
          <button
            type="button"
            onClick={() => {
              setSearch('')
              setBudget('')
              setSort('default')
            }}
            className="mt-2 text-xs font-bold text-blue-600"
          >
            Xóa bộ lọc
          </button>
        )}
      </div>

      {services.length > 1 && (
        <details className="rounded-2xl border border-blue-100 bg-blue-50/50 p-3">
          <summary className="cursor-pointer text-sm font-black text-blue-700">
            So sánh dịch vụ ({compared.length}/3)
          </summary>

          <p className="mt-2 text-xs text-slate-500">
            Chọn tối đa 3 dịch vụ để so sánh giá và giới hạn số lượng.
          </p>

          <div className="mt-3 max-h-48 space-y-2 overflow-y-auto">
            {services.map(item => {
              const checked = compareIds.includes(String(item.id))

              return (
                <label
                  key={item.id}
                  className="flex items-start gap-2 rounded-lg bg-white p-2 text-xs"
                >
                  <input
                    type="checkbox"
                    checked={checked}
                    disabled={!checked && compareIds.length >= 3}
                    onChange={() => toggle(item.id)}
                    className="mt-1 accent-blue-600"
                  />
                  <span className="min-w-0 break-words">
                    {item.name}
                  </span>
                </label>
              )
            })}
          </div>

          {compared.length > 0 && (
            <div className="mt-3 space-y-2">
              {compared.map(item => {
                const price = servicePrice(item)

                return (
                  <div
                    key={item.id}
                    className="rounded-xl border border-blue-100 bg-white p-3"
                  >
                    <div className="break-words text-sm font-black text-slate-800">
                      {item.name}
                    </div>

                    <div className="mt-2 text-base font-black text-blue-700">
                      {price === null
                        ? 'Liên hệ Admin'
                        : `${money(price)} / 1.000 lượt`}
                    </div>

                    <div className="mt-1 text-xs text-slate-600">
                      Tối thiểu: {Number(item.min_quantity).toLocaleString('vi-VN')}
                      {' · '}
                      Tối đa: {Number(item.max_quantity).toLocaleString('vi-VN')}
                    </div>

                    {item.description && (
                      <p className="mt-2 whitespace-pre-wrap break-words text-xs leading-5 text-slate-500">
                        {item.description}
                      </p>
                    )}

                    <button
                      type="button"
                      onClick={() => onSelect(String(item.id))}
                      className="mt-3 w-full rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white"
                    >
                      Chọn dịch vụ này
                    </button>
                  </div>
                )
              })}
            </div>
          )}

          {compared.length > 0 && (
            <button
              type="button"
              onClick={() => setCompareIds([])}
              className="mt-3 text-xs font-bold text-blue-700"
            >
              Xóa lựa chọn so sánh
            </button>
          )}
        </details>
      )}
    </div>
  )
}
