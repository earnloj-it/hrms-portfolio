# สร้าง liff.figcraft: ชุดสี + ตัวอักษร + หน้าแรก LIFF  ·  ใช้: python build.py <figcraft-cli> <out.figcraft> <workdir>
import json, re, subprocess, sys

MAIN = __name__ == '__main__'
CLI, OUT, WORK = sys.argv[1:4] if MAIN else (None, None, None)
FONT = 'Noto Sans Thai'  # หน้าจอจริงใช้ Prompt — เปลี่ยนตรงนี้เมื่อเครื่องมีฟอนต์

COLORS = {'hr': '#c2185b', 'hr-deep': '#8e0f41', 'hr-pale': '#fbe3ec', 'ok': '#14603a', 'ok-pale': '#e1f2e8',
          'ink': '#1f1d1e', 'ink-2': '#47423f', 'ink-3': '#6b6468', 'line': '#e7e4e3', 'ground': '#f5f4f3',
          'soft': '#efedec', 'warn': '#a54a06', 'warn-pale': '#fdeed9', 'bad': '#b42318', 'bad-pale': '#fde7e4', 'white': '#ffffff'}
USE = {'hr': 'สีหลัก ปุ่ม ไอคอน', 'hr-deep': 'ลิงก์ ชื่อระบบ', 'hr-pale': 'พื้นตอนกด แถบ', 'ok': 'ผ่าน อนุมัติ', 'ok-pale': 'พื้นป้ายผ่าน',
       'ink': 'ตัวอักษรหลัก', 'ink-2': 'ตัวอักษรรอง', 'ink-3': 'คำอธิบาย', 'line': 'เส้นขอบ', 'ground': 'พื้นหน้าจอ',
       'soft': 'พื้นป้ายกลาง', 'warn': 'เตือน รอ', 'warn-pale': 'พื้นป้ายเตือน', 'bad': 'ผิด ไม่อนุมัติ', 'bad-pale': 'พื้นป้ายผิด', 'white': 'การ์ด'}
# ชื่อ: (ขนาด, น้ำหนัก, ระยะบรรทัด, ใช้ที่ไหน)
TYPE = {'ชื่อระบบ': (15.2, 700, '150%', 'ACME HR'), 'ชื่อบนบัตร': (19.5, 600, '130%', 'ชื่อพนักงานบนบัตร'),
        'หัวข้อหน้า': (23.2, 600, '130%', 'หัวเรื่องของหน้าด้านใน'), 'หัวข้อกลุ่ม': (15.2, 600, '150%', 'ต้องติดตาม เมนู'),
        'เนื้อหา': (15, 400, '150%', 'ข้อความในรายการ'), 'เนื้อหาหนา': (15, 700, '150%', 'ชื่อเรื่องประกาศ'),
        'ตัวเลข': (16.8, 600, '150%', 'เวลาเข้าออก'), 'ป้าย': (13.4, 600, '150%', 'ป้ายจำนวน สถานะ'),
        'กำกับ': (13.4, 400, '150%', 'รหัส ตำแหน่ง'), 'เล็ก': (12.8, 400, '150%', 'คำอธิบายใต้รายการ'),
        'เมนู': (12.8, 500, '125%', 'ชื่อปุ่มเมนู'), 'อักษรย่อ': (24, 600, '150%', 'ตัวอักษรบนบัตร')}

def var(name): return {'$var': name}

def T(text, style, color='ink', name=None, **props):
    size, weight, lh, _ = TYPE[style]
    p = {'fontFamily': FONT, 'fontSize': size, 'fontWeight': weight, 'lineHeight': lh,
         'fill': var(color) if color in COLORS else color}
    p.update(props)
    return {'type': 'text', 'text': text, 'name': name or text.split('\n')[0], 'props': p, '_style': style}

def F(name, children=(), layout=None, width=None, height=None, **props):
    p = {'fill': 'none'}
    if layout: p['layout'] = layout
    p.update(props)
    n = {'type': 'frame', 'name': name, 'props': p, 'children': list(children)}
    if width is not None: n['width'] = width
    if height is not None: n['height'] = height
    return n

