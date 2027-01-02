import assets from '../../assets/resource-brand-assets.json'
import { resourceBrandKey, resourceCategoryLabel } from '../../services/resourceBrands.mjs'

// Fallbacks are neutral category symbols, never fabricated brand logos.
function Fallback({ brand, size }) {
  const common = { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: '#475569', strokeWidth: 1.7, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true }
  if (brand === 'vpn-fake-ip' || brand === 'd-ch-v-thue-otp-nhi-u-qu-c-gia-va-d-ch-v') return <svg {...common}><path d="M12 3 3.8 6.8v5c0 4.1 3.6 7.5 8.2 9.2 4.6-1.7 8.2-5.1 8.2-9.2v-5L12 3Z"/><path d="m8.5 12 2.4 2.4 4.6-5"/></svg>
  if (brand === 'proxy') return <svg {...common}><circle cx="12" cy="5" r="2.5"/><circle cx="5" cy="19" r="2.5"/><circle cx="19" cy="19" r="2.5"/><path d="m12 7.5-5.8 9.3M12 7.5l5.8 9.3M7.5 19h9"/></svg>
  if (brand === 'vps') return <svg {...common}><rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.1M7 17.5h.1M12 6.5h5M12 17.5h5"/></svg>
  if (brand === 'chung-s-c-lien-quan') return <svg {...common}><path d="M8 6h8c3 0 4.5 2 5.4 6.8l.4 2.2c.5 2.9-2.4 4.6-4.3 2.6l-2.7-2.8H9.2l-2.7 2.8c-1.9 2-4.8.3-4.3-2.6l.4-2.2C3.5 8 5 6 8 6Z"/><path d="M7 9v4m-2-2h4m7.5-1h.1m2 2h.1"/></svg>
  if (brand === 'meitu-wink') return <svg {...common}><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8" cy="9" r="1.5"/><path d="m3 17 5-4 4 3 4-5 5 5"/></svg>
  return <svg {...common}><path d="m12 3 9 5v8l-9 5-9-5V8l9-5Z"/><path d="m3 8 9 5 9-5m-9 5v8"/></svg>
}

export default function ResourceBrandIcon({ category, name, size = 42, className = '' }) {
  const brand = resourceBrandKey(category, name)
  const asset = Object.hasOwn(assets, brand) ? assets[brand] : null
  const label = asset?.label || resourceCategoryLabel(brand)
  const inner = Math.round(size * 0.78)
  return <span title={label} className={`inline-flex shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-white ${className}`} style={{ width: size, height: size }} aria-hidden="true">
    {asset ? <img src={asset.src} alt="" draggable="false" width={inner} height={inner} className="object-contain" style={{ width: inner, height: inner }} /> : <Fallback brand={brand} size={inner} />}
  </span>
}
