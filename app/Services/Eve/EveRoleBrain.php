<?php

namespace App\Services\Eve;

use App\Models\ClassroomCourse;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\KycVerification;
use App\Models\Rider;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\Classroom\TrainingGate;
use App\Services\DebtCollectionService;
use App\Services\Ekyc\EkycService;
use App\Services\Eve\Concerns\FormatsForPrompt;
use App\Services\Pricing\PricingEngine;
use App\Services\RiderAccountService;
use App\Services\RiderEarningService;
use App\Services\Seller\SellerApplicationService;
use App\Services\Seller\SellerPanelGate;
use App\Services\WithdrawalService;
use Illuminate\Support\Facades\Schema;

/**
 * 🪪 สมองเรื่อง "ผล KYC / ความพร้อมถอนเงิน / ไรเดอร์ / ร้านค้า" ของน้อง Eve
 *
 * ทุกข้อเป็นข้อมูลของลูกค้าคนที่กำลังคุยเท่านั้น (User มาจาก Auth) และใช้กติกาตัวเดียวกับหน้าเว็บ
 *
 * 🔒 ผล KYC บอกได้แค่: สถานะ วันที่ เหตุผลที่ไม่ผ่าน และขั้นตอนต่อไป
 *    ห้ามแตะ เลขบัตร ชื่อบนบัตร วันเกิด รูปถ่าย คะแนน AI และห้ามบอกรหัสเหตุผลที่เกี่ยวกับการตรวจทุจริต
 *    (บอกไปเท่ากับสอนวิธีหลบ) — ใส่ได้เฉพาะรายการใน KYC_PHOTO_REASONS
 */
class EveRoleBrain
{
    use FormatsForPrompt;

    /** เหตุผลเรื่องคุณภาพรูปที่บอกลูกค้าได้ (แก้ได้ด้วยการถ่ายใหม่) */
    private const KYC_PHOTO_REASONS = ['NO_CARD', 'BLURRY', 'GLARE', 'CARD_INCOMPLETE', 'OCR_LOW', 'ID_UNREADABLE', 'EXPIRED', 'NO_CARD_FACE', 'NO_FACE', 'MULTIPLE_FACES'];

    /** ทีมงานตรวจภายในกี่วันทำการ (ตรงกับที่หน้า KYC บอกลูกค้า) */
    private const KYC_REVIEW_DAYS = 3;

    public function __construct(
        private readonly RiderAccountService $riders,
        private readonly RiderEarningService $earnings,
        private readonly SellerApplicationService $applications,
        private readonly SellerPanelGate $gate,
        private readonly PricingEngine $pricing,
        private readonly TrainingGate $trainingGate,
        private readonly EveTrainingRule $training,
    ) {}

    // =====================================================================
    // KYC
    // =====================================================================

    /**
     * สถานะ KYC ลำดับเดียวกับหน้า user/kyc: อนุมัติแล้ว → รอตรวจ → ไม่ผ่าน → หมดอายุ → ยังไม่ส่ง
     */
    public function kycState(User $user): string
    {
        return match (true) {
            $user->isKycVerified() => 'approved',
            $user->isKycPending() => 'pending',
            $user->kyc_status === 'rejected' || $user->latestKycVerification?->status === 'rejected' => 'rejected',
            $user->kyc_status === 'expired' => 'expired',
            default => 'none',
        };
    }

    /**
     * @return array<int,string>
     */
    public function kycLines(User $user): array
    {
        $kyc = $user->latestKycVerification;
        $sent = $kyc?->submitted_at;
        $decided = $user->kyc_verified_at ?? $kyc?->reviewed_at ?? $kyc?->processed_at;

        $lines = match ($this->kycState($user)) {
            'approved' => ['ผลตรวจ KYC ของลูกค้า: ผ่านแล้ว'.($decided ? ' เมื่อ '.$this->thaiDate($decided) : '').' ไม่ต้องส่งเอกสารอีก'],
            'pending' => $this->kycPendingLines($sent),
            'rejected' => $this->kycRejectedLines($kyc),
            'expired' => ['ผลตรวจ KYC ของลูกค้า: การยืนยันเดิมหมดอายุแล้ว → ต้องยืนยันใหม่ที่หน้ายืนยันตัวตน'],
            default => [match ($kyc?->status) {
                KycVerification::STATUS_RETAKE => 'ผลตรวจ KYC ของลูกค้า: ระบบขอให้ถ่ายรูปใหม่'.$this->photoReasons($kyc).' → ทำต่อได้ที่หน้ายืนยันตัวตน',
                'draft' => 'ผลตรวจ KYC ของลูกค้า: เริ่มทำไว้แล้วแต่ยังส่งไม่ครบ จึงยังไม่เข้าคิวตรวจ → ทำต่อได้ที่หน้ายืนยันตัวตน',
                default => 'ผลตรวจ KYC ของลูกค้า: ยังไม่ได้ส่งเอกสารยืนยันตัวตน → เริ่มได้ที่หน้ายืนยันตัวตน',
            }],
        };

        $lines[] = 'บัญชีนี้ต้องใช้ KYC เพื่อ: '.$this->kycNeededFor($user);

        return $lines;
    }

