<?php

namespace App\Services\Moderation;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\LiveComment;
use App\Models\LiveSession;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\ZoneMessage;
use App\Services\TicketService;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * รายงานเนื้อหาที่ผู้ใช้สร้าง (ไลฟ์ / คอมเมนต์ / สินค้า / รีวิว / หน้าร้าน / แชทเขต) จากแอป
 *
 * ต่างจาก PartyModerationService: ไม่ต้องมีออเดอร์ร่วมกัน และไม่หักคะแนนใครทันที
 * เปิดเป็นตั๋วช่วยเหลือหมวด "รายงานเนื้อหาในแอป" ให้ทีมงานตรวจ (ทางเดียวกับการรายงานคำตอบน้อง Eve)
 * จำเจ้าของเนื้อหาที่เซิร์ฟเวอร์เสมอ แอปส่งมาแค่ชนิดกับเลขของเนื้อหา
 */
class ContentReportService
{
    public const TYPES = [
        'live' => 'ไลฟ์สด',
        'live_comment' => 'คอมเมนต์ในไลฟ์',
        'product' => 'สินค้า',
        'product_review' => 'รีวิวสินค้า',
        'store' => 'หน้าร้านค้า',
        'market_shop' => 'ร้านตลาดสด',
        'market_listing' => 'เมนูตลาดสด',
        'zone_chat' => 'แชทผู้จัดการเขต',
    ];

    public const REASONS = [
        'spam' => 'สแปมหรือหลอกลวง',
        'illegal' => 'สินค้าหรือเนื้อหาผิดกฎหมาย',
        'sexual' => 'เนื้อหาทางเพศ',
        'harassment' => 'คุกคาม ดูหมิ่น หรือสร้างความเกลียดชัง',
        'violence' => 'รุนแรงหรืออันตราย',
        'child_safety' => 'เกี่ยวกับความปลอดภัยของเด็ก',
        'copyright' => 'ละเมิดลิขสิทธิ์หรือของปลอม',
        'privacy' => 'เปิดเผยข้อมูลส่วนตัว',
        'other' => 'เรื่องอื่น',
    ];

    /** เรื่องที่ทีมงานควรดูก่อน */
    private const URGENT = ['illegal', 'sexual', 'violence', 'child_safety'];

    public const TICKET_CATEGORY = 'รายงานเนื้อหาในแอป';

    public const MAX_DETAIL_LENGTH = 1000;

    public function __construct(
        private readonly TicketService $tickets,
        private readonly PartyBlockService $blocks,
    ) {}

    /**
     * @return array{blocked: bool, owner_user_id: int}
     *
     * @throws ModerationException
     */
    public function report(User $reporter, string $type, int $contentId, string $reason, ?string $detail, bool $alsoBlock): array
    {
        $content = $this->resolve($reporter, $type, $contentId);
        if ($content === null) {
            throw ModerationException::make('CONTENT_NOT_FOUND', 'ไม่พบเนื้อหานี้ อาจถูกลบไปแล้ว', 404);
        }
        if ($content['user_id'] === (int) $reporter->id) {
            throw ModerationException::make(ModerationException::SELF_ACTION, 'รายงานเนื้อหาของตัวเองไม่ได้', 422);
        }

        $this->openTicketOnce($reporter, $type, $contentId, $reason, $detail, $content);

        // บล็อกหลังรายงานสำเร็จ — บล็อกไม่ได้ (เช่น ครบเพดาน) ไม่ทำให้รายงานหาย
        $blocked = false;
        if ($alsoBlock && $content['user_id'] > 0) {
            try {
                $this->blocks->block($reporter, PartyCatalog::ROLE_BUYER, $content['user_id'], $content['role'], 'รายงาน'.self::TYPES[$type]);
                $blocked = true;
            } catch (ModerationException) {
                $blocked = false;
            }
        }

        return ['blocked' => $blocked, 'owner_user_id' => $content['user_id']];
    }

