<?php

namespace App\Services;

use App\Models\GpSplitPayout;
use App\Models\MlmMember;
use App\Models\Setting;
use App\Models\User;
use App\Support\GpPayoutLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * ผังผู้บริหาร (เจ้าของสั่ง 2026-12-17)
 *
 * มีสองผังแยกกัน:
 *  1. ผังผู้บริโภค (PV) — สมาชิกทุกคน · คอม unilevel/binary/pool จาก PV (ไม่ได้แตะในไฟล์นี้)
 *  2. ผังผู้บริหาร — เฉพาะสมาชิก "นักธุรกิจ" (member_type = business) · GpSplitService จ่ายค่าบริหารสายงาน 20 ชั้นจาก GP
 *
 * การต่อสายเข้าผังผู้บริหาร: ใต้ "ผู้แนะนำจริง" (original_sponsor_id = เจ้าของรหัส/ลิงก์ที่ใช้สมัคร
 * ถ้าว่างใช้ unilevel_sponsor_id) — ถ้าผู้แนะนำไม่ใช่นักธุรกิจ ไล่ขึ้นสายผู้แนะนำจริงไปหานักธุรกิจคนแรก
 * ไม่เจอ → ต่อใต้ "รากกลางผังผู้บริหาร" ที่แอดมินตั้ง (gp_split.management_root_member_id) · ไม่ได้ตั้ง → บนสุดของผัง
 *
 * การไล่สายของออเดอร์: ผู้ซื้อเป็นนักธุรกิจ → ชั้น 1 = แม่ในผังผู้บริหาร
 * ผู้ซื้อเป็นผู้บริโภค → ชั้น 1 = นักธุรกิจคนแรกบนสายผู้แนะนำจริง แล้วไล่ต่อด้วยแม่ในผังผู้บริหาร
 * นับชั้นเฉพาะนักธุรกิจ (ข้ามผู้บริโภค) · กันสายวนด้วยชุด "เคยผ่านแล้ว" + จำกัดจำนวนก้าว
 */
class ManagementTreeService
{
    /** ค่าตั้ง: id ของสมาชิกที่เป็น "รากกลางผังผู้บริหาร" */
    public const KEY_ROOT_MEMBER_ID = 'gp_split.management_root_member_id';

    /** ผังผู้บริหารลึกสุด 20 ชั้น (เท่าชั้นที่ GpSplitService จ่าย) */
    public const MAX_LEVELS = 20;

    /**
     * ไล่สายผู้แนะนำจริงขึ้นไปหานักธุรกิจได้ไม่เกินกี่ก้าว (สายผู้บริโภคยาวได้มากกว่า 20 คน)
     * เกินนี้ถือว่าไม่เจอ — กันข้อมูลเสียทำให้วนนาน
     */
    public const REFERRER_WALK_LIMIT = 200;

    /** คอลัมน์ที่ใช้ไล่สาย (โหลดเท่าที่จำเป็น) */
    private const WALK_COLUMNS = ['id', 'user_id', 'member_type', 'status', 'original_sponsor_id', 'unilevel_sponsor_id', 'management_sponsor_id', 'deleted_at'];

    // =====================================================================
    // รากกลาง
    // =====================================================================

