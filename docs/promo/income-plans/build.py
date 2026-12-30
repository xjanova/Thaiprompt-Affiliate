"""สร้างชุดภาพ "แผนรายได้ Thaiprompt" (A4 แนวตั้ง 1080x1528 @2x) + PDF รวมเล่ม

ใช้: python docs/promo/income-plans/build.py            → out/member/ (ฉบับแจกทั่วไป ไม่มีส่วนแบ่งคีย์แมน)
     python docs/promo/income-plans/build.py --keyman   → out/keyman/ (ฉบับคีย์แมน ให้เฉพาะคีย์แมนและผู้บริหาร)
ใครเห็นก้อนไหน (เจ้าของสั่ง 26 ธ.ค. 2569 ตรงกับ IncomePlanAudience): คนทั่วไปไม่เห็นส่วนแบ่งคีย์แมน และไม่มีฉบับไหนบอกส่วนแบ่ง CEO
ค่าในบล็อก "อัตรา" ตรวจกับ production 23 ธ.ค. 2569 · GP ใช้กติกาที่เจ้าของสั่ง 23 ธ.ค. 2569
VAT ค่าธรรมเนียมถอน และรอบโอน ใช้กติกาที่เจ้าของสั่ง 25 ธ.ค. 2569 (ตรวจกับ production 26 ธ.ค. 2569)
ส่วนแบ่งจากค่าส่ง/ค่าหิ้ว ใช้กติกาที่เจ้าของสั่ง 25 ธ.ค. 2569 (GpSplitService::splitRiderFee)
ภาษีไรเดอร์ 3% และค่าเรียกช่าง 30 บาท ใช้กติกาที่เจ้าของสั่ง 29 ธ.ค. 2569
เปลี่ยนค่าเมื่อไร ให้แก้ที่นี่แล้วรันใหม่
"""
import math
import sys
from pathlib import Path

from PIL import Image
from playwright.sync_api import sync_playwright

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
ZONE = "--keyman" in sys.argv[1:]                      # ฉบับคีย์แมน = มีส่วนแบ่งผู้จัดการเขตครบ
OUT = HERE / "out" / ("keyman" if ZONE else "member")
IMG = (ROOT / "public/images").as_uri()
FONT = (ROOT / "thaiprompt/assets/fonts").as_uri()

# ===== อัตรา (26 ธ.ค. 2569) =====
BASE, PER_KM, FREE_KM, RIDER = 10, 10, 1, 80          # rider.*
CALL_FEE = 30                                          # config/service_trades.php: ลูกค้าจ่ายต่อครั้ง ค่างานรับตรงได้เต็มจำนวน
JOB_GP = 10                                            # service_job.gp_percent: หักจากช่างเมื่อลูกค้าจ่ายค่างานผ่านแพลตฟอร์ม
VAT = 7                                                # pricing.vat_rate
PV_LEVELS = [5, 3, 2, 1, 1]                            # unilevel_levels (จ่ายไม่เกิน 5 ชั้น)
MGMT = [16, 11, 8, 7, 6, 5, 5, 4, 4, 4] + [3] * 10     # gp_split.management_levels
PLATFORM, KEYMEN, TREE = 30, 20, 50                    # GpSplitService (30 = ค่าบริหารระบบ)
FEE_SHARED = 50                                        # % ของส่วนที่ระบบหักจากค่าส่ง/ค่าหิ้ว ที่นำมาแบ่งต่อด้วยสัดส่วนเดียวกับ GP
FORTUNE = (20, 2, 99)                                  # แผนอัตราเดียว (24 ธ.ค.): สายตรง, ชั้นที่ 2, ยอดบิลขั้นต่ำ
WD_FEE, WD_FREE = 10, 1000                             # wallet_settings: เฉพาะกระเป๋าส่วนตัว ถอนตั้งแต่ 1,000 บาทต่อรอบ เสีย 10 บาท ต่ำกว่านั้นฟรี
TAX = {"general": 3, "fresh": 3, "rider": 3, "shop": 0, "shop_novat": 3, "own": 0}   # ภาษีตอนถอน ตามที่มาของเงิน: ทุกครั้งที่ถอน · shop = ร้าน e-commerce ที่จด VAT
PAYOUT = {"general": "วันที่ 15 และ 30", "rider": "ทุกวันศุกร์", "shop": "ทุกวันอาทิตย์ อังคาร พฤหัสบดี เสาร์"}   # App/Support/Wallet/PayoutRound
GP_FRESH = 10                                          # ตลาดไทยพร้อม คงที่ ไม่มีแพ็กเกจให้ซื้อ
PACKAGES = [("Free", "ฟรี", 15), ("Basic", "999 บาท/เดือน", 10), ("Premium", "2,999 บาท/เดือน", 7), ("Enterprise", "ตามตกลง", 5)]  # ร้าน e-commerce
GP_RANGE = f"{min(p[2] for p in PACKAGES)}–{max(p[2] for p in PACKAGES)}%"
GP_RULE = f"ร้านเปิดใหม่ทุกร้าน เดือนแรก GP 0%<br>จากนั้นตลาดไทยพร้อม {GP_FRESH}% ร้าน e-commerce {GP_RANGE} ตามแพ็กเกจ"
assert sum(MGMT) == 100 and PLATFORM + KEYMEN + TREE == 100
assert GP_RANGE == "5–15%"


def b(v, d=None):
    """จัดรูปตัวเลขบาท: จำนวนเต็มไม่โชว์ทศนิยม"""
    v = round(v + 1e-9, 2)
    return f"{v:,.0f}" if d is None and v == int(v) else f"{v:,.{2 if d is None else d}f}"


def fee(km):
    return math.ceil(max(BASE, BASE + max(0, km - FREE_KM) * PER_KM))


def rider(km):
    return fee(km) * RIDER / 100


def fee_split(total):
    """ค่าส่ง/ค่าหิ้ว → (ไรเดอร์, แพลตฟอร์ม, คีย์แมน, นักธุรกิจ 20 ชั้นรวม)"""
    kept = total * (100 - RIDER) / 100
    pool = kept * FEE_SHARED / 100
    keymen, tree = pool * KEYMEN / 100, pool * TREE / 100
    return total - kept, kept - keymen - tree, keymen, tree


def withdraw(x, who="general"):
    """ถอน x บาท → (ค่าธรรมเนียม, ภาษี, เข้าบัญชี) · who = ที่มาของเงิน (คีย์ใน TAX)"""
    f = WD_FEE if who == "general" and x >= WD_FREE else 0   # กระเป๋าร้านและไรเดอร์ไม่มีค่าธรรมเนียม
    t = x * TAX[who] / 100
    return f, t, x - f - t


