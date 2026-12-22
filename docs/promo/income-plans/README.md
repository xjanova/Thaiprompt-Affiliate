# ชุดภาพ "แผนรายได้ Thaiprompt" (13 หน้า A4 แนวตั้ง + PDF)

เจ้าของสั่ง 22 ธ.ค. 2569: "สร้างเอกสาร เป็นภาพให้เป็นมืออาชีพ เพื่อชี้แจง รายได้ และแผนรายได้ ของแต่ละแบบ ทั้งหมด แยกเป็นหลายภาพแบบดูเข้าใจง่าย มีตัวอย่างให้ครบ"

- สร้างใหม่: `python docs/promo/income-plans/build.py` (ต้องมี Chrome, `playwright`, `Pillow`) → `out/` (ไม่เข้า git)
- สคริปต์ตรวจเอง: ผลรวมเงินตรงกันทุกบาท · ข้อความไม่ล้นหน้า · รูปโหลดครบ
- ตัวละครใช้ภาพเดิมใน `public/images/signup/`

## ที่มาของตัวเลข (production 22 ธ.ค. 2569)

| หน้า | ที่มา |
|---|---|
| ร้านค้า / 1 ออเดอร์ | `PricingEngine` โหมด markup (GP บวกบนราคาร้าน) · `pricing.gp_free=1` · `payout_settings.holding_days=7` |
| ไรเดอร์ | `rider.base_fee=10` `per_km_fee=10` `free_km=1` `rider_share_percent=80` · `RiderJob::failedHalfFee()` |
| 5 ชั้น / ยศ | `unilevel_levels=5/3/2/1/1` · `volume_retention_*` · `max_commission_percentage=50` · `ranks.bonus_multiplier` |
| GP / 20 ชั้น / คีย์แมน | `GpSplitService` — ค่าบริหารระบบ 30 · คีย์แมน 20 · สายงาน 50 |
| ดูดวง | `fortune_telling_settings` (39→5, 99→10+2, เว็บจันทรา 10%/5%) · `FortuneCommissionService::isEligibleRecipient()` |
| ไลฟ์ / บริการ | `gifts.*` · `services.platform_fee_percentage=10` `provider_pv_percentage=5` |
| ถอนเงิน | `wallet_settings` (2.5% ต่ำสุด 10 สูงสุด 500 · ภาษี 3% ตั้งแต่ 1,000) |

GP 10% ในตัวอย่างเป็นตัวเลขสมมติ — อัตราจริงและวันเริ่มเก็บยังไม่ประกาศ
