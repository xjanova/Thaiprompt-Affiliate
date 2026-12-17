<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\MlmMember;
use App\Services\ConsumerTreeReadService;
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
                'management' => $this->managementPath($me, $consumerPath),
            ],
        ]);
    }

    /**
     * เส้นทางในผังผู้บริหาร: เดินตามคนเดียวกันในเส้นทาง แต่นับชั้นเฉพาะนักธุรกิจ
     * ผู้บริโภคในระหว่างทางแสดงเป็น "ข้าม"
     *
     * ⚠️ แสดงผลจากเส้นทางผังผู้บริโภค (ผู้แนะนำ ≈ ตำแหน่งในผัง) — ถ้าเป้าหมายไม่ใช่นักธุรกิจ = ไม่อยู่ในผังผู้บริหาร
     *
     * @param  array<int, array{code:string,name:string,type:string,level:int}>  $path
     * @return array{in_tree: bool, level: ?int, nodes: array}
     */
    private function managementPath(MlmMember $me, array $path): array
    {
        $level = 0;
        $nodes = [];
        foreach ($path as $node) {
            if ($node['type'] === 'business') {
                $level++;
                $nodes[] = $node + ['skipped' => false, 'mgmt_level' => $level];
            } else {
                $nodes[] = $node + ['skipped' => true, 'mgmt_level' => null];
            }
        }
        $last = end($path) ?: null;
        $inTree = $last !== null && $last['type'] === 'business';

        return [
            'me_business' => ($me->getAttribute('member_type') ?? 'consumer') === 'business',
            'in_tree' => $inTree,
            'level' => $inTree ? $level : null,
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