    /**
     * @return array<int,string>
     */
    private function kycPendingLines($sentAt): array
    {
        $lines = ['ผลตรวจ KYC ของลูกค้า: รอทีมงานตรวจ'.($sentAt ? ' (ส่งเมื่อ '.$this->thaiDate($sentAt).')' : '').' ปกติใช้เวลา 1-3 วันทำการ ผลจะแจ้งในการแจ้งเตือน ไม่ต้องส่งซ้ำ'];

        if ($sentAt && $sentAt->diffInWeekdays(now()) > self::KYC_REVIEW_DAYS) {
            $lines[] = 'รอนานเกินเวลาปกติแล้ว → แนะนำให้เปิดตั๋วช่วยเหลือให้ทีมงานเร่งตรวจ';
        }

        return $lines;
    }

    /**
     * @return array<int,string>
     */
    private function kycRejectedLines(?KycVerification $kyc): array
    {
        // เหตุผลที่ทีมงานเขียน ลูกค้าเห็นบนหน้า KYC อยู่แล้ว · ใช้เฉพาะรอบที่ถูกปฏิเสธจริง
        $reason = $kyc?->status === 'rejected' ? $this->safeText($kyc->rejection_reason, 200) : '';

        return [
            'ผลตรวจ KYC ของลูกค้า: ไม่ผ่าน'
                .($reason !== '' ? ' เหตุผลจากทีมงาน: "'.$reason.'"' : ' (ทีมงานไม่ได้ระบุเหตุผลไว้)')
                .$this->photoReasons($kyc),
            'ทำต่อ: ส่งใหม่ได้ที่หน้ายืนยันตัวตน แก้ตามเหตุผลข้างบน ถ้าไม่เข้าใจเหตุผลหรือคิดว่าตรวจผิด ให้เปิดตั๋วช่วยเหลือ',
        ];
    }

    /** ปัญหาคุณภาพรูปเท่านั้น — รหัสอื่น (สงสัยปลอม/บัตรซ้ำ/ใบหน้าไม่ตรง) ตัดทิ้ง ไม่ส่งเข้า prompt */
    private function photoReasons(?KycVerification $kyc): string
    {
        $codes = array_values(array_intersect((array) ($kyc?->ai_reasons ?? []), self::KYC_PHOTO_REASONS));

        return $codes === [] ? '' : ' (ปัญหาของรูป: '.implode(', ', EkycService::reasonTexts($codes)).')';
    }

    private function kycNeededFor(User $user): string
    {
        $needs = ['ถอนเงินออกจากกระเป๋า (ทุกบัญชีต้องผ่านก่อน)'];
        if ($user->role === 'seller') {
            $needs[] = 'จัดการร้าน e-commerce';
        }
        if ($this->riders->findForUser($user)) {
            $needs[] = 'อนุมัติไรเดอร์และรับงาน';
        }

        return implode(' และ ', $needs).' · ซื้อของและเปิดร้านตลาดไทยพร้อมไม่ต้องใช้';
    }

    // =====================================================================
    // ถอนเงิน
    // =====================================================================

