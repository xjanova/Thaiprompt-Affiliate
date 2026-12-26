"""สร้างไฟล์งานตัดเย็บยูนิฟอร์มไรเดอร์จาก pattern.json

ผลลัพธ์: ไฟล์เวกเตอร์ SVG, แม่แบบขนาดจริง (1:1), site/pattern.js และ PDF สองไฟล์
ใช้ Python มาตรฐาน + Google Chrome (ต้องต่อเน็ตเพื่อโหลดฟอนต์ Anuphan)  ·  รัน: python artwork/build.py
"""
import json
import math
import os
import subprocess
import tempfile
from pathlib import Path

ART = Path(__file__).resolve().parent
ROOT = ART.parent
SITE = ROOT / 'site'
CHROME = os.environ.get('CHROME', r'C:\Program Files\Google\Chrome\Application\chrome.exe')

NAVY, GOLD, IVORY = '#0C1A33', '#CFA349', '#FDF9EE'
CUT = 0.4  # ครึ่งความกว้างช่องซิปหน้า (ซม.)
HEM = 62.0  # ขอบบนจั๊มชาย วัดจาก HPS (ซม.) ไซส์ M
SIZES = ['S', 'M', 'L', 'XL', '2XL', '3XL']
JACKET_K = [0.958, 1.0, 1.042, 1.084, 1.126, 1.168]
POLO_K = [0.957, 1.0, 1.044, 1.087, 1.131, 1.174]
POLO_SX, POLO_SY = 0.92, 1.08  # โปโลตัวแคบกว่าและยาวกว่าแจ็กเก็ต

data = json.loads((ART / 'pattern.json').read_text(encoding='utf-8'))
STRIPES = {s['key']: s for s in data['stripes']}


def lerp(a, b, t):
    return [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t]


def point(c, t):
    ab, bc, cd = lerp(c[0], c[1], t), lerp(c[1], c[2], t), lerp(c[2], c[3], t)
    return lerp(lerp(ab, bc, t), lerp(bc, cd, t), t)


def split(c, t):
    ab, bc, cd = lerp(c[0], c[1], t), lerp(c[1], c[2], t), lerp(c[2], c[3], t)
    abc, bcd = lerp(ab, bc, t), lerp(bc, cd, t)
    m = lerp(abc, bcd, t)
    return [c[0], ab, abc, m], [m, bcd, cd, c[3]]


def cut_chain(chain, x):
    """ตัดเส้นโค้งที่ x = ค่าที่กำหนด (เส้นวิ่งจากซ้ายไปขวา) คืน (ส่วนซ้าย, ส่วนขวา)"""
    for i, c in enumerate(chain):
        if c[0][0] <= x <= c[3][0]:
            lo, hi = 0.0, 1.0
            for _ in range(60):
                mid = (lo + hi) / 2
                lo, hi = (mid, hi) if point(c, mid)[0] < x else (lo, mid)
            a, b = split(c, lo)
            return chain[:i] + [a], [b] + chain[i + 1:]
    raise ValueError(f'เส้นไม่ตัดกับ x={x}')


def f(p, sx=1.0, sy=1.0):
    return f'{p[0] * sx:.3f},{p[1] * sy:.3f}'


def path(upper, lower, sx=1.0, sy=1.0):
    """รูปปิด: ขอบบนจากปลายซ้ายไปขวา แล้วขอบล่างย้อนกลับ"""
    d = 'M' + f(upper[0][0], sx, sy)
    for c in upper:
        d += 'C' + ' '.join(f(p, sx, sy) for p in c[1:])
    if math.dist(upper[-1][3], lower[-1][3]) > 0.01:
        d += 'L' + f(lower[-1][3], sx, sy)
    for c in reversed(lower):
        d += 'C' + ' '.join(f(p, sx, sy) for p in (c[2], c[1], c[0]))
    return d + 'Z'


def whole(key, sx=1.0, sy=1.0):
    s = STRIPES[key]
    return path(s['upper'], s['lower'], sx, sy)


