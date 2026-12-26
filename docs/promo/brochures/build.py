"""แผ่นพับ 3 ทบ Thai Prompt 4 แบบ (ไรเดอร์ · ร้านค้า · ผู้ซื้อ · นักธุรกิจ) A4 แนวนอน หน้า–หลัง

ใช้: python docs/promo/brochures/build.py  → out/<แบบ>-a4.pdf (พิมพ์เอง) · <แบบ>-press.pdf (โรงพิมพ์ ตัดตก 3 มม.) · ภาพตัวอย่าง
ด้านนอก [แผ่นพับเก็บ 97][ปกหลัง 100][ปกหน้า 100] · ด้านใน [100][100][97] · พิมพ์สองหน้าแบบพลิกด้านสั้น
อัตราตรวจกับ production 23 ธ.ค. 2569 · GP ใช้กติกาที่เจ้าของสั่ง 23 ธ.ค. · VAT และการถอนใช้กติกา 25 ธ.ค. 2569
เปลี่ยนค่าเมื่อไร ให้แก้ที่นี่แล้วรันใหม่
"""
import base64
import io
import sys
from pathlib import Path

import qrcode
from PIL import Image
from playwright.sync_api import sync_playwright

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUT = HERE / "out"
IMG = (HERE / "img").as_uri()
BRAND = (ROOT / "public/images/brand").as_uri()
FONT = (ROOT / "thaiprompt/assets/fonts").as_uri()
LINE_ID = "@471wvwud"
LINE_URL = "https://line.me/R/ti/p/%40471wvwud"
REG_URL = "https://main.thaiprompt.online/register"
SITE = "thaiprompt.online"                           # ที่อยู่ที่พิมพ์ให้คนอ่าน (ส่งต่อไป main. ให้เอง)

