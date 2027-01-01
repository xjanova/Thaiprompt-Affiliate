# Admin App API v2 / v3 — สัญญา JSON (ไทยพร้อม แอดมิน)

> สถานะ: v2 ขึ้น `claude/Main` แล้ว · **v3 กำลังพัฒนา** บน branch `feat/admin-app-api-v3` (ดู **หัวข้อ 8 — v3**)
> — เอกสารนี้คือสัญญาที่แอป Flutter ใช้สร้างคู่ขนาน · ข้อความที่ v3 เปลี่ยนความหมายมีป้าย **(v3)** ชี้ไปหัวข้อ 8
> ทุก endpoint อยู่ใต้ `/api/admin/*` (ไฟล์ `routes/admin_api.php`) ต้องมี `Authorization: Bearer <admin token>`
> (token ที่ได้จาก `/api/admin/auth/login` หรือ `/api/admin/auth/pair/claim` — ability `admin`)

## กติการ่วม

- Envelope: `{ "success": bool, "data": any, "message"?: string, "errors"?: object, "error_code"?: string }`
- 401 = ไม่ได้แนบ token / token หมดอายุ · 403 = ไม่ใช่แอดมิน (`error_code: NOT_ADMIN`) หรือไม่มีสิทธิ์ทำรายการนั้น (`error_code: PERMISSION_DENIED`)
- 422 = ข้อมูลไม่ถูกต้อง (`errors` เป็น object ของ Laravel validation)
- เวลาทั้งหมดเป็น ISO-8601 เขตเวลา `+07:00` (Asia/Bangkok)
- เงินทั้งหมดเป็น **บาท (THB) ตัวเลขทศนิยม** เช่น `39.42`
- **list ใหม่ทุกตัว** ส่ง paging แบบแบน:
  `{ "data": { "data": [...], "current_page": 1, "last_page": 3, "per_page": 20, "total": 51 } }`
  (`per_page` รับ 1–100 ค่าเริ่มต้น 20 · `page` เริ่มที่ 1)
- ไม่มี endpoint ไหนคืนความลับ (API key / token) — คีย์ AI แสดงเป็น `key_masked` = `"••••abcd"` (4 ตัวท้ายเท่านั้น)

## ปุ่มจัดการ (ใช้ endpoint เดิม — ไม่มีตรรกะเงินใหม่)

| การกระทำ | Endpoint เดิม |
|---|---|
| ยืนยันว่าจ่ายแล้ว | `POST fortune/readings/{id}/mark-paid` body `{amount?, note?}` — **(v3)** ไม่ส่ง amount = ยอดจริงของบิล (8.7) |
| คืนเงิน / ยกเลิกการอนุมัติ | `POST fortune/readings/{id}/refund` body `{reason?}` — **(v3)** ถอยครบแบบปุ่ม void บนเว็บ (8.6) |
| ยกเลิกบิล | `POST fortune/readings/{id}/cancel` body `{reason?}` |
| ทำนายซ้ำบิลค้าง (**v3 ใหม่**) | `POST fortune/readings/{id}/retry` — เซิร์ฟเวอร์เลือกวิธีกู้เอง (8.5) |
| โอนเงินถอนแล้ว (แนบสลิป) | `POST finance/withdrawals/{id}/complete` multipart `{transfer_slip?, transfer_note?}` (สัญญาเต็ม 8.8) |
| ส่งข้อความหาลูกค้า | `POST chat/send` body `{reading_id, text}` — **(2026-10-06) เริ่ม/ต่อเทคโอเวอร์ให้อัตโนมัติ** (เหลืออย่างน้อย max(30, ค่าที่ตั้ง) นาที) · ส่งไม่ออกและ request นี้เป็นคนเริ่ม = ถอยเทคโอเวอร์คืน |
| เทคโอเวอร์ (หยุดบอท) | `POST chat/takeover` body `{reading_id, minutes?}` — ตั้งเวลาสิ้นสุดใหม่ = ตอนนี้ + minutes (ไม่ส่ง minutes = อย่างน้อย 30 นาที) |
| ต่อเวลาเทคโอเวอร์ (**ใหม่**) | `POST chat/extend` body `{reading_id, minutes}` — บวกเพิ่มจากเวลาสิ้นสุดเดิม (หมดเวลาไปแล้ว = เริ่มใหม่ ตอนนี้ + minutes) |
| คืนงานให้บอท | `POST chat/resume` body `{reading_id, deliver_deferred?}` — ปิดเทคโอเวอร์ **ทุกบิลของลูกค้าคนนั้น** · `deliver_deferred` (bool, ค่าเริ่มต้น `true`) = ให้บอทส่งของที่ลูกค้าจ่ายแล้วซึ่งถูกพักไว้ · `false` = "จัดการเองแล้ว ไม่ต้องส่ง" |

---

## 1. `GET ops/summary` — หน้าแรกของแอป (เรียกครั้งเดียวได้ครบ)

```json
{
  "success": true,
  "data": {
    "queue": {
      "customer_requests": {
        "count": 2,
        "oldest_minutes": 14,
        "preview": [
          {"reading_id": 15001, "customer_name": "สมหญิง", "platform": "line",
           "keyword": "ขอคุยกับแอดมิน", "requested_at": "2026-10-06T13:40:00+07:00", "remaining_minutes": 16}
        ]
      },
      "bills_awaiting": {
        "count": 3,
        "amount_thb": 237.84,
        "oldest_minutes": 22,
        "preview": [
          {"id": 13284, "bill_number": "FTU-260916-D8561", "package_label": "ดูพื้นดวง 39฿", "amount_thb": 39.42,
           "status": "awaiting", "status_label": "รอตรวจ · ลูกค้าส่งสลิปแล้ว", "status_reason": "slip_received",
           "platform": "line", "customer_name": "Patitta", "created_at": "...", "slip_image_url": "...",
           "sms_match": {"matched": false, "sms_id": null, "amount": null, "at": null, "bank": null, "sender": null},
           "claimed_at": "2026-10-06T13:38:00+07:00"}
        ]
      },
      "withdrawals_pending": {
        "count": 1, "amount_thb": 500.0, "oldest_minutes": 300,
        "preview": [{"id": 88, "user_name": "นายเอ", "amount_thb": 500.0, "net_amount_thb": 490.0, "created_at": "..."}]
      },
      "sms_unmatched": {
        "count": 4, "amount_thb": 156.0, "oldest_minutes": 80,
        "preview": [{"id": 9001, "bank": "KBANK", "amount_thb": 39.17, "sender": "นาย ก", "status": "pending", "at": "..."}]
      },
      "stuck_readings": {
        "count": 1, "oldest_minutes": 6,
        "preview": [ /* ActiveReading แบบย่อ (ดูหัวข้อ 4) */ ]
      }
    },
    "health": {
      "ai_pool": {"healthy": 5, "total": 7},
      "line_push": {"used_this_month": 120, "limit": 300, "remaining": 180, "exhausted": false, "checked_at": "..."},
      "queue_backlog": {"driver": "database", "pending": 0, "failed_24h": 0},
      "server_time": "2026-10-06T14:00:00+07:00"
    },
    "revenue_today": {
      "total": 1234.0,
      "fortune": 1000.0,
      "marketplace": 234.0,
      "other": 0.0,
      "currency": "THB",
      "hourly": [{"hour": 0, "amount": 0.0}, {"hour": 1, "amount": 39.0}, "... ครบ 24 ชั่วโมง 0..23"],
      "as_of": "2026-10-06T14:00:00+07:00"
    },
    "revenue_yesterday_same_time": 900.0,
    "revenue_change_pct": 37.1,
    "computed_at": "2026-10-06T13:59:48+07:00",
    "generated_at": "2026-10-06T14:00:00+07:00",
    "degraded": []
  }
}
```

### Cache และส่วนที่อ่านไม่ได้

- ผลทั้งก้อน **cache 20 วินาที ใช้ร่วมกันทุกแอดมิน** (key `admin_app:ops_summary`) — `computed_at` = เวลาที่คำนวณจริง
  · `generated_at` และ `health.server_time` = เวลาของคำตอบนี้ (เขียนทับทุกครั้ง) · `revenue_today.as_of` = เวลาที่คำนวณ
- ส่วนที่คำนวณไม่สำเร็จ (DB/บริการภายนอกพัง) ได้ค่า **`null`** และชื่อส่วนอยู่ใน **`degraded`** (อาร์เรย์ว่าง = ปกติทุกส่วน)
  ชื่อที่เป็นไปได้: `customer_requests` · `bills_awaiting` · `withdrawals_pending` · `withdrawals_approved` **(v3)** · `sms_unmatched` · `stuck_readings`
  · `ai_pool` · `line_push` · `queue_backlog` · `revenue_fortune` · `revenue_marketplace`
  - กล่องคิวที่เป็น `null` = **อ่านไม่ได้** (ไม่ใช่ "ไม่มีงาน") — แอปควรโชว์ "—" + คำเตือน
  - `revenue_fortune` / `revenue_marketplace` พัง → `revenue_today.fortune` / `.marketplace` = `null`, `total` = ผลรวมเฉพาะส่วนที่อ่านได้,
    `hourly` = เฉพาะส่วนที่อ่านได้ · ถ้าวันนี้หรือเมื่อวานอ่านไม่ครบ → `revenue_change_pct = null`
    (ส่วนเมื่อวานพัง → `revenue_yesterday_same_time = null` ด้วย)
  - `health.line_push = null` โดยที่ **ไม่มี** `line_push` ใน `degraded` = ยังไม่เคยดึงโควตาสำเร็จ (ปกติ ดูด้านล่าง)

### นิยาม (ตรงตามโค้ด)

- **customer_requests** **(v3 — นิยามใหม่ ดู 8.2)** = บิลที่ลูกค้าพิมพ์ขอคุยกับคนใน 24 ชม. และ **ยังไม่มีแอดมินลงมือ** (อ่านจาก `fortune_takeover_logs`)
  ~~เดิม: เทคโอเวอร์อัตโนมัติ `admin_takeover_reason = customer_request` ที่ยังไม่หมดเวลา~~ — webhook เลิกเทคโอเวอร์ให้ตั้งแต่ 2026-05-17 กล่องเลยว่างตลอด
  `keyword` = ข้อความที่ลูกค้าพิมพ์ตอนขอ (คำขอล่าสุด) · `oldest_minutes` นับจากคำขอที่ค้างนานสุด
- **bills_awaiting** = บิลที่ **แอดมินต้องตัดสินว่าเงินเข้าหรือยัง** — ดูนิยามเต็มที่หัวข้อ 2 (สถานะ `awaiting`)
  `amount_thb` = ผลรวมยอดบิลต่อใบ **ตัวเดียวกับ `amount_thb` ในรายการบิล** (`amount_paid` ถ้า > 0 ไม่งั้นยอดทศนิยมจาก UPA)
  · `oldest_minutes` นับจากเวลาที่ลูกค้าส่งสลิป/แจ้งโอน
- **withdrawals_pending** = คำขอถอนเงิน `status = pending` (ชุดเดียวกับ `finance/withdrawals/pending`) · `amount_thb` = ผลรวม `amount`
- **sms_unmatched** = SMS เงินเข้า (`type = credit`) ที่ยังไม่ผูกกับบิล (`status` = `pending` หรือ `requires_admin_review`) **ภายใน 24 ชม.** (เก่ากว่านั้นถือว่าไม่ใช่งานค้างแล้ว)
- **withdrawals_approved** **(v3)** = คำขอถอนที่อนุมัติแล้วแต่ยังไม่ได้โอน (`status = approved`) — ดู 8.3
- **stuck_readings** = บิลจ่ายแล้วที่ **ระบบไม่ขยับเกิน 2 นาที** — ดูนิยามเต็มที่หัวข้อ 4 (`stuck = true`) · **(v3)** รวมบิลค้างเกิน 24 ชม. (`escalated_24h`)
- **health.ai_pool** — `healthy` = คีย์ที่ระบบหยิบไปใช้ได้จริงตอนนี้ (เงื่อนไขเดียวกับ `AiApiKey::scopeAvailable()`:
  `is_active` + ไม่ critical + ไม่ถูกพักชั่วคราว + `last_test_passed_at` ไม่ว่าง) · `total` = คีย์ทั้งหมดที่ไม่ถูกลบ
- **health.line_push** — ดึงจาก LINE API (`/message/quota` + `/consumption`) แคช 10 นาที; `null` ถ้ายังไม่เคยดึงสำเร็จ
  (ครั้งแรกจะเป็น `null` แล้วระบบดึงเบื้องหลังหลังตอบ — เรียกซ้ำรอบถัดไปจะได้ค่า) · `exhausted` = ธงโควต้าหมดของ Gatekeeper
- **health.queue_backlog** — `pending` = งานค้างในคิว (driver database = นับตาราง `jobs`, redis = ผลรวมคิวหลัก) · `failed_24h` = ตาราง `failed_jobs` 24 ชม.; `null` ถ้าอ่านไม่ได้
- **revenue_today** = **เงินเข้าจริงวันนี้** (00:00 ถึงตอนนี้ เวลาไทย)
  - `fortune` = บิลดูดวงที่ **กลายเป็นจ่ายแล้ววันนี้** (`is_paid = 1` และ `paid_at` วันนี้) · ยอด = `COALESCE(amount_received, amount_paid)`
    · ตัดแถวที่ไม่เคยออกบิล (`exceptNeverBilled`) · ตัดบิลเว็บจันทรา (จันทราเก็บเงินเอง) · บิลยกเลิก/คืนเงิน (`is_paid = 0`) ไม่นับ
  - `marketplace` = ออเดอร์ร้านค้าในระบบ (`orders`) ที่ `payment_status = paid` และ `paid_at` วันนี้ · ยอด = `total_amount`
  - `other` = `0` (ยังไม่มีแหล่งรายได้อื่นที่ชัดเจน)
  - `hourly` = 24 ช่อง (ชั่วโมง 0–23 เวลาไทย) ผลรวม fortune + marketplace ของชั่วโมงนั้น
- **revenue_yesterday_same_time** = รายได้เมื่อวาน 00:00 ถึงเวลาเดียวกับตอนนี้ (นิยามเดียวกับ `revenue_today.total`)
- **revenue_change_pct** = `(today - yesterday_same_time) / yesterday_same_time × 100` ปัด 1 ตำแหน่ง · `null` ถ้าเมื่อวานเป็น 0

---

## 2. บิลดูดวง

### `GET fortune/bills?status=&search=&platform=&package=&date_from=&date_to=&page=&per_page=`

- `status`: `awaiting` | `unpaid` | `paid` | `refunded` | `cancelled` | `closed` | `all` (ค่าเริ่มต้น `all`)
- `search`: ชื่อลูกค้า · เลขบิล · PSID / LINE id · `#id`
- `platform`: `facebook` | `line` | `telegram` | `other`
- `package`: `deep` | `celtic` | `free_card` | `basic` | `juntra`
- `date_from` / `date_to`: `YYYY-MM-DD` (เทียบ `created_at`)
- เรียงลำดับ: `awaiting` = รอนานสุดก่อน · `paid` = จ่ายล่าสุดก่อน · อื่น ๆ = อัปเดตล่าสุดก่อน

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "id": 13284,
        "bill_number": "FTU-260916-D8561",
        "package": "deep",
        "package_label": "ดูพื้นดวง 39฿",
        "reading_type": "deep",
        "amount_thb": 39.42,
        "amount_received_thb": null,
        "status": "awaiting",
        "status_label": "รอตรวจ · ลูกค้าส่งสลิปแล้ว",
        "status_reason": "slip_received",
        "conversation_status": "pending_payment",
        "stage": {"key": "deciding", "label": "รอชำระเงิน", "icon": "💰", "detail": "รอจ่าย 39 (Deep)"},
        "platform": "line",
        "customer_name": "Patitta",
        "customer": {"name": "Patitta", "platform_user_id": "Uxxxxxxxx", "user_id": 77},
        "created_at": "2026-09-16T11:30:00+07:00",
        "updated_at": "2026-09-16T11:35:10+07:00",
        "paid_at": null,
        "slip_image_url": "https://main.thaiprompt.online/api/admin/fortune/bills/13284/slip",
        "slip": {
          "received_at": "2026-09-16T11:35:00+07:00",
          "verified_at": null,
          "image_url": "https://main.thaiprompt.online/api/admin/fortune/bills/13284/slip",
          "image_requires_auth": true
        },
        "sms_match": {"matched": false, "sms_id": null, "amount": null, "at": null, "bank": null, "sender": null},
        "question_preview": "งานใหม่จะผ่านไหม",
        "customer_prior_paid_count": 2,
        "is_juntra": false,
        "actions": {"can_mark_paid": true, "can_refund": false, "can_cancel": true}
      }
    ],
    "current_page": 1, "last_page": 1, "per_page": 20, "total": 1
  }
}
```

### สถานะบิล (แต่ละใบอยู่ได้ **สถานะเดียว** — ตรวจตามลำดับนี้)

ขอบเขต "บิล" = แถว `fortune_readings` ที่ **เคยออกบิลจริง** (`exceptNeverBilled()` — แถวเมนูที่ไม่เคยมียอดไม่นับ)
และต้องเป็นแพคเกจเสียเงิน (deep / celtic_cross / juntra) **หรือ** มีร่องรอยเงิน (จ่ายแล้ว / ยอด > 0 / บิลลอย) — ไพ่ฟรีที่ไม่มียอดไม่นับ

| status | นิยาม | ป้าย |
|---|---|---|
| `paid` | `is_paid = 1` และไม่ใช่บิลลอย | ชำระแล้ว |
| `awaiting` | (ก) **บิลลอย** `is_floating = 1` (เงินเข้าแต่ไม่รู้เจ้าของ) **หรือ** (ข) ยังไม่จ่าย + บิลยังเปิดอยู่ (`PENDING_DISPLAY_STATUSES`: pending_payment / celtic_pending_payment / awaiting_payment_method / pending_stripe_payment) + สร้างไม่เกิน 7 วัน + **ลูกค้าแจ้งว่าจ่ายแล้ว** (`slip_received_at` ไม่ว่าง = ส่งสลิป หรือ `transfer_reported = 1` = กดแจ้งโอน) | รอตรวจ · ลูกค้าส่งสลิปแล้ว / แจ้งโอนแล้ว / บิลลอย |
| `refunded` | ยังไม่จ่าย และ (`paid_at` ไม่ว่าง = ถูกพลิกจากจ่ายแล้วด้วย `readings/{id}/refund` **หรือ** `conversation_state.approval_voided = true` = ยกเลิกการอนุมัติจากหลังบ้าน) | คืนเงิน/ยกเลิกการอนุมัติ |
| `cancelled` | บิลยกเลิกตามนิยามกลาง (`completed` + ไม่จ่าย + มี `cancellation_reason` — `FortuneReading::cancelledSql()`) **หรือ** สถานะดิบ `cancelled` (แอป SMS Checker ปฏิเสธบิล) | ป้ายตามเหตุผลยกเลิก เช่น "ยกเลิกโดยระบบ" |
| `unpaid` | ยังไม่จ่าย + บิลยังเปิดอยู่ (`PENDING_DISPLAY_STATUSES`) + สร้างไม่เกิน 7 วัน + **ลูกค้ายังไม่ได้แจ้งจ่าย** | รอลูกค้าโอน |
| `closed` | ที่เหลือทั้งหมด: ออกบิลแล้วไม่จ่ายแล้วปิดเงียบ (completed ไม่มีเหตุผลยกเลิก) · บิลค้างรอจ่ายเกิน 7 วัน (ซากบิล) | ปิดโดยไม่ได้ชำระ |

- `status_reason`: `awaiting` → `slip_received` | `transfer_reported` | `floating`
  · `cancelled` → คีย์เหตุผลยกเลิก (`auto_expired` / `auto_expired_grace` / `user_cancelled` / `superseded_by_paid` / `package_switch` / … / `unknown`) หรือ `rejected_in_app` (แอป SMS Checker ปฏิเสธ)
  · `refunded` → `refund_flagged` (คืนเงินผ่าน API **ก่อน v3** — แถวเก่าเท่านั้น) | `approval_voided` (ยกเลิกการอนุมัติ — **ตั้งแต่ v3 API refund ก็ได้ค่านี้**) · อื่น ๆ → `null`
- `stage` = ขั้นในกรวยขายชุดเดียวกับ Warroom (`App\Support\FortuneFunnelStage`) — `key` / `label` / `icon` / `detail` (null ได้)
- บิลที่ถูก `readings/{id}/cancel` จะ **หายจากทุกรายการ** (endpoint นั้นทำ soft delete — พฤติกรรมเดิม)
- `amount_thb` = ยอดบิล (`amount_paid` ถ้า > 0 ไม่งั้นยอดทศนิยมจาก UPA) · `amount_received_thb` = ยอดที่เข้าจริง (ถ้ามี)
- `platform` อ่านจากคอลัมน์ `platform` เท่านั้น (ห้ามเดาจาก `facebook_user_id`) — ค่านอกเหนือ facebook/line/telegram = `other`
- `slip_image_url`: ถ้ามีรูปสลิปเก็บในเซิร์ฟเวอร์ → URL ของ `GET fortune/bills/{id}/slip` (**ต้องแนบ Bearer token**, `slip.image_requires_auth = true`)
  ถ้าไม่มีแต่ลูกค้าส่งรูปผ่านแพลตฟอร์ม → URL รูปนั้น (`image_requires_auth = false`) · ไม่มีเลย = `null`
- `sms_match` = SMS ธนาคารที่ผูกกับบิลนี้ (`sms_notification_id`) ถ้ามี
- `customer_prior_paid_count` = จำนวนบิลอื่นที่ลูกค้าคนนี้จ่ายแล้ว **ก่อน** บิลนี้ (นับจาก platform_user_id / facebook_user_id)
- `actions` เป็นคำใบ้ให้ UI เท่านั้น — การตัดสินจริงอยู่ที่ endpoint เดิม
  `can_mark_paid` = ยังไม่จ่าย + ไม่ใช่บิลจันทรา + ไม่ใช่บิลลอย + ไม่ใช่บิลที่ "ลูกค้าจ่ายบิลอื่นแทนแล้ว" (`superseded_by_paid` — อนุมัติซ้ำ = เก็บเงินซ้ำ)
  `can_refund` = จ่ายแล้ว + ไม่ใช่บิลจันทรา · `can_cancel` = ยังไม่จ่าย + ไม่ใช่บิลจันทรา

### `GET fortune/bills/stats`

```json
{
  "success": true,
  "data": {
    "counts": {"awaiting": 3, "unpaid": 5, "paid": 1200, "refunded": 4, "cancelled": 700, "closed": 300, "all": 2212},
    "awaiting_amount_thb": 237.84,
    "paid_today": {"count": 12, "revenue_thb": 800.0},
    "generated_at": "2026-10-06T14:00:00+07:00"
  }
}
```

`paid_today.revenue_thb` ใช้นิยามเดียวกับ `revenue_today.fortune` · `awaiting_amount_thb` = ผลรวม `amount_thb` ของรายการ `status=awaiting` (ยอดต่อใบตัวเดียวกัน)

### `GET fortune/bills/{id}/slip`

สตรีมรูปสลิป (image/jpeg) — แนบ Bearer token · `Cache-Control: private, no-store` · 404 ถ้าไม่มีรูป/ถูกลบตามรอบ 30 วัน

---

## 3. กล่องแชท / เทคโอเวอร์

### `GET takeover/conversations?status=&platform=&search=&page=&per_page=`

- `status`: `taken_over` (ค่าเริ่มต้น — บอทหยุดอยู่ตอนนี้) | `requested` (**(v3)** ลูกค้าขอคุยกับคนใน 24 ชม. ที่ยังไม่มีแอดมินลงมือ — ดู 8.2) | `active` (บทสนทนาที่ยังไม่จบ อัปเดตใน 7 วัน — ชุดเดียวกับหน้าเว็บ) | `all`

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "reading_id": 15001,
        "bill_number": "FTU-261006-K1234",
        "customer_name": "สมหญิง",
        "platform": "line",
        "platform_user_id": "Uxxxxxxxx",
        "package_label": "Celtic 99฿",
        "is_paid": true,
        "conversation_status": "celtic_qa_prompt",
        "stage": {"key": "celtic", "label": "เลือกไพ่ · Celtic", "icon": "🃏", "detail": "ตอบไป 1 คำถาม · ถามต่อไหม"},
        "is_taken_over": true,
        "takeover_reason": "customer_request",
        "takeover_reason_label": "ลูกค้าขอคุยกับคน",
        "requested_by_customer": true,
        "request_keyword": "ขอคุยกับแอดมิน",
        "takeover_started_at": "2026-10-06T13:40:00+07:00",
        "takeover_until": "2026-10-06T14:10:00+07:00",
        "remaining_minutes": 10,
        "takeover_admin": null,
        "last_message": {"sender": "customer", "text": "ขอคุยกับแอดมิน", "at": "2026-10-06T13:40:00+07:00"},
        "unread": true,
        "deferred": [
          {"reading_id": 15001, "bill_reference": "FTU-261006-K1234", "item": "celtic_start",
           "label": "กล่องเริ่มเปิดไพ่ Celtic หลังจ่าย 99", "at": "2026-10-06T13:45:00+07:00"}
        ],
        "updated_at": "2026-10-06T13:40:01+07:00"
      }
    ],
    "current_page": 1, "last_page": 1, "per_page": 20, "total": 1
  }
}
```

