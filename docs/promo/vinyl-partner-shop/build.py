"""ป้ายไวนิลหน้าร้านที่เข้าร่วมกับไทยพร้อม 3 ขนาด: 100×50 · 200×80 · 300×100 ซม.

ใช้:  python docs/promo/vinyl-partner-shop/build.py
      python docs/promo/vinyl-partner-shop/build.py --name "ชื่อร้าน" --url https://thaiprompt.online/store/ชื่อ-slug
ลิงก์ร้าน: ร้าน e-commerce = /store/{slug} · ร้านตลาดไทยพร้อม = /taladsod/seller/{id}
ได้ใน out/ (ป้ายเฉพาะร้าน = out/ชื่อร้าน-รหัส/): .pdf ขนาดจริง ตัวหนังสือเป็นเวกเตอร์ · .jpg สำหรับร้านพิมพ์ · preview-*.jpg · overview.jpg
ภาพคน (ChatGPT) และโลโก้เวกเตอร์เตรียมด้วย assets.py · รายละเอียดใน README.md
"""
import argparse
import base64
import hashlib
import html
import io
import re
import sys
from pathlib import Path

import qrcode
from PIL import Image, ImageDraw, ImageFont
from playwright.sync_api import sync_playwright

import assets

Image.MAX_IMAGE_PIXELS = None
HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
ART = HERE / "art"
FONT = ROOT / "thaiprompt/assets/fonts"
KANOK = ROOT / "docs/promo/brochures/img/brand-kanok-gold.webp"
HOME = "https://thaiprompt.online"
LINE_ID = "@471wvwud"
MM = 96 / 25.4                                      # CSS px ต่อมิลลิเมตร

# ขนาด (มม.) · dpi ของไฟล์ JPG · ผังเป็นมิลลิเมตรทั้งหมด
SIZES = {
    "100x50cm": dict(w=1000, h=500, dpi=120, foot=62, ph=462, edge=14,
                     col=(296, 704), logo=370, chip=30, head=42, qr=100, row=True, cap=39, kanok=120),
    "200x80cm": dict(w=2000, h=800, dpi=100, foot=92, ph=752, edge=18,
                     col=(488, 1512), logo=700, chip=48, head=88, qr=168, row=True, cap=68, kanok=190),
    "300x100cm": dict(w=3000, h=1000, dpi=72, foot=112, ph=942, edge=30,
                      col=(600, 1900), logo=1180, chip=82, head=132, qr=356, row=False, cap=64, kanok=250),
}


def uri(path):
    mime = {".png": "image/png", ".webp": "image/webp", ".svg": "image/svg+xml", ".ttf": "font/ttf"}[path.suffix]
    return f"data:{mime};base64," + base64.b64encode(path.read_bytes()).decode()


def qr_svg(url):
    """QR เป็นเวกเตอร์ — ขยายเท่าไรขอบก็คม สแกนติด"""
    q = qrcode.QRCode(border=0, error_correction=qrcode.constants.ERROR_CORRECT_Q)
    q.add_data(url)
    q.make(fit=True)
    m = q.get_matrix()
    n = len(m)
    d = "".join(f"M{x} {y}h1v1h-1z" for y, row in enumerate(m) for x, on in enumerate(row) if on)
    return f'<svg viewBox="0 0 {n} {n}" shape-rendering="crispEdges"><path fill="#0C1A33" d="{d}"/></svg>'


def swoosh(w, h):
    """ลายเปลวทองแบบเดียวกับชุดไรเดอร์ พาดจากซ้ายล่างขึ้นขวาบน"""
    def p(*pts):
        return " ".join(f"{x * w:.0f} {y * h:.0f}" for x, y in pts)
    a = f"M{p((0, .80))}C{p((.22, .66), (.40, .93), (.62, .66))}S{p((.90, .20), (1, .22))}C{p((.86, .36), (.78, .74), (.60, .82))}S{p((.20, .80), (0, .80))}Z"
    b = f"M{p((0, .93))}C{p((.24, .84), (.48, 1.02), (.70, .80))}S{p((.92, .48), (1, .46))}C{p((.90, .62), (.82, .90), (.66, .96))}S{p((.22, .90), (0, .93))}Z"
    return (f'<svg class="sw" viewBox="0 0 {w} {h}" preserveAspectRatio="none">'
            f'<path d="{a}" fill="#CFA349" fill-opacity=".17"/><path d="{b}" fill="#E9C873" fill-opacity=".13"/></svg>')