    /**
     * id รากกลางที่ตั้งไว้ (ยังไม่ตรวจว่าเป็นนักธุรกิจ) — null = ยังไม่ได้ตั้ง
     */
    public function rootMemberId(): ?int
    {
        $raw = Setting::get(self::KEY_ROOT_MEMBER_ID);

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    /**
     * รากกลางผังผู้บริหารที่ใช้ได้จริง (ยังอยู่ + เป็นนักธุรกิจ) — null = ไม่มี
     */
    public function rootMember(): ?MlmMember
    {
        $id = $this->rootMemberId();
        if ($id === null) {
            return null;
        }

        $root = MlmMember::find($id);

        return $root && $root->isBusiness() ? $root : null;
    }

    // =====================================================================
    // ไล่สาย
    // =====================================================================

    /**
     * สายผังผู้บริหารเหนือผู้ซื้อ เรียงตามชั้น [1 => นักธุรกิจชั้น 1, 2 => …] ไม่เกิน $max ชั้น
     *
     * มีแต่นักธุรกิจ (ผู้บริโภค/สมาชิกที่ถูกลบถูกข้าม ไม่นับชั้น) · รวมคนที่ไม่ active ด้วย
     * (คนเรียกตัดสินเองว่าจ่ายได้ไหม — ชั้นของคนที่รับไม่ได้เข้ากระเป๋ากลาง ไม่ใช่เลื่อนให้คนถัดไป)
     * สายวนกลับมาที่คนเดิม → หยุดที่จุดวน
     *
     * @return array<int, MlmMember>
     */
    public function uplineChain(MlmMember $buyer, int $max = self::MAX_LEVELS): array
    {
        $max = max(0, min($max, self::MAX_LEVELS));
        if ($max === 0) {
            return [];
        }

        $visited = [(int) $buyer->id => true];

        // ชั้น 1
        $first = $buyer->isBusiness()
            ? $this->nextBusinessViaManagement($buyer, $visited)
            : $this->nearestBusinessInReferrerChain($buyer, $visited);

        $chain = [];
        $current = $first;
        $level = 1;
        while ($current && $level <= $max) {
            $chain[$level] = $current;
            $level++;
            if ($level > $max) {
                break;
            }
            $current = $this->nextBusinessViaManagement($current, $visited);
        }

        return $chain;
    }

    /**
     * นักธุรกิจคนแรกบนสายผู้แนะนำจริงของ $from (ไม่รวมตัว $from เอง)
     *
     * ผู้แนะนำจริง = original_sponsor_id (ถ้าว่างใช้ unilevel_sponsor_id) · สมาชิกที่ถูกลบ (soft delete)
     * ไล่ผ่านได้แต่ไม่นับเป็นนักธุรกิจ
     *
     * @param  array<int, true>  $visited  id ที่ผ่านแล้ว (อัปเดตในตัว) — กันสายวน
     */
    public function nearestBusinessInReferrerChain(MlmMember $from, array &$visited = []): ?MlmMember
    {
        $visited[(int) $from->id] = true;
        $nextId = $this->referrerIdOf($from);

        for ($hop = 0; $nextId && $hop < self::REFERRER_WALK_LIMIT; $hop++) {
            if (isset($visited[$nextId])) {
                return null; // สายวน
            }
            $visited[$nextId] = true;

            $node = MlmMember::withTrashed()->select(self::WALK_COLUMNS)->find($nextId);
            if (! $node) {
                return null;
            }
            if (! $node->trashed() && $node->isBusiness()) {
                return $node;
            }
            $nextId = $this->referrerIdOf($node);
        }

        return null;
    }

    /**
     * นักธุรกิจคนแรกบนสายผู้แนะนำจริงที่ "ต่อสายใต้ได้" — active, บัญชีผู้ใช้ยังเปิดอยู่ และใช้เป็นแม่ของ $m ได้
     * คนที่ใช้ไม่ได้ถูกข้าม แล้วไล่ขึ้นต่อจนสุดสาย · null = ไม่มีเลย (คนเรียกใช้รากกลางต่อ)
     *
     * (2026-12-23) ตัวช่วยตัวเดียวของทุกทางที่ต่อสาย: เลือกนักธุรกิจตอนสมัคร (linkAsBusiness) · อัปเกรดทีหลัง (upgradeToBusiness)
     * · รหัสที่ฟอร์มเติมให้ (suggestedSponsorCode) — เดิมตอนสมัครไม่ดูสถานะ ส่วนตอนอัปเกรดเจอคนไม่ active แล้วกระโดดไปรากกลางทันที
     *   คนเดียวกันจึงได้ตำแหน่งต่างกันตามเวลาที่เลือก
     *
     * ⚠️ ใช้ตอน "ต่อสาย" เท่านั้น — ตอนแบ่งเงิน uplineChain ยังนับชั้นของคนที่ไม่ active (ส่วนนั้นเข้ากระเป๋ากลาง)
     */
    public function nearestLinkableBusiness(MlmMember $m): ?MlmMember
    {
        $visited = [];
        $cursor = $m;

        while ($node = $this->nearestBusinessInReferrerChain($cursor, $visited)) {
            if ($node->status === 'active' && $node->hasOpenAccount() && $this->usableParent($m, $node)) {
                return $node;
            }
            $cursor = $node;
        }

        return null;
    }

    /**
     * แม่ในผังผู้บริหารเมื่อไม่ได้ระบุเอง: นักธุรกิจที่ใช้ได้คนแรกบนสายผู้แนะนำ → รากกลาง → null (บนสุดของผัง)
     */
    private function defaultParentFor(MlmMember $m): ?MlmMember
    {
        if ($parent = $this->nearestLinkableBusiness($m)) {
            return $parent;
        }

        $root = $this->rootMember();

        return $root && $this->usableParent($m, $root) ? $root : null;
    }

    /**
     * ผู้แนะนำจริงของสมาชิก (id) — original_sponsor_id ถ้าว่างใช้ unilevel_sponsor_id
     */
    public function referrerIdOf(MlmMember $m): ?int
    {
        $id = $m->original_sponsor_id ?: $m->unilevel_sponsor_id;

        return $id ? (int) $id : null;
    }

    /**
     * นักธุรกิจคนถัดไปตามแม่ในผังผู้บริหาร — ข้ามแถวที่ถูกลบ/ไม่ใช่นักธุรกิจ (ข้อมูลเสีย) โดยไม่นับชั้น
     *
     * @param  array<int, true>  $visited
     */
    private function nextBusinessViaManagement(MlmMember $from, array &$visited): ?MlmMember
    {
        $nextId = $from->management_sponsor_id ? (int) $from->management_sponsor_id : null;

        // ข้ามได้ไม่เกิน 20 แถวที่ใช้ไม่ได้ติดกัน (ปกติไม่มีเลย)
        for ($hop = 0; $nextId && $hop < self::MAX_LEVELS; $hop++) {
            if (isset($visited[$nextId])) {
                return null; // สายวน
            }
            $visited[$nextId] = true;

            $node = MlmMember::withTrashed()->select(self::WALK_COLUMNS)->find($nextId);
            if (! $node) {
                return null;
            }
            if (! $node->trashed() && $node->isBusiness()) {
                return $node;
            }
            $nextId = $node->management_sponsor_id ? (int) $node->management_sponsor_id : null;
        }

        return null;
    }

    /**
     * $candidate อยู่ในสายล่างผังผู้บริหารของ $member (หรือเป็นคนเดียวกัน) ไหม — ใช้กันผังวน
     *
     * ไล่จาก $candidate ขึ้นไปตามแม่ในผังผู้บริหาร ถ้าเจอ $member = อยู่ใต้
     */
    public function isInManagementSubtree(MlmMember $member, MlmMember $candidate): bool
    {
        if ((int) $member->id === (int) $candidate->id) {
            return true;
        }

        $seen = [];
        $nextId = $candidate->management_sponsor_id ? (int) $candidate->management_sponsor_id : null;
        // ผังลึกได้ 20 ชั้น แต่ข้อมูลเก่าอาจลึกกว่า → เผื่อก้าวไว้มาก + กันวนด้วย $seen
        for ($hop = 0; $nextId && $hop < self::REFERRER_WALK_LIMIT; $hop++) {
            if ($nextId === (int) $member->id) {
                return true;
            }
            if (isset($seen[$nextId])) {
                return false;
            }
            $seen[$nextId] = true;
            $nextId = (int) (MlmMember::withTrashed()->whereKey($nextId)->value('management_sponsor_id') ?? 0) ?: null;
        }

        return false;
    }

    // =====================================================================
    // เปลี่ยนประเภท / ต่อสาย
    // =====================================================================

    /**
     * ต่อสมาชิกเข้าผังผู้บริหารเป็นนักธุรกิจ (idempotent — เป็นนักธุรกิจอยู่แล้ว = คืนตัวเดิม ไม่ย้ายแม่)
     *
     * แม่ = $requestedParent (ถ้าใช้ได้) → นักธุรกิจที่ active คนแรกบนสายผู้แนะนำจริง → รากกลาง → null (บนสุด)
     *
     * @param  MlmMember|null  $requestedParent  แม่ที่ระบุเอง (แอดมิน/รหัสที่กรอก) — ต้องเป็นนักธุรกิจ ไม่ใช่ตัวเอง และไม่อยู่ใต้ตัวเอง
     */
    public function linkAsBusiness(MlmMember $m, ?MlmMember $requestedParent = null): MlmMember
    {
        return DB::transaction(function () use ($m, $requestedParent) {
            /** @var MlmMember $locked */
            $locked = MlmMember::whereKey($m->id)->lockForUpdate()->firstOrFail();
            if ($locked->isBusiness()) {
                return $locked;
            }

            $parent = $requestedParent && $this->usableParent($locked, $requestedParent)
                ? $requestedParent
                : $this->defaultParentFor($locked);

            return $this->attach($locked, $parent);
        });
    }

    /**
     * ผู้บริโภคอัปเกรดตัวเองเป็นนักธุรกิจ (ผู้ใช้กดเอง)
     *
     * รหัสที่กรอก (ไม่บังคับ) ต้องเป็นของนักธุรกิจที่ active ไม่ใช่ตัวเอง และไม่อยู่ใต้ตัวเองในผังผู้บริหาร
     * เว้นว่าง → ต่อใต้นักธุรกิจที่ active คนแรกบนสายผู้แนะนำจริง (เหมือน linkAsBusiness ตอนสมัคร) → ไม่มี = รากกลาง → ไม่ได้ตั้ง = บนสุดของผัง
     *
     * @return array{status: 'upgraded'|'already_business', message: string, member: MlmMember}
     *
     * @throws ValidationException ไม่เป็นสมาชิกสายงาน / รหัสใช้ไม่ได้ (ข้อความภาษาไทย ฟิลด์ referral_code)
     */
    public function upgradeToBusiness(User $u, ?string $code): array
    {
        $member = MlmMember::where('user_id', $u->id)->first();
        if (! $member) {
            throw ValidationException::withMessages([
                'referral_code' => 'บัญชีนี้ยังไม่ได้เป็นสมาชิกสายงาน กรุณาติดต่อผู้ดูแลระบบ',
            ]);
        }

        if ($member->isBusiness()) {
            return ['status' => 'already_business', 'message' => 'คุณเป็นนักธุรกิจอยู่แล้ว', 'member' => $member];
        }

        $code = trim((string) $code);
        $parent = null;
        if ($code !== '') {
            $parent = $this->memberFromCode($code);
            if (! $parent) {
                throw ValidationException::withMessages(['referral_code' => 'ไม่พบรหัสผู้แนะนำนี้ในระบบ กรุณาตรวจสอบรหัสอีกครั้ง']);
            }
            if ((int) $parent->id === (int) $member->id || (int) $parent->user_id === (int) $u->id) {
                throw ValidationException::withMessages(['referral_code' => 'ใช้รหัสของตัวเองไม่ได้ กรุณาใช้รหัสของนักธุรกิจที่แนะนำคุณ']);
            }
            if (! $parent->isBusiness()) {
                throw ValidationException::withMessages(['referral_code' => 'รหัสนี้เป็นของผู้บริโภค ต้องใช้รหัสของนักธุรกิจเท่านั้น หรือเว้นว่างไว้']);
            }
            if ($parent->status !== 'active') {
                throw ValidationException::withMessages(['referral_code' => 'รหัสนี้เป็นของนักธุรกิจที่ไม่ได้ใช้งานอยู่ กรุณาใช้รหัสอื่น หรือเว้นว่างไว้']);
            }
            if ($this->isInManagementSubtree($member, $parent)) {
                throw ValidationException::withMessages(['referral_code' => 'ใช้รหัสของคนที่อยู่ในสายงานใต้คุณไม่ได้ กรุณาใช้รหัสอื่น']);
            }
        } else {
            // 🧭 (เจ้าของสั่ง 2026-12-20 "แก้เลย") ไม่กรอกรหัส → ต่อใต้คนชวนเหมือนตอนเลือกนักธุรกิจตอนสมัคร
            //    นักธุรกิจคนแรกบนสายผู้แนะนำจริง → ไม่มี/ใช้ไม่ได้ ค่อยรากกลาง → บนสุด
            //    (เดิมเว้นว่าง = รากกลางเสมอ คนชวนเลยไม่ได้ค่าบริหารจากคนที่อัปเกรดทีหลัง เช่น ไรเดอร์ที่สมัครแบบผู้บริโภคไว้ก่อน)
            // active เท่านั้น — กติกาเดียวกับกรอกรหัสเอง และตรงกับรหัสที่ฟอร์มเติมให้ (suggestedSponsorCode)
            $parent = $this->defaultParentFor($member);
        }

        $result = DB::transaction(function () use ($member, $parent) {
            /** @var MlmMember $locked */
            $locked = MlmMember::whereKey($member->id)->lockForUpdate()->firstOrFail();
            if ($locked->isBusiness()) {
                // กดสองครั้งพร้อมกัน → ครั้งที่สองไม่ทำอะไร
                return ['status' => 'already_business', 'member' => $locked];
            }

            return ['status' => 'upgraded', 'member' => $this->attach($locked, $parent)];
        });

        if ($result['status'] === 'upgraded') {
            Log::info('ManagementTree: อัปเกรดเป็นนักธุรกิจ', [
                'member_id' => $member->id,
                'management_sponsor_id' => $result['member']->management_sponsor_id,
                'by_code' => $code !== '',
            ]);
        }

        return $result + [
            'message' => $result['status'] === 'upgraded'
                ? 'อัปเกรดเป็นนักธุรกิจเรียบร้อย คุณอยู่ในผังผู้บริหารแล้ว'
                : 'คุณเป็นนักธุรกิจอยู่แล้ว',
        ];
    }

    /**
     * แอดมินเปลี่ยนประเภทสมาชิก (และแม่ในผังผู้บริหาร)
     *
     * - → business: ยังเป็นผู้บริโภค = ต่อสาย (ใช้ $parent ถ้าส่งมา ไม่งั้นหาตามกติกา)
     *              เป็นนักธุรกิจอยู่แล้ว + ส่ง $parent/$toTop = ย้ายแม่
     * - → consumer: ลูกนักธุรกิจของเขาย้ายไปอยู่ใต้แม่ของเขาแทน (ผังไม่ขาด) แล้วถอดออกจากผัง — ใน transaction เดียว
     *
     * @param  bool  $toTop  true = ย้ายไปบนสุดของผัง (ไม่มีแม่) ใช้เมื่อเป็นนักธุรกิจอยู่แล้ว
     *
     * @throws ValidationException ประเภทผิด / แม่ใช้ไม่ได้ (ข้อความภาษาไทย)
     */
    public function setType(MlmMember $m, string $type, ?MlmMember $parent = null, bool $toTop = false): MlmMember
    {
        if (! in_array($type, MlmMember::TYPES, true)) {
            throw ValidationException::withMessages(['member_type' => 'ประเภทสมาชิกไม่ถูกต้อง']);
        }

        if ($type === MlmMember::TYPE_CONSUMER) {
            return $this->demoteToConsumer($m);
        }

        if ($parent) {
            $this->assertUsableParent($m, $parent);
        }

        $fresh = $m->fresh() ?? $m;
        if (! $fresh->isBusiness()) {
            if ($toTop && ! $parent) {
                return DB::transaction(function () use ($m) {
                    $locked = MlmMember::whereKey($m->id)->lockForUpdate()->firstOrFail();

                    return $locked->isBusiness() ? $locked : $this->attach($locked, null);
                });
            }

            return $this->linkAsBusiness($fresh, $parent);
        }

        if ($parent || $toTop) {
            return $this->setManagementParent($fresh, $parent);
        }

        return $fresh;
    }

    /**
     * ย้ายแม่ในผังผู้บริหารของนักธุรกิจ (null = บนสุด) — ลูกของเขาตามไปด้วยทั้งสาย
     *
     * @throws ValidationException
     */
    public function setManagementParent(MlmMember $m, ?MlmMember $parent): MlmMember
    {
        if ($parent) {
            $this->assertUsableParent($m, $parent);
        }

        return DB::transaction(function () use ($m, $parent) {
            $locked = MlmMember::whereKey($m->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isBusiness()) {
                throw ValidationException::withMessages(['member_type' => 'สมาชิกนี้ยังไม่ใช่นักธุรกิจ']);
            }
            $locked->forceFill(['management_sponsor_id' => $parent?->id])->save();

            return $locked;
        });
    }

    // =====================================================================
    // อ่านข้อมูล (หน้าผังผู้บริหารของสมาชิก / API แอป)
    // =====================================================================

    /**
     * สรุปผังผู้บริหารของสมาชิก — ข้อมูลของคนอื่นมีแค่ชื่อ + รหัสสมาชิกของแม่ (ไม่มีอีเมล/เบอร์/รายได้ของคนอื่น)
     *
     * @return array{
     *     is_business: bool,
     *     member_type: string,
     *     member_code: ?string,
     *     business_since: ?string,
     *     management_parent: ?array{name: ?string, member_code: ?string},
     *     levels: array<int, int>,
     *     total_downline: int,
     *     payouts: array{
     *         this_month: float,
     *         all_time: float,
     *         by_level_this_month: array<int, float>,
     *         latest: array<int, array{order_id: int, order_number: ?string, source: string, source_label: string, level: int, amount: float, created_at: ?string}>
     *     }
     * }
     */
    public function summaryFor(MlmMember $m): array
    {
        $parent = null;
        if ($m->isBusiness() && $m->management_sponsor_id) {
            $p = MlmMember::with('user:id,name')->select(['id', 'user_id', 'member_code'])->find($m->management_sponsor_id);
            if ($p) {
                $parent = ['name' => $p->user?->name, 'member_code' => $p->member_code];
            }
        }

        $levels = $this->levelCounts($m);

        return [
            'is_business' => $m->isBusiness(),
            'member_type' => $m->member_type ?: MlmMember::TYPE_CONSUMER,
            'member_code' => $m->member_code,
            'business_since' => $m->business_since?->toIso8601String(),
            'management_parent' => $parent,
            'levels' => $levels,
            'total_downline' => array_sum($levels),
            'payouts' => $this->payoutSummary($m),
        ];
    }

    /**
     * จำนวนนักธุรกิจในสายล่างแยกตามชั้น 1..20 (ยังไม่เป็นนักธุรกิจ = ศูนย์ทุกชั้น)
     *
     * @return array<int, int> [ชั้น => จำนวนคน]
     */
    public function levelCounts(MlmMember $m): array
    {
        $levels = array_fill(1, self::MAX_LEVELS, 0);
        if ($m->isBusiness()) {
            foreach ($this->levelIds($m, self::MAX_LEVELS) as $level => $ids) {
                $levels[$level] = count($ids);
            }
        }

        return $levels;
    }

    /**
     * รายชื่อนักธุรกิจในสายล่างชั้นที่ $level (1..20) แบ่งหน้า — เฉพาะ ชื่อ / รหัสสมาชิก / วันที่เป็นนักธุรกิจ / สถานะ
     *
     * @return array{
     *     level: int,
     *     page: int,
     *     per_page: int,
     *     total: int,
     *     last_page: int,
     *     data: array<int, array{name: ?string, member_code: ?string, business_since: ?string, status: ?string}>
     * }
     */
    public function levelMembers(MlmMember $m, int $level, int $page = 1, int $perPage = 20): array
    {
        $level = max(1, min($level, self::MAX_LEVELS));
        $page = max(1, $page);
        $perPage = max(1, min($perPage, 100));

        $ids = $m->isBusiness() ? ($this->levelIds($m, $level)[$level] ?? []) : [];
        $total = count($ids);
        $slice = array_slice($ids, ($page - 1) * $perPage, $perPage);

        $data = [];
        if ($slice !== []) {
            $rows = MlmMember::query()
                ->leftJoin('users', 'users.id', '=', 'mlm_members.user_id')
                ->whereIn('mlm_members.id', $slice)
                ->get(['mlm_members.id', 'users.name as user_name', 'mlm_members.member_code', 'mlm_members.business_since', 'mlm_members.status'])
                ->keyBy('id');
            foreach ($slice as $id) {
                $row = $rows->get($id);
                if (! $row) {
                    continue;
                }
                $data[] = [
                    'name' => $row->user_name,
                    'member_code' => $row->member_code,
                    'business_since' => $row->business_since?->toIso8601String(),
                    'status' => $row->status,
                ];
            }
        }

        return [
            'level' => $level,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'data' => $data,
        ];
    }

    /**
     * ค้นหาชื่อ/รหัสสมาชิกในสายล่างผังผู้บริหาร 20 ชั้น (สูงสุด 20 รายการ) — ข้อมูลเท่ากับ levelMembers + เลขชั้น
     *
     * @return array<int, array{name: ?string, member_code: ?string, business_since: ?string, status: ?string, level: int}>
     */
    public function searchDownline(MlmMember $m, string $q): array
    {
        $q = trim($q);
        if (! $m->isBusiness() || mb_strlen($q) < 2) {
            return [];
        }

        $levelOf = [];
        foreach ($this->levelIds($m, self::MAX_LEVELS) as $level => $ids) {
            foreach ($ids as $id) {
                $levelOf[$id] = $level;
            }
        }
        if ($levelOf === []) {
            return [];
        }

        $like = '%'.addcslashes($q, '%_\\').'%';
        $out = [];
        foreach (array_chunk(array_keys($levelOf), 1000) as $chunk) {
            $rows = MlmMember::query()
                ->leftJoin('users', 'users.id', '=', 'mlm_members.user_id')
                ->whereIn('mlm_members.id', $chunk)
                ->where(fn ($w) => $w->where('mlm_members.member_code', 'like', $like)->orWhere('users.name', 'like', $like))
                ->limit(20 - count($out))
                ->get(['mlm_members.id', 'users.name as user_name', 'mlm_members.member_code', 'mlm_members.business_since', 'mlm_members.status']);
            foreach ($rows as $row) {
                $out[] = [
                    'name' => $row->user_name,
                    'member_code' => $row->member_code,
                    'business_since' => $row->business_since?->toIso8601String(),
                    'status' => $row->status,
                    'level' => $levelOf[(int) $row->id],
                ];
            }
            if (count($out) >= 20) {
                break;
            }
        }

        usort($out, fn ($a, $b) => $a['level'] <=> $b['level']);

        return $out;
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    /**
     * id นักธุรกิจในสายล่างแยกตามชั้น 1..$depth (ไล่ทีละชั้น query เดียวต่อชั้น ไม่ใช่ต่อคน)
     *
     * @return array<int, array<int, int>> [ชั้น => [id, …]] เรียงตาม id
     */
    private function levelIds(MlmMember $m, int $depth): array
    {
        $out = [];
        $seen = [(int) $m->id => true];
        $frontier = [(int) $m->id];

        for ($level = 1; $level <= $depth && $frontier !== []; $level++) {
            $next = [];
            // แถวที่ถูกลบ (soft delete) / ไม่ใช่นักธุรกิจ = "ทะลุผ่าน" ไม่นับชั้น — ตรงกับ nextBusinessViaManagement ตอนจ่ายจริง
            $scan = $frontier;
            for ($hop = 0; $scan !== [] && $hop < self::MAX_LEVELS; $hop++) {
                $through = [];
                foreach (array_chunk($scan, 1000) as $chunk) {
                    $rows = MlmMember::withTrashed()
                        ->whereIn('management_sponsor_id', $chunk)
                        ->orderBy('id')
                        ->get(['id', 'member_type', 'deleted_at']);
                    foreach ($rows as $row) {
                        $id = (int) $row->id;
                        if (isset($seen[$id])) {
                            continue;
                        }
                        $seen[$id] = true;
                        if (! $row->trashed() && $row->member_type === MlmMember::TYPE_BUSINESS) {
                            $next[] = $id;
                        } else {
                            $through[] = $id;
                        }
                    }
                }
                $scan = $through;
            }
            sort($next);
            $out[$level] = $next;
            $frontier = $next;
        }

        return $out;
    }

    /**
     * ยอดค่าบริหารสายงานที่สมาชิกได้รับ (role = management สถานะ paid) — รวมออเดอร์ร้านค้า ออเดอร์อาหาร ค่าเที่ยวไรเดอร์ และค่าหิ้ว (GpPayoutLedger)
     *
     * order_id ของแถวอาหาร/ค่าเที่ยว/ค่าหิ้ว = id ของแหล่งนั้น (ดู source คู่กันเสมอ) — คงคีย์เดิมไว้ให้แอปรุ่นเก่า
     *
     * @return array{this_month: float, all_time: float, by_level_this_month: array<int, float>, latest: array<int, array{order_id: int, order_number: ?string, source: string, source_label: string, level: int, amount: float, created_at: ?string}>}
     */
    private function payoutSummary(MlmMember $m): array
    {
        $byLevel = array_fill(1, self::MAX_LEVELS, 0.0);
        $empty = ['this_month' => 0.0, 'all_time' => 0.0, 'by_level_this_month' => $byLevel, 'latest' => []];
        if (! $m->user_id) {
            return $empty;
        }

        $monthStart = now()->startOfMonth();
        $base = fn (bool $thisMonth = false) => GpPayoutLedger::query(fn ($q) => $q
            ->where('user_id', $m->user_id)
            ->where('role', GpSplitPayout::ROLE_MANAGEMENT)
            ->where('status', GpSplitPayout::STATUS_PAID)
            ->when($thisMonth, fn ($w) => $w->where('created_at', '>=', $monthStart)));

        $rows = $base(true)
            ->select('level', DB::raw('SUM(amount) as total'))
            ->groupBy('level')
            ->get();
        foreach ($rows as $row) {
            $lvl = (int) $row->level;
            if ($lvl >= 1 && $lvl <= self::MAX_LEVELS) {
                $byLevel[$lvl] = round((float) $row->total, 2);
            }
        }

        $sources = GpPayoutLedger::sourceLabels();
        $latest = $base()
            ->with(['order:id,order_number', 'foodOrder:id,order_number'])
            ->orderByDesc('created_at')->orderBy('source')->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'source', 'order_id', 'food_order_id', 'fee_source_id', 'fee_order_number', 'level', 'amount', 'created_at'])
            ->map(fn ($r) => [
                'order_id' => (int) ($r->order_id ?? $r->food_order_id ?? $r->fee_source_id),
                'order_number' => $r->displayOrderNumber(),
                'source' => (string) $r->source,
                'source_label' => $sources[$r->source] ?? (string) $r->source,
                'level' => (int) $r->level,
                'amount' => round((float) $r->amount, 2),
                'created_at' => $r->created_at?->toIso8601String(),
            ])->all();

        return [
            'this_month' => round(array_sum($byLevel), 2),
            'all_time' => round((float) $base()->sum('amount'), 2),
            'by_level_this_month' => $byLevel,
            'latest' => $latest,
        ];
    }