# ค่าที่คิดมือไว้ตรวจสูตร (ถอน 1,000 และ 500 บาท)
assert withdraw(1000) == (10, 30, 960) and withdraw(1000, "rider") == (0, 30, 970) and withdraw(1000, "shop") == (0, 0, 1000)
assert withdraw(500) == (0, 15, 485) and withdraw(1000, "shop_novat") == withdraw(1000, "fresh") == (0, 30, 970)
assert [round(x, 2) for x in fee_split(40)] == [32, 5.2, .8, 2] and [round(x, 2) for x in fee_split(100)] == [80, 13, 2, 5]
FEE_KEYMEN, FEE_TREE = (f"{fee_split(100)[i]:g}%" for i in (2, 3))   # 2% และ 5% ของค่าส่ง
SYS_GP = PLATFORM + (0 if ZONE else KEYMEN)            # ฉบับทั่วไปรวมส่วนที่ไม่มีสิทธิ์เห็นไว้ในค่าบริหารระบบ (30 → 50)
FEE_SYS = fee_split(100)[1] + (0 if ZONE else fee_split(100)[2])   # 13 → 15% ของค่าส่ง
SYS_NAME = "ค่าบริหารระบบ" if ZONE else "ค่าบริหารระบบและทีมงาน"
FEE_NAME = "แพลตฟอร์ม" if ZONE else "ดูแลระบบและบริการ"
assert SYS_GP + (KEYMEN if ZONE else 0) + TREE == 100


def zone(x):
    """ชิ้นส่วนที่ใส่เฉพาะฉบับคีย์แมน (ฉบับทั่วไปได้ค่าว่างชนิดเดียวกัน)"""
    return x if ZONE else type(x)()


CSS = f"""
@font-face{{font-family:A;font-weight:400;src:url({FONT}/Anuphan_400Regular.ttf)}}
@font-face{{font-family:A;font-weight:600;src:url({FONT}/Anuphan_600SemiBold.ttf)}}
@font-face{{font-family:A;font-weight:700;src:url({FONT}/Anuphan_700Bold.ttf)}}
*{{box-sizing:border-box;margin:0;padding:0}}
:root{{--n:#14274e;--o:#d95f0a;--g:#b87d14;--ink:#26324a;--mut:#5b6579;--line:#ecdcc0;--ok:#1b7a4b;--wait:#a86400;--off:#7a4150}}
body{{width:1080px;height:1528px;font:400 25px/1.42 A;color:var(--ink);background:#fff6e8;overflow:hidden}}
.pg{{width:1080px;height:1528px;padding:40px 52px 0;display:flex;flex-direction:column;position:relative}}
.top{{display:flex;justify-content:space-between;align-items:center;height:92px}}
.top img{{height:84px}}
.no{{font-weight:600;color:var(--mut);font-size:23px}}
h1{{font:700 54px/1.22 A;color:var(--n);margin-top:14px}}
.sub{{font-size:27px;color:var(--mut);margin-top:6px}}
.st{{display:inline-block;font-weight:600;font-size:22px;padding:5px 18px;border-radius:99px;white-space:nowrap}}
.ok{{background:#dcf3e6;color:var(--ok)}}.wait{{background:#ffe9c2;color:var(--wait)}}.off{{background:#f3e1e5;color:var(--off)}}
main{{flex:1;display:flex;flex-direction:column;justify-content:space-evenly;gap:18px;padding:16px 0;min-height:0}}
.card{{background:#fff;border:1.5px solid var(--line);border-radius:22px;padding:24px 28px}}
.navy{{background:var(--n);color:#fff;border-color:var(--n)}}.navy .m{{color:#c9d4ec}}
h2{{font:700 31px/1.3 A;color:var(--n);margin-bottom:10px}}.navy h2{{color:#ffd68a}}
.m{{color:var(--mut);font-size:23px}}
table{{width:100%;border-collapse:collapse}}
th{{font-weight:600;font-size:22px;color:var(--mut);text-align:right;padding:7px 10px;border-bottom:2px solid var(--line)}}
td{{padding:7px 10px;text-align:right;border-bottom:1px solid #f3e8d3;font-variant-numeric:tabular-nums}}
tr:last-child td{{border-bottom:0}}th:first-child,td:first-child{{text-align:left}}
td b{{color:var(--o);font-size:28px}}.sum td{{font-weight:700;color:var(--n);border-top:2px solid var(--n)}}
.row{{display:flex;gap:18px}}.row>*{{flex:1;min-width:0}}
.big{{font:700 62px/1.1 A;color:var(--o)}}.navy .big{{color:#ffc65c}}
.mid{{font:700 40px/1.2 A;color:var(--o)}}
.c{{text-align:center}}
.eq{{display:flex;align-items:center;justify-content:center;gap:14px;flex-wrap:wrap;font-weight:600;font-size:29px;color:var(--n)}}
.navy .eq{{color:#fff}}.eq i{{font-style:normal;background:#fff3dc;border-radius:12px;padding:6px 18px;color:var(--n)}}.eq em{{font-style:normal;background:var(--o);color:#fff;border-radius:12px;padding:6px 18px}}
ul{{list-style:none}}li{{padding:5px 0 5px 34px;position:relative}}li:before{{content:"";position:absolute;left:6px;top:18px;width:12px;height:12px;border-radius:50%;background:var(--o)}}
.navy li:before{{background:#ffc65c}}
.art{{display:block}}
.hero{{display:flex;align-items:center;gap:20px}}.hero .art{{height:248px;flex:none;border-radius:20px}}
.bar{{display:flex;height:74px;border-radius:16px;overflow:hidden;font-weight:700;color:#fff}}.bar div{{display:flex;align-items:center;justify-content:center;font-size:26px}}
footer{{margin:0 -52px;background:var(--n);color:#fff;padding:14px 52px;display:flex;justify-content:space-between;align-items:center;font-size:20px;line-height:1.4;height:86px}}
footer b{{color:#ffd68a;font-size:23px;white-space:nowrap}}
"""

OK = '<span class="st ok">ใช้งานแล้ว</span>'
WAIT = '<span class="st wait">เริ่มเมื่อร้านพ้นเดือนแรก</span>'
MIX = '<span class="st ok">ค่าส่ง: ใช้งานแล้ว</span> <span class="st wait">GP: เริ่มเมื่อร้านพ้นเดือนแรก</span>'
OFF = '<span class="st off">ยังไม่เปิดจ่าย</span>'
SP = '<span class="st ok">ใช้งานแล้ว · เฉพาะสินค้าที่มี PV</span>'
pages, DENSE = [], set()


def page(slug, title, sub, body, status="", art="", dense=False):
    """dense = หน้าที่เนื้อหาเยอะ ใช้ระยะห่างแคบลง ขนาดตัวอักษรเท่าเดิม"""
    head = f'<h1>{title}</h1><div class="sub">{sub}</div>'
    if status:
        head += f'<div style="margin-top:12px">{status}</div>'
    if art:
        head = f'<div class="hero{" sm" if dense else ""}"><div style="flex:1">{head}</div><img class="art" src="{IMG}/signup/{art}.webp"></div>'
    if dense:
        DENSE.add(slug)
    pages.append((slug, head, body))


