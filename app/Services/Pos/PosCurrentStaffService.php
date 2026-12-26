<?php

namespace App\Services\Pos;

use App\Exceptions\PosException;
use App\Models\PosDevice;
use App\Models\PosStaffAssignment;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Models\WalletLog;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * พนักงานที่กำลังใช้เครื่อง POS ในเบราว์เซอร์นี้ (ลงเวลาด้วย PIN แล้ว) และสิทธิ์ของเขา
 *
 * 🧭 กติกาเมื่อไม่มีใครลงเวลา:
 *  - ขายธรรมดาได้เสมอ (ร้านไม่ได้ถูกบังคับให้ลงเวลาก่อนขาย)
 *  - ร้านไม่มีพนักงานตั้ง PIN สำหรับเครื่องนี้ = บัญชีร้านใช้เครื่องเอง ทำได้ทุกอย่าง
 *  - มีพนักงานตั้ง PIN แล้ว = ส่วนลด คืนเงิน และเงินเข้า-ออกลิ้นชัก ต้องให้คนที่มีสิทธิ์ลงเวลาก่อน
 *    (ไม่งั้นพนักงานที่ไม่มีสิทธิ์แค่กดออกงานก็ทำได้) · คืนเงินกับลิ้นชัก เจ้าของร้านใช้ PIN กระเป๋าเงินยืนยันแทนได้
 */
class PosCurrentStaffService
{
    /** ต่อท้ายเหตุผลของรายการที่เจ้าของร้านยืนยันเอง (ไม่มีพนักงานลงเวลาอยู่) */
    public const OWNER_PIN_NOTE = ' (เจ้าของร้านยืนยันด้วย PIN)';

    /** PIN ครั้งแรกที่ตั้งบนเว็บ ต้องรอกี่ชั่วโมงจึงใช้โอนเงินออก หรือยืนยันแทนเจ้าของที่เครื่องขายได้ */
    public const WEB_PIN_WAIT_HOURS = 24;

    private const SESSION_KEY = 'pos_current_staff';

    private const WEB_FIRST_PIN = 'web_first_pin';

    private const WEB_PIN_CONFIRMED = 'web_pin_confirmed';

    /** ความยาวช่องเหตุผลของการคืนเงินและเงินเข้า-ออก */
    private const REASON_LENGTH = 255;

    public function __construct(
        private readonly PosStaffClockService $clock,
        private readonly WalletService $wallets,
    ) {}

    public function remember(Request $request, PosDevice $device, PosStaffAssignment $staff): void
    {
        $request->session()->put($this->key($device), $staff->id);
    }

    public function forget(Request $request, PosDevice $device, PosStaffAssignment $staff): void
    {
        if ((int) $request->session()->get($this->key($device)) === (int) $staff->id) {
            $request->session()->forget($this->key($device));
        }
    }

    /**
     * พนักงานที่ใช้เครื่องนี้อยู่ — ต้องยังเข้างานอยู่และร้านยังไม่ได้ปิดสิทธิ์
     */
    public function onDevice(Request $request, PosDevice $device): ?PosStaffAssignment
    {
        $id = (int) $request->session()->get($this->key($device));
        if (! $id) {
            return null;
        }

        $staff = $this->clock->staffForDevice($device)->firstWhere('id', $id);

        return $staff && $this->clock->openRecords([$id])->isNotEmpty() ? $staff : null;
    }

    /**
     * พนักงานที่ใช้เบราว์เซอร์นี้อยู่ — ดูเครื่องที่ระบุก่อน แล้วจึงดูเครื่องอื่นของร้านเดียวกัน
     * (เปิดหลังบ้านร้านจากเครื่องที่พนักงานลงเวลาไว้ ต้องไม่ได้สิทธิ์เจ้าของร้าน)
     */
    public function inBrowser(Request $request, PosDevice $device): ?PosStaffAssignment
    {
        if ($staff = $this->onDevice($request, $device)) {
            return $staff;
        }

        $deviceIds = array_keys((array) $request->session()->get(self::SESSION_KEY, []));

        return PosDevice::whereIn('id', $deviceIds)
            ->where('store_id', $device->store_id)
            ->whereKeyNot($device->id)
            ->get()
            ->map(fn (PosDevice $other) => $this->onDevice($request, $other))
            ->filter()
            ->first();
    }

