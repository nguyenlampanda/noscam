import { useState } from 'react'
import AdminPromotionCodes from './AdminPromotionCodes'
import AdminTopupPromotions from './AdminTopupPromotions'

export default function AdminPromotionCenter() {
  const [tab, setTab] = useState('codes')
  return <section className="space-y-3">
    <div className="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 bg-slate-50 p-1">
      {[
        ['codes', 'Mã khuyến mãi'],
        ['automatic', 'Khuyến mãi tự động'],
      ].map(([key,label]) => <button
        key={key}
        type="button"
        aria-pressed={tab === key}
        onClick={() => setTab(key)}
        className={`min-h-10 rounded-lg px-2 text-xs font-bold transition sm:text-sm ${
          tab === key
            ? 'bg-blue-600 text-white'
            : 'bg-white text-slate-600 hover:bg-blue-50'
        }`}
      >{label}</button>)}
    </div>
    {tab === 'codes' ? <AdminPromotionCodes/> : <AdminTopupPromotions/>}
  </section>
}