def table(heads, rows, last=False):
    h = "".join(f"<th>{x}</th>" for x in heads)
    r = ""
    for i, row in enumerate(rows):
        cls = ' class="sum"' if last and i == len(rows) - 1 else ""
        r += f"<tr{cls}>" + "".join(f"<td>{x}</td>" for x in row) + "</tr>"
    return f"<table><tr>{h}</tr>{r}</table>"


# ---------- 1 ภาพรวม ----------
rows = [
    ("ร้านค้า", "ได้ราคาร้านเต็ม", OK), ("ไรเดอร์", "80% ของค่าส่ง + โบนัส + ทิป", OK),
    ("ชวนเพื่อนซื้อของ", "5 ชั้น จาก PV ของสินค้า", OK), ("แนะนำดูดวง", f"บิล {FORTUNE[2]} บาทขึ้นไป ได้ {FORTUNE[0]} บาท", OK),
    ("ไลฟ์ / ของขวัญ", "80% ของยอด", OK), ("ช่าง / งานบริการ", f"รับตรงได้เต็ม ผ่านระบบได้ {100 - JOB_GP}%", OK),
    ("นักธุรกิจ 20 ชั้น", f"50% ของ GP + {FEE_TREE} ของค่าส่ง", OK),
] + zone([("คีย์แมน / ผู้จัดการเขต", f"20% ของ GP + {FEE_KEYMEN} ของค่าส่งในเขต", OK)])
page("overview", "รายได้บนไทยพร้อม<br>มีกี่แบบ ได้จากไหน", "สรุปทุกแบบในหน้าเดียว รายละเอียดอยู่หน้าถัดไป",
     f'<div class="card">{table(["คุณคือใคร", "ได้จากอะไร", "สถานะตอนนี้"], [(f"<strong>{a}</strong>", x, s) for a, x, s in rows])}</div>'
     '<div class="card navy"><h2>จำ 3 ข้อนี้ก่อน</h2><ul><li>รายได้ทุกแบบมาจากการซื้อขายหรือใช้บริการจริง</li>'
     '<li>สมัครฟรี อัปเกรดเป็นนักธุรกิจฟรี ไม่มีค่าหัวจากการชวนคน</li><li>ส่วนแบ่ง GP เริ่มเมื่อร้านพ้นเดือนแรก · ส่วนแบ่งค่าส่งมีตั้งแต่ออเดอร์แรก</li></ul></div>', art="role-user")

# ---------- 2 เงินหนึ่งออเดอร์ ----------
goods, km = 200, 4
f4, r4 = fee(km), rider(km)
s4 = fee_split(f4)                                      # ไรเดอร์, แพลตฟอร์ม, คีย์แมน, 20 ชั้น
assert abs(sum(s4) - f4) < .001 and s4[0] == r4
sys4 = f4 * FEE_SYS / 100                               # ส่วนที่เขียนว่าเป็นของแพลตฟอร์มในฉบับนี้
assert abs(s4[0] + s4[3] + sys4 + zone(s4[2]) - f4) < .001
total = goods + f4                                      # ร้านที่ไม่จด VAT และตลาดไทยพร้อม: ไม่มี VAT
total_vat = total * (100 + VAT) / 100                   # ร้าน e-commerce ที่จด VAT: รวมอยู่ในราคาและค่าส่งที่ลูกค้าเห็นแล้ว
assert abs(goods + sum(s4) - total) < .001 and round(total_vat, 2) == 256.8
page("one-order", "เงิน 1 ออเดอร์ ไปถึงใครบ้าง", f"ตัวอย่างร้านเปิดใหม่ เดือนแรก: อาหาร {goods} บาท ส่งไกล {km} กม.",
     f'<div class="card navy c"><div class="m">ลูกค้าจ่ายทั้งหมด</div><div class="big">{b(total)} บาท</div><div class="m">สินค้า {goods} + ค่าส่ง {f4} ไม่มีอะไรบวกเพิ่มตอนจ่าย<br>ร้าน e-commerce ที่จด VAT ราคาที่เห็นรวม VAT 7% แล้ว ออเดอร์นี้จะเป็น {b(total_vat)} บาท</div></div>'
     f'<div class="card"><h2>แบ่งไปที่</h2>{table(["ผู้รับ", "คิดจาก", "ได้รับ"], [("<strong>ร้านค้า</strong>", "ราคาร้านเต็ม ไม่หัก GP", f"<b>{b(goods)}</b>"), ("<strong>ไรเดอร์</strong>", f"80% ของค่าส่ง {f4}", f"<b>{b(r4)}</b>"), ("นักธุรกิจ 20 ชั้น (รวม)", f"{FEE_TREE} ของค่าส่ง {f4}", b(s4[3]))] + zone([("คีย์แมนที่ดูแลเขตของร้าน", f"{FEE_KEYMEN} ของค่าส่ง {f4}", b(s4[2]))]) + [(FEE_NAME, "ส่วนที่เหลือของค่าส่ง", b(sys4)), ("รวม", "", b(total) + " บาท")], True)}</div>'
     '<div class="card"><h2>GP คืออะไร</h2>ค่าใช้แพลตฟอร์มที่บวกบนราคาร้าน<br>ร้านเปิดใหม่ <strong>เดือนแรกเก็บ 0%</strong> ออเดอร์นี้มีส่วนแบ่งจากค่าส่งเท่านั้น<br>'
     f'พ้นเดือนแรก ตลาดไทยพร้อมเก็บ {GP_FRESH}% ร้าน e-commerce {GP_RANGE} ตามแพ็กเกจ<br>อัตราดูหน้า 3 วิธีแบ่งดูหน้า {"5 และ 8–10" if ZONE else "5, 8 และ 9"}</div>', OK)