# ===== อัตรา =====
fee = lambda km: 10 + max(0, km - 1) * 10          # rider.base_fee / per_km_fee / free_km
ride = lambda km: fee(km) * 80 // 100              # rider.rider_share_percent
# ส่วนที่ระบบหัก 20% (เจ้าของสั่ง 25 ธ.ค. 2569): แพลตฟอร์มเก็บครึ่งหนึ่ง อีกครึ่งแบ่ง 30/20/50 → ของค่าส่ง: คีย์แมน 2% สายงาน 5% แพลตฟอร์ม 13%
FEE_KEYMEN, FEE_TREE = 2, 5
assert ((100 - 80) * 20 // 200, (100 - 80) * 50 // 200) == (FEE_KEYMEN, FEE_TREE)
PV = [5, 3, 2, 1, 1]                                # unilevel_levels (% ของ PV)
MGMT = [16, 11, 8, 7, 6, 5, 5, 4, 4, 4] + [3] * 10  # gp_split.management_levels
assert sum(MGMT) == 100 and (fee(4), ride(4)) == (40, 32)
assert 120 * 70 // 100 == 84                         # ข้าว 120 บาท ถูกหัก GP 30%
VAT_TOTAL = round((200 + fee(4)) * 1.07, 2)        # ร้าน e-commerce ที่จด VAT: ราคาและค่าส่งที่ลูกค้าเห็นรวม VAT แล้ว ไม่บวกเพิ่มตอนจ่าย
assert VAT_TOTAL == 256.8
# GP บวกบนราคาร้าน: เดือนแรกทุกร้าน 0% จากนั้นตลาดไทยพร้อมคงที่ ร้าน e-commerce ตามแพ็กเกจ (vendor_packages)
GP_FRESH = 10
PACKAGES = [("Free", "ฟรี", 15), ("Basic", "999", 10), ("Premium", "2,999", 7), ("Enterprise", "ตามตกลง", 5)]   # ชื่อ · บาทต่อเดือน · GP%
GP_RANGE = f"{min(p[2] for p in PACKAGES)}–{max(p[2] for p in PACKAGES)}%"
# ภาษีตอนถอนตามที่มาของเงิน ทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ (ไรเดอร์: แพลตฟอร์มออกอีกครึ่ง เพราะหักค่าส่ง 20% ไปแล้ว)
# ร้าน e-commerce: จด VAT = 0% (VAT รวมในราคาที่ลูกค้าเห็นแล้ว) · ไม่จด VAT = 3% (เจ้าของสั่ง 25 ธ.ค. 2569)
TAX = {"general": 3, "fresh": 3, "rider": 1.5, "shop": 0, "shop_novat": 3}


def qr(url):
    q = qrcode.QRCode(border=0, box_size=16, error_correction=qrcode.constants.ERROR_CORRECT_M)
    q.add_data(url)
    b = io.BytesIO()
    q.make_image(fill_color="#0c1a33", back_color="white").save(b, "PNG")
    return "data:image/png;base64," + base64.b64encode(b.getvalue()).decode()


def photo(name):
    """ภาพถ่าย .webp → JPEG เพราะ Chrome ฝัง .webp ลง PDF แบบไม่บีบ (ไฟล์เคยใหญ่ถึง 9.6 MB)"""
    if not name.endswith(".webp"):
        return f"{IMG}/{name}"
    b = io.BytesIO()
    Image.open(HERE / "img" / name).convert("RGB").save(b, "JPEG", quality=90, subsampling=0)
    return "data:image/jpeg;base64," + base64.b64encode(b.getvalue()).decode()


CSS = f"""
@font-face{{font-family:A;font-weight:400;src:url({FONT}/Anuphan_400Regular.ttf)}}
@font-face{{font-family:A;font-weight:600;src:url({FONT}/Anuphan_600SemiBold.ttf)}}
@font-face{{font-family:A;font-weight:700;src:url({FONT}/Anuphan_700Bold.ttf)}}
*{{box-sizing:border-box;margin:0;padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}}
:root{{--n:#0c1a33;--n2:#16294d;--g:#cfa349;--g2:#e9c873;--iv:#fdf9ee;--ink:#1b2438;--mut:#5a6377;--line:#e6dabf}}
body{{text-wrap:pretty;font:400 9.7pt/1.4 A;color:var(--ink)}}
.pg{{position:relative;overflow:hidden;break-after:page;background:var(--iv)}}.pg:last-child{{break-after:auto}}.pg:first-of-type{{background:var(--n)}}
.p{{position:absolute;overflow:hidden}}.in{{position:absolute;display:flex;flex-direction:column;justify-content:space-between}}
.navy{{background:var(--n);color:#fff}}.iv{{background:var(--iv)}}.soft{{background:#f7efdc}}
h1{{font:700 26pt/1.2 A}}h2{{font:700 18pt/1.22 A;color:var(--n)}}.navy h2{{color:var(--g2)}}h3{{font:700 11.4pt/1.35 A;color:var(--n)}}.navy h3{{color:var(--g2)}}
.m{{color:var(--mut);font-size:8.5pt;line-height:1.36}}.navy .m{{color:#c4cde0}}
.rule{{width:16mm;height:1.1mm;background:var(--ac);border-radius:1mm;margin-top:2mm}}
.card{{background:#fff;border:.3mm solid var(--line);border-radius:3mm;padding:2.5mm 3.6mm}}.navy .card{{background:var(--n2);border-color:#30477a}}
.soon{{border:.5mm dashed var(--g);background:#fffaf0}}
.tag{{display:inline-block;background:var(--g);color:var(--n);font:700 8.4pt/1.3 A;border-radius:5mm;padding:.5mm 3mm;white-space:nowrap}}
.chip{{display:inline-block;border:.35mm solid var(--g2);color:#fff;font-weight:600;font-size:9.4pt;border-radius:6mm;padding:1mm 3.4mm;margin:0 1.2mm 1.8mm 0;white-space:nowrap}}
.nums{{display:flex;gap:2.4mm}}.nums>div{{flex:1;background:var(--n);color:#fff;border-radius:3mm;text-align:center;padding:2.2mm 1mm 1.9mm;font-size:9pt;line-height:1.3}}.nums b{{display:block;font:700 21pt/1.15 A;color:var(--g2)}}.gp b{{font-size:17.5pt}}
.pt{{display:flex;gap:3mm;align-items:flex-start}}.pt i{{flex:none;width:6mm;height:6mm;border-radius:50%;background:var(--ac);color:#fff;font:700 9pt/6mm A;text-align:center;margin-top:.4mm}}
.pt b{{font-weight:700;color:var(--n);display:block;line-height:1.3}}.navy .pt b{{color:#fff}}.pt span{{font-size:9.3pt;color:var(--mut);line-height:1.36;display:block}}.navy .pt span{{color:#c4cde0}}
ul{{list-style:none}}li{{position:relative;padding:.35mm 0 .35mm 4.4mm;font-size:9.4pt;line-height:1.36}}li:before{{content:"";position:absolute;left:.4mm;top:2.1mm;width:1.8mm;height:1.8mm;border-radius:50%;background:var(--ac)}}
table{{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}}th{{font-weight:600;font-size:8.8pt;color:var(--mut);text-align:right;padding:.8mm 1mm;border-bottom:.4mm solid var(--line)}}
td{{text-align:right;padding:.7mm 1mm;border-bottom:.2mm solid #efe5cd}}tr:last-child td{{border:0}}th:first-child,td:first-child{{text-align:left}}td b{{color:var(--ac);font-size:11.4pt}}.sum td{{font-weight:700;color:var(--n);border-top:.4mm solid var(--n)}}
.pn b{{display:block;font:700 12.2pt/1.3 A;color:#a8321f}}.pn span{{display:block;color:var(--mut);font-size:9.9pt}}.pn em{{font-size:10.4pt;display:block;font-style:normal;font-weight:600;color:var(--n);border-left:1mm solid var(--ac);padding-left:2.4mm;margin-top:.8mm}}.navy .pn b{{color:#ffb59d}}.navy .pn span{{color:#c4cde0}}.navy .pn em{{color:#fff;border-color:var(--g2)}}
.fq{{margin-top:.9mm}}.fq b{{display:block;color:var(--n);font-size:9.4pt;line-height:1.35}}.fq span{{display:block;color:var(--mut);font-size:8.9pt;line-height:1.36}}.ok{{background:#157a52;color:#fff}}
.photo{{position:absolute;object-fit:cover}}
.w{{display:flex;align-items:flex-end;gap:2mm;height:8.6mm;font-weight:600;font-size:9.4pt;color:var(--n)}}.w u{{flex:1;border-bottom:.35mm solid #8b94a8;text-decoration:none;height:100%}}
"""

AC = {"rider": "#d95f0a", "shop": "#157a52", "buyer": "#b8442f", "business": "#9a7426"}
BL = 3  # ตัดตก มม.


def pts(items):
    return "".join(f'<div class="pt"><i>{i}</i><div><b>{t}</b><span>{d}</span></div></div>' for i, (t, d) in enumerate(items, 1))


def tb(rows, heads=None, last=False):
    h = "<tr>" + "".join(f"<th>{x}</th>" for x in heads) + "</tr>" if heads else ""
    return "<table>" + h + "".join(f'<tr{" class=sum" if last and i == len(rows) - 1 else ""}>' + "".join(f"<td>{c}</td>" for c in r) + "</tr>" for i, r in enumerate(rows)) + "</table>"


def h(t, sub=""):
    return f'<div><h2>{t}</h2><div class="rule"></div>{f"<div class=m style=margin-top:2mm>{sub}</div>" if sub else ""}</div>'


def panel(x, w, cls, body, extra="", pad=7.5):
    """x,w = ตำแหน่งบนแผ่นจริง (มม.) — พื้นหลังล้นออกขอบ 3 มม. เฉพาะด้านที่ติดขอบกระดาษ"""
    l = BL if x == 0 else 0
    r = BL if x + w == 297 else 0
    return (f'<div class="p {cls}" style="left:{x - l}mm;top:-{BL}mm;width:{w + l + r}mm;height:{210 + 2 * BL}mm">{extra}'
            f'<div class="in" style="left:{l + pad}mm;width:{w - 2 * pad}mm;top:{BL + 9}mm;height:{210 - 18}mm">{body}</div></div>')


def cover(pic, pos, who, title, sub, chips):
    ex = (f'<img class="photo" src="{photo(pic)}" style="left:0;top:0;width:100%;height:128mm;object-position:{pos}">'
          '<div style="position:absolute;left:0;top:0;width:100%;height:46mm;background:linear-gradient(rgba(12,26,51,.95),rgba(12,26,51,.78) 55%,rgba(12,26,51,0))"></div>'
          '<div style="position:absolute;left:0;top:82mm;width:100%;height:46.5mm;background:linear-gradient(rgba(12,26,51,0),#0c1a33)"></div>'
          f'<img src="{IMG}/brand-kanok-gold.webp" style="position:absolute;right:-14mm;bottom:-10mm;width:62mm;opacity:.16">')
    return ex, (f'<img src="{BRAND}/thaiprompt-logo-dark.png" style="width:50mm"><div><span class="tag" style="font-size:11pt;padding:.8mm 4.4mm">{who}</span>'
                f'<h1 style="margin:3mm 0 2.4mm;color:#fff">{title}</h1><div style="font-size:11.4pt;color:#dfe5f1;margin-bottom:4mm">{sub}</div>{"".join(f"<span class=chip>{c}</span>" for c in chips)}</div>')


def back(say, sub):
    return (f'<div style="text-align:center"><img src="{BRAND}/thaiprompt-logo-dark.png" style="width:42mm"><h2 style="margin-top:2.6mm">คุยกับทีมงานได้เลย</h2><div style="color:#dfe5f1">{sub}</div></div>'
            f'<div style="background:#fff;border-radius:4mm;padding:4mm;display:flex;gap:4.4mm;align-items:center;color:var(--ink)"><img src="{qr(LINE_URL)}" class="qr" style="width:30mm;height:30mm;flex:none">'
            f'<div><div style="background:#06c755;color:#fff;font:700 9.6pt/1.3 A;border-radius:5mm;padding:.9mm 0;text-align:center;width:32mm">เพิ่มเพื่อน LINE</div><div style="font:700 15pt/1.3 A;color:var(--n);margin-top:1.4mm">{LINE_ID}</div><div style="font-size:9pt;color:var(--mut);line-height:1.38;margin-top:.8mm">สแกนแล้วทักว่า<br><b style="color:var(--n)">“{say}”</b></div></div></div>'
            '<div style="background:#fffdf7;border:.6mm solid var(--g);border-radius:4mm;padding:3mm 5mm 4.4mm"><div style="font:700 11.6pt/1.3 A;color:var(--n)">ทีมงานผู้ดูแลคุณ</div>'
            + "".join(f'<div class="w">{t}<u></u></div>' for t in ("ชื่อ", "เบอร์โทร", "LINE", "รหัสแนะนำ", "พื้นที่ดูแล")) + '</div>'
            '<div class="card"><h3>ตรวจสอบเราได้</h3><div style="font-size:9pt;line-height:1.5"><b>บริษัท เอ็กซ์แมน เอ็นเตอร์ไพรส์ จำกัด</b><br>เลขทะเบียนนิติบุคคล 0675563000120<br>ค้นชื่อบริษัทได้ที่เว็บกรมพัฒนาธุรกิจการค้า<br>โทร 088-5782958 · support@thaiprompt.online</div></div>'
            f'<div style="text-align:center;font-size:8.6pt;color:#c4cde0;line-height:1.45"><b style="color:var(--g2);font-size:10.4pt">{SITE}</b><br>ข้อมูล ณ 26 ธ.ค. 2569 อัตราอาจเปลี่ยนตามประกาศ<br>เปิดบริการทีละพื้นที่ สอบถามพื้นที่ของคุณได้ทาง LINE</div>')


def strip(img, pos="50% 50%", ht=39):
    return f'<img src="{photo(img)}" style="width:100%;height:{ht}mm;object-fit:cover;object-position:{pos};border-radius:3mm;display:block">'


def pain(items):
    """เปิดแผล: ปัญหาที่เจอจริง → ไทยพร้อมแก้อย่างไร"""
    return "".join(f'<div class="pn"><b>{q}</b><span>{d}</span><em>{a}</em></div>' for q, d, a in items)


def faq(items, t="คำถามที่พบบ่อย"):
    return f'<div class="card"><h3>{t}</h3>' + "".join(f'<div class="fq"><b>{q}</b><span>{a}</span></div>' for q, a in items) + '</div>'


def ul(t, items, cls=""):
    return f'<div class="card {cls}"><h3>{t}</h3><ul>{"".join(f"<li>{i}</li>" for i in items)}</ul></div>'


def join(title, steps, *rest, qr_t="สแกนเพื่อสมัครฟรี"):
    return (h(title) + pts(steps)
            + f'<div class="card" style="display:flex;gap:4mm;align-items:center"><img src="{qr(REG_URL)}" class="qr" style="width:20mm;height:20mm;flex:none"><div><h3>{qr_t}</h3><div class="m">หรือพิมพ์ที่อยู่นี้<br>{SITE}/register<br>แล้วใส่รหัสแนะนำหลังแผ่นพับ</div></div></div>'
            + "".join(rest))


SOON = '<span class="tag">เร็ว ๆ นี้</span>'
NW = lambda s: f'<span style="white-space:nowrap">{s}</span>'
STORES = f'{NW("7-Eleven")} {NW("ไทยฟู้ดส์")} แม็คโคร KFC'
BRANDS = "ชื่อร้านเป็นตัวอย่างสถานที่ซื้อ ไม่ใช่พันธมิตรหรือผู้สนับสนุนของไทยพร้อม"
kms = [1, 2, 4, 6, 10, 15]


def nb(v):
    return f"{v:,.2f}".removesuffix(".00")


def withdraw(x, who="general"):
    """ถอน x บาท → (ยอดถอน, ค่าธรรมเนียม, ภาษี, เข้าบัญชี) · ค่าธรรมเนียมเฉพาะกระเป๋าส่วนตัว ตั้งแต่ 1,000 บาทต่อรอบ เสีย 10 บาท · who = คีย์ใน TAX"""
    f, t = 10 if who == "general" and x >= 1000 else 0, x * TAX[who] / 100
    return [nb(v) for v in (x, f, t, x - f - t)]


assert withdraw(1000)[3] == "960" and withdraw(1000, "rider")[3] == "985" and withdraw(1000, "shop")[3] == "1,000" and withdraw(1000, "fresh")[3] == "970"


B = {}

# ---------- ไรเดอร์ ----------
BUY, SELL = 150, 170
B["rider"] = dict(
    cover=cover("rider.jpg", "57% 50%", "สำหรับไรเดอร์", "วิ่งใกล้บ้าน<br>ได้ 80% ทุกงาน", "รับงานเมื่อว่าง เลือกงานเองได้", ["สมัครฟรี", "ไม่มีกะบังคับ", "โบนัสและทิปได้เต็ม"]),
    back=back("สมัครไรเดอร์ + อำเภอ", "สมัคร สอบถาม หรือให้ทีมงานช่วยลงทะเบียน"),
    flap=(h("วิ่งทั้งวัน<br>ทำไมเงินเหลือน้อย")
          + pain([("รับงานแล้วเพิ่งรู้ว่าไม่คุ้ม", "ทางไกล ค่าวิ่งน้อย น้ำมันจ่ายเอง", "เห็นระยะทางและเงินที่จะได้ ก่อนกดรับ"),
                  ("ไปถึงแล้วลูกค้าไม่รับของ", "เสียทั้งเวลาและค่าน้ำมัน", "รับของแล้วส่งไม่สำเร็จ ได้ค่าวิ่งครึ่งหนึ่ง"),
                  ("ต้องสำรองเงินและเก็บเงินสด", "เสี่ยงเงินขาด เสี่ยงลูกค้าไม่จ่าย", "ร้านในระบบ ลูกค้าจ่ายครบแล้วทุกงาน"),
                  ("ส่งเสร็จแล้ว เงินยังค้าง", "ลูกค้าไม่กดรับ ไม่รู้จะได้เงินเมื่อไร", "สแกน QR ของลูกค้า งานปิด เงินเข้าทันที")])
          + f'<div class="card soon">{SOON}<h3 style="margin-top:1mm">เปิดร้านเอง ซื้อเอง ส่งเอง</h3><div>ไปซื้อของจากร้านนอกระบบมาส่งได้ เช่น {STORES} คุณเสนอราคาขายเอง ลูกค้ายืนยันก่อนคุณซื้อ ส่วนต่างคือกำไร</div>'
          + tb([("ออกเงินซื้อของ", f"−{BUY}"), ("ราคาที่คุณตั้งขาย", f"+{SELL}"), ("ค่าส่ง 4 กม. ส่วนของคุณ", f"+{ride(4)}"), ("เหลือก่อนหักค่าน้ำมัน", f"<b>{SELL - BUY + ride(4)} บาท</b>")], last=True)
          + f'<div class="m">ตัวอย่างการคำนวณ ไม่ใช่การรับประกันรายได้ · ลูกค้าจ่ายครบก่อน แต่คุณออกเงินซื้อของเอง · ทางอ้อมไปร้าน 2 กม.แรกไม่คิดเงิน เกินนั้นมีค่าอ้อมเพิ่ม · {BRANDS}</div></div>'),
    in1=(h("ไรเดอร์ไทยพร้อม ได้อะไร") + '<div class="nums"><div><b>80%</b>ของค่าส่ง</div><div><b>100%</b>โบนัสและทิป</div><div><b>0 ฿</b>ค่าสมัคร</div></div>'
         + pts([("งานใกล้บ้าน", "ระบบหาไรเดอร์ใกล้ร้านก่อน ส่งไกลสุด 15 กม."), ("เลือกเวลาเอง", "ไม่มีกะบังคับ วิ่งแอปอื่นด้วยได้"), ("ลูกค้าประจำเรียกคุณได้", "ลูกค้ากดหัวใจให้ไรเดอร์ที่ชอบ และเรียกคนเดิมได้"), ("ของหนัก ร้านเพิ่มโบนัสได้", "โบนัสเป็นของไรเดอร์เต็มจำนวน")])
         + ul("จบงานแล้ว เงินไม่ค้าง", ["สแกน QR ของลูกค้า งานปิดและเงินเข้ากระเป๋า", "ลูกค้าไม่ออกมารับ: ถ่ายรูป 2 รอบ ห่างกัน 3 นาที ถ้าไม่มีร้องเรียน เงินเข้าใน 24 ชั่วโมง", "มีปัญหา ทีมงานดูหลักฐานและตัดสินให้"])
         + ul("ดูแลข้อมูลของคุณ", ["เก็บตำแหน่งเฉพาะตอนมีงาน ลบเมื่อครบ 30 วัน", "แผนที่สาธารณะแสดงตำแหน่งแบบคลาดเคลื่อน"]) + strip("aud-r2.webp", "50% 40%", 31)),
    in2=(h("ได้เท่าไรต่องาน", "ค่าส่ง 10 บาทใน กม.แรก และ 10 บาทต่อ กม.ถัดไป") + f'<div class="card">{tb([(f"{k} กม.", f"{fee(k)} บาท", f"<b>{ride(k)} บาท</b>") for k in kms], ["ระยะส่ง", "ค่าส่ง", "คุณได้"])}</div>'
         f'<div class="card"><h3>งาน 4 กม. ที่มีโบนัสและทิป</h3>{tb([("80% ของค่าส่ง", ride(4)), ("โบนัสจากร้าน", 20), ("ทิปจากลูกค้า", 10), ("รวมที่ได้", f"<b>{ride(4) + 30} บาท</b>")], last=True)}<div class="m">โบนัสและทิปไม่ได้มีทุกงาน</div></div>'
         f'<div class="card"><h3>ลองคิดเป็นวัน (งานละ 4 กม.)</h3>{tb([(f"{n} งาน", f"{n} × {ride(4)}", f"<b>{n * ride(4)} บาท</b>") for n in (5, 10, 15)])}<div class="m">ตัวอย่างการคำนวณ ไม่ใช่การรับประกันรายได้หรือจำนวนงาน ยังไม่หักค่าน้ำมันและค่าดูแลรถ</div></div>'
         + ul("เงินประกัน 500 บาท ผ่อนได้", ["ไม่ต้องจ่ายก้อนก่อนเริ่มวิ่ง", "หักจากค่าวิ่ง เลือกยอดต่อบิลเองได้", "ขอคืนได้เมื่อเลิกเป็นไรเดอร์"])),
    in3=join("เริ่มวิ่งใน 4 ขั้น", [("สมัครสมาชิกฟรี", "เลือกบทบาทไรเดอร์"), ("ยืนยันตัวตน", "บัตรประชาชนและถ่ายใบหน้าในแอป"), ("ส่งเอกสาร", "แล้วรอทีมงานตรวจและอนุมัติ"), ("เปิดรับงานในแอป", "รับงาน ส่งของ เงินเข้ากระเป๋า")],
             ul("เอกสารที่ใช้", ["บัตรประชาชน และรูปหน้าตรง", "ใบขับขี่ และสำเนาทะเบียนรถ", "จักรยาน ไม่ต้องใช้ใบขับขี่และทะเบียนรถ"]),
             faq([("ค่าส่งอีก 20% ไปไหน", "แพลตฟอร์มเก็บครึ่งหนึ่งไว้ดูแลระบบและจ่ายค่าวิ่งของงานที่ส่งไม่สำเร็จ อีกครึ่งนำมาแบ่ง มีส่วนของนักธุรกิจ 20 ชั้นและคีย์แมนในพื้นที่ คุณสมัครเป็นนักธุรกิจด้วยได้ ประกันภัยไรเดอร์เป็นแผน ยังไม่เปิดใช้"), ("ถอนเงินเสียเท่าไร", f"ไม่มีค่าธรรมเนียม โอนทุกวันศุกร์ ภาษีเพียง {TAX['rider']}% อีก {TAX['general'] - TAX['rider']}% แพลตฟอร์มออกให้ เพราะหักค่าส่ง 20% ไปแล้ว เช่น ถอน 1,000 เข้าบัญชี {withdraw(1000, 'rider')[3]} บาท"), ("ให้คนอื่นวิ่งแทนได้ไหม", "ไม่ได้ เพื่อความปลอดภัยของทุกคน")])))

# ---------- ร้านค้า ----------
ONLINE_AT = "<tr><td><strong>Free</strong>"               # แทรกหัวกลุ่ม "ร้าน e-commerce" ก่อนแพ็กเกจแรก
ONLINE_ROW = '<tr><td colspan="5" style="font-weight:600;font-size:8.8pt;color:var(--mut);padding-top:1.4mm">ร้าน e-commerce เลือกแพ็กเกจได้</td></tr>'
# ตารางเทียบร้าน 2 แบบ (ข้อความชุดเดียวกับ [[shop.compare]] ในห้องเรียน · เจ้าของสั่ง 25 ธ.ค. 2569)
TWO_SHOPS = [("เหมาะกับ", "อาหาร ของสด รถเข็น ตลาดนัด ร้านใกล้บ้าน", "ร้านขายสินค้าออนไลน์เต็มรูปแบบ"),
             ("เปิดร้าน", "สมัครแล้วขายได้เลย", "ส่งคำขอให้ตรวจก่อน"),
             (NW("ยืนยันตัวตน"), "เฉพาะตอนถอนเงิน", "ก่อนลงสินค้า<br>และตอนถอนเงิน"),
             ("จุดเด่น", "กดเปิดปิดร้านรายวัน<br>ร้านเคลื่อนที่บนแผนที่<br>แจ้งคนที่ติดตาม<br>เมื่อเปิดร้าน", "POS และไลฟ์สด<br>แต่งหน้าร้าน คูปอง<br>ฉลากบาร์โค้ด พนักงาน<br>ใบกำกับภาษี รายงาน"),
             ("ค่า GP", f"ฟรีเดือนแรก<br>แล้ว {GP_FRESH}%", f"ฟรีเดือนแรก<br>แล้ว {NW(GP_RANGE)}<br>ตามแพ็กเกจ"),
             ("ไรเดอร์", "มี", "มี")]


def two_shops():
    td = "padding:1.2mm 1.8mm;vertical-align:top;text-align:left;font-size:9pt;line-height:1.36;white-space:normal"
    head = lambda bg, t, d: f'<th style="background:{bg};color:#fff;padding:2mm 1.8mm;text-align:left;font:700 10pt/1.3 A;border-radius:2mm 2mm 0 0;border:0">{t}<div style="font:400 8.4pt/1.3 A;opacity:.86">{d}</div></th>'
    return ('<table style="width:100%;table-layout:fixed;border-collapse:separate;border-spacing:1mm 0"><colgroup><col style="width:18.5mm"><col><col></colgroup>'
            f'<tr><th style="border:0"></th>{head("var(--ac)", "ตลาดไทยพร้อม", "เดิมชื่อ ตลาดสด")}{head("#0c1a33", NW("ร้าน e-commerce"), "มี POS และไลฟ์สด")}</tr>'
            + "".join(f'<tr><td style="{td};padding-left:0;font-weight:700">{a}</td><td style="{td};background:#eef7f1">{b}</td><td style="{td};background:#eef1f8">{c}</td></tr>' for a, b, c in TWO_SHOPS)
            + '</table>')


B["shop"] = dict(
    cover=cover("shop.jpg", "28% 50%", "สำหรับร้านค้า", "ตั้งราคาเท่าไร<br>ได้เต็มเท่านั้น", "เปิดร้านฟรี ให้คนในพื้นที่สั่งถึงบ้าน", ["เดือนแรก GP 0%", "ไม่มีค่าแรกเข้า", "ทีมงานช่วยลงร้าน"]),
    back=back("เปิดร้าน + ชื่อร้าน + ตำบล", "ให้ทีมงานช่วยถ่ายรูป ลงเมนู และเปิดร้าน"),
    flap=(h("ขายดี<br>แต่เงินหายไปไหน")
          + pain([("ค่า GP กินกำไร", "ถ้าแอปหัก 30% ข้าว 120 บาท เหลือเข้าร้าน 84 บาท", "GP บวกบนราคาร้าน ร้านได้ 120 บาทเต็ม"),
                  ("ขึ้นราคาก็โดนบ่น ไม่ขึ้นก็ขาดทุน", "ต้องคิดเองว่าบวกเท่าไร ถึงจะพอค่า GP", "ใส่ราคาหน้าร้านได้เลย ระบบบวก GP ให้เอง"),
                  ("ทำของเสร็จ แต่ลูกค้าหาย", "ของเหลือ ทุนจม ไม่มีคนรับผิดชอบ", "ลูกค้าจ่ายครบก่อน ร้านจึงเริ่มทำของ"),
                  ("ลงร้านเองไม่เป็น ไม่มีเวลา", "ถ่ายรูป พิมพ์เมนู ตั้งค่า ยุ่งยาก", "ทีมงานในพื้นที่ช่วยทำให้ถึงร้าน")])
          + strip("aud-m6.webp", "50% 30%", 42) + '<div class="card" style="text-align:center"><h3>ไทยพร้อมให้ร้านได้ราคาเต็ม</h3>มีร้านให้เลือก 2 แบบ เปิดด้านใน ดูตารางเทียบ</div>'),
    in1=(h("ร้าน 2 แบบ เลือกให้ตรง") + two_shops()
         + '<div class="card"><h3>มีทั้งสองแบบได้ในบัญชีเดียว</h3><div>เงินแยก 3 กระเป๋า: ส่วนตัว ตลาดไทยพร้อม e-commerce</div></div>'
         + ul("เงินเข้ากระเป๋าเมื่อไร", ["ส่งด้วยไรเดอร์: เมื่อส่งมอบสำเร็จ", "ลูกค้าไม่กดยืนยัน: ระบบปิดงานเองใน 24 ชั่วโมง", "ส่งพัสดุ: หลังของถึง 7 วัน"])
         + ul("เวลาที่ร้านต้องรักษา", ["กดรับออเดอร์ภายใน 30 นาที", "เตรียมของเกิน 45 นาที ลูกค้ายกเลิกได้", "เกิน 90 นาที ระบบยกเลิกและคืนเงินลูกค้า"])),
    in2=(h("ร้านได้ราคาเต็ม ทุกแพ็กเกจ", "GP บวกเพิ่มบนราคาร้าน ไม่หักจากเงินของร้าน")
         + f'<div class="nums gp"><div style="background:var(--ac)"><b style="color:#fff">0%</b>เดือนแรก<br>ทุกร้านเปิดใหม่</div><div><b>{GP_FRESH}%</b>จากนั้น<br>ตลาดไทยพร้อม</div><div><b>{NW(GP_RANGE)}</b>จากนั้น<br>ร้าน e-commerce</div></div>'
         f'<div class="card"><h3>ข้าวจานละ 120 บาท หลังพ้นเดือนแรก</h3>{tb([(f"<strong>{n}</strong>", c, f"{g}%", nb(120 * (100 + g) / 100), "<b>120</b>") for n, c, g in [("ตลาดไทยพร้อม", "–", GP_FRESH)] + PACKAGES], [NW(t) for t in ("แพ็กเกจ", "บาท/เดือน", "GP", "ลูกค้าเห็น", "ร้านได้")]).replace(ONLINE_AT, ONLINE_ROW + ONLINE_AT)}<div class="m">ลูกค้ามารับเองที่ร้าน ไม่มี GP · ร้านจด VAT บวกเพิ่มอีก 7%<br>ร้านที่เปิดอยู่แล้ว ได้เดือนฟรีนับจากวันเริ่มใช้กติกานี้</div></div>'
         f'<div class="card"><h3>ถอนเงินเข้าธนาคาร ได้เท่าไร</h3>{tb([(withdraw(x)[0], f"<b>{withdraw(x, 'shop')[3]}</b>", f"<b>{withdraw(x, 'shop_novat')[3]}</b>") for x in (500, 1000, 5000)], ["ถอน", f"e-commerce<br>จด VAT<br>ภาษี {TAX['shop']}%", f"ไม่จด VAT และ<br>ตลาดไทยพร้อม<br>ภาษี {TAX['fresh']}%"])}<div class="m">ไม่มีค่าธรรมเนียม โอนทุกวันอาทิตย์ อังคาร พฤหัสบดี เสาร์<br>ร้าน e-commerce ที่จด VAT ไม่หักภาษีตอนถอน เพราะ VAT 7% รวมอยู่ในราคาที่ลูกค้าเห็นแล้ว ร้านยื่นภาษีเงินได้เอง</div></div>'),
    in3=join("เปิดร้านใน 4 ขั้น", [("ทักไลน์หรือโทรหาทีมงาน", "บอกชื่อร้าน ตำบล และเบอร์ติดต่อ"), ("สมัครร้านในแอป", "ตลาดไทยพร้อมขายได้เลย<br>ร้าน e-commerce ยืนยันตัวตนก่อน"), ("ลงสินค้าและปักหมุด", "ทีมงานช่วยถ่ายรูปและตั้งเวลาเปิดปิด"), ("เริ่มรับออเดอร์", "แจ้งเตือนในแอป ไรเดอร์มารับหน้าร้าน")],
             ul("เตรียมไว้ก่อนวันลงร้าน", ["รูปสินค้า หรือของจริงให้ทีมงานถ่าย", "ราคา ตัวเลือก และเวลาเปิดปิด", "บัญชีธนาคารชื่อเจ้าของร้าน"]),
             faq([("ต้องผูกขาดกับไทยพร้อมไหม", "ไม่ต้อง ขายหน้าร้านและแอปอื่นได้ตามเดิม"), ("ของหมดทำอย่างไร", "ยกเลิกได้โดยใส่เหตุผล ระบบคืนเงินให้ลูกค้า ถ้าเหตุผลไม่สมควร ดาวร้านอาจลดลง"), ("ต้องซื้อแพ็กเกจไหม", "ไม่ต้อง ร้าน e-commerce ใช้แบบ Free ได้ ตลาดไทยพร้อมไม่มีแพ็กเกจ"), ("ใครออกค่าส่ง", "ลูกค้าจ่าย ร้านเลือกเพิ่มโบนัสไรเดอร์ได้ แต่ไม่บังคับ")])))

# ---------- ผู้ซื้อ ----------
B["buyer"] = dict(
    cover=cover("buyer.jpg", "42% 50%", "สำหรับผู้ซื้อ", "ของดีใกล้บ้าน<br>ส่งถึงมือคุณ", "เห็นราคาครบก่อนจ่าย ส่งโดยคนในพื้นที่", ["ค่าส่งเริ่ม 10 บาท", "สมัครฟรี", "ติดตามสด"]),
    back=back("สั่งของ + ตำบลของคุณ", "ถามพื้นที่บริการ หรือให้ทีมงานช่วยสั่งครั้งแรก"),
    flap=(h("สั่งของออนไลน์<br>เคยเจอแบบนี้ไหม")
          + pain([("ราคาในแอปแพงกว่าหน้าร้าน", "จ่ายแพงขึ้น แต่ร้านไม่ได้เงินเพิ่ม", f"ร้านใหม่เดือนแรกไม่บวก GP จากนั้นบวก {GP_RANGE} และร้านได้ราคาเต็ม"),
                  ("โอนแล้วกลัวของไม่มา", "ไม่รู้จักร้าน ไม่รู้จะตามใคร", "ระบบพักเงินไว้ก่อน ร้านได้เงินเมื่อส่งสำเร็จ"),
                  ("อยู่นอกเมือง ไม่มีใครส่ง", "ร้านอร่อยใกล้บ้าน แต่ไม่อยู่ในแอป", "เริ่มจากร้านและไรเดอร์ในชุมชนของคุณ"),
                  ("ร้านเงียบ ไรเดอร์ไม่มี เงินค้าง", "ต้องตามเรื่องเองหลายวัน", "เกินเวลาที่กำหนด ระบบคืนเงินให้เอง")])
          + strip("aud-b2.webp", "50% 50%", 33)
          + f'<div class="card soon">{SOON}<h3 style="margin-top:1mm">ร้านนอกแอปก็สั่งได้</h3><div>ไรเดอร์ไปซื้อให้ถึงร้าน แล้วส่งถึงบ้าน เช่น {STORES} หรือร้านดังใกล้บ้าน</div><ul><li>ตั้งงบและจ่ายครบก่อน เงินที่เหลือคืนให้คุณ</li><li>ไรเดอร์แจ้งราคา คุณกดยืนยันก่อนเขาซื้อ</li><li>ราคาอาจต่างจากหน้าร้าน เพราะไรเดอร์ออกเงินและไปซื้อให้</li></ul><div class="m">{BRANDS}</div></div>'),
    in1=(h("สั่งกับไทยพร้อม ดีอย่างไร") + '<div class="nums"><div><b>10 ฿</b>ค่าส่งเริ่มต้น</div><div><b>0 ฿</b>ค่าสมัคร</div><div><b>15 กม.</b>ส่งไกลสุด</div></div>'
         + pts([("ร้านในชุมชน", "ตลาดไทยพร้อม ร้านข้าว ของใช้ และช่างใกล้บ้าน"), ("เห็นยอดครบก่อนจ่าย", "ราคาที่เห็นคือราคาที่จ่าย ไม่มีอะไรบวกเพิ่มตอนท้าย"), ("ติดตามไรเดอร์สด", "เห็นตำแหน่งและแชตกันได้"), ("รู้ว่าใครมาส่ง", "ไรเดอร์ทุกคนผ่านการตรวจเอกสารและยืนยันตัวตน")])
         + ul("เงินของคุณ ได้รับการดูแล", ["ร้านไม่รับใน 30 นาที ระบบยกเลิกและคืนเงิน", "หาไรเดอร์ไม่ได้ 30 นาที คุณยกเลิกได้ ครบ 60 นาที ระบบคืนเงินให้เอง", "ร้านเตรียมช้าเกิน 45 นาที คุณยกเลิกได้", "กรณีเหล่านี้ ได้เงินคืนเต็มจำนวนรวมค่าส่ง"])
         + ul("ตอนรับของ", ["ตรวจของก่อน แล้วค่อยให้ไรเดอร์สแกน QR", "ของไม่ตรงหรือไม่ครบ กดร้องเรียน เงินจะพักไว้จน<nobr>ทีมงาน</nobr>ตัดสิน"]) + strip("aud-r4.webp", "60% 40%", 28)),
    in2=(h("จ่ายเท่าไร เงินไปที่ใคร", "ตัวอย่าง: ของ 200 บาท ส่งไกล 4 กม. จากร้านเปิดใหม่เดือนแรก") + f'<div class="card"><h3>คุณจ่าย</h3>{tb([("ราคาสินค้า", "200.00"), ("ค่าส่ง 4 กม.", f"{fee(4)}.00"), ("รวม", f"<b>{200 + fee(4)}.00 บาท</b>")], last=True)}<div class="m">ร้าน e-commerce ที่จด VAT ราคาที่เห็นรวม VAT 7% แล้ว บิลนี้จะเป็น {VAT_TOTAL:.2f} บาท<br>ร้านที่พ้นเดือนแรก ราคาที่คุณเห็นรวม GP {GP_RANGE} แล้ว</div></div>'
         f'<div class="card"><h3>เงินไปถึงใคร</h3>{tb([("ร้านค้า (เต็มราคาที่ตั้ง)", "200.00"), ("ไรเดอร์ (80% ของค่าส่ง)", f"{ride(4)}.00"), ("นักธุรกิจและคีย์แมนในพื้นที่", f"{fee(4) * (FEE_KEYMEN + FEE_TREE) / 100:.2f}"), ("ดูแลระบบและบริการ", f"{fee(4) - ride(4) - fee(4) * (FEE_KEYMEN + FEE_TREE) / 100:.2f}")])}</div>'
         f'<div class="card"><h3>ค่าส่งตามระยะทาง</h3>{tb([(f"{a} กม.", f"<b>{fee(a)}</b> บาท", f"{c} กม.", f"<b>{fee(c)}</b> บาท") for a, c in ((1, 6), (2, 10), (4, 15))])}<div class="m">10 บาทใน กม.แรก และ 10 บาทต่อ กม.ถัดไป</div></div>'
         f'<div class="card"><h3>เงินหมุนอยู่ในบ้านเรา</h3>จากออเดอร์นี้ {200 + ride(4)} บาท ไปถึงร้านและไรเดอร์ในพื้นที่โดยตรง</div>'),
    in3=join("สั่งง่ายใน 4 ขั้น", [("สมัครสมาชิกฟรี", "สั่งได้เลย ไม่ต้องยืนยันตัวตนก่อน"), ("เลือกร้านและสินค้า", "ใส่ที่อยู่ ดูค่าส่งก่อนสั่ง"), ("จ่ายเงิน", "กระเป๋าเงินในระบบ เติมด้วยการโอนธนาคาร"), ("รอรับของ", "ติดตามไรเดอร์จนถึงหน้าบ้าน")],
             faq([("ต้องยืนยันตัวตนไหม", "สั่งของไม่ต้อง ยืนยันเฉพาะตอนถอนเงินออกจากกระเป๋า"), ("จ่ายปลายทางได้ไหม", "ไม่ได้ ทุกออเดอร์จ่ายก่อน ระบบพักเงินไว้ให้จนส่งมอบ"), ("เงินคืนเข้าที่ไหน", "เข้ากระเป๋าเงินในระบบ ใช้สั่งต่อได้เต็มจำนวน หรือถอนออกโดยไม่หักภาษี (ถอนตั้งแต่ 1,000 บาท มีค่าธรรมเนียม 10 บาท)"), ("ไม่อยู่รับของ เป็นอะไรไหม", "ถ้าติดต่อไม่ได้หรือไม่รับของ จะหักค่าวิ่งครึ่งหนึ่งของไรเดอร์จากเงินคืน")]),
             ul("ชวนเพื่อนก็ได้ ไม่ชวนก็ได้", ["บางสินค้ามีค่าแนะนำที่ร้านตั้งไว้", "ไม่บังคับซื้อเพิ่ม ไม่มีค่าสมาชิก"])))

# ---------- นักธุรกิจ ----------
lv = "".join(f'<div style="flex:1;text-align:center;font-size:6.6pt;line-height:1.25;color:var(--mut)"><div style="height:{(16 - v) * .8}mm"></div><div style="color:var(--n);font-weight:600">{v}</div><div style="height:{v * .8}mm;background:{"#cfa349" if i < 10 else "#e0c684"};border-radius:.6mm .6mm 0 0;margin:0 .35mm"></div>{i + 1}</div>' for i, v in enumerate(MGMT))
road = "".join(f'<div style="display:flex;align-items:center;gap:3.4mm;line-height:1.3"><div style="flex:none;width:13mm;text-align:right;font:700 {s}pt/1.1 A;color:var(--g2)">{n}</div><div><b>{t}</b> <span class="m">{d}</span></div></div>' for n, s, t, d in
               [("1", 13, "อำเภอต้นแบบ", "เดือน 1–3"), ("5", 14, "กลุ่มแรก", "เดือน 4–6"), ("25", 15, "8–10 จังหวัด", "เดือน 7–12"), ("100", 16, "ทุกภาค", "ปีที่ 2"), ("300", 17, "ราว 1 ใน 3 ของไทย", "ปีที่ 3")])
B["business"] = dict(
    cover=cover("gen-team.webp", "70% 50%", "สำหรับนักธุรกิจ", "สร้างเครือข่าย<br>ให้บ้านเราโต", "ชวนร้าน ชวนไรเดอร์ ดูแลคนในพื้นที่", ["อัปเกรดฟรี", "มาจากการซื้อขายจริง", "ไม่มีค่าหัวคน"]),
    back=back("นักธุรกิจ + อำเภอของคุณ", "นัดฟังรายละเอียด หรือถามเรื่องพื้นที่"),
    flap_navy=True,
    flap=(h("เคยเจ็บกับ<br>ธุรกิจเครือข่ายไหม")
          + pain([("ต้องซื้อแพ็กเกจ ต้องตุนของ", "ของกองเต็มบ้าน เงินจมตั้งแต่วันแรก", "อัปเกรดฟรี ไม่ต้องซื้อหรือตุนสินค้า"),
                  ("ได้เงินจากหัวคน ไม่ใช่จากของ", "พอไม่มีคนใหม่ รายได้ก็หาย", "ชวนคนอย่างเดียวไม่ได้เงิน ต้องมีการซื้อขายจริง"),
                  ("ถูกขายฝันด้วยตัวเลขสวย ๆ", "พอเริ่มทำ ไม่เหมือนที่คุยไว้", "เราบอกชัดว่าอะไรจ่ายแล้ว อะไรยังไม่เริ่ม")])
          + f'<div class="card"><h3>แผนขยาย: จำนวนอำเภอใน 3 ปี</h3>{road}<div style="font-size:9.2pt;margin-top:1.4mm">อำเภอใหม่จะเปิดเมื่ออำเภอเดิมหาไรเดอร์ได้เร็ว และลูกค้ากลับมาสั่งซ้ำ</div><div class="m">นับจากวันเปิดอำเภอต้นแบบ เป็นเป้าหมาย ไม่ใช่การ<nobr>รับประกันผล</nobr></div></div>'
          + f'<img src="{photo("promo-4.webp")}" style="width:100%;height:31mm;object-fit:cover;object-position:50% 45%;border-radius:3mm">'),
    in1=(h("นักธุรกิจไทยพร้อม ทำอะไร") + pts([("ชวนไรเดอร์", "เริ่มที่คนวิ่งส่งของ ให้พื้นที่มีคนพร้อมรับงาน"), ("ชวนร้านค้า", "ช่วยลงเมนู ถ่ายรูป และเปิดร้านให้ขายได้จริง"), ("ดูแลลูกค้า", "ช่วยให้สั่งครั้งแรกสำเร็จ และอยากกลับมาสั่งอีก"), ("สร้างผู้นำ", "สอนคนในทีมให้ทำต่อเองได้")])
         + ul("ทำไมเริ่มที่ไรเดอร์", ["มีไรเดอร์ก่อน ร้านจึงกล้าเปิดรับออเดอร์", "ส่งได้เร็ว ลูกค้าจึงกลับมาสั่งซ้ำ", "รายได้ของทีมมาจากยอดซื้อขาย ไม่ใช่จำนวนคน"])
         + ul("เครื่องมือที่มีให้แล้ว", ["แอปเดียว ทั้งซื้อ ขาย และวิ่งส่ง", "ผังทีมและยอดของทีม ดูได้ในระบบ", "ห้องเรียนออนไลน์สอนร้าน ไรเดอร์ และผู้ซื้อ"])
         + ul("เหมาะกับคุณ ถ้า", ["รู้จักตลาด ร้าน หรือวินในพื้นที่", "ชอบช่วยคนให้เริ่มต้นได้", "มองหางานที่ค่อย ๆ โตไปกับชุมชน"]) + strip("film-c14.webp", "50% 40%", 32)),
    in2=(h("รายได้มาจากไหน", "มาจากสินค้าและบริการที่ขายได้จริงเท่านั้น")
         + '<div class="card"><h3>1. ค่าแนะนำสินค้า 5 ชั้น <span class="tag ok">ใช้งานแล้ว</span></h3><div>คิดจาก PV คือค่าแนะนำที่ร้านตั้งไว้ต่อสินค้า <br>ตัวอย่าง: คนในทีมซื้อ 100 PV</div>' + tb([("คุณได้ (บาท)", *[100 * p // 100 for p in PV])], ["ชั้น", "1", "2", "3", "4", "5"])
         + '<div class="m">ตัวอย่างการคำนวณ ไม่ใช่การรับประกันรายได้<br>เดือนนั้นคุณต้องมียอด 100 PV หรือบิลดูดวงที่จ่ายแล้ว สินค้าที่ไม่มี PV ไม่มีค่าแนะนำ</div></div>'
         '<div class="card"><h3>2. แนะนำบริการดูดวง <span class="tag ok">ใช้งานแล้ว</span></h3><div>บิล 99 บาทขึ้นไป ได้บิลละ 20 บาท<br>ชั้นที่ 2 ได้บิลละ 2 บาท · บิลต่ำกว่า 99 บาท ไม่ได้</div><div class="m">คุณต้องเคยมีบิลดูดวงที่จ่ายแล้ว 1 ครั้ง</div></div>'
         '<div class="card soon"><h3>3. ส่วนแบ่ง GP 20 ชั้น <span class="tag">เริ่มเมื่อร้านพ้นเดือนแรก</span></h3><div>เดือนแรก GP 0% ร้านนั้นมีเฉพาะส่วนจากค่าส่ง (ข้อ 4)</div><div class="m">จากนั้นตลาดไทยพร้อม 10% · ร้าน e-commerce 5–15%</div><div style="display:flex;border-radius:2mm;overflow:hidden;font:700 9pt/6.4mm A;color:#fff;text-align:center;margin:1.2mm 0"><div style="width:30%;background:#5b6b8c">ค่าบริหาร 30%</div><div style="width:20%;background:#a97b1e">20%</div><div style="width:50%;background:#0c1a33">สายงาน 20 ชั้น 50%</div></div>'
         f'<div class="m">ช่องกลาง 20% ให้คีย์แมน / ผู้จัดการเขต ที่ดูแลอำเภอของร้านนั้นเพียงคนเดียว อำเภอที่ไม่มีผู้ดูแล เงินเข้ากองกลาง<br>กราฟ: ส่วนของแต่ละชั้น (%) นับเฉพาะนักธุรกิจ</div><div style="display:flex;align-items:flex-end">{lv}</div></div>'
         f'<div class="card"><h3>4. ส่วนแบ่งค่าส่ง 20 ชั้น <span class="tag ok">ใช้งานแล้ว</span></h3><div>ไรเดอร์ 80% · สายงานรวม {FEE_TREE}% · คีย์แมน {FEE_KEYMEN}% ของค่าส่ง</div><div class="m">ค่าส่ง {fee(4)} บาท สายงานรวมได้ {fee(4) * FEE_TREE / 100:.0f} บาท ชั้น 1 ได้ {fee(4) * FEE_TREE / 100 * MGMT[0] / 100:.2f} บาท · ค่าหิ้วใช้สูตรเดียวกัน</div></div>'
         + '<div class="m"><b>ยังไม่เปิดจ่าย:</b> ค่าแนะนำพิเศษจากออเดอร์แรกของเพื่อน โบนัสเลื่อนยศ กองกลาง แผนสองขา และเงินคืนลูกค้า</div>'),
    in3=join("เริ่มต้นใน 4 ขั้น", [("สมัครสมาชิกฟรี", "ใส่รหัสแนะนำจากหลังแผ่นพับ"), ("อัปเกรดเป็นนักธุรกิจ", "ไม่มีค่าอัปเกรด ไม่บังคับซื้อสินค้า"), ("เลือกพื้นที่กับทีมงาน", "วางแผนไรเดอร์และร้านชุดแรก"), ("ลงมือและดูผล", "ติดตามทีมและยอดได้ในระบบ")],
             ul("หลักที่เรายึด", ["ไม่รับประกันหรือสัญญารายได้", "ชวนคนอย่างเดียว ไม่เกิดรายได้", "ทีมงานไม่รับเงินเข้าบัญชีส่วนตัว"]),
             faq([("ต้องลงทุนเท่าไร", "สมัครและอัปเกรดฟรี มีแต่ค่าเดินทางและเวลาของคุณเอง"), ("จะได้เงินเดือนละเท่าไร", "ตอบเป็นตัวเลขไม่ได้ เพราะขึ้นกับยอดซื้อขายจริงของทีม"), ("ถอนเงินอย่างไร", "ยืนยันบัญชีของตัวเอง ถอนขั้นต่ำ 100 บาท โอนวันที่ 15 และ 30 ต่ำกว่า 1,000 บาทไม่มีค่าธรรมเนียม ตั้งแต่ 1,000 เสีย 10 บาท และภาษี 3%"), ("เป็นคีย์แมน / ผู้จัดการเขตได้อย่างไร", "บริษัทต้องอนุมัติก่อน อำเภอละ 1 คน จองพื้นที่บนแผนที่อย่างเดียวยังไม่ถือว่าอนุมัติ")])))


def html(k, bleed):
    d, e = B[k], BL if bleed else 0
    ex, cv = d["cover"]
    k0 = f'<img src="{IMG}/brand-kanok-gold.webp" style="position:absolute;left:-26mm;bottom:-14mm;width:58mm;opacity:.07">'
    pages = [panel(0, 97, "navy" if d.get("flap_navy") else "soft", d["flap"]) + panel(97, 100, "navy", d["back"], k0) + panel(197, 100, "navy", cv, ex),
             panel(0, 100, "iv", d["in1"]) + panel(100, 100, "soft", d["in2"]) + panel(200, 97, "iv", d["in3"])]
    W, H = 297 + 2 * e, 210 + 2 * e
    return (f'<!doctype html><html lang="th"><meta charset="utf-8"><style>@page{{size:{W}mm {H}mm;margin:0}}:root{{--ac:{AC[k]}}}{CSS}</style>'
            + "".join(f'<div class="pg" style="width:{W}mm;height:{H}mm"><div style="position:absolute;left:{e}mm;top:{e}mm;width:297mm;height:210mm">{p}</div></div>' for p in pages))


def main(only):
    OUT.mkdir(exist_ok=True)
    bad = []
    with sync_playwright() as p:
        br = p.chromium.launch(channel="chrome")
        pg = br.new_page(viewport={"width": 1123, "height": 794}, device_scale_factor=2)
        for k in only or B:
            for bleed in (False, True):
                t = OUT / f"_{k}.html"
                t.write_text(html(k, bleed), encoding="utf-8")
                pg.goto(t.as_uri())
                pg.evaluate("document.fonts.ready")
                if not bleed:
                    r = pg.evaluate("""()=>[...document.querySelectorAll('.in')].map(e=>{const s=[...e.children].reduce((a,c)=>a+c.offsetHeight,0);
                      const w=[...e.querySelectorAll('*')].filter(c=>c.getBoundingClientRect().right>e.getBoundingClientRect().right+1).length;
                      return [Math.round((e.clientHeight-s)/3.78),w]})""")
                    im = pg.evaluate("[...document.images].filter(x=>!x.naturalWidth).length")
                    print(k, "ที่ว่าง มม./ล้นข้าง [พับเก็บ,หลัง,หน้า,ใน1,ใน2,ใน3]:", r, "รูปหาย:", im)
                    if im or any(a < 8 or b for a, b in r):
                        bad.append(k)
                    for i, side in enumerate(("outside", "inside")):
                        f = OUT / f"{k}-{side}.png"
                        pg.locator(".pg").nth(i).screenshot(path=str(f))
                        if i:                          # แถวบนสุดติดขอบหน้าก่อน (ปัดเศษพิกเซล) ตัดทิ้ง
                            im = Image.open(f)
                            im.crop((0, 2, *im.size)).save(f)
                pg.pdf(path=str(OUT / f'{k}-{"press" if bleed else "a4"}.pdf'), prefer_css_page_size=True, print_background=True)
                t.unlink()
        br.close()
    print("PROBLEMS:", bad or "none")


if __name__ == "__main__":
    main(sys.argv[1:])