- `last_message` มาจากบันทึกแชทสดวันนี้ (Redis — อ่านแค่ท้าย ๆ ของบทสนทนา ข้ามบรรทัดระบบ) ถ้าไม่มี → ข้อความล่าสุดที่แอดมินส่งผ่านแผง (log เทคโอเวอร์ **ที่มี `user_id`** — v3 แก้: เดิมหยิบ log คำขอของลูกค้า/log ระบบมาโชว์เป็นข้อความแอดมิน) → `null`
- `unread` = ข้อความล่าสุดที่**ไม่ใช่บันทึกระบบ**เป็นของลูกค้า (= ลูกค้ากำลังรอคำตอบ) — บรรทัด `system` ("บอทงดส่ง") ถูกข้าม ทั้งใน `last_message` และ `unread`
- `deferred` (**ใหม่ 2026-10-06**) — ของที่ลูกค้าจ่ายแล้วแต่บอท**พักไว้**เพราะแอดมินเทคโอเวอร์อยู่ (มีค่าเฉพาะแถวที่เทคโอเวอร์อยู่ · ว่าง = `[]`)
  ดูรายการ `item` ที่ "เทคโอเวอร์ = บอทเงียบสนิท" ด้านล่าง
  ฟิลด์ต่อชิ้น (เพิ่มทีหลัง แอปเก่าไม่อ่านก็ได้): `attempts` (ส่งไม่ออกกี่ครั้งแล้ว) · `gave_up` (ครบ 5 ครั้ง ยอมแพ้ — แอดมินต้องจัดการเอง แล้วคืนงานแบบ `deliver_deferred=false` เพื่อล้าง) · `awaiting_customer_reply` (LINE: กล่อง "แม่หมอกลับมาแล้ว" รอแนบไปกับคำตอบถัดไป — ไม่ push)

### `GET takeover/stats`

```json
{"success": true, "data": {"taken_over": 3, "requested": 2, "active_conversations": 41, "takeovers_today": 7,
  "takeover_enabled": true, "default_minutes": 30, "generated_at": "..."}}
```

### `GET takeover/{reading}/messages`

```json
{
  "success": true,
  "data": {
    "reading_id": 15001,
    "source": "redis",
    "messages": [
      {"id": 1, "sender": "system", "text": "💬 บทสนทนาเรียลไทม์วันนี้", "at": null, "admin_name": null, "image_url": null},
      {"id": 2, "sender": "customer", "text": "สวัสดีค่ะ", "at": "2026-10-06T13:39:00+07:00", "admin_name": null, "image_url": null},
      {"id": 3, "sender": "bot", "text": "สวัสดีค่ะ แม่หมอ...", "at": "...", "admin_name": null, "image_url": null, "ai_provider": "gemini"},
      {"id": 4, "sender": "admin", "text": "สักครู่นะคะ", "at": "...", "admin_name": "แอดมินเอ", "image_url": null}
    ],
    "generated_at": "..."
  }
}
```

- `sender`: `customer` | `bot` | `admin` | `system`
  - ระหว่างเทคโอเวอร์: ข้อความลูกค้า (รวมกดปุ่ม `[กดปุ่ม] …` / รูป `📷 [ลูกค้าส่งรูป — เก็บไว้แล้ว]` / สติกเกอร์) ถูกจดเป็น `customer` ทันที
    และสิ่งที่บอท "เกือบจะส่ง" ถูกจดเป็น `system` ข้อความขึ้นต้น `🤫 บอทงดส่ง (แอดมินคุยอยู่)` · จ่ายเงินระหว่างเทคโอเวอร์ = `system` `💰 ลูกค้าจ่ายแล้วระหว่างเทคโอเวอร์ — …`
- `source`: `redis` = แชทสดวันนี้ (ครบทุกข้อความ) · `structured` = ประกอบจากข้อมูลที่เก็บถาวร (คำถาม/ไพ่/คำทำนาย/ข้อความแอดมิน) — ตรรกะเดียวกับ `fortune/readings/{id}/transcript`

### `POST chat/extend` (ใหม่)

body `{ "reading_id": 15001, "minutes": 15 }` (1–1440)

- ยังเทคโอเวอร์อยู่ → `FortuneTakeoverService::extend()` ตัวเดียวกับปุ่มต่อเวลาบนเว็บ (เวลาสิ้นสุดเดิม + minutes)
- หมดเวลาไปแล้ว → เริ่มเทคโอเวอร์ใหม่ = ตอนนี้ + minutes (แบบเดียวกับ `chat/takeover` — ทำงานแม้ปิดระบบส่งต่อแอดมินอัตโนมัติ)

```json
{"success": true, "data": {"reading_id": 15001, "is_takeover": true, "minutes_added": 15,
  "until": "2026-10-06T14:25:00+07:00", "remaining_minutes": 25}, "message": "ต่อเวลาอีก 15 นาที"}
```

ทำไม่สำเร็จ (บริการไม่ได้เทคโอเวอร์ให้) → **409**
```json
{"success": false, "error_code": "TAKEOVER_NOT_ACTIVE", "message": "ต่อเวลาไม่สำเร็จ — ...",
 "data": {"reading_id": 15001, "is_takeover": false, "minutes_added": 0, "until": null, "remaining_minutes": 0}}
```

### เทคโอเวอร์ = บอทเงียบสนิท (เจ้าของสั่ง 2026-10-06)

> "ถ้าเทคโอเวอร์คือแอดมินคุยแล้ว บอทต้องหยุดแทรกก่อน"

- ระหว่างเทคโอเวอร์ บอท**ไม่ส่งอะไรเลย**หาลูกค้าคนนั้น (ทุกบิลของคนนั้น): ข้อความ, กล่องกำลังพิมพ์, สติกเกอร์, รีแอคชัน, ทวงบิล, เตือน, ping, follow-up, คำทำนาย
  — ยกเลิกพฤติกรรมเดิม (2026-05-17) ที่ปล่อยปุ่ม / flow จ่ายเงิน / ข้อความ "39" "99" ผ่าน
- ข้อความลูกค้าที่เข้ามา: จดลงแชท (`takeover/{reading}/messages`) + park เป็นบริบทของบิลที่จ่ายแล้ว + รูปถูกเก็บถาวร (อาจเป็นสลิป) — บอทไม่ตอบ ไม่เรียก AI
- เงินเข้า (SMS / Stripe / mark-paid / force-approve) ระหว่างเทคโอเวอร์: **ตัดบิล/คอมมิชชั่น/สถานะเหมือนเดิมทุกอย่าง** แต่กล่องที่จะส่งหาลูกค้าถูกพักไว้
  + แจ้งแอดมินผ่านช่องแจ้งเตือนแอดมิน (Telegram/LINE แอดมิน — ไม่ใช่โควตาลูกค้า)
- ปิดสวิตช์ `admin_handover_enabled` = ปิดเฉพาะ **เทคโอเวอร์อัตโนมัติ** (ลูกค้าขอคุยกับคน) · ที่แอดมินกดเอง/พิมพ์ `/aistop` ทำงานเสมอ
- จบเทคโอเวอร์ (`chat/resume`, หมดเวลา, หรือลูกค้าทักมาหลังหมดเวลา) → บอทส่งของที่พัก **ตามลำดับ ทีละชิ้น** แล้วกลับมาทำงานปกติ
  - ลบจากรายการพัก**หลังส่งถึงแล้วเท่านั้น** · ส่งไม่ออก = เก็บไว้ ลองใหม่ 60/180/600 วิ แล้วตัวกวาด (`fortune:expire-conversations` ทุก 5 นาที) ตามต่อ ครบ 5 ครั้ง = แจ้งแอดมิน
  - แอดมินเทคโอเวอร์ซ้ำระหว่างบอทกำลังส่ง → หยุดทันที ของที่เหลือรอจบรอบหน้า
  - กล่องที่พัก (`payfirst_birthdate` / `celtic_start` / `slip_result` / `celtic_resume`) ส่งเฉพาะเมื่อ "สถานะ + จำนวนไพ่ที่เปิด + จำนวนคำถาม" ยังเหมือนตอนพัก
  - **คำถามที่ลูกค้าถามค้างไว้ (ก่อน/ระหว่างเทคโอเวอร์) ถูกล้าง** — แอดมินคุยเรื่องนั้นไปแล้ว บอทไม่ตอบซ้ำ และไม่ตัดโควตาคำถาม
  - เวลาถาม-ตอบที่ลูกค้าจ่ายมา (Celtic 15 นาที / Pro Session / ช่วงคุยต่อหลังบทสรุป) **หยุดเดินระหว่างเทคโอเวอร์** — ตอนจบเลื่อนออกไปเท่าช่วงที่ทับกัน
- แอดมินพิมพ์ตอบเองใน Page Inbox ของ Facebook (echo ที่ไม่มี `app_id`) = เริ่ม/ต่อเทคโอเวอร์ให้อัตโนมัติ max(30, ค่าที่ตั้ง) นาที
  (echo จาก Meta Business Suite ไม่นับ — แยกจาก automation ตอบคอมเมนต์ไม่ได้)

`item` ของ `deferred` (เรียงตามลำดับที่ส่ง):

| item | ความหมาย | ตอนจบเทคโอเวอร์ (`deliver_deferred=true`) | `deliver_deferred=false` |
|---|---|---|---|
| `deep_reading` | คำทำนาย Deep 39 ที่ AI ทำเสร็จแล้ว | ส่งคำทำนายเต็ม (`fortune:process-deep` — ไม่เรียก AI ซ้ำ) | ตั้งธงว่าส่งแล้ว |
| `payfirst_birthdate` | กล่องขอวันเกิด/ตั้งจิตหลังจ่าย 39 | ส่งกล่องเดิม (ถ้าสถานะบิลยังไม่เปลี่ยน) | ไม่ส่ง |
| `celtic_start` | กล่องตัดบิล + เริ่มเปิดไพ่ Celtic 99 | ส่งกล่องเดิม (ถ้าสถานะบิลยังไม่เปลี่ยน) | ไม่ส่ง |
| `slip_result` | ผลตรวจสลิป SlipOK | ส่งกล่องเดิม (ถ้าสถานะบิลยังไม่เปลี่ยน) | ไม่ส่ง |
| `celtic_resume` | Celtic ค้างกลางทาง แล้วลูกค้าพยายามคุย | กล่อง "แม่หมอกลับมาแล้ว เปิดไพ่/ถามต่อได้เลย" · LINE: ใช้ reply token ที่ฝากไว้เท่านั้น ไม่มี = แนบไปกับคำตอบถัดไปของบอท (**ไม่ push**) | ไม่ส่ง |
| `celtic_answers` | คำตอบ Celtic ที่ตอบแล้วแต่ยังไม่ถึงลูกค้า | ส่งเจาะบิลนี้ทันที (`fortune:celtic-redeliver --reading` — ไม่ติดหน้าต่าง 2 ชม.) | ตั้งว่าส่งแล้ว |
| `celtic_summary` | บทสรุป Celtic ที่ยังไม่ถึงลูกค้า | ส่งบทสรุป (มีล็อกต่อบิลกันส่งซ้อนกับ cron) | ตั้งว่าส่งแล้ว |
| `bubbles` | คำทำนายแบบบับเบิ้ลที่ส่งค้างครึ่งทาง | เทที่เหลือรวมกล่องเดียวทันที (ไม่ติดหน้าต่าง 2 ชม.) | ล้างคิวบับเบิ้ล |
| `voice_summary` | สรุปเสียงคำทำนาย | ทำ/ส่งสรุปเสียง | ไม่ส่ง |

### `POST chat/resume`

body `{ "reading_id": 15001, "deliver_deferred": true }` (`deliver_deferred` ไม่ส่ง = `true`)

```json
{"success": true, "data": {"reading_id": 15001, "is_takeover": false, "deliver_deferred": true,
  "deferred": [{"reading_id": 15001, "bill_reference": "FTU-261006-K1234", "item": "celtic_start", "label": "...", "at": "..."}],
  "customer": {"is_takeover": false, "until": null, "remaining_minutes": 0, "reading_id": null}},
 "message": "bot resumed"}
```

- **ปิดเทคโอเวอร์ทุกบิลของลูกค้าคนนั้น** (ด่านบอทเงียบนับต่อลูกค้า — เดิมปิดแค่บิลที่กด แล้วบอทยังเงียบเพราะบิลอื่นค้าง)
- `deferred` = รายการที่พักไว้ ณ ตอนกดคืนงาน — ถูกส่ง (เข้าคิว ไม่ถ่วง request) หรือถูกล้าง ตาม `deliver_deferred`
- `customer` (**ใหม่**) = สถานะระดับลูกค้าหลังคืนงาน (รูปเดียวกับใน `takeover-status`)

### `GET chat/takeover-status?reading_id=`

```json
{"success": true, "data": {"reading_id": 15001, "is_takeover": true, "until": "...", "remaining_minutes": 12,
  "deferred": [ ... ],
  "customer": {"is_takeover": true, "until": "...", "remaining_minutes": 12, "reading_id": 15001}}}
```

- `deferred` (**ใหม่**) — รูปเดียวกับ `takeover/conversations`
- `customer` (**ใหม่**) — สถานะเทคโอเวอร์ **ระดับลูกค้า** (ทุกบิลของคนนั้น = ตัวที่ด่านบอทเงียบใช้จริง)
  `is_takeover` / `until` / `remaining_minutes` ชั้นบนยังเป็นของบิลนี้บิลเดียวเหมือนเดิม · บิลนี้ `false` แต่ `customer.is_takeover = true` = บอทยังเงียบเพราะบิลอื่น (`customer.reading_id`)

### พฤติกรรมของ `POST chat/send`

- Facebook: `FacebookWebhookService::sendMessage()` แบบ `RESPONSE` — ส่งได้เฉพาะลูกค้าที่ทักมาภายใน 24 ชม.
  (หน้าเว็บส่ง `message_tag = HUMAN_AGENT` แต่ `MESSAGE_TAG_USABLE = false` ตั้งแต่ 2026-08-13 เพราะ Meta ยกเลิกแท็ก ⇒ ผลเท่ากัน)
- LINE: `LineFortuneService::sendMessage()` = **push** (กินโควตา 300/เดือน) — ไม่มี reply token ให้ใช้ เพราะแอดมินพิมพ์หลังเวลาที่ token ใช้ได้
  (หน้าเว็บก็ลงเอยที่ push เหมือนกัน) · ถ้าโควตาหมด Gatekeeper จะไม่ยิงและตอบ `502 platform service rejected`
- Telegram: `TelegramFortuneService::sendMessage()`
- **(2026-10-06) เทคโอเวอร์ให้อัตโนมัติ** — ยังไม่ได้เทคโอเวอร์ = เริ่ม (max(30, ค่าที่ตั้ง) นาที, ทำงานแม้ปิดสวิตช์อัตโนมัติ) · เทคโอเวอร์อยู่แต่เหลือไม่ถึงนั้น = ต่อให้เหลือเท่านั้น
  (ไม่ส่ง `reading_id` = ใช้บิลล่าสุดของลูกค้าคนนั้น) · ข้อความแอดมินส่งผ่านด่านเทคโอเวอร์ได้เสมอ
  · **ส่งไม่ออก** และ request นี้เป็นคน "เริ่ม" เทคโอเวอร์ → ถอยเทคโอเวอร์คืน (ไม่ทิ้งให้บอทเงียบ 30 นาทีทั้งที่แอดมินยังไม่ได้คุย) · ถ้าแค่ "ต่อเวลา" = ไม่แตะ
- ผลลัพธ์เพิ่ม `data.reading_id`, `data.is_takeover`, `data.takeover_until`, `data.remaining_minutes`
- ส่งไม่ได้เพราะแพลตฟอร์มปฏิเสธ → `502` `{success:false, data:{delivered:false,...}, message:"platform service rejected"}`
  · เกิด exception → `500` `message: "send failed: ..."` (ข้อความผ่าน `SafeLog::exceptionMessage()` แล้ว — token ใน URL ถูกปิด; `takeover`/`resume` ก็เช่นกัน)

---

## 4. `GET fortune/active-readings?stuck=&page=&per_page=`

บิลที่ **จ่ายแล้วและยังอยู่ระหว่างใช้บริการ** (ขยับภายใน 24 ชม.) + บิล Deep ที่งาน AI ล้มเหลว

- `stuck=1` = เฉพาะที่ค้าง

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "reading_id": 15020,
        "bill_number": "FTU-261006-P0001",
        "customer_name": "นายบี",
        "platform": "facebook",
        "package": "celtic",
        "package_label": "Celtic 99฿",
        "conversation_status": "celtic_generating",
        "stage": {"key": "predicting", "label": "AI กำลังทำนาย", "detail": "..."},
        "paid_at": "2026-10-06T13:20:00+07:00",
        "last_activity_at": "2026-10-06T13:52:00+07:00",
        "minutes_since_activity": 8,
        "stuck": true,
        "stuck_reason": "ai_generating_timeout",
        "celtic": {"picked": 10, "questions_used": 1},
        "is_taken_over": false
      }
    ],
    "current_page": 1, "last_page": 1, "per_page": 20, "total": 1,
    "summary": {"total": 9, "stuck": 1}
  }
}
```

### นิยาม stuck (`App\Services\AdminApp\StuckReadingFinder`)

บิลจ่ายแล้ว (`is_paid = 1`, ไม่ใช่บิลจันทรา) ที่เข้าข้อใดข้อหนึ่ง:

(ข้อ 3 `escalated_24h` เพิ่มใน v3 — ดู 8.4)

1. `ai_generating_timeout` — อยู่ในสถานะที่ **AI ต้องทำงานเอง** (`AI_GENERATING_STATUSES` = `paid` · `celtic_generating`)
   และแถว **ไม่ขยับเกิน 2 นาที** (`updated_at <= now - 2 นาที`, ภายใน 24 ชม.)
   ยกเว้นงานที่ยังวิ่งอยู่จริง: Deep ที่มีธง `fortune:deep_gen:{id}` / `fortune:deep_deliver:{id}` · Celtic ที่ `CelticCrossService::isGenerationInFlight()`
   (Celtic ตอบช้าได้ถึง ~2 นาทีจริง — ช้า ≠ ตาย)
2. `deep_job_failed` — Deep ที่ `completed` แต่ `deep_response` ว่าง และจ่ายมาแล้ว 2 นาที–24 ชม.
   (ชุดเดียวกับที่ `fortune:check-pending` และแอป SMS Checker หยิบไป retry)

สถานะที่รอ **ลูกค้า** ตอบ (เก็บวันเกิด / เลือกไพ่ / รอคำถาม) **ไม่นับว่าค้าง** ต่อให้เงียบนาน — ระบบไม่ได้ค้าง ลูกค้ายังไม่พิมพ์

> ต่างจาก `fortune/workers/queue.stuck` ของ Warroom (นับ `responded_at` ว่าง + `created_at` 1–10 นาที)
> ซึ่งนับลูกค้า Deep ที่กำลังกรอกวันเกิดเป็นค้าง และมองไม่เห็นบิลที่สร้างนานกว่า 10 นาที — ตัวนี้ใช้สถานะจริงแทน

---

## 5. AI Pool (คีย์ AI ของบอทแม่หมอ — ตาราง `ai_api_keys`)

### `GET fortune/ai-pool`

```json
{
  "success": true,
  "data": {
    "global_mode": "smart",
    "global_mode_source": "env",
    "global_mode_writable": false,
    "modes": [{"key": "smart", "label": "Smart (⭐ กระจาย load อัจฉริยะ — แนะนำ)"}, {"key": "round_robin", "label": "..."}],
    "providers": [{"provider": "gemini", "name": "Google Gemini", "rotation_mode": "round_robin", "keys_total": 3, "keys_healthy": 2}],
    "summary": {"total": 7, "healthy": 5, "active": 6},
    "keys": [
      {
        "id": 12,
        "provider": "gemini",
        "provider_name": "Google Gemini",
        "label": "Gemini หลัก",
        "model": "gemini-2.5-flash",
        "priority": 80,
        "purpose": "prediction",
        "purposes": ["prediction"],
        "purpose_label": "🔮 ทำนายทั่วไป (ใช้ทั้ง Deep 39 + Celtic 99 ถ้าไม่แยก)",
        "is_active": true,
        "is_critical": false,
        "healthy": true,
        "disabled_until": null,
        "last_test_passed_at": "2026-10-06T09:00:00+07:00",
        "last_test_failed_at": null,
        "last_test_message": "OK (412ms)",
        "last_error": null,
        "last_error_at": null,
        "consecutive_errors": 0,
        "last_used_at": "2026-10-06T13:59:00+07:00",
        "usage_today": {"requests": 120, "tokens": 340000, "errors": 2},
        "key_masked": "••••a1B2"
      }
    ],
    "can_manage": true,
    "generated_at": "..."
  }
}
```

- `healthy` = เงื่อนไข `AiApiKey::scopeAvailable()` (active + ไม่ critical + ไม่ถูกพัก + เคยเทสผ่าน)
- `usage_today` นับจาก `ai_api_key_usage_logs` วันนี้ (log ทุกครั้งที่บอทเรียก AI)
- `last_test_message` / `last_error` ผ่าน `SafeLog::redactSecrets()` ก่อนส่ง
- **โหมดรวม** (`global_mode`) ตั้งจาก env `AI_CROSS_PROVIDER_ROTATION` เท่านั้น (config/ai.php — ตั้งใจไม่เก็บใน DB) ⇒ แก้จากแอปไม่ได้
  โหมดที่แก้ได้คือ **โหมดราย provider** (ชุดเดียวกับหน้าเว็บ `ai-api-keys/provider/{provider}/settings`)

### `POST fortune/ai-pool/keys/{key}/toggle`
เปิด/ปิดคีย์ — `AiApiKeyPoolService::toggleKey()` ตัวเดียวกับเว็บ · ตอบ `{success, data: {key: KeyItem}, message}`

### `POST fortune/ai-pool/keys/{key}/test`
เทสคีย์ด้วยรูทีนเดียวกับปุ่ม "ทดสอบ" บนเว็บ (`Admin\AiApiKeyController::test`) — ผ่าน = ตั้ง `last_test_passed_at` · ไม่ผ่าน = ตั้ง `last_test_failed_at`
```json
{"success": true, "data": {"passed": true, "response_time_ms": 412, "model": "gemini-2.5-flash", "model_known": true,
  "model_warning": null, "key": {"...KeyItem..."}}, "message": "✅ API Key ใช้งานได้ปกติ — key พร้อมใช้ใน Pool"}