def page(key, name, url):
    s = SIZES[key]
    w, h, x0, x1 = s["w"], s["h"], *s["col"]
    chip = f"{name} เข้าร่วมกับ" if name else "ร้านนี้เข้าร่วมกับ"
    cap = "สแกนสั่ง<br>ร้านนี้" if url != HOME else "สแกนดูร้าน<br>ใกล้คุณ"
    # น้องพร้อมอยู่ซ้าย ยกขึ้นให้โคมพ้นแถบทอง (ปลายภาพยังซ่อนใต้แถบ) · ไรเดอร์อยู่ขวา
    lift = s["foot"] * .9
    np_h = h - lift - h * .025
    with Image.open(ART / "nongprom-clean.png") as im:
        np_w = np_h * im.width / im.height
    # แสงนุ่มหลังน้องพร้อม: ผมและชุดสีเข้มจะได้ไม่กลืนกับพื้นกรมท่า
    people = (f'<div class="glow" style="left:{s["edge"] - np_w * .3:.0f}mm;bottom:{lift:.0f}mm;width:{np_w * 1.6:.0f}mm;height:{np_h:.0f}mm"></div>'
              f'<img class="who" src="{uri(ART / "nongprom-clean.png")}" '
              f'style="height:{np_h:.0f}mm;left:{s["edge"]}mm;bottom:{lift:.0f}mm">'
              f'<img class="who" src="{uri(ART / "rider-clean.png")}" style="height:{s["ph"]}mm;right:{s["edge"]}mm;bottom:0">')
    qrbox = f'<div class="qr"><div class="code" style="width:{s["qr"]}mm;height:{s["qr"]}mm">{qr_svg(url)}</div><b style="font-size:{s["cap"]}mm">{cap}</b></div>'
    text = (f'<div class="chip" data-fit style="font-size:{s["chip"]}mm">{html.escape(chip)}</div>'
            f'<img class="logo" src="{uri(ART / "logo-dark.svg")}" style="width:{s["logo"]}mm">'
            f'<div class="head" data-fit style="font-size:{s["head"]}mm">สั่งออนไลน์ <em>ส่งถึงบ้าน</em></div>')
    col_h = h - s["foot"]
    if s["row"]:                       # ป้ายเล็ก/กลาง: QR อยู่ใต้ข้อความ
        # padding-top ดันลง ให้ขอบบนเหลือที่ตอกตาไก่
        body = f'<div class="col" style="left:{x0}mm;width:{x1 - x0}mm;height:{col_h}mm;padding-top:{h * .03:.0f}mm">{text}{qrbox}</div>'
    else:                              # ป้าย 3 ม.: QR เป็นคอลัมน์ของตัวเอง
        qx = w - s["edge"] - s["ph"] * 949 / 1511
        body = (f'<div class="col" style="left:{x0}mm;width:{x1 - x0}mm;height:{col_h}mm">{text}</div>'
                f'<div class="col tall" style="left:{x1 + 20}mm;width:{qx - x1 - 20:.0f}mm;height:{col_h}mm">{qrbox}</div>')
    k = s["kanok"]
    kanok = uri(KANOK)
    g = s["foot"] * .42
    fonts = "".join(f"@font-face{{font-family:A;font-weight:{wt};src:url({uri(FONT / f'Anuphan_{wt}{nm}.ttf')})}}"
                    for wt, nm in ((500, "Medium"), (600, "SemiBold"), (700, "Bold")))
    return f"""<!doctype html><meta charset="utf-8"><style>
{fonts}
@page{{size:{w}mm {h}mm;margin:0}}
*{{box-sizing:border-box;margin:0;padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}}
html,body{{width:{w}mm;height:{h}mm;overflow:hidden}}
body{{font-family:A;color:#FDF9EE;position:relative;
 background:radial-gradient(ellipse 46% 80% at 50% 40%,#2A4274 0%,rgba(22,41,77,0) 100%),linear-gradient(180deg,#0C1A33,#10223F 60%,#0A1530)}}
.sw{{position:absolute;left:0;top:0;width:100%;height:100%}}
.kn{{position:absolute;top:0;width:{k}mm;opacity:.92}}.kn.r{{right:0}}.kn.l{{left:0;transform:scaleX(-1)}}
.who{{position:absolute;width:auto}}
.glow{{position:absolute;background:radial-gradient(closest-side,rgba(150,176,240,.42),rgba(233,201,120,.13) 62%,rgba(233,201,120,0))}}
.col{{position:absolute;top:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:{h * .012:.1f}mm}}
.chip{{max-width:100%;white-space:nowrap;font-weight:600;color:#E9C873;border:.055em solid #CFA349;border-radius:2em;padding:.02em .8em .08em;line-height:1.45}}
.logo{{display:block;margin:{h * .006:.1f}mm 0}}
.head{{width:100%;white-space:nowrap;text-align:center;font-weight:700;line-height:1.38}}.head em{{font-style:normal;color:#F4CF73}}
.qr{{display:flex;align-items:center;gap:{s['qr'] * .13:.0f}mm;background:#FDF9EE;color:#0C1A33;border-radius:{s['qr'] * .11:.0f}mm;
 padding:{s['qr'] * .075:.1f}mm;border:{s['qr'] * .022:.1f}mm solid #CFA349}}
.qr b{{font-weight:700;line-height:1.3;white-space:nowrap;padding-right:.25em}}
.code svg{{display:block;width:100%;height:100%}}
.tall .qr{{flex-direction:column;gap:{s['qr'] * .03:.0f}mm;text-align:center}}.tall .qr b{{padding:0}}
.foot{{position:absolute;left:0;bottom:0;width:100%;height:{s['foot']}mm;display:flex;align-items:center;justify-content:center;gap:{g * 1.2:.0f}mm;
 background:linear-gradient(90deg,#B9862F,#F0CF7C 30%,#E4B95C 70%,#B9862F);color:#0C1A33;font-weight:700;font-size:{g * 1.14:.1f}mm;white-space:nowrap;
 border-top:{s['foot'] * .06:.1f}mm solid #FFF1C4}}
.foot i{{width:{g * .28:.1f}mm;height:{g * .28:.1f}mm;border-radius:50%;background:#0C1A33}}
</style>
{swoosh(w, h)}
<img class="kn l" src="{kanok}"><img class="kn r" src="{kanok}">
{people}
{body}
<div class="foot"><span>thaiprompt.online</span><i></i><span>LINE {LINE_ID}</span></div>
<script>
// ย่อข้อความหลังฟอนต์โหลดครบเท่านั้น: ถ้าวัดด้วยฟอนต์สำรองจะได้ขนาดผิด
window.fitted = Promise.all([...document.fonts].map(f => f.load())).then(() => {{
  document.querySelectorAll('[data-fit]').forEach(e => {{
    let f = parseFloat(e.style.fontSize);
    const box = e.parentElement.clientWidth;
    while ((e.scrollWidth > e.clientWidth + 1 || e.offsetWidth > box) && f > 8) e.style.fontSize = (f -= 1) + 'mm';
  }});
}});
</script>"""