up_l, up_r = cut_chain(STRIPES['s2']['upper'], -CUT)[0], cut_chain(STRIPES['s2']['upper'], CUT)[1]
lo_l, lo_r = cut_chain(STRIPES['s2']['lower'], -CUT)[0], cut_chain(STRIPES['s2']['lower'], CUT)[1]
# สองชิ้นของเส้นกลาง แยกที่ซิป  (R = แผ่นขวาคนใส่ = ซ้ายของภาพ)
S2_R = (up_l, lo_l)
S2_L = (up_r, lo_r)


def jacket_paths(k=1.0):
    return [whole('s3', k, k), path(*S2_R, k, k), path(*S2_L, k, k), whole('s1', k, k)]


def polo_paths(k=1.0):
    return [whole(key, POLO_SX * k, POLO_SY * k) for key in ('s3', 's2', 's1')]


# ---------- ตัวเลขระยะ ----------
def sample(chain, n=240):
    return [point(c, i / n) for c in chain for i in range(n + 1)]


def y_at(chain, x):
    pts = sample(chain)
    if not pts[0][0] <= x <= max(p[0] for p in pts):
        return None
    return round(min(pts, key=lambda p: abs(p[0] - x))[1], 1)


OFFSETS = [-15, -10, -5, -CUT, CUT, 5, 10, 15]


def measures():
    out = []
    for key in ('s1', 's2', 's3'):
        s = STRIPES[key]
        up, lo = sample(s['upper']), sample(s['lower'])
        width = max(min(math.dist(p, q) for q in lo[::3]) for p in up[::6])
        a, b = s['upper'][0][0], s['upper'][-1][3]
        out.append({
            'key': key, 'name': s['name'], 'a': [round(v, 1) for v in a], 'b': [round(v, 1) for v in b],
            'width': round(width, 1), 'length': round(math.dist(a, b), 1),
            'upper': [y_at(s['upper'], x) if a[0] < x < b[0] else None for x in OFFSETS],
            'lower': [y_at(s['lower'], x) if a[0] < x < b[0] else None for x in OFFSETS],
        })
    return out


# ---------- โลโก้และตัวอักษร ----------
def logo_d():
    d = ''
    for shape in data['logo']:
        d += 'M' + f(shape[0][0])
        for c in shape:
            d += 'C' + ' '.join(f(p) for p in c[1:])
        d += 'Z'
    return d


LOGO = logo_d()


def logo(x, y, size, fill=GOLD):
    """วางโลโก้ T ให้ด้านยาวที่สุดเท่ากับ size โดยมุมซ้ายบนอยู่ที่ (x, y)"""
    return f'<path transform="translate({x},{y}) scale({size})" d="{LOGO}" fill="{fill}" fill-rule="evenodd"/>'


def text(x, y, height, width, word, fill):
    """ตัวอักษรกลาง x, ขอบบนที่ y, ความสูงตัวใหญ่ height, กว้าง width (ซม.)"""
    return (f'<text x="{x}" y="{y + height:.3f}" font-family="Anuphan" font-weight="700" font-size="{height / 0.7:.3f}" '
            f'textLength="{width}" lengthAdjust="spacingAndGlyphs" text-anchor="middle" fill="{fill}">{word}</text>')


def svg_file(name, w, h, box, body):
    (ART / name).write_text(
        f'<?xml version="1.0" encoding="UTF-8"?>\n<svg xmlns="http://www.w3.org/2000/svg" width="{w}mm" height="{h}mm" '
        f'viewBox="{box}">{body}</svg>\n', encoding='utf-8')


def write_vectors():
    lw, lh = data['logoBox']
    svg_file('thaiprompt-t-logo.svg', round(lw * 220, 1), round(lh * 220, 1), f'0 0 {lw} {lh}', logo(0, 0, 1))
    for name, paths in (('flame-stripe-jacket-M.svg', jacket_paths()), ('flame-stripe-polo-M.svg', polo_paths())):
        top = 14
        svg_file(name, 440, 580, f'-22 {top} 44 58', ''.join(f'<path d="{d}" fill="{GOLD}"/>' for d in paths))


# ---------- แม่แบบ 1:1 ----------
PW, PH = 560, 690  # ขนาดกระดาษ (มม.)  1 หน่วยใน viewBox = 1 ซม.
RED = '#C62828'


