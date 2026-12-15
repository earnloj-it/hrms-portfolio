# แปลง JSON จาก capture.py เป็นเฟรมใน liff.figcraft (เพิ่มเข้าไฟล์เดิม ไม่สร้างใหม่)
# ใช้: python convert.py <figcraft-cli> <liff.figcraft> <capdir> <หน้า> [หน้า ...]
import copy, json, re, subprocess, sys
from build import COLORS, TYPE, FONT, ICONS, scale, var, rect as rect_path, circ, lerp, rings, slot

CLI, FILE, CAP, KEYS = sys.argv[1], sys.argv[2], sys.argv[3], sys.argv[4:]
ICONS = dict(ICONS,
    approve='M14 3.5H7.5A2.5 2.5 0 0 0 5 6v12a2.5 2.5 0 0 0 2.5 2.5h9A2.5 2.5 0 0 0 19 18V8.5zM14 3.5v5h5M9 14.5l2 2 4-4',
    alert=circ(12, 12, 8.5) + 'M12 7.5v5M12 16v.1', edit='M4 20h4L19.5 8.5l-4-4L4 16zM13.5 6.5l4 4',
    pin='M12 21s-6.5-5.6-6.5-10.5a6.5 6.5 0 0 1 13 0C18.5 15.4 12 21 12 21z' + circ(12, 10.5, 2.3),
    back='M14.5 6l-6 6 6 6', chevron='M6 9.5l6 6 6-6')
HEX = {v: k for k, v in COLORS.items()}

def color(css):
    m = re.match(r'rgba?\(([^)]+)\)', css or '')
    if not m: return '#000000'
    p = [float(x) for x in re.split(r'[,\s/]+', m.group(1).strip())]
    h = '#' + ''.join(f'{round(c):02x}' for c in p[:3])
    if len(p) > 3 and p[3] < 1: return h + f'{round(p[3] * 255):02x}'
    return var(HEX[h]) if h in HEX else h

def effects(css):
    out = []
    for part in re.split(r',(?![^(]*\))', css):
        c = re.search(r'rgba?\([^)]+\)', part)
        n = [float(x) for x in re.findall(r'(-?[\d.]+)px', part)] + [0, 0, 0, 0]
        col = color(c.group(0)) if c else '#00000033'
        out.append({'type': 'innerShadow' if 'inset' in part else 'dropShadow', 'color': col if isinstance(col, str) else COLORS[col['$var']],
                    'offset': [n[0], n[1]], 'radius': n[2], 'spread': n[3]})
    return out

def gradient(css, h):  # ไล่สีบนลงล่าง: อ่านตำแหน่งจุดสี (px, %, calc(100% - Npx)) แล้วเก็บเป็นจุดระยะเท่ากัน
    pts = []
    for col, pos in re.findall(r'(rgba?\([^)]+\))\s*(calc\([^)]*\)|[\d.]+(?:px|%))?', css):
        c = color(col); c = COLORS[c['$var']] if isinstance(c, dict) else c
        m = re.match(r'calc\(100% - ([\d.]+)px\)', pos)
        y = h - float(m.group(1)) if m else float(pos[:-1]) * h / 100 if pos.endswith('%') else float(pos[:-2]) if pos else None
        pts.append([y, c[:7]])
    if pts[0][0] is None: pts[0][0] = 0
    if pts[-1][0] is None: pts[-1][0] = h
    for k, p in enumerate(pts):  # จุดที่ไม่บอกตำแหน่ง: แบ่งเท่ากันระหว่างจุดข้างเคียง
        if p[0] is None:
            nxt = next(q for q in range(k, len(pts)) if pts[q][0] is not None)
            p[0] = pts[k - 1][0] + (pts[nxt][0] - pts[k - 1][0]) / (nxt - k + 1)
    out = []
    for s in range(25):
        y = h * s / 24
        seg = next(((a, b) for a, b in zip(pts, pts[1:]) if a[0] <= y <= b[0]), None)
        out.append(lerp(seg[0][1], seg[1][1], (y - seg[0][0]) / ((seg[1][0] - seg[0][0]) or 1)) if seg else (pts[0][1] if y < pts[0][0] else pts[-1][1]))
    return {'type': 'linearGradient', 'stops': out, 'from': [0.5, 0], 'to': [0.5, 1]}