def overview(files, out):
    """วางทั้ง 3 ขนาดในสัดส่วนจริงต่อกัน ให้เลือกง่าย"""
    k = .62                                          # พิกเซลต่อมิลลิเมตร
    pad, label = 90, 80
    font = ImageFont.truetype(str(FONT / "Anuphan_600SemiBold.ttf"), 44)
    width = int(3000 * k) + pad * 2
    height = pad + sum(int(s["h"] * k) + label + 50 for s in SIZES.values())
    c = Image.new("RGB", (width, height), "#E9E6DF")
    d = ImageDraw.Draw(c)
    y = pad
    for key, s in SIZES.items():
        im = Image.open(files[key]).convert("RGB").resize((int(s["w"] * k), int(s["h"] * k)), Image.LANCZOS)
        x = (width - im.width) // 2
        d.text((x, y), f"{s['w'] // 10} × {s['h'] // 10} ซม.", fill="#0C1A33", font=font)
        d.rectangle([x + 10, y + label + 12, x + im.width + 10, y + label + im.height + 12], fill="#C9C4B8")
        c.paste(im, (x, y + label))
        y += label + im.height + 50
    c.save(out, quality=90)


def output_dir(name, url):
    root = HERE / "out"
    if not name and url == HOME:
        return root
    # ชื่อที่แปลงเป็นชื่อโฟลเดอร์เดียวกัน หรือชื่อเดียวกันแต่ QR ต่างกัน ต้องแยกไฟล์
    slug = re.sub(r'[\\/:*?"<>|\s\x00-\x1f]+', "-", name)[:60].strip("-.") or "shop"
    key = hashlib.sha256(f"{name}\0{url}".encode("utf-8")).hexdigest()[:16]
    return root / f"{slug}-{key}"


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    sys.stderr.reconfigure(encoding="utf-8")
    ap = argparse.ArgumentParser()
    ap.add_argument("--name", default="", help="ชื่อร้าน (ไม่ใส่ = ป้ายกลางใช้ได้ทุกร้าน)")
    ap.add_argument("--url", default="", help="ลิงก์หน้าร้านสำหรับ QR (ไม่ใส่ = หน้าแรกไทยพร้อม)")
    a = ap.parse_args()
    if a.url and not a.url.startswith("https://"):
        ap.error("--url ต้องขึ้นต้นด้วย https://")
    name, url = a.name.strip(), a.url.strip() or HOME
    out = output_dir(name, url)
    out.mkdir(parents=True, exist_ok=True)
    for n in ("nongprom", "rider"):
        if not (ART / f"{n}-clean.png").exists():
            assets.clean_cutout(n)
    files = {}
    with sync_playwright() as p:
        browser = p.chromium.launch(channel="chrome")
        for key, s in SIZES.items():
            doc = page(key, name, url)
            pg = browser.new_page(viewport={"width": round(s["w"] * MM), "height": round(s["h"] * MM)},
                                  device_scale_factor=s["dpi"] / 96)
            pg.set_content(doc, wait_until="load")
            pg.evaluate("window.fitted")
            # ข้อความและ QR ต้องอยู่ห่างขอบบนอย่างน้อย 4% ของความสูง (เผื่อพับขอบ/ตาไก่) และไม่จมใต้แถบทอง
            top, bottom = pg.evaluate("""() => { const r = [...document.querySelectorAll('.col > *')].map(e => e.getBoundingClientRect());
                return [Math.min(...r.map(x => x.top)), Math.max(...r.map(x => x.bottom))]; }""")
            top, bottom = top / MM, bottom / MM
            if top < s["h"] * .04 or bottom > s["h"] - s["foot"] - s["h"] * .012:
                raise SystemExit(f"{key}: ข้อความล้น บน {top:.0f} มม. ล่าง {bottom:.0f} มม. — ลดขนาดใน SIZES")
            stem = f"thaiprompt-vinyl-{key}"
            png = pg.screenshot(type="png")
            jpg = out / f"{stem}.jpg"
            im = Image.open(io.BytesIO(png)).convert("RGB")
            im.save(jpg, quality=95, subsampling=0, dpi=(s["dpi"], s["dpi"]))
            im.resize((1600, round(1600 * s["h"] / s["w"])), Image.LANCZOS).save(out / f"preview-{key}.jpg", quality=90)
            pg.pdf(path=out / f"{stem}.pdf", prefer_css_page_size=True, print_background=True)
            files[key] = jpg
            pg.close()
            print(f"{key}: {im.width}×{im.height} px @{s['dpi']} dpi · pdf {(out / f'{stem}.pdf').stat().st_size / 1e6:.1f} MB"
                  f" · jpg {jpg.stat().st_size / 1e6:.1f} MB")
        browser.close()
    overview(files, out / "overview.jpg")
    print(out)


if __name__ == "__main__":
    main()