# ---- ไอคอน (ชุดเดียวกับ resources/views/liff/partials/icons.blade.php) ----
def rect(x, y, w, h, r): return f'M{x+r} {y}H{x+w-r}A{r} {r} 0 0 1 {x+w} {y+r}V{y+h-r}A{r} {r} 0 0 1 {x+w-r} {y+h}H{x+r}A{r} {r} 0 0 1 {x} {y+h-r}V{y+r}A{r} {r} 0 0 1 {x+r} {y}Z'
def circ(cx, cy, r): return f'M{cx-r} {cy}a{r} {r} 0 1 0 {2*r} 0a{r} {r} 0 1 0 {-2*r} 0Z'
ICONS = {
    'leave': rect(3.5, 5, 17, 15.5, 3.5) + 'M3.5 10h17M8 3v4M16 3v4M9 15l2 2 4-4',
    'time': circ(12, 12, 8.5) + 'M12 7.5V12l3 2',
    'me': circ(12, 8.5, 3.8) + 'M4.5 20c.6-3.6 3.6-5.6 7.5-5.6s6.9 2 7.5 5.6',
    'news': 'M4 10.2v3.6a1 1 0 0 0 1 1h2.5l7.5 4V5.2l-7.5 4H5a1 1 0 0 0-1 1zM18 9.5a3.6 3.6 0 0 1 0 5M8 15v3a1.6 1.6 0 0 0 3.2 0v-1.3',
    'holiday': rect(3.5, 5, 17, 15.5, 3.5) + 'M3.5 10h17M8 3v4M16 3v4M12 12.3l.9 1.8 2 .3-1.5 1.4.4 2-1.8-1-1.8 1 .4-2-1.5-1.4 2-.3z',
    'welfare': rect(3.5, 6, 17, 13, 3) + 'M3.5 10.5h17M15.5 15h2',
    'token': 'M12 3.8l2.5 5.1 5.7.8-4.1 4 1 5.6L12 16.6l-5.1 2.7 1-5.6-4.1-4 5.7-.8z',
    'go': 'M9.5 6l6 6-6 6',
}
ARGS = {'m': 2, 'l': 2, 'h': 1, 'v': 1, 'c': 6, 's': 4, 'q': 4, 't': 2, 'a': 7, 'z': 0}
def scale(path, k):
    out, cmd, i = [], None, 0
    for tok in re.findall(r'[a-zA-Z]|-?\d*\.?\d+', path):
        if tok.isalpha(): cmd, i = tok, 0; out.append(tok); continue
        n = ARGS[cmd.lower()]
        keep = cmd.lower() == 'a' and i % n in (2, 3, 4)  # มุมหมุนกับธงของส่วนโค้งไม่ขยาย
        out.append(tok if keep else f'{float(tok) * k:.3f}'.rstrip('0').rstrip('.')); i += 1
    return ' '.join(out)

def icon(name, color, size=24):
    k = size / 24
    return F(f'ไอคอน/{name}', [{'type': 'vector', 'name': name, 'x': 0, 'y': 0, 'path': scale(ICONS[name], k),
             'props': {'fill': 'none', 'stroke': var(color), 'strokeWeight': round(1.75 * k, 2), 'strokeCap': 'round', 'strokeJoin': 'round'}}],
             width=size, height=size, clip=False)

def shadow(color, y, blur, spread): return [{'type': 'dropShadow', 'color': color, 'offset': [0, y], 'radius': blur, 'spread': spread}]

def pill(text, tone='warn', style='ป้าย', pad=(1, 10)):
    return F(f'ป้าย/{text}', [T(text, style, tone)], layout='horizontal', padding=[pad[0], pad[1], pad[0], pad[1]],
             cornerRadius=999, fill=var(f'{tone}-pale') if tone != 'ink-2' else var('soft'), crossAlign='center')

def chip(name, tone):
    return F('ช่องไอคอน', [icon(name, 'hr-deep' if tone == 'hr' else tone)], layout='horizontal', width=38, height=38,
             cornerRadius=13, fill=var(f'{tone}-pale'), mainAlign='center', crossAlign='center')

