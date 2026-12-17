<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\User\MemberTreeController;
use App\Models\MlmMember;
use App\Services\ConsumerTreeReadService;
use App\Services\ManagementTreeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * 🌳 ผังสมาชิกในแอปมือถือ — /api/v1/mobile/member-tree/* (บอสสั่ง 2026-12-18)
 *
 * ข้อมูลชุดเดียวกับหน้าเว็บ ผังผู้บริโภค 5 ชั้น / ผังผู้บริหาร 20 ชั้น / ทีมของฉัน / เส้นทางในผัง / อัปเกรดนักธุรกิจ
 * แต่ "ไม่ส่ง" ตัวเลขเงิน อัตรา % คะแนน PV และสถานะรักษายอดออกไปเลย — แอปบน Google Play แสดงได้แค่โครงสร้างผัง
 * (เดิม PLAY-07/08 ถอดผังออกจากแอปทั้งหมด → ตอนนี้เปิดเฉพาะส่วนดู/จัดการผัง เรื่องรายได้ยังอยู่บนเว็บเท่านั้น)
 *
 * ทุก endpoint อ่านเฉพาะสายของผู้ใช้ที่ล็อกอิน — รหัสสมาชิกที่ส่งมาต้องอยู่ใต้ตัวเองเท่านั้น (ตัวเช็คอยู่ใน service)
 * ข้อมูลของคนอื่นที่ส่งออก: ชื่อ รหัสสมาชิก ชั้น ประเภทสมาชิก วันที่สมัคร/เป็นนักธุรกิจ (ไม่มีอีเมล/เบอร์/รายได้)
 */
class MemberTreeApiController extends Controller
{
    /** ฟิลด์ของสมาชิกในผังผู้บริโภคที่แอปได้รับ (ไม่มี pv / status รักษายอด) */
    private const CONSUMER_FIELDS = ['code', 'name', 'level', 'type'];

    /**
     * คำนำหน้ารหัสสมาชิกจาก MlmMember::generateMemberCode() ("MLM" + hex 8 ตัว)
     * คำนี้ห้ามขึ้นจอแอปบน Google Play ⇒ ตัดออกก่อนส่ง แล้วเติมกลับเองเมื่อแอปส่งรหัสมา (ดู appCode / realCode)
     */
    private const CODE_PREFIX = 'MLM';

    public function __construct(
        private readonly ConsumerTreeReadService $consumer,
        private readonly ManagementTreeService $management,
    ) {}

    /**
     * ภาพรวมทั้งหน้า (เรียกครั้งเดียวตอนเปิดหน้า) — GET /mobile/member-tree/overview
     *
     * ยังไม่เป็นสมาชิก = 200 { is_member: false } (แอปแสดงหน้าว่างพร้อมปุ่มชวนเพื่อน ไม่ใช่ error)
     */
    public function overview(): JsonResponse
    {
        $me = $this->me();
        if (! $me) {
            return response()->json(['success' => true, 'data' => ['is_member' => false]]);
        }

        $consumer = $this->consumer->summary($me);
        $business = $this->management->summaryFor($me);
        $isBusiness = (bool) $business['is_business'];

        return response()->json([
            'success' => true,
            'data' => $this->appCodes([
                'is_member' => true,
                'me' => [
                    'name' => Auth::user()->name,
                    'member_code' => $me->member_code,
                    'type' => $isBusiness ? 'business' : 'consumer',
                    'business_since' => $business['business_since'],
                ],
                'direct' => Arr::only($this->consumer->directStats($me), ['total', 'active', 'this_month']),
                'consumer' => [
                    'max_levels' => ConsumerTreeReadService::MAX_LEVELS,
                    'ring_sample' => ConsumerTreeReadService::RING_SAMPLE,
                    'team_total' => (int) $consumer['team_total'],
                    'level_counts' => $this->levelList($consumer['level_counts']),
                    'rings' => array_map(fn (array $ring) => [
                        'level' => (int) $ring['level'],
                        'count' => (int) $ring['count'],
                        'members' => $this->onlyFields($ring['members'], self::CONSUMER_FIELDS),
                    ], $consumer['rings']),
                ],
                'business' => [
                    'max_levels' => ManagementTreeService::MAX_LEVELS,
                    'is_business' => $isBusiness,
                    'levels' => $this->levelList($business['levels']),
                    'total_downline' => (int) $business['total_downline'],
                    'parent' => $business['management_parent'],
                    // เติมรหัสนักธุรกิจที่แนะนำไว้ในฟอร์มอัปเกรด (แบบเดียวกับเว็บ)
                    'suggested_code' => $isBusiness ? null : $this->management->suggestedSponsorCode($me),
                ],
            ]),
        ]);
    }