```
ไม่ผ่าน → HTTP 200 แต่ `success: false`, `data.passed: false`, `message` = สาเหตุ (ปิดความลับแล้ว)

### `POST fortune/ai-pool/mode`
body `{ "provider": "gemini", "mode": "smart" }` — `mode` ∈ คีย์ของ `modes` · ตั้งโหมดราย provider (`AiApiKeyPoolService::updateProviderSettings`)
ไม่ส่ง `provider` / ส่ง `"*"` → 422 `error_code: GLOBAL_MODE_ENV_ONLY`
```json
{"success": true, "data": {"provider": "gemini", "rotation_mode": "smart"}, "message": "ตั้งโหมดของ gemini แล้ว"}
```

**สิทธิ์ (ทุก endpoint เขียนในหมวดนี้)**: super admin หรือมีสิทธิ์ `manage_api_keys` — ไม่งั้น 403 `PERMISSION_DENIED`

---

## 6. `GET fortune/services` (อ่านอย่างเดียว)

```json
{
  "success": true,
  "data": {
    "services": [
      {"id": "deep", "reading_type": "deep", "name": "ดูพื้นดวง 39฿", "price_thb": 39.0, "is_active": true},
      {"id": "celtic", "reading_type": "celtic_cross", "name": "Celtic 99฿", "price_thb": 99.0, "is_active": true},
      {"id": "free_card", "reading_type": "free_card", "name": "ไพ่ฟรี", "price_thb": 0.0, "is_active": false}
    ],
    "categories": [{"id": 1, "name": "ความรัก", "slug": "love", "icon": "💕", "color": "#ff6699", "is_active": true}],
    "writable": false
  }
}
```

ไม่มี toggle — หน้าเว็บไม่มีปุ่มเปิด/ปิดแพคเกจแบบเดี่ยว (เปิดปิดผ่านฟอร์มตั้งค่าทั้งก้อน) จึงไม่สร้างทางเขียนใหม่

---

## 7. แก้ endpoint เดิม (เพิ่มอย่างเดียว — รูปเดิมยังอยู่ครบ)

- `GET finance/wallets`, `GET finance/withdrawals`, `GET finance/withdrawals/pending`
  เดิมคืนแค่ `{data: [...]}` (paging หายเพราะเรียก `->load()` บน paginator) → ตอนนี้คืน
  `{data: [...], links: {...}, meta: {current_page, last_page, per_page, total, ...}, current_page, last_page, per_page, total}`
- `auth/me` (และทุกที่ที่คืน `admin`): `permissions` = รายชื่อสิทธิ์จริง (role ใหม่ + คอลัมน์ `permissions` เดิม) · super admin = `["*"]`
  `avatar_url` = URL รูปโปรไฟล์จริง (รูป LINE หรือรูปที่อัปโหลด) · ไม่มีรูป = `null`
- บัญชีถูกระงับ (403): เพิ่ม `error_code: "ACCOUNT_SUSPENDED"` คู่กับ `code` เดิม

---

## 8. v3 — สิ่งที่เพิ่ม/แก้ (branch `feat/admin-app-api-v3`)

ทุกข้อ **เพิ่มอย่างเดียว** (Warroom Juntra ใช้รูปเดิมได้ต่อ) ยกเว้นที่ติดป้าย **แก้พฤติกรรม**

| # | เรื่อง | ประเภท |
|---|---|---|
| 8.2 | คิว "ลูกค้าขอคุยกับคน" อ่านจาก log (เดิมว่างตลอด) — `ops/summary.queue.customer_requests` · `takeover/conversations?status=requested` · `takeover/stats.requested` | แก้พฤติกรรม + ฟิลด์ใหม่ |
| 8.2 | `chat/send` บันทึกข้อความแอดมินลง log เทคโอเวอร์ (แบบแผงเว็บ) | เพิ่ม (side effect) |
| 8.3 | `ops/summary.queue.withdrawals_approved` (อนุมัติแล้วรอโอน) | เพิ่ม |
| 8.4 | บิลค้างเกิน 24 ชม. (`stuck_reason = escalated_24h`) ใน `fortune/active-readings` + `ops/summary.queue.stuck_readings` | เพิ่ม |
| 8.5 | `POST fortune/readings/{id}/retry` ทำนายซ้ำบิลค้าง | ใหม่ |
| 8.6 | `POST fortune/readings/{id}/refund` ถอยครบผ่าน `voidApproval()` · (v3.1) 409 `GENERATION_IN_FLIGHT` / `REFUND_CONFIRM_REQUIRED` + `confirm` · message ตามจริง | แก้พฤติกรรม (รูปคำตอบเดิม) |
| 8.7 | `POST fortune/readings/{id}/mark-paid` ยอดจริงของบิล (เลิก 49 ตายตัว) · (v3.1) 409 `BUSY` กันกดซ้ำ | แก้พฤติกรรม (รูปคำตอบเดิม + 422/409 ใหม่) |
| 8.8 | `POST finance/withdrawals/{id}/complete` — เขียนสัญญาให้ครบ (โค้ดไม่ได้แก้) | เอกสาร |
| 8.9 | แจ้งเตือนแอปแอดมิน: `POST/DELETE devices/push-token` + คำสั่ง `admin-app:push-alerts` · **(v5) เสียงเตือนงานด่วน 1 นาที** `ops/alerts*` + `devices/test-alarm` | ใหม่ |

### 8.2 คิว "ลูกค้าขอคุยกับคน" (แก้พฤติกรรม)

**ทำไมเดิมว่าง:** ตั้งแต่ 2026-05-17 webhook ทั้ง 3 ช่องทาง (`handleCustomerHandoffRequest` ของ LINE / FB / Telegram)
เป็นโหมด "แจ้งแอดมินอย่างเดียว" — เขียน `fortune_takeover_logs` (`action = message` · `reason = customer_request` · `user_id = null`
· `message = "🙋 ลูกค้าขอคุยกับคน: <ข้อความลูกค้า>"`) แล้วบอกลูกค้าให้รอ **ไม่เทคโอเวอร์ให้** ⇒ นับจาก `admin_takeover_reason` ได้ 0 เสมอ
(webhook ไม่ได้แก้)

**นิยามใหม่** (`App\Services\AdminApp\CustomerRequestQueue` — ที่เดียวทั้ง 3 endpoint):

- คำขอ = log ที่ `reason = customer_request` และ `action` ∈ `message` (ปัจจุบัน) / `takeover` (แถวเก่าก่อน 2026-05-17) ภายใน **24 ชม.**
- **ยังไม่มีใครรับ** = ไม่มี log ของบิลเดียวกันที่ใหม่กว่า (id มากกว่า) และแปลว่าแอดมินลงมือแล้ว:
  - `message` ที่มี `user_id` (แอดมินส่งผ่านแผงเว็บ / แอปผ่าน `chat/send`)
  - `takeover` ที่ reason ≠ `customer_request` (กดเทคโอเวอร์ · `auto_reply` = แอดมินพิมพ์ใน Page Inbox ของ FB)
  - `extend` / `resume`
  - (`auto_expire` และ log ระบบที่ `user_id = null` **ไม่นับ**)
- บิลที่ถูกลบ (`readings/{id}/cancel`) ไม่นับ · นับเป็น **จำนวนบิล** ไม่ใช่จำนวนข้อความ
- ⚠️ แอดมินที่ตอบใน LINE OA Chat ระบบมองไม่เห็น — คำขอจะค้างจนครบ 24 ชม. หรือจนแอดมินกดอะไรสักอย่างจากแอป/เว็บ (ส่งข้อความ/เทคโอเวอร์/คืนงาน)

`ops/summary.queue.customer_requests` (รูปเดิม + ฟิลด์ใหม่):

```json
{
  "count": 2,
  "oldest_minutes": 30,
  "preview": [
    {"reading_id": 15001, "customer_name": "สมหญิง", "platform": "line",
     "keyword": "ขอคุยกับคนจริงค่ะ", "requested_at": "2026-10-06T13:30:00+07:00", "remaining_minutes": 0,
     "waiting_minutes": 30, "request_count": 2, "last_requested_at": "2026-10-06T13:55:00+07:00", "is_taken_over": false}
  ]
}
```

- `requested_at` = คำขอแรกที่ยังไม่มีใครรับ · `keyword` = ข้อความของคำขอล่าสุด (ตัดหัว "🙋 ลูกค้าขอคุยกับคน:" แล้ว)
- `remaining_minutes` = นาทีเทคโอเวอร์ที่เหลือ (**0 = บอทยังตอบเองอยู่** — ปกติของโหมดแจ้งแอดมินอย่างเดียว)
- ใหม่: `waiting_minutes` · `request_count` (ลูกค้าขอกี่ครั้ง) · `last_requested_at` · `is_taken_over`
- ตัวอย่างเรียง **รอนานสุดก่อน**

`takeover/conversations?status=requested`:
- รายการ = บิลตามนิยามข้างบน เรียง **คำขอแรกเก่าสุดก่อน** (สถานะอื่นยังเรียง `updated_at` ใหม่สุดก่อนเหมือนเดิม) · `platform` / `search` ใช้ได้ตามเดิม
- ฟิลด์ของทุกแถว (ทุก status): `requested_by_customer` = มีคำขอที่ยังไม่มีใครรับ (หรือเทคโอเวอร์แบบเก่าจากคำขอลูกค้า)
  · `request_keyword` · ใหม่ `requested_at` (null ถ้าไม่มี) · `request_count` (0 ถ้าไม่มี)

`takeover/stats.requested` = จำนวนบิลตามนิยามเดียวกัน

`chat/send` (แก้เพิ่ม): ส่งสำเร็จ → บันทึก `fortune_takeover_logs` (`action = message`, `user_id = แอดมิน`)
ด้วย `FortuneTakeoverService::logMessage()` ตัวเดียวกับแผงเว็บ ⇒ คำขอหลุดจากคิว + โผล่ในประวัติเทคโอเวอร์บนเว็บ
- บันทึกกับ: บิลจาก `reading_id` (ถ้ามี) **+ ทุกบิลของลูกค้าคนเดียวกัน (platform + platform user id) ที่มีคำขอค้างอยู่**
  — คำขอถูกบันทึกกับ "บิลล่าสุดของลูกค้าตอนขอ" ซึ่งอาจเป็นคนละใบกับที่แอดมินเปิด หรือแอดมินส่งแบบ `platform` + `platform_user_id` ไม่มี `reading_id`
  · ไม่มีทั้งสองอย่าง → บิลล่าสุดของลูกค้า
- รูปคำตอบเดิม · ส่งไม่สำเร็จ = ไม่บันทึก · บันทึกพลาดไม่กระทบผลส่ง

### 8.3 `ops/summary.queue.withdrawals_approved` (ใหม่)

```json
"withdrawals_approved": {
  "count": 1, "amount_thb": 300.0, "net_amount_thb": 290.0, "oldest_minutes": 45,
  "preview": [{"id": 89, "user_name": "นายบี", "amount_thb": 300.0, "net_amount_thb": 290.0,
               "approved_at": "2026-10-06T13:15:00+07:00", "created_at": "..."}]
}
```

- = `withdrawal_requests.status = approved` (อนุมัติแล้ว ยังไม่ได้กด `finance/withdrawals/{id}/complete`)
- `amount_thb` = ผลรวม `amount` (นิยามเดียวกับ `withdrawals_pending`) · `net_amount_thb` = ผลรวมยอดที่ต้องโอนจริง
- `oldest_minutes` นับจาก `approved_at` (แถวเก่าที่ไม่มี `approved_at` ใช้ `created_at`) · ตัวอย่างเรียงอนุมัติเก่าสุดก่อน
- พังแล้วได้ `null` + ชื่อ `withdrawals_approved` ใน `degraded` เหมือนกล่องอื่น · แจ้งเตือนแบบธรรมดาเฉพาะคนที่มีสิทธิ์ `approve_withdrawals` (8.9)

### 8.4 บิลค้างเกิน 24 ชม. — `stuck_reason = "escalated_24h"`

`fortune:expire-stuck-paid` (ทุก 6 ชม.) ปักธง `conversation_state.admin_review_needed = true` ให้บิลที่ **จ่ายเกิน 24 ชม. แล้วยังไม่ได้คำทำนาย**
(ระบบอัตโนมัติยอมแพ้ ต้องคนกู้) — เดิมบิลพวกนี้หลุดจากทั้ง `active-readings` และ `ops/summary` เพราะหน้าต่าง 24 ชม.

นิยาม (`StuckReadingFinder::isEscalated` / SQL คู่กัน): จ่ายแล้ว · ไม่ใช่บิลจันทรา · มีธง `admin_review_needed`
· จ่ายมาไม่เกิน 30 วัน (ค่าเดียวกับ `--max-age-days` ของตัวปักธง) · และ **ยังไม่เสร็จจริง**:
- Deep: สถานะ `paid` / `collecting_birthdate` / `collecting_questions` / `collecting_tarot` หรือ `completed` แต่ `deep_response` ว่าง
- Celtic: สถานะไม่ใช่ `completed`

(ธงนี้ไม่มีใครล้างนอกจาก `voidApproval()` — บิลที่กู้สำเร็จแล้วหลุดจากคิวเองเพราะเช็ค "ยังไม่เสร็จ" ทุกครั้ง)
งานที่ยังวิ่งอยู่จริง (ธง `fortune:deep_gen` / `deep_deliver` / Celtic in-flight) ไม่นับว่าค้าง ·
`minutes_since_activity` / `oldest_minutes` ของบิลกลุ่มนี้นับจาก **เวลาจ่าย** · สถานะที่รอลูกค้าตอบ **นับว่าค้าง** ในข้อนี้ (เกิน 24 ชม. แล้ว)
· (v3.1) SQL ของ `active-readings` / `stuck_readings` มีขอบบนสุด `created_at >= now - 31 วัน` ให้ใช้ index `(is_paid, created_at)`
(เดิม OR ข้ามกิ่งทำให้สแกนบิลจ่ายแล้วทั้งตาราง + `JSON_EXTRACT` ทุกแถว ทุกรอบของ `admin-app:push-alerts`)

### 8.5 `POST fortune/readings/{id}/retry` — ทำนายซ้ำบิลค้าง (ใหม่)

ไม่มี body · เซิร์ฟเวอร์เลือกวิธีกู้เอง (`App\Services\AdminApp\StuckReadingRetrier`) — ทุกวิธีลอกจากปุ่มบนหน้าเว็บที่ใช้อยู่จริง

**ด่าน (ตรวจตามลำดับ)**

| ไม่ผ่าน | HTTP | `error_code` | `message` |
|---|---|---|---|
| ยังไม่จ่าย | 422 | `NOT_PAID` | บิลนี้ยังไม่ได้ชำระเงิน — สั่งทำนายซ้ำไม่ได้ |
| บิลจันทรา | 422 | `JUNTRA_BILL` | บิลจากเว็บจันทรา — จันทราเป็นผู้ส่งคำทำนายเอง สั่งซ้ำจากที่นี่ไม่ได้ |
| แอดมินเทคโอเวอร์อยู่ | 409 | `ADMIN_TAKEOVER_ACTIVE` | แอดมินคุมห้องนี้อยู่ — คืนให้บอทก่อนสั่งทำนายซ้ำ |
| งาน AI/ส่งยังวิ่งอยู่ (`StuckReadingFinder::generationInFlight`) | 409 | `GENERATION_IN_FLIGHT` | ระบบกำลังสร้าง/ส่งคำทำนายบิลนี้อยู่ — รอสักครู่แล้วค่อยเช็คใหม่ |
| ไม่ค้าง (ไม่มี `stuck_reason` และไม่มีธง `admin_review_needed`) | 409 | `NOT_STUCK` | บิลนี้ไม่ได้ค้าง — ระบบยังทำงานตามปกติ ไม่ต้องสั่งซ้ำ |
| ไม่มีไอดีลูกค้า | 422 | `NO_RECIPIENT` | ไม่พบไอดีลูกค้าของบิลนี้ — ส่งข้อความหาลูกค้าไม่ได้ |
| **(v3.1)** ลูกค้าคนเดียวกัน (`facebook_user_id` / `platform_user_id` — ตัวตนชุดเดียวกับ `cancelCompetingPrePaymentReadings`) มี **บิลใหม่กว่า** ที่จ่ายแล้ว หรือยังเป็นบทสนทนาที่เปิดอยู่ (`scopeActiveConversation`) — ธง `admin_review_*` คงไว้ | 409 | `NEWER_ACTIVE_BILL` | ลูกค้ามีบิลใหม่กว่า (FTU-…) ที่จ่ายแล้วหรือกำลังคุยอยู่ — ห้ามปลุกบิลนี้ซ้อน ให้คืนเงินหรือปิดบิลนี้แทนการทำนายซ้ำ |
| Celtic จบแล้ว | 409 | `ALREADY_COMPLETED` | บิล Celtic นี้ทำนายจบแล้ว — ไม่มีอะไรให้กู้ |
| Deep ส่งถึงลูกค้าแล้ว | 409 | `ALREADY_DELIVERED` | คำทำนายบิลนี้ส่งถึงลูกค้าแล้ว — ไม่ส่งซ้ำ (เปิดดูในแชทก่อน) |
| **(v3.1)** Deep ที่ลูกค้ายังกรอกไม่จบ (`collecting_questions` / `collecting_tarot`) หรือไม่มีคำถามเลย (ด่านเดียวกับ `fortune:check-pending`) | 409 | `AWAITING_CUSTOMER` | ลูกค้ายังให้ข้อมูลไม่ครบ (คำถาม/เปิดไพ่) — สร้างคำทำนายตอนนี้ไม่ได้ แนะนำให้เทคโอเวอร์แชทคุยกับลูกค้าแทน |
| แพคเกจอื่น (basic/free_card) | 422 | `UNSUPPORTED_PACKAGE` | บิลแพคเกจนี้ไม่มีขั้นตอนทำนายซ้ำอัตโนมัติ — จัดการจากหน้าเว็บ |
| กดซ้ำภายใน 2 นาที (`Cache::add("admin_retry:{id}", 120)`) | 429 | `RETRY_COOLDOWN` | เพิ่งสั่งทำนายซ้ำบิลนี้ไปแล้ว — รอ 2 นาทีก่อนสั่งอีกครั้ง |

**วิธีกู้ (`action`)**

| action | เมื่อไร | ทำอะไร (ลอกจาก) |
|---|---|---|
| `resend` | Deep ที่มีคำทำนายแล้วแต่ `reading_sent_directly` ยังไม่ตั้ง (**เช็คก่อนวันเกิด** — v3.1) | ส่งคำทำนายเดิมซ้ำ (`resendDeepReading`) + ถือล็อก `fortune:deep_deliver:{id}` + ส่งสำเร็จ = ตั้งธงส่งแล้ว + `completed` (กัน `fortune:check-pending` ส่งซ้ำ) · ส่งไม่ออก/โยน error = ปล่อยล็อกใน `finally` |
| `recover_pay_first` | Deep ที่ยังไม่มีวันเกิด (และยังไม่มีคำทำนาย) | `fortune:recover-paid-no-birthdate --id={id} --force` (ปุ่ม "🛟 ส่งขอวันเกิดใหม่" — `recoverPayFirstReading`) — ขอวันเกิดใหม่ / ใช้วันเกิดเดิมถ้ามีในประวัติ |
| `regenerate` | Deep ที่มีวันเกิด + คำถาม และไม่ได้รอลูกค้ากรอก | ล้างคำทำนาย/ธงส่ง → `paid` + รีเซ็ต `auto_retry_count = 0` · `failure_notified = false` แล้วสั่ง `ProcessDeepFortuneReadingJob::dispatchSmart` **หลังส่งคำตอบ** (`register_shutdown_function` แบบปุ่มเว็บ `retryDeepReading`) |
| `celtic_recover` | Celtic ที่ยังไม่จบ (ยกเว้นข้อถัดไป) | เส้นบิลเดี่ยวของ Emergency Recovery (`FortuneCelticCrossController::emergencyRecoverAction`): สถานะ `new` / `celtic_pending_payment` / **`paid` (v3.1)** + ยังไม่เปิดไพ่ → ยืนยันการจ่ายใหม่ + พรอมต์ไพ่ใบแรก · `paid` ที่เปิดไพ่ไปบ้างแล้ว → กลับเป็น `celtic_picking` · อื่น ๆ → ส่งข้อความกู้ ณ จุดเดิม (`buildCelticResumeResponse`) หัวข้อ "ขออภัยที่ทำให้รอ" |
| `celtic_regenerate` **(v3.1)** | Celtic ค้าง `celtic_generating` (หรือ `paid` ที่เปิดไพ่ครบ 10 ใบแล้ว) | แบบ `recoverStuckGenerating()` ของ `fortune:celtic-redeliver`: → `celtic_awaiting_question` + `conversation_state.celtic_regen_pending = "1"` ให้ cron ปั่นคำตอบที่ค้างแล้วส่งผ่านเส้น redeliver เอง · **ไม่ส่งข้อความหาลูกค้า (ไม่ push LINE)** · `delivered = false` · `message` บอกว่าเข้าคิวแล้ว (หรือ "ปลดสถานะค้างแล้ว — ไม่มีคำถามค้างให้ปั่น/หมดเวลาคุย") |

ทุกวิธีตั้ง `conversation_state.admin_retry_at` / `admin_retry_by` และ **ล้าง `admin_review_alerted`**
(ธงนี้ทำให้บอทไม่นับบิลเป็นบทสนทนาที่ยังเปิด — ถ้าไม่ล้าง ลูกค้าตอบวันเกิด/เลือกไพ่ต่อแล้วข้อความไม่ไหลเข้าบิลที่จ่ายแล้ว
· ถ้ายังค้างอีก `fortune:expire-stuck-paid` จะปักธง + แจ้งแอดมินใหม่เอง) — ยกเว้นถูกปฏิเสธด้วย `NEWER_ACTIVE_BILL` (ไม่แตะธง) ·
ส่งข้อความทาง LINE = push (คำทำนาย/บริการที่จ่ายแล้ว — หมวดที่อนุญาตให้ใช้โควตา)

**คำตอบ**

```json
{"success": true, "action": "regenerate",
 "message": "เริ่มสร้างคำทำนายใหม่แล้ว — ระบบจะส่งให้ลูกค้าเองเมื่อเสร็จ (ประมาณ 1–2 นาที)",
 "data": {"reading_id": 15020, "action": "regenerate", "delivered": null,
          "stuck_reason": "deep_job_failed", "conversation_status": "paid"}}