def label(x, y, s, size=0.9, anchor='start', fill='#111'):
    return f'<text x="{x:.2f}" y="{y:.2f}" font-family="Anuphan" font-size="{size}" text-anchor="{anchor}" fill="{fill}">{s}</text>'


def line(x1, y1, x2, y2, dash='', color=RED):
    extra = f' stroke-dasharray="{dash}"' if dash else ''
    return f'<line x1="{x1:.2f}" y1="{y1:.2f}" x2="{x2:.2f}" y2="{y2:.2f}" stroke="{color}" stroke-width="0.08"{extra}/>'


def ruler(x, y):
    s = line(x, y, x + 10, y, color='#111')
    for i in range(11):
        s += line(x + i, y - (0.8 if i % 5 == 0 else 0.4), x + i, y, color='#111')
    return s + label(x, y + 1.3, 'เส้นตรวจสเกล: ต้องวัดได้ 10.0 ซม. พอดี (พิมพ์ 100% ห้าม Fit to page)')


def sheet(top, body, title, sub):
    head = (label(-27, top + 1.8, title, 1.5) + label(-27, top + 3.4, sub, 0.9) + ruler(-27, top + 5.2)
            + label(27, top + 1.8, 'Thai Prompt · ยูนิฟอร์มไรเดอร์ ฉบับ 2', 0.9, 'end'))
    return (f'<section><svg xmlns="http://www.w3.org/2000/svg" width="{PW}mm" height="{PH}mm" '
            f'viewBox="-28 {top:.3f} {PW / 10} {PH / 10}">{head}{body}</svg></section>')


def stripe_sheet(garment, size, k):
    jacket = garment == 'แจ็กเก็ต'
    paths = jacket_paths(k) if jacket else polo_paths(k)
    hem = HEM * k if jacket else HEM * POLO_SY * k
    top = 18.6 * k * (1 if jacket else POLO_SY) - 9
    body = ''.join(f'<path d="{d}" fill="none" stroke="#111" stroke-width="0.1"/>' for d in paths)
    body += line(0, top + 7, 0, hem + 3, '1.2 .3 .2 .3') + label(0.3, top + 8, 'CF กึ่งกลางหน้า', 0.9, fill=RED)
    body += line(-24, hem, 24, hem, '1 .4')
    body += label(-24, hem + 1.2, 'ขอบบนจั๊มชาย' if jacket else 'ปลายลายล่างสุด (เหนือชายเสื้อประมาณ 2 ซม.)', 0.9, fill=RED)
    if jacket:
        for x in (-CUT, CUT):
            body += line(x, top + 9, x, hem, '.4 .4', '#777')
        body += label(-13, hem - 1.5, 'แผ่นขวาคนใส่', 1.1, 'middle') + label(12, hem - 1.5, 'แผ่นซ้ายคนใส่', 1.1, 'middle')
    sub = ('เส้นดำ = แนวตัด · เส้นกลางแยกสองชิ้นที่ซิป เว้นช่องซิป 8 มม. · ภาพตามที่เห็นบนเสื้อ (ตัด heat transfer ต้องกลับด้านเอง)'
           if jacket else 'เส้นดำ = แนวตัด · ชิ้นต่อเนื่อง ผ่านใต้สาบกระดุม · ภาพตามที่เห็นบนเสื้อ (ตัด heat transfer ต้องกลับด้านเอง)')
    return sheet(top, body, f'แถบเปลวกนก · {garment} ไซส์ {size} · ขนาดจริง 1:1', sub)


def logo_sheet():
    lw, _ = data['logoBox']
    body = ''
    for x, y, size, note in ((-27, 9, 22, 'หลังแจ็กเก็ต 22 ซม.'), (1, 9, 20, 'ข้างกล่องส่งของ 20 ซม.'),
                             (-27, 36, 18, 'หลังโปโล และสติกเกอร์ข้างหมวก 18 ซม.'), (1, 36, 7, 'อกแจ็กเก็ต 7 ซม.'),
                             (11, 36, 6, 'อกโปโล 6 ซม.'), (20, 36, 5, 'หน้าหมวก 5 ซม.')):
        body += logo(x, y, size) + label(x, y + size + 1.3, note)
    return sheet(0, body, 'โลโก้ T · ขนาดจริง 1:1', 'ห้ามกลับด้าน ปลายเปลวชี้ขวาบน · สีทอง #CFA349')


