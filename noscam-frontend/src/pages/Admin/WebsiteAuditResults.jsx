export default function WebsiteAuditResults({ result }) {
  const snapshot = result?.snapshot

  if (!result?.available || result.stale) {
    return (
      <div className="rounded-xl border border-slate-200 p-4">
        <h3 className="font-bold">Website Audit tự động</h3>
        <p className="mt-2 text-sm text-slate-500">
          Chưa có kết quả kiểm tra mới từ VPS.
        </p>
      </div>
    )
  }

  const checks = [...(snapshot?.checks || [])].sort(
    (a, b) => {
      const priority = item =>
        item.passed ? 2 :
          item.severity === 'critical' ? 0 : 1

      return priority(a) - priority(b)
    }
  )

  return (
    <div className="space-y-4 rounded-xl border border-slate-200 p-4">
      <h3 className="font-bold">Website Audit tự động</h3>

      <p className="text-xs text-slate-500">
        Cập nhật: {
          new Date(snapshot.checked_at)
            .toLocaleString('vi-VN')
        }
      </p>

      <div className="grid grid-cols-3 gap-2">
        {[
          ['Đạt', snapshot.passed, 'text-emerald-600'],
          ['Nghiêm trọng', snapshot.critical, 'text-red-600'],
          ['Cần cải thiện', snapshot.warnings, 'text-amber-600'],
        ].map(([label, value, color]) => (
          <div key={label} className="rounded-lg border border-slate-200 p-3">
            <p className="text-xs text-slate-500">{label}</p>
            <p className={`mt-1 text-2xl font-bold ${color}`}>
              {value}
            </p>
          </div>
        ))}
      </div>

      <div className="max-h-96 overflow-auto">
        {checks.map((item, index) => (
          <div
            key={index}
            className="flex justify-between gap-3 border-b py-3 text-sm"
          >
            <div>
              <p>{item.label}</p>
              {item.detail && (
                <p className="text-xs text-slate-500">
                  {item.detail}
                </p>
              )}
            </div>

            <strong className={
              item.passed
                ? 'text-emerald-600'
                : item.severity === 'critical'
                  ? 'text-red-600'
                  : 'text-amber-600'
            }>
              {item.passed ? 'PASS' : 'CHECK'}
            </strong>
          </div>
        ))}
      </div>

      <p className="text-xs text-slate-500">
        Kiểm tra kỹ thuật một số URL đại diện.
        Không xác nhận trạng thái lập chỉ mục Google.
      </p>
    </div>
  )
}