    /**
     * ตั้งเป็นนักธุรกิจใต้ $parent (แถวต้องถูกล็อกแล้ว)
     *
     * (เจ้าของตัดสิน 2026-12-19 ข้อ 2) แล้วรับนักธุรกิจในสายแนะนำของเขาที่อัปเกรดก่อนเขา มาอยู่ใต้เขา — adoptEarlierBusinesses()
     */
    private function attach(MlmMember $locked, ?MlmMember $parent): MlmMember
    {
        $locked->forceFill([
            'member_type' => MlmMember::TYPE_BUSINESS,
            'management_sponsor_id' => $parent?->id,
            'business_since' => $locked->business_since ?? now(),
        ])->save();

        $this->adoptEarlierBusinesses($locked);

        return $locked;
    }

    /** ไล่สายแนะนำลงไปหาลูกที่อัปเกรดก่อนได้ไม่เกินกี่แถว (กันผังใหญ่ทำให้การอัปเกรดช้า) */
    public const ADOPT_SCAN_LIMIT = 5000;

    /**
     * นักธุรกิจที่อัปเกรดก่อนผู้แนะนำ → ย้ายมาอยู่ใต้ผู้แนะนำเมื่อผู้แนะนำอัปเกรด (เจ้าของตัดสิน 2026-12-19 ข้อ 2)
     *
     * ตอนที่ลูกอัปเกรด ผู้แนะนำยังเป็นผู้บริโภค ระบบจึงต่อลูกไว้ใต้นักธุรกิจคนถัดขึ้นไป/รากกลาง/บนสุด
     * พอผู้แนะนำ ($x) อัปเกรด ลูกเหล่านั้นควรอยู่ใต้ $x ตามสายแนะนำจริง
     *
     * ย้ายเฉพาะคนที่:
     *  - เป็นนักธุรกิจคนแรกที่เจอเมื่อไล่สายแนะนำลงจาก $x (ผ่านผู้บริโภค/แถวที่ถูกลบได้ ไม่ผ่านนักธุรกิจคนอื่น)
     *    = ตอนนี้ $x คือนักธุรกิจคนแรกบนสายแนะนำของเขา
     *  - แม่ในผังผู้บริหารตอนนี้คือที่ที่ระบบต่อให้เพราะ $x ยังไม่อัปเกรด: บนสุด / รากกลาง / คนที่อยู่เหนือ $x ในผังผู้บริหาร /
     *    นักธุรกิจบนสายแนะนำเหนือ $x (= รหัสที่ฟอร์มอัปเกรดเติมให้) — คนที่เลือกแม่คนอื่นนอกสายนี้เอง (แอดมินย้าย) ไม่ถูกแตะ
     *  - ย้ายแล้วผังไม่วน และไม่ใช่รากกลาง
     * ลูกในผังผู้บริหารของคนที่ถูกย้ายตามไปทั้งสาย (ชี้แม่เป็นคนนั้นอยู่แล้ว)
     *
     * มีผลกับออเดอร์ที่แบ่ง GP หลังจากนี้ — ส่วนแบ่งที่จ่ายไปแล้วไม่คิดใหม่
     * (แถวของ $x ต้องถูกล็อกแล้ว — เรียกจาก attach ภายใน transaction)
     *
     * @return array<int, int> id สมาชิกที่ถูกย้าย
     */
    public function adoptEarlierBusinesses(MlmMember $x): array
    {
        if (! $x->isBusiness() || $x->trashed()) {
            return [];
        }

        // แม่ในผังผู้บริหารที่ "ต่อให้แทน" ได้ = ทุกคนที่อยู่เหนือ $x ในผังผู้บริหาร
        $above = [];
        $seen = [(int) $x->id => true];
        $nextId = $x->management_sponsor_id ? (int) $x->management_sponsor_id : null;
        for ($hop = 0; $nextId && $hop < self::REFERRER_WALK_LIMIT && ! isset($seen[$nextId]); $hop++) {
            $seen[$nextId] = true;
            $above[$nextId] = true;
            $nextId = (int) (MlmMember::withTrashed()->whereKey($nextId)->value('management_sponsor_id') ?? 0) ?: null;
        }

        // นักธุรกิจบนสายแนะนำเหนือ $x (ตอนลูกอัปเกรด ระบบต่อลูกไว้ใต้คนแรกในกลุ่มนี้)
        $hopId = $this->referrerIdOf($x);
        $walked = [(int) $x->id => true];
        for ($hop = 0; $hopId && $hop < self::REFERRER_WALK_LIMIT && ! isset($walked[$hopId]); $hop++) {
            $walked[$hopId] = true;
            $node = MlmMember::withTrashed()->select(self::WALK_COLUMNS)->find($hopId);
            if (! $node) {
                break;
            }
            if (! $node->trashed() && $node->isBusiness()) {
                $above[(int) $node->id] = true;
            }
            $hopId = $this->referrerIdOf($node);
        }

        $rootId = $this->rootMemberId();
        if ($rootId !== null) {
            $above[$rootId] = true;
        }
        $moved = [];
        $visited = [(int) $x->id => true];
        $queue = [(int) $x->id];
        $scanned = 0;

        while ($queue !== [] && $scanned < self::ADOPT_SCAN_LIMIT) {
            $batch = array_splice($queue, 0, 200);

            // ลูกในสายแนะนำ = original_sponsor_id ชี้มา (ว่าง → ใช้ unilevel_sponsor_id) — กติกาเดียวกับ referrerIdOf()
            $children = MlmMember::withTrashed()
                ->select(self::WALK_COLUMNS)
                ->where(function ($q) use ($batch) {
                    $q->whereIn('original_sponsor_id', $batch)
                        ->orWhere(function ($w) use ($batch) {
                            $w->whereNull('original_sponsor_id')->whereIn('unilevel_sponsor_id', $batch);
                        });
                })
                ->orderBy('id')
                ->get();

            foreach ($children as $child) {
                $id = (int) $child->id;
                if (isset($visited[$id])) {
                    continue;
                }
                $visited[$id] = true;
                $scanned++;

                if ($child->trashed() || ! $child->isBusiness()) {
                    $queue[] = $id; // ผู้บริโภค/แถวที่ถูกลบ → ไล่ต่อลงไป (ไม่นับเป็นนักธุรกิจ)

                    continue;
                }

                // นักธุรกิจคนแรกในสายนี้ — ไม่ไล่ลงต่อ (ลูกของเขามีเขาเป็นนักธุรกิจคนแรกอยู่แล้ว)
                $parentId = $child->management_sponsor_id ? (int) $child->management_sponsor_id : null;
                if ($parentId === (int) $x->id || $id === $rootId) {
                    continue;
                }
                if ($parentId !== null && ! isset($above[$parentId])) {
                    continue; // เลือกแม่นอกสายนี้เอง → ไม่แตะ
                }
                if ($this->isInManagementSubtree($child, $x)) {
                    continue; // $x อยู่ใต้เขา → ย้ายแล้วผังวน
                }

                MlmMember::whereKey($id)->update(['management_sponsor_id' => $x->id]);
                $moved[] = $id;
            }
        }

        if ($moved !== []) {
            Log::info('ManagementTree: ย้ายนักธุรกิจที่อัปเกรดก่อนผู้แนะนำมาอยู่ใต้ผู้แนะนำ', [
                'member_id' => $x->id,
                'moved_member_ids' => $moved,
            ]);
        }

        return $moved;
    }