def card(name, children): return F(name, children, layout='vertical', sizingH='fill', fill=var('white'), stroke=var('line'), strokeWeight=1, cornerRadius=20, clip=True)
def row(children): return F('แถว', children, layout='horizontal', sizingH='fill', padding=[12, 12, 12, 14], gap=12, crossAlign='center')
def group(title, body): return F(f'กลุ่ม/{title}', [T(title, 'หัวข้อกลุ่ม', 'ink-2'), body], layout='vertical', sizingH='fill', gap=10)

# ---- บัตรพนักงาน ----
def lerp(a, b, t): return '#' + ''.join(f'{round(int(a[i:i+2], 16) + (int(b[i:i+2], 16) - int(a[i:i+2], 16)) * t):02x}' for i in (1, 3, 5))
def card_gradient(h=247, n=24):  # สีไล่ของ .idcard ใน home.blade.php เก็บเป็นจุดระยะเท่ากัน
    pts = [(0, '#a3134b'), (h - 104, '#c2185b'), (h - 92, '#c41d5f'), (h - 80, '#cb326f'), (h - 66, '#d9558a'), (h - 30, '#f0a3bf'), (h, '#fdeef3')]
    out = []
    for s in range(n + 1):
        y = h * s / n
        for (y0, c0), (y1, c1) in zip(pts, pts[1:]):
            if y0 <= y <= y1: out.append(lerp(c0, c1, (y - y0) / (y1 - y0))); break
    return {'type': 'linearGradient', 'stops': out, 'from': [0.5, 0], 'to': [0.5, 1]}

def cell(label, value='–'):
    return F(f'เวลา/{label}', [T(label, 'เล็ก', 'ink-3', textAlign='center'), T(value, 'ตัวเลข', 'ink-3', fontWeight=400, textAlign='center')],
             layout='vertical', sizingH='fill', padding=[7, 2, 7, 2], cornerRadius=12, fill=var('ground'), crossAlign='center')

rings = F('ลายวง', [{'type': 'ellipse', 'name': 'วง', 'x': 357 - r, 'y': -20 - r, 'width': 2 * r, 'height': 2 * r,
                     'props': {'fill': 'none', 'stroke': '#ffffff13', 'strokeWeight': 1}} for r in range(16, 480, 16)],
          width=343, height=247, absolute=True, x=0, y=0, clip=True)
slot = {'type': 'rectangle', 'name': 'ช่องคล้องสาย', 'x': 143.5, 'y': 13, 'width': 56, 'height': 11,
        'props': {'fill': var('ground'), 'cornerRadius': 999, 'absolute': True,
                  'effects': [{'type': 'innerShadow', 'color': '#3d0a1f66', 'offset': [0, 1], 'radius': 2, 'spread': 0}]}}
idcard = F('บัตรพนักงาน', [
    rings, slot,
    F('ผู้ใช้', [
        F('อักษรย่อ', [T('ธ', 'อักษรย่อ', 'white')], layout='horizontal', width=58, height=58, cornerRadius=18, fill='#ffffff29',
          stroke='#ffffff59', strokeWeight=1, mainAlign='center', crossAlign='center'),
        F('ชื่อ', [T('นายธนากร ปัญญาดี', 'ชื่อบนบัตร', 'white'), T('รหัส 70012\nฝ่ายทรัพยากรบุคคล', 'กำกับ', 'white')], layout='vertical', gap=2, sizingH='fill'),
    ], layout='horizontal', gap=14, crossAlign='center', sizingH='fill'),
    F('วันนี้', [
        T('วันนี้ จันทร์ 14 ธ.ค. · กะ 08:00–17:00', 'เล็ก', 'ink-3'),
        F('เวลาวันนี้', [cell('เข้า'), cell('ออกพัก'), cell('กลับเข้า'), cell('ออก')], layout='horizontal', gap=6, sizingH='fill'),
    ], layout='vertical', gap=10, sizingH='fill', padding=[12, 14, 12, 14], cornerRadius=16, fill=var('white'), effects=shadow('#8e0f4199', 10, 18, -12)),
], layout='vertical', sizingH='fill', padding=[36, 16, 16, 16], gap=16, cornerRadius=24, clip=True, fills=[card_gradient()],
    effects=shadow('#8e0f41b3', 18, 30, -18) + shadow('#3d0a1f24', 2, 5, 0))