def style_of(f):  # สไตล์ตัวอักษรที่ขนาดและน้ำหนักตรงกัน
    for name, (size, weight, *_ ) in TYPE.items():
        if abs(size - f['size']) < 0.15 and weight == f['weight'] and name not in ('อักษรย่อ', 'ชื่อระบบ'): return name

texts = []  # (spec, ชื่อสไตล์) ไว้ผูกสไตล์รอบสอง
def text(t, ox, oy, pw):
    f, (x, y, w, h) = t['font'], t['rect']
    p = {'fontFamily': FONT, 'fontSize': f['size'], 'fontWeight': f['weight'], 'lineHeight': round(f['lh'], 2), 'fill': color(f['color'])}
    if f['ls']: p['letterSpacing'] = f['ls']
    if f['deco']: p['textDecoration'] = 'underline'
    n = {'type': 'text', 'text': t['text'], 'name': t['text'][:40], 'x': round(x - ox, 2), 'y': round(y - oy, 2), 'props': p}
    bx, _, bw, _ = t['block']
    left, right = x - bx, (bx + bw) - (x + w)
    if bw <= 0: pass  # ไม่รู้กล่องที่ครอบ: วางตามตำแหน่งที่วัดได้
    elif t['lines'] > 1:  # หลายบรรทัด: กว้างเท่ากล่องที่ครอบ สูงตามข้อความ
        n.update(width=round(max(bw - 2 * (x - bx), w), 2)); p.update(textAutoResize='height', textAlign={'center': 'center', 'right': 'right', 'end': 'right'}.get(f['align'], 'left'))
    elif f['align'] == 'center' or (abs(left - right) < 1.5 and left > 2):  # กึ่งกลาง: ยึดกลางกล่อง ฟอนต์เปลี่ยนก็ยังอยู่กลาง
        n.update(x=round(bx - ox, 2), width=round(bw, 2)); p.update(textAutoResize='height', textAlign='center')
    elif f['align'] in ('right', 'end') or (right < 1.5 and left > 6):  # ชิดขวา: ยึดขอบขวา
        n.update(x=round(x - ox - 24, 2), width=round(w + 24, 2)); p.update(textAutoResize='height', textAlign='right')
    texts.append((n, style_of(f)))
    return n

def icon(name, x, y, size, col):
    k = size / 24
    return {'type': 'frame', 'name': f'ไอคอน/{name}', 'x': x, 'y': y, 'width': size, 'height': size, 'props': {'fill': 'none', 'clip': False},
            '_comp': {'key': f'ไอคอน/{name}', 'kind': 'icon', 'name': name, 'size': size, 'color': col},
            'children': [{'type': 'vector', 'name': name, 'x': 0, 'y': 0, 'path': scale(ICONS[name], k),
                          'props': {'fill': 'none', 'stroke': col, 'strokeWeight': round(1.75 * k, 2), 'strokeCap': 'round', 'strokeJoin': 'round'}}]}

def frame_props(b, h=0):
    p = {'fill': color(b['bg']) if 'bg' in b else 'none', 'clip': bool(b.get('clip'))}
    if 'gradient' in b: p['fills'] = [gradient(b['gradient'], h)]; del p['fill']
    if 'border' in b:
        t, r, bo, l = b['border']
        p.update(stroke=color(b['borderColor']), strokeAlign='inside')
        if t == r == bo == l: p['strokeWeight'] = t
        else: p.update(strokeTopWeight=t, strokeRightWeight=r, strokeBottomWeight=bo, strokeLeftWeight=l)
        if b.get('dashed'): p['dashes'] = [3, 3]
    elif 'outline' in b: p.update(stroke=color(b['outlineColor']), strokeWeight=b['outline'], strokeAlign='outside')
    if 'radius' in b: p['cornerRadius'] = [min(r, 999) for r in b['radius']]
    if 'shadow' in b: p['effects'] = effects(b['shadow'])
    if 'opacity' in b: p['opacity'] = b['opacity']
    return p