# ---------- 3 ร้านค้า ----------
gp = goods * GP_FRESH / 100
shop_rows = [("<strong>เดือนแรก ทุกร้าน</strong>", "–", 0), ("<strong>ตลาดไทยพร้อม</strong>", "ไม่มีแพ็กเกจ", GP_FRESH)] + [(f"<strong>ร้าน e-commerce</strong> {n}", c, g) for n, c, g in PACKAGES]
page("shop", "ร้านค้า", "ตั้งราคาเท่าไร ได้เต็มเท่านั้น<br>GP บวกเพิ่มจากราคาร้าน ไม่หักจากร้าน",
     f'<div class="card"><h2>เดือนแรก GP 0% จากนั้นคิดตามตาราง (ราคาร้าน {goods} บาท)</h2>{table(["ร้านแบบไหน", "ค่าแพ็กเกจ", "GP", "ลูกค้าเห็น", "ร้านได้"], [(n, c, f"{g}%", b(goods * (100 + g) / 100), f"<b>{goods}</b>") for n, c, g in shop_rows])}'
     '<div class="m" style="margin-top:8px">GP คิดเฉพาะออเดอร์ที่ส่งถึงลูกค้า มารับเองหรือซื้อหน้าร้านไม่มี GP<br>ตารางนี้เป็นราคาก่อน VAT · ร้านที่จด VAT ระบบบวก VAT 7% ในราคาที่ลูกค้าเห็นให้<br>ร้านที่เปิดอยู่ก่อนแล้ว ได้เดือนฟรีนับจากวันที่เริ่มใช้กติกานี้</div></div>'
     f'<div class="row"><div class="card" style="flex:1.22"><h2>รายการที่ทำให้ร้านได้น้อยลง</h2>{table([f"ราคาร้าน {goods} บาท", "ร้านได้"], [("ให้โบนัสไรเดอร์ 20", f"<b>{goods - 20}</b>"), ("ตั้งค่าแนะนำ 10 PV", f"<b>{goods - 10}</b>"), ("ขาย POS เฉพาะร้านจด VAT", f"<b>{b(goods - goods * VAT / (100 + VAT))}</b>")])}</div>'
     '<div class="card"><h2>เงินเข้าเมื่อไร</h2><ul><li>ไรเดอร์ส่ง หรือรับที่ร้าน:<br>เมื่อส่งมอบสำเร็จ</li><li>ส่งพัสดุ: หลังของถึง 7 วัน</li><li>ทิปจากลูกค้า ร้านได้เต็ม 100%</li></ul></div></div>'
     f'<div class="card"><h2>ถอนเงิน หักภาษีตามประเภทร้าน</h2>{table(["ตัวอย่างถอน 1,000 บาท", "ค่าธรรมเนียม", "ภาษี", "เข้าบัญชี"], [(f"<strong>{n}</strong>", "ฟรี", f"{TAX[w]}% = {b(withdraw(1000, w)[1])}", f"<b>{b(withdraw(1000, w)[2])}</b>") for n, w in (("e-commerce ที่จด VAT", "shop"), ("ตลาดไทยพร้อม และ e-commerce ที่ไม่จด VAT", "fresh"))])}'
     f'<div class="m" style="margin-top:8px">โอน{PAYOUT["shop"]}<br>ร้านที่จด VAT ไม่ถูกหักตอนถอน เพราะ VAT รวมในราคาขายแล้ว ร้านยื่นภาษีเงินได้เอง</div></div>', OK, "role-shop", True)

# ---------- 4 ไรเดอร์ ----------
kms = [1, 2, 4, 6, 10, 15]
bonus, tip = 20, 10
rw = withdraw(1000, "rider")
page("rider", "ไรเดอร์", "ได้ 80% ของค่าส่ง ทุกงาน",
     '<div class="card navy c"><div class="eq">ค่าส่ง = <i>10 บาท กม.แรก</i> + <i>10 บาท ต่อ กม.ถัดไป</i></div></div>'
     f'<div class="row"><div class="card" style="flex:1.15">{table(["ระยะทาง", "ค่าส่ง", "ไรเดอร์ได้"], [(f"{k} กม.", b(fee(k)), f"<b>{b(rider(k))}</b>") for k in kms])}</div>'
     f'<div class="card"><h2>ตัวอย่าง 1 งาน</h2>{table(["ส่ง 4 กม.", "บาท"], [("80% ของค่าส่ง", b(r4)), ("โบนัสจากร้าน", bonus), ("ทิปจากลูกค้า", tip), ("รวมได้", b(r4 + bonus + tip))], True)}<div class="m" style="margin-top:8px">โบนัสและทิปได้เต็ม ไม่หัก<br>แต่ไม่ได้มีทุกงาน</div></div></div>'
     f'<div class="card"><h2>กรณีพิเศษ</h2><ul><li>ของหนักเกิน 1 กก. ร้านเพิ่มโบนัส 5 บาทต่อ กก. เช่น 4 กก. = เพิ่ม {3 * 5} บาท</li><li>รับของแล้วส่งไม่สำเร็จ ได้ครึ่งหนึ่ง เช่น งาน 4 กม. ได้ {b(r4 / 2)} บาท</li><li>ยอดนี้ยังไม่หักค่าน้ำมันและค่าดูแลรถของไรเดอร์เอง</li></ul></div>'
     f'<div class="card navy"><h2>ถอนเงิน หักภาษี {TAX["rider"]}% เท่ารายได้อื่น</h2>หักทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ<br>'
     f'โอน{PAYOUT["rider"]} ไม่มีค่าธรรมเนียม<br>ถอน 1,000 บาท: ภาษี {b(rw[1])} เข้าบัญชี <strong style="color:#ffc65c">{b(rw[2])} บาท</strong></div>', OK, "role-rider")

# ---------- 5 ค่าส่ง 20% ----------
p4 = f4 - r4                                           # ส่วนที่ระบบหักจากงาน 4 กม.
pool4 = p4 * FEE_SHARED / 100                          # ครึ่งที่นำมาแบ่งต่อ
half4 = r4 / 2                                         # ค่าวิ่งครึ่งหนึ่งที่จ่ายเมื่องานล้มหลังรับของ
assert abs(s4[3] - pool4 * TREE / 100) < .001 and abs(s4[1] - (p4 - pool4 + pool4 * PLATFORM / 100)) < .001
if ZONE:
    fee_sub = "แพลตฟอร์มเก็บครึ่งหนึ่ง อีกครึ่งแบ่งด้วยสัดส่วนเดียวกับ GP"
    fee_bar = f'<div style="width:10%;background:#14274e">{b(p4 - pool4)}</div><div style="width:10%;background:#b87d14">{b(pool4)}</div>'
    fee_how = f'ระบบหัก 20% = {b(p4)} บาท · แพลตฟอร์มเก็บ {b(p4 - pool4)} บาท · <strong>นำอีก {b(pool4)} บาทมาแบ่ง {PLATFORM} / {KEYMEN} / {TREE}</strong>'
else:
    fee_sub = f"แบ่งให้นักธุรกิจ 20 ชั้น {FEE_TREE} ที่เหลือใช้ดูแลระบบและบริการ"
    fee_bar = f'<div style="width:{FEE_SYS:g}%;background:#14274e">{b(sys4)}</div><div style="width:{FEE_TREE};background:#b87d14">{b(s4[3])}</div>'
    fee_how = f'ระบบหัก 20% = {b(p4)} บาท · <strong>นักธุรกิจ 20 ชั้นได้ {b(s4[3])} บาท</strong> · ที่เหลือ {b(sys4)} บาทใช้ดูแลระบบ'