```

- `delivered`: `true` ส่งถึงแล้ว · `false` ส่งไม่ออก · `null` ยังไม่รู้ (งานวิ่งเบื้องหลัง)
- ส่งไม่ออก (resend / celtic_recover) → **502** `success: false` + `message` บอกสาเหตุ (เช่น FB เกิน 24 ชม.) — สถานะบิลที่กู้แล้วคงไว้
- เกิด exception → **500** `error_code: RETRY_FAILED` (ปลดล็อก 2 นาทีให้กดใหม่ได้ทันที)
- ด่านไม่ผ่าน → `{"success": false, "error_code": "...", "action": null, "message": "...", "data": {"reading_id": ..., "action": null, ...}}`
- `stuck_reason`: `ai_generating_timeout` | `deep_job_failed` | `escalated_24h` | `null` (มีแค่ธงแต่ไม่ค้างตามนิยาม)

### 8.6 `POST fortune/readings/{id}/refund` (แก้พฤติกรรม — รูปคำตอบเดิม)

เดิมพลิก `is_paid = false` อย่างเดียว ⇒ ยอดทศนิยม (UPA) ค้าง `used` · SMS ยังผูกบิลนี้ · ค่าแนะนำไม่ถูกดึงคืน
ตอนนี้ใช้ `FortuneReading::voidApproval()` ตัวเดียวกับปุ่ม void บนเว็บ (`Admin\FortuneBillingController::void`):

- คืน UPA → `cancelled` · ปลด SMS (`matched_transaction_id = null`, `status = pending`) · ดึงค่าแนะนำที่จ่ายแล้วคืนจากกระเป๋า (commission → `rejected`)
- บิล → `is_paid = 0`, `paid_at = null`, `amount_received = null`, `conversation_status = completed`,
  `conversation_state.approval_voided = true` (+ `approval_void_reason` = "คืนเงินจากแอปแอดมิน: <reason>", `approval_voided_by_admin_id`)
- ในรายการบิลอยู่กอง `refunded` ด้วย `status_reason = approval_voided` (ป้าย "ยกเลิกการอนุมัติแล้ว")
- ไม่โอนเงินคืนจริง และไม่แจ้งลูกค้า (แอดมินโอนคืนเองนอกระบบ) — **แอปควรถามยืนยันก่อนเรียก**

Body: `{reason?: string, confirm?: bool}` — `confirm` ใหม่ใน v3.1 (ไม่ส่ง = false)

**ด่าน (v3.1)**

| ไม่ผ่าน | HTTP | `error_code` | `message` |
|---|---|---|---|
| งาน AI/ส่งของบิลนี้ยังวิ่งอยู่ (`fortune:deep_gen` / `deep_deliver` / Celtic in-flight) — คืนตอนนี้ job จะเขียนธงชุดเก่าทับ + ส่งคำทำนายให้คนที่คืนเงินแล้ว | 409 | `GENERATION_IN_FLIGHT` | ระบบกำลังสร้าง/ส่งคำทำนายบิลนี้อยู่ — รอให้เสร็จก่อนแล้วค่อยคืนเงิน |
| ลูกค้ายังใช้บริการอยู่ (`StuckReadingFinder::IN_PROGRESS_STATUSES`: `paid` · `collecting_*` · `celtic_picking` · `celtic_awaiting_question` · `celtic_generating` · `celtic_qa_prompt`) และไม่ได้ส่ง `confirm: true` | 409 | `REFUND_CONFIRM_REQUIRED` | ลูกค้ายังใช้บริการบิลนี้อยู่ — คืนเงินแล้วจะดึงค่าแนะนำคืนจากผู้แนะนำ และปิดเซสชันทันที (บอทหยุดคุยบิลนี้) ถ้าแน่ใจให้กดยืนยันอีกครั้ง |

บิลที่จบแล้ว/ไม่ขยับ (`completed` ฯลฯ) คืนได้เลยโดยไม่ต้องส่ง `confirm` (ปุ่มเดิมของ Warroom ใช้ได้ตามเดิม)

คำตอบสำเร็จรูปเดิม: `{success: true, data: FortuneReadingResource, message}` — **message เปลี่ยนให้ตรงความจริง (v3.1)**:
"คืนเงินแล้ว — ยกเลิกการจ่ายของบิลนี้ทันทีและปิดบิล · ดึงค่าแนะนำคืน N รายการ (ระบบไม่ได้โอนเงินคืนให้ลูกค้า — โอนคืนเองนอกระบบ)"
(เดิม "ส่งเข้าคิวคืนเงินแล้ว" — ไม่มีคิว ทำทันที · ถ้าดึงค่าแนะนำบางแถวไม่สำเร็จ ต่อท้าย message ด้วย `⚠️ ...` ให้แอดมินแก้มือ)
· ยังไม่จ่าย / void แล้ว / จันทรา → **422** `{success: false, message}` · ฐานข้อมูลยุ่ง (deadlock) → **503** "ลองใหม่อีกครั้ง" (ยังไม่มีอะไรถูกเปลี่ยน)

### 8.7 `POST fortune/readings/{id}/mark-paid` (แก้พฤติกรรม)

ไม่ส่ง `amount` → บันทึก **ยอดจริงของบิล** ลำดับเดียวกับ `amount_thb` ในรายการบิล:
1. `amount_paid` ถ้า > 0
2. ยอดทศนิยมจาก UPA (`unique_payment_amounts.unique_amount` — ยอดที่ลูกค้าเห็นใน QR เช่น 39.42)
3. ราคาแพคเกจในตั้งค่าแม่หมอ: Deep = `deep_reading_price` · Celtic = `celtic_cross_price` · basic = `reading_price`
4. หาไม่ได้เลย (เช่นไพ่ฟรี) → **422** `{"success": false, "error_code": "AMOUNT_REQUIRED", "message": "บิลนี้ไม่มียอดให้ดึงอัตโนมัติ — กรุณาระบุยอดที่ได้รับ (amount)"}`

~~เดิม: `amount_paid = 0` → บันทึก 49 ตายตัว~~ · ส่ง `amount` มา = ใช้ค่านั้นเสมอ (เหมือนเดิม) · คำตอบสำเร็จรูปเดิม

**กันกดซ้ำ (v3.1):** ถือ `Cache::lock("admin-app:mark-paid:{id}", 30)` แบบไม่รอ — อีกคำขอถือล็อกอยู่ →
**409** `{"success": false, "error_code": "BUSY", "message": "บิลนี้กำลังถูกมาร์คจ่ายจากอีกเครื่อง — รอสักครู่แล้วรีเฟรช"}`
· ได้ล็อกแล้วอ่านแถวใหม่ก่อนตัดสิน (คำขอที่สองหลังจ่ายแล้ว = 422 "บิลนี้ถูกมาร์คจ่ายแล้ว") · ไม่ล็อกแถว DB ข้ามการส่งข้อความหาลูกค้า

### 8.8 `POST finance/withdrawals/{id}/complete` — สัญญาเต็ม (โค้ดเดิม ไม่ได้แก้)

บันทึกว่าโอนเงินให้คำขอถอนที่ **อนุมัติแล้ว** (`status = approved`) เรียบร้อย → `status = completed` + แจ้งผู้ใช้

- `Content-Type: multipart/form-data`
  - `transfer_slip` — ไม่บังคับ · ไฟล์รูป (กฎ `image` ของ Laravel) · ≤ 5 MB (`max:5120`) · เซิร์ฟเวอร์แปลงเป็น WebP เก็บที่ `withdrawal-slips/…`
  - `transfer_note` — ไม่บังคับ · ข้อความ ≤ 500 ตัวอักษร
- สิทธิ์: super admin หรือมีสิทธิ์ `approve_withdrawals` — ไม่งั้น **403** `{"success": false, "message": "ไม่มีสิทธิ์จัดการคำขอถอนเงิน", "error_code": "PERMISSION_DENIED"}`
- ข้อมูลผิด → **422** `{"success": false, "message": "ข้อมูลไม่ถูกต้อง", "errors": {...}}`
- สถานะไม่ใช่ `approved` (ยังไม่อนุมัติ / โอนไปแล้ว / ถูกปฏิเสธ) → **500** `{"success": false, "message": "คำขอถอนเงินนี้ยังไม่ได้รับการอนุมัติ"}`
  (โค้ดเดิมโยน Exception — แอปควรเช็ค `status` ก่อนเปิดปุ่ม และถือ 500 + ข้อความนี้เป็น "ทำไปแล้ว/ทำไม่ได้")
- สำเร็จ → **200** `{"success": true, "data": {"withdrawal": WithdrawalResource}, "message": "บันทึกการโอนเงินสำเร็จ"}`
  — `withdrawal.status = "completed"`, `transfer_slip` = path ในดิสก์ public (ไม่ใช่ URL เต็ม), `transfer_note`, `transfer_completed_at`
- ⚠️ ไม่มีล็อกกันกดซ้ำพร้อมกัน — แอปควรปิดปุ่มระหว่างส่ง

### 8.9 แจ้งเตือนแอปแอดมิน (FCM)

#### `POST devices/push-token`

```json
{"token": "<FCM registration token>", "platform": "android", "device_id": "pixel-7-abc", "app_version": "1.2.0", "alarm_version": 1}
```

- **(v5)** `alarm_version` ไม่บังคับ 0–255 — `1` = แอปรุ่นนี้ส่งเสียงเตือนเองได้ (จะได้ข้อความแบบ data ล้วน) · ไม่ส่ง = `0` = แอปรุ่นเก่า ได้แจ้งเตือนธรรมดาเหมือนเดิม

- `token` บังคับ 20–512 ตัวอักษร · `platform` บังคับ `android` | `ios` | `web` · `device_id` ≤ 191 · `app_version` ≤ 50
- 1 token = 1 แถว (unique): ลงทะเบียนซ้ำ = อัปเดตแถวเดิม (เครื่องเดิมล็อกอินแอดมินคนอื่น → แถวย้ายเจ้าของ)
  · `device_id` เดิมของแอดมินคนเดิมส่ง token ใหม่มา → token เก่าของเครื่องนั้นถูกลบ (ไม่ยิงซ้ำ 2 ชุด)
- ผูกกับ Sanctum token ที่ใช้เรียก (`access_token_id`) — ใช้ตอนออกจากระบบ
- คำตอบ (ไม่คืน token): `{"success": true, "data": {"registered": true, "platform": "android", "device_id": "pixel-7-abc", "app_version": "1.2.0", "updated_at": "..."}, "message": "ลงทะเบียนเครื่องรับแจ้งเตือนแล้ว"}`
- แอปควรเรียกทุกครั้งที่ล็อกอินสำเร็จ และเมื่อ FCM ออก token ใหม่ (`onTokenRefresh`)

#### `DELETE devices/push-token`

body `{"token": "..."}` — ถอนได้เฉพาะ token ของตัวเอง · `{"success": true, "data": {"removed": 1}, "message": "ยกเลิกการแจ้งเตือนของเครื่องนี้แล้ว"}` (ไม่พบ = `removed: 0`)

#### ออกจากระบบ

- `auth/logout` → ลบ push token ที่ลงทะเบียนด้วย Sanctum token นี้ (+ `push_token` หรือ `token` ใน body ถ้าแอปส่งมา)
- `auth/logout-all` → ลบ push token **ทุกเครื่อง** ของแอดมินคนนี้
- (รูปคำตอบของ logout เดิม)

#### คำสั่ง `admin-app:push-alerts` (scheduler **ทุก 2 นาที** (v3.1) · `withoutOverlapping(5)` · `onOneServer`)

1. ปิด FCM ในหลังบ้าน (Setting `fcm_enabled` — **สวิตช์เดียวกับแอป SMS Checker** · v3.1) / ไม่มีไฟล์ credentials Firebase
   (`storage/app/firebase-credentials.json` หรือ Setting `fcm_credentials_path`) / หา project ไม่ได้ → **จบเงียบ**
   · ตาราง `admin_push_tokens` ยังไม่มี (โค้ดขึ้นก่อน migrate) → จบเงียบ
2. **เครื่องที่ส่งได้ (v3.1)** = เจ้าของยังเป็นแอดมิน (`is_super_admin` หรือ `role = admin` · ยังไม่ถูกลบ — นิยามเดียวกับ `AdminApiMiddleware`)
   **และ** Sanctum token ที่ใช้ลงทะเบียน (`access_token_id`) ยังอยู่และยังไม่หมดอายุ — แถวอื่น **ถูกลบทุกรอบ** (ลดสิทธิ์/ถอน token แล้วต้องเลิกได้ยอดเงิน)
   · ไม่เหลือเครื่อง → ล้างสถานะแล้วจบ
3. **(v5)** อ่านงานแต่ละชนิดเป็น **รายการ id** (`App\Services\AdminApp\WorkAlerts\WorkAlertCatalog` — นิยามคิวเดียวกับหน้าแรก/คิวอนุมัติ)
   แล้วเทียบกับรายการที่เคยเห็นในตาราง `admin_work_alerts` (1 แถวต่อ 1 ชนิด) — ตัวตัดสินใจอยู่ที่ `WorkAlertEngine`
   - รอบแรก = จำของเดิม ไม่ส่ง · ชนิดที่อ่านไม่ได้ = ข้ามรอบนั้น
   - มี **id ใหม่** = เริ่มรอบเตือน (`alert_id` ใหม่) · id ที่หายแล้วกลับมาภายใน 30 นาที = งานเดิม ไม่เตือนซ้ำ
   - งานด่วน (`alarm`) ที่ยังไม่มีใครกดจัดการ → ดังซ้ำอย่างน้อยทุก 5 นาที รวมไม่เกิน **3 ครั้ง** · งานใหม่ที่เข้ามาระหว่างยังไม่มีคนรับ รวมเป็นรอบเดียวกัน
   - งานธรรมดา (`notice`) ชนิดเดียวกันห่างกันอย่างน้อย 15 นาที
   - มีคนรับแล้วแต่งานยังค้าง 15 นาที → สะกิดแบบแจ้งธรรมดา 1 ครั้ง
   - งานหมดจากคิว → ส่ง `kind = stop` (`reason = handled`) · แอดมินทำรายการสำเร็จจากเว็บหรือแอป = ตรวจทันทีหลังตอบ (`RefreshAdminWorkCounts::terminate`) ไม่รอรอบ 2 นาที
4. ส่งหาทุกเครื่องที่มีสิทธิ์เห็นงานชนิดนั้น — FCM ตอบ `UNREGISTERED` / `SENDER_ID_MISMATCH` / `INVALID_ARGUMENT` ที่ระบุว่าผิดที่ token → **ลบแถวนั้น**
   (INVALID_ARGUMENT ทั่วไปไม่ลบ — อาจเป็นเพราะ payload) · ไม่ log token

**ระดับของงานแต่ละชนิด (v5)**

| `type` | ระดับ | สิทธิ์ที่ต้องมี | `route` (แอปรุ่นใหม่) |
|---|---|---|---|
| `customer_requests` ลูกค้าขอคุยกับแอดมิน | **ดัง 1 นาที** | — | `/chat` |
| `bills_awaiting` บิลดูดวงรอตรวจการโอน | **ดัง 1 นาที** | — | `/work?tab=bills` |
| `topup_slips` สลิปเติมเงินรอตรวจ | **ดัง 1 นาที** | `approve_withdrawals` (ไม่มี = ไม่ส่ง) | `/finance/topup-slips` |
| `withdrawals_pending` คำขอถอนเงินใหม่ | **ดัง 1 นาที** | `approve_withdrawals` (ไม่มี = แจ้งธรรมดา) | `/work?tab=withdrawals` |
| `stuck_readings` บิลจ่ายแล้วค้าง | **ดัง 1 นาที** | — | `/work?tab=stuck` |
| `shop_order_cases` ร้านไม่รับออเดอร์ที่จ่ายแล้ว | **ดัง 1 นาที** | — | `/approvals/shop-cases` |
| `rider_jobs` งานไรเดอร์รอตัดสิน | **ดัง 1 นาที** | — | `/approvals/rider-jobs` |
| `refund_requests` คำขอคืนเงินรอแอดมิน | แจ้งธรรมดา | — | `/refunds` |
| `sms_unmatched` เงินเข้ายังไม่ผูกบิล | แจ้งธรรมดา | — | `/work?tab=sms` |
| `withdrawals_approved` อนุมัติถอนแล้วรอโอน | แจ้งธรรมดา | `approve_withdrawals` (ไม่มี = ไม่ส่ง) | `/work?tab=withdrawals&sub=approved` |
| `payout_accounts` บัญชีรับเงินรอยืนยัน | แจ้งธรรมดา | `approve_withdrawals` (ไม่มี = ไม่ส่ง) | `/finance/payout-accounts` |
| `store_vat_requests` คำขอสถานะ VAT ของร้าน | แจ้งธรรมดา | `approve_withdrawals` (ไม่มี = ไม่ส่ง) | `/approvals/vat` |
| `tickets` ตั๋วซัพพอร์ตรอตอบ | แจ้งธรรมดา | — | `/approvals/tickets` |
| `seller_applications` คำขอเปิดร้าน | แจ้งธรรมดา | — | `/approvals/sellers` |
| `rider_applications` ใบสมัครไรเดอร์ | แจ้งธรรมดา | — | `/approvals/riders` |
| `rider_documents` เอกสารไรเดอร์ที่ส่งใหม่ | แจ้งธรรมดา | — | `/approvals/riders?status=documents_changed` |
| `ekyc` ยืนยันตัวตนรอตรวจ | แจ้งธรรมดา | — | `/approvals/ekyc` |

- มีงานชิ้นเดียวและเป็นคำขอคุย/ตั๋ว → `route` ชี้ตรงไปที่ห้องหรือตั๋วนั้น (`/chat/{id}` · `/approvals/tickets/{id}`)
- ข้อความมีแค่จำนวนและยอดรวม — ไม่มีชื่อลูกค้า เพราะขึ้นบนหน้าจอล็อก

**แอปรุ่นใหม่ (`alarm_version ≥ 1` + android)** ได้ data ล้วน (ไม่มี `notification`) · ค่าเป็น string ทั้งหมด:

```json
{"v": "1", "kind": "alert", "type": "bills_awaiting", "level": "alarm", "alert_id": "<uuid ของรอบ>", "ring": "1",
 "title": "...", "body": "...", "route": "/work?tab=bills", "count": "3", "sent_at": "<epoch ms>"}
{"v": "1", "kind": "stop", "reason": "claimed", "by": "<ชื่อแอดมินที่รับ>", "type": "bills_awaiting", "alert_id": "...", "title": "...", "route": "...", "count": "3", "sent_at": "..."}
```

- `ring` = ครั้งที่ดังของรอบนี้ (`1`–`3`) หรือ `reminder` · `reason` = `claimed` (มีคนรับ) | `handled` (งานหมดแล้ว)
- TTL 600 วินาทีสำหรับเสียงเตือนและคำสั่งหยุด (เครื่องเพิ่งกลับมาออนไลน์ไม่ดังย้อนหลัง) · 24 ชม. สำหรับงานธรรมดา

**แอปรุ่นเก่า** ได้รูปเดิม (มี `notification`) เฉพาะตอนมีงานใหม่ และ `route` เป็นหน้าที่แอปรุ่นเก่ามีอยู่จริง:

```json
{"message": {
  "token": "<token>",
  "notification": {"title": "🧾 บิลดูดวงรอตรวจการโอน", "body": "..."},
  "data": {"type": "bills_awaiting", "route": "/work?tab=bills", "count": "3"},
  "android": {"priority": "high", "ttl": "86400s", "notification": {"channel_id": "admin_ops_alerts", "tag": "bills_awaiting"}},
  "apns": {"payload": {"aps": {"sound": "default", "thread-id": "bills_awaiting"}}}
}}
```

#### `GET ops/alerts` (v5)

`{"types": [{"type", "label", "hint", "level"}], "active": [{"alert_id", "type", "level", "title", "body", "route", "count", "ring", "claimed_by", "claimed_at", "started_at", "last_sent_at", "should_ring"}], "server_time"}`
— เฉพาะชนิดที่แอดมินคนนี้มีสิทธิ์ · แอปที่เปิดอยู่เรียกเป็นทางสำรองเมื่อ push ไม่ถึง (`should_ring` = เพิ่งเตือนไม่เกิน 10 นาทีและยังไม่มีคนรับ)

#### `GET ops/tasks` (v6)
"ต้องจัดการตอนนี้" ของหน้าแรก: ทุกคิวที่แอดมินคนนี้ตัดสินได้และมีงานค้าง ในคำขอเดียว · เรียง `level` = `alarm` → `notice` → `quiet` แล้วรอนานสุดก่อน · ตัวเลข cache 20 วินาที (ล้างทันทีเมื่อแอดมินทำรายการ)

```json
{"success": true, "data": {
  "tasks": [{"type": "topup_slips", "label": "สลิปเติมเงินรอตรวจ", "hint": "…", "level": "alarm", "claimed_by": "แอดมิน ก", "oldest_minutes": 12, "count": 2, "amount": null, "route": "/finance/topup-slips"}],
  "total": 2, "degraded": ["ตั๋วซัพพอร์ตรอตอบ"], "computed_at": "2026-12-26T21:00:00+07:00"}}