    /**
     * ถอดออกจากผังผู้บริหาร: ลูกนักธุรกิจย้ายไปใต้แม่ของเขา แล้วเปลี่ยนเป็นผู้บริโภค (transaction เดียว)
     */
    private function demoteToConsumer(MlmMember $m): MlmMember
    {
        return DB::transaction(function () use ($m) {
            $locked = MlmMember::whereKey($m->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isBusiness()) {
                return $locked;
            }

            $parentId = $locked->management_sponsor_id;
            // ลูกทุกแถว (รวมแถวที่ถูกลบ) ชี้มาที่คนนี้ → ชี้ไปแม่ของเขาแทน ผังไม่ขาดตอน
            MlmMember::withTrashed()
                ->where('management_sponsor_id', $locked->id)
                ->update(['management_sponsor_id' => $parentId]);

            $locked->forceFill([
                'member_type' => MlmMember::TYPE_CONSUMER,
                'management_sponsor_id' => null,
                'business_since' => null,
            ])->save();

            // ถ้าคนนี้เป็นรากกลาง → ยกเลิกค่าตั้งรากกลาง (รากต้องเป็นนักธุรกิจ)
            if ($this->rootMemberId() === (int) $locked->id) {
                Setting::set(self::KEY_ROOT_MEMBER_ID, '', 'string', 'gp_split');
            }

            Log::info('ManagementTree: เปลี่ยนเป็นผู้บริโภค ลูกย้ายไปใต้แม่เดิม', [
                'member_id' => $locked->id,
                'children_moved_to' => $parentId,
            ]);

            return $locked;
        });
    }