page("delivery-share", "ค่าส่ง 20% ไปไหน", fee_sub,
     f'<div class="card"><h2>ตัวอย่าง: งาน 4 กม. ค่าส่ง {b(f4)} บาท</h2><div class="bar" style="margin:6px 0 10px"><div style="width:80%;background:#d95f0a">ไรเดอร์ {b(r4)} บาท</div>{fee_bar}</div>{fee_how}</div>'
     f'<div class="card"><h2>สรุปว่าใครได้เท่าไร</h2>{table(["ผู้รับ", "ของค่าส่ง", "งานนี้ได้"], [("<strong>ไรเดอร์</strong>", f"{RIDER}%", f"<b>{b(s4[0])}</b>"), ("<strong>นักธุรกิจ 20 ชั้น (รวม)</strong>", FEE_TREE, f"<b>{b(s4[3], 2)}</b>")] + zone([("<strong>คีย์แมนที่ดูแลเขตของร้าน</strong>", FEE_KEYMEN, f"<b>{b(s4[2])}</b>")]) + [(FEE_NAME, f"{FEE_SYS:g}%", b(sys4)), ("รวม", "100%", b(f4) + " บาท")], True)}</div>'
     f'<div class="row"><div class="card"><h2>ค่าส่งรวมของทีม</h2>{table(["ค่าส่ง"] + zone([f"คีย์แมน {FEE_KEYMEN}"]) + [f"20 ชั้น {FEE_TREE}"], [(b(x),) + zone((b(fee_split(x)[2]),)) + (f"<b>{b(fee_split(x)[3])}</b>",) for x in (1000, 10000, 100000)])}</div>'
     f'<div class="card"><h2>แต่ละชั้นได้เท่าไร</h2>{table(["งานนี้", "ส่วนแบ่ง", "ได้ (บาท)"], [(f"ชั้น {n}", f"{MGMT[n - 1]}%", f"<b>{b(s4[3] * MGMT[n - 1] / 100, 2)}</b>") for n in (1, 2, 20)])}</div></div>'
     '<div class="card navy"><h2>เงื่อนไข</h2><ul><li>ชั้นนับขึ้นจากผู้ซื้อ คนรับต้องสมัครเป็นนักธุรกิจ</li><li>แบ่งเมื่องานส่งสำเร็จ · ค่าหิ้วของบริการฝากซื้อ ใช้สูตรเดียวกัน</li><li>ทิป โบนัส และค่าของที่สำรองจ่าย เป็นของไรเดอร์เต็มจำนวน</li></ul></div>'
     f'<div class="m c">{"ส่วนของแพลตฟอร์มใช้ดูแลระบบ" if ZONE else "ส่วนที่เหลือใช้ดูแลระบบ ทีมงาน"} โปรโมชัน และค่าวิ่งของงานที่ส่งไม่สำเร็จ (งานนี้ {b(half4)} บาท)</div>', OK, dense=True)

# ---------- 6 ผังผู้บริโภค ----------
pv = 100
names = ["เพื่อนที่คุณชวน", "เพื่อนของเพื่อน", "ชั้นที่ 3", "ชั้นที่ 4", "ชั้นที่ 5"]
page("consumer", "ชวนเพื่อนซื้อของ 5 ชั้น", "สมาชิกทุกคนได้สิทธิ์นี้ สมัครฟรี",
     '<div class="card navy"><div class="eq"><i>PV ของสินค้า</i> × <i>% ของชั้น</i> = <em>คุณได้</em></div><div class="m c" style="margin-top:8px">PV คือค่าแนะนำที่ร้านตั้งไว้ต่อสินค้า · 1 PV = 1 บาท</div></div>'
     f'<div class="card"><h2>ตัวอย่าง: คนในทีมซื้อของที่มี {pv} PV</h2>{table(["ใครเป็นคนซื้อ", "อัตรา", "คุณได้"], [(n, f"{p}%", f"<b>{b(pv * p / 100)}</b> บาท") for n, p in zip(names, PV_LEVELS)])}</div>'
     f'<div class="card"><h2>รวมหลายคนในเดือนเดียว</h2>เพื่อน 3 คน ซื้อคนละ 200 PV = 600 × 5% = <strong>{b(600 * .05)} บาท</strong><br>เพื่อนของเพื่อน 5 คน คนละ 100 PV = 500 × 3% = <strong>{b(500 * .03)} บาท</strong> รวม <span class="mid">{b(600 * .05 + 500 * .03)} บาท</span></div>'
     '<div class="card"><h2>เงื่อนไข</h2><ul><li>เดือนนั้นคุณมียอด 100 PV หรือมีบิลดูดวงที่จ่ายแล้ว (ผ่อนผัน 7 วันจากยอดล่าสุด)</li><li>สินค้าที่ไม่มี PV ไม่มีค่าแนะนำ · ทีมงานอนุมัติก่อนเงินเข้า</li></ul></div>', SP, "plan-consumer")

# ---------- 7 ยศ ----------
ranks = [("สำริด", 1, "เริ่มต้น", "–"), ("เงิน", 1.25, "5 คน", "10,000"), ("ทอง", 1.5, "20 คน", "50,000"), ("แพลตินัม", 2, "50 คน", "200,000"),
         ("เพชร", 2.5, "100 คน", "1 ล้าน"), ("มงกุฎ", 3, "200 คน", "2.5 ล้าน"), ("รอยัล", 4, "350 คน", "5 ล้าน"), ("ตำนาน", 5, "500 คน", "10 ล้าน")]
page("rank", "ยศสมาชิก คูณค่าแนะนำ", "ใช้กับค่าแนะนำสินค้า 5 ชั้น (หน้า 6) เท่านั้น",
     f'<div class="card"><h2>ตัวอย่าง: เพื่อนชั้น 1 ซื้อ 100 PV (ปกติได้ 5 บาท)</h2>{table(["ยศ", "แนะนำตรง", "ยอดขาย (บาท)", "ตัวคูณ", "ได้"], [(f"<strong>{n}</strong>", r, s, f"×{m:g}", f"<b>{b(5 * m)}</b>") for n, m, r, s in ranks])}</div>'
     '<div class="card navy"><h2>อ่านก่อนวางแผน</h2><ul><li>ตารางแสดงเงื่อนไขหลัก ยศสูงยังดูคะแนน ยอดทีม และจำนวนสมาชิกที่ใช้งานอยู่ด้วย</li><li>ค่าแนะนำรวมทุกชั้นต่อออเดอร์ไม่เกิน 50% ของ PV ถ้าเกิน ระบบลดลงตามสัดส่วน</li><li>เงินโบนัสเลื่อนยศและโบนัสยศรายเดือน ยังไม่เปิดจ่าย</li></ul></div>', SP)

