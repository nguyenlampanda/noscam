function LoadingState() {
  return (
    <section
      role="status"
      aria-live="polite"
      aria-atomic="true"
      className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"
    >
      <div className="flex items-center gap-3">
        <span
          aria-hidden="true"
          className="h-9 w-9 shrink-0 rounded-full border-[3px] border-slate-100 border-t-[#175cff] motion-safe:animate-spin"
        />

        <div className="min-w-0">
          <h2 className="text-base font-semibold text-slate-900">
            Đang kiểm tra dữ liệu
          </h2>
          <p className="mt-1 text-sm text-slate-500">
            Vui lòng chờ trong giây lát...
          </p>
        </div>
      </div>

      <div
        aria-hidden="true"
        className="mt-5 h-1.5 overflow-hidden rounded-full bg-slate-100"
      >
        <div className="h-full w-1/3 rounded-full bg-gradient-to-r from-[#175cff] to-cyan-500 motion-safe:animate-pulse" />
      </div>

      <p className="mt-4 text-xs leading-5 text-slate-500">
        Hệ thống đang đối chiếu các tín hiệu hiện có.
        Quá trình này không xác định một cá nhân hoặc
        tổ chức là lừa đảo.
      </p>
    </section>
  )
}

export default LoadingState