    /**
     * ความพร้อมถอนเงิน + คำขอถอนล่าสุด (เงื่อนไขเดียวกับหน้าถอนเงิน)
     *
     * @return array<int,string>
     */
    public function withdrawLines(User $user): array
    {
        $blocks = [];
        if (! WithdrawalService::hasRequiredEmail($user)) {
            $blocks[] = 'ยังไม่ได้เพิ่มอีเมลจริงในโปรไฟล์';
        }
        if (! $user->isKycVerified()) {
            $blocks[] = $this->kycState($user) === 'pending' ? 'KYC ยังรอทีมงานตรวจ' : 'ยังไม่ผ่านการยืนยันตัวตน (KYC)';
        }
        if (Schema::hasTable('wallet_debts') && ($debt = DebtCollectionService::withdrawalBlockedMessage((int) $user->id))) {
            $blocks[] = $this->safeText($debt, 220);
        }

        $lines = [$blocks === []
            ? 'ความพร้อมถอนเงินของลูกค้า: ถอนได้ ไม่มีเรื่องติดค้าง'
            : 'ความพร้อมถอนเงินของลูกค้า: ยังถอนไม่ได้ เพราะ '.implode(' และ ', $blocks)];

        if (! Schema::hasTable('withdrawal_requests')) {
            return $lines;
        }

        $requests = WithdrawalRequest::where('user_id', $user->id)
            ->latest()
            ->limit(3)
            ->get(['id', 'request_id', 'amount', 'net_amount', 'status', 'rejection_reason', 'created_at']);

        foreach ($requests as $r) {
            $reason = $r->status === 'rejected' ? $this->safeText($r->rejection_reason, 150) : '';
            $lines[] = sprintf(
                'คำขอถอน %s เมื่อ %s: ยอด %s ได้รับสุทธิ %s · %s%s',
                $this->safeText($r->request_id, 40),
                $this->thaiDate($r->created_at),
                $this->baht($r->amount),
                $this->baht($r->net_amount),
                $r->status_label,
                $reason !== '' ? ' เหตุผล: "'.$reason.'"' : ''
            );
        }
        if ($requests->isEmpty()) {
            $lines[] = 'คำขอถอน: ยังไม่เคยขอถอนเงิน';
        }

        return $lines;
    }

    // =====================================================================
    // ไรเดอร์
    // =====================================================================

    /**
     * @return array<int,string>
     */
    public function riderLines(User $user): array
    {
        if (! Schema::hasTable('riders')) {
            return [];
        }

        $rider = $this->riders->findForUser($user);
        if (! $rider) {
            return ['ไรเดอร์: ลูกค้ายังไม่ได้สมัคร → สมัครได้ที่หน้า "สมัครเป็นไรเดอร์"'];
        }

        $vehicle = RiderAccountService::VEHICLE_TYPES[$rider->vehicle_type] ?? 'ยังไม่ระบุ';
        $lines = [sprintf('ไรเดอร์: สถานะ %s · ยานพาหนะ %s', $this->riderStatus($rider), $vehicle)];

        if (in_array($rider->status, ['pending', 'rejected', 'inactive'], true)) {
            return array_merge($lines, $this->riderApplicationLines($rider, $user));
        }

        $block = $rider->onlineBlockReason();
        $lines[] = $block
            ? 'ตอนนี้ยังเปิดรับงานไม่ได้: '.$this->safeText($block['message'], 200)
            : 'บัญชีพร้อมเปิดรับงาน (กดเปิดรับงานและรับงานในแอปเท่านั้น หน้าเว็บใช้ดูข้อมูล)';
        if ($this->trainingGate->blocks($rider, ClassroomCourse::ROLE_RIDER)) {
            $lines = [...$lines, ...$this->training->progressLines($user, ClassroomCourse::ROLE_RIDER)];
        }

        $job = $rider->activeJob();
        $lines[] = $job ? 'กำลังมีงานค้างอยู่ 1 งาน → ดูได้ที่หน้างานไรเดอร์' : 'ตอนนี้ไม่มีงานค้าง';

        $today = $this->earnings->summary($rider, 'today');
        $month = $this->earnings->summary($rider, 'month');
        $lines[] = sprintf(
            'รายได้ไรเดอร์: วันนี้ %d งาน %s · เดือนนี้ %d งาน %s · สะสม %s',
            $today['completed_jobs'], $this->baht($today['gross_earnings']),
            $month['completed_jobs'], $this->baht($month['gross_earnings']),
            $this->baht($month['total_earnings_all_time'])
        );
        if ($month['pending_release_jobs'] > 0) {
            $lines[] = sprintf('รอปล่อยเงินเข้ากระเป๋า: %d งาน %s', $month['pending_release_jobs'], $this->baht($month['pending_release_amount']));
        }

        return $lines;
    }