    /**
     * รวมสมาชิก $from เข้า $to (คนเดียวกันสองบัญชี — รวมบัญชีจันทราเท่านั้น): ย้ายลิงก์ผู้แนะนำและแม่ในผังผู้บริหารที่ชี้มาหา $from
     *
     * ต้องเรียกใน transaction หลังย้ายลูกในผังผู้บริโภค (unilevel) เสร็จแล้ว
     *  1. original_sponsor_id: คนที่ $from ชวนมา → ผู้แนะนำคือ $to · ตัวนับ total_direct_referrals ย้ายตาม
     *  2. ผังผู้บริหาร: $from เป็นนักธุรกิจแต่ $to ยังไม่เป็น → $to รับสิทธิ์นักธุรกิจต่อจาก $from (คนเดียวกัน) แล้วลูกย้ายมาใต้ $to
     *
     * กันผังวน: คนที่อยู่เหนือ $to ในสายนั้นอยู่แล้วไม่ถูกย้าย (คงชี้ $from ตามเดิม สายยังไล่ขึ้นได้)
     * $to ที่ชี้ $from เอง → ชี้ผู้แนะนำ/แม่ของ $from แทน (ชี้ตัวเองไม่ได้)
     *
     * @return array{referrals: int, management: int, kept: array<int, int>} จำนวนที่ย้าย + id ที่ไม่ย้ายเพราะผังจะวน
     */
    public function moveLinksToSurvivingMember(MlmMember $from, MlmMember $to): array
    {
        $kept = [];

        // --- ผู้แนะนำจริง (original_sponsor_id) ---
        if ((int) $to->original_sponsor_id === (int) $from->id) {
            $next = $this->referrerIdOf($from);
            if ($next !== null && isset($this->referrerAncestorIds($next)[(int) $to->id])) {
                $next = null; // ผู้แนะนำของ $from อยู่ใต้ $to → ใช้ตำแหน่งในผังผู้บริโภคของ $to แทน (referrerIdOf)
            }
            $to->forceFill(['original_sponsor_id' => $next])->save();
            $this->shiftDirectReferrals((int) $from->id, -1);
        }

        $above = $this->referrerAncestorIds($this->referrerIdOf($to));
        $ids = MlmMember::withTrashed()->where('original_sponsor_id', $from->id)->whereKeyNot($to->id)->pluck('id')->map(fn ($id) => (int) $id);
        [$loop, $move] = $ids->partition(fn (int $id) => isset($above[$id]));
        $referrals = $move->isEmpty() ? 0 : MlmMember::withTrashed()->whereIn('id', $move->all())->update(['original_sponsor_id' => $to->id]);
        if ($referrals > 0) {
            $this->shiftDirectReferrals((int) $from->id, -$referrals);
            $this->shiftDirectReferrals((int) $to->id, $referrals);
        }
        $kept = array_merge($kept, $loop->all());

        // --- ผังผู้บริหาร (management_sponsor_id) ---
        if ((int) $to->management_sponsor_id === (int) $from->id) {
            $parent = $from->management_sponsor_id ? MlmMember::find($from->management_sponsor_id) : null;
            $to->forceFill(['management_sponsor_id' => $parent && $this->usableParent($to, $parent) ? $parent->id : null])->save();
        }

        $children = MlmMember::withTrashed()->where('management_sponsor_id', $from->id)->whereKeyNot($to->id)->get();
        if ($from->isBusiness() && ! $to->isBusiness()) {
            $parent = $from->management_sponsor_id ? MlmMember::find($from->management_sponsor_id) : null;
            $to->business_since = $from->business_since;
            $this->attach($to, $parent && $this->usableParent($to, $parent) ? $parent : null);
        }

        $management = 0;
        foreach ($children as $child) {
            if (! $to->isBusiness() || $this->isInManagementSubtree($child, $to)) {
                $kept[] = (int) $child->id;

                continue;
            }
            MlmMember::withTrashed()->whereKey($child->id)->update(['management_sponsor_id' => $to->id]);
            $management++;
        }

        Log::info('ManagementTree: ย้ายลิงก์ผู้แนะนำ/แม่ผังผู้บริหารไปบัญชีที่ใช้ต่อ', [
            'from_member_id' => $from->id,
            'to_member_id' => $to->id,
            'referrals' => $referrals,
            'management' => $management,
            'kept_member_ids' => array_values(array_unique($kept)),
        ]);

        return ['referrals' => $referrals, 'management' => $management, 'kept' => array_values(array_unique($kept))];
    }

