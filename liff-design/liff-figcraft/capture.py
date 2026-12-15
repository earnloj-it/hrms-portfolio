# เก็บโครงหน้าจอ LIFF จริง (ตำแหน่ง สี ตัวอักษร) เป็น JSON + ภาพ  ·  ใช้: python capture.py <base-url> <outdir> [รหัสพนักงาน] [หน้า ...]
# ต้องเปิดเซิร์ฟเวอร์ตัวอย่าง (launch config acme-hrms-liff) ไว้ก่อน
import json, sys
from playwright.sync_api import sync_playwright

MAIN = __name__ == '__main__'
BASE, OUT = (sys.argv[1].rstrip('/'), sys.argv[2]) if MAIN else (None, None)
CODE = sys.argv[3] if len(sys.argv) > 3 else '70012'
ONLY = sys.argv[4:]

# (ชื่อไฟล์, ชื่อหน้า, ที่อยู่[, รหัสพนักงานที่ต้องใช้เปิดหน้านี้]) — ที่อยู่ขึ้นต้น ~ = หาลิงก์แรกที่ขึ้นต้นแบบนี้จากหน้าก่อนหน้า
PAGES = [
    ('me', 'ข้อมูลของฉัน', '/liff/me'), ('calendar', 'ปฏิทินเวลา', '/liff/me/calendar'), ('stats', 'สถิติ', '/liff/me/stats'),
    ('history', 'ประวัติคำขอ', '/liff/me/history'), ('holidays', 'วันหยุด', '/liff/holidays'),
    ('profile', 'ประวัติพนักงาน', '/liff/me/profile'), ('profile-edit', 'ประวัติพนักงาน แก้ไข', '~/liff/me/profile/'),
    ('tax', 'ลดหย่อนภาษี', '/liff/tax'), ('tax-edit', 'ลดหย่อนภาษี แก้ไข', '~/liff/tax/'),
    ('leave', 'ลางาน', '/liff/leave'), ('leave-new', 'ยื่นใบลา', '/liff/leave/new'),
    ('time', 'แจ้งเวลา', '/liff/time'), ('adjust', 'ใบบันทึกเวลา', '/liff/time/adjust'), ('ot', 'ขอ OT', '/liff/time/ot'),
    ('checkin', 'ลงเวลานอกสถานที่', '/liff/time/checkin'),
    ('news', 'ข่าวสาร', '/liff/news'), ('news-show', 'อ่านประกาศ', '~/liff/news/'),
    ('welfare', 'สวัสดิการ', '/liff/welfare'), ('soon', 'ยังไม่เปิดใช้', '/liff/soon/token'),
    ('approve', 'อนุมัติ', '/liff/approve'), ('ot-emergency', 'สั่ง OT เร่งด่วน', '/liff/approve/ot'),
    ('privacy', 'นโยบายข้อมูล', '/liff/privacy'), ('idle', 'หมดเวลาใช้งาน', '/liff/idle'),
    # สองหน้านี้ต้องใช้บัญชีอื่นในฐานข้อมูลตัวอย่าง: หัวหน้าฝ่ายบุคคล และคนที่ยังไม่กดยินยอม · หน้าผูกบัญชีเก็บด้วย capture_link.py
    ('hr', 'ฝ่ายบุคคลอนุมัติ', '/liff/hr', '70011'), ('consent', 'ยินยอมข้อมูล', '/liff/consent', '65012'),
    # ฝั่งหัวหน้าตอนมีรายการรออนุมัติ (ต้องมีคำขอค้างในฐานข้อมูลตัวอย่าง)
    ('boss-home', 'หน้าแรก หัวหน้า (มีรายการรอ)', '/liff/home', '70011'), ('boss-approve', 'อนุมัติ (มีรายการรอ)', '/liff/approve', '70011'),
]