    private function riderStatus(Rider $rider): string
    {
        return match ($rider->status) {
            'pending' => 'รอทีมงานตรวจใบสมัคร',
            'approved' => $rider->suspended_at !== null ? 'ถูกระงับ' : 'อนุมัติแล้ว',
            'rejected' => 'ใบสมัครไม่ผ่าน',
            'suspended' => 'ถูกระงับ',
            'inactive' => 'ปิดใช้งาน',
            default => 'ไม่ทราบสถานะ',
        };
    }

    /**
     * ใบสมัครที่ยังไม่อนุมัติ: ขาดอะไรอยู่
     *
     * @return array<int,string>
     */
    private function riderApplicationLines(Rider $rider, User $user): array
    {
        $lines = [];
        if ($rider->status === 'rejected') {
            $reason = $this->safeText($rider->rejection_reason, 200);
            $lines[] = 'เหตุผลที่ไม่ผ่าน: '.($reason !== '' ? '"'.$reason.'"' : 'ทีมงานไม่ได้ระบุไว้').' → แก้แล้วสมัครใหม่ได้ที่หน้าสมัครไรเดอร์';
        }

        $missing = $this->riders->missingDocuments($rider);
        $lines[] = $missing === []
            ? 'เอกสารไรเดอร์: ส่งครบแล้ว'
            : 'เอกสารไรเดอร์ที่ยังขาด: '.$this->riders->documentLabels($missing).' → อัปโหลดที่หน้าเอกสารไรเดอร์';

        $blockers = $this->riders->approvalBlockers($rider);
        if (isset($blockers['KYC_REQUIRED'])) {
            $lines[] = 'ยังอนุมัติไม่ได้จนกว่าจะผ่านการยืนยันตัวตน (KYC)';
        }
        if (isset($blockers['PDPA_REQUIRED'])) {
            $lines[] = 'ยังไม่ได้ยินยอมให้ใช้ข้อมูลส่วนบุคคล (PDPA) → ส่งใบสมัครอีกครั้งแล้วติ๊กยินยอม';
        }
        // 🎓 เรียนและสอบระหว่างรอทีมงานได้เลย (ไม่ขวางการอนุมัติ แต่ขวางการเปิดรับงาน)
        $exam = $rider->status === 'pending' && $this->trainingGate->blocks($rider, ClassroomCourse::ROLE_RIDER);
        if ($rider->status === 'pending' && $missing === [] && $blockers === []) {
            $lines[] = $exam ? 'ใบสมัครส่งครบแล้ว รอทีมงานตรวจ ระหว่างนี้เรียนและสอบได้เลย' : 'ส่งครบทุกอย่างแล้ว รอทีมงานตรวจอย่างเดียว';
        }
        if ($exam) {
            $lines = [...$lines, ...$this->training->progressLines($user, ClassroomCourse::ROLE_RIDER)];
        }

        return $lines;
    }

    // =====================================================================
    // ร้านค้า
    // =====================================================================

    /**
     * 🎓 ผลสอบคอร์สบังคับของเจ้าตัว
     *
     * @return array<int,string>
     */
    public function trainingLines(User $user): array
    {
        return $this->training->statusLines($user);
    }

    /**
     * สถานะการเปิดร้าน (ร้าน e-commerce + ร้านตลาดไทยพร้อม) และค่า GP ที่ใช้อยู่จริง
     *
     * @return array<int,string>
     */
    public function shopLines(User $user): array
    {
        $lines = array_values(array_unique(array_merge($this->onlineShopLines($user), $this->freshShopLines($user))));

        return $lines ?: ['ร้านค้า: ลูกค้ายังไม่มีร้าน → เปิดได้ 2 แบบ คือร้าน e-commerce (หน้าสมัครเปิดร้าน) และร้านตลาดไทยพร้อม (หน้าสมัครผู้ขายตลาดไทยพร้อม)'];
    }