    /**
     * id ทุกคนบนสายผู้แนะนำจริงตั้งแต่ $startId ขึ้นไป (รวม $startId · รวมแถวที่ถูกลบ) — หยุดเมื่อสุดสายหรือสายวน
     *
     * @return array<int, true>
     */
    private function referrerAncestorIds(?int $startId): array
    {
        $seen = [];
        while ($startId && ! isset($seen[$startId])) {
            $seen[$startId] = true;
            $node = MlmMember::withTrashed()->select(self::WALK_COLUMNS)->find($startId);
            $startId = $node ? $this->referrerIdOf($node) : null;
        }

        return $seen;
    }

    /** ปรับตัวนับแนะนำตรง (ไม่ติดลบ) */
    private function shiftDirectReferrals(int $memberId, int $delta): void
    {
        MlmMember::withTrashed()->whereKey($memberId)->update([
            'total_direct_referrals' => DB::raw('GREATEST(0, CAST(COALESCE(total_direct_referrals, 0) AS SIGNED) + ('.$delta.'))'),
        ]);
    }

    /**
     * แม่ที่ใช้ได้: ยังอยู่ เป็นนักธุรกิจ ไม่ใช่ตัวเอง และไม่อยู่ใต้ตัวเองในผังผู้บริหาร
     */
    private function usableParent(MlmMember $m, MlmMember $parent): bool
    {
        return ! $parent->trashed()
            && $parent->isBusiness()
            && (int) $parent->id !== (int) $m->id
            && ! $this->isInManagementSubtree($m, $parent);
    }

