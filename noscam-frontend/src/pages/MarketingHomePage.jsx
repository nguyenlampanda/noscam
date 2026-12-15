import { Link, Navigate, useLocation } from 'react-router-dom'
import PlatformIcon from '../components/social/PlatformIcon'
import { readServiceFilters } from '../seo/serviceLinks.mjs'
import HomeSeoContent from '../seo/HomeSeoContent'
import './MarketingHomePage.css'

const platforms = [
  { key: 'facebook', name: 'Facebook', desc: 'Follow · Like · View', color: '#1877f2' },
  { key: 'tiktok', name: 'TikTok', desc: 'Follow · Tim · View', color: '#111827' },
  { key: 'instagram', name: 'Instagram', desc: 'Follow · Like · View', color: '#d62976' },
  { key: 'youtube', name: 'YouTube', desc: 'Người đăng ký và dịch vụ', color: '#ff0033' },
  { key: 'threads', name: 'Threads', desc: 'Người theo dõi và tương tác', color: '#111827' },
  { key: 'twitter', name: 'X / Twitter', desc: 'Người theo dõi và tương tác', color: '#111827' },
]

function Icon({ name, size = 24 }) {
  const paths = {
    arrow: <><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></>,
    shield: <><path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6z"/><path d="m8 12 3 3 5-6"/></>,
    wallet: <><rect x="3" y="5" width="18" height="15" rx="3"/><path d="M3 9h18M16 14h2"/></>,
    chart: <><path d="M3 3v18h18M7 15l5-5 4 3 5-7"/></>,
    layers: <><path d="m12 3 9 5-9 5-9-5zM3 12l9 5 9-5M3 16l9 5 9-5"/></>,
    user: <><circle cx="12" cy="7" r="4"/><path d="M4 21v-3a8 8 0 0 1 16 0v3"/></>,
    check: <path d="m5 12 4 4L19 6"/>,
    support: <><path d="M3 13v-2a9 9 0 0 1 18 0v2M21 16c0 4-4 5-9 5"/><rect x="3" y="11" width="4" height="7" rx="2"/><rect x="17" y="11" width="4" height="7" rx="2"/></>,
    search: <><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></>,
  }

  return (
    <svg width={size} height={size} viewBox="0 0 24 24"
      fill="none" stroke="currentColor" strokeWidth="1.8"
      strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      {paths[name]}
    </svg>
  )
}

function BrandIcon({ platform, className = '' }) {
  return <PlatformIcon platform={platform} className={`mh-brand-icon ${className}`} />
}

function DashboardPreview() {
  return (
    <div className="mh-visual">
      <div className="mh-orbit mh-orbit-one"/>
      <div className="mh-orbit mh-orbit-two"/>

      {platforms.map((p, i) => (
        <div key={p.key} className={`mh-floating mh-floating-${i}`}>
          <BrandIcon platform={p.key}/>
        </div>
      ))}

      <div className="mh-dashboard">
        <div className="mh-dashboard-top">
          <div className="mh-window-dots"><i/><i/><i/></div>
          <span>noscam.vn</span>
          <Icon name="shield" size={15}/>
        </div>

        <div className="mh-dashboard-body">
          <aside className="mh-demo-sidebar">
            <img src="/brand-avatar-v1.webp" alt="" width="36" height="36"/>
            {['layers', 'chart', 'wallet', 'user'].map((name, i) => (
              <div key={name} className={i === 0 ? 'active' : ''}>
                <Icon name={name} size={19}/>
              </div>
            ))}
          </aside>

          <div className="mh-demo-main">
            <div className="mh-demo-caption">GIAO DIỆN MINH HỌA</div>
            <h2>Quản lý dịch vụ</h2>
            <p>Khám phá các nền tảng mạng xã hội</p>

            <div className="mh-demo-platforms">
              {platforms.slice(0, 4).map(p => (
                <div key={p.key}>
                  <BrandIcon platform={p.key}/>
                  <span>{p.name}</span>
                </div>
              ))}
            </div>

            <div className="mh-demo-chart">
              <div className="mh-demo-chart-title">
                <div>
                  <small>QUẢN LÝ TIẾN ĐỘ</small>
                  <strong>Theo dõi đơn hàng</strong>
                </div>
                <Icon name="chart" size={21}/>
              </div>

              <svg viewBox="0 0 320 100" role="img"
                aria-label="Biểu đồ minh họa tiến độ, không phải dữ liệu thực">
                {[20, 45, 70, 95].map(y => (
                  <path key={y} d={`M0 ${y}H320`} stroke="#e8eff9"/>
                ))}
                <path d="M0 85C35 85 45 56 75 63S120 83 145 48S190 58 220 32S280 45 320 5V100H0Z"
                  fill="#e4efff"/>
                <path d="M0 85C35 85 45 56 75 63S120 83 145 48S190 58 220 32S280 45 320 5"
                  fill="none" stroke="#3478f6" strokeWidth="3" strokeLinecap="round"/>
              </svg>
            </div>

            <div className="mh-demo-status">
              <span><Icon name="check" size={15}/></span>
              <div>
                <strong>Theo dõi trực tuyến</strong>
                <small>Thông tin đơn hàng tại một nơi</small>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div className="mh-float-note">
        <div><Icon name="shield" size={23}/></div>
        <span><strong>Chi phí minh bạch</strong><small>Kiểm tra trước khi đặt đơn</small></span>
      </div>
    </div>
  )
}