    /**
     * สมาชิกที่ต่อจากคนหนึ่งในผังผู้บริโภค (ไล่ดูทีละชั้น) — GET /mobile/member-tree/children?code=
     * ไม่ส่ง code = ชั้น 1 ของฉัน · คนนอกสาย/ลึกเกิน 5 ชั้น = 404
     */
    public function children(Request $request): JsonResponse
    {
        $me = $this->me();
        if (! $me) {
            return $this->notMember();
        }

        $code = $this->stringQuery($request, 'code', 40);
        $data = $this->consumer->children($me, $code !== '' ? $this->realCode($code) : null);
        if ($data === null) {
            return $this->notFound();
        }

        $data['members'] = $this->onlyFields($data['members'], [...self::CONSUMER_FIELDS, 'children', 'expandable']);

        return response()->json(['success' => true, 'data' => $this->appCodes($data)]);
    }

    /**
     * ค้นหาชื่อ/รหัสในผังผู้บริโภค 5 ชั้น — GET /mobile/member-tree/search?q=
     * path = รหัสตั้งแต่ชั้น 1 ลงไปถึงคนนั้น (แอปใช้กางรายชื่อไปหาคนที่ค้นเจอ)
     */
    public function search(Request $request): JsonResponse
    {
        $me = $this->me();
        if (! $me) {
            return $this->notMember();
        }

        $hits = $this->consumer->search($me, $this->stringQuery($request, 'q', 60));

        return response()->json(['success' => true, 'data' => $this->appCodes($this->onlyFields($hits, [...self::CONSUMER_FIELDS, 'path']))]);
    }