    /**
     * @throws ValidationException
     */
    private function assertUsableParent(MlmMember $m, MlmMember $parent): void
    {
        if ((int) $parent->id === (int) $m->id) {
            throw ValidationException::withMessages(['management_parent_code' => 'ตั้งตัวเองเป็นแม่ในผังผู้บริหารไม่ได้']);
        }
        if ($parent->trashed() || ! $parent->isBusiness()) {
            throw ValidationException::withMessages(['management_parent_code' => 'แม่ในผังผู้บริหารต้องเป็นนักธุรกิจ']);
        }
        if ($this->isInManagementSubtree($m, $parent)) {
            throw ValidationException::withMessages(['management_parent_code' => 'สมาชิกที่เลือกอยู่ในสายล่างของคนนี้ — ตั้งเป็นแม่ไม่ได้ (ผังจะวน)']);
        }
    }

    /**
     * สมาชิกจากรหัส (member_code / รหัสเก่า users.referral_code / รหัสแบบสั้นไม่มี "MLM" ที่แอปแสดง)
     *
     * ลำดับ: ตรงตัวก่อนเสมอ (รหัสเดิมทุกตัวได้ผลเหมือนเดิม) → รหัสเก่า → ค่อยลองเติมคำนำหน้า (2026-12-18)
     * ผู้เรียก: ฟอร์มอัปเกรดนักธุรกิจบนเว็บ + API แอป, แอดมินย้ายผังผู้บริหาร, ตั้งค่า GP
     */
    public function memberFromCode(?string $code): ?MlmMember
    {
        $code = trim((string) $code);
        if ($code === '') {
            return null;
        }

        $member = MlmMember::where('member_code', $code)->first();
        if ($member) {
            return $member;
        }

        $userId = User::where('referral_code', $code)->value('id');
        $member = $userId ? MlmMember::where('user_id', $userId)->first() : null;
        if ($member) {
            return $member;
        }

        return MlmMember::where('member_code', ReferralShareService::MEMBER_CODE_PREFIX.strtoupper($code))->first();
    }