    /**
     * ทำเรื่องนี้ได้เลยไหม: มีพนักงานใช้เครื่อง = ตามสิทธิ์ของเขา · ไม่มีใครลงเวลา = ได้เมื่อร้านไม่มีพนักงานตั้ง PIN
     */
    public function can(?PosStaffAssignment $staff, ?PosDevice $device, string $permission): bool
    {
        return $staff ? $staff->hasPermission($permission) : ! $this->hasPinStaff($device);
    }

    /**
     * สิทธิ์ขาย/ให้ส่วนลด
     *
     * @param  array<string, mixed>  $sale
     *
     * @throws PosException
     */
    public function assertCanSell(?PosStaffAssignment $staff, PosDevice $device, array $sale): void
    {
        if ($staff) {
            $this->assertPermission($staff, $device, 'sales', 'ขายสินค้า');
        }

        $hasDiscount = ($sale['discount_percentage'] ?? 0) > 0
            || ($sale['discount_amount'] ?? 0) > 0
            || collect($sale['items'])->contains(fn ($item) => ($item['discount_percentage'] ?? 0) > 0 || ($item['discount_amount'] ?? 0) > 0);

        if ($hasDiscount) {
            $this->assertPermission($staff, $device, 'discount', 'ให้ส่วนลด');
        }
    }