# ---------- 8 แบ่ง GP ----------
page("gp-split", "GP 1 ก้อน แบ่งอย่างไร", "แพลตฟอร์มขอค่าบริหารระบบ 30% อีก 70% กลับสู่ชุมชน" if ZONE else "ครึ่งหนึ่งแบ่งกลับให้สายงานนักธุรกิจ 20 ชั้น",
     f'<div class="card"><div class="bar"><div style="width:{SYS_GP}%;background:#5b6b8c">{SYS_GP}%</div>{zone('<div style="width:20%;background:#b87d14">20%</div>')}<div style="width:50%;background:#d95f0a">50%</div></div>'
     f'<div class="row m c" style="margin-top:10px;gap:0"><div style="flex:{SYS_GP / 10:g}">{SYS_NAME}</div>{zone('<div style="flex:2">คีย์แมน</div>')}<div style="flex:5">นักธุรกิจ 20 ชั้น</div></div></div>'
     f'<div class="card"><h2>ตัวอย่าง: ร้านตลาดไทยพร้อม สินค้า {goods} บาท GP {GP_FRESH}%</h2>{table(["ส่วน", "คิดจาก GP " + b(gp) + " บาท", "ได้รับ"], [(SYS_NAME, f"{SYS_GP}%", b(gp * SYS_GP / 100) + " บาท")] + zone([("<strong>คีย์แมนที่ดูแลเขตของร้าน</strong>", f"{KEYMEN}%", f"<b>{b(gp * .2)}</b> บาท")]) + [("<strong>นักธุรกิจ 20 ชั้น (รวม)</strong>", f"{TREE}%", f"<b>{b(gp * .5)}</b> บาท"), ("รวม", "100%", b(gp) + " บาท")], True)}<div class="m" style="margin-top:8px">ลูกค้าเห็นราคา {b(goods + gp)} บาท · ร้านยังได้ {goods} บาทเต็ม</div></div>'
     f'<div class="card"><h2>ยอดซื้อมากขึ้น ก้อนก็ใหญ่ขึ้น</h2>{table(["ยอดขายราคาร้าน", f"GP {GP_FRESH}%"] + zone(["คีย์แมน 20%"]) + ["นักธุรกิจ 50%"], [(b(s), b(s * .1)) + zone((b(s * .02),)) + (b(s * .05),) for s in (1000, 10000, 100000)])}</div>'
     f'<div class="card navy"><h2>เริ่มแบ่งเมื่อไร</h2><ul><li>เดือนแรกของร้านเปิดใหม่ GP 0% ร้านนั้น <strong>ยังไม่มี GP ให้แบ่ง</strong> มีเฉพาะส่วนค่าส่ง</li><li>พ้นเดือนแรก ตลาดไทยพร้อมเก็บ {GP_FRESH}% ร้าน e-commerce {GP_RANGE} ตามแพ็กเกจ</li><li>ออเดอร์ที่แพลตฟอร์มออกแคชแบ็กหรือคูปองให้ หักส่วนนั้นจาก GP ก่อน แล้วค่อยแบ่ง</li></ul></div>', WAIT, dense=True)

# ---------- 9 20 ชั้น ----------
pool = 1000 * TREE / 100
lv = [pool * w / 100 for w in MGMT]
assert abs(sum(lv) - pool) < .001


def half(a, z):
    return table(["ชั้น", "ส่วนแบ่ง", "ได้ (บาท)"], [(str(i + 1), f"{MGMT[i]}%", f"<b>{b(lv[i])}</b>") for i in range(a, z)])


page("business", "นักธุรกิจ: ส่วนแบ่ง 20 ชั้น", f"ได้จาก 50% ของ GP และ {FEE_TREE} ของค่าส่งที่ทีมซื้อ",
     f'<div class="card" style="padding-top:18px"><h2>ตัวอย่าง: คนในทีมสร้าง GP รวม 1,000 บาท → แบ่ง {b(pool)} บาท</h2><div class="row" style="gap:44px"><div class="tight">{half(0, 10)}</div><div class="tight">{half(10, 20)}</div></div></div>'
     f'<div class="row"><div class="card"><h2>บิลเดียว</h2>ร้านตลาดไทยพร้อมขายของ 200 บาท<br>GP {GP_FRESH}% = 20 บาท<br>คุณอยู่ชั้น 1 ได้ <strong>{b(10 * .16)} บาท</strong><br>คุณอยู่ชั้น 2 ได้ <strong>{b(10 * .11)} บาท</strong><br>ถ้าส่ง 4 กม. บวกเพิ่มจากค่าส่ง<br>ชั้น 1 ได้อีก <strong>{b(s4[3] * .16)} บาท</strong></div>'
     '<div class="card navy"><h2>เงื่อนไข</h2><ul><li>อัปเกรดเป็นนักธุรกิจ ฟรี</li><li>ชั้น 1 คือนักธุรกิจคนแรกเหนือผู้ซื้อ</li><li>ชั้นที่ไม่มีคน เงินเข้ากองกลาง</li><li>ส่วนจากค่าส่งดูหน้า 5</li></ul></div></div>', MIX, "plan-business")

# ---------- 10 คีย์แมน ----------
def keyman(sales):
    return sales * GP_FRESH / 100 * KEYMEN / 100


# ตัวอย่างกองคีย์แมน: อำเภอ, คนดูแล, ออเดอร์ต่อเดือน (บิลละ goods บาท) · ทุกเขตรวมกันต้องเท่ากับทั้งกอง
POOL = [("อ.สารภี", "คุณ", 3000), ("อ.หางดง", "คนดูแล อ.หางดง", 2100), ("อ.แม่ริม", "คนดูแล อ.แม่ริม", 900)]
pool_od = sum(n for _, _, n in POOL)
pool_all = keyman(pool_od * goods)
assert abs(pool_all - sum(keyman(n * goods) for _, _, n in POOL)) < .001
page("keyman", "คีย์แมน / ผู้จัดการเขต", "ออเดอร์ในเขตมาก ส่วนแบ่งก็มาก ไม่หารจำนวนคีย์แมน",
     f'<div class="card navy"><div class="eq"><i>GP ของร้านในเขตคุณ</i> × <i>{KEYMEN}%</i> = <em>ของคุณทั้งก้อน</em></div><div class="m c" style="margin-top:8px">บวกอีก {FEE_KEYMEN} ของค่าส่งทุกงานที่ไรเดอร์ไปรับของในเขตคุณ เช่น ค่าส่ง {b(f4)} บาท ได้ {b(s4[2])} บาท</div></div>'
     f'<div class="card"><h2>ตัวอย่าง 1 เดือน: กองคีย์แมนแบ่งอย่างไร</h2>{table(["ร้านในอำเภอ", "คนที่ได้", "ออเดอร์", f"× {b(keyman(goods))} บาท"], [(d, "<strong>คุณ</strong>" if w == "คุณ" else w, b(n), f"<b>{b(keyman(n * goods))}</b>") for d, w, n in POOL] + [("รวมทั้งกอง", "", b(pool_od), b(pool_all) + " บาท")], True)}'
     f'<div class="m" style="margin-top:8px">ร้านตลาดไทยพร้อม บิล {goods} บาท GP {GP_FRESH}% = {b(goods * GP_FRESH / 100)} บาท คีย์แมนได้ {KEYMEN}% = {b(keyman(goods))} บาทต่อออเดอร์ (ไม่รวมค่าส่ง)<br>ตัวอย่างการคำนวณ ไม่ใช่การรับประกันรายได้</div></div>'
     '<div class="card" style="border:2.5px solid #d95f0a"><h2>มีคีย์แมนเพิ่ม คุณได้น้อยลงไหม</h2><strong>ไม่ลด</strong> ไม่ได้นำกองไปหารจำนวนคน คนใหม่ได้จากออเดอร์ในอำเภอของเขาเท่านั้น</div>'
     '<div class="card"><h2>เงื่อนไข</h2><ul><li>ดูเขตจากแผนที่ผู้จัดการเขต 1 อำเภอมีผู้ดูแล 1 คน</li><li>ทีมบริหารต้องอนุมัติก่อน จองเขตเองอย่างเดียวยังไม่ได้เงิน</li><li>นับจากที่ตั้งร้าน ไม่ใช่ที่อยู่ลูกค้า</li><li>นับคนที่ดูแลเขตอยู่ในวันที่ลูกค้าสั่งซื้อ</li><li>อำเภอที่ยังไม่มีผู้ดูแล ส่วนนี้เข้ากองกลาง</li><li>ร้านที่ยังอยู่ในเดือนแรก (GP 0%) ได้เฉพาะส่วนจากค่าส่ง</li></ul></div>', MIX, dense=True)
