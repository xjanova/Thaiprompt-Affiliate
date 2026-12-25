<?php

namespace App\Services;

use App\Exceptions\PayoutAccountNotVerifiedException;
use App\Models\KycVerification;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\WalletSetting;
use App\Models\WithdrawalRequest;
use App\Services\Kyc\KycDocumentStorage;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * 🏦 ยืนยันบัญชีรับเงินก่อนถอน (2026-12-21) — กฎเจ้าของ: ถอนเงินได้เฉพาะเข้าบัญชีที่แอดมินตรวจแล้ว
 *
 * ขั้นตอน:
 * 1. ผู้ใช้เพิ่มบัญชี + ส่งรูปหน้าสมุดบัญชี / ภาพหน้าจอแอปธนาคาร (storeProof) → pending
 * 2. แอดมินเทียบชื่อบัญชีกับชื่อที่ผ่าน KYC แล้วกด ยืนยัน (verify) หรือ ไม่ผ่าน + เหตุผล (reject)
 * 3. WithdrawalService::createWithdrawalRequest เรียก assertUsableForWithdrawal() — ยังไม่ยืนยัน = ถอนไม่ได้
 * 4. แก้เลขบัญชี/ธนาคาร/ชื่อบัญชีของบัญชีเดิม → PaymentMethod::saving ล้างการยืนยันเป็น pending ให้เอง
 *
 * รูปเก็บบน private disk ในโฟลเดอร์ KYC ของผู้ใช้ (kyc-private/{user_id}/bank-book/…) — โฟลเดอร์นี้
 * deploy.sh เก็บรักษาไว้แล้ว และถูกลบตามตอนลบบัญชีผู้ใช้ (KycDocumentStorage::deleteUserDir)
 *
 * แจ้งผลผู้ใช้ทาง NotificationService (กล่องแจ้งเตือนในแอป/เว็บ) เท่านั้น — ไม่ push LINE (โควต้า 300/เดือน)
 */
class PayoutAccountVerificationService
{
    /** สวิตช์ใน wallet_settings (ค่าเริ่มต้นเปิด) */
    public const SETTING_KEY = 'withdraw_require_verified_bank';

    /** โฟลเดอร์ย่อยในโฟลเดอร์ KYC ของผู้ใช้ */
    public const PROOF_SUBDIR = 'bank-book';

    /** ข้อความหลักเมื่อบัญชียังไม่ผ่านการยืนยัน */
    public const NOT_VERIFIED_MESSAGE = 'บัญชีรับเงินยังไม่ผ่านการยืนยัน กรุณารอแอดมินตรวจสอบหน้าสมุดบัญชี';

    /** กติกาไฟล์รูปหลักฐาน (ใช้ร่วมกันทั้งเว็บและ API) */
    public const PROOF_RULES = ['file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'];

    /** ข้อความ validation ภาษาไทยของไฟล์รูปหลักฐาน */
    public static function proofMessages(string $field = 'verification_proof'): array
    {
        return [
            $field.'.required' => 'กรุณาแนบรูปหน้าสมุดบัญชี หรือภาพหน้าจอแอปธนาคารที่เห็นชื่อและเลขบัญชี',
            $field.'.file' => 'อัปโหลดรูปหลักฐานไม่สำเร็จ กรุณาลองใหม่',
            $field.'.image' => 'หลักฐานบัญชีต้องเป็นไฟล์รูปภาพเท่านั้น',
            $field.'.mimes' => 'รูปหลักฐานบัญชีต้องเป็นไฟล์ JPG, PNG หรือ WEBP',
            $field.'.max' => 'รูปหลักฐานบัญชีต้องไม่เกิน 5MB',
        ];
    }

    public function __construct(
        protected KycDocumentStorage $documents
    ) {}

    /**
     * เปิดบังคับ "ถอนได้เฉพาะบัญชีที่ยืนยันแล้ว" อยู่หรือไม่ (ไม่มีแถวตั้งค่า = เปิด)
     */
    public static function requiredForWithdrawal(): bool
    {
        return (bool) WalletSetting::get(self::SETTING_KEY, true);
    }