NAMES = {'section': 'การ์ด', 'header': 'หัว', 'main': 'เนื้อหา', 'button': 'ปุ่ม', 'a': 'ลิงก์', 'label': 'ป้ายช่อง', 'table': 'ตาราง', 'tr': 'แถว', 'nav': 'เมนู', 'form': 'ฟอร์ม', 'fieldset': 'กลุ่มช่อง'}
def control(n, ox, oy):
    x, y, w, h = n['rect']; f = n['font']; kind = n['control']
    base = {'type': 'frame', 'x': round(x - ox, 2), 'y': round(y - oy, 2), 'width': w, 'height': h, 'children': []}
    if kind in ('radio', 'checkbox'):
        on = n['checked']
        base.update(name=('ตัวเลือก' if kind == 'radio' else 'ช่องติ๊ก') + ('/เลือก' if on else ''),
                    props={'fill': var('hr') if on else var('white'), 'stroke': var('hr') if on else var('ink-3'), 'strokeWeight': 1.5, 'strokeAlign': 'inside',
                           'cornerRadius': 999 if kind == 'radio' else 4, 'clip': False})
        if on: base['children'] = [{'type': 'ellipse', 'name': 'จุด', 'x': w / 2 - 4, 'y': h / 2 - 4, 'width': 8, 'height': 8, 'props': {'fill': var('white')}}] if kind == 'radio' else \
            [{'type': 'vector', 'name': 'ถูก', 'x': 0, 'y': 0, 'path': scale('M6 12.5l4 4 8-8.5', w / 24), 'props': {'fill': 'none', 'stroke': var('white'), 'strokeWeight': 2, 'strokeCap': 'round', 'strokeJoin': 'round'}}]
        base['_comp'] = {'key': base['name'], 'kind': 'raw'}
        return base
    shown = n['value'] or n['placeholder'] or ('ยังไม่ได้เลือกไฟล์' if kind == 'file' else '')
    if kind == 'file': shown = 'เลือกไฟล์   ' + shown
    base.update(name={'select': 'ช่องเลือก', 'textarea': 'ช่องข้อความยาว', 'file': 'ช่องแนบไฟล์'}.get(kind, 'ช่องกรอก'), props=frame_props(n['box']))
    base['_comp'] = {'key': base['name'] + ('/คำใบ้' if shown and not n['value'] and kind != 'file' else ''), 'kind': 'control', 'ctl': kind, 'pad': n['pad'], 'text': shown or ' '}
    if True:  # มีข้อความเสมอ (ช่องว่างใช้เว้นวรรค) ให้ชิ้นส่วนมีช่องข้อความให้เปลี่ยน
        t = {'type': 'text', 'text': shown or ' ', 'name': shown[:40] or 'ข้อความ', 'x': n['pad'][1], 'y': n['pad'][0] if kind == 'textarea' else round((h - f['lh']) / 2, 2),
             'props': {'fontFamily': FONT, 'fontSize': f['size'], 'fontWeight': f['weight'], 'lineHeight': round(f['lh'], 2), 'fill': var('ink-3') if shown and not n['value'] and kind != 'file' else color(f['color'])}}
        base['children'].append(t)
    if kind == 'select': base['children'].append(icon('chevron', w - 32, (h - 20) / 2, 20, var('hr-deep')))
    return base