export default function MarketingHomePage() {
  const location = useLocation()
  const filters = readServiceFilters(location.search)

  if (filters.platform) {
    return <Navigate replace to={`/social-services${location.search}${location.hash}`}/>
  }

  return (
    <div className="mh-page">
      <section className="mh-hero">
        <div className="mh-container mh-hero-grid">
          <div className="mh-hero-copy">
            <div className="mh-eyebrow">
              <span/> NỀN TẢNG DỊCH VỤ MẠNG XÃ HỘI
            </div>

            <h1>
              Phát triển<br/>
              mạng xã hội.<br/>
              <em>Cùng NoScam.vn</em>
            </h1>

            <p className="mh-hero-desc">
              Tăng follow, like, view và khám phá các giải pháp
              mạng xã hội. Đặt dịch vụ trực tuyến, quản lý dễ dàng
              và theo dõi đơn hàng tại một nơi.
            </p>

            <div className="mh-actions">
              <Link className="mh-button mh-primary" to="/social-services">
                Bắt đầu ngay <Icon name="arrow" size={20}/>
              </Link>
              <Link className="mh-button mh-secondary" to="/login">
                Đăng nhập
              </Link>
            </div>

            <div className="mh-trust">
              <span><Icon name="check" size={16}/> Bảng giá minh bạch</span>
              <span><Icon name="check" size={16}/> Hỗ trợ khách hàng</span>
            </div>
          </div>

          <DashboardPreview/>
        </div>
      </section>

      <section className="mh-brand-strip">
        <div className="mh-container">
          <p>KẾT NỐI VỚI CÁC NỀN TẢNG PHỔ BIẾN</p>
          <div className="mh-brand-row">
            {platforms.map(p => (
              <Link key={p.key} to={`/social-services?platform=${p.key}`}>
                <BrandIcon platform={p.key}/>
                <strong>{p.name}</strong>
              </Link>
            ))}
          </div>
        </div>
      </section>

      <section className="mh-section mh-container">
        <div className="mh-section-heading">
          <div>
            <div className="mh-kicker">KHÁM PHÁ DỊCH VỤ</div>
            <h2>Mọi nền tảng.<br/>Một hệ thống.</h2>
          </div>
          <p>Chọn mạng xã hội bạn muốn phát triển và khám phá
            danh mục dịch vụ đang được cung cấp.</p>
        </div>

        <div className="mh-platform-grid">
          {platforms.map(p => (
            <Link key={p.key}
              to={`/social-services?platform=${p.key}`}
              className="mh-platform-card"
              style={{ '--brand': p.color }}>
              <div className="mh-platform-art">
                <BrandIcon platform={p.key}/>
                <div className="mh-art-ring"/>
              </div>
              <div className="mh-platform-info">
                <div>
                  <h3>{p.name}</h3>
                  <p>{p.desc}</p>
                </div>
                <span className="mh-arrow-circle"><Icon name="arrow" size={20}/></span>
              </div>
            </Link>
          ))}
        </div>
      </section>

      <section className="mh-feature-section">
        <div className="mh-container mh-section">
          <div className="mh-center">
            <div className="mh-kicker">TRẢI NGHIỆM NOSCAM.VN</div>
            <h2>Dịch vụ tăng tương tác<br/>và nhiều tiện ích khác.</h2>
            <p>Khám phá các tiện ích phục vụ nhu cầu trực tuyến của bạn.</p>
          </div>

          <div className="mh-bento">
            <article className="mh-bento-main">
              <div className="mh-feature-icon"><Icon name="chart" size={30}/></div>
              <h3>Quản lý dịch vụ.<br/>Theo cách của bạn.</h3>
              <p>Lựa chọn dịch vụ, xem chi phí, đặt đơn
                và theo dõi tiến độ trên cùng một hệ thống.</p>
              <Link to="/social-services">Khám phá ngay <Icon name="arrow" size={18}/></Link>

              <div className="mh-bento-graphic">
                {[30, 45, 38, 66, 58, 83, 100].map((h, i) => (
                  <i key={i} style={{height: `${h}%`}}/>
                ))}
              </div>
            </article>

            <article className="mh-bento-light">
              <div className="mh-feature-icon"><Icon name="shield" size={29}/></div>
              <h3>Kiểm tra lừa đảo</h3>
              <p>Tra cứu thông tin cảnh báo trước khi giao dịch trực tuyến.</p>
              <Link to="/search">Tra cứu ngay <Icon name="arrow" size={18}/></Link>
            </article>

            <article className="mh-bento-light mh-bento-purple">
              <div className="mh-feature-icon"><Icon name="layers" size={29}/></div>
              <h3>Dịch vụ số</h3>
              <p>Khám phá các dịch vụ và giải pháp hỗ trợ tài khoản.</p>
              <Link to="/social-services?platform=digital">Xem dịch vụ <Icon name="arrow" size={18}/></Link>
            </article>
          </div>
        </div>
      </section>

      <section className="mh-section mh-container">
        <div className="mh-center">
          <div className="mh-kicker">BẮT ĐẦU THẬT ĐƠN GIẢN</div>
          <h2>Chỉ với 3 bước.</h2>
        </div>

        <div className="mh-steps">
          {[
            ['user', 'Tạo tài khoản', 'Đăng ký tài khoản trên NoScam.vn.', '/register'],
            ['wallet', 'Nạp số dư', 'Nạp tiền bằng phương thức được hỗ trợ.', '/wallet'],
            ['layers', 'Đặt dịch vụ', 'Chọn dịch vụ phù hợp và theo dõi đơn.', '/social-services'],
          ].map(([icon, title, desc, to], i) => (
            <Link className="mh-step" to={to} key={title}>
              <div className="mh-step-icon"><Icon name={icon} size={30}/></div>
              <small>BƯỚC 0{i + 1}</small>
              <h3>{title}</h3>
              <p>{desc}</p>
            </Link>
          ))}
        </div>
      </section>

      <div className="mh-seo-content">
        <HomeSeoContent/>
      </div>

      <section className="mh-container mh-bottom">
        <div className="mh-final-cta">
          <div>
            <div className="mh-kicker">NOSCAM.VN</div>
            <h2>Sẵn sàng bắt đầu?</h2>
            <p>Khám phá dịch vụ phù hợp với nhu cầu của bạn.</p>
          </div>
          <div className="mh-actions">
            <Link className="mh-button mh-white-button" to="/social-services">
              Xem dịch vụ <Icon name="arrow" size={19}/>
            </Link>
            <a className="mh-button mh-outline-white" href="https://zalo.me/0909172556">
              Zalo: 0909.172.556
            </a>
          </div>
        </div>
      </section>
    </div>
  )
}