    /**
     * รหัสนักธุรกิจคนแรกบนสายผู้แนะนำตัวจริง สำหรับเติมไว้ในฟอร์มอัปเกรด (เว็บ + แอป ใช้ตัวเดียวกัน)
     *
     * null = เป็นนักธุรกิจแล้ว / ไม่มีนักธุรกิจที่ใช้งานอยู่ในสาย (เว้นว่าง = ต่อใต้รหัสกลาง)
     * มีรหัส = ต่อใต้คนนี้ ไม่ว่าจะเว้นว่างหรือกรอกไว้ (upgradeToBusiness ไล่สายเดียวกัน — บอสสั่ง 2026-12-20)
     * ตัวไล่สายโหลดมาแค่บางคอลัมน์ จึงดึง member_code ตาม id อีกที
     * เติมให้เฉพาะนักธุรกิจที่ active (nearestLinkableBusiness) — upgradeToBusiness ปฏิเสธรหัสที่ไม่ active อยู่แล้ว ไม่ให้ฟอร์มเติมรหัสที่กดแล้ว error
     */
    public function suggestedSponsorCode(?MlmMember $member): ?string
    {
        if (! $member || $member->isBusiness()) {
            return null;
        }
        $id = $this->nearestLinkableBusiness($member)?->id;

        return $id ? MlmMember::whereKey($id)->value('member_code') : null;
    }

    /**
     * ใช้ตอนสมัคร: เลือกนักธุรกิจ → ต่อเข้าผังผู้บริหาร (ล้มไม่ทำให้การสมัครล้ม — ผู้ใช้อัปเกรดเองทีหลังได้)
     */
    public function applySignupChoice(?MlmMember $member, ?string $memberType): ?MlmMember
    {
        if (! $member || $memberType !== MlmMember::TYPE_BUSINESS) {
            return $member;
        }

        try {
            return $this->linkAsBusiness($member);
        } catch (\Throwable $e) {
            Log::warning('ManagementTree: ต่อเข้าผังผู้บริหารตอนสมัครไม่สำเร็จ', [
                'member_id' => $member->id,
                'error' => $e->getMessage(),
            ]);

            return $member;
        }
    }
}
