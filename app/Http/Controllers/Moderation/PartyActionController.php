<?php

namespace App\Http\Controllers\Moderation;

use App\Http\Controllers\Controller;
use App\Models\PartyBlock;
use App\Models\PartyReport;
use App\Models\User;
use App\Services\Moderation\ModerationException;
use App\Services\Moderation\PartyBlockService;
use App\Services\Moderation\PartyCatalog;
use App\Services\Moderation\PartyModerationService;
use App\Services\Moderation\PartyReputationService;
use App\Services\Moderation\PartyResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * บล็อก / รายงาน / คะแนนความน่าไว้ใจ ข้ามฝ่าย (ผู้ซื้อ · ร้าน · ไรเดอร์) — JSON ล้วน
 *
 * ใช้ร่วมกันสองทาง:
 *   - แอป (Sanctum)  : /api/v1/moderation/*  (api.v1.moderation.*)
 *   - เว็บ (session) : /user/moderation/*    (user.moderation.*) — คอมโพเนนต์ <x-moderation.party-actions>
 *
 * รูปแบบตอบ: {success, message, data} · ผิดพลาด {success:false, code, message, data:null}
 */
class PartyActionController extends Controller
{
    public function __construct(
        private readonly PartyBlockService $blocks,
        private readonly PartyModerationService $moderation,
        private readonly PartyReputationService $reputation,
        private readonly PartyResolver $resolver,
    ) {}

    /**
     * หมวดรายงานของบทบาทผู้ถูกรายงาน (GET categories/{role})
     */
    public function categories(string $role): JsonResponse
    {
        if (! PartyCatalog::isRole($role)) {
            return $this->error(ModerationException::INVALID_ROLE, 'บทบาทไม่ถูกต้อง', 422);
        }

        return $this->ok([
            'role' => $role,
            'role_label' => PartyCatalog::roleLabel($role),
            'categories' => PartyCatalog::categoriesFor($role),
        ], 'ดึงหัวข้อรายงานสำเร็จ');
    }

    /**
     * คะแนนความน่าไว้ใจ (GET reputation/{role}/{userId}) — เห็นแค่ "โดนเรื่องอะไร กี่ครั้ง" ไม่เห็นผู้รายงาน
     */
    public function reputation(string $role, int $userId): JsonResponse
    {
        if (! PartyCatalog::isRole($role)) {
            return $this->error(ModerationException::INVALID_ROLE, 'บทบาทไม่ถูกต้อง', 422);
        }

        return $this->ok(
            ['user_id' => $userId, 'role' => $role] + $this->reputation->summaryFor($userId, $role),
            'ดึงคะแนนสำเร็จ'
        );
    }

    /**
     * ฝ่ายอื่นในธุรกรรมนี้ + สถานะบล็อก/รายงานของฉัน + คะแนน (GET parties/{source}/{id})
     * แอป/เว็บใช้แสดงปุ่มรายงาน/บล็อกในหน้าออเดอร์และหน้างาน
     */
    public function parties(Request $request, string $source, int $id): JsonResponse
    {
        $user = $request->user();
        $model = $this->resolver->loadSource($source, $id);
        if (! $model) {
            return $this->error(ModerationException::INVALID_SOURCE, 'ไม่พบออเดอร์หรืองานที่อ้างถึง', 404);
        }

        $all = $this->resolver->partiesFor($model);
        $myRoles = array_values(array_map(fn ($p) => $p['role'], array_filter($all, fn ($p) => $p['user_id'] === (int) $user->id)));
        if ($myRoles === []) {
            return $this->error(ModerationException::NOT_A_PARTY, 'คุณไม่ได้อยู่ในออเดอร์/งานนี้', 403);
        }

        $others = array_values(array_filter($all, fn ($p) => $p['user_id'] !== (int) $user->id));
        $sourceClass = $model->getMorphClass();

        $myBlocks = PartyBlock::where('blocker_user_id', $user->id)->get(['blocker_role', 'blocked_user_id', 'blocked_role']);
        $myReports = PartyReport::where('reporter_user_id', $user->id)
            ->where('source_type', $sourceClass)->where('source_id', $model->getKey())
            ->get(['reporter_role', 'target_user_id', 'target_role', 'status']);

        $out = [];
        foreach (collect($others)->groupBy('role') as $role => $group) {
            $ids = $group->pluck('user_id')->all();
            $names = $this->resolver->displayNames($ids, (string) $role);
            $reps = $this->reputation->summariesFor($ids, (string) $role);

            foreach ($ids as $targetId) {
                $report = $myReports->first(fn ($r) => (int) $r->target_user_id === (int) $targetId && $r->target_role === $role);
                $out[] = [
                    'user_id' => (int) $targetId,
                    'role' => (string) $role,
                    'role_label' => PartyCatalog::roleLabel((string) $role),
                    'name' => $names[$targetId] ?? PartyCatalog::roleLabel((string) $role),
                    'blocked_by_me' => $myBlocks->contains(fn ($b) => (int) $b->blocked_user_id === (int) $targetId && $b->blocked_role === $role && in_array($b->blocker_role, $myRoles, true)),
                    'reported_by_me' => $report !== null,
                    'my_report_status' => $report?->status,
                    'reputation' => $reps[$targetId] ?? $this->reputation->summaryFor((int) $targetId, (string) $role),
                ];
            }
        }

        return $this->ok([
            'source_type' => PartyCatalog::sourceAlias($sourceClass),
            'source_id' => (int) $model->getKey(),
            'my_roles' => $myRoles,
            'parties' => $out,
        ], 'ดึงข้อมูลสำเร็จ');
    }

