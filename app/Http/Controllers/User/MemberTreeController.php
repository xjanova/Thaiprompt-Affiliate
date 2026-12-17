<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\MlmMember;
use App\Services\ConsumerTreeReadService;
use App\Services\ManagementTreeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * API อ่านอย่างเดียวของหน้าผังสมาชิก (ผังผู้บริโภค PV + หน้าทีมของฉัน)
 *
 * ทุก endpoint อ่านเฉพาะสายของผู้ใช้ที่ล็อกอิน — รหัสสมาชิกที่ส่งมาต้องอยู่ใต้ตัวเองเท่านั้น
 * ไม่ส่งอีเมล/เบอร์/รายได้ของสมาชิกคนอื่น
 */
class MemberTreeController extends Controller
{
    public function __construct(private readonly ConsumerTreeReadService $consumer) {}

    /**
     * ลูกทีมตรงของสมาชิกในผังผู้บริโภค (คอลัมน์ไล่ชั้น)
     */
    public function consumerChildren(Request $request): JsonResponse
    {
        $me = $this->me();
        if (! $me) {
            return $this->notMember();
        }

        $code = $request->filled('code') ? (string) $request->query('code') : null;
        $data = $this->consumer->children($me, $code);

        if ($data === null) {
            return response()->json(['success' => false, 'message' => 'ไม่พบสมาชิกนี้ในผังผู้บริโภคของคุณ'], 404);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * ค้นหาชื่อ/รหัสในผังผู้บริโภค 5 ชั้น
     */
    public function consumerSearch(Request $request): JsonResponse
    {
        $me = $this->me();
        if (! $me) {
            return $this->notMember();
        }

        $q = mb_substr((string) $request->query('q', ''), 0, 60);

        return response()->json(['success' => true, 'data' => $this->consumer->search($me, $q)]);
    }

    /**
     * เส้นทางสายงานของสมาชิกในทีมทั้งสองผัง (หน้าทีมของฉัน)
     *
     * - ผังผู้บริโภค: ตามตำแหน่งในผัง PV (unilevel) นับทุกคน
     * - ผังผู้บริหาร: ตามผู้แนะนำตัวจริง นับชั้นเฉพาะนักธุรกิจ (ข้ามผู้บริโภค)
     */
    public function teamPath(string $code): JsonResponse
    {
        $me = $this->me();
        if (! $me) {
            return $this->notMember();
        }

        $target = MlmMember::with('user:id,name')->where('member_code', $code)->first();
        $consumerPath = $target ? $this->consumer->pathTo($me, $target) : null;

        if (! $target || $consumerPath === null) {
            return response()->json(['success' => false, 'message' => 'ไม่พบสมาชิกนี้ในทีมของคุณ'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'target' => [
                    'code' => $target->member_code,
                    'name' => $target->user?->name ?? '-',
                    'type' => ($target->getAttribute('member_type') ?? 'consumer') === 'business' ? 'business' : 'consumer',
                ],
                'consumer' => $consumerPath,
                'management' => $this->managementPath($me, $target),
            ],
        ]);
    }

    /**
     * เส้นทางในผังผู้บริหาร — ใช้ตัวไล่สายเดียวกับตอนแบ่งค่า GP จริง (ManagementTreeService::uplineChain)
     *
     * level = ออเดอร์ของคนนี้จ่ายค่าบริหารให้ฉันเป็น "ชั้นที่เท่าไร" (null = ฉันไม่อยู่ในสายนั้น)
     * nodes = เส้นทางจริงที่เงินไหลจากเป้าหมายขึ้นมาหาฉัน (ฉัน → เป้าหมาย)
     *   - นักธุรกิจ = ตามแม่ในผังผู้บริหาร (management_sponsor_id) ชุดเดียวกับตอนจ่าย จึงตรงกับ level เสมอ
     *   - ผู้บริโภคที่ "ข้าม" = เฉพาะช่วงล่างสุด จากเป้าหมาย (ผู้บริโภค) ขึ้นไปถึงนักธุรกิจชั้น 1 ตามผู้แนะนำตัวจริง
     *
     * @return array{me_business: bool, target_business: bool, in_tree: bool, level: ?int, nodes: array<int, array>}
     */
    private function managementPath(MlmMember $me, MlmMember $target): array
    {
        $tree = app(ManagementTreeService::class);
        $meBusiness = $me->isBusiness();
        $chain = $meBusiness ? $tree->uplineChain($target) : [];

        $level = null;
        foreach ($chain as $lv => $upline) {
            if ((int) $upline->id === (int) $me->id) {
                $level = (int) $lv;
                break;
            }
        }

        $nodes = [];
        if ($level !== null) {
            $node = fn (MlmMember $m, ?int $mgmtLevel) => [
                'code' => $m->member_code,
                'name' => $m->user?->name ?? '-',
                'type' => $m->isBusiness() ? 'business' : 'consumer',
                'skipped' => $mgmtLevel === null,
                'mgmt_level' => $mgmtLevel,
            ];

            // นักธุรกิจระหว่างฉันกับเป้าหมาย — ชั้นนับจากฉันลงไป (ลูกตรงของฉัน = 1)
            // uplineChain โหลดมาแค่บางคอลัมน์ → ดึงแถวเต็ม + ชื่อทีเดียว
            $full = MlmMember::with('user:id,name')
                ->whereIn('id', array_map(fn ($m) => (int) $m->id, array_slice($chain, 0, $level, true)))
                ->get()
                ->keyBy('id');
            for ($lv = $level - 1; $lv >= 1; $lv--) {
                $nodes[] = $node($full[(int) $chain[$lv]->id] ?? $chain[$lv], $level - $lv);
            }

            if ($target->isBusiness()) {
                $nodes[] = $node($target, $level);
            } else {
                // ผู้บริโภคระหว่างเป้าหมายกับนักธุรกิจชั้น 1 (ไม่นับชั้น) — ไล่ตามผู้แนะนำตัวจริง
                $firstId = (int) $chain[1]->id;
                $skipped = [];
                $seen = [];
                $cur = $target;
                for ($hop = 0; $cur && $hop < ManagementTreeService::REFERRER_WALK_LIMIT; $hop++) {
                    if ((int) $cur->id === $firstId || isset($seen[$cur->id])) {
                        break;
                    }
                    $seen[$cur->id] = true;
                    $skipped[] = $node($cur, null);
                    $nextId = $tree->referrerIdOf($cur);
                    $cur = $nextId ? MlmMember::with('user:id,name')->find($nextId) : null;
                }
                array_push($nodes, ...array_reverse($skipped));
            }
        }

        return [
            'me_business' => $meBusiness,
            'target_business' => $target->isBusiness(),
            'in_tree' => $level !== null,
            'level' => $level,
            'nodes' => $nodes,
        ];
    }

    private function me(): ?MlmMember
    {
        return Auth::user()?->mlmMembers()->first();
    }

    private function notMember(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'คุณยังไม่ได้เป็นสมาชิก'], 404);
    }
}