def lettering_sheet():
    body = ''
    y = 8
    for name, words in (
        ('หลังแจ็กเก็ต', [(2.5, 24, 'THAI PROMPT', IVORY), (2.7, 12, 'RIDER', GOLD)]),
        ('หลังโปโล', [(2.1, 20.3, 'THAI PROMPT', IVORY), (2.3, 10.1, 'RIDER', GOLD)]),
        ('อกแจ็กเก็ต', [(1.1, 10.6, 'THAI PROMPT', IVORY), (1.3, 5.7, 'RIDER', GOLD)]),
        ('อกโปโล', [(0.95, 9.2, 'THAI PROMPT', IVORY), (1.1, 4.9, 'RIDER', GOLD)]),
        ('ข้างกล่องส่งของ', [(2.5, 24, 'THAI PROMPT', IVORY)]),
    ):
        h = sum(w[0] for w in words) + 0.9 * (len(words) + 1)
        body += label(-27, y + 0.7, name, 1.1) + f'<rect x="-13" y="{y}" width="28" height="{h:.2f}" fill="{NAVY}"/>'
        cy = y + 0.9
        for height, width, word, fill in words:
            body += text(1, cy, height, width, word, fill)
            cy += height + 0.9
        y += h + 2.2
    return sheet(0, body, 'ตัวอักษร · ขนาดจริง 1:1', 'ฟอนต์ Anuphan Bold · THAI PROMPT งาช้าง #FDF9EE · RIDER ทอง #CFA349 · พื้นกรมท่าไม่ต้องพิมพ์')


def artwork_html():
    pages = [stripe_sheet('แจ็กเก็ต', s, k) for s, k in zip(SIZES, JACKET_K)]
    pages += [stripe_sheet('โปโล', s, k) for s, k in zip(SIZES, POLO_K)]
    pages += [logo_sheet(), lettering_sheet()]
    return ('<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><title>แม่แบบลายขนาดจริง · ยูนิฟอร์มไรเดอร์ Thai Prompt</title>'
            '<link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@400;700&display=block" rel="stylesheet">'
            f'<style>@page{{size:{PW}mm {PH}mm;margin:0}}body{{margin:0}}svg{{display:block}}'
            'section{break-after:page;overflow:hidden}section:last-child{break-after:auto}</style></head><body>'
            + ''.join(pages) + '</body></html>')


def print_pdf(html, pdf):
    with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as profile:
        subprocess.run([CHROME, '--headless=new', '--disable-gpu', '--no-pdf-header-footer', f'--user-data-dir={profile}',
                        '--virtual-time-budget=15000', f'--print-to-pdf={pdf}', html.as_uri()], check=True, timeout=180)


def main():
    write_vectors()
    js = {
        'jacket': jacket_paths(), 'polo': polo_paths(), 'whole': [whole(k) for k in ('s1', 's2', 's3')],
        'logo': LOGO, 'logoBox': data['logoBox'], 'offsets': OFFSETS, 'measures': measures(),
    }
    (SITE / 'pattern.js').write_text('/* สร้างโดย artwork/build.py ห้ามแก้ด้วยมือ */\nwindow.PATTERN=' +
                                     json.dumps(js, ensure_ascii=False, separators=(',', ':')) + ';\n', encoding='utf-8')
    with tempfile.TemporaryDirectory() as tmp:
        art = Path(tmp) / 'artwork-1to1.html'
        art.write_text(artwork_html(), encoding='utf-8')
        print_pdf(art, ROOT / 'rider-uniform-artwork-1to1.pdf')
    print_pdf(SITE / 'techpack.html', ROOT / 'rider-uniform-techpack.pdf')
    for m in js['measures']:
        print(m['key'], 'a', m['a'], 'b', m['b'], 'width', m['width'], 'length', m['length'])


if __name__ == '__main__':
    main()