    /**
     * @return array<int,string>
     */
    private function onlineShopLines(User $user): array
    {
        if (! Schema::hasTable('vendor_stores')) {
            return [];
        }

        $store = $this->applications->latestStore($user);
        $state = $this->applications->stateFor($user, $store);
        $name = $store ? ' "'.($this->safeText($store->store_name) ?: 'ยังไม่ตั้งชื่อ').'"' : '';

        if ($user->role === 'seller') {
            $check = $this->gate->check($user);
            $reason = $check['ok'] ? '' : $this->safeText($check['data']['reason'] ?? null, 150);
            $lines = ['ร้าน e-commerce'.$name.': '.($check['ok']
                ? 'เปิดใช้งานได้ปกติ'
                : $this->safeText($check['message'], 200).($reason !== '' ? ' เหตุผล: "'.$reason.'"' : ''))];
            if ($store) {
                $lines[] = 'ค่า GP ร้าน e-commerce ตอนนี้: '.$this->safeText($this->pricing->gpStateForStore($store)['note'], 260);
            }

            return $lines;
        }

        $reason = $this->safeText($store?->suspension_reason, 200);
        if ($state === 'pending' && $this->trainingGate->blocks($store, ClassroomCourse::ROLE_SELLER)) {
            return [
                'ร้าน e-commerce'.$name.': ส่งคำขอเปิดร้านแล้ว แต่ยังอนุมัติไม่ได้จนกว่าเจ้าของร้านจะสอบผ่านคอร์สผู้ขาย',
                ...$this->training->progressLines($user, ClassroomCourse::ROLE_SELLER),
            ];
        }

        return match ($state) {
            'pending' => ['ร้าน e-commerce'.$name.': คำขอเปิดร้านรอทีมงานตรวจ (ส่งเมื่อ '.$this->thaiDate($store->created_at).')'],
            'rejected' => ['ร้าน e-commerce'.$name.': คำขอเปิดร้านไม่ผ่าน'.($reason !== '' ? ' เหตุผล: "'.$reason.'"' : '').' → แก้แล้วยื่นใหม่ได้ที่หน้าสมัครเปิดร้าน'],
            'approved' => ['ร้าน e-commerce'.$name.': '.($store->status === 'suspended'
                ? 'ถูกระงับ'.($reason !== '' ? ' เหตุผล: "'.$reason.'"' : '').' → เปิดตั๋วช่วยเหลือเพื่อคุยกับทีมงาน'
                : 'อนุมัติแล้ว')],
            'role_not_eligible' => ['ร้าน e-commerce: บัญชีประเภทนี้สมัครเปิดร้านเองไม่ได้ → เปิดตั๋วช่วยเหลือเพื่อคุยกับทีมงาน'],
            default => [],
        };
    }

    /**
     * @return array<int,string>
     */
    private function freshShopLines(User $user): array
    {
        if (! Schema::hasTable('fresh_market_sellers')) {
            return [];
        }

        $shop = FreshMarketSeller::where('user_id', $user->id)->first();
        if (! $shop) {
            return [];
        }

        $exam = $this->trainingGate->blocks($shop, ClassroomCourse::ROLE_SELLER);
        $status = match (true) {
            (bool) $shop->is_suspended => 'ถูกระงับ → เปิดตั๋วช่วยเหลือเพื่อคุยกับทีมงาน',
            ! $shop->is_verified => 'รอทีมงานยืนยันร้าน',
            ! $shop->is_active => 'ปิดร้านอยู่',
            $exam => 'ลงเมนูเตรียมไว้ได้ แต่ยังกดเปิดร้านไม่ได้จนกว่าเจ้าของร้านจะสอบผ่านคอร์สผู้ขาย',
            default => 'เปิดใช้งานได้ปกติ',
        };

        return [
            'ร้านตลาดไทยพร้อม "'.($this->safeText($shop->shop_name) ?: 'ยังไม่ตั้งชื่อ').'": '.$status,
            ...($exam ? $this->training->progressLines($user, ClassroomCourse::ROLE_SELLER) : []),
            'ค่า GP ร้านตลาดไทยพร้อมตอนนี้: '.$this->safeText($this->pricing->gpStateForFreshSeller($shop)['note'], 260),
        ];
    }

    /**
     * 🥬 ออเดอร์ตลาดไทยพร้อมที่ลูกค้าสั่ง (คนละตารางกับออเดอร์ร้าน e-commerce)
     *
     * @return array<int,string>
     */
    public function freshOrderLines(User $user): array
    {
        if (! Schema::hasTable('fresh_market_orders')) {
            return [];
        }

        return FreshMarketOrder::where('buyer_id', $user->id)
            ->latest()
            ->limit(3)
            ->get(['id', 'order_number', 'order_status', 'total_amount', 'created_at'])
            ->map(fn (FreshMarketOrder $o) => sprintf(
                'ออเดอร์ตลาดไทยพร้อม %s (%s): %s · %s',
                $this->safeText($o->order_number, 30) ?: 'ไม่มีเลขที่',
                $this->thaiDate($o->created_at),
                $o->status_label,
                $this->baht($o->total_amount)
            ))
            ->all();
    }
}