    /**
     * คนเดิมรายงานเนื้อหาเดิมซ้ำภายใน 7 วัน = นับเป็นเรื่องเดียว ไม่เปิดตั๋วใหม่
     *
     * @param  array{user_id: int, role: string, title: string, excerpt: string, live_id: int|null}  $content
     */
    private function openTicketOnce(User $reporter, string $type, int $contentId, string $reason, ?string $detail, array $content): void
    {
        $key = "content_report:{$reporter->id}:{$type}:{$contentId}";
        if (! Cache::add($key, 1, now()->addDays(7))) {
            return;
        }

        $detail = trim(strip_tags((string) $detail));
        try {
            $category = TicketCategory::query()->firstOrCreate(['name' => self::TICKET_CATEGORY], [
                'icon' => 'fa-solid fa-flag',
                'description' => 'ไลฟ์ สินค้า รีวิว ร้าน และข้อความที่ผู้ใช้แอปรายงาน',
                'color' => '#EF4444',
                'sort_order' => 92,
                'is_active' => true,
            ]);
            $this->tickets->createTicket([
                'user_id' => $reporter->id,
                'category_id' => $category->id,
                'subject' => 'รายงาน'.self::TYPES[$type].': '.self::REASONS[$reason],
                'description' => implode("\n", array_filter([
                    'เหตุผล: '.self::REASONS[$reason],
                    $detail !== '' ? 'รายละเอียด: '.mb_substr($detail, 0, self::MAX_DETAIL_LENGTH) : null,
                    'เนื้อหา: '.self::TYPES[$type].' #'.$contentId.($content['title'] !== '' ? ' '.$content['title'] : ''),
                    $content['live_id'] ? 'อยู่ในไลฟ์ #'.$content['live_id'] : null,
                    $content['excerpt'] !== '' ? 'ข้อความ: '.$content['excerpt'] : null,
                    $content['user_id'] > 0 ? 'เจ้าของเนื้อหา: ผู้ใช้ #'.$content['user_id'] : null,
                ])),
                'priority' => in_array($reason, self::URGENT, true) ? 'high' : 'medium',
                'tags' => ['content_report', $type, $reason],
            ]);
        } catch (Throwable $e) {
            Cache::forget($key);   // เปิดตั๋วไม่สำเร็จ → กดส่งใหม่ได้

            throw $e;
        }
    }

    /**
     * หาเจ้าของและข้อความของเนื้อหา (null = ไม่พบ)
     *
     * @return array{user_id: int, role: string, title: string, excerpt: string, live_id: int|null}|null
     */
    private function resolve(User $reporter, string $type, int $id): ?array
    {
        switch ($type) {
            case 'live':
                $live = LiveSession::find($id);

                return $live ? $this->content($live->user_id, PartyCatalog::ROLE_STORE, $live->title, $live->description) : null;
            case 'live_comment':
                $comment = LiveComment::find($id);

                return $comment
                    ? $this->content($comment->user_id, $comment->is_seller ? PartyCatalog::ROLE_STORE : PartyCatalog::ROLE_BUYER, null, $comment->body, (int) $comment->live_session_id)
                    : null;
            case 'product':
                $product = Product::with('store:id,user_id')->find($id);

                return $product ? $this->content($product->store?->user_id ?? $product->seller_id, PartyCatalog::ROLE_STORE, $product->name) : null;
            case 'product_review':
                $review = ProductReview::find($id);

                return $review ? $this->content($review->user_id, PartyCatalog::ROLE_BUYER, $review->title, $review->comment) : null;
            case 'store':
                $store = VendorStore::find($id);

                return $store ? $this->content($store->user_id, PartyCatalog::ROLE_STORE, $store->store_name) : null;
            case 'market_shop':
                $shop = FreshMarketSeller::find($id);

                return $shop ? $this->content($shop->user_id, PartyCatalog::ROLE_STORE, $shop->shop_name) : null;
            case 'market_listing':
                $listing = FreshMarketListing::with('seller:id,user_id')->find($id);

                return $listing ? $this->content($listing->seller?->user_id, PartyCatalog::ROLE_STORE, $listing->title, $listing->description) : null;
            case 'zone_chat':
                // $id = คู่สนทนา · รายงานได้เฉพาะคนที่เคยส่งข้อความหาเราจริง
                $last = ZoneMessage::where('sender_id', $id)->where('recipient_id', $reporter->id)->latest('id')->limit(5)->pluck('body');

                return $last->isEmpty() ? null : $this->content($id, PartyCatalog::ROLE_BUYER, null, $last->reverse()->implode(' / '));
            default:
                return null;
        }
    }

    /**
     * @return array{user_id: int, role: string, title: string, excerpt: string, live_id: int|null}
     */
    private function content(int|string|null $userId, string $role, ?string $title, ?string $text = null, ?int $liveId = null): array
    {
        return [
            'user_id' => (int) $userId,
            'role' => $role,
            'title' => mb_substr(trim(strip_tags((string) $title)), 0, 150),
            'excerpt' => mb_substr(trim(strip_tags((string) $text)), 0, 500),
            'live_id' => $liveId,
        ];
    }
}
