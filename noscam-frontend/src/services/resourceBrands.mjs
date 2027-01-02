// Presentation-only: supplier category and product names are not trusted as URLs.
const aliases = Object.freeze({ 'chat-gpt': 'chatgpt', cusor: 'cursor', capcut: 'capcut-pro', khac: 'other', vpn: 'vpn-fake-ip', 'microsoft365': 'microsoft-365', 'memrise': 'memrise-pro', 'google-drive': 'driver' })
const labels = Object.freeze({ chatgpt: 'ChatGPT', claude: 'Claude', gemini: 'Gemini', grok: 'Grok', deepseek: 'DeepSeek', muse: 'Muse AI', cursor: 'Cursor', codex: 'Codex', kiro: 'Kiro', github: 'GitHub', veo: 'Veo', kling: 'Kling AI', heygen: 'HeyGen', elevenlabs: 'ElevenLabs', 'capcut-pro': 'CapCut Pro', canva: 'Canva', adobe: 'Adobe', figma: 'Figma', 'meitu-wink': 'Meitu / Wink', gamma: 'Gamma', youtube: 'YouTube', netflix: 'Netflix', spotify: 'Spotify', xbox: 'Xbox', 'chung-s-c-lien-quan': 'Liên Quân', 'microsoft-365': 'Microsoft 365', driver: 'Google Drive', zoom: 'Zoom', duolingo: 'Duolingo', 'memrise-pro': 'Memrise', 'vpn-fake-ip': 'VPN', proxy: 'Proxy', vps: 'VPS', 'gpm-login': 'GPM Login', other: 'Khác', software: 'Phần mềm', 'd-ch-v-thue-otp-nhi-u-qu-c-gia-va-d-ch-v': 'Dịch vụ xác minh' })
const specific = new Set(['chatgpt','claude','gemini','grok','deepseek','muse','cursor','codex','kiro','github','veo','kling','heygen','elevenlabs','capcut-pro','canva','adobe','figma','gamma','youtube','netflix','spotify','xbox','driver','microsoft-365','zoom','duolingo','memrise-pro','gpm-login'])
export function normalizeResourceCategory(category) {
  const key = typeof category === 'string' ? category.trim().toLowerCase() : ''
  return Object.hasOwn(aliases, key) ? aliases[key] : key || 'other'
}
export function resourceCategoryLabel(category) {
  const key = normalizeResourceCategory(category)
  return Object.hasOwn(labels, key) ? labels[key] : 'Tài nguyên khác'
}
const productBrands = [
  [/\b(?:9\s*proxy)\b/i, '9proxy'], [/\bcli\s*proxy\b/i, 'cliproxy'],
  [/\b(?:nord\s*vpn)\b/i, 'nordvpn'], [/\bexpress\s*vpn\b/i, 'expressvpn'], [/\bsurf\s*shark\b/i, 'surfshark'], [/\bproton\s*vpn\b/i, 'protonvpn'], [/\badguard\b/i, 'adguard'], [/\bnorton\b/i, 'norton'], [/\b(?:hma\s*vpn|hidemyass)\b/i, 'hma'], [/\bhotspot\s*shield\b/i, 'hotspotshield'], [/\b(?:pia\s*vpn|private internet access)\b/i, 'privateinternetaccess'], [/\bpure\s*vpn\b/i, 'purevpn'],
  [/\bgoogle\s*flow\b/i, 'google-flow'], [/\bgoogle\s*drive\b/i, 'driver'], [/\b(?:hotmail|outlook)\b/i, 'outlook'], [/\blinkedin\b/i, 'linkedin'], [/\blocket\b/i, 'locket'], [/\bmeitu\b/i, 'meitu'], [/\bwink\b/i, 'wink'],
  [/\bcap\s*cut\b/i, 'capcut-pro'], [/\bcanva\b/i, 'canva'], [/\badobe\b/i, 'adobe'], [/\bfigma\b/i, 'figma'], [/\bchat\s*gpt\b/i, 'chatgpt'], [/\bclaude\b/i, 'claude'], [/\bgemini\b/i, 'gemini'], [/\bgrok\b/i, 'grok'], [/\bdeep\s*seek\b/i, 'deepseek'], [/\b(?:muse ai|automuse)\b/i, 'muse'], [/\bcursor\b/i, 'cursor'], [/\bcodex\b/i, 'codex'], [/\bkiro\b/i, 'kiro'], [/\bgithub\b/i, 'github'], [/\bveo\s*3?\b/i, 'veo'], [/\bkling\b/i, 'kling'], [/\bheygen\b/i, 'heygen'], [/\belevenlabs\b/i, 'elevenlabs'], [/\bgamma\b/i, 'gamma'], [/\byoutube\b/i, 'youtube'], [/\bnetflix\b/i, 'netflix'], [/\bspotify\b/i, 'spotify'], [/\bxbox\b/i, 'xbox'], [/\b(?:microsoft\s*365|office\s*365)\b/i, 'microsoft-365'], [/\bzoom\b/i, 'zoom'], [/\bduolingo\b/i, 'duolingo'], [/\bmemrise\b/i, 'memrise-pro'], [/\bgpm\s*login\b/i, 'gpm-login'],
]
export function resourceBrandKey(category, productName = '') {
  const key = normalizeResourceCategory(category)
  const name = typeof productName === 'string' ? productName.normalize('NFKC') : ''
  // Only refine the supplier's mixed/ambiguous categories using the product name.
  // Explicit brand categories take priority over words in a competing product's title.
  if (key === 'veo' && /\bgoogle\s*flow\b/i.test(name)) return 'google-flow'
  if (specific.has(key)) return key
  if (['other','software','vpn-fake-ip','proxy','meitu-wink'].includes(key)) {
    const match = productBrands.find(([regex]) => regex.test(name))
    if (match) return match[1]
    if (key === 'other' && /\bproxy\b/i.test(name)) return 'proxy'
    if (key === 'other' && /\bvpn\b/i.test(name)) return 'vpn-fake-ip'
  }
  return Object.hasOwn(labels, key) ? key : 'other'
}
