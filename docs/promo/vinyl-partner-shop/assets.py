"""เตรียมวัตถุดิบของป้ายไวนิลร้านร่วมไทยพร้อม (รันครั้งเดียว หรือเมื่อเปลี่ยนภาพต้นฉบับ)

python docs/promo/vinyl-partner-shop/assets.py
  art/rider.png, art/nongprom.png (จาก ChatGPT พื้นโปร่ง) → art/*-clean.png  ตัดจุดสีหลุดและขอบฟุ้ง
  public/images/brand/thaiprompt-logo-light.png       → art/logo-dark.svg / logo-light.svg  โลโก้เวกเตอร์ ขยายกี่เมตรก็คม
"""
from pathlib import Path

import cv2
import numpy as np
from PIL import Image

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
ART = HERE / "art"


SOFT = ("nongprom",)      # ผมเส้นบาง/ลูกไม้: ต้นฉบับขอบสะอาดอยู่แล้ว ถ้าแต่งขอบจะกลายเป็นเหลี่ยม


def save_cropped(a, name):
    out = Image.fromarray(a)
    out = out.crop(out.getchannel("A").point(lambda v: 255 if v > 8 else 0).getbbox())
    out.save(ART / f"{name}-clean.png", optimize=True)
    print(name, out.size)


def clean_cutout(name):
    """ChatGPT ทิ้งพิกเซลสีเพี้ยนไว้ตามขอบกึ่งโปร่ง — บนไวนิลพื้นเข้มจะเห็นเป็นขอบแดง/เหลือง"""
    a = np.array(Image.open(ART / f"{name}.png").convert("RGBA"))
    if name in SOFT:
        return save_cropped(a, name)
    alpha = a[..., 3].astype(np.float32)
    # เก็บเฉพาะก้อนใหญ่สุด ตัดจุดลอย
    n, lab, stats, _ = cv2.connectedComponentsWithStats((alpha > 40).astype(np.uint8), 8)
    main = 1 + int(np.argmax(stats[1:, cv2.CC_STAT_AREA]))
    keep = cv2.dilate((lab == main).astype(np.uint8), np.ones((3, 3), np.uint8)) > 0
    alpha = np.where(keep, np.clip((alpha - 32) * 255 / 200, 0, 255), 0)
    # สีของพิกเซลขอบ = สีของพิกเซลทึบที่ใกล้ที่สุด (ด้านในตัวคน)
    solid = cv2.erode((alpha >= 250).astype(np.uint8), np.ones((5, 5), np.uint8))
    _, labels = cv2.distanceTransformWithLabels((solid == 0).astype(np.uint8), cv2.DIST_L2, 5,
                                                labelType=cv2.DIST_LABEL_PIXEL)
    ys, xs = np.nonzero(solid)
    idx = np.zeros(labels.max() + 1, dtype=np.int64)
    idx[labels[ys, xs]] = np.arange(len(ys))
    nearest = a[ys[idx[labels]], xs[idx[labels]], :3]
    edge = (solid == 0)[..., None]
    a[..., :3] = np.where(edge, nearest, a[..., :3])
    a[..., 3] = alpha.astype(np.uint8)
    save_cropped(a, name)


def trace(mask, scale=8):
    """มาสก์ (0-255) → path SVG ขอบเรียบ หน่วยเป็นพิกเซลของโลโก้ต้นฉบับ"""
    big = cv2.resize(mask, None, fx=scale, fy=scale, interpolation=cv2.INTER_CUBIC)
    big = cv2.GaussianBlur(big, (0, 0), scale * 0.45)
    _, b = cv2.threshold(big, 127, 255, cv2.THRESH_BINARY)
    cs, _ = cv2.findContours(b, cv2.RETR_CCOMP, cv2.CHAIN_APPROX_NONE)
    return "".join(curve(cv2.approxPolyDP(c, 2.0, True)[:, 0] / scale)
                   for c in cs if cv2.contourArea(c) >= (scale * 2) ** 2)


def curve(p):
    """จุดรูปหลายเหลี่ยม → เส้นโค้งเบซิเยร์เรียบ โดยคงมุมแหลมไว้ (หักเกิน 35°)"""
    n = len(p)
    u = lambda v: v / (np.linalg.norm(v) or 1)
    tan = [None if np.dot(u(p[i] - p[i - 1]), u(p[(i + 1) % n] - p[i])) < 0.82 else u(p[(i + 1) % n] - p[i - 1])
           for i in range(n)]
    d = [f"M{p[0][0]:.2f} {p[0][1]:.2f}"]
    for i in range(n):
        a, b = p[i], p[(i + 1) % n]
        k = np.linalg.norm(b - a) / 3
        c1 = a if tan[i] is None else a + tan[i] * k
        c2 = b if tan[(i + 1) % n] is None else b - tan[(i + 1) % n] * k
        d.append("C" + " ".join(f"{x:.2f} {y:.2f}" for x, y in (c1, c2, b)))
    return "".join(d) + "Z"


def logo():
    a = np.array(Image.open(ROOT / "public/images/brand/thaiprompt-logo-light.png").convert("RGBA")).astype(np.int16)
    al = a[..., 3].astype(np.uint8)
    gold = (a[..., 0] - a[..., 2]) > 60          # ทอง = แดงมากกว่าน้ำเงินชัด · ที่เหลือคือตัวหนังสือกรมท่า
    navy_grow = cv2.dilate((~gold & (al > 128)).astype(np.uint8), np.ones((3, 3), np.uint8)) > 0
    gold_grow = cv2.dilate((gold & (al > 128)).astype(np.uint8), np.ones((3, 3), np.uint8)) > 0
    g_mask = np.where(gold_grow & ~(navy_grow & ~gold), al, 0).astype(np.uint8)
    n_mask = np.where(navy_grow & ~(gold_grow & gold), al, 0).astype(np.uint8)
    mark, word = g_mask.copy(), g_mask.copy()
    mark[:, 161:] = 0                            # ตรา T กว้างถึง x=157 แล้วเว้นช่องก่อนคำว่า Thai
    word[:, :161] = 0
    n_mask[:, :161] = 0
    paths = trace(mark), trace(word), trace(n_mask)
    for tone, ink in (("dark", "#FFF8E8"), ("light", "#0C1A33")):
        svg = (
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 175"><defs>'
            '<linearGradient id="m" gradientUnits="userSpaceOnUse" x1="30" y1="20" x2="120" y2="175">'
            '<stop offset="0" stop-color="#FBD779"/><stop offset=".5" stop-color="#E2B04C"/><stop offset="1" stop-color="#C08527"/></linearGradient>'
            '<linearGradient id="w" gradientUnits="userSpaceOnUse" x1="0" y1="50" x2="0" y2="130">'
            '<stop offset="0" stop-color="#EDB94A"/><stop offset="1" stop-color="#C98C28"/></linearGradient></defs>'
            f'<path fill="url(#m)" fill-rule="evenodd" d="{paths[0]}"/>'
            f'<path fill="url(#w)" fill-rule="evenodd" d="{paths[1]}"/>'
            f'<path fill="{ink}" fill-rule="evenodd" d="{paths[2]}"/></svg>'
        )
        (ART / f"logo-{tone}.svg").write_text(svg, encoding="utf-8")
    print("logo svg", [len(p) for p in paths])


if __name__ == "__main__":
    for n in ("rider", "nongprom"):
        clean_cutout(n)
    logo()
