<?php

namespace App\Services;

use App\Jobs\ProcessDeepFortuneReadingJob;
use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\SmsCheckerDevice;
use App\Models\SmsPaymentNotification;
use App\Models\UniquePaymentAmount;
use App\Services\Payment\PaymentService;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SMS Payment Service
 *
 * จัดการ business logic สำหรับระบบชำระเงินผ่าน SMS Checker
 * รวม: ประมวลผล notification, ถอดรหัส, ตรวจสอบลายเซ็น, สร้าง unique amount, ทำความสะอาดข้อมูล
 */
class SmsPaymentService
{
    /** @var array<int, true> บิลดูดวงที่ส่งกล่อง "ตัดบิลเรียบร้อย" ไปแล้วในคำขอนี้ (ดู sendPaidBoxOnce) */
    private array $paidBoxSent = [];

    /**
     * ประมวลผล SMS payment notification ที่ได้รับจาก Android App
     *
     * @param  array  $payload  ข้อมูล payload ที่ถอดรหัสแล้ว
     * @param  SmsCheckerDevice  $device  อุปกรณ์ที่ authenticate แล้ว
     * @param  string  $ipAddress  IP ของ client
     * @return array ผลลัพธ์ success/failure
     */
    public function processNotification(array $payload, SmsCheckerDevice $device, string $ipAddress): array
    {
        return DB::transaction(function () use ($payload, $device, $ipAddress) {
            // ตรวจสอบ nonce ซ้ำ (ป้องกัน replay attack)
            $existingNonce = DB::table('sms_payment_nonces')
                ->where('nonce', $payload['nonce'])
                ->exists();

            if ($existingNonce) {
                Log::warning('SMS Payment: พบ nonce ซ้ำ (replay attack)', [
                    'nonce' => $payload['nonce'],
                    'device_id' => $device->device_id,
                ]);

                return [
                    'success' => false,
                    'message' => 'Duplicate request (nonce already used)',
                ];
            }

            // บันทึก nonce
            DB::table('sms_payment_nonces')->insert([
                'nonce' => $payload['nonce'],
                'device_id' => $device->device_id,
                'used_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // สร้าง notification record
            $notification = SmsPaymentNotification::create([
                'bank' => $payload['bank'],
                'type' => $payload['type'],
                'amount' => $payload['amount'],
                'account_number' => $payload['account_number'] ?? '',
                'sender_or_receiver' => $payload['sender_or_receiver'] ?? '',
                'reference_number' => $payload['reference_number'] ?? '',
                'sms_timestamp' => date('Y-m-d H:i:s', $payload['sms_timestamp'] / 1000),
                'device_id' => $device->device_id,
                'nonce' => $payload['nonce'],
                'status' => 'pending',
                'raw_payload' => json_encode($payload),
                'ip_address' => $ipAddress,
            ]);

            // อัพเดทกิจกรรมล่าสุดของอุปกรณ์
            $device->update([
                'last_active_at' => now(),
                'ip_address' => $ipAddress,
            ]);

            // พยายามจับคู่อัตโนมัติสำหรับ credit transactions
            $matched = false;
            $fortuneReadingHandled = false;
            $specialAmountHandled = false;
            $matchedModel = null; // เก็บ model ที่ match ได้เพื่อส่งกลับให้แอพแสดงบิล
            $matchedModelType = null;
            $closedBillReview = false; // 🧾 ยอดตรงกับบิลอีคอมเมิร์ซที่ปิด/ยกเลิกไปแล้ว → ปักธงให้แอดมินแล้ว

            // 🗑️ (2026-08-29, owner "มันมาก่อกวนอีกแล้ว โอน 1 สตางค์") เศษสตางค์ = ก่อกวน ไม่ใช่การจ่ายเงิน
            //
            //   เคสจริง PSID 27885437957776628 คืน 2026-08-28→29: โอน 0.55 → 0.35 → 0.03 → **0.01**
            //   ทั้งหมดค้างเป็น 'pending' ตลอดกาล เพราะจับคู่บิลไหนไม่ได้เลย → รกคิวที่แอดมินต้องไล่ดู
            //
            //   ✅ ปลอดภัยเพราะยอดบิลที่เล็กที่สุดที่ระบบออกได้คือ **฿1.01**
            //      (createPartialTopupBill ใช้ base = max(1, floor(ส่วนที่ขาด)) + ทศนิยม 01-99)
            //      ⇒ ต่ำกว่า ฿1.00 ไม่มีทางเป็นยอดของบิลจริงได้ ไม่ว่าจะเป็นบิลเต็มหรือบิลเติมส่วนต่าง
            //
            //   ปิดสวิตช์/ปรับเพดานได้ที่ config('smschecker.min_credit_amount')
            $minCredit = (float) config('smschecker.min_credit_amount', 1.00);
            if ($notification->type === 'credit' && $minCredit > 0 && (float) $notification->amount < $minCredit) {
                // ⚠️ ตารางนี้ไม่มีคอลัมน์ notes — เหตุผลเก็บไว้ใน log อย่างเดียว (อย่าเผลอเขียนฟิลด์ที่ไม่มี)
                $notification->forceFill(['status' => 'rejected'])->save();

                Log::warning('🗑️ SMS Payment: ยอดเศษสตางค์ → ตีตกทันที ไม่เข้าคิวจับคู่', [
                    'notification_id' => $notification->id,
                    'amount' => $notification->amount,
                    'min_credit' => $minCredit,
                    'sender' => $notification->sender_or_receiver,
                    'bank' => $notification->bank,
                ]);

                return [
                    'success' => true,
                    'message' => 'Amount below minimum — recorded as rejected',
                    'data' => [
                        'notification_id' => $notification->id,
                        'status' => 'rejected',
                        'matched' => false,
                        'fortune_reading' => false,
                        'special_amount' => false,
                        'matched_transaction_id' => null,
                    ],
                    'matched_model' => null,
                    'matched_model_type' => null,
                ];
            }

            // 🌙 (2026-09-15) ขั้นที่ 0: ยอดนี้เป็นของเว็บ จันทรา.online ไหม (Thaiprompt จองยอดให้ทั้งสองเว็บ)
            //   บัญชีเดียวกัน + มือถือ SMS เครื่องเดียวกัน → SMS ยอดของจันทราก็วิ่งมาที่นี่ด้วย
            //   ต้องเช็ค "ก่อน" ทุกด่านจับคู่ของเรา (fortune / อีคอมเมิร์ซ / โอนขาด / ยอดพิเศษ / orphan)
            //   ไม่งั้นเงินก้อนเดียวถูกตัดบิลทั้งสองเว็บ หรือถูกเตือนว่าเป็นเงินกำพร้าทั้งที่มีเจ้าของ
            //   ✅ ไม่ชนบิลเรา: generate() ไม่แจกยอดที่จันทรายังอ้างสิทธิ์อยู่ให้บิลของเรา (เงื่อนไขเดียวกัน)
            if ($notification->type === 'credit') {
                $externalClaim = UniquePaymentAmount::findJuntrawebClaim(
                    (float) $notification->amount,
                    $notification->sms_timestamp
                );

                if ($externalClaim !== null) {
                    return $this->recordExternalSitePayment($notification, $externalClaim);
                }
            }

            if ($notification->type === 'credit') {
                // 🔒 (2026-12-18) บิลดูดวง/ยอดพิเศษ/เงินดูดวงกำพร้า เป็นของแพลตฟอร์ม — รับเงินเข้าบัญชีแพลตฟอร์มเท่านั้น
                //   เดิมทุกด่านดูดวงไม่ดูว่า SMS มาจากเครื่องของใคร → เงินเข้าบัญชีร้านค้าที่ยอดบังเอิญตรง
                //   (หรือร้านที่ถือคีย์เครื่องตัวเองยิง SMS ปลอม) ตัดบิลดูดวงของแพลตฟอร์มได้
                //   ตอนนี้: เครื่องร้านค้า → จับคู่เฉพาะบิลอีคอมเมิร์ซของร้านตัวเอง (attemptMatch กรองร้านอยู่แล้ว)
                $platformDevice = $device->isAdminDevice();

                // ขั้นที่ 1: ตรวจสอบว่าเป็นยอดดูดวง (unique amount ที่สร้างจาก conversation)
                $fortuneReadingHandled = $platformDevice && $this->handleFortuneReadingPayment($notification);

                // ขั้นที่ 1.5: บิลเพิ่งถูกตัดไปก่อน SMS ใบนี้ถึง (แอดมิน/แอพกดอนุมัติระหว่างรอ)
                //   → SMS ใบนี้คือหลักฐานของบิลนั้น ผูกให้ ไม่ใช่เงินกำพร้า
                if (! $fortuneReadingHandled && $platformDevice) {
                    $fortuneReadingHandled = $this->attachSmsToRecentlyCutBill($notification) !== null;
                }

                // ดึง FortuneReading ที่ match ได้ เพื่อส่งกลับให้แอพแสดงบิล
                if ($fortuneReadingHandled && $notification->matched_transaction_id) {
                    $matchedModel = FortuneReading::find($notification->matched_transaction_id);
                    $matchedModelType = 'fortune_reading';
                }

                if (! $fortuneReadingHandled) {
                    // ขั้นที่ 2: จับคู่กับ UniquePaymentAmount / PaymentTransaction (อีคอมเมิร์ซ)
                    $autoConfirm = config('smschecker.auto_confirm_matched', true);
                    $matched = $notification->attemptMatch($autoConfirm);

                    // ดึง PaymentTransaction ที่ match ได้
                    if ($matched && $notification->matched_transaction_id) {
                        $matchedModel = PaymentTransaction::find($notification->matched_transaction_id);
                        $matchedModelType = 'payment_transaction';
                    }

                    // 🧾 (2026-10-13) ยอดจองของบิลอีคอมเมิร์ซตรงเป๊ะ แต่บิล/ออเดอร์ถูกปิดไปแล้ว
                    //   attemptMatch ปักธงให้แอดมินคืนเงินแล้ว (เดิมเคสนี้ตอบ matched=true ด่านด้านล่างจึงไม่เคยเห็นเงินก้อนนี้)
                    //   → ข้ามด่านกู้ของดูดวงด้านล่าง ห้ามหยิบเงินก้อนนี้ไปตัดบิลอื่นหรือปักธงซ้ำ
                    $closedBillReview = ! $matched && $notification->isClosedBillReview();
                }

                // 🎯 ขั้นที่ 2.5 (2026-09-02, บิล FTU-260902-E0187) บิล "โอนขาด" — ลูกค้าโอนตาม
                //    "เลขที่บอทพูด" ไม่ใช่เลขที่ QR จอง → ยอดไม่ตรง UPA → ตกร่องเงียบ
                //    วางไว้ "หลัง" ทั้ง fortune-UPA และ ecommerce match — เป็นด่านกู้ ไม่ใช่ด่านหลัก
                //    (ห้ามวางก่อน ไม่งั้นยอดของอีคอมเมิร์ซอาจโดนบิลดูดวงดูดไปก่อน)
                if ($platformDevice && ! $fortuneReadingHandled && ! $matched && ! $closedBillReview) {
                    $partialOwner = $this->findPartialTopupOwner($notification);

                    if ($partialOwner !== null) {
                        $creditBefore = (float) ($partialOwner->partial_paid_total ?? 0);
                        $fortuneReadingHandled = $this->handleFortuneReadingPayment($notification, $partialOwner);

                        if ($fortuneReadingHandled) {
                            // 📒 ยอดสะสมต้องสะท้อนเงินที่รับมาจริงทั้งก้อน (รายงานรายได้อ่านจากฟิลด์นี้)
                            //   compare-and-swap: ถ้ามี notification ฝาแฝดชิงบวกไปแล้ว ค่าจะไม่ตรง
                            //   → update 0 แถว = ไม่บวกซ้ำ (handleFortuneReadingPayment กันด้าน
                            //     side-effect ไว้ด้วย Cache lock แล้ว แต่บรรทัดนี้อยู่นอก lock)
                            try {
                                FortuneReading::where('id', $partialOwner->id)
                                    ->where('partial_paid_total', $creditBefore)
                                    ->update([
                                        'partial_paid_total' => round($creditBefore + (float) $notification->amount, 2),
                                    ]);
                            } catch (\Throwable $e) {
                                Log::warning('💰 Partial recovery: อัปเดต partial_paid_total ไม่สำเร็จ (บิลตัดไปแล้ว)', [
                                    'reading_id' => $partialOwner->id,
                                    'error' => $e->getMessage(),
                                ]);
                            }

                            if ($notification->matched_transaction_id) {
                                $matchedModel = FortuneReading::find($notification->matched_transaction_id);
                                $matchedModelType = 'fortune_reading';
                            }
                        }
                    }
                }

                if ($platformDevice && ! $fortuneReadingHandled && ! $matched && ! $closedBillReview) {
                    // ขั้นที่ 3: ตรวจจับยอดพิเศษ (เช่น 29.99 = ดูดวง)
                    // สร้าง FortuneReading อัตโนมัติเป็น "บิลลอย" ถ้า match ไม่ได้กับ unique amount
                    $specialAmountHandled = $this->handleSpecialAmount($notification);

                    if ($specialAmountHandled && $notification->matched_transaction_id) {
                        $matchedModel = FortuneReading::find($notification->matched_transaction_id);
                        $matchedModelType = 'fortune_reading';
                    }
                }

                // 🚨 Orphan fortune payment guard — ยอดอยู่ในช่วงดูดวงแต่ไม่มีบิลจับคู่
                //    เคสที่เกิด: บิลถูกยกเลิกไปแล้ว (auto/user) → ลูกค้ามาจ่ายข้ามวัน → SMS เข้า
                //    → ระบบไม่ match (เพราะ UPA cancelled/expired เกิน grace) → เงินค้าง
                //    Fix: flag notification + ส่ง FCM push ให้ admin ตรวจสอบ + จ่ายคืน/สร้าง reading manual
                if (! $fortuneReadingHandled && ! $matched && ! $specialAmountHandled && ! $closedBillReview) {
                    // ด่านเงินดูดวงกำพร้าทำงานก่อนเสมอ (พฤติกรรมเดิมทุกประการ — ปักธง + push แอดมิน)
                    //   เครื่องร้านค้า = ไม่ใช่เงินดูดวง → ข้ามไปด่านบิลอีคอมเมิร์ซที่ปิดแล้วของร้านเลย
                    $orphanFortuneFlagged = $platformDevice && $this->flagOrphanFortunePayment($notification);

                    // 🧾 (2026-10-13) ไม่ใช่ยอดดูดวง → ยอดตรงกับยอดจองของบิลอีคอมเมิร์ซที่ปิด/ยกเลิกไปแล้วไหม
                    //   → บอกแอดมินว่าเงินก้อนนี้ของออเดอร์ไหน (ไม่ผูกบิล) · ยอดดูดวงไม่ถูกแย่งไปชี้ออเดอร์คนอื่น
                    if (! $orphanFortuneFlagged) {
                        $closedBillReview = $notification->flagIfPaidToClosedBill();
                    }

                    // 🌐 (2026-11-03 FB web-only) หลังจุดตัด T0 รูป QR เก่ายังค้างในแชท FB → ลูกค้าโอนยอดแพ็กเกจไหนก็ได้
                    //   (Celtic 99 / ดูดวงเชิงลึก / สมาชิก) ทั้งที่ไม่มีบิลแล้ว → ปักธงให้แอดมินทุกราคาแพ็กเกจ
                    //   วาง "หลัง" ด่านบิลอีคอมเมิร์ซที่ปิดแล้ว — ยอดของร้านค้าที่ตรงราคาแพ็กเกจต้องชี้ไปที่ออเดอร์ก่อน
                    if ($platformDevice && ! $orphanFortuneFlagged && ! $closedBillReview) {
                        $orphanFortuneFlagged = $this->flagFbWebOnlyPackageOrphan($notification);
                    }
                }
            }

            Log::info('SMS Payment: ประมวลผล notification สำเร็จ', [
                'notification_id' => $notification->id,
                'bank' => $notification->bank,
                'type' => $notification->type,
                'amount' => $notification->amount,
                'matched' => $matched,
                'fortune_reading' => $fortuneReadingHandled,
                'special_amount' => $specialAmountHandled,
            ]);

            $message = $fortuneReadingHandled
                ? 'Fortune reading payment matched and processed'
                : ($matched ? 'Payment matched and confirmed'
                    : ($specialAmountHandled ? 'Special amount detected and processed'
                        : 'Notification recorded'));

            // ✅ matched ต้องเป็น true ทุกกรณีที่จับคู่ได้ (ทั้ง fortune + ecommerce + special)
            // เพื่อให้ Android app รู้ว่ามี order ใน response (app เช็ค data.matched)
            $anyMatched = $matched || $fortuneReadingHandled || $specialAmountHandled;

            return [
                'success' => true,
                'message' => $message,
                'data' => [
                    'notification_id' => $notification->id,
                    'status' => $notification->fresh()->status,
                    'matched' => $anyMatched,
                    'fortune_reading' => $fortuneReadingHandled,
                    'special_amount' => $specialAmountHandled,
                    'matched_transaction_id' => $notification->matched_transaction_id,
                ],
                // ส่ง matched model กลับเพื่อให้ controller แปลงเป็น RemoteOrderApproval ให้แอพแสดง
                'matched_model' => $matchedModel,
                'matched_model_type' => $matchedModelType,
            ];
        }, TransactionGuard::ATTEMPTS);
    }

    /**
     * 🌙 (2026-09-15) SMS ยอดนี้เป็นเงินของเว็บ จันทรา.online — บันทึกไว้ แต่ไม่จับคู่บิลของเรา
     *
     *   - status = 'external' → ทุกเส้นที่ไล่หา SMS ค้าง (pending / requires_admin_review) ข้ามเอง
     *     = ไม่มีการเตือน "เงินเข้าแต่หาบิลไม่เจอ" และแอดมินอนุมัติมือก็จะไม่หยิบไปผูกบิลเรา
     *   - ตอบแอพ SmsChecker ว่า matched:false + external_site ให้แอพจำไว้ว่าเงินก้อนนี้เป็นของเว็บไหน
     *
     * ⚠️ enum ของ status ต้องมี 'external' (migration 2026_09_15_100100) — ถ้ายังไม่ migrate
     *    ถอยไปใช้ 'rejected' (= "ไม่ใช่เงินของระบบนี้") ห้ามปล่อยค้าง 'pending' ให้เส้นอื่นหยิบไปตัดบิล
     */
    protected function recordExternalSitePayment(SmsPaymentNotification $notification, UniquePaymentAmount $claim): array
    {
        try {
            $notification->forceFill(['status' => 'external'])->save();
        } catch (\Illuminate\Database\QueryException $e) {
            Log::error("SMS Payment: enum status ยังไม่มี 'external' — ถอยไปใช้ 'rejected'", [
                'notification_id' => $notification->id,
                'hint' => 'ต้องรัน migration 2026_09_15_100100_add_external_status_to_sms_payment_notifications',
                'sql_error' => $e->getMessage(),
            ]);
            $notification->forceFill(['status' => 'rejected'])->save();
        }

        Log::info('🌙 SMS Payment: ยอดนี้เป็นของจันทรา.online — บันทึกไว้ ไม่จับคู่บิลของเรา', [
            'notification_id' => $notification->id,
            'amount' => $notification->amount,
            'reservation_id' => $claim->id,
            'reservation_ref' => $claim->external_ref,
            'reservation_status' => $claim->status,
            'bank' => $notification->bank,
        ]);

        return [
            'success' => true,
            'message' => 'Payment belongs to '.UniquePaymentAmount::EXTERNAL_SITE_JUNTRAWEB.' — recorded, not matched',
            'data' => [
                'notification_id' => $notification->id,
                'status' => $notification->status,
                'matched' => false,
                'fortune_reading' => false,
                'special_amount' => false,
                'matched_transaction_id' => null,
                'external_site' => UniquePaymentAmount::EXTERNAL_SITE_JUNTRAWEB,
            ],
            'matched_model' => null,
            'matched_model_type' => null,
        ];
    }

    /**
     * ถอดรหัส payload ที่เข้ารหัสด้วย AES-256-GCM จาก Android App
     *
     * รูปแบบข้อมูล: Base64(IV[12 bytes] + Ciphertext + AuthTag[16 bytes])
     *
     * @param  string  $encryptedData  ข้อมูลเข้ารหัส Base64
     * @param  string  $secretKey  secret key ของอุปกรณ์
     * @return array|null payload ที่ถอดรหัสแล้ว หรือ null ถ้าล้มเหลว
     */
    public function decryptPayload(string $encryptedData, string $secretKey): ?array
    {
        try {
            $combined = base64_decode($encryptedData);
            if ($combined === false || strlen($combined) < 12) {
                return null;
            }

            $ivLength = 12;  // GCM IV = 12 bytes
            $tagLength = 16; // GCM auth tag = 16 bytes

            $iv = substr($combined, 0, $ivLength);
            $cipherTextWithTag = substr($combined, $ivLength);

            // แยก ciphertext และ auth tag
            $tag = substr($cipherTextWithTag, -$tagLength);
            $cipherText = substr($cipherTextWithTag, 0, -$tagLength);

            // SECURITY: ใช้ PBKDF2 สร้าง encryption key (ตรงกับ Android CryptoManager)
            $key = $this->deriveKey($secretKey, 'encryption');

            $decrypted = openssl_decrypt(
                $cipherText,
                'aes-256-gcm',
                $key,
                OPENSSL_RAW_DATA,
                $iv,
                $tag
            );

            if ($decrypted === false) {
                Log::warning('SMS Payment: ถอดรหัสล้มเหลว (auth tag mismatch หรือ key ไม่ตรง)');

                return null;
            }

            $payload = json_decode($decrypted, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                Log::warning('SMS Payment: JSON ใน payload ไม่ถูกต้อง');

                return null;
            }

            return $payload;
        } catch (\Exception $e) {
            Log::error('SMS Payment: เกิดข้อผิดพลาดขณะถอดรหัส', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * ตรวจสอบลายเซ็น HMAC-SHA256
     *
     * ลายเซ็น = HMAC-SHA256(encrypted_data + nonce + timestamp, hmacKey)
     * hmacKey ถูก derive แยกจาก encryption key ผ่าน PBKDF2
     *
     * @param  string  $data  ข้อมูลที่ต้องตรวจสอบ
     * @param  string  $signature  ลายเซ็นที่ได้รับจาก client (Base64)
     * @param  string  $secretKey  secret key ของอุปกรณ์
     * @return bool ลายเซ็นถูกต้องหรือไม่
     */
    public function verifySignature(string $data, string $signature, string $secretKey): bool
    {
        // SECURITY: ใช้ dedicated HMAC key (แยกจาก encryption key)
        $hmacKey = $this->deriveKey($secretKey, 'hmac-signing');
        $expected = base64_encode(hash_hmac('sha256', $data, $hmacKey, true));

        return hash_equals($expected, $signature);
    }

    /**
     * Derive a strong key from secret using PBKDF2-SHA256
     *
     * ต้องตรงกับ Android CryptoManager.deriveKey() ทุกประการ:
     * - Algorithm: PBKDF2WithHmacSHA256
     * - Iterations: 100,000
     * - Key length: 256 bits (32 bytes)
     * - Salt: "thaiprompt-smschecker-v1:{context}"
     *
     * @param  string  $secret  Secret key string
     * @param  string  $context  Purpose context ('encryption' or 'hmac-signing')
     * @return string 32-byte derived key (raw binary)
     */
    private function deriveKey(string $secret, string $context = 'encryption'): string
    {
        $salt = "thaiprompt-smschecker-v1:{$context}";

        return hash_pbkdf2('sha256', $secret, $salt, 100000, 32, true);
    }

    /**
     * สร้าง unique payment amount สำหรับ transaction
     *
     * @param  float  $baseAmount  ราคาสินค้าเดิม
     * @param  int|null  $transactionId  ID ของ transaction
     * @param  string  $transactionType  ประเภท transaction
     * @param  int  $expiryMinutes  เวลาหมดอายุ (นาที)
     */
    public function generateUniqueAmount(
        float $baseAmount,
        ?int $transactionId = null,
        string $transactionType = 'order',
        ?int $expiryMinutes = null
    ): ?UniquePaymentAmount {
        $expiryMinutes = $expiryMinutes ?? config('smschecker.unique_amount_expiry', 30);

        return UniquePaymentAmount::generate(
            $baseAmount,
            $transactionId,
            $transactionType,
            $expiryMinutes
        );
    }

    /**
     * ดึง notifications ที่ยังไม่จับคู่
     *
     * @param  int  $limit  จำนวนสูงสุด
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getPendingNotifications(int $limit = 50)
    {
        return SmsPaymentNotification::where('status', 'pending')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }

    /**
     * ทำความสะอาดข้อมูลที่หมดอายุ
     *
     * - ยกเลิก PaymentTransaction และ Order ที่ unique amount หมดอายุ (30 นาที)
     * - ล้าง unique amounts ที่หมดอายุ → สถานะ 'expired'
     * - ลบ nonces เก่า (ตามค่า config nonce_expiry_hours)
     * - ล้าง pending notifications เก่า (> 7 วัน) → สถานะ 'expired'
     *
     * @return array สถิติการทำความสะอาด
     */
    public function cleanup(): array
    {
        $stats = [
            'cancelled_transactions' => 0,
            'cancelled_orders' => 0,
            'expired_amounts' => 0,
            'expired_fortune_readings' => 0,
            'deleted_nonces' => 0,
            'expired_notifications' => 0,
        ];

        // ========================================
        // ขั้นที่ 1: ยกเลิก PaymentTransaction และ Order ที่หมดเวลาชำระ (30 นาที)
        // ========================================

        // ดึง unique amounts ที่หมดอายุและยังเป็น 'reserved' (ไม่รวม fortune_reading)
        // fortune_reading มี grace period แยก → จัดการใน ขั้นที่ 1.5
        // 🐛 (2026-08-10) ต้องเผื่อ transaction_type = NULL ด้วย
        //    คอลัมน์นี้ nullable ไม่มี default (migration 2024_01_01_000001:80)
        //    ใน SQL `NULL != 'fortune_reading'` ให้ผลเป็น NULL ไม่ใช่ TRUE
        //    → แถวที่ transaction_type ว่างถูกกรองทิ้ง = **ไม่มีวันหมดอายุ**
        //    ค้างสถานะ reserved ถาวร และกินสล็อตเลขทศนิยม (01-99) ไปเรื่อย ๆ
        //    จนระบบสร้างยอดไม่ซ้ำไม่ได้ (ดู rule_verify_column_data_before_writing_filter)
        $expiredUniqueAmounts = UniquePaymentAmount::where('status', 'reserved')
            ->where('expires_at', '<=', now())
            ->where(function ($q) {
                $q->whereNull('transaction_type')
                    ->orWhere('transaction_type', '!=', 'fortune_reading');
            })
            ->get();

        foreach ($expiredUniqueAmounts as $uniqueAmount) {
            // 🐛 (2026-09-25) audit CC-02: เดิมเขียน 'expired' ลง payment_transactions.status และ orders.payment_status
            //    ซึ่งไม่อยู่ใน enum ของทั้ง 2 ตาราง → strict mode โยน SQLSTATE 1265 ทุก 5 นาที
            //    แถวที่พังทำให้ unique amount ไม่ถูกปล่อย (สล็อตทศนิยมเต็ม) และขั้นถัดไปไม่ถูกทำ
            //    ตอนนี้ใช้ค่าที่มีใน enum (transaction = cancelled, order.payment_status = failed)
            //    และครอบทีละแถว → แถวที่มีปัญหาไม่ลากแถวอื่น/ขั้นอื่นพังตาม
            try {
                $this->expireUnpaidTransaction($uniqueAmount->transaction_id, $uniqueAmount->id, $stats);
            } catch (\Throwable $e) {
                Log::error('SMS Payment cleanup: expire unique amount failed', [
                    'unique_amount_id' => $uniqueAmount->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // ========================================
        // ขั้นที่ 1.2: บิลรอชำระที่ยอดจองถูก generate() พลิกเป็น 'expired' ไปก่อน cleanup จะเห็น
        // ========================================
        // 🐛 (2026-10-13) UniquePaymentAmount::generate() พลิกยอดจองที่หมดเวลาทุกแถวเป็น 'expired' ทุกครั้งที่มีบิลใหม่
        //    แต่ขั้นที่ 1 หาเฉพาะ 'reserved' → บิลพวกนี้ไม่ถูกปิด ออเดอร์ค้าง pending ตลอดกาล คูปองถูกกินฟรี
        //    → หาจากฝั่งบิลแทน: บิลพร้อมเพย์/โอนที่ยังรอจ่าย ซึ่งยอดจองหมดเวลาแล้วและไม่มียอดจองที่ยังใช้ได้เหลือ
        //    เฉพาะบิลออเดอร์ (order_payment) — บิลเติมเงิน/ทาโรต์คงพฤติกรรมเดิม (ไม่ขยายผลเกินโจทย์ออเดอร์ค้าง)
        $strandedTransactionIds = PaymentTransaction::whereIn('status', ['pending', 'processing'])
            ->where('type', 'order_payment')
            ->whereIn('payment_method', ['promptpay', 'bank_transfer'])
            ->whereExists(function ($q) {
                $this->uniqueAmountOfTransaction($q)->where('unique_payment_amounts.status', 'expired');
            })
            ->whereNotExists(function ($q) {
                $this->uniqueAmountOfTransaction($q)->whereIn('unique_payment_amounts.status', ['reserved', 'used']);
            })
            ->orderBy('id')
            ->limit(500)
            ->pluck('id');

        foreach ($strandedTransactionIds as $transactionId) {
            try {
                $this->expireUnpaidTransaction((int) $transactionId, null, $stats);
            } catch (\Throwable $e) {
                Log::error('SMS Payment cleanup: expire stranded transaction failed', [
                    'transaction_id' => $transactionId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // ขั้นที่ 1.3: ออเดอร์ที่ไม่เคยจ่ายและไม่มียอดจองให้ขั้นที่ 1/1.2 เห็น (บัตร / ยังไม่เคยเปิดหน้าจ่าย)
        $this->expireAbandonedOrders($stats);

        // ========================================
        // ขั้นที่ 1.5: ล้าง FortuneReading ที่หมดเวลา (หลัง grace period)
        // ========================================
        // fortune_reading unique amounts หมดอายุ 60 นาที + grace period 30 นาที = 90 นาที
        // หลัง grace period → expire unique amount + ปิด FortuneReading conversation

        $expiredFortuneAmounts = UniquePaymentAmount::where('status', 'reserved')
            ->where('transaction_type', 'fortune_reading')
            ->where('expires_at', '<=', now()->subMinutes(30)) // grace period 30 นาที
            ->get();

        // ⚡ FCM service สำหรับแจ้งแอพ smschecker (best-effort)
        $fcmService = null;
        try {
            $fcmService = app(\App\Services\FcmNotificationService::class);
        } catch (\Throwable $e) {
            Log::warning('SmsPaymentService::cleanup — FCM service unavailable', [
                'error' => $e->getMessage(),
            ]);
        }

        foreach ($expiredFortuneAmounts as $uniqueAmount) {
            // ปิด FortuneReading ที่ยังรอชำระ
            $expiredReadings = FortuneReading::where('unique_payment_amount_id', $uniqueAmount->id)
                ->where('conversation_status', FortuneReading::STATUS_PENDING_PAYMENT)
                ->get();

            foreach ($expiredReadings as $reading) {
                // 🏷️ ระบุประเภทการยกเลิก = หมดอายุหลัง grace period (Phase J cron พลาดหรือยังไม่ทัน)
                $reading->setConversationState('cancelled_at', now()->toIso8601String());
                $reading->setConversationState('cancellation_reason', 'auto_expired_grace');

                $reading->update([
                    'conversation_status' => FortuneReading::STATUS_COMPLETED,
                ]);
                $stats['expired_fortune_readings']++;

                Log::info('SMS Payment: ปิดบิลดูดวงหมดเวลา (หลัง grace period)', [
                    'reading_id' => $reading->id,
                    'bill_reference' => $reading->bill_reference,
                    'unique_amount' => $uniqueAmount->unique_amount,
                    'cancellation_reason' => 'auto_expired_grace',
                ]);

                // 📡 แจ้ง smschecker app ทันที — กันบิลค้างใน UI รอ admin อนุมัติ
                if ($fcmService) {
                    try {
                        $fcmService->notifyFortuneReadingCancelled($reading);
                    } catch (\Throwable $fcmErr) {
                        Log::warning('SMS Payment: FCM cancelled push ล้ม (best-effort)', [
                            'reading_id' => $reading->id,
                            'error' => $fcmErr->getMessage(),
                        ]);
                    }
                }
            }

            // อัปเดต unique amount เป็น expired
            $uniqueAmount->update(['status' => 'expired']);
            $stats['expired_amounts']++;
        }

        // ========================================
        // ขั้นที่ 2: ลบ nonces เก่า
        // ========================================

        $nonceExpiryHours = config('smschecker.nonce_expiry_hours', 24);
        $stats['deleted_nonces'] = DB::table('sms_payment_nonces')
            ->where('used_at', '<', now()->subHours($nonceExpiryHours))
            ->delete();

        // ========================================
        // ขั้นที่ 3: ล้าง pending notifications เก่า (> 7 วัน)
        // ========================================

        $stats['expired_notifications'] = SmsPaymentNotification::where('status', 'pending')
            ->where('created_at', '<', now()->subDays(7))
            ->update(['status' => 'expired']);

        Log::info('SMS Payment: ทำความสะอาดข้อมูลสำเร็จ', $stats);

        return $stats;
    }

    /**
     * 🧹 (2026-10-13) ปิดบิลรอชำระที่หมดเวลา 1 ใบ (+ ยอดจองของบิล) แล้วยกเลิกออเดอร์ผ่านทางยกเลิกปกติ
     *
     * เดิม update ตาราง orders ตรงๆ:
     *   - ไม่คืนสิทธิ์คูปอง / สต็อก ไม่ยกเลิกงานไรเดอร์ ไม่บันทึกประวัติออเดอร์
     *   - ยกเลิกทั้งออเดอร์ทันทีที่ยอดจองใบ "เก่า" หมดเวลา แม้ลูกค้าเพิ่งกดขอ QR ใหม่ที่ยังจ่ายได้
     *     → ลูกค้าโอนตาม QR ใหม่ = เงินเข้าออเดอร์ที่ถูกยกเลิก (completeOrderPayment แค่ log) ไม่มีของ ไม่มีใครคืนเงิน
     * ตอนนี้:
     *   - ยกเลิกออเดอร์เฉพาะที่ยัง pending + ยังไม่จ่าย และไม่มีบิลอื่นที่ยังจ่ายได้ (orderHasLivePayment)
     *   - ยกเลิกผ่าน Order::cancel (คืนคูปอง/สต็อก + ปิดบิลที่เหลือ + ปล่อยยอดจอง) · payment_status = failed เหมือนเดิม
     *
     * ทำซ้ำได้ทุก 5 นาที: บิลที่ปิดแล้ว / ออเดอร์ที่ยกเลิกแล้ว / ยอดจองที่ไม่ใช่ reserved = ข้าม
     * ลำดับล็อกเดียวกับ Order::cancel (ออเดอร์ → บิล → ยอดจอง)
     *
     * @param  int|null  $transactionId  PaymentTransaction ที่หมดเวลา (null = ยอดจองที่ไม่มีบิล)
     * @param  int|null  $uniqueAmountId  ยอดจองที่หมดเวลา (ขั้นที่ 1) — ตั้งเป็น expired ถ้ายัง reserved
     */
    protected function expireUnpaidTransaction(?int $transactionId, ?int $uniqueAmountId, array &$stats): void
    {
        DB::transaction(function () use ($transactionId, $uniqueAmountId, &$stats) {
            $orderId = $transactionId ? PaymentTransaction::whereKey($transactionId)->value('order_id') : null;
            $order = $orderId ? Order::whereKey($orderId)->lockForUpdate()->first() : null;
            $transaction = $transactionId ? PaymentTransaction::whereKey($transactionId)->lockForUpdate()->first() : null;

            // ยอดจองหมดเวลา → expired (enum ของ unique_payment_amounts มีค่านี้) · ก่อนยกเลิกออเดอร์ = Order::cancel ไม่ต้องปล่อยซ้ำ
            if ($uniqueAmountId !== null) {
                $stats['expired_amounts'] += UniquePaymentAmount::whereKey($uniqueAmountId)
                    ->where('status', 'reserved')
                    ->update(['status' => 'expired']);
            }

            if (! $transaction || ! in_array($transaction->status, ['pending', 'processing'], true)) {
                return;
            }

            // 🧾 (2026-12-25) ลูกค้าแนบสลิปแล้ว = โอนแล้ว รอตรวจ — ยอดจองหมดเวลาได้ แต่ห้ามยกเลิกบิล
            if ($transaction->payment_method === PaymentGatewayService::BANK_SLIP_METHOD) {
                return;
            }

            $transaction->update([
                'status' => 'cancelled',
                'notes' => 'หมดเวลาชำระเงิน (30 นาที) - ยกเลิกโดยระบบอัตโนมัติ',
            ]);
            $stats['cancelled_transactions']++;

            Log::info('SMS Payment: ยกเลิก PaymentTransaction หมดเวลา', [
                'transaction_id' => $transaction->id,
                'amount' => $transaction->amount,
            ]);

            // ไม่มีออเดอร์ / จ่ายแล้ว / ยกเลิกแล้ว / ร้านรับไปทำแล้ว → ไม่แตะออเดอร์
            if (! $order || $order->status !== 'pending' || $order->payment_status !== 'pending') {
                return;
            }

            // ลูกค้ากดชำระใหม่ (QR ใหม่ยังไม่หมดเวลา) → ห้ามยกเลิกออเดอร์ ไม่งั้นเงินที่โอนตาม QR ใหม่จะเข้าออเดอร์ที่ยกเลิก
            if ($this->orderHasLivePayment($order)) {
                Log::info('SMS Payment: บิลเก่าหมดเวลาแต่ออเดอร์ยังมีบิลที่จ่ายได้ — ไม่ยกเลิกออเดอร์', [
                    'order_id' => $order->id,
                    'expired_transaction_id' => $transaction->id,
                ]);

                return;
            }

            // บิลค้างเก่าเกิน 48 ชม. (ตกค้างก่อนแก้ ขั้นที่ 1.2 เพิ่งมาเก็บ) → ยกเลิกเงียบ ไม่ส่งแจ้งเตือน "ออเดอร์ถูกยกเลิก"
            //   ทีละหลายร้อยใบหลัง deploy · บิลที่หมดเวลาตามปกติ (~24 ชม.) ยังแจ้งผู้ซื้อเหมือนเดิม
            $cancel = fn () => $order->cancel('หมดเวลาชำระเงิน (30 นาที) - ระบบยกเลิกอัตโนมัติ', null, 'system');
            if ($transaction->created_at !== null && $transaction->created_at->lt(now()->subHours(48))) {
                NotificationService::muteUsersDuring([(int) $order->user_id], $cancel);
            } else {
                $cancel();
            }

            // คงความหมายเดิมของงานนี้: ออเดอร์ที่หมดเวลาจ่าย = payment_status failed (ระดับ query ไม่ยิง event แจ้งเตือนซ้ำ)
            Order::whereKey($order->id)
                ->where('status', 'cancelled')
                ->where('payment_status', 'pending')
                ->update(['payment_status' => 'failed']);
            $stats['cancelled_orders']++;

            Log::info('SMS Payment: ยกเลิก Order หมดเวลา', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
            ]);
        });
    }

    /** ออเดอร์ที่ไม่จ่ายเกินกี่ชั่วโมงจึงยกเลิก (เท่ากับอายุยอดจองของพร้อมเพย์/โอน) */
    private const ABANDONED_ORDER_HOURS = 24;

    /**
     * 🧹 (2026-12-22) ยกเลิกออเดอร์ร้านค้าที่ไม่จ่ายเงินเกิน 24 ชม. และไม่มีบิลที่ยังจ่ายได้
     *
     * ขั้นที่ 1/1.2 ไล่จากยอดจองทศนิยม (มีเฉพาะพร้อมเพย์/โอนที่ออก QR แล้ว) → ออเดอร์บัตรเครดิต และออเดอร์ที่
     * ไม่เคยเปิดหน้าจ่าย ค้าง "รอชำระ" ตลอดไป คูปอง/โควตาราคาไลฟ์ถูกกินฟรี
     *
     * ไม่แตะ: ออเดอร์พร้อมเพย์/โอนที่ออกเลขบัญชี/ยอดให้ลูกค้าไปแล้ว (บิล processing) — อาจโอนแล้วรอแอดมินตรวจ
     * จ่ายบัตรเข้ามาทีหลังการยกเลิก = PaymentService คืนเงินเข้ากระเป๋าลูกค้าให้เอง
     */
    protected function expireAbandonedOrders(array &$stats): void
    {
        $qrMethods = ['promptpay', 'bank_transfer'];

        $orderIds = Order::query()
            ->where('status', 'pending')
            ->where('payment_status', 'pending')
            ->whereIn('payment_method', [...$qrMethods, 'credit_card', 'paysolutions', 'wallet'])
            ->where('created_at', '<=', now()->subHours(self::ABANDONED_ORDER_HOURS))
            ->whereNotExists(function ($q) use ($qrMethods) {
                $q->select(DB::raw(1))->from('payment_transactions')
                    ->whereColumn('payment_transactions.order_id', 'orders.id')
                    ->where('payment_transactions.type', 'order_payment')
                    ->where('payment_transactions.status', 'processing')
                    ->whereIn('payment_transactions.payment_method', $qrMethods);
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('payment_transactions')
                    ->whereColumn('payment_transactions.order_id', 'orders.id')
                    ->whereIn('payment_transactions.status', ['pending', 'processing'])
                    ->where(fn ($q2) => $q2->whereNull('payment_transactions.expired_at')->orWhere('payment_transactions.expired_at', '>', now()));
            })
            // 🧾 (2026-12-29) ลูกค้าโอนแล้วแนบสลิปกับออเดอร์นี้ รอตรวจอยู่ — ห้ามยกเลิก
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('payment_transactions')
                    ->whereColumn('payment_transactions.user_id', 'orders.user_id')
                    ->where('payment_transactions.type', 'wallet_topup')
                    ->where('payment_transactions.payment_method', PaymentGatewayService::BANK_SLIP_METHOD)
                    ->whereIn('payment_transactions.status', ['pending', 'processing'])
                    ->whereColumn('payment_transactions.metadata->'.PaymentService::TOPUP_PAYS_ORDER, 'orders.id');
            })
            ->orderBy('id')
            ->limit(200)
            ->pluck('id');

        foreach ($orderIds as $orderId) {
            try {
                DB::transaction(function () use ($orderId, &$stats) {
                    $order = Order::whereKey($orderId)->lockForUpdate()->first();

                    // เพิ่งจ่าย / ยกเลิก / กดจ่ายใหม่ระหว่างนี้ → ไม่แตะ
                    if (! $order || $order->status !== 'pending' || $order->payment_status !== 'pending' || $this->orderHasLivePayment($order)) {
                        return;
                    }

                    // ค้างมานาน (ก่อนมีขั้นตอนนี้) → ยกเลิกเงียบ ไม่ส่งแจ้งเตือนทีละหลายร้อยใบหลัง deploy
                    $cancel = fn () => $order->cancel('ไม่ชำระเงินภายใน '.self::ABANDONED_ORDER_HOURS.' ชั่วโมง - ระบบยกเลิกอัตโนมัติ', null, 'system');
                    if ($order->created_at->lt(now()->subHours(self::ABANDONED_ORDER_HOURS * 2))) {
                        NotificationService::muteUsersDuring([(int) $order->user_id], $cancel);
                    } else {
                        $cancel();
                    }

                    Order::whereKey($order->id)
                        ->where('status', 'cancelled')
                        ->where('payment_status', 'pending')
                        ->update(['payment_status' => 'failed']);
                    $stats['cancelled_orders']++;

                    Log::info('SMS Payment: ยกเลิก Order ที่ไม่ชำระเงิน', ['order_id' => $order->id, 'order_number' => $order->order_number]);
                });
            } catch (\Throwable $e) {
                Log::error('SMS Payment cleanup: expire abandoned order failed', ['order_id' => $orderId, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * ออเดอร์ยังมีบิลรอชำระที่ "ยังจ่ายได้" อยู่ไหม
     *
     *   - บิลพร้อมเพย์/โอน: ยอดจองยัง reserved และยังไม่หมดเวลา (SMS ยังจับคู่ตัดบิลได้)
     *   - บิลที่ไม่มียอดจอง (ช่องทางอื่น / ระบบ SMS ปิด): ดูเวลาหมดอายุของบิลเอง
     */
    private function orderHasLivePayment(Order $order): bool
    {
        return PaymentTransaction::where('order_id', $order->id)
            ->where('type', 'order_payment')
            ->whereIn('status', ['pending', 'processing'])
            ->where(function ($q) {
                $q->whereExists(function ($u) {
                    $this->uniqueAmountOfTransaction($u)
                        ->where('unique_payment_amounts.status', 'reserved')
                        ->where('unique_payment_amounts.expires_at', '>', now());
                })->orWhere(function ($q2) {
                    $q2->whereNotExists(function ($u) {
                        $this->uniqueAmountOfTransaction($u);
                    })->where(function ($q3) {
                        $q3->whereNull('expired_at')->orWhere('expired_at', '>', now());
                    });
                });
            })
            ->exists()
            // ลูกค้าโอนแล้วแนบสลิปรอตรวจ (บิลสลิปเป็นบิลเติมกระเป๋าที่จะจ่ายออเดอร์นี้)
            || app(PaymentGatewayService::class)->orderSlipBill($order, true) !== null;
    }

    /**
     * sub-query: ยอดจองของ PaymentTransaction แถวนอก (ไม่รวมยอดดูดวง/จันทรา ที่ transaction_id ชี้ตารางอื่น)
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     * @return \Illuminate\Database\Query\Builder
     */
    private function uniqueAmountOfTransaction($query)
    {
        return $query->select(DB::raw(1))
            ->from('unique_payment_amounts')
            ->whereColumn('unique_payment_amounts.transaction_id', 'payment_transactions.id')
            ->where(function ($t) {
                $t->whereNull('unique_payment_amounts.transaction_type')
                    ->orWhereNotIn('unique_payment_amounts.transaction_type', ['fortune_reading', UniquePaymentAmount::TYPE_JUNTRAWEB_TOPUP]);
            });
    }

    /**
     * ตรวจจับและจัดการยอดเงินพิเศษ (เช่น 29.99 = ดูดวง)
     *
     * ถ้ายอดตรงกับ config 'smschecker.special_amounts':
     * - สร้าง FortuneReading อัตโนมัติ (พร้อมจ่ายแล้ว)
     * - ถ้าจับคู่ User ได้ → เชื่อมกับ user_id
     * - ถ้าจับคู่ไม่ได้ → สร้างเป็น "บิลลอย" รอ admin assign
     *
     * @return bool มีการจัดการยอดพิเศษหรือไม่
     */
    protected function handleSpecialAmount(SmsPaymentNotification $notification): bool
    {
        $config = FortunePaymentService::findSpecialAmount((float) $notification->amount);

        if ($config === null) {
            return false;
        }

        Log::info('SMS Payment: ตรวจจับยอดพิเศษ', [
            'amount' => $notification->amount,
            'type' => $config['type'],
            'name' => $config['name'],
        ]);

        // จัดการตามประเภท
        if ($config['type'] === 'fortune_reading') {
            $fortunePaymentService = app(FortunePaymentService::class);
            $fortunePaymentService->createFromSmsNotification($notification, $config);

            return true;
        }

        // รองรับประเภทอื่นในอนาคต
        Log::warning('SMS Payment: ยอดพิเศษประเภทไม่รู้จัก', [
            'type' => $config['type'],
        ]);

        return false;
    }

    /**
     * 🚨 Flag orphan fortune payment — ยอดอยู่ในช่วงดูดวงแต่ไม่มีบิลจับคู่
     *
     * เคสที่เกิดขึ้น:
     *   - บิลถูก cancel/expired ไปแล้ว (UPA cancelled / expired เกิน grace 60 นาที)
     *   - ลูกค้ามาโอนข้ามวัน → SMS เข้า → ระบบไม่ match (handleFortuneReadingPayment fail)
     *   - หา special_amount ก็ไม่ตรง (เพราะลูกค้าโอนตามยอดบิลเก่าที่ unique)
     *   - ผลลัพธ์เดิม: SMS notification status='pending' ค้างไว้ admin ไม่รู้
     *
     * Fix:
     *   1. เช็ค amount ในช่วง fortune (deep_reading_price ± 1 บาท — รองรับ unique decimal suffix .00-.99)
     *   2. Mark notification ใน metadata: requires_admin_review + reason
     *   3. ส่ง FCM push 'orphan_fortune_payment' ให้ admin device — เด้งแจ้งเตือนทันที
     *   4. Log critical สำหรับ ops monitoring
     *
     * smschecker app หน้าที่: รับ FCM push → แสดงเป็น "บิลค้างต้องตรวจสอบ" ใน admin queue
     */
    /**
     * @param  string|null  $reasonOverride  (2026-09-02) ระบุเหตุผลเอง = **ข้ามด่านช่วงราคา**
     *                                       ด่านเดิมรับเฉพาะ [deep_price, deep_price+1) → ยอดบิลโอนขาด (เช่น ฿32.38) ตกร่อง
     *                                       แบบ "ไม่มี log ไม่มี push" เลย เพราะไม่อยู่ในช่วงราคาเต็ม
     * @return bool true = ปักธงเงินดูดวงกำพร้าแล้ว · false = ยอดไม่อยู่ในช่วงดูดวง (ไม่ได้ทำอะไร)
     */
    protected function flagOrphanFortunePayment(SmsPaymentNotification $notification, ?string $reasonOverride = null, ?float $expectedPriceOverride = null): bool
    {
        $amount = (float) $notification->amount;

        // ดึง fortune price จาก settings (รองรับ admin เปลี่ยนราคา)
        $fortunePrice = 0.0;
        try {
            $settings = FortuneTellingSetting::getSettings();
            $fortunePrice = (float) ($settings->deep_reading_price ?? 0);
            if ($fortunePrice <= 0) {
                $fortunePrice = (float) ($settings->reading_price ?? 0);
            }
        } catch (\Throwable $e) {
            // ignore — fallback ด้านล่าง
        }
        if ($fortunePrice <= 0) {
            $fortunePrice = 39.0; // default
        }

        // 🌐 (2026-11-03 FB web-only) ผู้เรียกระบุราคาแพ็กเกจที่ยอดนี้ตรงมาเอง (เช่น Celtic 99) → ใช้เป็นช่วงที่คาด/แจ้งแอดมิน
        if ($expectedPriceOverride !== null && $expectedPriceOverride > 0) {
            $fortunePrice = $expectedPriceOverride;
        }

        // Range check: amount ต้องอยู่ในช่วง [price, price + 1]
        // เช่น price=39 → match 39.00 ถึง 39.99 (รองรับ unique decimal suffix)
        // กัน edge: ถ้า admin ตั้งราคา 40 → match 40.00 ถึง 40.99
        if ($reasonOverride === null && ($amount < $fortunePrice || $amount >= ($fortunePrice + 1.0))) {
            return false; // ยอดไม่อยู่ในช่วง fortune — ไม่ใช่ orphan ของระบบนี้
        }

        // Mark notification — admin จะเห็นใน UI พร้อม flag
        // 🩹 (2026-05-05) Defensive: enum 'requires_admin_review' อาจยังไม่ถูก migrate
        //                  → ลอง update เต็ม → ถ้า SQL truncation error → fallback แค่ raw_data
        //                  → กัน exception bubble up ทำให้ payment flow พัง
        // 🩹 (2026-11-03) ตารางนี้ไม่มีคอลัมน์ raw_data (และไม่อยู่ใน $fillable) → ธง/เหตุผลเดิมถูกทิ้งเงียบมาตลอด
        //    เก็บลง raw_payload (JSON) แบบเดียวกับ CLOSED_BILL_REVIEW_KEY แทน — แอดมินจะเห็นเหตุผล
        //    เช่น fb_web_only_orphan_package_price (เงินกำพร้าหลังเปิดโหมด FB ดูดวงบนเว็บเท่านั้น)
        $rawPayload = json_decode((string) ($notification->raw_payload ?? ''), true);
        if (! is_array($rawPayload)) {
            $rawPayload = ($notification->raw_payload ?? '') === '' ? [] : ['original' => $notification->raw_payload];
        }
        $rawDataMerged = array_merge($rawPayload, [
            'orphan_fortune_payment' => true,
            'orphan_reason' => $reasonOverride ?: 'amount_in_fortune_range_but_no_matching_bill',
            'expected_price_range' => [$fortunePrice, $fortunePrice + 0.99],
            'flagged_at' => now()->toIso8601String(),
        ]);
        $rawPayloadJson = json_encode($rawDataMerged, JSON_UNESCAPED_UNICODE);

        try {
            $notification->update([
                'status' => 'requires_admin_review',
                'raw_payload' => $rawPayloadJson,
            ]);
        } catch (\Illuminate\Database\QueryException $sqlErr) {
            // เคสจริง production (2026-05-05): enum status ยังไม่มี 'requires_admin_review'
            //   → "Data truncated for column 'status'" → notification ยังเป็น pending
            //   → fallback เก็บแค่ raw_data + log critical (admin queue ใช้ raw_data flag ก็ได้)
            Log::error('SMS Payment: status enum migration ขาด — fallback to raw_data only', [
                'notification_id' => $notification->id,
                'sql_error' => $sqlErr->getMessage(),
                'hint' => 'ต้องรัน migration 2026_05_05_000100_add_requires_admin_review_to_sms_notifications_status_enum',
            ]);
            try {
                $notification->update(['raw_payload' => $rawPayloadJson]);
            } catch (\Throwable $rawErr) {
                Log::critical('SMS Payment: fallback raw_data update ก็ล้ม — admin ต้อง check log', [
                    'notification_id' => $notification->id,
                    'error' => $rawErr->getMessage(),
                ]);
            }
        }

        Log::critical('🚨 SMS Payment: Orphan fortune payment — ลูกค้าโอนแต่ไม่มีบิล (admin ต้องตรวจ)', [
            'notification_id' => $notification->id,
            'amount' => $amount,
            'expected_range' => "{$fortunePrice}-".($fortunePrice + 0.99),
            'bank' => $notification->bank,
            'sender' => $notification->sender_or_receiver,
            'sms_timestamp' => $notification->sms_timestamp,
        ]);

        // 📡 ส่ง FCM push ให้ admin device — เด้งแจ้งเตือนทันที
        try {
            app(FcmNotificationService::class)->notifyOrphanFortunePayment($notification, $fortunePrice);
        } catch (\Throwable $fcmErr) {
            Log::warning('SMS Payment: FCM orphan payment alert ล้ม (best-effort)', [
                'notification_id' => $notification->id,
                'error' => $fcmErr->getMessage(),
            ]);
        }

        return true;
    }

    /**
     * 🌐 (2026-11-03 FB web-only) ปักธงเงินกำพร้า "ทุกราคาแพ็กเกจ" ที่เข้ามาหลังจุดตัด T0
     *
     * เหตุผล: เมื่อเปิดธง facebook_web_only แชท FB เลิกออกบิลแล้ว แต่รูป QR / ยอดเดิมยังอยู่ในประวัติแชท
     *   ลูกค้าบางคนจะโอนตามรูปเก่า (Celtic 99, เชิงลึก 39, สมาชิกรายเดือน/รายปี) → ไม่มีบิลให้จับคู่
     *   ด่านเดิม flagOrphanFortunePayment() รับแค่ช่วงราคาเชิงลึก → ยอด Celtic 99 ตกร่องเงียบ ไม่มีใครรู้
     *
     * เงื่อนไข (ทุกข้อ):
     *   1. ธง FB web-only เปิดอยู่ (อ่านธงพัง = ถือว่าเปิด — ปักธงเกินดีกว่าเงินหายเงียบ)
     *   2. เวลาของ SMS (sms_timestamp → created_at) ไม่ก่อน fb_web_only_since
     *      (ไม่มีเวลาจุดตัด = ถือว่าผ่าน — fail-closed เช่นกัน)
     *   3. ยอดอยู่ในช่วง [ราคา, ราคา+1) ของแพ็กเกจใดก็ได้ที่ราคา > 0
     *
     * ⚠️ แค่ปักธงให้แอดมินตรวจ (requires_admin_review + FCM) — ไม่สร้างบิล ไม่ revive บิล FB ไม่ส่งอะไรหาลูกค้า
     *    LINE ไม่กระทบ: เส้นนี้ทำงานเฉพาะเงินที่ไม่มีบิลจับคู่ได้อยู่แล้ว (บิล LINE ที่ยังเปิดอยู่ถูกจับคู่ไปก่อนถึงตรงนี้)
     *
     * @return bool true = ปักธงแล้ว
     *
     * @example
     * // ธงเปิดตั้งแต่เมื่อวาน · SMS ยอด 99.37 เข้าวันนี้ ไม่มีบิล → ปักธง reason=fb_web_only_orphan_package_price
     */
    protected function flagFbWebOnlyPackageOrphan(SmsPaymentNotification $notification): bool
    {
        try {
            if ($notification->type !== null && $notification->type !== 'credit') {
                return false;
            }

            $settings = FortuneTellingSetting::getSettings();
            $mode = new \App\Services\Fortune\FortuneBotMode($settings);

            if (! $mode->fbWebOnly()) {
                return false;
            }

            $since = $mode->fbWebOnlySince();
            $receivedAt = $notification->sms_timestamp ?? $notification->created_at;
            if ($since !== null && $receivedAt !== null) {
                $receivedAt = $receivedAt instanceof \Carbon\CarbonInterface ? $receivedAt : \Illuminate\Support\Carbon::parse($receivedAt);
                if ($receivedAt->lt($since)) {
                    return false; // เงินก่อนจุดตัด — ด่านเดิมดูแลตามปกติ
                }
            }

            $price = $this->matchFortunePackagePrice((float) $notification->amount, $settings);
            if ($price === null) {
                return false;
            }

            return $this->flagOrphanFortunePayment($notification, 'fb_web_only_orphan_package_price', $price);
        } catch (\Throwable $e) {
            Log::warning('🌐 SMS Payment: ตรวจเงินกำพร้าแพ็กเกจ (FB web-only) ล้ม — ข้าม', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 🌐 หาราคาแพ็กเกจที่ยอดนี้ตกอยู่ในช่วง [ราคา, ราคา+1) — รองรับเศษสตางค์ของยอดเฉพาะ
     *
     * แพ็กเกจที่นับ: ดูดวงเชิงลึก · ดูดวงปกติ (ถ้ามีราคา) · Celtic Cross · สมาชิกรายเดือน · สมาชิกรายปี
     *
     * @return float|null ราคาแพ็กเกจที่ตรง · null = ไม่ตรงแพ็กเกจไหน
     */
    protected function matchFortunePackagePrice(float $amount, FortuneTellingSetting $settings): ?float
    {
        $prices = [
            (float) ($settings->deep_reading_price ?? 0),
            (float) ($settings->reading_price ?? 0),
            (float) ($settings->celtic_cross_price ?? 99.0),
            (float) ($settings->subscription_monthly_price ?? 0),
            (float) ($settings->subscription_yearly_price ?? 0),
        ];

        foreach ($prices as $price) {
            if ($price > 0 && $amount >= $price && $amount < $price + 1.0) {
                return $price;
            }
        }

        return null;
    }

    /**
     * 🧹 หา SMS ที่ค้างคิว admin (orphan) มาผูกกับบิลที่ admin กำลังอนุมัติมือ — แล้วจองใบนั้นเลย
     *
     * ปัญหาที่แก้ (เคสจริง 2026-09-07 — reading 12570 / FTU-260907-H8933):
     *   บิลออก "ยอดเฉพาะ" 39.63 แต่ลูกค้าโอนราคาป้าย 39.00 → UPA จับคู่ไม่ติด
     *   → SMS โดน flag เป็น requires_admin_review → admin อนุมัติมือ
     *   → บิลถูกตัด ลูกค้าได้บริการ แต่ SMS ใบนั้น "ไม่เคยถูกล้างธง"
     *   → คิวรีวิวสะสม 655 ใบ ซึ่ง 607 ใบจัดการไปแล้ว ⇒ เคสค้างจริง 48 ใบถูกกลบ
     *
     * ทำไมต้องอยู่ใน service: ทางอนุมัติมือมี 4 ทาง (approveOrder / bulkApproveOrders /
     *   executeFortuneApproveAction / FortuneCelticCrossController) — ก่อนหน้านี้แต่ละทาง
     *   หา notification คนละแบบ และ 3 ใน 4 ทางปล่อย null ทิ้งธงไว้ ⇒ รวมมาไว้ที่เดียว
     *
     * เกณฑ์ (อนุรักษ์นิยม — ยอมไม่เจอ ดีกว่าผูกผิดใบ):
     *   - ยังไม่ถูกผูกกับบิลไหน + เป็นเงินเข้า + ยังค้างจริง (requires_admin_review / pending)
     *   - อยู่ในหลักบาทเดียวกับบิล เช่น 39.xx ↔ 39.xx
     *     (ช่วงเดียวกับที่ flagOrphanFortunePayment() ใช้ตัดสินว่าเป็น orphan)
     *   - มาถึงหลังบิลถูกสร้าง และไม่เกินอายุบิล (billTimeoutMinutes)
     *   - ต้องเจอ "ใบเดียวเท่านั้น" — กำกวมเมื่อไหร่ไม่ผูก (เหตุผลอยู่ตรงจุดเช็คด้านล่าง)
     *
     * ⚠️ ไม่ผ่อนเกณฑ์อนุมัติของใคร — เป็นแค่งานลงบัญชีหลัง admin ตัดสินใจอนุมัติแล้ว
     *
     * @param  float|null  $billAmount  ยอดบิล (ไม่ส่ง = ใช้ amount_paid ของบิล)
     * @return SmsPaymentNotification|null null = ไม่มีใบที่มั่นใจพอ → caller ทำงานแบบเดิม
     */
    public function reconcileOrphanNotificationForBill(FortuneReading $reading, ?float $billAmount = null): ?SmsPaymentNotification
    {
        $billAmount = (float) ($billAmount ?? $reading->amount_paid);

        if ($billAmount <= 0 || $reading->created_at === null) {
            return null;
        }

        // บิล 39.63 → รับ 39.00–39.99 (ยอดเฉพาะถูกสุ่มเป็นเศษสตางค์ในหลักบาทเดียวกันเสมอ)
        $tierFloor = floor($billAmount);
        $windowStart = $reading->created_at->copy();
        $windowEnd = $windowStart->copy()->addMinutes(FortuneReading::billTimeoutMinutes());

        $candidates = SmsPaymentNotification::query()
            ->whereNull('matched_transaction_id')
            ->where('type', 'credit')
            ->whereIn('status', ['requires_admin_review', 'pending'])
            ->where('amount', '>=', $tierFloor)
            ->where('amount', '<', $tierFloor + 1)
            ->where(function ($q) use ($windowStart, $windowEnd) {
                // ใช้ sms_timestamp เป็นหลัก — บางใบไม่มี ให้ตกมาใช้ created_at
                $q->whereBetween('sms_timestamp', [$windowStart, $windowEnd])
                    ->orWhere(function ($inner) use ($windowStart, $windowEnd) {
                        $inner->whereNull('sms_timestamp')
                            ->whereBetween('created_at', [$windowStart, $windowEnd]);
                    });
            })
            ->orderBy('sms_timestamp')
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        // 🛑 เจอมากกว่า 1 ใบ = เดาไม่ได้ว่าเงินก้อนไหนของบิลนี้ → "ไม่ผูก" ดีกว่าผูกมั่ว
        //    เพราะถ้าผูกผิดใบ = ไปกลืนเงินของลูกค้าอีกคนที่ยังไม่ได้รับบริการ
        //    แล้วใบนั้นจะหลุดออกจากคิวรีวิวถาวร = ซ่อนปัญหาที่เรากำลังพยายามขุดขึ้นมา
        //    (วัดกับข้อมูลจริง พ.ค.–ก.ย. 2026: 190 บิลที่เจอ candidate มี 91 บิลกำกวม ≈ 48%)
        //    เคสกำกวมให้ admin ผูกเองผ่าน findBillCandidatesForOrphan() / confirmOrphanMatch()
        if ($candidates->count() > 1) {
            Log::warning('🤔 SMS Payment: อนุมัติมือ — มี SMS ค้างคิวหลายใบ ไม่ผูกอัตโนมัติ (ให้ admin เลือกเอง)', [
                'fortune_reading_id' => $reading->id,
                'bill_reference' => $reading->bill_reference,
                'bill_amount' => $billAmount,
                'candidate_count' => $candidates->count(),
                'candidate_ids' => $candidates->pluck('id')->all(),
                'candidate_amounts' => $candidates->pluck('amount')->all(),
            ]);

            return null;
        }

        $picked = $candidates->first();

        // 🔒 จองแบบ compare-and-swap — ถ้ามีอีก request ชิงผูกไปแล้ว update จะได้ 0 แถว
        //    (อนุมัติมือหลายทางอาจยิงพร้อมกันได้ เช่น bulk + แอพ SMS)
        $claimed = SmsPaymentNotification::where('id', $picked->id)
            ->whereNull('matched_transaction_id')
            ->update([
                'matched_transaction_id' => $reading->id,
                'status' => 'confirmed',
            ]);

        if ($claimed === 0) {
            Log::info('🤝 SMS Payment: race — SMS ใบนี้ถูกบิลอื่นผูกไปก่อนแล้ว', [
                'fortune_reading_id' => $reading->id,
                'notification_id' => $picked->id,
            ]);

            return null;
        }

        Log::warning('🧹 SMS Payment: อนุมัติมือ — ผูกกับ SMS ยอดไม่ตรงที่ค้างคิว admin', [
            'fortune_reading_id' => $reading->id,
            'bill_reference' => $reading->bill_reference,
            'bill_amount' => $billAmount,
            'notification_id' => $picked->id,
            'notification_amount' => $picked->amount,
            'delta' => round($billAmount - (float) $picked->amount, 2),
        ]);

        return $picked->fresh();
    }

    /**
     * ตรวจจับและจัดการยอดเงินดูดวงจาก Conversational Flow
     *
     * ตรวจสอบว่ายอดเงินตรงกับ FortuneReading ที่รอชำระเงินหรือไม่
     * ถ้าตรง → ยืนยันการชำระ → ทำนายละเอียด → ส่งผ่าน Platform ที่ใช้งาน (Facebook/LINE)
     *
     * @return bool มีการจัดการหรือไม่
     */
    /**
     * 🎯 (2026-09-02, บิล FTU-260902-E0187) หา "เจ้าของเงิน" ของยอดที่จับคู่ UPA ไม่ได้
     *     — เฉพาะกรณีบิลโอนขาด ที่ลูกค้าโอนตาม "ยอดที่ขาด" ซึ่งบอทพิมพ์บอกไปเอง
     *
     * เคสจริง: ค่าครู ฿99 → ลูกค้าโอน ฿66.62 (กดเลขผิด) → บอทเครดิตไว้ + ออกบิล top-up
     *   กล่องบอก "ขาดอีก ฿32.38" แต่ QR จองไว้ ฿32.52 → ลูกค้าโอน 32.38 ตามที่อ่าน
     *   → findByUniqueAmount(32.38) ไม่เจอ → SMS matched:false → เงินเงียบ ลูกค้าโดนทวงซ้ำ
     *   → ลูกค้าพิมพ์ "ครบแล้วนี่คะ ทำไมโอนเพิ่มอีก" / "มันเกิน99นะคะ" (66.62+32.38 = 99.00 พอดี)
     *   → จบด้วยแอดมินต้องกด force approve เอง
     *
     * ⚖️ กฎที่ทำให้ "ไม่งงว่ายอดของใคร" — แคบที่สุดเท่าที่จะแคบได้:
     *   1. ยอด SMS ต้อง **เท่ากับส่วนที่ขาดเป๊ะ** (target − paid, ±0.005) = เลขที่เราพิมพ์บอกเขาเอง
     *      ไม่ใช่ ">= ส่วนที่ขาด" — ไม่งั้นยอดใหญ่ๆ ของระบบอื่นจะเข้าเกณฑ์ได้
     *   2. บิลต้องเป็นบิลโอนขาดจริง (partial_paid_total > 0) ยังไม่จ่าย ยังไม่ HOLD
     *   3. บิลต้องเกิด **ก่อน** เงินเข้า และยังอยู่ในอายุบิล + grace
     *   4. เจอ "ใบเดียว" เท่านั้นถึงตัด — ≥2 ใบ = กำกวม ปล่อยให้แอดมินตัดสิน (log CRITICAL)
     *
     * @return FortuneReading|null null = ไม่เข้าเกณฑ์ / กำกวม (ห้ามเดา)
     */
    protected function findPartialTopupOwner(SmsPaymentNotification $notification): ?FortuneReading
    {
        $amount = round((float) $notification->amount, 2);
        if ($amount <= 0) {
            return null;
        }

        $smsAt = $notification->sms_timestamp ?? $notification->created_at;
        if (! $smsAt instanceof \Carbon\Carbon) {
            $smsAt = \Carbon\Carbon::parse($smsAt);
        }

        // อายุบิล + grace 60 นาที (โอนช้ากว่าบิลหมดอายุนิดหน่อยยังต้องกู้ได้)
        $windowStart = $smsAt->copy()->subMinutes(FortuneReading::billTimeoutMinutes() + 60);

        $candidates = FortuneReading::query()
            ->where('is_paid', false)
            ->where('partial_paid_total', '>', 0)
            ->whereNotNull('partial_target_total')
            ->whereNull('partial_hold_at') // HOLD = พักรอแม่หมอตรวจ ห้ามระบบตัดเอง
            ->whereIn('conversation_status', [
                FortuneReading::STATUS_PENDING_PAYMENT,
                FortuneReading::STATUS_CELTIC_PENDING_PAYMENT,
                FortuneReading::STATUS_PENDING_STRIPE_PAYMENT,
            ])
            ->where('created_at', '<=', $smsAt)   // บิลต้องมีอยู่ก่อนเงินเข้า
            ->where('updated_at', '>=', $windowStart)
            ->get()
            ->filter(function (FortuneReading $r) use ($amount) {
                $remaining = round((float) $r->partial_target_total - (float) $r->partial_paid_total, 2);

                return $remaining > 0 && abs($remaining - $amount) < 0.005;
            })
            ->values();

        if ($candidates->isEmpty()) {
            return null;
        }

        if ($candidates->count() > 1) {
            // กำกวมจริง — ห้ามเดาว่าเป็นเงินของใคร ปล่อยเข้าคิว orphan/admin
            Log::critical('🚨 SMS Payment: ยอดตรง "ส่วนที่ขาด" ของบิลโอนขาดหลายใบ — ไม่เดา ให้แอดมินตัดสิน', [
                'notification_id' => $notification->id,
                'amount' => $amount,
                'reading_ids' => $candidates->pluck('id')->all(),
                'bill_references' => $candidates->pluck('bill_reference')->all(),
            ]);

            $this->flagOrphanFortunePayment($notification, 'ambiguous_partial_topup_shortfall');

            return null;
        }

        $reading = $candidates->first();

        Log::warning('🎯 SMS Payment: กู้เงินบิลโอนขาด — ลูกค้าโอนตาม "ยอดที่ขาด" ไม่ใช่ยอด QR', [
            'notification_id' => $notification->id,
            'reading_id' => $reading->id,
            'bill_reference' => $reading->bill_reference,
            'amount' => $amount,
            'already_paid' => (float) $reading->partial_paid_total,
            'target' => (float) $reading->partial_target_total,
            'qr_amount' => (float) ($reading->uniquePaymentAmount?->unique_amount ?? 0),
        ]);

        return $reading;
    }

    /**
     * 🧾 (2026-10-03, บิล FTU-261002-X6634) ผูก SMS ใบจริงเข้าบิลที่เพิ่งถูกตัดไปก่อนโดยยังไม่มี SMS
     *
     * บิลถูกตัดก่อน SMS ใบจริงมาถึงได้ — แอดมิน/แอพกดอนุมัติ (approveOrder / bulk) ระหว่างรอ /notify
     * หรือสลิปตัดบิลไปก่อน (เทียบยอดที่รับจริง amount_received แทนยอดจอง)
     * (เดิม GET /orders/match ตัดบิลเองก่อน /notify ราว 2 วิทุกใบ — ถอดแล้ว 2026-10-04)
     * ถ้าไม่ผูก handleFortuneReadingPayment หาบิลรอจ่ายไม่เจอ → ตีเป็น "เงินกำพร้า" ทั้งที่เป็นเงินของบิลนั้น
     * แล้ว SMS กำพร้าพวกนี้เคยกลายเป็นหลักฐานปลอมของบิลถัดไป (121 บิล ส.ค.–ต.ค.)
     *
     * ผูกเฉพาะเมื่อชัดเจน: ยอดตรง + บิลเปิดก่อน SMS + บิลเพิ่งถูกตัดไม่เกิน 10 นาที + ยังไม่มี SMS ผูก
     * + เจอบิลเดียว (เจอหลายใบ = ไม่เดา ปล่อยไปทางเงินกำพร้าให้แอดมินดู) · ไม่ยิง side-effect ใดๆ ซ้ำ
     *
     * @return FortuneReading|null บิลที่ผูกให้ (null = ไม่ใช่เคสนี้)
     */
    protected function attachSmsToRecentlyCutBill(SmsPaymentNotification $notification): ?FortuneReading
    {
        if ($notification->type !== 'credit' || $notification->matched_transaction_id !== null) {
            return null;
        }

        $smsAt = $notification->created_at ?? now();
        $amount = (float) $notification->amount;

        $candidates = FortuneReading::query()
            ->whereIn('unique_payment_amount_id', UniquePaymentAmount::query()
                ->where('unique_amount', $amount)
                ->where('transaction_type', 'fortune_reading')
                ->where('status', 'used')
                ->where('created_at', '<=', $smsAt)
                ->select('id'))
            ->where('is_paid', true)
            ->whereNull('sms_notification_id')
            ->whereBetween('paid_at', [$smsAt->copy()->subMinutes(10), $smsAt->copy()->addMinutes(1)])
            ->limit(2)
            ->get();

        // 🧾 (2026-10-04) + บิลที่สลิปเพิ่งตัด (โอนก่อนสร้างบิล / โอนไม่ตรงยอดบิล) แล้ว SMS มาถึงทีหลัง
        //   บิลพวกนี้ไม่มียอดจอง (UPA) ให้เทียบ → เทียบยอดที่รับจริงจากสลิป (amount_received)
        //   + เวลาโอนในสลิปต้องห่างเวลา SMS ≤ ±2 นาที — ยอดกลมอย่าง 99.00 ซ้ำกันได้ ถ้าไม่เทียบเวลา
        //   SMS ของลูกค้า B อาจไปผูกบิลของลูกค้า A ที่ SMS ตัวเองยังมาไม่ถึง
        $smsTime = $notification->sms_timestamp ?? $smsAt;
        $candidates = $candidates->merge(FortuneReading::query()
            ->where('is_paid', true)
            ->whereNull('sms_notification_id')
            ->whereBetween('amount_received', [$amount - 0.001, $amount + 0.001])
            ->whereBetween('slipok_verified_at', [$smsAt->copy()->subMinutes(10), $smsAt->copy()->addMinutes(1)])
            ->limit(2)
            ->get()
            ->filter(function (FortuneReading $reading) use ($smsTime) {
                $transferredAt = $this->slipTransferTime($reading);

                return $transferredAt !== null
                    && abs($transferredAt->getTimestamp() - $smsTime->getTimestamp()) <= 120;
            }))->unique('id')->values();

        if ($candidates->count() !== 1) {
            if ($candidates->count() > 1) {
                Log::warning('⚠️ SMS Payment: บิลที่เพิ่งตัดยอดเดียวกันหลายใบ — ไม่เดา ส่งให้แอดมินตรวจ', [
                    'notification_id' => $notification->id,
                    'amount' => $notification->amount,
                    'reading_ids' => $candidates->pluck('id')->all(),
                ]);
            }

            return null;
        }

        $reading = $candidates->first();

        // confirmPayment บนบิลที่จ่ายแล้ว = เติมแค่ sms_notification_id / sender_info / sender_bank (ไม่ยิง side-effect ซ้ำ)
        $reading->confirmPayment($notification);
        $notification->update([
            'status' => 'matched',
            'matched_transaction_id' => $reading->id,
        ]);

        Log::info('SMS Payment: ผูก SMS ใบจริงเข้าบิลที่เพิ่งถูกตัดไปก่อน', [
            'notification_id' => $notification->id,
            'reading_id' => $reading->id,
            'bill_reference' => $reading->bill_reference,
            'amount' => $notification->amount,
        ]);

        return $reading;
    }

    /**
     * เวลาโอนตามสลิปที่ตัดบิลนี้ (เวลาไทย) — null = ไม่รู้ (ห้ามเดา)
     */
    private function slipTransferTime(FortuneReading $reading): ?\Carbon\Carbon
    {
        if (empty($reading->slipok_trans_ref)) {
            return null;
        }

        $raw = \App\Models\SlipVerification::where('trans_ref', $reading->slipok_trans_ref)->value('raw');
        $raw = is_string($raw) ? json_decode($raw, true) : $raw;
        $ts = data_get($raw, 'data.transTimestamp') ?? data_get($raw, 'transTimestamp');
        if (empty($ts)) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($ts)->setTimezone('Asia/Bangkok');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * 🧾 (2026-10-04) สลิปเพิ่งตัดบิล → ผูก SMS เงินเข้าของการโอนครั้งเดียวกันที่มาถึงก่อนแล้ว
     *
     * บิล "โอนก่อนสร้างบิล": ลูกค้าโอน → SMS เข้า /notify ตอนยังไม่มีบิล (ค้าง pending/รอแอดมินตรวจ)
     * → ส่งสลิปตามมา → SlipOK ผ่าน → ระบบสร้างบิล+ตัดบิลให้ แต่ไม่เคยกลับไปผูก SMS ก้อนนั้น
     * (prod 30 วัน: 7/8 บิล) → แอพเห็นเงินเข้าไม่มีบิล + ช่องหลักฐานของบิลเป็นข้อมูลแทนที่
     *
     * เกณฑ์เดียวกับ SlipOkService::slipMatchesUsedSmsPayment — ยอดตรงเป๊ะ + เวลา SMS ห่างเวลาโอนในสลิป ≤ ±2 นาที
     * เจอใบเดียวเท่านั้นถึงผูก (หลายใบ = ไม่เดา) · ไม่แตะ SMS ที่ผูกบิลอื่นแล้ว / ของจันทรา.online / ที่แอดมินตีตก
     *
     * @param  array  $verify  ผล SlipOK (ต้องมี amount + trans_timestamp)
     */
    public function attachSmsToSlipPaidBill(FortuneReading $reading, array $verify): ?SmsPaymentNotification
    {
        $amount = $verify['amount'] ?? null;
        $ts = $verify['trans_timestamp'] ?? null;
        if (! $reading->is_paid || ! empty($reading->sms_notification_id) || $amount === null || empty($ts)) {
            return null;
        }

        // สลิป transTimestamp = UTC (Z) → แปลงเป็นเวลาไทยให้ตรงกับ sms_timestamp
        $slipTime = \Carbon\Carbon::parse($ts)->setTimezone('Asia/Bangkok');
        $amt = (float) $amount;

        $candidates = SmsPaymentNotification::query()
            ->where('type', 'credit')
            ->whereBetween('amount', [$amt - 0.001, $amt + 0.001])
            ->whereBetween('sms_timestamp', [
                $slipTime->copy()->subMinutes(2)->toDateTimeString(),
                $slipTime->copy()->addMinutes(2)->toDateTimeString(),
            ])
            ->whereNull('matched_transaction_id')
            ->whereNotIn('status', ['external', 'rejected'])
            ->limit(2)
            ->get();

        if ($candidates->count() !== 1) {
            if ($candidates->count() > 1) {
                Log::warning('⚠️ SMS Payment: สลิปตัดบิลแล้ว แต่ SMS ยอด/เวลาตรงหลายใบ — ไม่เดา', [
                    'reading_id' => $reading->id,
                    'amount' => $amt,
                    'notification_ids' => $candidates->pluck('id')->all(),
                ]);
            }

            return null;
        }

        $sms = $candidates->first();

        // 🔒 compare-and-swap — กันสองทางชิงผูก SMS ใบเดียวกัน
        $claimed = SmsPaymentNotification::whereKey($sms->id)
            ->whereNull('matched_transaction_id')
            ->update(['status' => 'matched', 'matched_transaction_id' => $reading->id]);
        if ($claimed === 0) {
            return null;
        }

        // บิลจ่ายแล้ว → confirmPayment เติมแค่ sms_notification_id / sender_info / sender_bank
        $reading->confirmPayment($sms->fresh());

        Log::info('SMS Payment: ผูก SMS เงินเข้าเข้าบิลที่สลิปตัด', [
            'reading_id' => $reading->id,
            'bill_reference' => $reading->bill_reference,
            'notification_id' => $sms->id,
            'amount' => $amt,
        ]);

        return $sms;
    }

    /**
     * @param  FortuneReading|null  $preResolved  บิลที่ด่านกู้หามาให้แล้ว (ข้ามการค้นด้วย unique amount)
     */
    protected function handleFortuneReadingPayment(SmsPaymentNotification $notification, ?FortuneReading $preResolved = null): bool
    {
        // 🔒 GUARD #1 (2026-04-28): SMS notification นี้ถูก match ไปบิลอื่นแล้ว → ห้าม reuse
        // กฎทอง: 1 SMS ใช้ได้กับ 1 บิล เท่านั้น
        // เคสที่กัน: notification ถูก reprocess (เช่น admin คลิก retry, queue replay)
        if ($notification->matched_transaction_id !== null) {
            Log::warning('🚫 SMS Payment: notification ถูก match แล้ว — ปฏิเสธ reuse', [
                'notification_id' => $notification->id,
                'matched_transaction_id' => $notification->matched_transaction_id,
                'matched_status' => $notification->status,
            ]);

            return false;
        }

        $amount = (float) $notification->amount;
        // 🔒 SMS timestamp — ใช้กัน SMS ที่มาก่อนบิลถูกสร้าง
        $smsTimestamp = $notification->sms_timestamp ?? $notification->created_at;

        // ขั้นที่ 1: ค้นหา FortuneReading ที่รอชำระเงินด้วย unique amount ที่ยังไม่หมดอายุ
        // ⭐ ส่ง smsTimestamp เพื่อกัน bill ใหม่ที่ยอดตรงแต่สร้างหลัง SMS
        //   (2026-09-02) $preResolved = ด่านกู้บิลโอนขาดหาไว้ให้แล้ว → ใช้เลย ไม่ต้องค้นซ้ำ
        $reading = $preResolved ?: FortuneReading::findByUniqueAmount($amount, $smsTimestamp);

        // ขั้นที่ 2: Grace period — ค้นหา unique amount ที่เพิ่งหมดอายุ (ภายใน 30 นาที)
        // กรณีลูกค้าโอนช้ากว่าเวลาที่กำหนด แต่ยังอยู่ใน grace period
        if (! $reading) {
            $reading = $this->findFortuneReadingByExpiredAmount($amount, $smsTimestamp);

            if ($reading) {
                Log::info('SMS Payment: พบ Fortune Reading ผ่าน grace period (unique amount หมดอายุแล้ว)', [
                    'notification_id' => $notification->id,
                    'reading_id' => $reading->id,
                    'amount' => $amount,
                ]);
            }
        }

        // 🚫 REMOVED (2026-04-28): Step 3 amount_paid fallback
        // เดิม: where('amount_paid', $amount) → match ใครก็ได้ที่บิลตรง 90 นาที
        // อันตรายเกินไป — ถ้า UPA ของบิลเก่าถูก cleanup แต่บิลใหม่ยอดตรง → match ผิด
        // หลัง remove: ถ้า UPA หาย → ไป orphan flag ตามปกติ (admin แก้มือ ปลอดภัยกว่า)

        if (! $reading) {
            return false;
        }

        // Recovery: ถ้า reading ถูก cleanup ปิดไปแล้ว (completed) แต่ยังไม่ได้จ่าย → กู้คืนกลับมา
        // แยกเช็คตาม reading_type เพราะ Celtic Cross ใช้ status คนละชุด
        $expectedPendingStatus = $reading->reading_type === FortuneReading::READING_TYPE_CELTIC_CROSS
            ? FortuneReading::STATUS_CELTIC_PENDING_PAYMENT
            : FortuneReading::STATUS_PENDING_PAYMENT;

        if ($reading->conversation_status !== $expectedPendingStatus && ! $reading->is_paid) {
            Log::info('SMS Payment: กู้คืน Fortune Reading ที่หมดอายุ/ถูกปิด กลับเป็น pending_payment', [
                'reading_id' => $reading->id,
                'old_status' => $reading->conversation_status,
                'expected_status' => $expectedPendingStatus,
                'amount' => $amount,
            ]);
            $reading->update(['conversation_status' => $expectedPendingStatus]);
        }

        // ระบุ platform และ user ID ที่จะส่งข้อความ
        // ✅ ตรวจจับ LINE user จาก ID format (U + 32 hex chars) เป็น fallback
        // ป้องกันกรณี reading เก่าที่ยังไม่มี platform field
        $userId = $reading->platform_user_id ?? $reading->facebook_user_id;
        $platform = $reading->platform;
        if (! $platform) {
            $platform = \App\Services\Fortune\FortuneRecipient::platformFromUserId((string) ($userId));
        }

        Log::info('SMS Payment: พบ Fortune Reading ที่รอชำระ', [
            'notification_id' => $notification->id,
            'reading_id' => $reading->id,
            'amount' => $amount,
            'platform' => $platform,
            'user_id' => $userId,
        ]);

        // 🩹 (2026-05-09 audit fix P3) Cache::lock + idempotency flag
        //    เคสเดิม: 2 SMS notifications สำหรับ payment เดียว (เช่น K Bank ฝาก/รับ push 2 ครั้ง)
        //    → ทั้งคู่ผ่าน matched_transaction_id IS NULL check (คนละ notification row)
        //    → confirmPayment idempotent (paid_at คงที่) แต่ side effects (push msg + FCM +
        //      dispatch Job) ยิงซ้ำ → ลูกค้าเห็น "ระบบตัดบิลเรียบร้อย" 2 ครั้ง
        //    Fix: lock เฉพาะ reading.id + ตั้ง flag sms_match_processed → idempotent ทุก path
        // 🩹 (self-review H1) wrap Cache::lock ใน try/catch — กัน Redis outage block payment
        $lock = null;
        $lockAcquired = false;
        try {
            $lock = \Illuminate\Support\Facades\Cache::lock("sms-fortune-match:{$reading->id}", 30);
            $lockAcquired = $lock->get();
        } catch (\Throwable $cacheErr) {
            Log::warning('🔒 SMS Payment: Cache::lock failed — proceeding WITHOUT dedup (cache outage)', [
                'reading_id' => $reading->id,
                'notification_id' => $notification->id,
                'error' => $cacheErr->getMessage(),
            ]);
            // Continue without lock — better than blocking payment matching
        }

        // Lock created แต่ไม่ได้ → ถูกถือโดย notification อื่น (concurrent) → dedup skip
        if ($lock !== null && ! $lockAcquired) {
            Log::info('🔒 SMS Payment: lock held by another notification — dedup skip', [
                'notification_id' => $notification->id,
                'reading_id' => $reading->id,
            ]);

            // Mark this notification as matched (เพื่อ SMS app แสดง status ถูก) แต่ไม่ทำงานซ้ำ
            $notification->update([
                'status' => 'matched',
                'matched_transaction_id' => $reading->id,
            ]);

            return true;
        }

        try {
            $reading->refresh();
            if ($reading->getConversationState('sms_match_processed', false)) {
                Log::info('🔒 SMS Payment: side effects already fired by previous notification — dedup skip', [
                    'notification_id' => $notification->id,
                    'reading_id' => $reading->id,
                    'previous_processed_at' => $reading->getConversationState('sms_match_processed_at'),
                ]);

                $notification->update([
                    'status' => 'matched',
                    'matched_transaction_id' => $reading->id,
                ]);

                return true;
            }

            // ✨ Mark processed helper — เรียกก่อน return true ทุก path กัน duplicate ที่
            //    มาทีหลัง (lock acquired แล้วเห็น flag → skip)
            $markProcessed = function () use ($reading) {
                $reading->setConversationState('sms_match_processed', true);
                $reading->setConversationState('sms_match_processed_at', now()->toIso8601String());
            };

            // ✅ ยืนยันการชำระเงินทันที (ก่อน dispatch job)
            // เพื่อให้ response กลับไปแอพ SMS Checker แสดงสถานะ "auto_approved" ทันที
            // ไม่ใช่ค้างที่ "pending_review" จนกว่า job จะรัน confirmPayment()
            $reading->confirmPayment($notification);

            // 🛡️ (2026-05-05) Clear spam guards — ลูกค้าจ่ายเงินแล้ว ห้ามถูก silent_mode ดัก
            //   เคส: ลูกค้ารัวข้อความก่อนจ่าย → silent_mode triggered → จ่ายแล้ว push prompt
            //   → ลูกค้าตอบ "พร้อม" → silent_mode ยังอยู่ → บอทเงียบ
            //   Fix: clear silent + rapid + paid_active cache ทุกครั้งที่ payment matched
            \Illuminate\Support\Facades\Cache::forget("fortune:silent:{$userId}");
            \Illuminate\Support\Facades\Cache::forget("fortune:rapid:{$userId}");
            \Illuminate\Support\Facades\Cache::forget("fortune:has_paid_active:{$userId}");

            Log::info('SMS Payment: confirmPayment ทันที (ก่อน dispatch job)', [
                'reading_id' => $reading->id,
                'notification_id' => $notification->id,
                'is_paid' => $reading->is_paid,
                'conversation_status' => $reading->conversation_status,
                'reading_type' => $reading->reading_type,
            ]);

            // 🔮 Celtic Cross fork — push "ตัดบิลแล้ว + เปิดไพ่ใบ 1/10" ทันที (ไม่ต้องรอ AI generate)
            if ($reading->reading_type === FortuneReading::READING_TYPE_CELTIC_CROSS) {
                $celticResult = $this->handleCelticPaymentMatched($reading, $notification, $platform, $userId, $amount);
                $markProcessed();

                return $celticResult;
            }

            // 💰 (2026-05-10) Deep 39 Pay-First fork — จ่ายก่อนเก็บข้อมูล
            //   เดิม: ตรวจ flag pay_first_mode + ไม่มี birth_date → ขอวันเกิดต่อ
            //   ปัญหา (2026-05-13 user report): บิลที่สร้างก่อน $payFirst fix → flag ไม่ถูก set
            //     → fall through → dispatch AI Job → AI gen โดยไม่มีวันเกิด → fail → ส่ง error
            //     "😔 ขออภัยค่ะ ระบบ AI ขัดข้องชั่วคราว..." ให้ลูกค้า
            //   ใหม่: ตรวจ data presence แทน flag — ถ้า Deep + จ่ายแล้วแต่ไม่มี birth_date → ขอวันเกิด
            //         (ครอบคลุมทั้งบิลใหม่ที่มี flag + บิลเก่าที่ไม่มี flag)
            $isDeepReading = $reading->reading_type === FortuneReading::READING_TYPE_DEEP;
            $hasNoBirthdate = empty($reading->birth_date);
            if ($isDeepReading && $hasNoBirthdate) {
                // ตั้ง flag ให้บิลนี้รู้ว่า pay-first (สำหรับ flow ต่อเนื่อง — Job retry, scheduler ฯลฯ)
                $reading->setConversationState('pay_first_mode', true);

                $payFirstResult = $this->handleDeepPayFirstPaymentMatched($reading, $notification, $platform, $userId, $amount);
                $markProcessed();

                return $payFirstResult;
            }

            // ✅ Push แจ้งผู้ใช้ทันทีว่า "ชำระเงินเรียบร้อย กำลังวิเคราะห์ดวง"
            // ใช้ message_tag: POST_PURCHASE_UPDATE เพื่อ push นอก messaging window ได้
            $reading->setConversationState('wait_message_sent', true);
            $reading->setConversationState('wait_message_sent_at', now()->toIso8601String());

            try {
                $settings = FortuneTellingSetting::getSettings();
                $channelManager = new FortuneChannelManager($settings);

                $userName = $reading->facebook_user_name ?? 'คุณ';
                $billRef = $reading->bill_reference ?? '-';
                $paymentConfirmedMessage = "✅ ระบบตัดบิลเรียบร้อยแล้วค่ะ คุณ{$userName}\n\n"
                    ."🔖 เลขที่บิล: {$billRef}\n"
                    .'💰 ยอดที่ได้รับ: ฿'.number_format($amount, 2)."\n\n"
                    ."═══════════════════════\n"
                    ."🌙 *แม่หมอจันทรากำลังคำนวณดวงดาวให้*\n"
                    ."═══════════════════════\n\n"
                    ."✨ กำลังเปิดดาวเจ้าชนะของเจ้าชะตา\n"
                    ."🃏 เรียงไพ่ยิปซีตามพลังจิตที่เลือก\n"
                    ."🔮 รวบรวมพลังจักรวาลเข้าสู่คำทำนาย\n\n"
                    ."⏳ ใช้เวลา 1-3 นาที — ขอให้เจ้าชะตารอสักครู่\n"
                    .'จะส่งคำทำนายให้ทันทีเมื่อพร้อมนะคะ 🙏';

                $pushSent = $this->sendPaidBoxOnce($reading, fn () => $channelManager->sendResponse($platform, $userId, [
                    'action' => 'payment_confirmed_wait',
                    'message' => $paymentConfirmedMessage,
                    'reading' => $reading,
                ], ['from_admin' => true, 'message_tag' => 'POST_PURCHASE_UPDATE']));

                Log::info('SMS Payment: push แจ้ง "ชำระเงินเรียบร้อย" สำเร็จ', [
                    'reading_id' => $reading->id,
                    'platform' => $platform,
                    'sent' => $pushSent,
                ]);

                // ⏳ แสดง loading animation บน LINE ให้ลูกค้ารู้ว่าบอทกำลังทำงาน (ไม่ได้เงียบ)
                // Animation นี้จะแสดง 60 วินาที — Job retry/check-pending จะเติมต่อถ้านานกว่านั้น
                if ($platform === 'line') {
                    try {
                        $lineService = new \App\Services\LineFortuneService($settings);
                        $lineService->showLoadingAnimation($userId, 60);
                    } catch (\Exception $loadingErr) {
                        // ไม่ critical — ถ้า loading animation ล้มเหลวก็ไม่ต้องหยุดโฟล
                        Log::debug('SMS Payment: LINE loading animation ล้มเหลว (ไม่ critical)', [
                            'error' => $loadingErr->getMessage(),
                        ]);
                    }
                }
            } catch (\Exception $pushErr) {
                // Push ล้มเหลวไม่ critical — ผู้ใช้จะได้รับแจ้งเมื่อส่งข้อความมา
                Log::warning('SMS Payment: push แจ้ง "ชำระเงินเรียบร้อย" ล้มเหลว (ไม่ critical)', [
                    'reading_id' => $reading->id,
                    'platform' => $platform,
                    'error' => $pushErr->getMessage(),
                ]);
            }

            // ✅ เช็คว่ามีคำทำนายพร้อมแล้วหรือยัง → ตั้ง flag เพื่อให้ replyMessage ส่งได้
            $reading->refresh();
            if (! empty($reading->deep_response) && ! $reading->getConversationState('reading_sent_directly', false)) {
                $reading->setConversationState('reading_ready_for_reply', true);
                $reading->setConversationState('reading_ready_at', now()->toIso8601String());

                Log::info('SMS Payment: คำทำนายพร้อมแล้ว → ตั้ง flag reading_ready_for_reply', [
                    'reading_id' => $reading->id,
                ]);
            }

            // 🌙 (2026-05-08 v3) Quiet Period — กันลูกค้ารัวข้อความระหว่าง AI gen
            //   ลูกค้าโอนเงินแล้วใจร้อน รัวพิมพ์ "ทำนายให้แล้ว?" / "เร็วหน่อย" หลายข้อความ
            //   bot ตอบทุกข้อความ → คำทำนายที่กำลัง gen ถูก spam messages เลื่อนหายในแชท
            //   Fix: set flag → processMessage silent skip + announce 1 ครั้งต่อ 60 วิ
            //   Clear flag: ตอน processPaymentConfirmed return success (predictions ส่งหมดแล้ว)
            try {
                \Illuminate\Support\Facades\Cache::put(
                    "fortune:gen_processing:{$userId}",
                    ['reading_id' => $reading->id, 'started_at' => now()->toIso8601String()],
                    now()->addMinutes(5)
                );
            } catch (\Throwable $cacheErr) {
                // Cache fail = ไม่ block flow ของ payment matching
                Log::debug('SMS Payment: gen_processing flag set fail (non-blocking)', [
                    'error' => $cacheErr->getMessage(),
                ]);
            }

            // Dispatch background job → ไม่ติด web server timeout / SMS webhook timeout
            // Job จะ: สร้าง chart → สร้างคำทำนาย 2 ข้อ → ส่ง Messenger → save DB
            // (confirmPayment() ถูกเรียกแล้วด้านบน — job จะเรียกซ้ำก็ไม่เป็นไร เป็น idempotent)
            // ⚠️ อัพเดท notification เป็น matched หลัง dispatch สำเร็จ (ไม่ใช่ก่อน)
            try {
                ProcessDeepFortuneReadingJob::dispatchSmart(
                    $reading->id, $notification->id, $platform, $userId
                );

                // Dispatch สำเร็จ → อัพเดท notification เป็น matched
                $notification->update([
                    'status' => 'matched',
                    'matched_transaction_id' => $reading->id,
                ]);

                Log::info('SMS Payment: dispatch ProcessDeepFortuneReadingJob สำเร็จ', [
                    'reading_id' => $reading->id,
                    'notification_id' => $notification->id,
                    'platform' => $platform,
                    'user_id' => $userId,
                ]);

                // ส่ง FCM push ให้แอพอัพเดทสถานะทันที (จาก "รอจับคู่" → "ชำระแล้ว")
                try {
                    app(FcmNotificationService::class)->notifyFortuneReadingMatched($reading, $notification);
                } catch (\Exception $fcmErr) {
                    Log::warning('SMS Payment: FCM push fortune_reading_matched ล้มเหลว (ไม่ critical)', [
                        'error' => $fcmErr->getMessage(),
                    ]);
                }

                $markProcessed();

                return true;

            } catch (\Exception $e) {
                TransactionGuard::rethrowIfAborted($e);

                Log::error('SMS Payment: dispatch job ล้มเหลว — ลอง sync fallback', [
                    'reading_id' => $reading->id,
                    'platform' => $platform,
                    'error' => $e->getMessage(),
                ]);

                // Fallback: ลอง process sync ทันที (ขยาย execution time)
                try {
                    \set_time_limit(300);

                    // Flush response กลับ user ก่อน (ถ้าเป็น FPM)
                    if (\function_exists('fastcgi_finish_request')) {
                        \fastcgi_finish_request();
                    }

                    $settings = FortuneTellingSetting::getSettings();
                    $conversationService = new FortuneConversationService($settings);
                    $channelManager = new FortuneChannelManager($settings);

                    $result = $conversationService->processPaymentConfirmed(
                        $reading, $notification, $channelManager, $platform, $userId
                    );

                    // ถ้าไม่ได้ streaming (fallback) → ส่งข้อความรวม
                    if (empty($result['streaming']) && ! empty($result['message'])) {
                        $channelManager->sendResponse($platform, $userId, $result);
                    }

                    // Sync สำเร็จ → mark matched
                    $notification->update([
                        'status' => 'matched',
                        'matched_transaction_id' => $reading->id,
                    ]);

                    Log::info('SMS Payment: sync fallback สำเร็จ', [
                        'reading_id' => $reading->id,
                        'action' => $result['action'] ?? 'unknown',
                    ]);

                    $markProcessed();

                    return true;

                } catch (\Exception $syncErr) {
                    Log::critical('SMS Payment: sync fallback ล้มเหลว!', [
                        'reading_id' => $reading->id,
                        'error' => $syncErr->getMessage(),
                        'trace' => substr($syncErr->getTraceAsString(), 0, 500),
                    ]);

                    // Mark เป็น matched เพราะเงินโอนมาแล้ว แต่ใส่ notes ว่า dispatch ล้มเหลว
                    $notification->update([
                        'status' => 'matched',
                        'matched_transaction_id' => $reading->id,
                        'notes' => 'dispatch + sync fallback failed: '.$syncErr->getMessage(),
                    ]);

                    // ❌ ไม่ส่ง error message ให้ลูกค้า — ลูกค้าได้รับ "รอสักครู่" ไปแล้ว
                    // fortune:check-pending จะ retry ให้อัตโนมัติทุก 1 นาที
                    Log::info('SMS Payment: dispatch ล้มเหลว → รอ check-pending retry', [
                        'reading_id' => $reading->id,
                    ]);

                    $markProcessed();

                    return true; // return true เพราะ matched แล้ว (เงินโอนมาจริง) แค่ dispatch ล้มเหลว
                }
            }
        } finally {
            // 🔓 (2026-05-09 audit fix P3) Release lock — auto release ผ่าน TTL 30s ก็ได้
            //    แต่ explicit release ดีกว่า กัน lock contention โดยไม่จำเป็น
            // 🩹 (self-review H1) เช็ค $lockAcquired ก่อน release — กัน lock null (cache outage)
            if ($lockAcquired && $lock !== null) {
                try {
                    $lock->release();
                } catch (\Throwable $releaseErr) {
                    // ignore — non-blocking
                }
            }
        }
    }

    /**
     * ส่งข้อความยาวไปยัง Messenger โดยแบ่งเป็นหลายข้อความ
     */
    protected function sendLongMessageToMessenger(FacebookWebhookService $facebookService, string $recipientId, string $message): void
    {
        $maxLength = 1800;

        if (mb_strlen($message) <= $maxLength) {
            $facebookService->sendMessage($recipientId, $message);

            return;
        }

        // แบ่งข้อความตาม paragraph หรือ ═══
        $parts = preg_split('/(?=═══════════════════════)/', $message);

        $currentMessage = '';
        foreach ($parts as $part) {
            if (mb_strlen($currentMessage.$part) > $maxLength && ! empty($currentMessage)) {
                $facebookService->sendMessage($recipientId, trim($currentMessage));
                usleep(300000); // รอ 300ms ระหว่างข้อความ
                $currentMessage = $part;
            } else {
                $currentMessage .= $part;
            }
        }

        if (! empty($currentMessage)) {
            $facebookService->sendMessage($recipientId, trim($currentMessage));
        }
    }

    /**
     * ค้นหา FortuneReading จาก unique amount ที่เพิ่งหมดอายุ (grace period)
     *
     * กรณีลูกค้าโอนเงินช้ากว่าเวลาที่กำหนด (60 นาที) แต่ unique amount
     * เพิ่งหมดอายุไม่นาน (ภายใน 30 นาทีหลังหมดอายุ)
     * → ยังสามารถจับคู่กับ FortuneReading ที่รอชำระเงินได้
     */
    protected function findFortuneReadingByExpiredAmount(float $amount, ?\Carbon\Carbon $smsTimestamp = null): ?FortuneReading
    {
        // ⏰ (2026-08-07) ขยาย grace ให้เท่ากับ "อายุบิลจริง" แทนค่าคงที่ 30 นาที
        //
        //   ปัญหาเดิม: บิลมีชีวิต 3 ชม. (bill_payment_timeout_minutes) แต่ยอดจองตายที่ 30 นาที
        //   + grace อีก 30 นาที → ลูกค้าที่โอนหลังชั่วโมงที่ 1 จับคู่ไม่ได้เลยทั้งที่บิลยังอยู่
        //   prod: เจอเคสลูกค้าโอนช้า 5 รายการ 497.65 บาท ตกค้างไม่มีใครจับคู่
        //
        //   ➕ รับสถานะ 'cancelled' ด้วย — บิลที่หมดเวลาถูกยกเลิกจะเซ็ต UPA เป็น cancelled
        //      (ไม่ใช่ expired) ของเดิมจึงไม่มีวันเจอเคสนี้เลย
        //      prod: UPA cancelled 1,012 ตัว vs expired เพียง 177
        $gracePeriodMinutes = max(30, FortuneReading::billTimeoutMinutes());
        $smsTimestamp = $smsTimestamp ?? now();

        $candidates = UniquePaymentAmount::where('unique_amount', $amount)
            ->where('transaction_type', 'fortune_reading')
            ->whereIn('status', ['reserved', 'expired', 'cancelled'])
            ->where('expires_at', '<=', now())
            ->where('expires_at', '>', now()->subMinutes($gracePeriodMinutes))
            // 🔒 (2026-04-28) SMS ต้องมาหลัง bill ถูกสร้าง — กัน SMS ก่อน bill
            ->where('created_at', '<=', $smsTimestamp)
            ->orderBy('expires_at', 'desc')
            ->lockForUpdate()
            ->get();

        // 🚨 ด่านกันจ่ายเงินผิดคน — ยอดทศนิยมถูก "เวียนใช้ซ้ำ" ได้
        //   UniquePaymentAmount::generate() กันเฉพาะ suffix ที่ status='reserved' และยังไม่หมดอายุ
        //   → ยอด 99.36 ของบิลที่ยกเลิกไปแล้ว ถูกจ่ายให้บิลใหม่ได้ทันที
        //   ยิ่งขยายหน้าต่างยิ่งมีโอกาสเจอหลายใบพร้อมกัน ถ้าเดาผิด = ตัดเงินเข้าบิลผิดคน
        //   เจอมากกว่า 1 ใบ → ไม่เดา ปล่อยไปทาง orphan/แอดมินตรวจเอง (ปลอดภัยกว่า)
        if ($candidates->count() > 1) {
            Log::warning('⚠️ SMS Payment: grace period เจอ UPA ยอดซ้ำหลายใบ — ไม่เดา ส่งให้แอดมินตรวจ', [
                'amount' => $amount,
                'candidate_ids' => $candidates->pluck('id')->all(),
                'grace_minutes' => $gracePeriodMinutes,
            ]);

            return null;
        }

        $uniquePayment = $candidates->first();

        if (! $uniquePayment) {
            return null;
        }

        // ค้นหา FortuneReading ที่ยังรอชำระ หรือ cleanup ปิดไปแล้ว (completed) แต่ยังไม่ได้จ่าย
        return FortuneReading::where('unique_payment_amount_id', $uniquePayment->id)
            ->where('is_paid', false)
            ->whereIn('conversation_status', [
                FortuneReading::STATUS_PENDING_PAYMENT,
                FortuneReading::STATUS_CELTIC_PENDING_PAYMENT, // 🔮 Celtic Cross รองรับ recovery ด้วย
                FortuneReading::STATUS_COMPLETED, // cleanup อาจปิดไปแล้ว → recover
            ])
            ->first();
    }

    /**
     * ส่งกล่อง "ตัดบิลเรียบร้อย" ครั้งเดียวต่อบิลในคำขอนี้
     *
     * processNotification เริ่มใหม่ทั้งก้อนเมื่อฐานข้อมูลชนล็อก — ข้อความที่ส่งออกไปแล้วย้อนไม่ได้
     * รอบถัดไปจึงบันทึกเงินใหม่อย่างเดียว ไม่ส่งข้อความซ้ำ (LINE push มีโควต้า)
     *
     * @param  callable(): mixed  $send
     */
    private function sendPaidBoxOnce(FortuneReading $reading, callable $send): bool
    {
        if (isset($this->paidBoxSent[$reading->id])) {
            return true;
        }

        $sent = (bool) $send();
        if ($sent) {
            $this->paidBoxSent[$reading->id] = true;
        }

        return $sent;
    }

    /**
     * 🔮 จัดการ Celtic Cross payment matched — push "เริ่มเปิดไพ่ใบที่ 1/10" ทันที
     *
     * ต่างจาก 39฿ flow:
     * - ไม่ dispatch ProcessDeepFortuneReadingJob (ยังไม่ต้องสร้างคำทำนาย)
     * - แต่ transition reading ไป STATUS_CELTIC_PICKING แล้ว push ข้อความเชิญตั้งจิตเปิดไพ่ใบที่ 1
     *
     * เรียกจาก:
     *   1. matchAndProcessFortuneReading() — auto SMS match (มี notification เสมอ)
     *   2. SmsPaymentController::approveOrder/bulkApprove/etc. — admin manual approve (notification อาจเป็น null)
     *
     * @param  SmsPaymentNotification|null  $notification  ถ้า null จะข้าม update notification status (admin force approve case)
     */
    public function handleCelticPaymentMatched(
        FortuneReading $reading,
        ?SmsPaymentNotification $notification,
        string $platform,
        string $userId,
        float $amount
    ): bool {
        try {
            $settings = FortuneTellingSetting::getSettings();

            // 🆕 (2026-06-03) บันทึกยอดที่รับจริงลงบิล (SMS amount / admin force actual)
            //   amount_paid = ยอดบิลตั้งไว้ (unique amount) — ไม่ทับ
            //   amount_received = ยอดจริงที่โอนเข้ามา → แสดงในหน้า admin ให้ตรงตามจริง
            if ($amount > 0) {
                try {
                    $reading->forceFill(['amount_received' => $amount])->save();
                } catch (\Throwable $e) {
                    // non-blocking — ไม่ให้กระทบ flow ตัดบิล
                }
            }

            // 1. ส่งข้อความ "ตัดบิลเรียบร้อย" + เริ่มเปิดไพ่ใบที่ 1/10
            //    เรียก trait method ผ่าน FortuneConversationService::onCelticPaymentConfirmed
            //    ซึ่งจะ:
            //      - update conversation_status → CELTIC_PICKING
            //      - return array ที่มี message + first card prompt
            $conversationService = new FortuneConversationService($settings);
            $celticResponse = $conversationService->onCelticPaymentConfirmed($reading);

            // 2. ปรับข้อความให้มี "ตัดบิลเรียบร้อย" prefix สำหรับ proactive push
            $userName = $reading->facebook_user_name ?? 'เจ้าชะตา';
            $billRef = $reading->bill_reference ?? '-';
            $payAmountStr = number_format($amount, 2);

            $billConfirmHeader = "✅ ระบบตัดบิลเรียบร้อยแล้วค่ะ คุณ{$userName}\n\n"
                ."🔖 เลขที่บิล: {$billRef}\n"
                ."💰 ค่าครูที่ได้รับ: ฿{$payAmountStr}\n\n"
                ."═══════════════════════\n"
                ."🔮 *Celtic Cross Tarot — เริ่มเลย!*\n"
                ."═══════════════════════\n\n";

            $celticResponse['message'] = $billConfirmHeader.($celticResponse['message'] ?? '');

            // 3. Push ผ่าน channel manager (ใช้ POST_PURCHASE_UPDATE tag)
            // 🤫 (2026-10-06) แอดมินเทคโอเวอร์อยู่ → ตัดบิล/เปลี่ยนสถานะ/คอมมิชชั่นเหมือนเดิมทุกอย่าง
            //    แต่กล่อง "ตัดบิล + เริ่มเปิดไพ่" ถูกพักไว้ส่งตอนจบเทคโอเวอร์ + แจ้งแอดมิน (ไม่ใช่โควตาลูกค้า)
            $channelManager = new FortuneChannelManager($settings);
            $celticSendOptions = [
                'from_admin' => true,
                'message_tag' => 'POST_PURCHASE_UPDATE',
            ];
            if (\App\Services\Fortune\TakeoverSendGuard::userIsTakenOver($platform, $userId)) {
                $reading->refresh();
                \App\Services\Fortune\TakeoverResumeService::deferPaid(
                    $reading,
                    \App\Services\Fortune\TakeoverResumeService::ITEM_CELTIC_START,
                    'Celtic 99 — กล่องตัดบิล + เริ่มเปิดไพ่',
                    $celticResponse,
                    $celticSendOptions
                );
                $pushSent = false;
            } else {
                $pushSent = $this->sendPaidBoxOnce($reading, fn () => $channelManager->sendResponse($platform, $userId, $celticResponse, $celticSendOptions));
            }

            Log::info('SMS Payment (Celtic): push เริ่มเปิดไพ่ สำเร็จ', [
                'reading_id' => $reading->id,
                'platform' => $platform,
                'sent' => $pushSent,
                'next_position' => $reading->fresh()->getNextCelticPosition(),
            ]);

            // 4. Mark notification matched (skip ถ้า admin force approve โดยไม่มี SMS)
            if ($notification) {
                $notification->update([
                    'status' => 'matched',
                    'matched_transaction_id' => $reading->id,
                ]);

                // 5. FCM push ให้แอพ SMS Checker อัพเดทสถานะ (ต้องมี notification)
                try {
                    app(FcmNotificationService::class)->notifyFortuneReadingMatched($reading, $notification);
                } catch (\Exception $fcmErr) {
                    Log::warning('SMS Payment (Celtic): FCM push ล้มเหลว (ไม่ critical)', [
                        'error' => $fcmErr->getMessage(),
                    ]);
                }
            }

            // 6. 🆕 (2026-05-13) Auto-register + commission distribution
            //    เดิม: Celtic แตก fork ใน parent (line 769-775) → ข้าม processPaymentConfirmed
            //    → ไม่มี user_id assign → commission ไม่ทำงาน (ลูกค้า Celtic 99฿ ทุกบิล user_id=NULL)
            //    Fix: เรียก processAffiliateAndCommissions (logic เดียวกับ Deep 39฿) — ทุกอย่างใน try/catch
            try {
                $conversationService->processAffiliateAndCommissions(
                    $reading,
                    $platform,
                    $userId,
                    $channelManager
                );
            } catch (\Throwable $affErr) {
                // ชนล็อก = การยืนยันจ่ายเงินที่ทำไว้ข้างบนถูกย้อนไปด้วยแล้ว → ให้เริ่มใหม่ทั้งก้อน
                TransactionGuard::rethrowIfAborted($affErr);

                // ห้าม error กระทบการ push first card (ที่สำเร็จไปแล้ว)
                Log::warning('SMS Payment (Celtic): auto-register + commission ล้มเหลว (ไม่ critical)', [
                    'reading_id' => $reading->id,
                    'platform' => $platform,
                    'error' => $affErr->getMessage(),
                ]);
            }

            return true;
        } catch (\Throwable $e) {
            // ชนล็อก = is_paid ถูกย้อนไปแล้ว ห้ามตอบว่าจับคู่สำเร็จ
            TransactionGuard::rethrowIfAborted($e);

            Log::critical('SMS Payment (Celtic): handleCelticPaymentMatched ล้มเหลว', [
                'reading_id' => $reading->id,
                'platform' => $platform,
                'error' => $e->getMessage(),
                'trace' => substr($e->getTraceAsString(), 0, 500),
            ]);

            // confirmPayment() ถูกเรียกไปแล้ว — เงินอยู่ใน DB เรียบร้อย
            // ลูกค้าจะได้ message ตอนทักกลับ (handleCelticPendingPayment refresh เจอ is_paid)
            return true;
        }
    }

    /**
     * 💰 (2026-05-10) Deep 39 Pay-First — handle payment ก่อนข้อมูลครบ
     *
     * Pay-First flow: ลูกค้ากด "39" → สร้างบิลทันที → จ่ายเงิน → flow นี้ทำงาน
     *   1. confirmPayment() ถูกเรียกไปแล้วใน parent (is_paid=true, status=PAID)
     *   2. เปลี่ยน status → COLLECTING_BIRTHDATE (กลับเข้า flow เก็บข้อมูล)
     *   3. Push "ขอบคุณค่ะ ขอวันเกิด" ผ่าน POST_PURCHASE_UPDATE
     *   4. ❌ ไม่ dispatch ProcessDeepFortuneReadingJob (ยังไม่มี data ให้ทำนาย)
     *   5. ลูกค้าใส่วันเกิด → continueConversation รู้ status → handleBirthdateInput
     */
    public function handleDeepPayFirstPaymentMatched(
        FortuneReading $reading,
        ?SmsPaymentNotification $notification,
        string $platform,
        string $userId,
        float $amount
    ): bool {
        try {
            $settings = FortuneTellingSetting::getSettings();

            // 1. เปลี่ยน status → COLLECTING_BIRTHDATE (จาก PAID → กลับเข้า flow เก็บข้อมูล)
            //    ✅ confirmPayment() เรียกไปแล้ว → is_paid=true เก็บไว้
            //    ⚠️ override status PAID เพราะระบบยังไม่ได้ทำนาย — ต้องเก็บข้อมูลก่อน
            $reading->update(['conversation_status' => FortuneReading::STATUS_COLLECTING_BIRTHDATE]);

            // 2. ปรับข้อความขอบคุณ + ขอวันเกิด
            $userName = $reading->facebook_user_name ?? 'เจ้าชะตา';
            $billRef = $reading->bill_reference ?? '-';
            $payAmountStr = number_format($amount, 2);

            // 🔁 (2026-06-08) ดึง 2 ทาง — เคยให้วันเกิด (39/Celtic) → ไม่ถามซ้ำ ข้ามไปตั้งจิตเปิดไพ่เลย
            //   พื้นชะตาเก็บที่ column birth_date เดียวกันทั้ง 39 และ Celtic → reuse ข้ามระบบได้
            $reuseResult = null;
            try {
                $fcsForReuse = new \App\Services\FortuneConversationService($settings);
                $priorBirth = $fcsForReuse->findReusableBirthDateForUser($reading);
                if ($priorBirth !== null) {
                    $reuseResult = $fcsForReuse->beginDeepGeneralReading($reading, $priorBirth->format('Y-m-d'));
                    // 🆕 (2026-06-23, owner) ตั้ง flag ให้ตรงกับ path processPaymentConfirmed —
                    //   เปิดให้ลูกค้า "พิมพ์วันเกิดใหม่ทับ" ได้ที่ขั้นตั้งจิต (handleTarotCardDraw)
                    $reading->setConversationState('birthdate_auto_filled', true);
                    $reading->setConversationState('birthdate_reused_from_history', $priorBirth->format('Y-m-d'));
                    Log::info('SMS Payment (Pay-First Deep 39): reuse วันเกิดเดิม → ข้ามขั้นถามวันเกิด', [
                        'reading_id' => $reading->id,
                        'birth_date' => $priorBirth->format('Y-m-d'),
                    ]);
                }
            } catch (\Throwable $reuseErr) {
                Log::warning('SMS Payment (Pay-First Deep 39): reuse วันเกิดล้มเหลว → ถามตามปกติ', [
                    'reading_id' => $reading->id,
                    'error' => $reuseErr->getMessage(),
                ]);
                $reuseResult = null;
            }

            if ($reuseResult !== null) {
                // ✅ มีวันเกิดเดิม → ตัดบิล + ตั้งจิตเปิดไพ่ทันที
                //   (beginDeepGeneralReading ตั้ง status = COLLECTING_TAROT + ใส่คำถามพื้นดวงให้แล้ว)
                // 🎂 (2026-07-25, owner) "ต้องถามก่อนทำนายว่าจะใช้วันเกิดเก่าไหม"
                //   path นี้คือทางหลัก (SMS/สลิปตัดบิลอัตโนมัติ) — เดิม hardcode ข้อความ "จำได้แล้ว
                //   ไม่ต้องบอกใหม่" ทำให้ลูกค้าส่วนใหญ่ไม่เคยเห็นขั้นยืนยัน → ดวงผิดวันเกิดโดยไม่รู้ตัว
                //   ใช้ข้อความ + ปุ่มชุดเดียวกับ processPaymentConfirmed (helper กลาง)
                $thanksMessage = "✅ ระบบตัดบิลเรียบร้อยแล้วค่ะ คุณ{$userName}\n\n"
                    ."🔖 เลขที่บิล: {$billRef}\n"
                    ."💰 ค่าครู: ฿{$payAmountStr}\n\n"
                    .$fcsForReuse->buildReusedBirthdateNotePublic($reading)
                    .($reuseResult['message'] ?? '');
            } else {
                // ไม่เคยมีวันเกิด → ขอวันเกิด (ตามเดิม)
                $thanksMessage = "✅ ระบบตัดบิลเรียบร้อยแล้วค่ะ คุณ{$userName}\n\n"
                    ."🔖 เลขที่บิล: {$billRef}\n"
                    ."💰 ค่าครู: ฿{$payAmountStr}\n\n"
                    ."═══════════════════════\n"
                    ."🌙 *แม่หมอจันทรากำลังเปิดประตูดวงให้*\n"
                    ."═══════════════════════\n\n"
                    ."🪄 ตอนนี้ขั้นตอนแรกของการเปิดดวง —\n"
                    ."ขอ*วันเดือนปีเกิด*ของเจ้าชะตาก่อนนะคะ ✨\n\n"
                    ."📝 *ตัวอย่าง:* 15 มีนาคม 2538\n"
                    ."   หรือ 15/3/2538 / 15-3-2538\n\n"
                    ."💡 หากจำไม่ได้แม่นยำ — ใส่ปีก่อน เดือน ก็พอค่ะ\n"
                    .'(ค่าครูที่จ่ายแล้วจะรอเก็บไว้ตลอด ไม่หมดอายุนะคะ 🙏)';
            }

            // 3. Push ผ่าน channel manager (POST_PURCHASE_UPDATE — push ได้นอก 24hr window)
            // 🛡️ (2026-05-13 v3) Async retry — กัน webhook block
            //   เดิม (v2): sleep + retry 3 ครั้ง inline = block PHP-FPM 7 วินาที
            //              → SMS webhook timeout 10s ลูกค้ารอนาน
            //   ใหม่ (v3): ลอง inline 1 ครั้ง → fail → dispatch RetryPayFirstPushJob (async)
            //              webhook return ทันที, job retry backoff 10s/30s ใน background
            $channelManager = new FortuneChannelManager($settings);
            $pushSent = false;
            $deferredForTakeover = false;

            try {
                // 🔁 (2026-06-08) ถ้า reuse วันเกิด → ส่ง action ตั้งจิตเปิดไพ่ + ปุ่ม "พร้อมเปิดไพ่"
                //   ถ้าไม่ → action ขอวันเกิดตามเดิม
                $pushPayload = [
                    'action' => $reuseResult !== null
                        ? ($reuseResult['action'] ?? 'awaiting_tarot_intention')
                        : 'collecting_birthdate',
                    'message' => $thanksMessage,
                    'reading' => $reading,
                ];
                if ($reuseResult !== null) {
                    // 🎂 (2026-07-25) ใช้วันเกิดเดิม → ปุ่ม "✅ ใช่ ใช้วันเกิดนี้ / 📅 เปลี่ยนวันเกิด"
                    //   (ถ้าไม่ได้ reuse helper คืนปุ่ม "พร้อมเปิดไพ่" ตามเดิม)
                    $pushPayload['quick_replies'] = $fcsForReuse->buildReusedBirthdateQuickRepliesPublic($reading);
                    $pushPayload['show_quick_replies'] = true;
                }

                $payFirstSendOptions = [
                    'from_admin' => true,
                    'message_tag' => 'POST_PURCHASE_UPDATE',
                ];

                // 🤫 (2026-10-06) แอดมินเทคโอเวอร์อยู่ → ตัดบิล/เปลี่ยนสถานะเหมือนเดิม แต่กล่องขอวันเกิดถูกพักไว้
                //    ส่งตอนจบเทคโอเวอร์ (ไม่ dispatch RetryPayFirstPushJob — ไม่เผาตัวนับ retry ระหว่างเทคโอเวอร์)
                if (\App\Services\Fortune\TakeoverSendGuard::userIsTakenOver($platform, $userId)) {
                    $reading->refresh();
                    \App\Services\Fortune\TakeoverResumeService::deferPaid(
                        $reading,
                        \App\Services\Fortune\TakeoverResumeService::ITEM_PAYFIRST_BIRTHDATE,
                        'Deep 39 (จ่ายก่อน) — กล่องขอวันเกิด/ตั้งจิต',
                        $pushPayload,
                        $payFirstSendOptions
                    );
                    $deferredForTakeover = true;
                } else {
                    $pushSent = $this->sendPaidBoxOnce($reading, fn () => $channelManager->sendResponse($platform, $userId, $pushPayload, $payFirstSendOptions));
                }
            } catch (\Throwable $pushErr) {
                Log::warning('SMS Payment (Pay-First): push inline fail — จะ dispatch async job', [
                    'reading_id' => $reading->id,
                    'error' => $pushErr->getMessage(),
                ]);
            }

            if ($deferredForTakeover) {
                // พักไว้แล้ว — ไม่ต้อง retry
            } elseif ($pushSent) {
                // mark resent_at เพื่อ scheduler dedup
                $reading->setConversationState('birthdate_resent_at', now()->toIso8601String());
            } else {
                // ❌ Inline push fail → dispatch async retry job (ไม่ block webhook)
                //    Job retry 3 ครั้ง backoff 10s/30s (รวม 40s)
                //    ถ้าครบ retry ยัง fail → scheduler `deep-pay-first-auto-recovery` รับช่วง
                try {
                    \App\Jobs\RetryPayFirstPushJob::dispatch(
                        $reading->id,
                        $platform,
                        $userId,
                        $thanksMessage,
                        // 🔁 (2026-06-08) reuse วันเกิด → retry ด้วย action ตั้งจิตเปิดไพ่ (ไม่โดน birth_date guard skip)
                        $reuseResult !== null
                            ? ($reuseResult['action'] ?? 'awaiting_tarot_intention')
                            : 'collecting_birthdate',
                    )->delay(now()->addSeconds(5)); // 5s grace ก่อน first retry

                    Log::warning('SMS Payment (Pay-First): inline push fail — dispatched async retry job', [
                        'reading_id' => $reading->id,
                        'platform' => $platform,
                    ]);
                } catch (\Throwable $dispatchErr) {
                    // ถ้า queue ใช้ไม่ได้ (no jobs table / sync driver) → scheduler รับช่วง
                    Log::error('SMS Payment (Pay-First): dispatch retry job fail — scheduler จะ retry', [
                        'reading_id' => $reading->id,
                        'error' => $dispatchErr->getMessage(),
                    ]);
                }
            }

            // 4. Clear gen_processing flag (ไม่ใช้ใน pay-first — ลูกค้ายังไม่ได้รอ AI)
            \Illuminate\Support\Facades\Cache::forget("fortune:gen_processing:{$userId}");

            // 5. Mark notification matched
            if ($notification) {
                $notification->update([
                    'status' => 'matched',
                    'matched_transaction_id' => $reading->id,
                ]);

                try {
                    app(FcmNotificationService::class)->notifyFortuneReadingMatched($reading, $notification);
                } catch (\Exception $fcmErr) {
                    Log::warning('SMS Payment (Pay-First): FCM push ล้มเหลว (ไม่ critical)', [
                        'error' => $fcmErr->getMessage(),
                    ]);
                }
            }

            Log::info('SMS Payment (Pay-First Deep 39): ตัดบิล + ขอวันเกิดต่อ สำเร็จ', [
                'reading_id' => $reading->id,
                'platform' => $platform,
                'sent' => $pushSent,
            ]);

            return true;
        } catch (\Throwable $e) {
            // ชนล็อก = is_paid ถูกย้อนไปแล้ว ห้ามตอบว่าจับคู่สำเร็จ
            TransactionGuard::rethrowIfAborted($e);

            Log::critical('SMS Payment (Pay-First Deep 39): handleDeepPayFirstPaymentMatched ล้มเหลว', [
                'reading_id' => $reading->id,
                'platform' => $platform,
                'error' => $e->getMessage(),
                'trace' => substr($e->getTraceAsString(), 0, 500),
            ]);

            // confirmPayment() เรียกไปแล้ว → เงินอยู่ใน DB
            // ลูกค้าจะได้ message ตอนทักกลับมา (handlePendingPayment เห็น is_paid=true → fall through)
            return true;
        }
    }
}