    /**
     * รายชื่อสมาชิกในผังผู้บริโภค 5 ชั้น แบ่งหน้า — GET /mobile/member-tree/members?type=all|consumer|business&q=&page=
     */
    public function members(Request $request): JsonResponse
    {
        $me = $this->me();
        if (! $me) {
            return $this->notMember();
        }

        $type = $this->stringQuery($request, 'type', 20);
        $team = $this->consumer->teamPage($me, $type, $this->stringQuery($request, 'q', 60));
        $rows = $team['rows'];

        $items = $rows->getCollection()->map(function (MlmMember $row) use ($me, $team) {
            $refId = (int) ($row->original_sponsor_id ?: $row->unilevel_sponsor_id);
            $referrer = $refId === (int) $me->id ? 'คุณ' : ($team['referrers']->get($refId)?->user?->name ?? null);

            return [
                'code' => $this->appCode($row->member_code),
                'name' => $row->user?->name ?? 'สมาชิก',
                'type' => $row->isBusiness() ? 'business' : 'consumer',
                'level' => $team['level_of'][$row->id] ?? null,
                'referrer' => $referrer,
                'joined_at' => $row->created_at?->toIso8601String(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'items' => $items,
                'type_counts' => [
                    'all' => $team['total'],
                    'consumer' => $team['type_counts']['consumer'],
                    'business' => $team['type_counts']['business'],
                ],
                'pagination' => [
                    'current_page' => $rows->currentPage(),
                    'last_page' => $rows->lastPage(),
                    'per_page' => $rows->perPage(),
                    'total' => $rows->total(),
                    'has_more' => $rows->hasMorePages(),
                ],
            ],
        ]);
    }

    /**
     * เส้นทางของสมาชิกหนึ่งคนในทั้งสองผัง — GET /mobile/member-tree/path/{code}
     *
     * ใช้ตัวเดียวกับหน้าทีมบนเว็บ (MemberTreeController::teamPath) — ข้อมูลมีแค่ชื่อ/รหัส/ประเภท/ชั้น ไม่มีเงิน
     * ข้อความ error ของเว็บใช้คำว่า "ทีม" ⇒ แอปได้ข้อความของตัวเองแทน
     */
    public function path(string $code): JsonResponse
    {
        if (! $this->me()) {
            return $this->notMember();
        }

        $web = app(MemberTreeController::class)->teamPath($this->realCode($code));
        $payload = $web->getData(true);
        if (! is_array($payload) || ($payload['success'] ?? false) !== true) {
            return $this->notFound();
        }

        return response()->json(['success' => true, 'data' => $this->appCodes($payload['data'] ?? [])]);
    }

    /**
     * รายชื่อนักธุรกิจในผังผู้บริหารชั้นที่ระบุ — GET /mobile/member-tree/business/level?level=1..20&page=
     */
    public function businessLevel(Request $request): JsonResponse
    {
        $me = $this->me();
        if (! $me) {
            return $this->notMember();
        }

        $validator = Validator::make($request->query(), [
            'level' => 'required|integer|between:1,'.ManagementTreeService::MAX_LEVELS,
            'page' => 'nullable|integer|min:1',
        ], [
            'level.required' => 'กรุณาระบุชั้น',
            'level.integer' => 'ชั้นต้องเป็นตัวเลข',
            'level.between' => 'ชั้นต้องอยู่ระหว่าง 1 ถึง '.ManagementTreeService::MAX_LEVELS,
            'page.integer' => 'หน้าต้องเป็นตัวเลข',
            'page.min' => 'หน้าต้องมากกว่า 0',
        ]);
        if ($validator->fails()) {
            return $this->validationFailed($validator->errors()->first(), $validator->errors()->toArray());
        }

        return response()->json([
            'success' => true,
            'data' => $this->appCodes($this->management->levelMembers($me, (int) $request->query('level'), (int) $request->query('page', 1))),
        ]);
    }

    /**
     * ค้นหาชื่อ/รหัสนักธุรกิจในผังผู้บริหาร 20 ชั้น — GET /mobile/member-tree/business/search?q=
     */
    public function businessSearch(Request $request): JsonResponse
    {
        $me = $this->me();
        if (! $me) {
            return $this->notMember();
        }

        return response()->json([
            'success' => true,
            'data' => $this->appCodes($this->management->searchDownline($me, $this->stringQuery($request, 'q', 60))),
        ]);
    }

    /**
     * ผู้บริโภคอัปเกรดตัวเองเป็นนักธุรกิจ — POST /mobile/member-tree/business/upgrade { referral_code?: string }
     *
     * idempotent: เป็นนักธุรกิจอยู่แล้ว = สำเร็จพร้อม status already_business (กดซ้ำ/สองเครื่องพร้อมกันไม่พัง)
     */
    public function upgrade(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'referral_code' => 'nullable|string|max:64',
        ], [
            'referral_code.string' => 'รหัสผู้แนะนำไม่ถูกต้อง',
            'referral_code.max' => 'รหัสผู้แนะนำยาวเกินไป',
        ]);
        if ($validator->fails()) {
            return $this->validationFailed($validator->errors()->first(), $validator->errors()->toArray());
        }

        $code = trim((string) $request->input('referral_code', ''));

        try {
            $result = $this->management->upgradeToBusiness(Auth::user(), $code !== '' ? $this->realCode($code) : null);
        } catch (ValidationException $e) {
            return $this->validationFailed(
                $this->appWording((string) collect($e->errors())->flatten()->first()),
                $e->errors()
            );
        }

        return response()->json([
            'success' => true,
            'message' => $this->appWording($result['message']),
            'data' => ['status' => $result['status']],
        ]);
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    private function me(): ?MlmMember
    {
        return MlmMember::where('user_id', Auth::id())->first();
    }