```

- `degraded` = ชื่อคิวที่อ่านไม่ได้รอบนี้ (ห้ามแปลว่าไม่มีงาน) · `amount` = `null` เมื่อคิวนั้นไม่มียอดเงิน · `quiet` = งานที่ไม่ส่งการเตือน (`owner_payouts`, `mlm_commissions`)

#### `POST ops/alerts/{type}/claim` (v5)

body `{"alert_id": "..."}` → `data.state` = `claimed` (รับแล้ว → เครื่องอื่นได้คำสั่งหยุด) | `already` (มีคนรับก่อน ดู `claimed_by`) | `gone` (รอบนั้นจบไปแล้ว)
· ชนิดที่ไม่มีหรือไม่มีสิทธิ์ → **404** `UNKNOWN_ALERT` · การรับไม่เปลี่ยนสถานะงานจริง แค่หยุดเสียง

#### `POST devices/test-alarm` (v5)

body `{"delay_seconds": 0–15}` → ส่งเสียงเตือนทดสอบผ่าน FCM จริงมาที่ **เครื่องที่เรียกเท่านั้น** หลังตอบแล้วตามเวลาที่ขอ (มีเวลาล็อกจอ/ปิดแอปก่อน)
· 6 ครั้ง/นาที · **409** `PUSH_DISABLED` (ปิด FCM ในหลังบ้าน) | `DEVICE_NOT_REGISTERED` (เครื่องยังไม่ลงทะเบียนหรือแอปรุ่นเก่า)

- แอป Android ควรสร้าง notification channel `admin_ops_alerts` (ไม่มี = FCM ใช้ช่องเริ่มต้น) · `tag` = แจ้งเตือนชนิดเดียวกันทับของเก่า
- ค่าใน `data` เป็น string ทั้งหมด (`count` ด้วย) · แตะแจ้งเตือน → เปิด `data.route`
- เคารพสวิตช์ `fcm_enabled` ตัวเดียวกับแอป SMS Checker (v3.1 — เดิมไม่ผูก) · ปิดเฉพาะแอปแอดมินได้ด้วยการไม่ลงทะเบียนเครื่อง

ตัวส่ง FCM แยกเป็น `App\Services\Fcm\FcmHttpV1Client` (OAuth2 JWT → access token เก็บในหน่วยความจำเท่านั้น)
— `FcmNotificationService` ของแอป SMS Checker เรียกผ่านตัวนี้ พฤติกรรมเดิมทุกอย่าง (ข้อความ · `sms_payment_channel` · `OPEN_ORDERS` · การล้าง token เดิม)

## 9. Approvals — คิวอนุมัติที่ต้องใช้คนตัดสิน

> route ทั้งหมดอยู่ที่ `routes/admin_api_approvals.php` (require จากกลุ่ม auth ของ `routes/admin_api.php`)
> controller: `app/Http/Controllers/Api/Admin/Approvals/*` — **ทุกการกระทำเรียก service / controller ตัวเดียวกับหลังบ้านเว็บ ไม่มีกติกาธุรกิจใหม่**

### กติการ่วมของหมวดนี้

- ทุก endpoint ต้อง Bearer admin token (401 ไม่มี token · 403 `NOT_ADMIN` ไม่ใช่แอดมิน) — **สิทธิ์ย่อยเท่ากับหน้าเว็บ**:
  หน้าเว็บของทุกคิวอยู่ใต้ `role:admin,super_admin` อย่างเดียว ยกเว้น eKYC (`KycVerificationPolicy`) · ระงับบัญชี (`UserPolicy::block`) · รีเซ็ต PIN (super admin เท่านั้น)
  ไม่ผ่าน = 403 `error_code: PERMISSION_DENIED`
- ข้อมูลไม่ถูกต้อง = **422** envelope `{success:false, message:"<ข้อผิดพลาดแรกภาษาไทย>", error_code:"VALIDATION_ERROR", errors:{field:[...]}}`
  (คิวไรเดอร์ 9.4 / 9.5 ส่งต่อให้ controller ของเว็บตรวจ → มี `message` + `error_code` แต่ **ไม่มี `errors`** — แสดง `message` ได้เลย)
- ทำไม่ได้ตามสถานะ = **409** (`error_code` ตามแต่ละคิว) · ไม่พบ = **404** · พังไม่คาดคิด = **500** `SERVER_ERROR` ข้อความไทยกลาง ๆ (ไม่คืนข้อความ exception ดิบ — log ผ่าน `SafeLog`)
- **กดซ้ำปลอดภัย (idempotent)**: สั่งผลเดิมซ้ำกับรายการที่เป็นผลนั้นอยู่แล้ว → **200** `success:true` + `data.already_decided:true` (คิวผู้ใช้/MLM/ตั๋วใช้ชื่อ `already`) — ไม่มีเงิน/แจ้งเตือนซ้ำ
  สั่ง **ผลอื่น** กับรายการที่ตัดสินไปแล้ว → 409
- รายการใช้ paging แบบแบน (`per_page` 1–100 ค่าเริ่มต้น 20) · คิวรอทำ = **รอนานสุดก่อน** · กองที่จบแล้ว = ล่าสุดก่อน
- PII ในรายการน้อยที่สุด: `user` = `{id, name, member_number}` (ไม่มีอีเมล/เบอร์) · เบอร์ = `phone_masked` (`081•••5678`) · เลขบัตร/เลขภาษี = ปิดกลาง
- `waiting_minutes` = นาทีที่รายการรออยู่ (null เมื่อไม่ได้อยู่ในคิวรอ)
- ตัวเลขเงิน/คะแนนส่งเป็นทศนิยมเสมอ (`140.0` ไม่ใช่ `140` — `JSON_PRESERVE_ZERO_FRACTION`) · id/จำนวน = จำนวนเต็ม
- รูป/เอกสารส่วนตัวทั้งหมด = URL ของ endpoint ที่ **ต้องแนบ Bearer token** (`requires_auth` / `image_requires_auth = true`) ตอบ `Cache-Control: private, no-store`

### 9.1 `GET approvals/summary` — ตัวเลขป้ายทุกคิว (cache 20 วินาที ใช้ร่วมทุกแอดมิน)

```json
{
  "success": true,
  "data": {
    "queues": {
      "ekyc": {"count": 2, "oldest_minutes": 95},
      "seller_applications": {"count": 1, "oldest_minutes": 640},
      "rider_applications": {"count": 1, "oldest_minutes": 30},
      "rider_documents": {"count": 1, "oldest_minutes": 12},
      "rider_jobs": {"count": 2, "oldest_minutes": 48, "disputed": 1, "awaiting_release": 1, "manual_needed": 0},
      "shop_order_cases": {"count": 2, "oldest_minutes": 55},
      "tickets": {"count": 4, "oldest_minutes": 1500},
      "mlm_commissions": {"count": 3, "oldest_minutes": 300, "amount_thb": 350.5, "approved_unpaid": 1}
    },
    "total": 14,
    "computed_at": "2026-10-06T14:00:00+07:00",
    "generated_at": "2026-10-06T14:00:12+07:00",
    "degraded": []
  }
}
```

- นิยามแต่ละคิว = ค่าเริ่มต้นของรายการนั้น: `ekyc` (eKYC `pending`) · `seller_applications` (`pending`) · `rider_applications` (ไรเดอร์ `pending`)
  · `rider_documents` (อนุมัติแล้วแต่เปลี่ยนเอกสารสำคัญ `documents_changed_at` ไม่ว่าง) · `rider_jobs` (`filter=needs_decision`) · `shop_order_cases` (`status=open` ไม่นับเรื่องที่ยังรอร้านชี้แจง) · `tickets` (`status=open`) · `mlm_commissions` (`pending`)
- `total` = ผลรวม `count` · `rider_jobs.disputed/awaiting_release/manual_needed` = แยกย่อย (อาจซ้อนกันได้: ร้องเรียนระหว่างจัดส่ง = ทั้ง disputed และ awaiting_release)
- `mlm_commissions.approved_unpaid` = อนุมัติแล้วรอจ่าย (**ไม่นับ** ใน `count`)
- คิวที่อ่านไม่ได้ = `null` + ชื่ออยู่ใน `degraded` (ไม่ใช่ "ไม่มีงาน") · `oldest_minutes = null` เมื่อคิวว่าง

### 9.2 eKYC ที่ AI ไม่มั่นใจ — `approvals/ekyc`

เฉพาะแถว AI eKYC (`method = ekyc`) — คำขอแบบเดิม (อัปโหลดเอกสารเอง) ยังตรวจที่หลังบ้านเว็บ (`404` ถ้าเรียกด้วย id ของแถวแบบเดิม)
สิทธิ์ตาม `KycVerificationPolicy` (`viewAny` / `view` / `viewImages` / `approve` / `reject` / `requestRetake`)

**`GET approvals/ekyc?status=pending|approved|rejected|retake|all&search=&page=&per_page=`** (ค่าเริ่มต้น `pending`, `search` = ชื่อ/อีเมลผู้ใช้)

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "id": 55,
        "user": {"id": 77, "name": "ณัฐ ใจงาม", "member_number": "TP000077"},
        "status": "pending",
        "status_label": "รอเจ้าหน้าที่ตรวจ",
        "method": "ekyc",
        "document_type": "thai_national_id",
        "document_type_label": "บัตรประชาชนไทย",
        "id_last4": "•••••••••0121",
        "submitted_at": "2026-10-06T13:20:00+07:00",
        "waiting_minutes": 40,
        "ai": {"decision": "review", "face_match": 0.41, "liveness": 0.92, "real": 0.88, "card_real": 0.9, "ocr": 0.95},
        "reasons": ["BORDERLINE_MATCH"],
        "reason_texts": ["ใบหน้าคล้ายรูปบนบัตรระดับกลาง"],
        "flags": {"duplicate_id": false, "replay_suspected": false, "prior_rejected": false, "attempts_exhausted": false,
                  "user_corrected": false, "ai_unavailable": false, "card_not_real": false, "lifelong_card": false}
      }
    ],
    "current_page": 1, "last_page": 1, "per_page": 20, "total": 1
  }
}
```

**`GET approvals/ekyc/{id}`** = ฟิลด์ของรายการ +

```json
{
  "card": {"name_th": "นาย ณัฐ ใจงาม", "name_en": "Mr. Nat Jaingam", "birth_date": "1995-01-12", "expiry_date": "2030-01-11",
           "lifelong": false, "id_masked": "1 2345 ••••• 12 1", "checksum_ok": true},
  "account": {"name": "ณัฐ ใจงาม", "kyc_status": "pending", "name_matches_card": true, "created_at": "2026-09-01T10:00:00+07:00"},
  "ai_detail": {"match_score": 0.63, "liveness_passed": true, "challenges": {"blink": true, "turn_left": true, "smile": true},
                "thresholds": {"auto_approve_match": 0.5, "review_match": 0.3, "retake_match": 0.15, "min_liveness": 0.8,
                               "min_real": 0.7, "min_card_real": 0.6, "min_ocr": 0.8},
                "model_version": "card:1.0.0;face:1.0.0"},
  "corrections": {},
  "duplicate_now": false,
  "images": [
    {"kind": "card", "label": "รูปบัตรประชาชน", "available": true, "url": "https://main.thaiprompt.online/api/admin/approvals/ekyc/55/image/card"},
    {"kind": "card_face", "label": "รูปหน้าบนบัตร", "available": true, "url": "https://main.thaiprompt.online/api/admin/approvals/ekyc/55/image/card_face"},
    {"kind": "best_frame", "label": "ใบหน้าจากกล้อง (เฟรมที่ดีที่สุด)", "available": true, "url": "https://main.thaiprompt.online/api/admin/approvals/ekyc/55/image/best_frame"}
  ],
  "image_requires_auth": true,
  "recent_views": [{"viewer": "แอดมินเอ", "kind": "card", "at": "2026-10-06T13:59:00+07:00"}],
  "review": {"reviewed_by": null, "reviewed_at": null, "note": null},
  "actions": {"can_approve": true, "can_reject": true, "can_request_retake": true}
}
```

- `duplicate_now` = เช็คสด ณ ตอนเปิดดู (บัตรนี้ยืนยันกับบัญชีอื่นแล้วหรือยัง) — ถ้า `true` การอนุมัติจะถูกปฏิเสธ `409 EKYC_DUPLICATE_ID`
- **ไม่มีเลขบัตรเต็มในทุกคำตอบ** (รายการ = 4 ตัวท้าย · รายละเอียด = ปิดกลาง)

**`GET approvals/ekyc/{id}/image/{kind}`** — `kind` = `card` | `card_face` | `best_frame`

- สตรีม `image/jpeg` ที่ถอดรหัสแล้ว · `Cache-Control: private, no-store, max-age=0` · `X-Content-Type-Options: nosniff`
- **PDPA: ทุกการเปิดดูเขียน `kyc_access_logs` 1 แถว** (`viewer_id`, `subject_user_id`, `kind`, `ip_address`, `user_agent`) ผ่าน `KycAccessLog::record()` ตัวเดียวกับหน้าเว็บ — แอปควรแคชรูปในหน่วยความจำของหน้าจอเท่านั้น (เปิดซ้ำ = บันทึกซ้ำ)
- throttle 120 ครั้ง/นาที (ถังเดียวกับหน้าเว็บ) · ไม่มีรูป/ถูกลบตามรอบ = 404 `IMAGE_NOT_FOUND`

**`POST approvals/ekyc/{id}/approve`** · **`POST .../reject` `{reason}`** (บังคับ ≤1000) · **`POST .../request-retake` `{reason}`** (บังคับ ≤500 — ผู้ใช้เห็นข้อความนี้)

ตัดสินผ่าน `EkycService::adminDecide()` (ล็อกเลขบัตร · เช็คบัตรซ้ำสด · อัปเดต `users.kyc_status` · แจ้งผู้ใช้ `kyc_result`)

```json
{"success": true, "data": {"id": 55, "status": "approved", "already_decided": false}, "message": "อนุมัติการยืนยันตัวตนเรียบร้อยแล้ว"}
```
```json
{"success": false, "data": {"id": 55, "status": "approved"}, "message": "การยืนยันตัวตนนี้ได้ถูกดำเนินการไปแล้ว", "error_code": "EKYC_ALREADY_DECIDED"}
```
`status` หลังตัดสิน: `approved` · `rejected` · `retake` (ผู้ใช้กลับเป็น "ยังไม่ยืนยัน" เริ่มรอบใหม่ได้) · error อื่น: `409 EKYC_DUPLICATE_ID`

### 9.3 คำขอเปิดร้านค้า — `approvals/seller-applications`

**`GET approvals/seller-applications?status=pending|active|closed|all&search=`** (ค่าเริ่มต้น `pending` · `closed` = ถูกปฏิเสธ)

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "id": 31, "store_name": "ร้านป้าแดง", "status": "pending", "status_label": "รออนุมัติ",
        "business_type": "company", "business_type_label": "นิติบุคคล", "company_name": "บริษัท ป้าแดง จำกัด",
        "tax_id_masked": "010•••••••456", "phone_masked": "081•••5678", "province": "กรุงเทพมหานคร",
        "owner": {"id": 90, "name": "ป้าแดง", "member_number": "TP000090"},
        "rejection_reason": null,
        "submitted_at": "2026-10-06T03:20:00+07:00", "waiting_minutes": 640
      }
    ],
    "current_page": 1, "last_page": 1, "per_page": 20, "total": 1
  }
}
```

**`GET approvals/seller-applications/{id}`** = รายการ + `store_description` · `store_phone` · `store_email` · `address{line,city,state,postal_code}`
· `owner_detail{role, kyc_status, kyc_verified, suspended, deleted, joined_at}` · `actions{can_approve, can_reject}`

**`POST .../{id}/approve`** → `SellerApplicationService::approve()` (ล็อกร้าน+เจ้าของ · ร้าน active + แพ็กเกจฟรี · role → seller · แจ้งผู้สมัคร)
**`POST .../{id}/reject` `{reason}`** (บังคับ ≤500 — ผู้สมัครเห็น) → ร้าน `closed` + เก็บเหตุผล · ผู้สมัครแก้แล้วยื่นใหม่ได้

```json
{"success": true, "data": {"id": 31, "status": "active", "already_decided": false}, "message": "อนุมัติร้าน \"ร้านป้าแดง\" เรียบร้อย"}
```
409: `ALREADY_PROCESSED` (ตัดสินเป็นผลอื่นไปแล้ว) · `OWNER_NOT_FOUND` · `OWNER_SUSPENDED` · `ROLE_NOT_CONVERTIBLE` (เจ้าของมี role อื่น เช่น provider — เปลี่ยนที่หน้าเว็บ)

### 9.4 ใบสมัครไรเดอร์ + ตรวจเอกสารซ้ำ — `approvals/riders`

ทุกการเขียนเรียก `Admin\RiderController` ของเว็บตัวเดิม (validation / เงื่อนไขสถานะ / ข้อความเดียวกัน)

**`GET approvals/riders?status=pending|documents_changed|rejected|all&search=`**
(`pending` = ใบสมัครรอตรวจ เก่าสุดก่อน · `documents_changed` = อนุมัติแล้วแต่เปลี่ยนใบขับขี่/เอกสารรถ/รูปรถ รอตรวจซ้ำ — ระหว่างนี้รับงานไม่ได้)

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "id": 12, "full_name": "สมชาย ขยันส่ง", "phone_masked": "089•••5432", "id_card_masked": "123xxxxxxx121",
        "status": "pending", "status_text": "รอตรวจสอบ", "vehicle_type": "motorcycle", "vehicle_type_text": "มอเตอร์ไซค์",
        "vehicle_plate": "1กข 1234", "province": "กรุงเทพมหานคร",
        "user": {"id": 140, "name": "สมชาย", "member_number": "TP000140"}, "kyc_verified": true,
        "documents_complete": true, "documents_missing": [], "documents_missing_text": null,
        "documents_changed_at": null, "submitted_at": "2026-10-06T13:30:00+07:00", "waiting_minutes": 30
      }
    ],
    "current_page": 1, "last_page": 1, "per_page": 20, "total": 1
  }
}
```

**`GET approvals/riders/{id}`** = รายการ + `phone` · `birth_date` · `address{line,district,province}` · `vehicle{type,type_text,plate,brand,color}` · `rider_type`
· `rejection_reason` · `suspension_reason` · `approved_at` · `actions{can_approve, can_reject, can_mark_documents_reviewed}` ·
```json
"documents": [
  {"type": "driver_license", "label": "ใบขับขี่", "uploaded": true, "required": true,
   "url": "https://main.thaiprompt.online/api/admin/approvals/riders/12/document/driver_license", "requires_auth": true},
  {"type": "profile", "label": "รูปถ่ายหน้าตรง", "uploaded": false, "required": false, "url": null, "requires_auth": false}
]
```

**`GET approvals/riders/{id}/document/{type}`** — `type` = `driver_license` | `vehicle_front` | `vehicle_rear` | `vehicle_registration` | `vehicle_tax` | `vehicle_insurance` | `profile` | `id_card` (`id_card` มีเฉพาะไฟล์เก่า บัตรประชาชนใช้ของ KYC)
สตรีมจาก private disk ผ่าน `Admin\RiderController::document` (log การเปิดดูแบบเดียวกับเว็บ) · `Cache-Control: private, no-store` · ไม่มีไฟล์ = 404 `DOCUMENT_NOT_FOUND`

**`POST .../{id}/approve`** — เอกสารบังคับต้องครบ (ไม่ครบ = **422 `DOCUMENTS_INCOMPLETE`** `data.missing`) · ถูกระงับ = 409 `RIDER_SUSPENDED` · อนุมัติอยู่แล้ว = 200 (ถือว่าตรวจเอกสารที่เปลี่ยนแล้ว)
**`POST .../{id}/reject` `{reason}`** (3–500 ตัวอักษร) — เฉพาะ `pending`/`inactive` (อนุมัติแล้ว = 409 `INVALID_STATUS` ใช้ "ระงับ" ที่หน้าเว็บ) · ปฏิเสธไปแล้ว = 200 `already_decided`
**`POST .../{id}/documents-reviewed`** — เอกสารต้องครบ → ล้าง `documents_changed_at` (ไรเดอร์รับงานต่อได้)

```json
{"success": true, "data": null, "message": "อนุมัติไรเดอร์เรียบร้อย"}
```
```json
{"success": false, "data": {"missing": ["profile"]}, "message": "อนุมัติไม่ได้ ยังขาดเอกสาร: รูปถ่ายหน้าตรง", "error_code": "DOCUMENTS_INCOMPLETE"}
```

### 9.5 งานไรเดอร์ที่รอตัดสิน (💸 เคลื่อนเงิน) — `approvals/rider-jobs`

**`GET approvals/rider-jobs?filter=needs_decision|handover_review|disputed|awaiting_release|manual_needed`** (ค่าเริ่มต้น `needs_decision` · เก่าสุดก่อน · **`per_page` สูงสุด 50** — ขอมากกว่าได้ 50 ดูค่าจริงที่ `data.per_page`)

- `handover_review` = งานที่ **แอดมินตัดสินการส่งมอบได้จริง** (`HandoverService::scopeAdminResolvable`) และ (เงินพักรอปลด `awaiting_release` หรือ ผู้ซื้อร้องเรียน) — นิยามเดียวกับตัวกรองหน้าเว็บ
- `disputed` / `awaiting_release` = แยกย่อยของข้างบน · `manual_needed` = งานรอไรเดอร์ที่ระบบหาคนรับไม่ได้ (`dispatch_type = manual_needed`) ต้องมอบหมายเอง
- `needs_decision` = `handover_review` ∪ `manual_needed`

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "id": 501, "job_number": "RJ2610060001", "job_type": "shop_delivery",
        "status": "awaiting_release", "status_text": "วางของแล้ว รอปลดเงิน",
        "decision_type": "dispute",
        "reason": {"code": "wrong_item", "text": "ผู้ซื้อร้องเรียน: ได้ของผิด", "note": "ได้สีผิด"},
        "amounts": {"order_total_thb": 140.0, "delivery_fee_thb": 40.0, "rider_earnings_thb": 32.0,
                    "platform_fee_thb": 8.0, "shop_bonus_thb": 0.0, "cod_thb": 0.0},
        "order": {"type": "Order", "id": 9001, "order_number": "ORD-261006-0001"},
        "rider": {"id": 12, "name": "สมชาย ขยันส่ง"},
        "customer": {"id": 300, "name": "สมหญิง ใจดี", "member_number": "TP000300"},
        "handover": {"status": "disputed", "status_text": "ผู้ซื้อร้องเรียน รอแอดมินตัดสิน", "method": null,
                     "disputed_at": "2026-10-06T13:10:00+07:00", "waited_photo_at": null,
                     "buyer_confirmed_at": null, "auto_release_at": null},
        "created_at": "2026-10-06T12:30:00+07:00", "waiting_minutes": 50,
        "actions": {"can_release": true, "can_refund": true, "can_reassign": false, "can_redispatch": false}
      }
    ],
    "current_page": 1, "last_page": 1, "per_page": 20, "total": 1
  }
}
```

- `decision_type`: `dispute` (ร้องเรียน) · `awaiting_release` (วางของแล้ว เงินพักรอปลดอัตโนมัติ) · `manual_dispatch` (ไม่มีไรเดอร์รับ) · `handover_review` (ตัดสินได้แต่ไม่เข้าข้อข้างบน) · `none`
- `amounts.order_total_thb` = ยอดออเดอร์ต้นทาง (เงินที่พักอยู่) · `delivery_fee_thb` = ค่าส่งรวม · `rider_earnings_thb` = ส่วนของไรเดอร์ · `shop_bonus_thb` = โบนัสที่ร้านเติม
- `actions` = คำใบ้ปุ่มชุดเดียวกับหน้าเว็บ (`HandoverService::adminCanResolve` + `Admin\RiderJobController::adminActions`) — ตัดสินจริงที่ service

**`GET approvals/rider-jobs/{id}`** = รายการ + `title` · `pickup{address,contact_name}` · `delivery{address,contact_name}` · `distance_km` · `timeline{...}`
· `cancellation_reason` · `failure_reason` · `dispatch_round` ·
```json
"handover_photos": [{"kind": "waited", "label": "รูปวางของ (รอบ 2)", "taken_at": "...",
                     "url": "https://main.thaiprompt.online/api/admin/approvals/rider-jobs/501/handover-photo/waited", "requires_auth": true}],
"eligible_riders": [{"id": 15, "full_name": "สมศักดิ์", "vehicle_type_text": "มอเตอร์ไซค์", "availability": "online",
                     "availability_text": "ออนไลน์", "distance_to_pickup_km": 1.2, "last_location_update": "..."}]
```
(`eligible_riders` = รายชื่อเดียวกับหน้าเว็บ — อนุมัติแล้ว ไม่ถูกระงับ ไม่มีงานค้าง ไม่ใช่คู่กรณี · ตัดเบอร์โทรออก)

**`GET approvals/rider-jobs/{id}/handover-photo/{kind}`** — `arrival` | `waited` (รูปหลักฐาน private disk ผ่าน `Admin\RiderJobController::handoverPhoto`) · no-store

**การกระทำ (ทุกตัวเรียก `Admin\RiderJobController` ของเว็บ → service เดิม)** — ผลตอบรูปเดียวกับเว็บ:

| Endpoint | body | ทำอะไร / การตรวจ (อยู่ใน service) | error_code ที่เป็นไปได้ |
|---|---|---|---|
| `POST .../{id}/release` | `{reason?}` ≤1000 | `HandoverService::adminRelease` — ล็อกงาน+การส่งมอบ · `adminCanResolve` · ออเดอร์ต้องยังไม่ยกเลิก/คืนเงิน → ปิดงานเป็น **ส่งสำเร็จ** แบ่งเงินร้าน + จ่ายไรเดอร์ | `HANDOVER_FINAL` · `HANDOVER_NOT_READY` · `VALIDATION_ERROR` |
| `POST .../{id}/refund` | `{reason}` 3–1000 | `HandoverService::adminRefund` — ล็อกคู่เดียวกัน · `adminCanResolve` → งาน **ส่งไม่สำเร็จ** (ไรเดอร์ไม่ได้ค่าส่ง) + ยกเลิกออเดอร์ **คืนเงินผู้ซื้อเต็มจำนวน** | `HANDOVER_FINAL` · `HANDOVER_NOT_READY` · `REFUND_FAILED` (เช่นกระเป๋าผู้ซื้อถูกระงับ — ไม่มีอะไรเปลี่ยน) |
| `POST .../{id}/reassign` | `{rider_id}` | `RiderJobService::adminReassign` — งานยังไม่จบ/ไม่อยู่ในช่วงเงินพัก · ไรเดอร์ใหม่อนุมัติแล้ว ไม่ถูกระงับ ไม่มีงานค้าง วงเงิน COD พอ ไม่ใช่ผู้ซื้อ/ผู้ขาย | `INVALID_TRANSITION` · `HAS_ACTIVE_JOB` · `NOT_ELIGIBLE`/รหัสเหตุผล · `SELF_ORDER` · `INSUFFICIENT_COD_CREDIT` · `VALIDATION_ERROR` |
| `POST .../{id}/redispatch` | — | สร้างงานใหม่ให้ออเดอร์ของงาน `cancelled`/`failed` (ออเดอร์ต้องยังเรียกไรเดอร์ได้ — `FreshMarketService::redispatchRider` / `RiderDispatchService::createJobForSource`) | `INVALID_TRANSITION` · `REDISPATCH_FAILED` |

```json
{"success": true, "data": {"job": {"id": 501, "status": "completed"}}, "message": "ปล่อยเงินแล้ว งานปิดเป็นส่งสำเร็จ และแจ้งผู้ซื้อกับไรเดอร์แล้ว"}
```
```json
{"success": true, "data": {"job": {"id": 501, "status": "completed"}, "already_decided": true}, "message": "งานนี้ปล่อยเงินไปแล้ว"}
```
```json
{"success": false, "data": null, "message": "การส่งมอบนี้ปิดไปแล้ว", "error_code": "HANDOVER_FINAL"}
```

- กดซ้ำ: `release` หลังปล่อยแล้ว / `refund` หลังคืนแล้ว / `reassign` ให้ไรเดอร์คนเดิม = 200 `already_decided:true` (ไม่มีเงินขยับ)
  — รวมกรณีสองคำขอวิ่งพร้อมกัน: ตัวที่สองได้ 200 `already_decided:true` ถ้าผลตรงกับที่สั่ง · ผลอื่นไปแล้ว = 409 `HANDOVER_FINAL`
- `reassign` ตรวจ `rider_id` ก่อนเสมอ (ไม่ส่ง/ไม่ใช่ตัวเลข/ไม่มีไรเดอร์ = 422 `VALIDATION_ERROR` + `errors.rider_id`)
- สิทธิ์: แอดมิน (หน้าเว็บก็ `role:admin,super_admin` เท่านั้น — ไม่มีสิทธิ์ย่อยสำหรับการตัดสินเงิน)

### 9.6 ผู้ใช้ — ระงับ / ยกเลิกระงับ / รีเซ็ต PIN

| Endpoint | body | สิทธิ์ / กติกา |
|---|---|---|
| `POST users/{id}/suspend` | `{reason?}` ≤500 | `UserPolicy::block` (ห้ามตัวเอง → 403) · `UserSuspensionService` (ตัวเดียวกับเว็บ): ห้ามระงับตัวเอง/super admin → 409 `CANNOT_SUSPEND_SELF` / `CANNOT_SUSPEND_SUPER_ADMIN` · บัญชีทีมงาน (role `admin`/`moderator`) → **super admin เท่านั้น** ไม่ใช่ = 403 `STAFF_REQUIRES_SUPER_ADMIN` · ระงับ = เพิกถอน token แอปทั้งหมด + ปล่อยงานไรเดอร์ที่ค้าง |
| `POST users/{id}/unsuspend` | — | `UserPolicy::block` · บัญชีทีมงาน → super admin เท่านั้น (403 `STAFF_REQUIRES_SUPER_ADMIN`) |
| `POST users/{id}/reset-wallet-pin` | — | **super admin เท่านั้น** (เหมือนเว็บ) → `WalletService::adminResetPin` ล้าง PIN + ปลดล็อกกรอกผิด + log `pin_changed` ระดับ warning · ไม่มีกระเป๋า = 404 `WALLET_NOT_FOUND` |

```json
{"success": true, "data": {"user_id": 77, "suspended": true, "suspended_at": "2026-10-06T14:00:00+07:00", "already": false}, "message": "ระงับบัญชี สมชาย เรียบร้อย"}
```
```json
{"success": true, "data": {"user_id": 77, "wallet_id": 40, "has_pin": false, "locked": false}, "message": "รีเซ็ต PIN สำเร็จ ผู้ใช้สามารถตั้ง PIN ใหม่ได้"}
```
ระงับซ้ำ / ยกเลิกซ้ำ = 200 `already:true` (ไม่เขียนทับเหตุผลเดิม)

### 9.7 ตั๋วซัพพอร์ต — `approvals/tickets`

กองของแอป: `open` = ยังไม่ปิดและลูกค้ารอทีมงานตอบ (ยังไม่มีใครตอบ หรือข้อความล่าสุดมาจากลูกค้า) · `pending` = ยังไม่ปิดแต่ทีมงานตอบแล้ว รอลูกค้า — ย้ายกองเองตามคนพูดล่าสุด ไม่ต้องเปลี่ยนสถานะ · `closed` = `resolved` + `closed` · `all`

**`GET approvals/tickets?status=open|pending|closed|all&priority=low|medium|high|critical&search=`** (ค่าเริ่มต้น `open` · ด่วนก่อน แล้วรอนานสุดก่อน · `closed` = ล่าสุดก่อน)

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "id": 8, "ticket_number": "TKT-ABC-20261006-1234", "subject": "ถอนเงินไม่เข้า",
        "status": "open", "status_label": "เปิด", "bucket": "open",
        "priority": "high", "priority_label": "สูง", "category": "การเงิน",
        "user": {"id": 300, "name": "สมหญิง", "member_number": "TP000300"},
        "assigned_to": null, "replies_count": 0, "is_overdue": false,
        "created_at": "2026-10-05T13:00:00+07:00", "last_reply_at": null, "waiting_minutes": 1500
      }
    ],
    "current_page": 1, "last_page": 1, "per_page": 20, "total": 1
  }
}
```

**`GET approvals/tickets/{id}`** = รายการ + `description` · `resolution_notes` · `due_at` · `first_response_at` · `resolved_at` · `closed_at`
· `statuses` (ตัวเลือกที่ตั้งได้ + ป้าย) ·
```json
"messages": [
  {"id": null, "sender": "customer", "author": "สมหญิง", "message": "ถอนเงินเมื่อวานยังไม่เข้า", "is_internal_note": false, "at": "..."},
  {"id": 41, "sender": "staff", "author": "แอดมินเอ", "message": "เช็คกับฝ่ายการเงิน", "is_internal_note": true, "at": "..."}
]
```
(ข้อความแรก = คำอธิบายตอนเปิดตั๋ว · `is_internal_note: true` = บันทึกภายในจากหน้าเว็บ ลูกค้าไม่เห็น)

**`POST approvals/tickets/{id}/reply` `{message}`** (บังคับ ≤10,000) → `TicketService::addReply` (ตอบลูกค้า ไม่ใช่บันทึกภายใน · บันทึกเวลาตอบครั้งแรก · แจ้งลูกค้า) → **201**
```json
{"success": true, "data": {"reply": {"id": 42, "sender": "staff", "author": "แอดมินเอ", "message": "...", "is_internal_note": false, "at": "..."},
  "duplicate": false, "ticket": {"id": 8, "status": "open"}}, "message": "เพิ่มข้อความตอบกลับเรียบร้อยแล้ว"}
```
กันกดส่งซ้ำ: ข้อความเดิมจากแอดมินคนเดิมในตั๋วเดิมภายใน 60 วินาที → **200** `duplicate:true` คืนรายการเดิม (ไม่ส่งถึงลูกค้าซ้ำ)
· สองคำขอพร้อมกันถูกล็อกต่อ (ตั๋ว·แอดมิน·ข้อความ) — ตัวที่สองรอแล้วได้ `duplicate:true` · รอเกิน 5 วินาที = 409 `REPLY_IN_PROGRESS` (ลองใหม่ได้)

**`POST approvals/tickets/{id}/status` `{status, resolution_notes?}`** — `status` ∈ `open, in_progress, waiting_customer, resolved, closed` (ชุดเดียวกับเว็บ) → `TicketService::changeStatus`
```json
{"success": true, "data": {"id": 8, "status": "resolved", "status_label": "แก้ไขแล้ว", "already": false}, "message": "อัปเดตสถานะตั๋วเรียบร้อยแล้ว"}
```
สถานะเดิมอยู่แล้ว = 200 `already:true` (ไม่เรียก service ซ้ำ — ไม่แจ้ง/ขอคะแนนซ้ำ)

> แก้บั๊กที่มาด้วย: `NotificationService::notifyAdminNewTicket` / `notifyAdminUnassignedTicket` / `notifyAdminNewCommission` เดิม query `users.is_admin` (ไม่มีคอลัมน์นี้) → SQL error ถูก `TicketObserver` กลืน แอดมินไม่เคยได้แจ้งเตือนตั๋ว
> ตอนนี้ใช้ตัวเลือกผู้รับเดียวกับ `notifyAdminNewKyc` (super admin / role admin, super_admin / สิทธิ์ที่เกี่ยวข้อง · ไม่ถูกระงับ) · ตั๋วเพิ่ม role `moderator` + สิทธิ์ `manage_tickets`
> · บันทึกภายใน (`is_internal_note`) ไม่แจ้งลูกค้าอีกต่อไป (เดิมแจ้งพร้อมตัวอย่างข้อความภายใน) · ตัวอย่างข้อความตอบกลับตัดด้วย `mb_substr` (เดิมตัดไบต์กลางตัวอักษรไทย → แจ้งเตือนหายเงียบ)

### 9.8 คอมมิชชัน MLM (💸 เคลื่อนเงิน) — `approvals/mlm-commissions`

**`GET approvals/mlm-commissions?status=pending|approved|paid|rejected|all&type=`** (ค่าเริ่มต้น `pending` · `pending`/`approved` = เก่าสุดก่อน)

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "id": 700, "type": "direct_referral", "level": 1, "status": "pending", "status_label": "รออนุมัติ",
        "amount_thb": 100.0, "sales_amount_thb": 1000.0, "pv_amount": 0.0,
        "recipient": {"id": 77, "name": "ผู้รับคอม", "member_number": "TP000077"},
        "from_member": {"id": 51, "name": "เพื่อนที่สั่งซื้อ"}, "plan": "Default Plan",
        "source": {"type": "Order", "id": 9001},
        "created_at": "2026-10-06T11:00:00+07:00", "approved_at": null, "paid_at": null, "waiting_minutes": 180,
        "actions": {"can_approve": true, "can_pay": false}
      }
    ],
    "current_page": 1, "last_page": 1, "per_page": 20, "total": 1,
    "summary": {"pending_count": 2, "pending_amount_thb": 150.25, "approved_count": 1, "approved_amount_thb": 70.0}
  }
}
```

| Endpoint | ทำอะไร (ทางเดียวกับ `Admin\MlmCommissionController`) | ผล |
|---|---|---|
| `POST .../{id}/approve` | `MlmCalculationService::approvePendingCommissions([id])` — เฉพาะ `pending` | อนุมัติไปแล้ว/จ่ายแล้ว = 200 `already:true` · สถานะอื่น (เช่น rejected) = 409 `INVALID_STATUS` |
| `POST .../{id}/pay` | `MlmCalculationService::payApprovedCommissions([id])` — transaction ต่อรายการ · ล็อกแถวคอมด้วย primary key แล้วตรวจสถานะซ้ำ · เคยมีรายการ wallet ของคอมนี้ = แค่ปิดสถานะ (ไม่จ่ายซ้ำ) · หักกองทุน MLM ก่อน · ฝากเข้ากระเป๋าผ่าน `WalletService` (type `commission`) | ยังไม่อนุมัติ = 409 `NOT_APPROVED` · จ่ายแล้ว = 200 `already:true` · กองทุนไม่พอ/กระเป๋าผู้รับใช้ไม่ได้ = 409 `PAY_FAILED` (ไม่มีเงินขยับ) |

```json
{"success": true, "data": {"id": 700, "status": "paid", "amount_thb": 120.0, "already": false}, "message": "จ่ายคอมมิชชั่นแล้ว"}
```

- 🚫 ไม่มีการ `lockForUpdate` แบบค้นหาบน `mlm_commissions` เพิ่ม (กติกาโปรเจกต์: gap lock ชนกับ insert ของการแบ่งเงิน = deadlock) — ใช้เส้นทางเดียวกับหน้าเว็บทุกตัวอักษร
- สิทธิ์: แอดมิน (หน้าเว็บ `role:admin,super_admin` — ไม่มีสิทธิ์ย่อย)

### 9.9 ร้านปฏิเสธ/ไม่รับออเดอร์ที่ลูกค้าจ่ายเงินแล้ว — `approvals/shop-order-cases`

ร้านปฏิเสธ ยกเลิก หรือไม่กดรับออเดอร์ที่จ่ายเงินแล้ว = 1 เรื่องให้แอดมินตรวจเหตุผล (ทั้งร้าน e-commerce และตลาดไทยพร้อม) เงินลูกค้าคืนไปแล้วก่อนถึงคิวนี้ (ยกเว้น `not_accepted` ของร้าน e-commerce: ออเดอร์ยังไม่ถูกยกเลิก ร้านยังกดรับได้) — endpoint นี้ **ไม่เคลื่อนเงิน**
สิทธิ์: แอดมิน (เท่ากับหน้าเว็บ) · ตรรกะเดียวกับหน้าเว็บ `ShopOrderCaseService`

**`GET approvals/shop-order-cases?status=&kind=&shop_type=&search=&page=&per_page=`**

- `status` = `open` (ค่าเริ่มต้น) | `waiting_reason` | `accepted_reason` | `warned` | `penalized` | `voided` | `all`
- `kind` = `declined` ปฏิเสธ | `cancelled_after_accept` รับแล้วยกเลิก | `not_accepted` ไม่กดรับ
- `shop_type` = `order` ร้าน e-commerce | `fresh_market_order` ตลาดไทยพร้อม · `search` = เลขออเดอร์/ชื่อร้าน/ชื่อผู้ขาย/ชื่อลูกค้า

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "id": 31, "status": "open", "status_label": "รอแอดมินพิจารณา", "kind": "declined", "kind_label": "ปฏิเสธออเดอร์",
        "shop_type": "fresh_market_order", "shop_type_label": "ตลาดไทยพร้อม", "shop_name": "ร้านป้าดา",
        "order_id": 512, "order_number": "TSD261223ABCDE", "buyer": {"id": 77, "name": "ลูกค้า", "member_number": "TP000077"},
        "amount": 200.0, "waited_minutes": 12, "accepted_after_minutes": null,
        "reason_code": "out_of_stock", "reason": "สินค้าหมด - เหลือชิ้นเดียว", "reason_label": "สินค้าหมด",
        "reason_given_at": "2026-12-23T14:00:00+07:00", "channel": "app", "recent_case_count": 3,
        "penalty_stars": null, "admin_note": null, "admin_name": null, "resolved_at": null,
        "created_at": "2026-12-23T14:00:00+07:00", "opened_at": "2026-12-23T14:00:00+07:00", "waiting_minutes": 55
      }
    ],
    "current_page": 1, "last_page": 1, "per_page": 20, "total": 1
  }
}
```

- `reason = null` = ร้านไม่ได้เขียนเหตุผล (ไม่รับออเดอร์แล้วไม่ชี้แจงใน 24 ชั่วโมง) · `recent_case_count` = จำนวนเรื่องของร้านนี้ใน 90 วัน
- `waited_minutes` = ลูกค้ารอมากี่นาทีนับตั้งแต่จ่ายเงิน (ตลาดไทยพร้อม = ตั้งแต่สั่ง) **รวมช่วงที่ร้านปิด** เหมือนกันทุก `kind` — ส่วนเกณฑ์เปิดเรื่อง `not_accepted` นับเฉพาะเวลาที่ร้านเปิด
- 1 ออเดอร์ต่อ 1 ร้านมีเรื่องที่ยังไม่ตัดสินได้เรื่องเดียว: ร้านที่มีเรื่อง `not_accepted` ค้างอยู่แล้วกดปฏิเสธ → `id` เดิม แต่ `kind`/`reason`/`channel` เปลี่ยน (เหตุผลที่เขียนไว้ก่อนต่อท้ายใน `reason`)
- `shop_name` ของผู้ขายรุ่นเก่าที่ไม่มีหน้าร้าน = `ผู้ขาย <ชื่อ> (ไม่มีหน้าร้าน)` · สินค้าของแพลตฟอร์มเอง (Official Shop) ไม่เปิดเรื่อง `not_accepted`
- `accepted_after_minutes` มีค่า = ร้านมากดรับทีหลัง (รับช้า) · `reason`/`admin_note` เป็นข้อความที่คนพิมพ์ ต้องแสดงเป็นตัวอักษรล้วน

**`GET approvals/shop-order-cases/{id}`** = ฟิลด์ข้างบน +

```json
{
  "seller": {"id": 51, "name": "เจ้าของร้าน", "member_number": "TP000051"},
  "rating": {"average": 4.67, "count": 3, "penalty_options": [{"stars": 1, "average_after": 3.75}, {"stars": 2, "average_after": 4.0}, {"stars": 3, "average_after": 4.25}, {"stars": 4, "average_after": 4.5}]},
  "history": [{"status": "voided", "status_label": "ยกเลิกผลพิจารณาแล้ว", "stars": null, "note": "ตรวจใหม่", "admin_name": "แอดมิน", "at": "2026-12-23T15:00:00+07:00"}],
  "actions": {"can_decide": true, "can_void": false}
}
```

- ลดดาว = นับเป็นรีวิว N ดาวเพิ่ม 1 รายการ · `penalty_options` = ดาวที่เลือกได้พร้อมคะแนนหลังลด · `penalty_options = []` = ออเดอร์นี้ลดดาวร้านไปแล้วในอีกเรื่องหนึ่ง (ซ่อนตัวเลือกลดดาว) · `rating = null` = ร้านถูกลบแล้วหรือผู้ขายไม่มีหน้าร้าน (ตักเตือนได้ ลดดาวไม่ได้)

| Endpoint | body | ผล |
|---|---|---|
| `POST .../{id}/decide` | `decision` = `accept` เหตุผลสมควร / `warn` ตักเตือน / `penalize` ลดดาว · `penalty_stars` 1–4 (บังคับเมื่อ `penalize`) · `admin_note` ≤ 500 ตัว (บังคับเมื่อ `warn`/`penalize` ร้านเห็นข้อความนี้) | ผลเดิมซ้ำ = 200 `already_decided:true` · ผลอื่น = 409 `ALREADY_DECIDED` · ร้านยังไม่ชี้แจง = 409 `WAITING_REASON` · ดาวที่ไม่ทำให้คะแนนลด = 422 `STARS_TOO_HIGH` · ไม่มีหน้าร้าน/ร้านถูกลบ = 409 `SHOP_NOT_FOUND` · ออเดอร์นี้ลดดาวร้านไปแล้ว = 409 `ALREADY_PENALIZED` |
| `POST .../{id}/void` | `admin_note` (ไม่บังคับ) | คืนดาวให้ร้านเท่าเดิม แล้วพิจารณาใหม่ได้ · ยังไม่มีผล = 409 `NOT_DECIDED` |

```json
{"success": true, "data": {"id": 31, "status": "penalized", "status_label": "ลดดาวแล้ว", "penalty_stars": 1, "already_decided": false}, "message": "บันทึกผลพิจารณาแล้ว"}
```

- จำกัด 60 ครั้ง/นาที · ร้านได้รับแจ้งเตือนทุกครั้งที่ผลเปลี่ยน · แจ้งแอดมินแบบรวม (type `shop_order_case`, `event: admin_review`, `count`, `case_id` เมื่อมีเรื่องเดียว)

---

## 10. Refunds — คืนเงินบางรายการ / ส่วนที่เหลือ / หลังออเดอร์เสร็จ (💸 เคลื่อนเงิน · 2026-10-10)

> ไฟล์ route: `routes/admin_api_refunds.php` · controller: `Api\Admin\Refunds\OrderRefundsController`
> เงินขยับผ่าน `App\Services\Refunds\FreshMarketRefundService` (ตลาดไทยพร้อม) / `ShopRefundService` (ร้านค้า) / `RefundRequestService` (คำขอ) — ตัวเดียวกับกล่อง "คืนเงิน" ในหน้ารายละเอียดออเดอร์บนเว็บแอดมิน
> `{channel}` = `fresh_market` (ตาราง `fresh_market_orders`) | `shop` (ตาราง `orders`) · สิทธิ์: แอดมิน (`admin.api`)

### กติกาเงิน (ทุกช่องทาง)

- ยอดต่อบรรทัดมาจาก **snapshot ตอนสั่ง/ตอนแบ่งเงิน** (ตลาดไทยพร้อม: `fresh_market_order_items.line_total/platform_fee/cashback_amount` · ร้านค้า: `earnings_ledger.breakdown.items[]`) — อัตรา GP ปัจจุบันไม่มีผล
- คืนครั้งที่ทำให้จำนวนของบรรทัดครบ = ได้ **ส่วนที่เหลือพอดี** (ไม่มีเศษสตางค์ตกค้าง) · ยอดคืนรวม **ไม่เกินที่ผู้ซื้อจ่าย − ที่คืนไปแล้ว** (`OVER_CAP`)
- ก่อนปล่อยเงินให้ร้าน: ลดเงินพักของร้าน + GP ที่จะเก็บ · หลังปล่อยเงิน: กระเป๋า fee คืน GP ของบรรทัด + หักกระเป๋าร้าน (ไม่พอ = หนี้ `wallet_debts`)
- แคชแบ็คที่จ่ายแล้วของบรรทัด → เรียกคืนจากผู้ซื้อ (หักจากเงินคืนที่เพิ่งได้ · ไม่พอ = หนี้)
- **ค่าส่ง/ค่าไรเดอร์ไม่คืน** ตามรายการสินค้า — `refund_delivery: true` (แอดมินเท่านั้น · ไรเดอร์ส่งสำเร็จแล้วเท่านั้น) = **แพลตฟอร์มรับภาระ** ไม่เรียกคืนจากไรเดอร์
- `extra_amount` = เงินชดเชยเพิ่ม **คนที่กดให้เป็นคนออก**: แอดมินกด = แพลตฟอร์ม (กระเป๋า fee) · ร้านกด/ร้านยื่นคำขอเอง = ร้าน — ไม่ย้อน GP · ผลอยู่ใน `extra_funded_by` (`platform`|`seller`)
- ส่วนแบ่ง GP (CEO/คีย์แมน/20 ชั้น/กระเป๋ากลาง) และค่าแนะนำที่จ่ายไปแล้ว → **เรียกคืนตามสัดส่วนของรายการที่คืนทันที** (กระเป๋าไม่พอ = หนี้) รวมอยู่ใน `money.share_clawback`
- `restock: true` = คืนสต็อกของรายการที่คืนเงิน (**ค่าเริ่มต้นไม่คืน** — ให้คนกดเลือกทุกครั้ง)
- หนี้ของร้านหักจากยอดขายครั้งถัดไปอัตโนมัติ (ทั้งร้าน e-commerce และตลาดไทยพร้อม)
- คืนครบทั้งออเดอร์: ตลาดไทยพร้อม = เรียกค่าแนะนำเพื่อนคืน (ถ้าออเดอร์นี้เป็นออเดอร์แรกที่จ่ายค่าแนะนำ) · ร้านค้า = ส่งต่อ `RefundService::processFullRefund` (หักยอดที่คืนบางส่วนไปแล้ว + เรียกส่วนแบ่ง/ค่าแนะนำที่เหลือคืน)
- คืนครบทุกรายการ **ก่อนร้านส่งมอบของ** (ตลาดไทยพร้อม) / ก่อนจัดส่ง (ร้านค้า) = **ยกเลิกออเดอร์** ทางเดิม (คืนสต็อก + ยกเลิกไรเดอร์)
- ร้านค้าจ่ายด้วยเหรียญ (`coins`) = `refund_method: "manual"` · `payout_status: "pending_manual"` → แอดมินโอนเองแล้วกด `mark-paid`
- `idempotency_key` (A–Z a–z 0–9 `_-:.` ≤ 100) ซ้ำในออเดอร์เดียวกัน = ได้ผลเดิม `replayed: true` (ไม่คืนซ้ำ) — **แอปควรสร้าง UUID ต่อการกดหนึ่งครั้ง**

### `GET refunds/orders/{channel}/{orderId}` — รายการที่คืนได้

```json
{
  "success": true,
  "data": {
    "channel": "fresh_market", "order_id": 501, "order_number": "TSD261010ABCDE",
    "phase": "before_release", "phase_label": "ก่อนปล่อยเงินให้ร้าน",
    "refundable": true, "blocked_reason": null, "refund_status": "partial",
    "goods_paid": 130.0, "goods_refunded": 50.0, "goods_remaining": 80.0,
    "delivery": {"fee": 40.0, "refunded": 0.0, "remaining": 40.0, "refundable": true, "admin_only": true},
    "seller_direct_allowed": true,
    "lines": [
      {"item_id": 9001, "title": "ผักบุ้งจีน", "quantity": 2, "refunded_quantity": 1, "remaining_quantity": 1,
       "unit_price": 50.0, "line_total": 100.0, "refunded_amount": 50.0}
    ],
    "refunds": [{"id": 12, "total_amount": 50.0, "phase": "before_release", "is_full": false, "money": {"gp_reversed": 5.0, "...": 0.0}}]
  }
}
```

`phase`: `before_release` (ระบบพักเงิน) · `seller_cash` (COD นัดรับ ร้านถือเงินสด) · `after_release` (ปล่อยเงินแล้ว) · `mixed` (ร้านค้าหลายร้าน บางร้านโอนแล้ว)
ร้านค้ามี `refund_method` (`wallet`|`manual`) และ `lines[].seller_id` เพิ่ม

### `POST refunds/orders/{channel}/{orderId}` — คืนเงิน

```json
{
  "lines": [{"item_id": 9001, "quantity": 1}],
  "all_remaining": false,
  "extra_amount": 0,
  "refund_delivery": false,
  "restock": false,
  "reason": "ผักเน่า 1 กำ",
  "idempotency_key": "6f0c3b9e-1f2a-4c55-9a77-0b1c2d3e4f50"
}
```

ตอบ `201` (คำขอซ้ำ = `200` + `replayed: true`):

```json
{
  "success": true, "message": "คืนเงินแล้ว",
  "data": {
    "replayed": false,
    "refund": {
      "id": 13, "channel": "fresh_market", "order_id": 501, "order_number": "TSD261010ABCDE",
      "phase": "before_release", "phase_label": "ก่อนปล่อยเงินให้ร้าน", "is_full": false,
      "items_amount": 50.0, "extra_amount": 0.0, "delivery_amount": 0.0, "total_amount": 50.0,
      "refund_method": "wallet", "payout_status": "completed", "reason": "ผักเน่า 1 กำ", "initiated_role": "admin",
      "lines": [{"item_id": 9001, "title": "ผักบุ้งจีน", "quantity": 1, "amount": 50.0}],
      "money": {"gp_reversed": 5.0, "vat_reversed": 0.0, "pool_reversed": 0.0, "cashback_clawback": 0.0,
                "seller_held_reduced": 45.0, "seller_wallet_clawback": 0.0, "seller_debt": 0.0,
                "referral_clawback": 0.0, "share_clawback": 0.0, "platform_borne": 0.0},
      "created_at": "2026-10-10T10:00:00+07:00"
    }
  }
}
```

| `error_code` | HTTP | ความหมาย |
|---|---|---|
| `OVER_QUANTITY` / `ITEM_NOT_FOUND` / `INVALID_LINES` | 422 | จำนวนเกินที่เหลือ / ไม่ใช่รายการของออเดอร์นี้ |
| `OVER_CAP` | 422 | ยอดรวมเกินที่ผู้ซื้อจ่าย − ที่คืนไปแล้ว (หรือเงินชดเชยเกินรายได้ที่ร้านรอรับ) |
| `NOTHING_TO_REFUND` | 422 | ไม่ได้เลือกรายการ/ยอด |
| `PAYMENT_NOT_COLLECTED` | 409 | ยังไม่มีเงินเข้าระบบ (COD ยังไม่จ่าย/ไรเดอร์ยังไม่นำส่ง) |
| `ALREADY_REFUNDED` / `ORDER_CANCELLED` | 409 | คืนครบแล้ว / ยกเลิกแล้ว |
| `DELIVERY_NOT_REFUNDABLE` / `DELIVERY_ALREADY_REFUNDED` | 422 / 409 | ไรเดอร์ยังไม่ส่งสำเร็จ / คืนค่าส่งไปแล้ว |
| `NOT_DISTRIBUTED` | 409 | ร้านค้าส่งด้วยไรเดอร์ที่ยังรอส่งมอบ (เงินพักยังไม่แบ่ง) — ยกเลิกทั้งใบแทน |
| `USE_FULL_REFUND` | 422 | ร้านค้า: คืนครบทุกรายการพร้อมค่าส่ง/เงินชดเชยในครั้งเดียวไม่ได้ — คืนค่าส่ง/ชดเชยแยกก่อน แล้วค่อย `all_remaining` |
| `OVER_SELLER_REQUEST` | 422 | อนุมัติเงินชดเชยเกินที่ร้านยื่นไว้ (ร้านเป็นผู้ออกเงิน) |
| `SELLER_NEEDS_APPROVAL` | 403 | (ฝั่งร้าน) ปล่อยเงินให้ร้านแล้ว → แอป v1 แปลงเป็นคำขอให้แอดมินอัตโนมัติ (`202`) |
| `WALLET_INACTIVE` | 409 | กระเป๋าผู้ซื้อถูกระงับ (ไม่มีเงินขยับ) |
| `HANDOVER_PENDING` | 409 | (คืนครบก่อนส่งมอบ = ยกเลิก) งานไรเดอร์รอตัดสินการส่งมอบ |

### คิวคำขอคืนเงิน

| Endpoint | ทำอะไร |
|---|---|
| `GET refunds/requests?status=open\|pending\|escalated\|approved\|rejected\|all&channel=` | คิว (ค่าเริ่มต้น `open` = pending + escalated · เก่าสุดก่อน) · แต่ละแถวมี `buyer`, `photo_url`, `waiting_minutes` |
| `GET refunds/requests/{id}` | รายละเอียด + `order` (= ผลของ preview ด้านบน) |
| `GET refunds/requests/{id}/photo` | รูปประกอบ (private disk · ต้องแนบ token) |
| `POST refunds/requests/{id}/approve` body `{lines?, all_remaining?, extra_amount?, refund_delivery?, restock?, note?}` | คืนเงินจริง (ไม่ระบุ = ตามคำขอ · คำขอไม่ระบุรายการ/ยอด = คืนทุกรายการที่เหลือ) · idempotency key = `request-{id}` · อนุมัติแล้ว = ผลเดิม · **แอดมินที่เป็นผู้ซื้อของคำขอเอง = 403 `SELF_APPROVAL`** |
| `POST refunds/requests/{id}/reject` body `{note}` | ไม่อนุมัติ · ตัดสินแล้ว = 409 `REQUEST_CLOSED` |
| `POST refunds/{refundId}/mark-paid` body `{reference}` | บันทึกว่าโอนคืนเอง (manual) แล้ว · ไม่ใช่ manual = 409 `NOT_MANUAL` |

```json
{"success": true, "data": {"request": {"id": 7, "status": "approved", "status_label": "อนุมัติคืนเงินแล้ว", "refund_id": 14, "...": "..."}, "refund": {"id": 14, "total_amount": 40.0, "...": "..."}}, "message": "อนุมัติและคืนเงินแล้ว"}
```

### ฝั่งผู้ซื้อ/ร้าน (แอปลูกค้า `/api/v1/*` — อ้างอิง)

| Endpoint | ใคร | หมายเหตุ |
|---|---|---|
| `POST refunds/requests` multipart `{channel, order_id, reason(≥5), photo? (jpg/png/webp ≤ 5MB), lines[]?, amount?}` | ผู้ซื้อ | ทีละคำขอต่อออเดอร์ (`REQUEST_EXISTS` 409) · ภายใน `refunds.buyer_request_days` วัน (ค่าเริ่มต้น 7) หลังได้รับของ |
| `GET refunds/requests` · `GET refunds/requests/{id}/photo` | ผู้ซื้อ (+ร้านของออเดอร์ สำหรับรูป) | คนอื่น = 404 |
| `GET seller/refunds/requests?status=open` | ร้าน | คำขอของออเดอร์ร้านตัวเอง |
| `POST seller/refunds/requests/{id}/approve\|reject` | ร้าน | ปล่อยเงินแล้ว (นอกหน้าต่าง `refunds.seller_direct_window_hours`, ค่าเริ่มต้น 0) → `202 {escalated: true}` ส่งต่อแอดมิน |
| `GET\|POST seller/refunds/{channel}/{orderId}` | ร้าน | คืนเงินเอง (ไม่ใช่ร้านของออเดอร์ = 403) · หลังปล่อยเงิน = สร้างคำขอให้แอดมิน `202` · คืนค่าส่งไม่ได้ |

แจ้งเตือน: ผู้ซื้อ/ร้านได้แจ้งเตือนในแอป (ภาษาไทย ผ่าน `NotificationService` → Expo push) — **ไม่มี LINE push** (โควต้า 300/เดือน)

---

## 11. ศูนย์ปฏิบัติการสด (Live Ops) — `live-ops/*` (อ่านอย่างเดียว · branch `feat/live-ops-api-2026-10-10`)

> ใช้ร่วมกัน: Warroom หน้า `/live` (แผนที่ 3D) + แอปแอดมิน Flutter · ยังไม่มี broadcasting → **poll ภาพรวมทุก 3–5 วินาที**
> โค้ด: `App\Http\Controllers\Api\Admin\LiveOps\LiveOpsController` → `App\Services\AdminApp\LiveOps\{LiveOpsSnapshot, LiveOpsDetail}` · ค่าตั้ง `config/live_ops.php`
> **สัญญานี้ล็อกแล้ว** — เพิ่มฟิลด์ได้ ห้ามเปลี่ยนชื่อ/ความหมายฟิลด์เดิม (ฟิลด์ที่ขึ้นป้าย "เพิ่มเติม" ในโค้ด = ส่วนเสริม แอปไม่ต้องใช้ก็ได้)

กติกาของหมวดนี้

- พิกัดเป็นทศนิยม WGS84 (`lat`, `lng`) · แอดมินเห็นพิกัด **จริง** (ไม่ปัด) · **แถวที่พิกัดใช้ไม่ได้ (ไม่มี / 0,0 / นอกช่วง) ถูกตัดออกจากรายการ** — ไม่มีการส่ง 0
  (งานที่ถูกตัดเพราะพิกัดเสียนับไว้ใน `stats.jobs_without_coordinates` · ไรเดอร์ที่พิกัดเสียยังถูกนับใน `stats.riders_*`)
- ภาพรวม cache **4 วินาที ใช้ร่วมทุกแอดมิน** (`snapshot_ttl_seconds`) — `server_time`/`generated_at` และ `jobs[].age_seconds` คำนวณใหม่ทุกคำตอบ · `computed_at` = เวลาที่คำนวณจริง
- หมวดที่อ่านไม่ได้ = ชื่อหมวดอยู่ใน `degraded[]` (`jobs` | `riders` | `stores` | `stats` | `demand_today`) และค่าของหมวดเป็น `[]` **ยกเว้น `stats` ที่เป็น `null`** (ตอบ HTTP 200 ตามปกติ — แอปต้องรับ `stats: null` ได้ และห้ามโชว์เป็นเลข 0) — แยก "ไม่มีข้อมูล" กับ "อ่านไม่ได้"
- เพดานต่อหมวด: ไรเดอร์ 3,000 · ร้าน 5,000 · งาน 1,000 รวมทุกแบบ (งานที่ยังไม่จบมาก่อน · งานที่เพิ่งจบใช้ที่ที่เหลือ ไม่เกิน 300) — ถูกตัดแล้ว `truncated.{riders|stores|jobs} = true` (`truncated.jobs` ดูเฉพาะงานที่ยังไม่จบ — งานที่เพิ่งจบถูกตัดไม่ขึ้นธง) · **สถิติงาน** นับจากฐานข้อมูลทั้งหมด ไม่ติดเพดาน
- **สถิติไรเดอร์** (`stats.riders_*`) นับจากรายชื่อไรเดอร์ที่โหลดในรอบนั้น: `truncated.riders = true` = นับได้ไม่ครบ (อย่างน้อยเท่านี้) · `degraded` มี `riders` = `riders_*` เป็น `null` ทั้งที่ `stats` ยังเป็น object
- หมวดที่พึ่งหมวด `jobs`: เมื่อ `degraded` มี `jobs` → `stats.jobs_without_coordinates` = `null` · `stores[].active_jobs` = 0 และ `riders[].current_job_id` = `null` แปลว่า **ไม่ทราบ** ไม่ใช่ไม่มีงาน
- ความเร็ว `speed_kmh` = กม./ชม. (แอปไรเดอร์ส่งมาเป็น กม./ชม.) · `heading` = องศาตามเข็มจากทิศเหนือ · ทิศ/ความเร็ว/แบตมีเฉพาะช่วงที่ไรเดอร์มีงาน (ตาราง `rider_locations`) และไม่เก่ากว่า 10 นาที — คนว่าง = `null` เป็นเรื่องปกติ
- ความยินยอม: `riders[].location_consent` (ไรเดอร์ยินยอมแชร์ตำแหน่งระหว่างงาน) · `jobs[].customer_share_location` + `customer_live` (มีเฉพาะลูกค้ายินยอม + งานกำลังวิ่ง + อัปเดตไม่เกิน 2 นาที)
- เส้นทางย้อนหลังอ่านเฉพาะข้อมูลในนโยบายเก็บตำแหน่ง (`rider.location_retention_days` ค่าเริ่มต้น 30 วัน) และย่อเหลือ ≤ 500 จุด (เก็บจุดแรก/สุดท้าย)
- 404 = `{success:false, error_code:"NOT_FOUND"}` · 500 = `error_code:"SERVER_ERROR"` ข้อความไทย (ไม่หลุดข้อความ exception)

### 11.1 `GET live-ops/snapshot`

```json
{
  "success": true,
  "data": {
    "generated_at": "2026-10-10T12:00:00+07:00", "server_time": "2026-10-10T12:00:00+07:00", "computed_at": "2026-10-10T11:59:58+07:00",
    "riders": [
      {"id": 12, "name": "สมชาย ใจดี", "vehicle": "motorcycle", "lat": 13.7563, "lng": 100.5018,
       "heading": 90.0, "speed_kmh": 32.0, "accuracy_m": 6.5, "battery": 77,
       "availability": "busy", "stale": false, "last_ping_at": "2026-10-10T11:59:40+07:00", "current_job_id": 501}
    ],
    "stores": [
      {"id": "shop:7", "kind": "shop", "name": "ร้านกาแฟ", "lat": 13.7465, "lng": 100.5348, "open": true, "mobile": false, "active_jobs": 1},
      {"id": "fresh:3", "kind": "fresh_market", "name": "รถเข็นผลไม้", "lat": 13.7611, "lng": 100.5122, "open": true, "mobile": true, "active_jobs": 0}
    ],
    "jobs": [
      {"id": 501, "code": "JOB261010123456", "status": "accepted", "status_label": "ไรเดอร์รับงานแล้ว", "step": 1,
       "rider_id": 12, "store_name": "ร้านกาแฟ",
       "pickup": {"lat": 13.7465, "lng": 100.5348}, "drop": {"lat": 13.73, "lng": 100.54},
       "customer_live": null,
       "distance_km": 2.4, "distance_source": "valhalla", "eta_minutes": 7,
       "total_fee": 45.0, "rider_earnings": 38.0, "shop_bonus": 10.0, "rider_total": 48.0,
       "has_route": true, "handover_status": null, "recent": false, "age_seconds": 600, "alerts": [],
       "times": {"created_at": "…", "offer_sent_at": null, "accepted_at": "…", "picked_up_at": null,
                 "delivered_at": null, "completed_at": null, "cancelled_at": null, "failed_at": null}}
    ],
    "stats": {
      "riders_online": 1, "riders_busy": 1, "riders_stale": 0,
      "jobs_by_status": {"pending": 2, "accepted": 1, "picking_up": 0, "picked_up": 0, "delivering": 0, "delivered": 0, "awaiting_release": 1},
      "pending_over_sla": 1, "delivered_today": 2,
      "avg_accept_seconds_today": 120, "avg_delivery_minutes_today": 21.5, "delivery_fees_today": 90.0
    },
    "demand_today": [[100.54, 13.73]],
    "truncated": {"riders": false, "stores": false, "jobs": false},
    "degraded": []
  }
}
```

| ฟิลด์ | นิยาม |
|---|---|
| `riders` | ไรเดอร์ที่ส่งตำแหน่งภายใน 24 ชม. + ไรเดอร์ที่มีงานกำลังวิ่ง · `availability` = `online` \| `busy` \| `offline` · `stale` = ตำแหน่งเงียบเกิน `gps_lost_timeout_seconds` ของตลาดไทยพร้อม (ค่าเริ่มต้น 120 วินาที) · `current_job_id` = งานสถานะ accepted/picking_up/picked_up/delivering |
| `stores` | `id` = `"shop:<vendor_stores.id>"` (จุดรับของ `pickup_latitude/longitude`) หรือ `"fresh:<fresh_market_sellers.id>"` · ร้านเคลื่อนที่ใช้ตำแหน่งปัจจุบัน · `open` = ร้านค้า active + ใช้งานอยู่ / ร้านตลาดไทยพร้อมเปิดอยู่ตาม `isOpenNow()` และไม่ถูกระงับ · `active_jobs` = งานที่ยังไม่จบของร้านนั้น |
| `jobs` | งานที่ยังไม่จบทั้งหมด (รวม `delivered`, `awaiting_release`) + งานที่จบ (completed/cancelled/failed) ภายใน 30 นาที (`recent: true`) |
| `jobs[].step` | 0 pending · 1 accepted · 2 picking_up · 3 picked_up · 4 delivering · 5 delivered **และ** awaiting_release (ดู `status`) · 6 completed · **-1** cancelled/failed |
| `jobs[].store_name` | ชื่อร้านจาก `stores` (จับคู่ผ่านออเดอร์ต้นทาง) ไม่งั้น = ชื่อจุดรับของในงาน |
| `jobs[].eta_minutes` | เวลาถึง **เป้าหมายตอนนี้** (ก่อนรับของ = ถึงร้าน · หลังรับของ = ถึงผู้รับ) จากระยะเส้นตรง × `rider.road_factor` ÷ ความเร็ว (GPS ถ้า ≥ 8 กม./ชม. ไม่งั้นเฉลี่ยตามรถ: มอเตอร์ไซค์ 25) · ไม่มีไรเดอร์/งานจบ = `null` · เพิ่มเติม: `eta_drop_minutes` = ถึงผู้รับ |
| `jobs[].handover_status` | สถานะ `delivery_handovers` (`waiting` … `disputed` · `released` · `refunded`) — งานแบบเดิมที่ไม่ต้องสแกน = `null` |
| `jobs[].alerts` | `pending_over_sla` รอไรเดอร์เกิน 5 นาที · `pickup_too_long` รับงานแล้วยังไม่รับของเกิน 30 นาที · `delivery_too_long` รับของแล้วยังไม่ถึงเกิน 45 นาที · `gps_stale` งานวิ่งอยู่แต่ GPS ไรเดอร์เงียบ/ระบบหยุดงานเพราะ GPS หาย (`degraded` มี `riders` = ดูได้เฉพาะงานที่ระบบหยุดเพราะ GPS หาย · ไม่มีธงนี้จึงไม่ได้แปลว่า GPS ปกติ) · `awaiting_release_long` รอปลดเงินเกิน 24 ชม. · `disputed` ผู้ซื้อร้องเรียน (เกณฑ์ปรับได้ใน `config/live_ops.php`) — งานที่จบแล้ว = `[]` |
| `stats.jobs_by_status` | จำนวนงานที่ **ยังไม่จบ** ตามสถานะ (เติม 0 ครบ 7 สถานะ) · งานจบวันนี้ดู `completed_today` / `cancelled_today` / `failed_today` (เพิ่มเติม) |
| `stats.*_today` | ตั้งแต่เที่ยงคืนเวลาไทย · `delivered_today` = ส่งถึงแล้ววันนี้ (delivered / awaiting_release / completed) · `avg_accept_seconds_today` = สร้างงาน → ไรเดอร์รับ · `avg_delivery_minutes_today` = รับของ → ส่งถึง · `delivery_fees_today` = ผลรวม `total_fee` ของงานที่ส่งถึงวันนี้ |
| `demand_today` | (เพิ่มเติม) จุดส่งของงานที่สร้างวันนี้ `[[lng, lat], …]` ปัด 3 ตำแหน่ง (~100 ม.) สำหรับชั้นความหนาแน่น |

### 11.2 `GET live-ops/jobs/{id}`

```json
{
  "success": true,
  "data": {
    "job": { "…": "รูปเดียวกับ snapshot.jobs[] (พิกัดร้าน/ผู้รับเสีย = null)" },
    "detail": { "…": "RiderJob::toApiDetail(null) — มุมมองแอดมินเต็ม (ชื่อ/ที่อยู่/เบอร์ผู้รับ, timeline, cod, รูปหลักฐาน, rider)" },
    "route_polyline": "…encoded…", "route_precision": 6,
    "trail": [{"lat": 13.7465, "lng": 100.5348, "at": "2026-10-10T11:40:00+07:00", "speed_kmh": 28.0}],
    "legs": {"pickup_straight_km": null, "pickup_est_km": null, "delivery_km": 2.4,
             "remaining_km": 1.16, "remaining_target": "drop", "eta_minutes": 3},
    "handover": {"required": true, "status": "rider_confirmed", "status_label": "ไรเดอร์สแกนแล้ว รอผู้ซื้อยืนยัน", "…": "…"},
    "dispatch_attempts": [{"rider_id": 15, "rider_name": "ไรเดอร์ B", "sent_at": "…", "status": "rejected"}]
  }
}
```

- `route_polyline` = เส้นทางถนนร้าน → ผู้รับ (encoded polyline precision 6) — ไม่มี/เสีย = `null`
- `trail` = GPS ของไรเดอร์ **ระหว่างงานนี้** (`rider_locations.job_id`) ≤ 500 จุด
- `legs`: `pickup_straight_km` / `pickup_est_km` = ไรเดอร์ → ร้าน เส้นตรง / × road_factor (เฉพาะก่อนรับของ) · `delivery_km` = ร้าน → ผู้รับ ตามถนน (`distance_km`) · `remaining_km` = ระยะถึง `remaining_target` (`store` \| `drop` \| `null`) — หลังรับของถ้าไรเดอร์อยู่ห่างเส้นทางไม่เกิน 300 ม. นับตามเส้นทางที่เหลือ (`remaining_method: "route"`) ไม่งั้นเส้นตรง × road_factor · `eta_minutes` = ถึงเป้าหมายตอนนี้ · เพิ่มเติม: `eta_drop_minutes`, `route_km`, `speed_kmh_used`, `speed_source` (`gps` \| `average`)
- `handover` = แถวส่งมอบแบบเต็ม (ไม่มี secret/รหัส · รูปบอกแค่ `has_arrival_photo` / `has_waited_photo`) — งานแบบเดิม = `null`
- `dispatch_attempts` = ประวัติการเสนองาน (≤ 50 รายการล่าสุด) · เพิ่มเติม: `status_label`, `responded_at`, `response_seconds`
- เพิ่มเติม: `rider` (รูป snapshot.riders[] — พิกัดเสีย = lat/lng `null`), `steps[]` (`key`, `label`, `at`, `seconds_from_prev`, `state`: done/current/upcoming/skipped), `consent`

### 11.3 `GET live-ops/riders/{id}`

```json
{
  "success": true,
  "data": {
    "rider": {"…": "รูป snapshot.riders[]", "phone": "0812345678", "phone_masked": "081•••5678",
              "joined_at": "2026-09-30T10:00:00+07:00", "rating": 4.8},
    "today": {"completed_jobs": 2, "earnings_total": 96.0, "distance_km": 6.7},
    "trail": [{"lat": 13.7563, "lng": 100.5018, "at": "…", "speed_kmh": 20.0}]
  }
}
```

- `rider.phone` = เบอร์เต็ม (แอดมินเท่านั้น — แอปควรโชว์ `phone_masked` ก่อนแล้วกดเปิด) · `joined_at` = วันอนุมัติ (ไม่มี = วันสมัคร) · `rating` = `null` เมื่อยังไม่มีคนให้คะแนน
- `today.completed_jobs` / `earnings_total` = งาน completed วันนี้ · รายได้ = `rider_earnings` + `shop_bonus` · `distance_km` = ระยะตาม GPS วันนี้ (เก็บเฉพาะช่วงมีงาน) — เพิ่มเติม: `job_distance_km` (ผลรวมระยะงานที่ส่งถึง), `delivered_jobs`, `earnings`, `shop_bonus`
- `trail` = GPS 30 นาทีล่าสุด (`rider_trail_minutes`) ≤ 500 จุด · เพิ่มเติม: `current_job` (`id`, `code`, `status`, `status_label`)
- index ใหม่ที่หมวดนี้ใช้: `rider_jobs(updated_at)` + `riders(last_location_update)` (migration `2026_10_10_090000`)

---

## 12. คิวเงินที่ต้องมีสิทธิ์ `approve_withdrawals` — `finance/*` (💸 เคลื่อนเงิน · v6)

> ไฟล์ route: `routes/admin_api_money.php` · ตรรกะเดียวกับหน้าเว็บของแต่ละคิว (เรียก service/controller ตัวเดียวกัน)
> ไม่มีสิทธิ์ = 403 `PERMISSION_DENIED` ทุก endpoint รวมการดู · ตัดสินไม่ได้ (มีคนทำไปแล้ว / ข้อมูลเปลี่ยน / เป็นของตัวเอง) = 409 `NOT_ALLOWED` พร้อมข้อความไทย
> รูปทุกใบอยู่บน private disk ต้องแนบ token · จำกัด 60 ครั้ง/นาที (`recheck` 10 ครั้ง/นาที)

### 12.1 สลิปเติมเงิน — `finance/topup-slips`

| Endpoint | หมายเหตุ |
|---|---|
| `GET ?tab=pending\|overpaid\|recent&page=&per_page=` | + `counts.{pending,overpaid}`, `company_account` (บัญชีที่เงินต้องเข้า) |
| `GET /{id}` | แถวเดิม + `slips[]` (เก่า → ใหม่: `no`, `image_url`, `attached_at`, `check`), `slips_key`, `credit_max`, `actions` |
| `GET /{id}/slips/{no}` | รูปสลิป |
| `POST /{id}/approve` `{slips_key, credit_amount?}` | เติมเงิน 1 ครั้ง · ไม่ระบุยอด = ยอดที่แจ้ง · เกิน `credit_max` = 422 |
| `POST /{id}/reject` `{slips_key, reason}` | `reason` 3–500 ตัว ลูกค้าเห็น |
| `POST /{id}/recheck` | ส่ง SlipOK ตรวจอีกรอบ (ผ่านครบ = เติมเงินเอง) |
| `POST /{id}/resolve-overpay` `{note?}` | ทำเครื่องหมายว่าจัดการส่วนที่โอนเกินแล้ว |

- `slips_key` ไม่ตรง = ลูกค้าแนบสลิปใหม่ระหว่างดู → 409 `NEW_SLIP` พร้อม `data` ชุดล่าสุดให้แสดงทันที
- `check` = `null` เมื่อระบบยังไม่ได้ตรวจ · `check.amount` = ยอดที่อ่านจากสลิป · บิลใบเดียวและหลายใบใช้รูปเดียวกัน

### 12.2 บัญชีรับเงิน — `finance/payout-accounts`

`GET ?status=pending|needs_proof|rejected|verified&search=` · `GET /{id}/proof` · `POST /{id}/verify {fingerprint}` · `POST /{id}/reject {fingerprint, reason}`

- `name_match`: `true`/`false` = ชื่อบัญชีเทียบชื่อ KYC · `null` = ไม่มีชื่อ KYC ให้เทียบ · `is_mine: true` = ของตัวเอง ตรวจไม่ได้
- ผู้ใช้แก้บัญชีหรือเปลี่ยนรูประหว่างตรวจ → `fingerprint` ไม่ตรง = 409

### 12.3 คำขอจดทะเบียน VAT — `finance/vat-requests`

`GET ?status=pending|approved|rejected` · `GET /{id}/document` · `POST /{id}/approve {registry_checked: true}` · `POST /{id}/reject {reason}`

- `same_tax_id_stores[]` = ร้านของเจ้าของคนอื่นที่ใช้เลขเดียวกัน · ต้องเทียบทะเบียนกรมสรรพากรก่อนอนุมัติ

### 12.4 ถอนรายได้เจ้าของบอท — `finance/owner-payouts`

`GET ?status=processing|paid|cancelled` · `POST /{id}/paid` (โอนจากแอปธนาคารแล้ว · คำขอตัวเอง = 409) · `POST /{id}/cancel {reason}`

- โอนจริง = `net_amount` (หลังหักภาษี `tax`)

### 12.5 สี่กระเป๋าและรอบโอน

- `GET finance/withdrawals` รับ `wallet_type=personal|market|shop|rider` และ `due=1` (ถึงวันโอนแล้วยังไม่โอน) · แต่ละแถวมี `wallet_type`, `wallet_label`, `payout_date`, `payout_date_text`, `is_due`
- `GET finance/wallets/system-stats` มี `by_type[]` = `type`, `label`, `count`, `balance`, `payout_days`, `next_payout_date` · แถวใน `GET finance/wallets` มี `type`, `type_label`

## 13. รุ่นของแอป — เช็กอัปเดตและส่งไฟล์รุ่นใหม่ (2026-12-27)

แอปเช็กรุ่นจากเว็บเรา ไม่ใช่ GitHub Releases (repo แอปเป็นส่วนตัว แอปจึงได้ 404 แล้วไม่เคยเสนออัปเดต)

### `GET app/update` (admin token)

```json
{ "data": { "latest": {
  "version": "0.5.1", "build": 9, "published_at": "2026-12-27T09:00:00+07:00",
  "notes": ["..."],
  "files": [ { "abi": "arm64-v8a", "name": "thaipromptadmin-0.5.1-9-arm64-v8a.apk", "size": 45600000, "sha256": "...", "url": "https://..." } ],
  "page_url": "https://.../admin/mobile-pair#app-download"
} } }
```

- `latest: null` = ยังไม่มีรุ่นบนเว็บ · แอปเทียบรุ่นเอง แล้วเลือกไฟล์ตาม ABI ของเครื่อง
- ไฟล์อยู่ในโฟลเดอร์ชื่อสุ่ม บอกเฉพาะแอดมิน · ห้ามเอาลิงก์ไปใส่หน้าสาธารณะหรือ log
- หน้าโหลดสำหรับเครื่องที่ยังไม่มีแอป: หลังบ้าน → แอปมือถือ → จับคู่แอปแอดมิน

### `POST app/releases/{build}/files/{abi}` · `POST app/releases/{build}/publish` (GitHub Actions เท่านั้น)

- `Authorization: Bearer <OIDC token ของ GitHub Actions>` audience `thaiprompt-admin-app-release` — ไม่มีรหัสลับ ดู `config/services.php` → `admin_app_release`
- รับเฉพาะ `release.yml` / `publish-website.yml` ของ repo แอป จาก `main` หรือ tag รุ่น · ไม่ผ่าน = **401** `IDENTITY_REJECTED`
- files: `{"url": "<ลิงก์ชั่วคราวของไฟล์ใน GitHub Release>", "sha256": "..."}` → **เว็บไปดึงไฟล์เอง** จาก `release-assets.githubusercontent.com` เท่านั้น · ABI: `arm64-v8a` (ต้องมี) `armeabi-v7a` `x86_64`
- ไม่รับไฟล์ที่ส่งเข้ามาตรง ๆ: จากเครื่องของ GitHub ผ่าน Cloudflare ได้แค่ ~120 KB/วินาที แล้วสายหลุดก่อนครบ · ลิงก์มีลายเซ็นในตัว ห้ามเขียนลง log
- publish: `{"version": "0.5.1", "files": {"arm64-v8a": "<sha256>"}, "notes": ["..."]}` → เปิดให้โหลดเมื่อไฟล์ครบทุกตัวในรายการ · ไฟล์ไม่ครบ/รุ่นต่ำกว่าที่มี = **422** `RELEASE_REJECTED`
- เก็บรุ่นล่าสุดกับรุ่นก่อนหน้า ที่เหลือลบเอง

## 14. ศูนย์รวมกระเป๋าเงิน · ประเภทสมาชิก · บทบาทและสิทธิ์ (2026-12-27)

> ข้อมูลและกติกาชุดเดียวกับหน้าเว็บ `/admin/wallet/all`, `/admin/users`, `/admin/roles`
> (`AdminWalletDirectory`, `MemberDirectory`, `AdminPermissionCatalog`) · list ทุกตัวแบ่งหน้าแบบแบน ตัวเลขบนแท็บส่งมากับหน้า 1 เท่านั้น

### 14.1 กระเป๋าเงิน — `finance/wallets/*`

ทุก endpoint ใต้ `finance/wallets` ยกเว้น `system-stats` ต้องมีสิทธิ์ `view_all_wallets` หรือ `manage_wallets` (ไม่มี = 403 `PERMISSION_DENIED`)
· **(เปลี่ยน)** เดิม `GET /`, `/transactions`, `/{id}` เปิดได้ทุกแอดมิน ทั้งที่เว็บกันไว้

| Endpoint | หมายเหตุ |
|---|---|
| `GET /directory?view=members\|wallets` | `members` = หนึ่งแถวต่อคน (`total`, `wallets[]`, `pending_withdrawal`, `active_debt`, `restricted`) · `wallets` = หนึ่งแถวต่อใบ (รูป WalletResource + `pending_withdrawal`) |
| ↳ ตัวกรอง | `search` `type=personal\|market\|shop\|rider` `status=active\|locked\|suspended` `attention=withdrawal\|debt\|restricted` `min_balance` `max_balance` `sort` (`-balance` = มากไปน้อย ใช้ค่าจาก `sorts[]`) |
| ↳ หน้า 1 เพิ่ม | `sort`, `sorts[]`, `attentions[]`, `status_counts` (คีย์ว่าง = ทั้งหมด), `by_type[]` |
| `GET /members/{user}` | `member`, `stats`, `wallets[]`, `transactions[]` (15), `withdrawals[]` (5), `payout_accounts[]` (เลขบัญชีปิดบัง), `debts[]`, `can{adjust, review_withdrawals, reset_pin}` · เปิดบัญชีที่ลบแล้วได้ |
| `GET /adjustments?user_id=&wallet_id=&action=&search=` | แอดมินคนไหนเติม/หักเงินใคร เพราะอะไร |
| `GET /logs?user_id=&wallet_id=&severity=&search=` | ล็อก ปลดล็อก PIN ผิด (ไม่ส่ง IP/อุปกรณ์) |
| `GET /transactions` | **เพิ่มตัวกรอง** `user_id` `wallet_type` `direction=in\|out` · แถวเพิ่ม `type_label` `status_label` `is_incoming` `wallet_type` `wallet_label` `user_name` `link_label` `related_user_id` |

- `POST /{id}/adjust` ต้องส่ง header `Idempotency-Key` (คีย์ใหม่ต่อการกดยืนยัน 1 ครั้ง ใช้คีย์เดิมตอนส่งซ้ำ) และควรส่ง `expected_balance` = ยอดที่แอดมินเห็น

### 14.2 สมาชิก — `users/*`

- `GET users/directory?view=all|self|bot|staff|suspended|review&type=&role=&rank_id=&search=&sort=newest|oldest|name` — แถว = AdminUserListResource เดิม + `member_number` `role_label` `is_bot` `types[]` (`key`,`label`,`name`,`note`) `issues[]` (`title`,`fix`) · หน้า 1 เพิ่ม `views[]` `types[]` `sorts[]`
- **(เปลี่ยน)** `GET users` และ `GET users/{id}` ส่งก้อน `wallet` เฉพาะแอดมินที่เปิดกระเป๋าได้ (ข้อ 14.1)
- `GET users/{id}` ฟิลด์เดิมครบ + ข้างบน + `kyc` `email_deliverable` `line_connected` `blocked_reason` `blocked_by_name` `network` `staff.permissions[]` (null = ไม่ใช่ทีมงาน) `wallets` (null = ผู้เปิดไม่มีสิทธิ์ดูกระเป๋า) `can{open_wallet, change_access}`

### 14.3 บทบาทและสิทธิ์ — แก้ได้เฉพาะ Super Admin

| Endpoint | หมายเหตุ |
|---|---|
| `GET roles` | แอดมินทุกคนดูได้ · `roles[]` (`access`, `users`, `gives[]`, `editable`, `is_legacy`, `fingerprint`), `permissions[]`, `types[]`, `super_admins`, `can_edit` |
| `PUT roles/{id}/permissions` `{permissions[], fingerprint}` | มีผลกับทีมงานทุกคนที่ใช้สิทธิ์ตามบทบาทนั้น |
| `GET users/{id}/access` | `roles[]` ที่เลือกได้, `needs_relink`, `follows_role`, `permissions[].direct`, `locked_reason`, `fingerprint` |
| `PUT users/{id}/access/role` `{role, fingerprint}` | ผูก `role_id` ให้ตรงเสมอ → ได้สิทธิ์ของบทบาทนั้นด้วย (`roles[].gives`) |
| `PUT users/{id}/access/permissions` `{permissions[], use_role_permissions, fingerprint}` | ส่งเฉพาะสิทธิ์ที่มีผลจริง 8 ข้อ · สิทธิ์อื่นที่ถืออยู่คงไว้ตามเดิม |

- `fingerprint` ไม่ตรง = มีคนแก้ระหว่างเปิดดู → 409 `STALE` ให้โหลดใหม่ · ผิดกติกา = 409 `NOT_ALLOWED`
- แก้ของตัวเองหรือของ Super Admin ไม่ได้ · ตั้ง `super_admin` และบทบาทรุ่นเก่าไม่ได้
