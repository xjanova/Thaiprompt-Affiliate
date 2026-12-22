"""แผ่นพับ 3 ทบ Thai Prompt 4 แบบ (ไรเดอร์ · ร้านค้า · ผู้ซื้อ · นักธุรกิจ) A4 แนวนอน หน้า–หลัง

ใช้: python docs/promo/brochures/build.py  → out/<แบบ>-a4.pdf (พิมพ์เอง) · <แบบ>-press.pdf (โรงพิมพ์ ตัดตก 3 มม.) · ภาพตัวอย่าง
ด้านนอก [แผ่นพับเก็บ 97][ปกหลัง 100][ปกหน้า 100] · ด้านใน [100][100][97] · พิมพ์สองหน้าแบบพลิกด้านสั้น
อัตราอ่านจาก production 22 ธ.ค. 2569 (v4.0.771) — แอดมินเปลี่ยนค่าเมื่อไร ให้แก้ที่นี่แล้วรันใหม่
"""
import base64
import io
import sys
from pathlib import Path

import qrcode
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

# ===== อัตรา =====
fee = lambda km: 10 + max(0, km - 1) * 10          # rider.base_fee / per_km_fee / free_km
ride = lambda km: fee(km) * 80 // 100              # rider.rider_share_percent
MGMT = [16, 11, 8, 7, 6, 5, 5, 4, 4, 4] + [3] * 10  # gp_split.management_levels
assert sum(MGMT) == 100 and (fee(4), ride(4)) == (40, 32)
VAT = round((200 + fee(4)) * .07, 2)
assert VAT == 16.8


def qr(url):
    q = qrcode.QRCode(border=0, box_size=16, error_correction=qrcode.constants.ERROR_CORRECT_M)
    q.add_data(url)
    b = io.BytesIO()
    q.make_image(fill_color="#0c1a33", back_color="white").save(b, "PNG")
    return "data:image/png;base64," + base64.b64encode(b.getvalue()).decode()