def node(n, ox, oy):
    if 'text' in n: return [text(n, ox, oy, 0)]
    if 'icon' in n:
        x, y, w, _ = n['rect']
        return [icon(n['icon'], round(x - ox, 2), round(y - oy, 2), w, color(n['color']))] if n['icon'] in ICONS else []
    if 'pseudo' in n: return []  # ดอกจันของช่องบังคับ: ใส่ต่อท้ายป้ายใน kids()
    if 'control' in n: return [control(n, ox, oy)]
    x, y, w, h = n['rect']
    b = n['box']
    visual = any(k in b for k in ('bg', 'gradient', 'border', 'shadow', 'outline')) or n.get('image')
    kids = n['kids']
    if not visual and not b.get('clip') and all('text' in k or 'pseudo' in k for k in kids):  # กล่องเปล่าที่มีแต่ข้อความ: ไม่ต้องมีเฟรม
        return children(n, ox, oy)
    p = frame_props(b, h)
    if n.get('image'): p['fill'] = var('soft')
    out = {'type': 'frame', 'name': 'รูป' if n.get('image') else (n['cls'].split(' ')[0] if n['cls'] else NAMES.get(n['tag'], n['tag'])), 'x': round(x - ox, 2), 'y': round(y - oy, 2),
           'width': max(w, 1), 'height': max(h, 1), 'props': p, 'children': children(n, x, y)}
    if n['tag'] in NAMES and not n['cls']: out['name'] = NAMES[n['tag']]
    elif n['cls']: out['name'] = NAMES.get(n['tag'], n['tag']) + '/' + n['cls'].split(' ')[0] if n['tag'] in NAMES else n['cls'].split(' ')[0]
    if n.get('arrow'): out['children'].append(icon('go', w - 32, 15, 20, var('hr')))
    if 'idcard' in n['cls'].split():  # ลายวงและช่องคล้องสายของบัตรพนักงานเป็นส่วนตกแต่งใน CSS: ใช้ชุดเดียวกับหน้าแรกที่วาดไว้
        deco = [copy.deepcopy(rings), copy.deepcopy(slot)]
        deco[0].update(height=h, width=w); deco[1]['x'] = (w - 56) / 2
        for d in deco: d['props'].pop('absolute', None)
        deco[0].pop('x', None); deco[0].pop('y', None); deco[0]['props'].pop('x', None); deco[0]['props'].pop('y', None)
        out['children'][:0] = deco
    # ชิ้นส่วนใช้ซ้ำ: ปุ่ม ปุ่มย้อนกลับ ป้าย — เฉพาะที่มีข้อความชิ้นเดียว
    cls, kinds = set(n['cls'].split()), [c['type'] for c in out['children']]
    if kinds.count('text') == 1 and all(k == 'text' or c.get('_comp', {}).get('kind') == 'icon' for k, c in zip(kinds, out['children'])):
        key, off = None, '/ปิด' if 'opacity' in b else ''
        if 'back' in cls: key = 'ปุ่มถัดไป' if 'next' in cls else 'ปุ่มย้อนกลับ'
        elif (n['tag'] == 'button' or 'btn' in cls) and kinds == ['text'] and ('small' in cls or b.get('radius', [0])[0] == 14):  # ปุ่มหน้าตามาตรฐานเท่านั้น (ไม่รวมแท็บ)
            key = 'ปุ่ม/' + ('อันตราย' if 'danger' in cls else 'ยืนยัน' if 'ok' in cls else 'รอง' if 'ghost' in cls else 'หลัก') + ('/เล็ก' if 'small' in cls else '')
        elif cls & {'pill', 'badge', 'count'} and kinds == ['text'] and 'bg' in b:
            bg = p['fill']['$var'] if isinstance(p['fill'], dict) else p['fill']
            tone = {'ok-pale': 'ผ่าน', 'warn-pale': 'เตือน', 'bad-pale': 'ผิด', 'soft': 'กลาง', 'hr': 'หลัก', 'hr-pale': 'ชมพู'}.get(bg, bg)
            key = 'ป้าย/' + ('จำนวน' if 'count' in cls else 'สถานะเล็ก' if 'badge' in cls else 'สถานะ') + '/' + tone
        if key: out['_comp'] = {'key': key + off, 'kind': 'box', 'text': next(c['text'] for c in out['children'] if c['type'] == 'text')}
    return [out]

def children(n, ox, oy):
    out, last = [], None
    for k in n['kids']:
        if 'pseudo' in k and last is not None and 'text' in last.get('_src', {}):  # " *" ต่อท้ายป้าย
            s = last['_src']; f = dict(k['font'], color=k['color'])
            star = text({'text': k['pseudo'].strip(), 'rect': [s['rect'][0] + s['rect'][2] + 3, s['rect'][1], 8, s['rect'][3]], 'lines': 1, 'font': dict(f, align='left'), 'block': [0, 0, 9999, 0]}, ox, oy, 0)
            out.append(star); continue
        made = node(k, ox, oy)
        for m in made: m.setdefault('_src', k)
        # ข้อความที่ต่อท้ายชิ้นก่อนหน้าแล้วตกบรรทัด (เช่น ป้าย + คำอธิบายตัวเล็ก): รวมเป็นข้อความเดียว ใช้ตัวอักษรของชิ้นแรก
        if len(made) == 1 and made[0]['type'] == 'text' and out and out[-1]['type'] == 'text' and 'block' in out[-1]['_src'] \
                and out[-1]['_src']['block'] == made[0]['_src'].get('block') and max(out[-1]['_src'].get('lines', 1), made[0]['_src'].get('lines', 1)) > 1:
            a, b = out.pop()['_src'], made[0]['_src']
            gone = {a['text']}
            # ชิ้นที่อยู่บรรทัดเดียวกับชิ้นแรก (เช่น ข้อความ + ลิงก์ ก่อนตกบรรทัด) รวมเข้ามาด้วย
            while out and out[-1]['type'] == 'text' and out[-1]['_src'].get('block') == a['block'] and abs(out[-1]['_src']['rect'][1] - a['rect'][1]) < 0.6 * a['font']['lh']:
                prev = out.pop()['_src']; gone.add(prev['text']); a = dict(prev, text=prev['text'] + ' ' + a['text'])
            texts[:] = [x for x in texts if x[0] is not made[0] and x[0].get('text') not in gone]
            src = dict(a, text=a['text'] + ' ' + b['text'], lines=2, rect=[min(a['rect'][0], b['rect'][0]), a['rect'][1], a['block'][2], b['rect'][3]], block=a['block'])
            made = [text(src, ox, oy, 0)]; made[0]['_src'] = src
        out += made; last = made[-1] if made else last
    return out