# ---- เมนู ----
def app(label, name, badge=None, off=False):
    tile = F('ปุ่ม', [icon(name, 'ink-3' if off else 'hr', 27)], layout='horizontal', width=60, height=60, cornerRadius=20, mainAlign='center', crossAlign='center',
             **({'stroke': var('line'), 'strokeWeight': 1, 'dashes': [3, 3]} if off else
                {'fill': var('white'), 'stroke': var('line'), 'strokeWeight': 1, 'effects': shadow('#8e0f4159', 6, 12, -8)}))
    kids = [tile, T(label, 'เมนู', 'ink-3' if off else 'ink', textAlign='center')]
    if off: kids.append(T('ยังไม่เปิดใช้', 'เล็ก', 'ink-3', fontSize=11.2, textAlign='center'))
    if badge: kids.append(F('จำนวน', [T(str(badge), 'ป้าย', 'white', fontSize=12)], layout='horizontal', absolute=True, x=54, y=-5, height=18, minWidth=22,
                            padding=[0, 6, 0, 6], cornerRadius=999, fill=var('hr'), stroke=var('ground'), strokeWeight=2, strokeAlign='outside', mainAlign='center', crossAlign='center'))
    return F(f'เมนู/{label}', kids, layout='vertical', sizingH='fill', gap=7 if not off else 3, crossAlign='center', clip=False)

menu = F('เมนู', [
    F('แถว 1', [app('ลางาน', 'leave'), app('แจ้งเวลา', 'time'), app('ข้อมูลของฉัน', 'me'), app('ข่าวสาร', 'news', badge=2)], layout='horizontal', gap=8, sizingH='fill', clip=False),
    F('แถว 2', [app('วันหยุด', 'holiday'), app('โทเคน', 'token', off=True), app('สวัสดิการ', 'welfare'), F('ว่าง', layout='vertical', sizingH='fill', height=1)], layout='horizontal', gap=8, sizingH='fill', clip=False),
], layout='vertical', gap=16, sizingH='fill', clip=False)

home = F('หน้าแรก', [
    F('หัว', [F('ชื่อระบบ', [T('ACME HR', 'ชื่อระบบ', 'hr-deep', letterSpacing='4%'), T('งานบุคคล', 'กำกับ', 'ink-3', fontSize=13.1)],
                layout='horizontal', gap=8, height=44, crossAlign='center')], layout='horizontal', sizingH='fill', padding=[14, 16, 0, 16]),
    F('เนื้อหา', [
        idcard,
        group('ต้องติดตาม', card('รายการ', [row([chip('news', 'warn'), T('ประกาศที่ต้องอ่าน', 'เนื้อหา', sizingH='fill'), pill('2 เรื่อง'), icon('go', 'ink-3', 20)])])),
        group('เมนู', menu),
        group('ประกาศล่าสุด', card('รายการ', [row([
            chip('news', 'hr'),
            F('เรื่อง', [T('ประกาศวันหยุดประจำปี 2570', 'เนื้อหาหนา', sizingH='fill'),
                        F('วันที่', [T('3 ธ.ค. 2569', 'เล็ก', 'ink-3'), pill('รอรับทราบ')], layout='horizontal', gap=8, crossAlign='center')], layout='vertical', sizingH='fill'),
            icon('go', 'ink-3', 20)])])),
    ], layout='vertical', sizingH='fill', gap=24, padding=[14, 16, 28, 16], clip=False),
], layout='vertical', width=375, sizingV='hug', fill=var('ground'), clip=True)
home.update(x=0, y=0)

# ---- แผ่นชุดสีและตัวอักษร ----
def swatch(name):
    return F(f'สี/{name}', [
        {'type': 'rectangle', 'name': 'ตัวอย่าง', 'width': 148, 'height': 64, 'props': {'fill': var(name), 'cornerRadius': 14, 'stroke': var('line'), 'strokeWeight': 1}},
        T(name, 'ป้าย', 'ink'), T(f'{COLORS[name]} · {USE[name]}', 'เล็ก', 'ink-3')], layout='vertical', width=148, gap=4)
