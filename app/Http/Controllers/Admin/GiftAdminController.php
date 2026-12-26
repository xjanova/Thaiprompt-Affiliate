<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GiftItem;
use App\Models\GiftSend;
use App\Models\UserCosmetic;
use App\Services\Gifts\CosmeticService;
use App\Services\Gifts\CosmeticStyles;
use App\Services\Gifts\GiftSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * หน้าแอดมิน "ทิป & สติ๊กเกอร์ของขวัญ" (admin.gifts.*)
 *
 * - ค่าตั้ง: เปิด/ปิด · ค่าธรรมเนียมสติ๊กเกอร์/ทิป · ขั้นต่ำ · เพดานต่อครั้ง/ต่อวัน · ช่วงวันที่ทิปได้
 * - แคตตาล็อกสติ๊กเกอร์: เพิ่ม/แก้/ปิดขาย (ลบไม่ได้ถ้ามีประวัติการส่ง — ใช้ปิดขายแทน)
 * - สมุดบัญชีการส่ง + ยอดรวม
 * - 🏅 (2026-12-20) ของแต่งเกียรติยศ: แคตตาล็อก (ชนิด/สี/เอฟเฟกต์/ราคา/วันใช้งาน) · ใครมีอะไร · เพิกถอน
 * - 🔐 (2026-12-20) PIN ก่อนส่ง: เปิด/ปิด + ยอดขั้นต่ำที่ต้องใส่ PIN
 */
class GiftAdminController extends Controller
{
    public function __construct(private readonly GiftSettings $settings) {}