EXTRACT = r'''() => {
  const notes = [];
  const rect = (b) => [b.left + scrollX, b.top + scrollY, b.width, b.height].map((n) => Math.round(n * 100) / 100);
  const px = (v) => parseFloat(v) || 0;
  const clear = (c) => !c || c === 'transparent' || /rgba\(.*,\s*0\)$/.test(c);
  function box(el, cs) {
    const s = {};
    if (!clear(cs.backgroundColor)) s.bg = cs.backgroundColor;
    if (cs.backgroundImage.includes('gradient')) s.gradient = cs.backgroundImage;
    else if (cs.backgroundImage !== 'none' && el.tagName !== 'SELECT') notes.push('ภาพพื้นหลัง: ' + el.className);
    const w = ['Top', 'Right', 'Bottom', 'Left'].map((k) => cs['border' + k + 'Style'] === 'none' ? 0 : px(cs['border' + k + 'Width']));
    if (w.some(Boolean)) { s.border = w; s.borderColor = cs['border' + ['Top', 'Right', 'Bottom', 'Left'][w.findIndex(Boolean)] + 'Color']; if (cs.borderTopStyle === 'dashed') s.dashed = true; }
    const r = [cs.borderTopLeftRadius, cs.borderTopRightRadius, cs.borderBottomRightRadius, cs.borderBottomLeftRadius].map(px);
    if (r.some(Boolean)) s.radius = r;
    if (cs.boxShadow !== 'none') s.shadow = cs.boxShadow;
    if (cs.outlineStyle !== 'none' && px(cs.outlineWidth) && !el.matches(':focus-visible')) { s.outline = px(cs.outlineWidth); s.outlineColor = cs.outlineColor; }
    if (px(cs.opacity) < 1) s.opacity = px(cs.opacity);
    if (cs.overflow !== 'visible') s.clip = true;
    return s;
  }
  const font = (cs) => ({ size: px(cs.fontSize), weight: +cs.fontWeight || 400, color: cs.color, lh: px(cs.lineHeight) || px(cs.fontSize) * 1.5,
    align: cs.textAlign, ls: px(cs.letterSpacing), deco: cs.textDecorationLine.includes('underline') });
  // กล่องที่ข้อความจัดชิดซ้าย กลาง ขวาอยู่ข้างใน: ตัวมันเองหรือบรรพบุรุษตัวแรกที่ไม่ใช่ inline และมีขนาดจริง
  function blockOf(el) {
    for (let e = el; e && e !== document.body; e = e.parentElement) {
      const d = getComputedStyle(e).display, b = e.getBoundingClientRect();
      if (!d.startsWith('inline') && d !== 'contents' && b.width > 0) return e;
      if (d.startsWith('inline-') && b.width > 0) return e;
    }
    return document.body;
  }
  function texts(node, el, cs, out) {
    const raw = node.textContent.replace(/\s+/g, ' ');
    if (!raw.trim()) return;
    const range = document.createRange(); range.selectNodeContents(node);
    const rs = [...range.getClientRects()].filter((r) => r.width > 0.5);
    if (!rs.length) return;
    const lines = new Set(rs.map((r) => Math.round(r.top))).size;
    out.push({ text: raw.trim(), rect: rect(range.getBoundingClientRect()), lines, font: font(cs),
      nowrap: cs.whiteSpace === 'nowrap', block: rect(blockOf(el).getBoundingClientRect()) });
  }
  function walk(el) {
    const cs = getComputedStyle(el);
    if (cs.display === 'none' || cs.visibility === 'hidden' || ['SCRIPT', 'STYLE', 'TEMPLATE'].includes(el.tagName)) return null;
    const shut = el.closest('details:not([open])');  // ส่วนที่พับอยู่: เก็บแค่หัวข้อ
    if (shut && shut !== el && !el.closest('summary')) return null;
    const b = el.getBoundingClientRect();
    const n = { tag: el.tagName.toLowerCase(), cls: (el.getAttribute('class') || '').trim(), rect: rect(b), box: box(el, cs), kids: [] };
    if (el.tagName === 'svg' || el.tagName === 'SVG') {
      const use = el.querySelector('use');
      if (!use) { notes.push('svg ที่ไม่ใช่ชุดไอคอน'); return null; }
      return { icon: use.getAttribute('href').replace('#i-', ''), rect: rect(b), color: cs.color };
    }
    if (['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)) {
      if (el.type === 'hidden' || px(cs.opacity) === 0) return null;
      n.control = el.tagName === 'SELECT' ? 'select' : el.tagName === 'TEXTAREA' ? 'textarea' : el.type;
      n.value = el.tagName === 'SELECT' ? (el.selectedOptions[0]?.text || '').trim() : el.value;
      n.placeholder = el.placeholder || ''; n.checked = !!el.checked; n.font = font(cs);
      n.pad = [px(cs.paddingTop), px(cs.paddingLeft)];
      return n;
    }
    if (el.tagName === 'IMG') { n.image = true; return n; }
    const before = getComputedStyle(el, '::before'), after = getComputedStyle(el, '::after');
    for (const [p, name] of [[before, 'before'], [after, 'after']]) {
      const c = p.content;
      if (!c || c === 'none' || c === 'normal') continue;
      const str = c.replace(/^"|"$/g, '');
      if (str.trim()) n.kids.push({ pseudo: str, color: p.color, font: font(p) });
      else if (el.matches('.tile')) n.arrow = true;
      else if (px(p.width) || px(p.height)) notes.push(`ส่วนตกแต่ง ::${name} ของ ${el.className}`);
    }
    for (const child of el.childNodes) {
      if (child.nodeType === 3) texts(child, el, cs, n.kids);
      else if (child.nodeType === 1) { const k = walk(child); if (k) n.kids.push(k); }
    }
    if (!b.width && !b.height && !n.kids.length) return null;
    return n;
  }
  const root = walk(document.body);
  return { title: document.title, url: location.pathname, width: innerWidth, height: document.documentElement.scrollHeight, root, notes: [...new Set(notes)] };
}'''

if MAIN:
    with sync_playwright() as p:
        browser = p.chromium.launch()
        page = browser.new_context(viewport={'width': 375, 'height': 812}, device_scale_factor=2).new_page()
        page.goto(f'{BASE}/demo-liff/{CODE}')
        report = []
        for key, title, path, *who in PAGES:
            if ONLY and key not in ONLY: continue
            if who: page.goto(f'{BASE}/demo-liff/{who[0]}')
            if path.startswith('~'):
                hrefs = page.eval_on_selector_all('a[href]', 'els => els.map(e => new URL(e.href).pathname)')
                found = [h for h in hrefs if h.startswith(path[1:]) and h != path[1:] and not h.endswith('/new')]
                if not found: report.append((key, 'ไม่มีลิงก์ให้เปิด', '')); continue
                path = found[0]
            r = page.goto(BASE + path, wait_until='networkidle')
            page.evaluate('document.fonts.ready')
            data = page.evaluate(EXTRACT)
            ok = r.status == 200 and data['url'] == path
            report.append((key, r.status, data['url'] + ('' if ok else '  <- ไม่ใช่หน้าที่ขอ') + (' · ' + '; '.join(data['notes']) if data['notes'] else '')))
            if not ok: continue
            data['name'] = title
            json.dump(data, open(f'{OUT}/{key}.json', 'w', encoding='utf-8'), ensure_ascii=False)
            page.screenshot(path=f'{OUT}/{key}.real.png', full_page=True)
        browser.close()
    for row in report: print(*row)
