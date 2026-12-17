# ยูนิฟอร์มไรเดอร์ Thai Prompt — รุ่น "กรมท่าเปลวทอง"

ร่างแนวคิดยูนิฟอร์มไรเดอร์ และพิมพ์เขียวตัดชุด (tech pack) สำหรับส่งร้านตัดเย็บ · ฉบับ 1 · 16 ธ.ค. 2569

## ไฟล์ในโฟลเดอร์นี้

| ไฟล์ | ใช้ทำอะไร |
|------|-----------|
| `rider-uniform-techpack.pdf` | พิมพ์เขียว 8 หน้า A4 แนวนอน — ส่งให้ร้านตัดเย็บไฟล์นี้ |
| `originals/turnaround.png` | ภาพแนวคิด ด้านหน้า ด้านข้าง ด้านหลัง (1672×941) |
| `originals/accessories.png` | หมวกกันน็อก กล่องส่งของ โปโลหน้าร้อน เสื้อกันฝน |
| `originals/street.png` | ภาพไรเดอร์ขี่รถในถนนกรุงเทพฯ ตอนพลบค่ำ |
| `site/index.html` | หน้า design sheet (ต้นฉบับของ artifact) |
| `site/techpack.html` | ต้นฉบับพิมพ์เขียว ใช้สร้าง PDF ใหม่เมื่อแก้ไข |

ภาพแนวคิดทั้งหมดสร้างด้วย ChatGPT · ภาพลายเส้นในพิมพ์เขียวคือแบบที่ใช้ตัดจริง

## สีหลัก (จาก `thaiprompt/theme/tokens.ts`)

กรมท่า `#0C1A33` · กรมท่ากลาง `#10223F` · ทอง `#CFA349` · ทองอ่อน `#E4C06B` · งาช้าง `#FDF9EE`

## ยังต้องทำก่อนสั่งผลิต

- ทำโลโก้ T เป็นไฟล์เวกเตอร์ (AI/SVG/PDF) — ตอนนี้มีแค่ `public/images/brand/thaiprompt-mark.png` (512 px)
- ให้ร้านตัดตัวอย่างไซส์ M 1 ชุด ลองใส่และอนุมัติก่อนผลิตจริง (ตารางไซส์เป็นค่าตั้งต้น)

## สร้าง PDF ใหม่หลังแก้ `site/techpack.html`

```powershell
& "C:\Program Files\Google\Chrome\Application\chrome.exe" --headless=new --disable-gpu --no-pdf-header-footer --virtual-time-budget=8000 --print-to-pdf="$PWD\rider-uniform-techpack.pdf" "file:///$($PWD -replace '\\','/')/site/techpack.html"
```

ต้องได้ 8 หน้าพอดี ถ้าล้นให้ลดความสูงภาพลายเส้นใน `@media print`