names = list(COLORS)
tokens = F('ชุดสีและตัวอักษร', [
    T('ชุดสี', 'หัวข้อหน้า'),
    *[F('แถวสี', [swatch(n) for n in names[i:i + 4]], layout='horizontal', gap=16) for i in range(0, len(names), 4)],
    T('ตัวอักษร', 'หัวข้อหน้า'),
    *[F(f'ตัวอักษร/{s}', [T(s, s, sizingH='fill'), T(f'{TYPE[s][0]} px · หนา {TYPE[s][1]} · {TYPE[s][3]}', 'เล็ก', 'ink-3')],
        layout='horizontal', gap=16, width=640, crossAlign='center') for s in TYPE],
], layout='vertical', width=720, sizingV='hug', gap=16, padding=[32, 32, 32, 32], fill=var('white'), cornerRadius=24)
tokens.update(x=0, y=0)


if MAIN:  # ส่วนล่างนี้สร้างไฟล์ใหม่ทั้งไฟล์ (เขียนทับของเดิม) — convert.py ดึงแค่ค่ากลางด้านบนไปใช้
    def strip(n):  # ตัดป้ายภายใน (_style) ก่อนส่งให้ FigCraft
        return {k: ([strip(c) for c in v] if k == 'children' else v) for k, v in n.items() if not k.startswith('_')}
    def run(steps, name, *extra):
        path = f'{WORK}/{name}.json'
        json.dump(steps, open(path, 'w', encoding='utf-8'), ensure_ascii=False)
        r = subprocess.run([CLI, 'run', path, '--automation-write-root', WORK, *extra], capture_output=True, text=True, encoding='utf-8')
        lines = [json.loads(l) for l in r.stdout.splitlines() if l.startswith('{')]
        bad = [l for l in lines if not l.get('ok')]
        if r.returncode or bad: sys.exit(f'{name} ล้มเหลว: {json.dumps(bad, ensure_ascii=False)[:1500]} {r.stderr[:1500]}')
        return lines

    steps = [{'command': 'page.rename', 'params': {'name': 'ชุดสีและตัวอักษร'}},
             {'command': 'variable.createCollection', 'params': {'name': 'LIFF สี'}}]
    steps += [{'command': 'variable.create', 'params': {'collection': 'LIFF สี', 'name': n, 'type': 'color', 'value': c, 'description': USE[n]}} for n, c in COLORS.items()]
    steps += [{'command': 'node.create', 'params': strip(tokens)}, {'command': 'page.add', 'params': {'name': 'หน้าจอ'}}, {'command': 'node.create', 'params': strip(home)}]
    tmp = f'{WORK}/pass1.figcraft'
    res = run(steps, 'pass1', '--out', tmp)

    # รอบสอง: ทำตัวอย่างบนแผ่นเป็นสไตล์ตัวอักษร แล้วผูกข้อความทุกชิ้นเข้ากับสไตล์
    by_style, first = {}, {}
    def walk(spec, got):
        if spec.get('_style'):
            by_style.setdefault(spec['_style'], []).append(got['id'])
        for s, g in zip(spec.get('children', []), got.get('children', [])): walk(s, g)
    creates = [l['result'] for l in res if l['command'] == 'node.create']
    walk(tokens, creates[0]); first = {s: ids[0] for s, ids in by_style.items()}; walk(home, creates[1])
    plain = lambda spec, s: spec['props']['fontSize'] == TYPE[s][0] and spec['props']['fontWeight'] == TYPE[s][1]
    steps2 = [{'command': 'style.create', 'params': {'type': 'text', 'name': s, 'from': first[s], 'description': TYPE[s][3]}} for s in TYPE]
    # ข้อความที่ปรับขนาดหรือน้ำหนักเฉพาะจุดไม่ผูกสไตล์ จะได้ไม่โดนทับ
    keep = set()
    def collect(spec, got):
        if spec.get('_style') and plain(spec, spec['_style']): keep.add(got['id'])
        for s, g in zip(spec.get('children', []), got.get('children', [])): collect(s, g)
    collect(tokens, creates[0]); collect(home, creates[1])
    steps2 += [{'command': 'style.apply', 'params': {'ids': [i for i in ids if i in keep], 'style': s}} for s, ids in by_style.items()]
    run(steps2, 'pass2', '--in', tmp, '--out', OUT)
    print('ok', OUT)