if not ZONE:
    pages.pop()                                        # หน้าคีย์แมนมีเฉพาะฉบับคีย์แมน

# ---------- 11 ดูดวง ----------
F1, F2, FMIN = FORTUNE
page("fortune", "แนะนำเพื่อนดูดวง", "แม่หมอจันทรา: เพื่อนจ่ายบิล คุณได้ค่าแนะนำ",
     f'<div class="card"><h2>อัตราต่อ 1 บิล ทุกช่องทาง</h2>{table(["ยอดบิล", "ผู้แนะนำตรง", "ชั้นที่ 2"], [(f"{FMIN} บาทขึ้นไป", f"<b>{F1}</b> บาท", f"<b>{F2}</b> บาท"), (f"ต่ำกว่า {FMIN} บาท", "–", "–")])}<div class="m" style="margin-top:8px">ใช้อัตราเดียวกันทั้งแชตและเว็บจันทรา ได้เท่ากันทุกบิล ไม่ว่าบิลจะใหญ่แค่ไหน</div></div>'
     f'<div class="card"><h2>ตัวอย่าง</h2>{table(["เหตุการณ์", "วิธีคิด", "คุณได้"], [("เพื่อน 3 คน ดูเซลติกครอส 99 บาท", f"3 × {F1}", f"<b>{3 * F1}</b>"), ("เพื่อน 1 คน จ่ายบนเว็บจันทรา 200 บาท", f"1 × {F1}", f"<b>{F1}</b>"), ("เพื่อนของเพื่อน 5 คน ดูเซลติกครอส", f"5 × {F2}", f"<b>{5 * F2}</b>"), ("เพื่อน 4 คน ดูเชิงลึก 39 บาท", f"ต่ำกว่า {FMIN}", "<b>0</b>"), ("รวม", "", f"{3 * F1 + F1 + 5 * F2} บาท")], True)}</div>'
     '<div class="card navy"><h2>เงื่อนไข</h2><ul><li>คุณต้องเคยมีบิลดูดวงที่จ่ายเงินแล้วอย่างน้อย 1 ครั้ง (ครั้งเดียวพอ)</li><li>เพื่อนต้องเข้ามาผ่านลิงก์ของคุณ และจ่ายครบราคา</li><li>บิลที่ยกเลิกหรือคืนเงิน ไม่ได้ค่าแนะนำ</li></ul></div>', OK)

# ---------- 12 ไลฟ์/บริการ ----------
page("creator", "ไลฟ์ ของขวัญ และงานบริการ", "รายได้จากผู้ชมและลูกค้าที่จ่ายให้คุณโดยตรง",
     f'<div class="card"><h2>ทิปและของขวัญ</h2>{table(["ประเภท", "ผู้รับได้", "ตัวอย่างส่งมา 100"], [("ทิปเป็นเงิน (ร้าน / ไรเดอร์)", "100%", "<b>100</b> บาท"), ("สติ๊กเกอร์", "80%", "<b>80</b> บาท"), ("ของขวัญและทิปในไลฟ์", "80%", "<b>80</b> บาท"), ("ของแต่งเกียรติยศ", "0%", "ได้ป้าย ไม่ใช่เงิน")])}<div class="m" style="margin-top:8px">ทิปขั้นต่ำ 10 บาท · ให้ทิปออเดอร์ได้ภายใน 7 วันหลังส่ง</div></div>'
     f'<div class="card"><h2>ช่างและผู้ให้บริการ เลือกรับค่างานได้ 2 แบบ</h2>{table(["ค่างานที่ตกลงกัน", "รับตรงจากลูกค้า", "ลูกค้าจ่ายผ่านระบบ"], [(b(x), f"<b>{b(x)}</b>", f"<b>{b(x * (100 - JOB_GP) / 100)}</b>") for x in (500, 1000, 3000)])}<div class="m" style="margin-top:8px">ตกลงราคากับลูกค้าเอง · จ่ายผ่านระบบ พักเงินไว้จนงานเสร็จ แล้วหักค่า GP {JOB_GP}% จากค่างาน<br>ค่าเรียก {CALL_FEE} บาทต่อครั้ง ลูกค้าจ่ายแยกจากค่างาน</div></div>'
     f'<div class="card navy"><h2>ตัวอย่างรวม</h2>ไลฟ์ได้ของขวัญ 500 บาท → {b(400)} บาท และรับงานช่าง 1,000 บาทแบบรับตรง → {b(1000)} บาท<div class="big" style="margin-top:8px">รวม {b(1400)} บาท</div></div>', OK)

# ---------- 13 ถอนเงิน ----------
xs = [500, 1000, 5000]
page("withdraw", "ถอนเงิน ได้เข้าบัญชีเท่าไร", "เงินแยก 4 กระเป๋าตามที่มา กดถอนแล้วโอนเข้าธนาคารตามรอบ",
     f'<div class="card why"><h2>รอบโอนและค่าธรรมเนียม</h2>{table(["กระเป๋า", "โอนเมื่อไร", "ค่าธรรมเนียม"], [("<strong>ส่วนตัว</strong>", PAYOUT["general"], f"ตั้งแต่ {b(WD_FREE)} บาท เสีย {WD_FEE} ต่ำกว่านั้นฟรี"), ("<strong>ไรเดอร์</strong>", PAYOUT["rider"], "ฟรี"), ("<strong>ร้านทั้ง 2 แบบ</strong>", "อา. อ. พฤ. ส.", "ฟรี")])}</div>'
     f'<div class="card why"><h2>ภาษีคิดตามที่มาของเงิน</h2>{table(["เงินมาจาก", "ภาษี", "เพราะอะไร"], [("<strong>รายได้ทั่วไป</strong>", f"<b>{TAX['general']}%</b>", "ค่าแนะนำ ปันผล ขายของตลาดไทยพร้อม และอื่น ๆ"), ("<strong>ไรเดอร์ส่งของ</strong>", f"<b>{TAX['rider']}%</b>", "ค่าส่ง ทิป และโบนัส อัตราเดียวกับรายได้ทั่วไป"), ("<strong>e-commerce ไม่จด VAT</strong>", f"<b>{TAX['shop_novat']}%</b>", "ไม่คิด VAT กับลูกค้า หักตอนถอนแทน"), ("<strong>e-commerce จด VAT</strong>", f"<b>{TAX['shop']}%</b>", "VAT รวมในราคาขายแล้ว ร้านยื่นภาษีเอง"), ("<strong>เงินเติมเอง / ได้คืน</strong>", f"<b>{TAX['own']}%</b>", "ไม่ใช่รายได้")])}</div>'
     f'<div class="card"><h2>ถอน 1 ครั้ง เข้าบัญชีเท่าไร (บาท)</h2>{table(["ถอน", "ส่วนตัว", "ไรเดอร์", f"ร้านที่ภาษี {TAX['fresh']}%", "ร้านจด VAT"], [(b(x),) + tuple(f"<b>{b(withdraw(x, w)[2])}</b>" for w in ("general", "rider", "fresh", "shop")) for x in xs])}</div>'
     '<div class="card navy"><h2>ก่อนถอน</h2><ul><li>ขั้นต่ำ 100 สูงสุด 100,000 บาทต่อครั้ง ส่งคำขอก่อนเที่ยงคืนวันก่อนโอน</li><li>โอนข้ามกระเป๋าของตัวเองไม่ได้ แต่ละกระเป๋าตั้งบัญชีรับเงินได้</li><li>ยืนยันตัวตนและบัญชีธนาคารของตัวเองก่อน ทีมงานตรวจทุกรายการ</li></ul></div>', OK, dense=True)