def strip(n): return {k: ([strip(c) for c in v] if k == 'children' else v) for k, v in n.items() if not k.startswith('_')}
def run(steps, name, *extra):
    path = f'{CAP}/{name}.json'
    json.dump(steps, open(path, 'w', encoding='utf-8'), ensure_ascii=False)
    r = subprocess.run([CLI, 'run', path, *extra], capture_output=True, text=True, encoding='utf-8')
    lines = [json.loads(l) for l in r.stdout.splitlines() if l.startswith('{')]
    bad = [l for l in lines if not l.get('ok')]
    if r.returncode or bad: sys.exit(f'{name} ล้มเหลว: {json.dumps(bad, ensure_ascii=False)[:2000]} {r.stderr[:2000]}')
    return lines

info = subprocess.run([CLI, 'info', FILE], capture_output=True, text=True, encoding='utf-8').stdout
have = re.findall(r'FRAME "([^"]+)" ([\d.]+)×([\d.]+)', info.split('"หน้าจอ"')[1])
place = lambda i: ((i % 6) * 475, (i // 6) * 2300)  # แถวละ 6 หน้า
steps, specs = [{'command': 'page.select', 'params': {'index': 1}}], []
for key in KEYS:
    d = json.load(open(f'{CAP}/{key}.json', encoding='utf-8'))
    if d['name'] in [h[0] for h in have]: print('มีแล้ว ข้าม:', d['name']); continue
    x, y = place(len(have) + len(specs))
    screen = {'type': 'frame', 'name': d['name'], 'x': x, 'y': y, 'width': d['width'], 'height': d['height'],
              'props': {'fill': var('ground'), 'clip': True}, 'children': children(d['root'], 0, 0)}
    specs.append(screen); steps.append({'command': 'node.create', 'params': strip(screen)})
if not specs: sys.exit('ไม่มีหน้าใหม่')
res = [l['result'] for l in run(steps, 'conv1', '--in', FILE, '--out', FILE, '--in-place') if l['command'] == 'node.create']

ids = {}
def walk(spec, got):
    for t, s in texts:
        if t is spec and s: ids.setdefault(s, []).append(got['id'])
    for a, b in zip(spec.get('children', []), got.get('children', [])): walk(a, b)
for s, g in zip(specs, res): walk(s, g)
if ids: run([{'command': 'style.apply', 'params': {'ids': v, 'style': k}} for k, v in ids.items()], 'conv2', '--in', FILE, '--out', FILE, '--in-place')

# ---- ชิ้นส่วนใช้ซ้ำ: ชิ้นแรกของแต่ละแบบเป็นต้นแบบบนหน้า "ชิ้นส่วน" ที่เหลือในหน้าจอเป็นสำเนาที่ผูกกับต้นแบบ ----
def main_of(spec):
    c = spec['_comp']
    if c['kind'] == 'icon': m = icon(c['name'], 0, 0, 24, var('ink'))
    else:
        m = copy.deepcopy(strip(spec)); ctl = c.get('ctl')
        if c['kind'] != 'raw':
            m['props'].update(layout='horizontal', crossAlign='min' if ctl == 'textarea' else 'center',
                              mainAlign='center' if c['kind'] == 'box' else 'spaceBetween' if ctl == 'select' else 'min')
            if c['kind'] == 'control': m['props'].update(paddingLeft=c['pad'][1], paddingRight=12, paddingTop=c['pad'][0] if ctl == 'textarea' else 0)
            for ch in m['children']:
                ch.pop('x', None); ch.pop('y', None)
                if ch['type'] == 'text':
                    ch.pop('width', None); ch['props'].pop('textAutoResize', None); ch['props'].pop('textAlign', None)
    m.update(type='component', name=c['key'])
    return strip(m)

occ = []  # (spec, id ของชิ้นเดิม, id ของเฟรมแม่)
def find(spec, got, parent):
    if spec.get('_comp') and parent: occ.append((spec, got['id'], parent)); return
    for a, b in zip(spec.get('children', []), got.get('children', [])): find(a, b, got['id'])
for s, g in zip(specs, res): find(s, g, None)
if occ:
    save = ('--in', FILE, '--out', FILE, '--in-place')
    mains = {c['name']: c['id'] for c in run([{'command': 'component.list', 'params': {}}], 'comp0', '--in', FILE)[0]['result']}
    new = {}
    for s, _, _ in occ:
        if s['_comp']['key'] not in mains: new.setdefault(s['_comp']['key'], s)
    page = re.search(r'"ชิ้นส่วน": \d+ nodes, (\d+) top-level', info)
    n0, order = int(page.group(1)) if page else 0, sorted(new)
    stepsB = [{'command': 'page.select', 'params': {'index': 2}} if page else {'command': 'page.add', 'params': {'name': 'ชิ้นส่วน'}}]
    made = {k: main_of(new[k]) for k in order}
    for i, k in enumerate(order):
        made[k].update(x=((n0 + i) % 4) * 400, y=((n0 + i) // 4) * 110); stepsB.append({'command': 'node.create', 'params': made[k]})
    stepsC = []
    for k, g in zip(order, [l['result'] for l in run(stepsB, 'comp1', *save) if l['command'] == 'node.create']):
        mains[k] = g['id']
        idx = next((i for i, ch in enumerate(made[k]['children']) if ch['type'] == 'text'), None)
        if 'text' in new[k]['_comp'] and idx is not None:
            stepsC.append({'command': 'component.addProperty', 'params': {'id': g['children'][idx]['id'], 'name': 'ข้อความ', 'type': 'text'}})
    stepsC.append({'command': 'page.select', 'params': {'index': 1}})
    stepsC += [{'command': 'instance.create', 'params': {'component': mains[s['_comp']['key']], 'x': s['x'], 'y': s['y'], 'parent': pid}} for s, _, pid in occ]
    inst = [l['result']['id'] for l in run(stepsC, 'comp2', *save) if l['command'] == 'instance.create']
    stepsD, icons = [], []
    for (s, _, _), i in zip(occ, inst):
        c = s['_comp']
        if c['kind'] == 'icon':
            if c['size'] != 24: stepsD.append({'command': 'transform.scale', 'params': {'ids': [i], 'factor': c['size'] / 24}})
            stepsD.append({'command': 'node.find', 'params': {'root': i, 'type': 'vector'}}); icons.append(json.dumps(c['color']))
        else:
            if 'text' in c: stepsD.append({'command': 'instance.setProperties', 'params': {'ids': [i], 'properties': {'ข้อความ': c['text']}}})
            stepsD.append({'command': 'node.set', 'params': {'ids': [i], 'width': s['width'], 'height': s['height']}})
    stepsD.append({'command': 'edit.delete', 'params': {'ids': [o for _, o, _ in occ]}})
    by_color = {}
    for col, l in zip(icons, [l for l in run(stepsD, 'comp3', *save) if l['command'] == 'node.find']): by_color.setdefault(col, []).extend(l['result']['ids'])
    run([{'command': 'node.set', 'params': {'ids': v, 'stroke': json.loads(k)}} for k, v in by_color.items()], 'comp4', *save)
    print(f'ชิ้นส่วน: ต้นแบบใหม่ {len(order)} แบบ · แทนที่ {len(occ)} จุด')
print('เพิ่มแล้ว:', ', '.join(s['name'] for s in specs))
