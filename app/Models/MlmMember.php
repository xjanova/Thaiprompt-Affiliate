<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MlmMember extends Model
{
    use HasFactory, SoftDeletes;

    /** ประเภทสมาชิก: ผู้บริโภค (ค่าเริ่มต้น) — อยู่เฉพาะผังผู้บริโภค (PV) */
    public const TYPE_CONSUMER = 'consumer';

    /** ประเภทสมาชิก: นักธุรกิจ — อยู่ทั้งผังผู้บริโภค และผังผู้บริหาร (รับค่าบริหารสายงานจาก GP) */
    public const TYPE_BUSINESS = 'business';

    /** @var array<int, string> */
    public const TYPES = [self::TYPE_CONSUMER, self::TYPE_BUSINESS];

    protected $fillable = [
        'user_id',
        'mlm_plan_id',
        'package_id',
        'original_sponsor_id',
        'unilevel_sponsor_id',
        'unilevel_level',
        'unilevel_path',
        'binary_sponsor_id',
        'binary_parent_id',
        'binary_position',
        'binary_path',
        'total_direct_referrals',
        'total_team_members',
        'total_pv',
        'total_team_pv',
        'total_earnings',
        'left_leg_pv',
        'right_leg_pv',
        'left_leg_sales',
        'right_leg_sales',
        'left_leg_members',
        'right_leg_members',
        'carried_left_pv',
        'carried_right_pv',
        'carried_left_pv_expires_at',
        'carried_right_pv_expires_at',
        'carry_forward_days',
        'status',
        'joined_at',
        'last_purchase_at',
        'is_qualified',
        'member_code',
        'joining_fee_paid',
        'member_type',
        'management_sponsor_id',
        'business_since',
    ];

    protected function casts(): array
    {
        return [
            'total_pv' => 'decimal:2',
            'total_team_pv' => 'decimal:2',
            'total_earnings' => 'decimal:2',
            'left_leg_pv' => 'decimal:2',
            'right_leg_pv' => 'decimal:2',
            'left_leg_sales' => 'decimal:2',
            'right_leg_sales' => 'decimal:2',
            'carried_left_pv' => 'decimal:2',
            'carried_right_pv' => 'decimal:2',
            'carried_left_pv_expires_at' => 'datetime',
            'carried_right_pv_expires_at' => 'datetime',
            'joining_fee_paid' => 'decimal:2',
            'is_qualified' => 'boolean',
            'joined_at' => 'datetime',
            'last_purchase_at' => 'datetime',
            'business_since' => 'datetime',
        ];
    }

    /**
     * Get the user
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the MLM plan (commission plan - single default plan for all members)
     */
    public function plan()
    {
        return $this->belongsTo(MlmPlan::class, 'mlm_plan_id');
    }

    /**
     * Get the MLM package (membership package - Bronze, Silver, Gold, etc.)
     */
    public function package()
    {
        return $this->belongsTo(MlmPackage::class, 'package_id');
    }

    /**
     * Get sponsor (alias สำหรับ unilevel sponsor - ใช้เป็น default sponsor)
     *
     * เพิ่ม relationship นี้เพื่อแก้ Bug #1: Missing sponsor_id relationship
     * ระบบใช้ unilevel_sponsor_id เป็น sponsor หลัก
     */
    public function sponsor()
    {
        return $this->belongsTo(MlmMember::class, 'unilevel_sponsor_id');
    }

    /**
     * Get original sponsor - ผู้แนะนำตรงจริงๆ (ใช้รหัสของใคร)
     *
     * ความแตกต่างระหว่าง sponsor ต่างๆ:
     * - original_sponsor: คนที่แนะนำตรงจริงๆ (ใช้รหัสของใคร) → ใช้สำหรับค่าแนะนำตรง
     * - unilevel_sponsor: parent ใน Unilevel tree (อาจ spillover ไปคนอื่น)
     * - binary_sponsor: parent ใน Binary tree (ตามกลยุทธ์ที่ตั้งค่า)
     */
    public function originalSponsor()
    {
        return $this->belongsTo(MlmMember::class, 'original_sponsor_id');
    }

    /**
     * Get direct referrals - สมาชิกที่ใช้รหัสแนะนำตรงจากคนนี้
     *
     * ใช้สำหรับแสดงผังสายเลือด (Genealogy Tree) ที่ตรงความจริง
     * ไม่เกี่ยวกับ Unilevel/Binary Tree
     */
    public function directReferrals()
    {
        return $this->hasMany(MlmMember::class, 'original_sponsor_id');
    }

    /**
     * Get unilevel sponsor
     */
    public function unilevelSponsor()
    {
        return $this->belongsTo(MlmMember::class, 'unilevel_sponsor_id');
    }

    /**
     * Get binary sponsor
     */
    public function binarySponsor()
    {
        return $this->belongsTo(MlmMember::class, 'binary_sponsor_id');
    }

    /**
     * Get binary parent
     */
    public function binaryParent()
    {
        return $this->belongsTo(MlmMember::class, 'binary_parent_id');
    }

    /**
     * Get binary left child
     */
    public function binaryLeftChild()
    {
        return $this->hasOne(MlmMember::class, 'binary_parent_id')
            ->where('binary_position', 'left');
    }

    /**
     * Get binary right child
     */
    public function binaryRightChild()
    {
        return $this->hasOne(MlmMember::class, 'binary_parent_id')
            ->where('binary_position', 'right');
    }

    /**
     * Get all direct referrals (unilevel)
     */
    public function unilevelChildren()
    {
        return $this->hasMany(MlmMember::class, 'unilevel_sponsor_id');
    }

    /**
     * แม่ในผังผู้บริหาร (นักธุรกิจคนที่อยู่เหนือขึ้นไปหนึ่งชั้น) — ผังนี้แยกจากผังผู้บริโภค (unilevel)
     */
    public function managementSponsor()
    {
        return $this->belongsTo(MlmMember::class, 'management_sponsor_id');
    }

    /**
     * ลูกตรงในผังผู้บริหาร (นักธุรกิจที่ต่อสายใต้คนนี้)
     */
    public function managementChildren()
    {
        return $this->hasMany(MlmMember::class, 'management_sponsor_id');
    }

    /**
     * เป็นนักธุรกิจ (อยู่ในผังผู้บริหาร) ไหม — แถวเก่าที่ยังไม่มีค่า = ผู้บริโภค
     */
    public function isBusiness(): bool
    {
        return $this->member_type === self::TYPE_BUSINESS;
    }

    /**
     * ยังเป็นผู้บริโภคและอัปเกรดเป็นนักธุรกิจเองได้ (ปุ่มบนแดชบอร์ด + น้อง Eve ใช้กติกาเดียวกัน)
     */
    public function canUpgradeToBusiness(): bool
    {
        return ! $this->isBusiness() && $this->status !== 'suspended';
    }

    /**
     * Scope สมาชิกนักธุรกิจ
     */
    public function scopeBusiness($query)
    {
        return $query->where('member_type', self::TYPE_BUSINESS);
    }

    /**
     * Get all commissions
     */
    public function commissions()
    {
        return $this->hasMany(MlmCommission::class);
    }

    /**
     * Get PV transactions
     */
    public function pvTransactions()
    {
        return $this->hasMany(MlmPvTransaction::class);
    }

    /**
     * Get genealogy records
     */
    public function genealogy()
    {
        return $this->hasMany(MlmGenealogy::class);
    }

    /**
     * Get rank achievements
     */
    public function rankAchievements()
    {
        return $this->hasMany(MlmRankAchievement::class);
    }

    /**
     * รับสมาชิกใหม่ใต้ตัวเองได้ไหม — สมาชิกที่ถูกระงับ (suspended) ใช้รหัสชวนไม่ได้ทุกช่องทาง (เจ้าของสั่ง 2026-12-16)
     * สมาชิกที่ไม่ active ในเดือนนั้น (inactive) ยังชวนได้ตามเดิม
     *
     * 🔒 (2026-12-23) บัญชีผู้ใช้ที่ถูกลบหรือถูกบล็อก = เหมือนสมาชิกถูกระงับ — เดิมดูแค่ status ของแถวสมาชิก
     *    ซึ่งการบล็อก (User::suspend) ไม่แตะ และการลบบัญชีตั้งเป็น inactive → ลิงก์เก่ายังรับคนเข้าใต้บัญชีที่ปิดไปแล้ว
     */
    public function canSponsorNewMembers(): bool
    {
        return $this->status !== 'suspended' && $this->hasOpenAccount();
    }

    /**
     * บัญชีผู้ใช้ของสมาชิกยังเปิดอยู่ (มีจริง ไม่ถูกลบ ไม่ถูกบล็อก)
     *
     * ถาม DB ตรง ๆ ไม่อ่านจาก $this->user — บางจุดโหลด relation มาแค่บางคอลัมน์ (user:id,name) blocked_at จะเป็น null เสมอ
     */
    public function hasOpenAccount(): bool
    {
        return $this->user_id !== null
            && User::whereKey($this->user_id)->whereNull('blocked_at')->exists();
    }

    /** คำนำหน้ารหัสสมาชิกใหม่ (ข้อ 14 เจ้าของตัดสิน 2026-12-19: "TP" แทน "MLM") */
    public const NEW_MEMBER_CODE_PREFIX = 'TP';

    /**
     * สร้างรหัสสมาชิกใหม่ที่ไม่ซ้ำ — "TP" + hex 8 ตัว (เช่น TP3FA9C21B)
     *
     * รหัสเก่า "MLM…" ยังใช้ได้ตามเดิมทุกช่องทาง (ค้นตรงตัว + รหัสแบบตัดคำนำหน้าที่แอปแสดง — ReferralShareService)
     */
    public static function generateMemberCode(): string
    {
        do {
            $code = self::NEW_MEMBER_CODE_PREFIX.strtoupper(substr(md5(uniqid(rand(), true)), 0, 8));
        } while (self::where('member_code', $code)->exists());

        return $code;
    }

    /**
     * Get sponsor_id (accessor สำหรับ unilevel_sponsor_id)
     *
     * เพิ่ม accessor นี้เพื่อแก้ Bug #1: Missing sponsor_id relationship
     * ให้ $member->sponsor_id คืนค่าเดียวกับ $member->unilevel_sponsor_id
     */
    public function getSponsorIdAttribute()
    {
        return $this->unilevel_sponsor_id;
    }

    /**
     * Get weaker leg PV
     */
    public function getWeakerLegPvAttribute()
    {
        return min($this->left_leg_pv, $this->right_leg_pv);
    }

    /**
     * Get stronger leg PV
     */
    public function getStrongerLegPvAttribute()
    {
        return max($this->left_leg_pv, $this->right_leg_pv);
    }

    /**
     * Scope for active members
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope for qualified members
     */
    public function scopeQualified($query)
    {
        return $query->where('is_qualified', true);
    }

    /**
     * ตรวจสอบและลบ carried PV ที่หมดอายุ
     *
     * แก้ Bug #3: Missing carry forward PV expiry logic
     * ตรวจสอบ expiry date ของ carried PV และรีเซ็ตถ้าหมดอายุ
     *
     * @return bool True ถ้ามี PV หมดอายุ
     */
    public function expireCarriedPv(): bool
    {
        $hasExpired = false;
        $now = now();

        // ตรวจสอบ left leg carried PV
        if ($this->carried_left_pv > 0 && $this->carried_left_pv_expires_at && $now->greaterThan($this->carried_left_pv_expires_at)) {
            $this->carried_left_pv = 0;
            $this->carried_left_pv_expires_at = null;
            $hasExpired = true;
        }

        // ตรวจสอบ right leg carried PV
        if ($this->carried_right_pv > 0 && $this->carried_right_pv_expires_at && $now->greaterThan($this->carried_right_pv_expires_at)) {
            $this->carried_right_pv = 0;
            $this->carried_right_pv_expires_at = null;
            $hasExpired = true;
        }

        if ($hasExpired) {
            $this->save();
        }

        return $hasExpired;
    }

    /**
     * ตั้งค่า expiry date สำหรับ carried PV
     *
     * @param  string  $leg  'left' หรือ 'right'
     * @param  float  $pvAmount  จำนวน PV ที่จะ carry forward
     */
    public function setCarriedPvExpiry(string $leg, float $pvAmount): void
    {
        $carryForwardDays = $this->carry_forward_days ?? 30; // Default 30 วัน
        $expiryDate = now()->addDays($carryForwardDays);

        if ($leg === 'left') {
            $this->carried_left_pv = $pvAmount;
            $this->carried_left_pv_expires_at = $expiryDate;
        } elseif ($leg === 'right') {
            $this->carried_right_pv = $pvAmount;
            $this->carried_right_pv_expires_at = $expiryDate;
        }

        $this->save();
    }
}