    /**
     * ด่านถอนเงิน — บัญชีต้องเป็นของผู้ใช้ ใช้งานอยู่ และ (ถ้าสวิตช์เปิด) ผ่านการยืนยันแล้ว
     *
     * @throws PayoutAccountNotVerifiedException
     */
    public static function assertUsableForWithdrawal(?PaymentMethod $method, User $user): void
    {
        if (! $method || (int) $method->user_id !== (int) $user->id || ! $method->is_active) {
            throw new PayoutAccountNotVerifiedException('กรุณาเลือกบัญชีรับเงินที่ใช้งานได้ก่อนถอนเงิน', 'missing', $method?->id);
        }

        if (! self::requiredForWithdrawal() || $method->is_verified) {
            return;
        }

        throw new PayoutAccountNotVerifiedException(
            self::blockedMessage($method),
            $method->verification_state,
            (int) $method->id,
            $method->rejection_reason
        );
    }

    /**
     * กฎเจ้าของ (2026-12-22): ห้ามอนุมัติถอนเงินถ้าบัญชีปลายทางยังไม่ยืนยัน — คืนเหตุผลที่อนุมัติไม่ได้ หรือ null ถ้าผ่าน
     *
     * ไม่ขึ้นกับสวิตช์ withdraw_require_verified_bank (สวิตช์นั้นคุมแค่การยื่นคำขอ)
     * เงินโอนตามข้อมูลที่บันทึกไว้ตอนยื่น (payment_details) จึงต้องเป็นบัญชีเดียวกับที่ยืนยันอยู่ตอนนี้ด้วย
     */
    public static function approvalBlockedReason(?PaymentMethod $method, WithdrawalRequest $request): ?string
    {
        // บัญชีที่ผู้ใช้ลบแล้ว (WithdrawalRequest::paymentMethod โหลด withTrashed) = ห้ามอนุมัติเหมือนไม่มีบัญชี
        if (! $method || $method->trashed() || (int) $method->user_id !== (int) $request->user_id) {
            return 'ไม่พบบัญชีรับเงินของคำขอนี้ ยืนยันบัญชีไม่ได้ ให้ปฏิเสธเพื่อคืนเงินเข้ากระเป๋า';
        }
        if (! $method->is_verified) {
            return 'บัญชีรับเงินยังไม่ยืนยัน ต้องยืนยันบัญชีก่อนจึงจะอนุมัติได้';
        }

        $details = is_array($request->payment_details) ? $request->payment_details : [];
        $clean = fn ($v) => mb_strtolower((string) preg_replace('/[\s\-]+/u', '', (string) $v));
        foreach (['account_number', 'bank_name', 'paypal_email'] as $key) {
            if (filled($details[$key] ?? null) && $clean($details[$key]) !== $clean($method->{$key})) {
                return 'บัญชีรับเงินถูกแก้หลังยื่นคำขอ ไม่ตรงกับบัญชีที่ยืนยันแล้ว ให้ปฏิเสธเพื่อคืนเงินเข้ากระเป๋า แล้วให้ผู้ใช้ยื่นใหม่';
            }
        }

        return null;
    }

    /**
     * ข้อความอธิบายว่าทำไมบัญชีนี้ยังใช้ถอนไม่ได้ (ตามสถานะ)
     */
    public static function blockedMessage(PaymentMethod $method): string
    {
        return match ($method->verification_state) {
            PaymentMethod::STATE_NEEDS_PROOF => self::NOT_VERIFIED_MESSAGE
                .' — บัญชีนี้ยังไม่ได้ส่งรูป ไปที่หน้าบัญชีรับเงินแล้วอัปโหลดรูปหน้าสมุดบัญชีหรือภาพหน้าจอแอปธนาคาร',
            PaymentMethod::STATUS_REJECTED => 'บัญชีรับเงินนี้ไม่ผ่านการตรวจสอบ'
                .($method->rejection_reason ? ': '.$method->rejection_reason : '')
                .' — กรุณาส่งรูปใหม่หรือเพิ่มบัญชีอื่น',
            default => self::NOT_VERIFIED_MESSAGE,
        };
    }

