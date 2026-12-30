# ป้ายไวนิลหน้าร้าน "ร้านนี้เข้าร่วมกับ Thai Prompt"

เจ้าของสั่ง 30 ธ.ค. 2569: ป้ายแขวนหน้าร้านที่เข้าร่วม ยาว 1 · 2 · 3 เมตร

| ขนาด (กว้าง × สูง) | บนป้าย | ไฟล์ JPG |
|---|---|---|
| 100 × 50 ซม. | น้องพร้อม · โลโก้ · QR · ไรเดอร์ | 4725 × 2363 px (120 dpi) |
| 200 × 80 ซม. | น้องพร้อม · โลโก้ · QR · ไรเดอร์ | 7874 × 3150 px (100 dpi) |
| 300 × 100 ซม. | น้องพร้อม · โลโก้ · QR · ไรเดอร์ | 8504 × 2835 px (72 dpi) |

## สร้างไฟล์

```powershell
python docs/promo/vinyl-partner-shop/build.py
```

ป้ายของร้านใดร้านหนึ่ง (ชื่อร้านบนป้าย + QR ไปหน้าร้านนั้น):

```powershell
python docs/promo/vinyl-partner-shop/build.py --name "ชื่อร้าน" --url "https://thaiprompt.online/store/slug-ของร้าน"
```

ร้าน e-commerce = `/store/{slug}` · ร้านตลาดไทยพร้อม = `/taladsod/seller/{id}`
ไฟล์ออกที่ `out/` (ใส่ชื่อร้าน = `out/ชื่อร้าน/`) ไม่เข้า git · ต้องมี Google Chrome, `playwright`, `qrcode`, `Pillow`

## ส่งร้านพิมพ์

- ส่ง `.pdf` (ขนาดจริง ตัวหนังสือและ QR เป็นเวกเตอร์) หรือ `.jpg` ถ้าร้านรับแค่รูป · พิมพ์ 100% ห้ามยืดให้พอดีแผ่น
- ไฟล์เป็นสี RGB ให้ร้านพิมพ์แปลงเป็น CMYK และลองพิมพ์ชิ้นเล็กดูสีกรมท่าก่อนพิมพ์จำนวนมาก
- ตาไก่ใส่ที่มุมและตามขอบ ห่างขอบราว 2 ซม. · ถ้าร้านจะพับขอบ ให้พับจากส่วนที่เผื่อเพิ่มเอง ไม่พับเนื้อภาพ
- ภาพคนในป้าย 3 เมตรละเอียดราว 40 dpi เหมาะกับการมองระยะ 2 เมตรขึ้นไป

## ที่มาของภาพ

- ซ้ายคือน้องพร้อมแบบคนจริง (เจ้าของสั่ง 30 ธ.ค. 2569) `art/nongprom.png` สร้างด้วย ChatGPT ใช้หน้าเดียวกับใน MV ไทยพร้อม (ภาพ AI ไม่ใช่คนจริง) · ท่าและชุดอิงมาสคอตในเว็บ `public/images/nova/mascot/present.webp`
- `art/rider.png` สร้างด้วย ChatGPT (ใช้ `docs/rider-uniform/originals/turnaround.png` เป็นแบบชุด)
- `assets.py` ตัดขอบสีหลุดของไรเดอร์ออก · น้องพร้อมไม่แต่งขอบ เพราะผมเส้นบางจะกลายเป็นเหลี่ยม
- `art/logo-*.svg` แปลงจาก `public/images/brand/thaiprompt-logo-light.png` — เปลี่ยนโลโก้เมื่อไรให้รัน `python docs/promo/vinyl-partner-shop/assets.py` ใหม่
- ลายกนก `docs/promo/brochures/img/brand-kanok-gold.webp` · ฟอนต์ Anuphan จาก `thaiprompt/assets/fonts`