    /**
     * ส่งรายงาน (POST reports)
     */
    public function storeReport(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reporter_role' => ['nullable', Rule::in(PartyCatalog::ROLES)],
            'target_user_id' => ['required', 'integer', 'min:1'],
            'target_role' => ['required', Rule::in(PartyCatalog::ROLES)],
            'category' => ['required', 'string', 'max:40'],
            'detail' => ['nullable', 'string', 'max:'.PartyModerationService::MAX_DETAIL_LENGTH],
            'source_type' => ['required', Rule::in(array_keys(PartyCatalog::SOURCE_ALIASES))],
            'source_id' => ['required', 'integer', 'min:1'],
            'evidence' => ['nullable', 'array', 'max:'.PartyModerationService::MAX_EVIDENCE_ITEMS],
            'evidence.*' => ['nullable', 'string', 'max:500'],
            'also_block' => ['nullable', 'boolean'],
        ], [
            'target_user_id.required' => 'ไม่พบผู้ที่ต้องการรายงาน',
            'target_role.required' => 'ไม่พบบทบาทของผู้ที่ต้องการรายงาน',
            'target_role.in' => 'บทบาทไม่ถูกต้อง',
            'reporter_role.in' => 'บทบาทไม่ถูกต้อง',
            'category.required' => 'กรุณาเลือกหัวข้อที่ต้องการรายงาน',
            'detail.max' => 'รายละเอียดยาวเกินไป (ไม่เกิน '.PartyModerationService::MAX_DETAIL_LENGTH.' ตัวอักษร)',
            'source_type.required' => 'ไม่พบออเดอร์หรืองานที่อ้างถึง',
            'source_type.in' => 'ประเภทออเดอร์ไม่ถูกต้อง',
            'source_id.required' => 'ไม่พบออเดอร์หรืองานที่อ้างถึง',
            'evidence.max' => 'แนบหลักฐานได้ไม่เกิน '.PartyModerationService::MAX_EVIDENCE_ITEMS.' รายการ',
        ]);

        if ($validator->fails()) {
            return $this->error('VALIDATION_ERROR', $validator->errors()->first(), 422);
        }

        return $this->guard(function () use ($request) {
            $user = $request->user();
            $sourceType = (string) $request->input('source_type');
            $sourceId = (int) $request->input('source_id');
            $reporterRole = $request->input('reporter_role') ?: $this->inferMyRole($user, $sourceType, $sourceId);

            $report = $this->moderation->report(
                $user,
                (string) $reporterRole,
                (int) $request->input('target_user_id'),
                (string) $request->input('target_role'),
                (string) $request->input('category'),
                $request->input('detail'),
                $sourceType,
                $sourceId,
                (array) $request->input('evidence', []),
                $request->boolean('also_block'),
            );

            return $this->ok($this->reportPayload($report, true), 'ส่งรายงานแล้ว ทีมงานจะตรวจสอบโดยเร็ว', 201);
        }, 'report');
    }

    /**
     * รายงานของฉัน (GET reports) — ?scope=against_me ดูรายงานที่ฉันโดน (ไม่เปิดเผยผู้รายงาน)
     */
    public function myReports(Request $request): JsonResponse
    {
        $user = $request->user();
        $againstMe = $request->query('scope') === 'against_me';

        $paginator = PartyReport::query()
            ->where($againstMe ? 'target_user_id' : 'reporter_user_id', $user->id)
            ->when($againstMe, fn ($q) => $q->whereIn('status', PartyCatalog::COUNTED_STATUSES))
            ->latest('id')
            ->paginate(min(50, max(5, (int) $request->query('per_page', 20))));

        $items = collect($paginator->items());
        $names = [];
        if (! $againstMe) {
            foreach ($items->groupBy('target_role') as $role => $group) {
                $names[$role] = $this->resolver->displayNames($group->pluck('target_user_id')->all(), (string) $role);
            }
        }

        return $this->ok([
            'scope' => $againstMe ? 'against_me' : 'mine',
            'reports' => $items->map(function (PartyReport $r) use ($againstMe, $names) {
                $row = $this->reportPayload($r, ! $againstMe);
                if (! $againstMe) {
                    $row['target_name'] = $names[$r->target_role][$r->target_user_id] ?? PartyCatalog::roleLabel($r->target_role);
                }

                return $row;
            })->values()->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ], 'ดึงรายงานสำเร็จ');
    }

    /**
     * บล็อก (POST blocks)
     */
    public function storeBlock(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'actor_role' => ['nullable', Rule::in(PartyCatalog::ROLES)],
            'target_user_id' => ['required', 'integer', 'min:1'],
            'target_role' => ['required', Rule::in(PartyCatalog::ROLES)],
            'reason' => ['nullable', 'string', 'max:500'],
            'source_type' => ['nullable', 'required_with:source_id', Rule::in(array_keys(PartyCatalog::SOURCE_ALIASES))],
            'source_id' => ['nullable', 'required_with:source_type', 'integer', 'min:1'],
        ], [
            'target_user_id.required' => 'ไม่พบผู้ที่ต้องการบล็อก',
            'target_role.required' => 'ไม่พบบทบาทของผู้ที่ต้องการบล็อก',
            'target_role.in' => 'บทบาทไม่ถูกต้อง',
            'actor_role.in' => 'บทบาทไม่ถูกต้อง',
            'reason.max' => 'เหตุผลยาวเกินไป (ไม่เกิน 500 ตัวอักษร)',
            'source_type.in' => 'ประเภทออเดอร์ไม่ถูกต้อง',
            'source_type.required_with' => 'ข้อมูลออเดอร์ไม่ครบ',
            'source_id.required_with' => 'ข้อมูลออเดอร์ไม่ครบ',
        ]);

        if ($validator->fails()) {
            return $this->error('VALIDATION_ERROR', $validator->errors()->first(), 422);
        }

        return $this->guard(function () use ($request) {
            $user = $request->user();
            $source = null;
            if ($request->filled('source_type')) {
                $source = $this->resolver->loadSource((string) $request->input('source_type'), (int) $request->input('source_id'));
                if (! $source) {
                    throw ModerationException::make(ModerationException::INVALID_SOURCE, 'ไม่พบออเดอร์หรืองานที่อ้างถึง', 404);
                }
            }

            $actorRole = $request->input('actor_role')
                ?: ($source ? $this->inferMyRole($user, (string) $request->input('source_type'), (int) $request->input('source_id')) : PartyCatalog::ROLE_BUYER);

            $block = $this->blocks->block(
                $user,
                (string) $actorRole,
                (int) $request->input('target_user_id'),
                (string) $request->input('target_role'),
                $request->input('reason'),
                $source,
            );

            return $this->ok([
                'id' => (int) $block->id,
                'my_role' => $block->blocker_role,
                'target_user_id' => (int) $block->blocked_user_id,
                'target_role' => $block->blocked_role,
                'blocked' => true,
            ], 'บล็อกแล้ว คุณจะไม่ถูกจับคู่กับคนนี้อีก');
        }, 'block');
    }

    /**
     * ปลดบล็อก (DELETE blocks) — ระบุเป้าหมายใน body หรือ query
     */
    public function destroyBlock(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'actor_role' => ['nullable', Rule::in(PartyCatalog::ROLES)],
            'target_user_id' => ['required', 'integer', 'min:1'],
            'target_role' => ['required', Rule::in(PartyCatalog::ROLES)],
        ], [
            'target_user_id.required' => 'ไม่พบผู้ที่ต้องการปลดบล็อก',
            'target_role.required' => 'ไม่พบบทบาทของผู้ที่ต้องการปลดบล็อก',
            'target_role.in' => 'บทบาทไม่ถูกต้อง',
            'actor_role.in' => 'บทบาทไม่ถูกต้อง',
        ]);

        if ($validator->fails()) {
            return $this->error('VALIDATION_ERROR', $validator->errors()->first(), 422);
        }

        return $this->guard(function () use ($request) {
            $user = $request->user();
            $targetId = (int) $request->input('target_user_id');
            $targetRole = (string) $request->input('target_role');

            // ไม่ระบุบทบาทของฉัน → ปลดทุกบทบาทที่ฉันบล็อกคนนี้ไว้
            $roles = $request->filled('actor_role') ? [(string) $request->input('actor_role')] : PartyCatalog::ROLES;
            $removed = false;
            foreach ($roles as $role) {
                $removed = $this->blocks->unblock($user, $role, $targetId, $targetRole) || $removed;
            }

            return $this->ok(['removed' => $removed, 'blocked' => false], $removed ? 'ปลดบล็อกแล้ว' : 'ไม่ได้บล็อกคนนี้ไว้');
        }, 'unblock');
    }

    /**
     * รายชื่อที่ฉันบล็อก (GET blocks?role=)
     */
    public function myBlocks(Request $request): JsonResponse
    {
        $role = $request->query('role');
        $role = PartyCatalog::isRole($role) ? $role : null;

        return $this->ok(['blocks' => $this->blocks->listFor($request->user(), $role)], 'ดึงรายชื่อที่บล็อกสำเร็จ');
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * บทบาทของฉันในธุรกรรมนี้ (ถ้ามีหลายบทบาท ใช้ลำดับ ไรเดอร์ → ร้าน → ผู้ซื้อ)
     *
     * @throws ModerationException
     */
    private function inferMyRole(User $user, string $sourceType, int $sourceId): string
    {
        $source = $this->resolver->loadSource($sourceType, $sourceId);
        if (! $source) {
            throw ModerationException::make(ModerationException::INVALID_SOURCE, 'ไม่พบออเดอร์หรืองานที่อ้างถึง', 404);
        }

        $mine = array_map(fn ($p) => $p['role'], array_filter($this->resolver->partiesFor($source), fn ($p) => $p['user_id'] === (int) $user->id));
        foreach ([PartyCatalog::ROLE_RIDER, PartyCatalog::ROLE_STORE, PartyCatalog::ROLE_BUYER] as $role) {
            if (in_array($role, $mine, true)) {
                return $role;
            }
        }

        throw ModerationException::make(ModerationException::NOT_A_PARTY, 'คุณไม่ได้อยู่ในออเดอร์/งานนี้', 403);
    }

    /**
     * ข้อมูลรายงานสำหรับตอบกลับ ($withTarget = ใส่ข้อมูลผู้ถูกรายงาน · ไม่ใส่ผู้รายงานเลย)
     *
     * @return array<string, mixed>
     */
    private function reportPayload(PartyReport $r, bool $withTarget): array
    {
        $row = [
            'id' => (int) $r->id,
            'category' => $r->category,
            'category_label' => $r->category_label,
            'status' => $r->status,
            'status_label' => $r->status_label,
            'penalty_points' => in_array($r->status, PartyCatalog::COUNTED_STATUSES, true) ? (int) $r->penalty_points : 0,
            'source_type' => $r->source_alias,
            'source_id' => (int) $r->source_id,
            'created_at' => $r->created_at?->toIso8601String(),
            'resolved_at' => $r->resolved_at?->toIso8601String(),
        ];

        if ($withTarget) {
            $row += [
                'detail' => $r->detail,
                'my_role' => $r->reporter_role,
                'target_user_id' => (int) $r->target_user_id,
                'target_role' => $r->target_role,
                'target_role_label' => PartyCatalog::roleLabel($r->target_role),
            ];
        } else {
            $row['my_role'] = $r->target_role;
        }

        return $row;
    }

    /**
     * ครอบ action: ModerationException → JSON มาตรฐาน · error อื่น → ข้อความกลาง (ไม่หลุดข้อความดิบ)
     *
     * @param  callable(): JsonResponse  $callback
     */
    private function guard(callable $callback, string $action): JsonResponse
    {
        try {
            return $callback();
        } catch (ModerationException $e) {
            return $e->toJsonResponse();
        } catch (\Throwable $e) {
            Log::error('Moderation API failed', ['action' => $action, 'user_id' => auth()->id(), 'error' => $e->getMessage()]);

            return $this->error('SERVER_ERROR', 'ระบบขัดข้องชั่วคราว กรุณาลองใหม่อีกครั้ง', 500);
        }
    }

    private function ok(mixed $data, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'code' => $code, 'message' => $message, 'data' => null], $status);
    }
}
