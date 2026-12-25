<?php

namespace App\Http\Controllers\Api\Chatbot;

use App\Http\Controllers\Controller;
use App\Models\AiBotProfile;
use App\Models\AiBotRental;
use App\Models\OwnerEarning;
use App\Services\RentalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Marketplace Controller
 *
 * ตลาดซื้อขายและเช่าบอท
 */
class MarketplaceController extends Controller
{
    /**
     * ข้อมูลบอทที่สมาชิกคนอื่นเห็นได้ (ชุดเดียวกับที่หน้าเว็บตลาดบอทแสดง)
     *
     * เพิ่มคอลัมน์ใหม่ในตารางแล้วจะไม่ออกไปเอง ต้องเพิ่มชื่อที่นี่ก่อน
     */
    private const PUBLIC_BOT_FIELDS = [
        'id', 'name', 'display_name', 'description', 'enable_knowledge_base', 'enable_web_search', 'is_rentable',
        'rental_price_per_month', 'rental_price_per_message', 'created_at', 'active_rentals_count', 'owner', 'provider', 'model',
    ];

    /**
     * Get all bots available in marketplace
     */
    public function index(Request $request)
    {
        $query = AiBotProfile::public()
            ->rentable()
            ->with(['owner', 'provider', 'model']);

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Filter by category (if needed)
        if ($request->filled('category')) {
            // Add category filtering logic
        }

        // Filter by price range
        if ($request->filled('min_price')) {
            $query->where('rental_price_per_month', '>=', $request->min_price);
        }

        if ($request->filled('max_price')) {
            $query->where('rental_price_per_month', '<=', $request->max_price);
        }

        // Sort
        // เรียงได้เฉพาะค่าที่อยู่ในรายการที่ส่งออก
        $sortBy = in_array($request->get('sort_by'), ['popular', 'price', 'name'], true) ? $request->get('sort_by') : 'created_at';
        $sortOrder = $request->get('sort_order', 'desc');

        if ($sortBy === 'popular') {
            // Sort by active rentals count
            $query->withCount('activeRentals')
                ->orderBy('active_rentals_count', 'desc');
        } elseif ($sortBy === 'price') {
            $query->orderBy('rental_price_per_month', $sortOrder);
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

        // 🪙 เพิ่มราคาเป็นเหรียญ TPIX ต่อท้ายข้อมูลบอทเดิม (คีย์เดิมไม่เปลี่ยน)
        $bots = $query->paginate(12)->through(fn (AiBotProfile $bot) => array_merge($this->publicBot($bot)->toArray(), $this->botTpix($bot)));

        return response()->json([
            'success' => true,
            'data' => $bots,
        ]);
    }

    /**
     * Get bot details for marketplace
     */
    public function show($id)
    {
        $bot = AiBotProfile::public()
            ->rentable()
            ->with(['owner', 'provider', 'model'])
            ->withCount('activeRentals')
            ->findOrFail($id);

        // Get sample conversations or reviews (if implemented)

        return response()->json([
            'success' => true,
            'data' => [
                'bot' => array_merge($this->publicBot($bot)->toArray(), $this->botTpix($bot)),
                'stats' => [
                    'active_rentals' => $bot->active_rentals_count,
                    'total_conversations' => $bot->conversations()->count(),
                ],
            ],
        ]);
    }

    /**
     * Rent a bot
     */
    public function rent(): JsonResponse
    {
        return $this->rentalClosed();
    }

    /**
     * Get my rentals (as renter)
     *
     * ดึงรายการเช่าของผู้ใช้ (ในฐานะผู้เช่า)
     */
    public function myRentals()
    {
        $user = Auth::user();

        // ดึงการเช่าพร้อม botProfile และ owner ผ่าน botProfile
        $rentals = AiBotRental::where('renter_id', $user->id)
            ->with(['botProfile.owner'])
            ->latest()
            ->paginate(20);
        foreach ($rentals as $rental) {
            // บอทที่ถูกลบแล้วไม่มีข้อมูลให้จำกัด
            if ($rental->botProfile) {
                $this->publicBot($rental->botProfile);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $rentals,
        ]);
    }

    /**
     * Get my earnings (as owner)
     *
     * ดึงรายได้จากการให้เช่าบอท (ในฐานะเจ้าของบอท)
     * ค้นหาผ่าน botProfile ที่ผู้ใช้เป็นเจ้าของ
     */
    public function myEarnings()
    {
        $user = Auth::user();

        // ดึง bot_profile_ids ที่ผู้ใช้เป็นเจ้าของ
        $ownedBotIds = AiBotProfile::where('owner_id', $user->id)->pluck('id');

        // ดึงการเช่าที่เป็นบอทของผู้ใช้
        $rentals = AiBotRental::whereIn('bot_profile_id', $ownedBotIds)
            ->with(['botProfile', 'renter'])
            ->latest()
            ->paginate(20);
        foreach ($rentals as $rental) {
            $rental->renter?->setVisible(['name']);
        }

        // คำนวณสถิติรายได้จาก OwnerEarning model
        $stats = [
            'total_rentals' => AiBotRental::whereIn('bot_profile_id', $ownedBotIds)->count(),
            'active_rentals' => AiBotRental::whereIn('bot_profile_id', $ownedBotIds)->active()->count(),
            'total_earnings' => OwnerEarning::where('owner_id', $user->id)->sum('net_amount'),
            'this_month_earnings' => OwnerEarning::where('owner_id', $user->id)
                ->where('earning_month', now()->format('Y-m'))
                ->sum('net_amount'),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'rentals' => $rentals,
                'stats' => $stats,
            ],
        ]);
    }

    /**
     * Cancel rental
     */
    public function cancelRental($rentalId)
    {
        $user = Auth::user();

        $rental = AiBotRental::where('renter_id', $user->id)
            ->findOrFail($rentalId);

        $rental->cancel();

        return response()->json([
            'success' => true,
            'message' => 'ยกเลิกการเช่าสำเร็จ',
        ]);
    }

    /**
     * Renew rental
     */
    public function renewRental(): JsonResponse
    {
        return $this->rentalClosed();
    }

    /**
     * ปิดการเช่าและต่ออายุบอทไว้ก่อน (เจ้าของสั่ง 2026-12-25)
     */
    private function rentalClosed(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => 'BOT_RENTAL_CLOSED',
            'message' => RentalService::CLOSED_MESSAGE,
        ], 403);
    }

    /**
     * จำกัดบอทและข้อมูลที่ผูกอยู่ให้เหลือเฉพาะที่สมาชิกคนอื่นเห็นได้
     */
    private function publicBot(AiBotProfile $bot): AiBotProfile
    {
        foreach (['owner' => ['name'], 'provider' => ['id', 'name', 'display_name'], 'model' => ['id', 'model_identifier', 'display_name']] as $relation => $fields) {
            if ($bot->relationLoaded($relation)) {
                $bot->getRelation($relation)?->setVisible($fields);
            }
        }

        return $bot->setVisible(self::PUBLIC_BOT_FIELDS);
    }

    /**
     * ราคาเช่าบอทเป็นเหรียญ TPIX (คีย์เพิ่มต่อท้าย — แอปรุ่นเก่าไม่อ่านก็ไม่พัง)
     *
     *   rental_price_per_month_tpix / rental_price_per_message_tpix  string|null  ยอดเหรียญตัวเลขล้วน
     *   tpix  {monthly: array|null, per_message: array|null}  รายละเอียดแบบเดียวกับ TpixPriceService::apiFields
     *
     * @return array<string, mixed>
     */
    private function botTpix(AiBotProfile $bot): array
    {
        $prices = app(\App\Services\TpixPay\TpixPriceService::class);
        $monthly = $prices->apiFields($bot->rental_price_per_month !== null ? (float) $bot->rental_price_per_month : null);
        $perMessage = $prices->apiFields($bot->rental_price_per_message !== null ? (float) $bot->rental_price_per_message : null);

        return [
            'rental_price_per_month_tpix' => $monthly['price_tpix'],
            'rental_price_per_message_tpix' => $perMessage['price_tpix'],
            'tpix' => ['monthly' => $monthly['tpix'], 'per_message' => $perMessage['tpix']],
        ];
    }
}
