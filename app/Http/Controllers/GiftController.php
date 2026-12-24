<?php

namespace App\Http\Controllers;

use App\Exceptions\GiftException;
use App\Models\GiftSend;
use App\Models\Wallet;
use App\Services\Gifts\CosmeticService;
use App\Services\Gifts\GiftService;
use App\Services\NotificationService;
use App\Services\Pos\PosCurrentStaffService;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * 🎁 ทิป / สติ๊กเกอร์ของขวัญ — JSON ทั้งเว็บ (session + CSRF) และแอป (Sanctum ผ่าน Api\V1\GiftApiController)
 *
 * รูปแบบตอบ: {success, data} · ผิดพลาด {success:false, code, message} (GiftException::render)
 */
class GiftController extends Controller
{
    public function __construct(
        protected readonly GiftService $gifts,
        protected readonly CosmeticService $cosmetics,
    ) {}

    /**
     * แคตตาล็อกสติ๊กเกอร์ + ขีดจำกัด + ยอดกระเป๋าของผู้ใช้เอง
     */
    public function catalog(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->gifts->catalog($request->user())])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * ผู้ที่ทิปได้ในบริบทนี้ (ปุ่มบนหน้าออเดอร์/ไลฟ์)
     */
    public function targets(Request $request): JsonResponse
    {
        $contextType = (string) $request->query('context_type', '');
        $contextId = (int) $request->query('context_id', 0);

        return response()->json([
            'success' => true,
            'data' => ['targets' => $this->gifts->targets($request->user(), $contextType, $contextId)],
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * ส่งทิป/สติ๊กเกอร์ (idempotent ด้วย idempotency_key)
     */
    public function send(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'recipient_role' => 'required|string|in:'.implode(',', GiftSend::ROLES),
            'recipient_user_id' => 'nullable|integer|min:1',
            'context_type' => 'required|string|in:'.implode(',', GiftSend::CONTEXTS),
            'context_id' => 'required|integer|min:1',
            'gift_code' => 'nullable|string|max:40',
            'quantity' => 'nullable|integer|min:1|max:999',
            'tip_amount' => 'nullable|numeric|min:0|max:1000000',
            'message' => 'nullable|string|max:1000',
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            // 🔐 PIN กระเป๋าเงิน (ตรวจใน GiftService — ไม่เก็บ ไม่ log)
            'pin' => 'nullable|string|max:20',
        ], [
            'recipient_role.*' => 'ไม่พบผู้รับของขวัญนี้',
            'context_type.*' => 'ไม่พบรายการนี้',
            'context_id.*' => 'ไม่พบรายการนี้',
            'quantity.*' => 'จำนวนไม่ถูกต้อง',
            'tip_amount.*' => 'จำนวนเงินทิปไม่ถูกต้อง',
            'message.*' => 'ข้อความยาวเกินไป',
            'idempotency_key.*' => 'คำขอไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง',
            'pin.*' => 'PIN ไม่ถูกต้อง',
            '*' => 'ข้อมูลไม่ถูกต้อง',
        ]);

        if ($validator->fails()) {
            throw GiftException::make(GiftException::VALIDATION_ERROR, (string) $validator->errors()->first(), 422);
        }

        $user = $request->user();
        $send = $this->gifts->send($user, $validator->validated());

        return response()->json([
            'success' => true,
            'data' => [
                'gift' => $this->gifts->present($send->loadMissing(['sender:id,name', 'recipient:id,name']), (int) $user->id),
                'wallet_balance' => round((float) ($user->wallet()->value('balance') ?? 0), 2),
            ],
            'message' => 'ส่งของขวัญสำเร็จ',
        ], $send->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * ของขวัญที่ได้รับ (ไรเดอร์ / ร้าน / ผู้ไลฟ์)
     */
    public function received(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = in_array($request->query('role'), GiftSend::ROLES, true) ? (string) $request->query('role') : null;

        $page = GiftSend::receivedBy((int) $user->id)
            ->when($role, fn ($q) => $q->where('recipient_role', $role))
            ->with(['sender:id,name', 'recipient:id,name'])
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->pageResponse($page, (int) $user->id, $this->gifts->receivedTotals((int) $user->id, $role));
    }

    /**
     * ของขวัญที่ส่งไป
     */
    public function sent(Request $request): JsonResponse
    {
        $user = $request->user();

        $page = GiftSend::sentBy((int) $user->id)
            ->with(['sender:id,name', 'recipient:id,name'])
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->pageResponse($page, (int) $user->id, $this->gifts->sentTotals((int) $user->id));
    }

    // =====================================================================
    // 🏅 ตู้ของแต่งเกียรติยศ (ของที่คนอื่นมอบให้ — ซื้อให้ตัวเองไม่ได้)
    // =====================================================================

    /**
     * ของแต่งทั้งหมดในตู้ + ที่สวมอยู่
     */
    public function cosmetics(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->cosmetics->inventory($request->user())])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * สวมของ 1 ชิ้น
     */
    public function equip(Request $request, int $cosmetic): JsonResponse
    {
        $this->cosmetics->equip($request->user(), $cosmetic);

        return response()->json([
            'success' => true,
            'data' => $this->cosmetics->inventory($request->user()),
            'message' => 'สวมแล้ว',
        ]);
    }

    /**
     * ถอดของ 1 ชิ้น
     */
    public function unequip(Request $request, int $cosmetic): JsonResponse
    {
        $this->cosmetics->unequip($request->user(), $cosmetic);

        return response()->json([
            'success' => true,
            'data' => $this->cosmetics->inventory($request->user()),
            'message' => 'ถอดแล้ว',
        ]);
    }

    /**
     * หน้าเว็บ "ตู้ของขวัญ / ของแต่ง"
     */
    public function wardrobePage(Request $request): View
    {
        return view('gifts.wardrobe', [
            'pageTitle' => 'ตู้ของขวัญ / ของแต่ง',
            'inventory' => $this->cosmetics->inventory($request->user()),
            'user' => $request->user(),
        ]);
    }

    /**
     * 🔐 ตั้ง PIN กระเป๋าเงินครั้งแรก (เว็บยังไม่มีหน้าตั้ง PIN — ใช้จากแผ่นส่งของขวัญ)
     *
     * ตั้งได้เฉพาะกระเป๋าที่ยังไม่มี PIN · เปลี่ยน PIN ต้องใช้แอป (ต้องยืนยัน PIN เดิม)
     * กติกาเดียวกับ POST /api/v1/wallet/pin (6 หลัก · ห้ามเลขเรียง/ซ้ำ)
     */
    public function setPin(Request $request, WalletService $wallets): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'pin' => ['required', 'string', 'regex:/^\d{6}$/', 'confirmed'],
        ], [
            'pin.required' => 'กรุณากรอก PIN',
            'pin.regex' => 'PIN ต้องเป็นตัวเลข 6 หลัก',
            'pin.confirmed' => 'PIN ยืนยันไม่ตรงกัน',
        ]);
        if ($validator->fails()) {
            throw GiftException::make(GiftException::VALIDATION_ERROR, (string) $validator->errors()->first(), 422);
        }

        $pin = (string) $request->input('pin');
        if (preg_match('/^(\d)\1{5}$/', $pin) || in_array($pin, ['123456', '654321', '012345', '543210'], true)) {
            throw GiftException::make('PIN_TOO_WEAK', 'PIN ง่ายเกินไป กรุณาตั้ง PIN ที่คาดเดายากกว่านี้', 422);
        }

        $user = $request->user();
        /** @var Wallet $wallet */
        $wallet = $wallets->getOrCreateWallet($user);
        if (! $wallet->isActive()) {
            throw GiftException::make(GiftException::WALLET_LOCKED, 'กระเป๋าเงินถูกล็อกชั่วคราว กรุณาลองใหม่ภายหลัง', 403);
        }
        if ($wallet->hasPIN()) {
            throw GiftException::make('PIN_ALREADY_SET', 'คุณตั้ง PIN ไว้แล้ว — เปลี่ยน PIN ได้ที่แอป (หน้าถอนเงิน)', 409);
        }

        // เครื่องขายหน้าร้านที่ล็อกอินบัญชีเจ้าของไว้ ยังใช้ PIN นี้ยืนยันคืนเงิน/หยิบเงินแทนเจ้าของไม่ได้ทันที
        // (บันทึกก่อนตั้ง: บันทึกไม่ได้ = ไม่ตั้ง PIN)
        app(PosCurrentStaffService::class)->rememberWebPin($wallet);
        $wallet->setPIN($pin);
        $wallet->resetFailedAttempts();

        try {
            app(NotificationService::class)->create($user, 'security', '🔐 ตั้ง PIN กระเป๋าเงินแล้ว',
                'PIN กระเป๋าเงินของคุณถูกตั้งเมื่อ '.now()->format('d/m/Y H:i').' ถ้าไม่ใช่คุณ กรุณาติดต่อทีมงานทันที', ['type' => 'security']);
        } catch (\Throwable $e) {
            Log::warning('Gift setPin notify failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }

        return response()->json(['success' => true, 'data' => ['has_pin' => true], 'message' => 'ตั้ง PIN สำเร็จ']);
    }

    protected function perPage(Request $request): int
    {
        return max(1, min(50, (int) $request->query('per_page', 20)));
    }

    /**
     * @param  \Illuminate\Pagination\LengthAwarePaginator  $page
     * @param  array{count: int, amount: float}  $totals
     */
    protected function pageResponse($page, int $viewerId, array $totals): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'items' => collect($page->items())->map(fn (GiftSend $send) => $this->gifts->present($send, $viewerId))->values()->all(),
                'totals' => $totals,
                'meta' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'total' => $page->total(),
                ],
            ],
        ])->header('Cache-Control', 'no-store, private');
    }
}