    public function index(Request $request): View
    {
        $role = in_array($request->query('role'), GiftSend::ROLES, true) ? (string) $request->query('role') : null;
        $search = trim((string) $request->query('q', ''));

        $ledger = GiftSend::with(['sender:id,name,email', 'recipient:id,name,email'])
            ->when($role, fn ($q) => $q->where('recipient_role', $role))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    if (ctype_digit($search)) {
                        $w->orWhere('id', (int) $search)->orWhere('context_id', (int) $search);
                    }
                    $w->orWhereHas('sender', fn ($u) => $u->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('recipient', fn ($u) => $u->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $since = now()->subDays(30);
        $completed = GiftSend::where('status', GiftSend::STATUS_COMPLETED);

        return view('admin.gifts.index', [
            'pageTitle' => 'ทิป & สติ๊กเกอร์ของขวัญ',
            'values' => $this->settings->all(),
            'labels' => array_map(fn ($row) => $row[2], GiftSettings::DEFAULTS),
            'items' => GiftItem::stickers()->orderBy('sort_order')->orderBy('price_thb')->withCount('sends')->get(),
            'ledger' => $ledger,
            'role' => $role,
            'search' => $search,
            'stats' => [
                'count_all' => (clone $completed)->count(),
                'gross_all' => round((float) (clone $completed)->sum('amount_total'), 2),
                'fee_all' => round((float) (clone $completed)->sum('platform_fee'), 2),
                'gross_30d' => round((float) (clone $completed)->where('created_at', '>=', $since)->sum('amount_total'), 2),
                'fee_30d' => round((float) (clone $completed)->where('created_at', '>=', $since)->sum('platform_fee'), 2),
                'by_role' => (clone $completed)->selectRaw('recipient_role, COUNT(*) as c, SUM(recipient_amount) as received')
                    ->groupBy('recipient_role')->get()->keyBy('recipient_role'),
            ],
        ]);
    }

    /**
     * บันทึกค่าตั้ง
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => 'nullable|boolean',
            'platform_fee_percent' => 'required|numeric|min:0|max:'.GiftSettings::MAX_FEE_PERCENT,
            'tip_fee_percent' => 'required|numeric|min:0|max:'.GiftSettings::MAX_FEE_PERCENT,
            'tip_min' => 'required|numeric|min:'.GiftSettings::MIN_AMOUNT.'|max:100000',
            'max_per_send' => 'required|numeric|min:'.GiftSettings::MIN_AMOUNT.'|max:1000000',
            'max_per_day' => 'required|numeric|gte:max_per_send|max:5000000',
            'max_quantity' => 'required|integer|min:1|max:999',
            'tip_window_days' => 'required|integer|min:1|max:90',
            'rate_per_minute' => 'required|integer|min:1|max:120',
            // ช่องใหม่ (2026-12-20) ไม่บังคับ — ฟอร์มเก่า/สคริปต์ที่ไม่ส่งมา = ไม่เปลี่ยนค่า
            'cosmetic_recipient_percent' => 'nullable|numeric|min:0|max:100',
            'max_badges' => 'nullable|integer|min:1|max:5',
            'pin_required' => 'nullable|boolean',
            'pin_min_amount' => 'nullable|numeric|min:0|max:1000000',
        ], [
            '*.min' => 'ค่าต่ำเกินไป (เงินขั้นต่ำ ฿'.(int) GiftSettings::MIN_AMOUNT.')',
            '*.max' => 'ค่าสูงเกินไป',
            'max_per_day.gte' => 'เพดานต่อวันต้องไม่น้อยกว่าเพดานต่อครั้ง',
            '*.required' => 'กรุณากรอกให้ครบ',
            '*.numeric' => 'ต้องเป็นตัวเลข',
            '*.integer' => 'ต้องเป็นจำนวนเต็ม',
        ]);

        $this->settings->set('gifts.enabled', $request->boolean('enabled'));
        foreach (['platform_fee_percent', 'tip_fee_percent', 'tip_min', 'max_per_send', 'max_per_day', 'max_quantity', 'tip_window_days', 'rate_per_minute'] as $field) {
            $this->settings->set('gifts.'.$field, $data[$field]);
        }
        foreach (['cosmetic_recipient_percent', 'max_badges', 'pin_min_amount'] as $field) {
            if (isset($data[$field]) && $data[$field] !== '') {
                $this->settings->set('gifts.'.$field, $data[$field]);
            }
        }
        if ($request->has('pin_required')) {
            $this->settings->set('gifts.pin_required', $request->boolean('pin_required'));
        }

        Log::info('Gift settings updated', ['admin_id' => $request->user()?->id]);

        return back()->with('success', 'บันทึกค่าตั้งทิป & สติ๊กเกอร์แล้ว');
    }

    public function storeItem(Request $request): RedirectResponse
    {
        GiftItem::create($this->validateItem($request));

        return back()->with('success', 'เพิ่มสติ๊กเกอร์แล้ว');
    }

    public function updateItem(Request $request, GiftItem $item): RedirectResponse
    {
        $item->update($this->validateItem($request, $item));

        return back()->with('success', 'บันทึกสติ๊กเกอร์ '.$item->name_th.' แล้ว');
    }

    /**
     * ลบได้เฉพาะสติ๊กเกอร์ที่ยังไม่เคยมีคนส่ง (มีประวัติ = ปิดขายแทน ไม่ให้ประวัติหาย)
     */
    public function destroyItem(GiftItem $item): RedirectResponse
    {
        if ($item->sends()->exists()) {
            $item->update(['is_active' => false]);

            return back()->with('success', 'สติ๊กเกอร์นี้มีประวัติการส่งแล้ว จึงปิดขายแทนการลบ');
        }

        $item->delete();

        return back()->with('success', 'ลบสติ๊กเกอร์แล้ว');
    }

    // =====================================================================
    // 🏅 ของแต่งเกียรติยศ
    // =====================================================================

    public function cosmetics(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $kind = in_array($request->query('kind'), GiftItem::COSMETIC_KINDS, true) ? (string) $request->query('kind') : null;

        $owned = UserCosmetic::with(['user:id,name,email', 'giver:id,name'])
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    if (ctype_digit($search)) {
                        $w->orWhere('user_id', (int) $search);
                    }
                    $w->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'))
                        ->orWhereHas('giver', fn ($u) => $u->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.gifts.cosmetics', [
            'pageTitle' => 'ของแต่งเกียรติยศ',
            'items' => GiftItem::cosmetics()->orderBy('kind')->orderBy('sort_order')->orderBy('price_thb')->withCount('sends')->get(),
            'owned' => $owned,
            'search' => $search,
            'kind' => $kind,
            'stats' => [
                'owned_all' => UserCosmetic::count(),
                'active' => UserCosmetic::usable()->count(),
                'equipped' => UserCosmetic::usable()->where('is_equipped', true)->count(),
                'sales' => round((float) GiftSend::whereIn('gift_item_id', GiftItem::cosmetics()->select('id'))->sum('amount_total'), 2),
            ],
        ]);
    }

    public function storeCosmetic(Request $request): RedirectResponse
    {
        GiftItem::create($this->validateCosmetic($request));

        return back()->with('success', 'เพิ่มของแต่งแล้ว');
    }

    public function updateCosmetic(Request $request, GiftItem $item): RedirectResponse
    {
        abort_unless($item->isCosmetic(), 404);
        $item->update($this->validateCosmetic($request, $item));

        return back()->with('success', 'บันทึก '.$item->name_th.' แล้ว · ของที่ผู้ใช้ได้รับไปแล้วไม่เปลี่ยน');
    }

    /**
     * เพิกถอนของแต่งที่ผู้ใช้ได้รับ (เช่น ผู้ให้ใช้บัตร/เงินผิดกฎ) — ถอดออกและไม่แสดงอีก
     */
    public function revokeCosmetic(Request $request, UserCosmetic $cosmetic, CosmeticService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => 'nullable|string|max:255']);
        if ($cosmetic->revoked_at === null) {
            $service->revoke($cosmetic, $request->user(), $data['reason'] ?? null);
        }