    /**
     * เก็บรูปหลักฐาน (หน้าสมุดบัญชี/ภาพหน้าจอแอปธนาคาร) แล้วส่งเข้าคิวตรวจ
     *
     * - แปลงเป็น WebP ด้วยชื่อสุ่ม (ล้าง EXIF/พิกัด GPS + กันไฟล์แฝงโค้ด) แปลงไม่ได้ค่อยเก็บไฟล์เดิมด้วยนามสกุลจากเนื้อไฟล์
     * - บัญชีที่ยืนยันแล้วไม่ต้องส่งใหม่ (กันกดส่งซ้ำทับสถานะ)
     *
     * @throws Exception ข้อความภาษาไทยพร้อมแสดงผู้ใช้
     */
    public function storeProof(PaymentMethod $method, UploadedFile $file): PaymentMethod
    {
        if ($method->is_verified) {
            throw new Exception('บัญชีนี้ยืนยันแล้ว ไม่ต้องส่งรูปใหม่');
        }

        $path = $this->putProofFile((int) $method->user_id, $file);

        try {
            $oldPath = DB::transaction(function () use ($method, $path) {
                /** @var PaymentMethod|null $locked */
                $locked = PaymentMethod::whereKey($method->id)->lockForUpdate()->first();
                if (! $locked || ! $locked->is_active) {
                    throw new Exception('ไม่พบบัญชีรับเงินนี้ หรือบัญชีถูกปิดใช้งานแล้ว');
                }
                if ($locked->is_verified) {
                    throw new Exception('บัญชีนี้ยืนยันแล้ว ไม่ต้องส่งรูปใหม่');
                }

                $old = $locked->verification_proof_path;
                $locked->forceFill([
                    'verification_status' => PaymentMethod::STATUS_PENDING,
                    'verification_proof_path' => $path,
                    'verification_submitted_at' => now(),
                    'rejection_reason' => null,
                    'rejected_at' => null,
                ])->save();

                $method->setRawAttributes($locked->getAttributes(), true);

                return $old;
            });
        } catch (\Throwable $e) {
            $this->deleteProofFile($path);

            throw $e;
        }

        if ($oldPath && $oldPath !== $path) {
            $this->deleteProofFile($oldPath);
        }

        return $method;
    }

    /**
     * แอดมินยืนยันบัญชี — lock แถว + ตรวจว่าข้อมูลที่แอดมินเห็นยังเป็นชุดเดิม (fingerprint)
     *
     * @throws Exception ข้อความภาษาไทยพร้อมแสดงแอดมิน
     */
    public function verify(PaymentMethod $method, User $admin, ?string $fingerprint = null): PaymentMethod
    {
        $verified = DB::transaction(function () use ($method, $admin, $fingerprint) {
            $locked = $this->lockForReview($method, $admin, $fingerprint);

            if ($locked->is_verified) {
                throw new Exception('บัญชีนี้ยืนยันไปแล้ว');
            }
            if (blank($locked->verification_proof_path)) {
                throw new Exception('ยังไม่มีรูปหลักฐาน ยืนยันไม่ได้ — ให้ผู้ใช้ส่งรูปหน้าสมุดบัญชีก่อน');
            }

            $locked->forceFill([
                'is_verified' => true,
                'verified_at' => now(),
                'verified_by' => $admin->id,
                'verification_status' => PaymentMethod::STATUS_VERIFIED,
                'rejection_reason' => null,
                'rejected_at' => null,
            ])->save();

            return $locked;
        });

        $this->notifyOwner(
            $verified,
            'บัญชีรับเงินผ่านการยืนยันแล้ว',
            'บัญชี '.$this->describe($verified).' ผ่านการตรวจสอบแล้ว ใช้ถอนเงินได้ทันที'
        );

        return $verified;
    }