CSS = f"""
@font-face{{font-family:A;font-weight:400;src:url({FONT}/Anuphan_400Regular.ttf)}}
@font-face{{font-family:A;font-weight:600;src:url({FONT}/Anuphan_600SemiBold.ttf)}}
@font-face{{font-family:A;font-weight:700;src:url({FONT}/Anuphan_700Bold.ttf)}}
*{{box-sizing:border-box;margin:0;padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}}
:root{{--n:#0c1a33;--n2:#16294d;--g:#cfa349;--g2:#e9c873;--iv:#fdf9ee;--ink:#1b2438;--mut:#5a6377;--line:#e6dabf}}
body{{text-wrap:pretty;font:400 11.2pt/1.42 A;color:var(--ink)}}
.pg{{position:relative;overflow:hidden;break-after:page;background:var(--iv)}}.pg:last-child{{break-after:auto}}
.p{{position:absolute;overflow:hidden}}.in{{position:absolute;display:flex;flex-direction:column;justify-content:space-between}}
.navy{{background:var(--n);color:#fff}}.iv{{background:var(--iv)}}.soft{{background:#f7efdc}}
h1{{font:700 26pt/1.2 A}}h2{{font:700 20pt/1.25 A;color:var(--n)}}.navy h2{{color:var(--g2)}}h3{{font:700 13pt/1.35 A;color:var(--n)}}.navy h3{{color:var(--g2)}}
.m{{color:var(--mut);font-size:9.7pt}}.navy .m{{color:#c4cde0}}
.rule{{width:16mm;height:1.1mm;background:var(--ac);border-radius:1mm;margin-top:2mm}}
.card{{background:#fff;border:.3mm solid var(--line);border-radius:3mm;padding:3.4mm 4mm}}.navy .card{{background:var(--n2);border-color:#30477a}}
.soon{{border:.5mm dashed var(--g);background:#fffaf0}}
.tag{{display:inline-block;background:var(--g);color:var(--n);font:700 8.4pt/1.3 A;border-radius:5mm;padding:.5mm 3mm;white-space:nowrap}}
.chip{{display:inline-block;border:.35mm solid var(--g2);color:#fff;font-weight:600;font-size:9.4pt;border-radius:6mm;padding:1mm 3.4mm;margin:0 1.2mm 1.8mm 0;white-space:nowrap}}
.nums{{display:flex;gap:2.4mm}}.nums>div{{flex:1;background:var(--n);color:#fff;border-radius:3mm;text-align:center;padding:2.8mm 1mm 2.4mm;font-size:9.8pt;line-height:1.3}}.nums b{{display:block;font:700 21pt/1.15 A;color:var(--g2)}}
.pt{{display:flex;gap:3mm;align-items:flex-start}}.pt i{{flex:none;width:6mm;height:6mm;border-radius:50%;background:var(--ac);color:#fff;font:700 9pt/6mm A;text-align:center;margin-top:.4mm}}
.pt b{{font-weight:700;color:var(--n);display:block;line-height:1.3}}.navy .pt b{{color:#fff}}.pt span{{font-size:10.5pt;color:var(--mut);line-height:1.36;display:block}}.navy .pt span{{color:#c4cde0}}
ul{{list-style:none}}li{{position:relative;padding:.55mm 0 .55mm 4.4mm;font-size:10.7pt}}li:before{{content:"";position:absolute;left:.4mm;top:2.8mm;width:1.8mm;height:1.8mm;border-radius:50%;background:var(--ac)}}
table{{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}}th{{font-weight:600;font-size:9.8pt;color:var(--mut);text-align:right;padding:.8mm 1mm;border-bottom:.4mm solid var(--line)}}
td{{text-align:right;padding:.95mm 1mm;border-bottom:.2mm solid #efe5cd}}tr:last-child td{{border:0}}th:first-child,td:first-child{{text-align:left}}td b{{color:var(--ac);font-size:12.6pt}}.sum td{{font-weight:700;color:var(--n);border-top:.4mm solid var(--n)}}
.photo{{position:absolute;object-fit:cover}}
.w{{display:flex;align-items:flex-end;gap:2mm;height:9.6mm;font-weight:600;font-size:9.4pt;color:var(--n)}}.w u{{flex:1;border-bottom:.35mm solid #8b94a8;text-decoration:none;height:100%}}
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


def cover(photo, pos, who, title, sub, chips):
    ex = (f'<img class="photo" src="{IMG}/{photo}" style="left:0;top:0;width:100%;height:128mm;object-position:{pos}">'
          '<div style="position:absolute;left:0;top:0;width:100%;height:46mm;background:linear-gradient(rgba(12,26,51,.95),rgba(12,26,51,.78) 55%,rgba(12,26,51,0))"></div>'
          '<div style="position:absolute;left:0;top:82mm;width:100%;height:46.5mm;background:linear-gradient(rgba(12,26,51,0),#0c1a33)"></div>'
          f'<img src="{IMG}/brand-kanok-gold.webp" style="position:absolute;right:-14mm;bottom:-10mm;width:62mm;opacity:.16">')
    return ex, (f'<img src="{BRAND}/thaiprompt-logo-dark.png" style="width:50mm"><div><span class="tag" style="font-size:11pt;padding:.8mm 4.4mm">{who}</span>'
                f'<h1 style="margin:3mm 0 2.4mm;color:#fff">{title}</h1><div style="font-size:11.4pt;color:#dfe5f1;margin-bottom:4mm">{sub}</div>{"".join(f"<span class=chip>{c}</span>" for c in chips)}</div>')


def back(say, sub):
    return (f'<div style="text-align:center"><img src="{BRAND}/thaiprompt-logo-dark.png" style="width:44mm"><h2 style="margin-top:4mm">คุยกับทีมงานได้เลย</h2><div style="color:#dfe5f1">{sub}</div></div>'
            f'<div style="background:#fff;border-radius:4mm;padding:4.6mm;display:flex;gap:4.4mm;align-items:center;color:var(--ink)"><img src="{qr(LINE_URL)}" class="qr" style="width:33mm;height:33mm;flex:none">'
            f'<div><div style="background:#06c755;color:#fff;font:700 9.6pt/1.3 A;border-radius:5mm;padding:.9mm 0;text-align:center;width:32mm">เพิ่มเพื่อน LINE</div><div style="font:700 15pt/1.3 A;color:var(--n);margin-top:1.6mm">{LINE_ID}</div><div style="font-size:9pt;color:var(--mut);line-height:1.38;margin-top:1mm">สแกนแล้วทักว่า<br><b style="color:var(--n)">“{say}”</b></div></div></div>'
            '<div style="background:#fffdf7;border:.6mm solid var(--g);border-radius:4mm;padding:3.4mm 5mm 5mm"><div style="font:700 11.6pt/1.3 A;color:var(--n)">ทีมงานผู้ดูแลคุณ</div>'
            + "".join(f'<div class="w">{t}<u></u></div>' for t in ("ชื่อ", "เบอร์โทร", "LINE", "รหัสแนะนำ", "พื้นที่ดูแล")) + '</div>'
            '<div style="text-align:center;font-size:9pt;color:#c4cde0;line-height:1.45"><b style="color:var(--g2);font-size:10.6pt">main.thaiprompt.online</b><br>YouTube @thaiprompt<br>ข้อมูล ณ 22 ธ.ค. 2569 อัตราอาจเปลี่ยนตามประกาศ<br>เปิดบริการทีละพื้นที่ สอบถามพื้นที่ของคุณได้ทาง LINE</div>')


def strip(img, pos="50% 50%", ht=39):
    return f'<img src="{IMG}/{img}" style="width:100%;height:{ht}mm;object-fit:cover;object-position:{pos};border-radius:3mm;display:block">'


def join(steps, title, rules_t, rules, qr_t="สแกนเพื่อสมัครฟรี"):
    return (h(title) + pts(steps)
            + f'<div class="card" style="display:flex;gap:4mm;align-items:center"><img src="{qr(REG_URL)}" class="qr" style="width:21mm;height:21mm;flex:none"><div><h3>{qr_t}</h3><div class="m">หรือเข้า main.thaiprompt.online/register แล้วใส่รหัสแนะนำหลังแผ่นพับ</div></div></div>'
            + f'<div class="card"><h3>{rules_t}</h3><ul>{"".join(f"<li>{r}</li>" for r in rules)}</ul></div>')


SOON = '<span class="tag">เร็ว ๆ นี้</span>'
BRANDS = "ชื่อร้านเป็นตัวอย่างสถานที่ซื้อ ไม่ใช่พันธมิตรหรือผู้สนับสนุนของไทยพร้อม"
kms = [1, 2, 4, 6, 10, 15]
B = {}

# ---------- ไรเดอร์ ----------
BUY, SELL = 150, 170
B["rider"] = dict(
    cover=cover("rider.jpg", "57% 50%", "สำหรับไรเดอร์", "วิ่งใกล้บ้าน<br>ได้ 80% ทุกงาน", "รับงานเมื่อว่าง เลือกงานเองได้", ["สมัครฟรี", "ไม่มีกะบังคับ", "โบนัสและทิปได้เต็ม"]),
    back=back("สมัครไรเดอร์ + อำเภอ", "สมัคร สอบถาม หรือให้ทีมงานช่วยลงทะเบียน"),
    flap=(f'<div>{SOON}<h2 style="margin-top:2mm">เปิดร้านของตัวเอง<br>ซื้อเอง ส่งเอง กำไรเอง</h2><div class="rule"></div></div>'
          '<div>ร้านที่ยังไม่อยู่ในระบบ คุณก็ไปซื้อมาส่งได้ เช่น <span style="white-space:nowrap">7-Eleven</span> <span style="white-space:nowrap">ไทยฟู้ดส์</span> แม็คโคร KFC หรือร้านดังแถวบ้าน</div>'
          + pts([("ลูกค้าจ่ายครบก่อน", "ทุกออเดอร์จ่ายก่อน ไม่มีเก็บเงินปลายทาง"), ("ตั้งราคาขายเอง", "ส่วนต่างจากราคาซื้อคือกำไรของคุณ"), ("เลือกรับงานเอง", "งานมูลค่าสูง รับหรือไม่รับ คุณตัดสินใจ")])
          + f'<div class="card soon"><h3>ตัวอย่าง 1 เที่ยว 4 กม.</h3>{tb([("ออกเงินซื้อของ", f"−{BUY}"), ("ราคาที่คุณตั้งขาย", f"+{SELL}"), ("ค่าส่งส่วนของคุณ", f"+{ride(4)}"), ("เหลือก่อนหักค่าน้ำมัน", f"<b>{SELL - BUY + ride(4)} บาท</b>")], last=True)}</div>'
          f'<div class="m">คุณออกเงินซื้อของไปก่อน ระยะทางคิดจากคุณถึงลูกค้า ไม่รวมทางไปร้าน จึงควรกะค่าน้ำมันเอง · {BRANDS}</div>'),
    in1=(h("ไรเดอร์ไทยพร้อม ได้อะไร") + '<div class="nums"><div><b>80%</b>ของค่าส่ง</div><div><b>100%</b>โบนัสและทิป</div><div><b>0 ฿</b>ค่าสมัคร</div></div>'
         + pts([("เห็นรายได้ก่อนรับงาน", "รู้ระยะทางและเงินที่จะได้ ก่อนกดรับ"), ("งานใกล้บ้าน", "ระบบหาไรเดอร์ใกล้ร้านก่อน ส่งไกลสุด 15 กม."), ("ไม่ต้องเก็บเงินลูกค้า", "ลูกค้าจ่ายผ่านระบบแล้ว ส่งของและสแกน QR จบงาน"), ("วิ่งแอปอื่นด้วยได้", "ไม่มีกะบังคับ เปิดรับงานเฉพาะตอนว่าง"), ("ส่งไม่สำเร็จก็ไม่เสียเปล่า", "รับของแล้วส่งไม่สำเร็จ ได้ค่าวิ่งครึ่งหนึ่ง")]) + strip("aud-r2.webp", "50% 40%", 42)),
    in2=(h("ได้เท่าไรต่องาน", "ค่าส่ง 10 บาทใน กม.แรก และ 10 บาทต่อ กม.ถัดไป") + f'<div class="card">{tb([(f"{k} กม.", f"{fee(k)} บาท", f"<b>{ride(k)} บาท</b>") for k in kms], ["ระยะส่ง", "ค่าส่ง", "คุณได้"])}</div>'
         f'<div class="card"><h3>ตัวอย่างงาน 4 กม. ที่มีโบนัสและทิป</h3>{tb([("80% ของค่าส่ง", ride(4)), ("โบนัสจากร้าน", 20), ("ทิปจากลูกค้า", 10), ("รวมที่ได้", f"<b>{ride(4) + 30} บาท</b>")], last=True)}<div class="m">โบนัสและทิปไม่ได้มีทุกงาน ยังไม่หักค่าน้ำมัน</div></div>'
         '<div class="card"><h3>เงินประกัน 500 บาท ผ่อนได้</h3><ul><li>ไม่ต้องจ่ายก้อนก่อนเริ่มวิ่ง</li><li>หักจากค่าวิ่ง เลือกยอดต่อบิลเองได้</li><li>สะสมครบแล้ว ขอคืนได้เมื่อเลิกเป็นไรเดอร์</li></ul></div>'),
    in3=join([("สมัครสมาชิกฟรี", "เลือกบทบาทไรเดอร์"), ("ยืนยันตัวตน", "ใช้บัตรประชาชนและถ่ายใบหน้า"), ("ส่งข้อมูลรถ", "ทะเบียนรถและใบขับขี่ แล้วรอทีมงานอนุมัติ"), ("เปิดรับงานในแอป", "รับงาน ส่งของ เงินเข้ากระเป๋า")], "เริ่มวิ่งใน 4 ขั้น", "กติกาง่าย ๆ",
             ["ยืนยันตัวตนก่อนรับงานทุกคน", "ห้ามใช้บัญชีแทนกัน", "ส่งจริง สแกนจริง สุภาพกับทุกคน"]))

# ---------- ร้านค้า ----------
B["shop"] = dict(
    cover=cover("shop.jpg", "28% 50%", "สำหรับร้านค้า", "ตั้งราคาเท่าไร<br>ได้เต็มเท่านั้น", "เปิดร้านฟรี ให้คนในพื้นที่สั่งถึงบ้าน", ["GP 0% ช่วงเปิดตัว", "ไม่มีค่าแรกเข้า", "ทีมงานช่วยลงร้าน"]),
    back=back("เปิดร้าน + ชื่อร้าน + ตำบล", "ให้ทีมงานช่วยถ่ายรูป ลงเมนู และเปิดร้าน"),
    flap=(h("ขายได้ แต่เงินหายไปไหน") + pts([("ค่า GP กินกำไร", "ถ้าแอปหัก GP 30% ข้าว 120 บาท เหลือเข้าร้าน 84 บาท"), ("ต้องขึ้นราคาในแอป", "ลูกค้าบ่นแพงกว่าหน้าร้าน ไม่ขึ้นก็กำไรหาย"), ("ลงร้านเองไม่เป็น", "ถ่ายรูป ลงเมนู ตั้งค่า ไม่มีเวลาทำ"), ("หาไรเดอร์ยาก", "นอกเมืองไม่มีคนรับ ออเดอร์หลุด")])
          + strip("aud-m6.webp", "50% 30%", 46) + '<div class="card" style="text-align:center"><h3>ไทยพร้อมให้ร้านได้ราคาเต็ม</h3>เปิดด้านใน ดูตัวเลขเทียบกัน</div>'),
    in1=(h("ร้านของคุณ ได้อะไร") + '<div class="nums"><div><b>0%</b>GP ช่วงเปิดตัว</div><div><b>0 ฿</b>ค่าแรกเข้า</div><div><b>100%</b>ราคาที่ร้านตั้ง</div></div>'
         + pts([("ไรเดอร์คนในพื้นที่", "มารับถึงหน้าร้าน ส่งไกลสุด 15 กม."), ("ลูกค้าจ่ายก่อนทุกออเดอร์", "ไม่มีเก็บเงินปลายทาง ไม่ต้องลุ้นว่าจะได้เงิน"), ("ขายได้หลายทาง", "ตลาดสด ร้านออนไลน์ และไลฟ์ขายของ"), ("แชตกับลูกค้าในออเดอร์", "ถามรายละเอียดได้ก่อนทำของ"), ("ให้สมาชิกช่วยแนะนำ", "ตั้งค่าแนะนำเองได้ จ่ายเมื่อขายได้จริง")])
         + '<div class="card"><h3>เงินเข้ากระเป๋าเมื่อไร</h3><ul><li>ส่งด้วยไรเดอร์: เมื่อส่งมอบสำเร็จ</li><li>ส่งพัสดุ: หลังของถึง 7 วัน</li></ul></div>'),
    in2=(h("ข้าวจานละ 120 บาท", "เทียบเงินที่เข้าร้านจากราคาเดียวกัน") + '<div class="nums"><div><b>120 ฿</b>ไทยพร้อม<br>ร้านได้เต็ม</div><div style="background:#e9e2d2;color:var(--ink)"><b style="color:var(--mut)">84 ฿</b>ระบบที่หัก<br>GP 30%</div></div>'
         f'<div class="card"><h3>ถ้าขายวันละ 15 จาน 26 วัน</h3>{tb([("ไทยพร้อม", f"<b>{15 * 26 * 120:,} บาท</b>"), ("ระบบที่หัก GP 30%", f"{15 * 26 * 84:,} บาท"), ("ต่างกัน", f"{15 * 26 * 36:,} บาท")], last=True)}<div class="m">ตัวอย่างการคำนวณจากยอดขายสินค้า ก่อนหักต้นทุนและค่าถอนเงิน</div></div>'
         '<div class="card"><h3>เมื่อเริ่มเก็บ GP แล้วเป็นอย่างไร</h3>GP จะบวกบนราคาร้าน ร้านยังได้ราคาที่ตั้งไว้เต็ม และทีมงานจะประกาศอัตราให้ทราบก่อน</div>'
         '<div class="card"><h3>รู้ก่อนถอนเงิน</h3><ul><li>ค่าธรรมเนียม 2.5% ต่ำสุด 10 สูงสุด 500 บาท</li><li>ถอนครั้งละ 1,000 บาทขึ้นไป หักภาษี 3%</li></ul></div>'),
    in3=join([("ทักไลน์หรือโทรหาทีมงาน", "บอกชื่อร้าน ตำบล และเบอร์ติดต่อ"), ("สมัครและยืนยันตัวตน", "เจ้าของร้านทำครั้งเดียว"), ("ลงสินค้าและปักหมุด", "ทีมงานช่วยถ่ายรูปและตั้งเวลาเปิดปิด"), ("เริ่มรับออเดอร์", "แจ้งเตือนในแอป ไรเดอร์มารับหน้าร้าน")], "เปิดร้านใน 4 ขั้น", "กติการ้านค้า",
             ["รูป ราคา และสินค้าต้องตรงกับของจริง", "เตรียมของให้ทันเวลาที่แจ้ง", "เพิ่มโบนัสเรียกไรเดอร์ได้ ไรเดอร์ได้เต็ม"]))

# ---------- ผู้ซื้อ ----------
B["buyer"] = dict(
    cover=cover("buyer.jpg", "42% 50%", "สำหรับผู้ซื้อ", "ของดีใกล้บ้าน<br>ส่งถึงมือคุณ", "เห็นราคาครบก่อนจ่าย ส่งโดยคนในพื้นที่", ["ค่าส่งเริ่ม 10 บาท", "สมัครฟรี", "ติดตามสด"]),
    back=back("สั่งของ + ตำบลของคุณ", "ถามพื้นที่บริการ หรือให้ทีมงานช่วยสั่งครั้งแรก"),
    flap=(f'<div>{SOON}<h2 style="margin-top:2mm">ร้านไหนก็สั่งได้<br>แม้ร้านไม่อยู่ในแอป</h2><div class="rule"></div></div><div>ไรเดอร์ไปซื้อให้ถึงร้าน แล้วส่งถึงบ้านคุณ เช่น <span style="white-space:nowrap">7-Eleven</span> <span style="white-space:nowrap">ไทยฟู้ดส์</span> แม็คโคร KFC หรือร้านดังใกล้บ้าน</div>'
          + pts([("เลือกสินค้าในแอป", "เห็นราคาขายของไรเดอร์ก่อนสั่ง"), ("จ่ายครบก่อน", "ไม่มีเก็บเงินปลายทาง"), ("รอรับที่บ้าน", "ไรเดอร์ไปซื้อและส่งให้เอง")]) + strip("aud-b2.webp", "50% 50%", 45)
          + f'<div class="card soon"><h3>ราคาอาจต่างจากหน้าร้าน</h3>ไรเดอร์ตั้งราคาเอง เพราะออกเงินและไปซื้อให้คุณ</div><div class="m">{BRANDS}</div>'),
    in1=(h("สั่งกับไทยพร้อม ดีอย่างไร") + f'<div class="nums"><div><b>10 ฿</b>ค่าส่งเริ่มต้น</div><div><b>0 ฿</b>ค่าบริการตอนนี้</div><div><b>15 กม.</b>ส่งไกลสุด</div></div>'
         + pts([("ร้านในชุมชน", "ตลาดสด ร้านข้าว ของใช้ และช่างใกล้บ้าน"), ("เห็นยอดครบก่อนจ่าย", "ค่าของ ค่าส่ง และ VAT แสดงก่อนกดยืนยัน"), ("ติดตามไรเดอร์สด", "เห็นตำแหน่งและแชตกันได้"), ("รับของด้วย QR", "ให้ไรเดอร์สแกนเมื่อได้ของถูกต้องแล้ว"), ("เงินอยู่กับคนในพื้นที่", "ร้านได้ราคาเต็ม ไรเดอร์ได้ 80% ของค่าส่ง")]) + strip("aud-r4.webp", "60% 40%", 42)),
    in2=(h("จ่ายเท่าไร เงินไปที่ใคร", "ตัวอย่าง: ของ 200 บาท ส่งไกล 4 กม. ช่วงเปิดตัว") + f'<div class="card"><h3>คุณจ่าย</h3>{tb([("ราคาสินค้า", "200.00"), ("ค่าส่ง 4 กม.", f"{fee(4)}.00"), ("VAT 7%", f"{VAT:.2f}"), ("รวม", f"<b>{240 + VAT:.2f} บาท</b>")], last=True)}</div>'
         f'<div class="card"><h3>เงินไปถึงใคร</h3>{tb([("ร้านค้า", "200.00"), ("ไรเดอร์", f"{ride(4)}.00"), ("ดูแลระบบและบริการ", f"{fee(4) - ride(4)}.00"), ("ภาษีมูลค่าเพิ่ม", f"{VAT:.2f}")])}</div>'
         f'<div class="card"><h3>ค่าส่งตามระยะทาง</h3>{tb([(f"{a} กม.", f"<b>{fee(a)}</b> บาท", f"{c} กม.", f"<b>{fee(c)}</b> บาท") for a, c in ((1, 6), (2, 10), (4, 15))])}</div>'
         '<div class="m">ค่าส่ง 10 บาทใน กม.แรก และ 10 บาทต่อ กม.ถัดไป ส่งไกลสุด 15 กม.</div>'),
    in3=join([("สมัครฟรี", "ใช้เวลาไม่กี่นาที"), ("เลือกร้านและสินค้า", "ใส่ที่อยู่ ดูค่าส่งก่อนสั่ง"), ("จ่ายเงิน", "พร้อมเพย์หรือกระเป๋าเงินในระบบ"), ("รอรับของ", "ติดตามไรเดอร์จนถึงหน้าบ้าน")], "สั่งง่ายใน 4 ขั้น", "รู้ไว้สบายใจ",
             ["จ่ายก่อนทุกออเดอร์ ไม่มีเก็บปลายทาง", "ของไม่ครบหรือไม่ตรง แจ้งทีมงานได้", "ชวนเพื่อนได้ ไม่บังคับซื้อเพิ่ม"]))

# ---------- นักธุรกิจ ----------
lv = "".join(f'<div style="flex:1;text-align:center;font-size:6.6pt;line-height:1.25;color:var(--mut)"><div style="height:{17 - v}mm"></div><div style="color:var(--n);font-weight:600">{v}</div><div style="height:{v}mm;background:{"#cfa349" if i < 10 else "#e0c684"};border-radius:.6mm .6mm 0 0;margin:0 .35mm"></div>{i + 1}</div>' for i, v in enumerate(MGMT))
road = "".join(f'<div style="display:flex;align-items:center;gap:3.4mm"><div style="flex:none;width:17mm;text-align:right;font:700 {s}pt/1.1 A;color:var(--g2)">{n}</div><div><b>{t}</b><div class="m">{d}</div></div></div>' for n, s, t, d in
               [("1", 15, "อำเภอต้นแบบ", "เดือน 1–3 ทำสูตรให้ได้ผล"), ("5", 17, "กลุ่มแรก", "เดือน 4–6 ให้ทีมอื่นทำซ้ำ"), ("25", 19, "8–10 จังหวัด", "เดือน 7–12"), ("100", 21, "ทุกภาค", "ปีที่ 2 มีศูนย์ภาค"), ("300", 23, "ราว 1 ใน 3 ของไทย", "ปีที่ 3")])
B["business"] = dict(
    cover=cover("gen-team.webp", "70% 50%", "สำหรับนักธุรกิจ", "สร้างเครือข่าย<br>ให้บ้านเราโต", "ชวนร้าน ชวนไรเดอร์ ดูแลคนในพื้นที่", ["อัปเกรดฟรี", "มาจากการซื้อขายจริง", "ไม่มีค่าหัวคน"]),
    back=back("นักธุรกิจ + อำเภอของคุณ", "นัดฟังรายละเอียด หรือถามเรื่องพื้นที่"),
    flap_navy=True,
    flap=(h("เราจะโตไปด้วยกันอย่างไร", "จำนวนอำเภอที่ตั้งเป้า ใน 3 ปี นับจากอำเภอต้นแบบ") + road
          + f'<img src="{IMG}/promo-4.webp" style="width:100%;height:45mm;object-fit:cover;object-position:50% 45%;border-radius:3mm">'
          '<div class="card"><h3>เปิดทีละพื้นที่ ทำให้ติดก่อน</h3><div style="font-size:10.5pt">อำเภอใหม่จะเปิดเมื่ออำเภอเดิมหาไรเดอร์ได้เร็ว และลูกค้ากลับมาสั่งซ้ำ</div></div><div class="m">เป็นเป้าหมายตามแผน ไม่ใช่การรับประกันผล</div>'),
    in1=(h("นักธุรกิจไทยพร้อม ทำอะไร") + pts([("ชวนไรเดอร์", "เริ่มที่คนวิ่งส่งของ ให้พื้นที่มีคนพร้อมรับงาน"), ("ชวนร้านค้า", "ช่วยลงเมนู ถ่ายรูป และเปิดร้านให้ขายได้จริง"), ("ดูแลลูกค้า", "ช่วยให้สั่งครั้งแรกสำเร็จ และอยากกลับมาสั่งอีก"), ("สร้างผู้นำ", "สอนคนในทีมให้ทำต่อเองได้")])
         + '<div class="card"><h3>เหมาะกับคุณ ถ้า</h3><ul><li>รู้จักตลาด ร้าน หรือวินในพื้นที่</li><li>ชอบช่วยคนให้เริ่มต้นได้</li><li>มองหางานที่ค่อย ๆ โตไปกับชุมชน</li></ul></div>' + strip("film-c14.webp", "50% 40%", 46)),
    in2=(h("รายได้มาจากไหน", "มาจากสินค้าและบริการที่ขายได้จริงเท่านั้น") + '<div class="card"><h3>1. ค่าแนะนำสินค้า 5 ชั้น</h3><div style="font-size:10.5pt">5% 3% 2% 1% 1% ของค่าแนะนำ (PV) ที่ร้านตั้งไว้ เช่น เพื่อนซื้อของ 100 PV คุณได้ 5 บาท</div></div>'
         '<div class="card"><h3>2. ส่วนแบ่ง GP</h3><div style="display:flex;border-radius:2mm;overflow:hidden;font:700 9pt/7.5mm A;color:#fff;text-align:center;margin:1mm 0"><div style="width:30%;background:#5b6b8c">ระบบ 30%</div><div style="width:20%;background:#a97b1e">20%</div><div style="width:50%;background:#0c1a33">สายงาน 20 ชั้น 50%</div></div>'
         f'<div class="m" style="margin-top:1.6mm">ช่องกลาง 20% คือคีย์แมน · กราฟคือส่วนของสายงานแต่ละชั้น (%)</div><div style="display:flex;align-items:flex-end">{lv}</div><div class="m" style="margin-top:.8mm">ชั้นที่ 1–20 นับเฉพาะคนที่เป็นนักธุรกิจ</div></div>'
         '<div class="card soon"><h3>วันนี้ GP ยังเป็น 0%</h3><div style="font-size:10.5pt">ช่วงเปิดตัวจึงยังไม่มีส่วนแบ่ง GP จะเริ่มเมื่อบริษัทประกาศเก็บ</div></div>'
         '<div class="m">ค่าส่งไม่อยู่ในส่วนแบ่ง 80% เป็นของไรเดอร์ อีก 20% กันไว้ดูแลระบบ ทุนประกันภัย สวัสดิการ และการตลาด</div>'),
    in3=join([("สมัครสมาชิกฟรี", "ใส่รหัสแนะนำจากหลังแผ่นพับ"), ("อัปเกรดเป็นนักธุรกิจ", "ไม่มีค่าอัปเกรด ไม่บังคับซื้อสินค้า"), ("เลือกพื้นที่กับทีมงาน", "วางแผนไรเดอร์และร้านชุดแรก"), ("ลงมือและดูผล", "ติดตามทีมและยอดได้ในระบบ")], "เริ่มต้นใน 4 ขั้น", "หลักที่เรายึด",
             ["ไม่รับประกันหรือสัญญารายได้", "ชวนคนอย่างเดียว ไม่เกิดรายได้", "ไม่รับเงินเข้าบัญชีส่วนตัว"]))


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
                        pg.locator(".pg").nth(i).screenshot(path=str(OUT / f"{k}-{side}.png"))
                pg.pdf(path=str(OUT / f'{k}-{"press" if bleed else "a4"}.pdf'), prefer_css_page_size=True, print_background=True)
                t.unlink()
        br.close()
    print("PROBLEMS:", bad or "none")


if __name__ == "__main__":
    main(sys.argv[1:])