    /**
     * สิทธิ์คืนเงิน / เงินเข้า-ออกลิ้นชัก — ไม่มีใครลงเวลา เจ้าของร้านใช้ PIN กระเป๋าเงินยืนยันแทนได้
     *
     * ⚠️ ต้องเรียกนอก DB transaction: จำนวนครั้งที่ใส่ PIN ผิดต้องไม่ถูกย้อนกลับไปพร้อมงานที่ล้ม
     *
     * @return bool true = ผ่านเพราะเจ้าของร้านใส่ PIN ถูก (ให้บันทึกไว้กับรายการด้วย reasonWithOwnerPin)
     *
     * @throws PosException
     */
    public function authorizeMoney(User $user, ?PosStaffAssignment $staff, PosDevice $device, string $permission, string $label, #[\SensitiveParameter] ?string $pin = null): bool
    {
        $confirm = $this->ownerConfirm($user, $staff, $device, $label);
        if (! $confirm) {
            $this->assertPermission($staff, $device, $permission, $label);

            return false;
        }

        if (! $confirm['pin']) {
            throw new PosException(PosException::STAFF_NOT_ALLOWED, $confirm['note'], 403);
        }

        $this->assertOwnerPin($user, trim((string) $pin), $confirm['note']);

        return true;
    }

    /**
     * ต้องยืนยันก่อนทำเรื่องนี้ไหม (หน้าจอใช้ตัดสินว่าจะแสดงช่อง PIN หรือบอกให้ลงเวลา)
     *
     * @return array{pin: bool, note: string}|null null = ใช้สิทธิ์ตามปกติ · pin = บัญชีนี้ใช้ PIN กระเป๋าเงินยืนยันได้
     */
    public function ownerConfirm(User $user, ?PosStaffAssignment $staff, ?PosDevice $device, string $label): ?array
    {
        if ($staff || ! $this->hasPinStaff($device)) {
            return null;
        }

        $note = $this->clockInFirst($label);
        if ((int) VendorStore::whereKey($device->store_id)->value('user_id') !== (int) $user->id) {
            return ['pin' => false, 'note' => $note];
        }

        $blocked = $this->ownerPinBlocked($user);

        return $blocked
            ? ['pin' => false, 'note' => $note.' หรือ'.$blocked]
            : ['pin' => true, 'note' => $note.' หรือใส่ PIN กระเป๋าเงินของเจ้าของร้าน'];
    }

    /**
     * แก้ PIN / สิทธิ์ / สถานะพนักงาน ต้องให้เจ้าของร้านใส่ PIN กระเป๋าเงินไหม
     *
     * เครื่องหน้าร้านมักล็อกอินบัญชีเจ้าของค้างไว้ ถ้าไม่ถาม พนักงานเพิ่มสิทธิ์คืนเงินให้ตัวเองได้
     * ร้านที่ยังไม่มีพนักงานตั้ง PIN = เจ้าของใช้เครื่องเอง ไม่ต้องยืนยัน
     *
     * @return array{pin: bool, note: string}|null null = ไม่ต้องยืนยัน
     */
    public function staffEditConfirm(User $owner, int $storeId): ?array
    {
        if (! $this->clock->storeHasPinStaff($storeId)) {
            return null;
        }

        $blocked = $this->ownerPinBlocked($owner);

        return [
            'pin' => $blocked === null,
            'note' => 'แก้ PIN สิทธิ์ หรือสถานะของพนักงาน '.($blocked ? 'ต้องยืนยันด้วย PIN กระเป๋าเงินของเจ้าของร้าน กรุณา'.$blocked : 'กรุณาใส่ PIN กระเป๋าเงินของเจ้าของร้าน'),
        ];
    }

    /**
     * ⚠️ ต้องเรียกนอก DB transaction (เหตุผลเดียวกับ authorizeMoney)
     *
     * @throws PosException
     */
    public function assertCanEditStaff(User $owner, int $storeId, #[\SensitiveParameter] ?string $pin): void
    {
        $confirm = $this->staffEditConfirm($owner, $storeId);
        if (! $confirm) {
            return;
        }

        if (! $confirm['pin']) {
            throw new PosException(PosException::OWNER_PIN_REQUIRED, $confirm['note'], 403);
        }

        $this->assertOwnerPin($owner, trim((string) $pin), $confirm['note']);
    }

    /**
     * เหตุผลที่ PIN กระเป๋าเงินของเจ้าของยังใช้ยืนยันไม่ได้ (null = ใช้ได้)
     */
    private function ownerPinBlocked(User $owner): ?string
    {
        $wallet = Wallet::personal()->where('user_id', $owner->id)->first();
        if (! $wallet?->hasPIN()) {
            return 'ตั้ง PIN กระเป๋าเงินที่หน้าถอนเงินในแอป แล้วใช้ PIN นั้นยืนยัน (ตั้งบนเว็บที่หน้าโอนเงินก็ได้ แต่ต้องรอ '.self::WEB_PIN_WAIT_HOURS.' ชั่วโมง)';
        }

        $usableAt = $this->webPinUsableAt($wallet);

        return $usableAt
            ? 'รอใช้ PIN กระเป๋าเงินที่เพิ่งตั้ง ใช้ยืนยันได้หลัง '.self::webPinTimeText($usableAt)
            : null;
    }

    /**
     * PIN ครั้งแรกที่ตั้งบนเว็บ ยังใช้โอนเงินออกหรือยืนยันแทนเจ้าของไม่ได้ช่วงแรก
     *
     * เครื่องหน้าร้านมักล็อกอินบัญชีเจ้าของค้างไว้ พนักงานจึงตั้ง PIN เองแล้วโอนเงินหรือคืนเงินเองได้ถ้าใช้ได้ทันที
     * ช่วงรอนี้เจ้าของเห็นแจ้งเตือน "ตั้ง PIN กระเป๋าเงินแล้ว" ก่อน · ตั้งในแอปใช้ได้ทันที
     * เว้นแต่แอปเข้าบัญชีมาโดยยังไม่พิสูจน์ตัวเจ้าของ (OwnerConfirmationService::provesOwner) ต้องรอเหมือนกัน
     * · ยืนยันตัวบนเว็บแล้วใช้ได้ทันที (confirmWebPin)
     * (เก็บในประวัติกระเป๋าเงิน ไม่ใช่แคช: แคชถูกล้างทุกครั้งที่อัปเดตระบบ)
     */
    public function rememberWebPin(Wallet $wallet, string $description = 'ตั้ง PIN ครั้งแรกบนเว็บ'): void
    {
        $this->logWebPin($wallet, $description, self::WEB_FIRST_PIN);
    }

    /**
     * เจ้าของยืนยันตัวแล้ว (OwnerConfirmationService) → PIN ที่ตั้งบนเว็บใช้ได้ทันที
     */
    public function confirmWebPin(Wallet $wallet): void
    {
        $this->logWebPin($wallet, 'ยืนยันตัวเจ้าของแล้ว PIN ที่ตั้งบนเว็บใช้ได้ทันที', self::WEB_PIN_CONFIRMED);
    }

    private function logWebPin(Wallet $wallet, string $description, string $source): void
    {
        WalletLog::create([
            'wallet_id' => $wallet->id,
            'user_id' => $wallet->user_id,
            'action' => 'pin_changed',
            'description' => $description,
            'severity' => 'info',
            'metadata' => ['source' => $source],
        ]);
    }

    /**
     * PIN ที่ตั้งบนเว็บเริ่มใช้ได้เมื่อไร (null = ใช้ได้แล้ว หรือไม่ได้ตั้งบนเว็บ)
     */
    public function webPinUsableAt(Wallet $wallet): ?Carbon
    {
        // ดูครั้งล่าสุดเท่านั้น: เจ้าของเปลี่ยน PIN ในแอป หรือยืนยันตัวแล้ว = ไม่ต้องรอ
        $last = WalletLog::where('wallet_id', $wallet->id)->where('action', 'pin_changed')->latest('id')->first();
        if (($last?->metadata['source'] ?? null) !== self::WEB_FIRST_PIN) {
            return null;
        }

        $usableAt = $last->created_at->copy()->addHours(self::WEB_PIN_WAIT_HOURS);

        return $usableAt->isFuture() ? $usableAt : null;
    }

    public static function webPinTimeText(Carbon $usableAt): string
    {
        return $usableAt->copy()->timezone('Asia/Bangkok')->format('d/m H:i').' น.';
    }

    /**
     * เหตุผลที่บันทึก พร้อมหมายเหตุว่าเจ้าของร้านยืนยันด้วย PIN (ไม่ยาวเกินช่อง)
     */
    public function reasonWithOwnerPin(string $reason): string
    {
        return mb_substr($reason, 0, self::REASON_LENGTH - mb_strlen(self::OWNER_PIN_NOTE)).self::OWNER_PIN_NOTE;
    }

    /**
     * ข้อความเมื่อยังไม่มีใครลงเวลาแต่ต้องใช้สิทธิ์
     */
    public function clockInFirst(string $label): string
    {
        return "ยังไม่มีพนักงานลงเวลาใช้เครื่องนี้ ให้พนักงานที่มีสิทธิ์{$label}ลงเวลาก่อน";
    }

    /**
     * @throws PosException
     */
    private function assertPermission(?PosStaffAssignment $staff, PosDevice $device, string $permission, string $label): void
    {
        if ($this->can($staff, $device, $permission)) {
            return;
        }

        throw new PosException(
            PosException::STAFF_NOT_ALLOWED,
            $staff
                ? "{$staff->staff_name_th} ไม่มีสิทธิ์{$label} กรุณาเปลี่ยนคนใช้เครื่อง หรือให้ร้านเพิ่มสิทธิ์"
                : $this->clockInFirst($label),
            403,
        );
    }

    /**
     * ตรวจ PIN กระเป๋าเงินของเจ้าของร้าน — นับครั้งที่ผิดและล็อกด้วยตัวนับเดียวกับถอน/โอนเงิน
     *
     * @throws PosException
     */
    private function assertOwnerPin(User $owner, #[\SensitiveParameter] string $pin, string $note): void
    {
        $wallet = Wallet::personal()->where('user_id', $owner->id)->firstOrFail();

        if ($locked = $wallet->lockMessage()) {
            throw new PosException(PosException::OWNER_PIN_REQUIRED, $locked);
        }

        if ($pin === '') {
            throw new PosException(PosException::OWNER_PIN_REQUIRED, $note, 403);
        }

        if ($error = $this->wallets->pinError($wallet, $pin, 'Invalid PIN attempt (POS owner confirm)')) {
            throw new PosException(PosException::OWNER_PIN_REQUIRED, $error);
        }
    }

    private function hasPinStaff(?PosDevice $device): bool
    {
        return $device !== null && $this->clock->staffForDevice($device)->isNotEmpty();
    }

    private function key(PosDevice $device): string
    {
        return self::SESSION_KEY.'.'.$device->id;
    }
}