        return back()->with('success', 'เพิกถอนของแต่ง #'.$cosmetic->id.' แล้ว');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCosmetic(Request $request, ?GiftItem $item = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', Rule::unique('gift_items', 'code')->ignore($item?->id)],
            'kind' => 'required|string|in:'.implode(',', GiftItem::COSMETIC_KINDS),
            'name_th' => 'required|string|max:100',
            'emoji' => 'required|string|max:16',
            'colors' => ['required', 'string', 'max:120', function ($attr, $value, $fail) {
                if (CosmeticStyles::parseColors($value) === []) {
                    $fail('ใส่สีรูปแบบ #RRGGBB อย่างน้อย 1 สี (คั่นด้วยจุลภาค)');
                }
            }],
            'effect' => 'required|string|in:'.implode(',', array_keys(CosmeticStyles::EFFECT_LABELS)),
            'duration_days' => 'nullable|integer|min:1|max:3650',
            'price_thb' => 'required|numeric|min:'.GiftSettings::MIN_AMOUNT.'|max:1000000',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'is_active' => 'nullable|boolean',
        ], [
            'code.regex' => 'รหัสใช้ได้เฉพาะ a-z 0-9 และ _',
            'code.unique' => 'รหัสนี้มีอยู่แล้ว',
            'price_thb.min' => 'ราคาขั้นต่ำ ฿'.(int) GiftSettings::MIN_AMOUNT,
            'duration_days.*' => 'จำนวนวันต้องเป็น 1–3650 (เว้นว่าง = ถาวร)',
            '*.required' => 'กรุณากรอกให้ครบ',
        ]);

        $price = round((float) $data['price_thb'], 2);

        return [
            'code' => $data['code'],
            'kind' => $data['kind'],
            'name_th' => trim(strip_tags($data['name_th'])),
            'emoji' => trim(strip_tags($data['emoji'])),
            'animation' => 'burst',
            // เอฟเฟกต์ที่ไม่เข้ากับชนิด → ใช้ค่าเริ่มต้นของชนิดนั้น
            'style' => CosmeticStyles::sanitize($data['kind'], ['colors' => CosmeticStyles::parseColors($data['colors']), 'effect' => $data['effect']]),
            'duration_days' => $request->filled('duration_days') ? (int) $data['duration_days'] : null,
            'price_thb' => $price,
            'tier' => match (true) {
                $price >= 300 => 'legendary',
                $price >= 150 => 'large',
                $price >= 50 => 'medium',
                default => 'small',
            },
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateItem(Request $request, ?GiftItem $item = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', Rule::unique('gift_items', 'code')->ignore($item?->id)],
            'name_th' => 'required|string|max:100',
            'emoji' => 'required|string|max:16',
            'animation' => 'required|string|in:'.implode(',', GiftItem::ANIMATIONS),
            'price_thb' => 'required|numeric|min:'.GiftSettings::MIN_AMOUNT.'|max:1000000',
            'tier' => 'required|string|in:'.implode(',', GiftItem::TIERS),
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'is_active' => 'nullable|boolean',
        ], [
            'code.regex' => 'รหัสใช้ได้เฉพาะ a-z 0-9 และ _',
            'code.unique' => 'รหัสนี้มีอยู่แล้ว',
            'price_thb.min' => 'ราคาขั้นต่ำ ฿'.(int) GiftSettings::MIN_AMOUNT,
            '*.required' => 'กรุณากรอกให้ครบ',
        ]);

        $data['name_th'] = trim(strip_tags($data['name_th']));
        $data['emoji'] = trim(strip_tags($data['emoji']));
        $data['price_thb'] = round((float) $data['price_thb'], 2);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