    /**
     * แอดมินตีกลับ (ไม่ผ่าน) พร้อมเหตุผล — ใช้เพิกถอนบัญชีที่เคยยืนยันแล้วได้ด้วย
     *
     * @throws Exception ข้อความภาษาไทยพร้อมแสดงแอดมิน
     */
    public function reject(PaymentMethod $method, User $admin, string $reason, ?string $fingerprint = null): PaymentMethod
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new Exception('กรุณาระบุเหตุผลที่ไม่ผ่าน');
        }

        $rejected = DB::transaction(function () use ($method, $admin, $reason, $fingerprint) {
            $locked = $this->lockForReview($method, $admin, $fingerprint);

            if ($locked->verification_status === PaymentMethod::STATUS_REJECTED && ! $locked->is_verified) {
                throw new Exception('บัญชีนี้ถูกตีกลับไปแล้ว');
            }

            $locked->forceFill([
                'is_verified' => false,
                'verified_at' => null,
                'verified_by' => $admin->id,
                'verification_status' => PaymentMethod::STATUS_REJECTED,
                'rejection_reason' => mb_substr($reason, 0, 500),
                'rejected_at' => now(),
            ])->save();

            return $locked;
        });

        $this->notifyOwner(
            $rejected,
            'บัญชีรับเงินไม่ผ่านการตรวจสอบ',
            'บัญชี '.$this->describe($rejected).' ไม่ผ่านการตรวจสอบ: '.$rejected->rejection_reason
                .' — กรุณาส่งรูปหน้าสมุดบัญชีใหม่ หรือเพิ่มบัญชีอื่น'
        );

        return $rejected;
    }

    /**
     * ลายนิ้วมือข้อมูลบัญชี + รูป — แอดมินกดยืนยันจากหน้าที่โหลดไว้ ต้องตรงกับข้อมูลปัจจุบัน
     * (ผู้ใช้เปลี่ยนรูป/ข้อมูลระหว่างแอดมินดูอยู่ = ต้องโหลดหน้าใหม่ ไม่ยืนยันของที่แอดมินไม่ได้เห็น)
     */
    public static function fingerprint(PaymentMethod $method): string
    {
        $parts = [];
        foreach (PaymentMethod::IDENTITY_FIELDS as $field) {
            $parts[] = (string) $method->getAttribute($field);
        }
        $parts[] = (string) $method->verification_proof_path;

        return hash('sha256', implode("\x1F", $parts));
    }

    /**
     * ชื่อที่ผ่าน KYC ของผู้ใช้ (ไว้ให้แอดมินเทียบกับชื่อบัญชี) · null = ยังไม่มี KYC ที่อนุมัติ
     */
    public function kycName(User $user, ?KycVerification $approvedKyc = null): ?string
    {
        $kyc = $approvedKyc ?? KycVerification::where('user_id', $user->id)
            ->where('status', 'approved')
            ->latest('id')
            ->first();

        $extracted = (array) ($kyc?->extracted_data ?? []);
        $candidates = [
            $kyc?->name_th,
            trim(((string) ($extracted['thai_first_name'] ?? '')).' '.((string) ($extracted['thai_last_name'] ?? ''))),
            trim(((string) $user->thai_first_name).' '.((string) $user->thai_last_name)),
        ];

        foreach ($candidates as $name) {
            if (is_string($name) && trim($name) !== '') {
                return trim($name);
            }
        }

        return null;
    }

    /**
     * ชื่อบัญชีตรงกับชื่อ KYC หรือไม่ (ตัดคำนำหน้า/ช่องว่างก่อนเทียบ) · null = ไม่มีอะไรให้เทียบ
     */
    public static function namesMatch(?string $accountName, ?string $kycName): ?bool
    {
        if (blank($accountName) || blank($kycName)) {
            return null;
        }

        return KycAutoCheckService::normalizeName((string) $accountName) === KycAutoCheckService::normalizeName((string) $kycName);
    }

    /**
     * ส่งรูปหลักฐานออกไป — ผู้เรียกต้องตรวจสิทธิ์ก่อนเสมอ · ไม่มีไฟล์ = 404
     */
    public function proofResponse(PaymentMethod $method): Response
    {
        $path = $method->verification_proof_path;

        if (! $this->isProofPath($path) || ! Storage::disk(KycDocumentStorage::DISK)->exists($path)) {
            abort(404);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'jpg';

        return Storage::disk(KycDocumentStorage::DISK)->response($path, 'bank-book-'.$method->id.'.'.$extension, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ], 'inline');
    }

    /**
     * ลบไฟล์รูปหลักฐาน — เฉพาะพาธในโฟลเดอร์ KYC ส่วนตัวเท่านั้น · ลบไม่ได้ไม่ถือว่าพัง
     */
    public function deleteProofFile(?string $path): void
    {
        if (! $this->isProofPath($path)) {
            return;
        }

        try {
            Storage::disk(KycDocumentStorage::DISK)->delete($path);
        } catch (\Throwable $e) {
            Log::info('Payout proof: delete skipped', ['error' => class_basename($e)]);
        }
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    /**
     * lock แถวบัญชีก่อนตรวจ + กติกาที่ต้องจริงทุกครั้ง (ไม่ใช่บัญชีตัวเอง / ยังใช้งาน / ข้อมูลไม่เปลี่ยน)
     */
    protected function lockForReview(PaymentMethod $method, User $admin, ?string $fingerprint): PaymentMethod
    {
        /** @var PaymentMethod|null $locked */
        $locked = PaymentMethod::whereKey($method->id)->lockForUpdate()->first();

        if (! $locked || ! $locked->is_active) {
            throw new Exception('ไม่พบบัญชีรับเงินนี้ หรือบัญชีถูกปิดใช้งาน/ลบไปแล้ว');
        }

        // 🛡️ แยกหน้าที่: แอดมินห้ามยืนยันบัญชีรับเงินของตัวเอง (เหมือนห้ามอนุมัติคำขอถอนของตัวเอง)
        if ((int) $locked->user_id === (int) $admin->id) {
            throw new Exception('ห้ามตรวจบัญชีรับเงินของตัวเอง ให้แอดมินคนอื่นตรวจแทน');
        }

        if ($fingerprint !== null && ! hash_equals(self::fingerprint($locked), $fingerprint)) {
            throw new Exception('ผู้ใช้เพิ่งแก้ข้อมูลบัญชีหรือส่งรูปใหม่ระหว่างที่คุณตรวจ กรุณาโหลดหน้าใหม่แล้วตรวจอีกครั้ง');
        }

        return $locked;
    }

    /**
     * เก็บไฟล์บน private disk — คืนพาธ
     */
    protected function putProofFile(int $userId, UploadedFile $file): string
    {
        $directory = $this->documents->directoryFor($userId).'/'.self::PROOF_SUBDIR;

        try {
            return (new WebPService)->convertAndStore($file, $directory, 85, true, KycDocumentStorage::DISK)['path'];
        } catch (\Illuminate\Validation\ValidationException $e) {
            // รูปใหญ่เกินที่เปิดได้ → บอกผู้ใช้ให้ย่อ ไม่เก็บไฟล์ดิบที่มี EXIF/พิกัด GPS ไว้
            throw $e;
        } catch (\Throwable $e) {
            Log::info('Payout proof: webp conversion failed, storing original', ['error' => class_basename($e)]);
        }

        // แปลงไม่ได้ (ไม่มี GD/ไฟล์แปลก) → เก็บไฟล์เดิม ชื่อสุ่ม + นามสกุลที่เดาจากเนื้อไฟล์ (ไม่ใช้ชื่อจากลูกค้า)
        $path = $file->store($directory, KycDocumentStorage::DISK);
        if (! is_string($path) || $path === '') {
            throw new Exception('บันทึกรูปหลักฐานไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return $path;
    }

    /**
     * พาธอยู่ในโฟลเดอร์หลักฐานบัญชีของ KYC ส่วนตัวจริงหรือไม่ (กัน path traversal / ลบไฟล์อื่น)
     */
    protected function isProofPath(?string $path): bool
    {
        return $this->documents->isPrivatePath($path)
            && str_contains((string) $path, '/'.self::PROOF_SUBDIR.'/');
    }

    /**
     * คำอธิบายบัญชีสั้น ๆ สำหรับข้อความแจ้งเตือน (ไม่โชว์เลขเต็ม)
     */
    protected function describe(PaymentMethod $method): string
    {
        $last4 = substr(preg_replace('/\D/', '', (string) $method->account_number), -4);

        return match ($method->type) {
            'paypal' => 'PayPal '.$method->paypal_email,
            'promptpay' => 'พร้อมเพย์ ลงท้าย '.$last4,
            default => trim(($method->bank_name ?: $method->name).' ลงท้าย '.$last4),
        };
    }

    /**
     * แจ้งเจ้าของบัญชีในกล่องแจ้งเตือน (ไม่ push LINE) — แจ้งไม่ได้ไม่ทำให้การตรวจล้ม
     */
    protected function notifyOwner(PaymentMethod $method, string $title, string $message): void
    {
        try {
            $owner = $method->user()->first();
            if ($owner) {
                app(NotificationService::class)->create(
                    $owner,
                    'wallet',
                    $title,
                    $message,
                    ['payment_method_id' => (int) $method->id, 'verification_status' => $method->verification_state],
                    '/user/wallet/payment-methods'
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Payout proof: notify owner failed', ['payment_method_id' => $method->id, 'error' => $e->getMessage()]);
        }
    }
}
