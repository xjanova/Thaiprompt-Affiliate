# แชท + โทรระหว่างออเดอร์ — ตั้งค่า Cloudflare (R2 + TURN)

> ระบบใช้งานได้ทันทีโดยไม่ต้องตั้งอะไร: รูป/ข้อความเสียงจะเก็บในเครื่อง (`storage/app/order-chat`, ไม่อยู่ใต้ public)
> และการโทรใช้ STUN สาธารณะอย่างเดียว ซึ่งโทรติดได้ในเน็ตบ้าน/Wi-Fi ส่วนใหญ่
> แต่บนเน็ตมือถือบางเครือข่าย (CGNAT/symmetric NAT) สายอาจต่อไม่ติด — ตรงนี้ต้องใช้ TURN

## 1. R2 — เก็บรูปและข้อความเสียงในแชท

1. Cloudflare Dashboard → **R2 Object Storage** → **Create bucket**
   - ตั้งชื่อเช่น `thaiprompt-order-chat`
   - **ห้ามเปิด Public access / ห้ามผูก custom domain** — ไฟล์ในแชทเปิดได้ผ่านลิงก์ลงชื่ออายุ 60 นาทีเท่านั้น
   - ห้ามใช้ bucket เสียงดูดวงร่วม เพราะ bucket นั้นเปิดสาธารณะ
2. R2 → **Manage R2 API Tokens** → **Create API token**
   - Permission: **Object Read & Write**
   - ระบุ bucket: เลือกเฉพาะ `thaiprompt-order-chat`
   - เก็บ **Access Key ID** และ **Secret Access Key** (Cloudflare แสดง secret ครั้งเดียว)
3. จด **Account ID** (มุมขวาของหน้า R2 overview)
4. ไม่ต้องตั้ง CORS — เซิร์ฟเวอร์เป็นคนอัปโหลด ส่วนผู้ใช้เปิดไฟล์ผ่าน `<img>`/`<audio>` ด้วยลิงก์ลงชื่อ

> จะใช้กุญแจ R2 ชุดเดิมของเสียงดูดวง (`FORTUNE_VOICE_R2_*`) ก็ได้ ถ้าเว้น `ORDER_CHAT_R2_ACCESS_KEY_ID/SECRET` ไว้
> แต่ token ชุดนั้นต้องมีสิทธิ์เขียน bucket ใหม่ด้วย — แนะนำให้แยก token ใหม่ตามข้อ 2 จะปลอดภัยกว่า

## 2. TURN — ช่วยให้โทรติดบนเน็ตมือถือ (ทางสำรอง)

> ทางหลักคือรีเลย์ของเราเอง ดู [order-call-relay-setup.md](order-call-relay-setup.md) · Cloudflare รับช่วงเมื่อรีเลย์ของเราหยุด

1. Cloudflare Dashboard → **Realtime** (เดิมชื่อ Calls) → **TURN Server** → **Create**
   (ชื่อเมนูอาจเปลี่ยนไปจากนี้เล็กน้อย — หาคำว่า "TURN")
2. ตั้งชื่อเช่น `thaiprompt-order-call` แล้วเก็บ **Turn Token ID** และ **API Token**
3. เซิร์ฟเวอร์จะขอ credential อายุสั้นจาก Cloudflare (จำไว้ใช้ซ้ำครึ่งหนึ่งของอายุ) — token จริงไม่ถูกส่งไปที่แอป/เบราว์เซอร์

## 3. ใส่ค่าใน `.env` บน prod

```dotenv
# R2 (เว้น bucket ว่าง = เก็บในเครื่อง)
ORDER_CHAT_MEDIA_DRIVER=auto          # auto | r2 | local
ORDER_CHAT_R2_BUCKET=thaiprompt-order-chat
ORDER_CHAT_R2_ACCOUNT_ID=
ORDER_CHAT_R2_ACCESS_KEY_ID=
ORDER_CHAT_R2_SECRET_ACCESS_KEY=

# TURN ของ Cloudflare (เว้นว่าง = ไม่มีทางสำรอง)
CLOUDFLARE_TURN_KEY_ID=
CLOUDFLARE_TURN_KEY_API_TOKEN=

# ไม่ต้องแก้ ถ้าไม่มีเหตุผลพิเศษ
# ORDER_CALL_STUN_URLS=stun:stun.cloudflare.com:3478,stun:stun.l.google.com:19302
```

แล้วรัน:

```bash
php artisan migrate --force      # ตาราง order_conversations / order_calls ฯลฯ
php artisan config:cache         # ต้องทำทุกครั้งที่แก้ .env
```

เช็คว่า cron ของ Laravel รันอยู่ (`* * * * * php artisan schedule:run`) — ระบบใช้ 2 งาน:
- `order-chat:sweep-calls` ทุกนาที: ตัดสายที่ไม่มีคนรับ/หลุด
- `order-chat:purge-media` ทุกวัน 04:20: ลบรูป/เสียงที่เกินวันเก็บ (ค่าเริ่มต้น 30 วัน)

ปรับสวิตช์ได้ที่ **แอดมิน → เมนูไรเดอร์ → 💬 แชท & โทรระหว่างออเดอร์** (`/admin/order-chat/settings`):
เปิด/ปิดแชท, เปิด/ปิดโทร, วันเก็บไฟล์, นาทีโทรสูงสุด, ชั่วโมงก่อนห้องแชทเป็นอ่านอย่างเดียว

## 4. ประมาณค่าใช้จ่ายต่อเดือน

> ⚠️ ราคาด้านล่างเป็นราคาที่ทราบล่าสุด (ยังไม่ได้เช็คกับหน้าเว็บ Cloudflare ณ วันที่เขียน) — ให้เช็คซ้ำที่
> https://developers.cloudflare.com/r2/pricing/ และ https://developers.cloudflare.com/realtime/turn/ ก่อนตัดสินใจ
> R2 ต้องผูกบัตรกับบัญชีก่อนใช้ แม้จะอยู่ในโควตาฟรี

| รายการ | ราคาที่ใช้คำนวณ | โควตาฟรี/เดือน |
|---|---|---|
| R2 พื้นที่ | ~$0.015 / GB-เดือน | 10 GB |
| R2 Class A (เขียน) | ~$4.50 / ล้านครั้ง | 1 ล้านครั้ง |
| R2 Class B (อ่าน) | ~$0.36 / ล้านครั้ง | 10 ล้านครั้ง |
| R2 egress | ฟรี | — |
| TURN | ~$0.05 / GB ที่ส่งออก | 1,000 GB |

**สมมติฐาน (ระดับปัจจุบัน):** 1,000 ออเดอร์/วัน มีแชท 30% แต่ละห้องส่งรูป 2 รูป (~300 KB หลังย่อ) + เสียง 1 คลิป (~200 KB)
มีการโทร 20% ของออเดอร์ สายละ ~2 นาที และ ~20% ของสายต้องวิ่งผ่าน TURN (ที่เหลือต่อตรงด้วย STUN)
เสียง Opus ~40–60 kbps รวม overhead ≈ 0.4 MB/นาที/ทิศทาง

| | คำนวณ | ต่อเดือน | ค่าใช้จ่าย |
|---|---|---|---|
| R2 พื้นที่ | 300 ห้อง × 0.8 MB × 30 วัน (ลบทิ้งหลัง 30 วัน = คงที่) | ~7 GB | $0 (ในโควตา) |
| R2 เขียน | 900 ไฟล์/วัน | ~27,000 ครั้ง | $0 |
| R2 อ่าน | เปิดดูเฉลี่ย 5 ครั้ง/ไฟล์ | ~135,000 ครั้ง | $0 |
| TURN | 40 สาย × 2 นาที × 0.8 MB | ~2 GB | $0 (ในโควตา) |
| **รวม** | | | **≈ $0 / เดือน** |

**ถ้าโตขึ้น 10 เท่า (10,000 ออเดอร์/วัน):** R2 ~70 GB → (70−10) × $0.015 ≈ **$0.9/เดือน**; การอ่าน/เขียนยังอยู่ในโควตาฟรี;
TURN ~20 GB ยังอยู่ใน 1,000 GB ฟรี → รวม **ราว $1/เดือน**

ค่าใช้จ่ายที่ควรจับตาจริงๆ ไม่ใช่ Cloudflare แต่เป็น **โหลดเซิร์ฟเวอร์เราเอง**: ตอนนี้ realtime ใช้ short polling
(หน้าแชทที่เปิดอยู่ดึงทุก 3 วินาที, ระหว่างโทรทุก 1.5 วินาที — มี ETag ตอบ 304 เมื่อไม่มีอะไรใหม่)
ถ้ามีคนเปิดแชทพร้อมกันหลักร้อยห้องขึ้นไป ควรย้ายไปใช้ Reverb/WebSocket (มี interface `OrderChatRealtime` เตรียมไว้แล้ว)