    private function notMember(): JsonResponse
    {
        return response()->json(['success' => false, 'code' => 'NOT_A_MEMBER', 'message' => 'บัญชีนี้ยังไม่มีผังสมาชิก'], 404);
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['success' => false, 'code' => 'NOT_FOUND', 'message' => 'ไม่พบสมาชิกนี้ในผังของคุณ'], 404);
    }

    /**
     * รหัสสมาชิกแบบที่แอปแสดง — ตัดคำนำหน้า "MLM" ออก (MLM3FA9C21B → 3FA9C21B) · รหัสแบบอื่นส่งตามเดิม
     */
    private function appCode(?string $code): ?string
    {
        if ($code === null || ! str_starts_with($code, self::CODE_PREFIX) || strlen($code) <= strlen(self::CODE_PREFIX)) {
            return $code;
        }

        return substr($code, strlen(self::CODE_PREFIX));
    }

    /**
     * รหัสที่แอปส่งกลับมา → member_code จริง
     *
     * ตรงกับรหัสในระบบอยู่แล้ว (รหัสเต็มที่ผู้ใช้พิมพ์เอง / รหัสแบบอื่น) = ใช้ตามนั้น
     * ไม่ตรง แต่เติม "MLM" แล้วตรง = รหัสที่แอปตัดคำนำหน้าไว้ ⇒ เติมกลับ · ไม่ตรงทั้งคู่ = ส่งตามเดิม (service ตอบไม่พบเอง)
     */
    private function realCode(string $code): string
    {
        $code = trim($code);
        if ($code === '' || MlmMember::where('member_code', $code)->exists()) {
            return $code;
        }

        $full = self::CODE_PREFIX.strtoupper($code);

        return MlmMember::where('member_code', $full)->exists() ? $full : $code;
    }

    /**
     * แปลงรหัสสมาชิกทุกตัวในข้อมูลที่จะส่งให้แอป (code / member_code / suggested_code และรายการรหัสใน path)
     */
    private function appCodes(mixed $data): mixed
    {
        if (! is_array($data)) {
            return $data;
        }

        foreach ($data as $key => $value) {
            if (in_array($key, ['code', 'member_code', 'suggested_code'], true) && (is_string($value) || $value === null)) {
                $data[$key] = $this->appCode($value);
            } elseif ($key === 'path' && is_array($value)) {
                $data[$key] = array_map(fn ($c) => is_string($c) ? $this->appCode($c) : $c, $value);
            } elseif (is_array($value)) {
                $data[$key] = $this->appCodes($value);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    private function validationFailed(string $message, array $errors): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => 'VALIDATION_ERROR',
            'message' => $message,
            'errors' => $errors,
        ], 422);
    }

    /**
     * อ่าน query เป็นข้อความเท่านั้น (?q[]=x ส่งมาเป็น array = ถือว่าว่าง ไม่ให้ระเบิด "Array to string")
     */
    private function stringQuery(Request $request, string $key, int $max): string
    {
        $raw = $request->query($key);

        return is_string($raw) ? trim(mb_substr($raw, 0, $max)) : '';
    }

    /**
     * [ชั้น => จำนวน] → [{level, count}] เรียงตามชั้น (JSON เป็น array ไม่ใช่ object ที่ key เป็นตัวเลข)
     *
     * @param  array<int, int>  $counts
     * @return array<int, array{level: int, count: int}>
     */
    private function levelList(array $counts): array
    {
        ksort($counts);
        $out = [];
        foreach ($counts as $level => $count) {
            $out[] = ['level' => (int) $level, 'count' => (int) $count];
        }

        return $out;
    }

    /**
     * ตัดเหลือเฉพาะฟิลด์ที่แอปใช้
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $fields
     * @return array<int, array<string, mixed>>
     */
    private function onlyFields(array $rows, array $fields): array
    {
        return array_values(array_map(fn (array $row) => Arr::only($row, $fields), $rows));
    }

    /**
     * ข้อความจาก service ใช้คำว่า "สายงาน" (คำในระบบหลังบ้าน/เว็บ) — ในแอปใช้คำกลาง "ผัง" แทน
     */
    private function appWording(string $message): string
    {
        return str_replace(['สมาชิกสายงาน', 'สายงาน'], ['สมาชิก', 'ผัง'], $message);
    }
}
