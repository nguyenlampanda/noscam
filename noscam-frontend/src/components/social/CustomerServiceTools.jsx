export default function CustomerServiceTools({
  sort,
  setSort,
  budget,
  setBudget,
}) {
  return (
    <div className="mb-3">
      <div className="rounded-2xl border border-slate-200 bg-white p-3">
        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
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
            type="text"
            inputMode="numeric"
            onKeyDown={event => {
              if (event.key === 'Enter') event.preventDefault()
            }}
            value={budget}
            onChange={event => setBudget(event.target.value.replace(/[^0-9]/g, ''))}
            placeholder="Giá tối đa / 1.000 lượt"
            aria-label="Giá tối đa trên 1000 lượt"
            className="min-w-0 rounded-xl border border-slate-200 px-3 py-2.5 text-sm"
          />
        </div>

        {(budget || sort !== 'default') && (
          <button
            type="button"
            onClick={() => {
              setBudget('')
              setSort('default')
            }}
            className="mt-2 text-xs font-bold text-blue-600"
          >
            Xóa bộ lọc
          </button>
        )}
      </div>

    </div>
  )
}