# ---------- 14 สถานะ ----------
page("status", "อะไรจ่ายแล้ว อะไรยังไม่จ่าย", "สถานะจริงในระบบ ณ 26 ธันวาคม 2569",
     f'<div class="card"><h2>{OK}</h2><ul><li>รายได้ร้านค้า ไรเดอร์ ทิป ของขวัญ และงานบริการ</li><li>ค่าแนะนำดูดวง</li><li>ค่าแนะนำสินค้า 5 ชั้น เฉพาะสินค้าที่ร้านตั้ง PV ไว้</li><li>ส่วนแบ่งจากค่าส่ง: นักธุรกิจ 20 ชั้น {FEE_TREE}{zone(f" · คีย์แมน {FEE_KEYMEN}")}</li></ul></div>'
     f'<div class="card"><h2>{WAIT}</h2><ul><li>ส่วนแบ่งนักธุรกิจ 20 ชั้น (50% ของ GP)</li>{zone("<li>ส่วนแบ่งคีย์แมน (20% ของ GP เฉพาะร้านในเขตที่ดูแล)</li>")}<li>{GP_RULE}</li></ul></div>'
     f'<div class="card"><h2>{OFF}</h2><ul><li>ค่าแนะนำพิเศษจากออเดอร์แรกของเพื่อน</li><li>โบนัสเลื่อนยศ โบนัสยศรายเดือน และโบนัสกองกลาง (Pool)</li><li>แผนสองขา (Binary) และเงินคืนลูกค้า (Cashback)</li><li>ค่าแนะนำสินค้า Lazada: รอยืนยันว่า Lazada จ่ายค่าคอมจริงก่อน</li></ul></div>'
     '<div class="card navy"><h2>ข้อควรทราบ</h2>ตัวอย่างทุกหน้าแสดงวิธีคิด ไม่ใช่การรับประกันรายได้ รายได้จริงขึ้นกับยอดซื้อขายจริง อัตราอาจเปลี่ยนตามประกาศของบริษัท</div>')

CSS += "main.dense{gap:12px;padding:12px 0}.dense .card{padding:16px 28px}.dense td,.dense th{padding:4px 10px}.dense td b{font-size:26px}.dense h2{margin-bottom:5px}.dense li{padding:3px 0 3px 34px}.dense li:before{top:16px}.sm .art{height:206px}"
CSS += ".why td:last-child,.why th:last-child{text-align:left;padding-left:34px}.why td:nth-child(2){white-space:nowrap}.tight td{padding:4px 10px}.tight td b{font-size:25px}.tight th{padding:4px 10px}"


def html(i, slug, head, body):
    return (f'<!doctype html><meta charset="utf-8"><style>{CSS}</style><div class="pg"><div class="top"><img src="{IMG}/brand/thaiprompt-logo-light.png">'
            f'<span class="no">แผนรายได้ · หน้า {i}/{len(pages)}</span></div>{head}<main{" class=dense" if slug in DENSE else ""}>{body}</main>'
            '<footer><span>รายได้มาจากการซื้อขายจริงเท่านั้น · ไม่รับประกันรายได้<br>อัตรา ณ 29 ธ.ค. 2569 อาจเปลี่ยนตามประกาศ</span><b>thaiprompt.online · LINE @471wvwud</b></footer></div>')


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    for f in OUT.glob("[01][0-9]-*.png"):               # เลขหน้าของสองฉบับไม่เท่ากัน ลบของเก่ากันปน
        f.unlink()
    if not ZONE:                                        # ฉบับแจกทั่วไปต้องไม่มีคำว่าคีย์แมนหรือผู้จัดการเขตแม้แต่ที่เดียว
        leak = [s for s, h, x in pages for w in ("คีย์แมน", "ผู้จัดการเขต", "CEO") if w in h + x]
        assert not leak, leak
    files, bad = [], []
    tmp = OUT / "_page.html"
    with sync_playwright() as p:
        br = p.chromium.launch(channel="chrome")
        pg = br.new_page(viewport={"width": 1080, "height": 1528}, device_scale_factor=2)
        for i, (slug, head, body) in enumerate(pages, 1):
            tmp.write_text(html(i, slug, head, body), encoding="utf-8")
            pg.goto(tmp.as_uri())
            pg.evaluate("document.fonts.ready")
            # ตรวจล้น: เนื้อหาสูงเกินพื้นที่ / ตารางกว้างเกินการ์ด / รูปไม่โหลด
            r = pg.evaluate("""()=>{const m=document.querySelector('main'),k=[...m.children],free=m.clientHeight-(k.at(-1).getBoundingClientRect().bottom-k[0].getBoundingClientRect().top);
              const wide=[...document.querySelectorAll('.card,h1,.eq')].filter(e=>e.scrollWidth>e.clientWidth+1).length;
              const img=[...document.images].filter(x=>!x.naturalWidth).length;return {over:m.scrollHeight-m.clientHeight,free:Math.round(free),wide,img}}""")
            print(f"{i:02d} {slug:10s} {r}")
            if r["over"] > 1 or r["free"] < 20 or r["wide"] or r["img"]:
                bad.append(slug)
            f = OUT / f"{i:02d}-{slug}.png"
            pg.screenshot(path=str(f))
            files.append(f)
        br.close()
    tmp.unlink()
    ims = [Image.open(f).convert("RGB") for f in files]
    ims[0].save(OUT / "thaiprompt-income-plans.pdf", save_all=True, append_images=ims[1:], resolution=200, quality=92)
    print("OVERFLOW:", bad or "none")


if __name__ == "__main__":
    main()
