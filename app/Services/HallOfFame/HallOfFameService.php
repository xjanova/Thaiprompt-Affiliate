<?php

namespace App\Services\HallOfFame;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\GiftSend;
use App\Models\MlmMember;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Classroom\ClassroomRewardService;
use App\Services\ManagementTreeService;
use App\Support\BoardVisibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 🏆 ทำเนียบคนเก่ง — อันดับ 50 คนแรกของแต่ละด้าน (/user/hall-of-fame)
 *
 * กติกาที่ใช้ร่วมกันทุกด้าน
 * - นับจากรายการที่เกิดขึ้นจริงในระบบเท่านั้น ไม่มีตัวเลขตั้งต้นหรือตัวเลขสุ่ม
 * - ไม่แสดงบัญชี CEO/superadmin (BoardVisibility) บัญชีที่เจ้าของสั่งยกเว้น (KEY_HIDDEN_USER_IDS) บัญชีที่ถูกระงับหรือลบ และบัญชีสาธิต
 * - ไม่แสดงยอดเงิน อีเมล หรือเบอร์โทร · นามสกุลย่อเหลืออักษรแรก
 * - ทำรายการกับตัวเอง (ซื้อร้านตัวเอง ส่งให้ตัวเอง) ไม่นับ
 * - คะแนนเท่ากัน คนที่ทำได้ก่อนอยู่เหนือกว่า
 */
class HallOfFameService
{
    public const LIMIT = 50;

    /** ไอดีผู้ใช้ที่เจ้าของสั่งไม่ให้ขึ้นทำเนียบเป็นกรณีพิเศษ (json) */
    public const KEY_HIDDEN_USER_IDS = 'hall_of_fame.hidden_user_ids';

    /** รีวิวขั้นต่ำก่อนขึ้นกระดานร้านขวัญใจ (กันร้านที่มีรีวิวเดียว 5 ดาวแซงทุกร้าน) */
    public const MIN_SHOP_REVIEWS = 3;

    private const CACHE_SECONDS = 600;

    /** สถานะที่ถือว่างานหรือออเดอร์สำเร็จแล้ว */
    private const DONE = ['delivered', 'completed'];

    /**
     * รายชื่อด้านทั้งหมด เรียงตามที่แสดงบนหน้าเว็บ
     * dated = มีวันที่ของแต่ละรายการ จึงดูรายปี รายเดือน รายวันได้ · shop = แสดงชื่อร้านแทนชื่อคน
     *
     * @return array<string, array<string, mixed>>
     */
    public static function boards(): array
    {
        return [
            'stars' => ['title' => 'ดาวเด่นคะแนนยศ', 'latin' => 'Rising Stars', 'unit' => 'คะแนน', 'dated' => false, 'tone' => 'violet',
                'lead' => 'สมาชิกที่สะสมคะแนนยศได้มากที่สุด',
                'rule' => 'นับคะแนนยศสะสมในบัญชี เท่ากันแล้วคนที่ได้ก่อนอยู่เหนือกว่า',
                'cta' => ['ดูระดับของฉัน', 'user.ranks.dashboard']],
            'connectors' => ['title' => 'นักชวนมือทอง', 'latin' => 'Golden Connectors', 'unit' => 'คน', 'dated' => true, 'tone' => 'rose',
                'lead' => 'คนที่ชวนเพื่อนเข้ามาเป็นสมาชิกได้มากที่สุด',
                'rule' => 'นับสมาชิกที่สมัครด้วยรหัสหรือลิงก์แนะนำโดยตรง ไม่นับคนที่สมัครเองโดยไม่มีผู้แนะนำ',
                'cta' => ['รับลิงก์ชวนเพื่อน', 'user.mlm.referral']],
            'scholars' => ['title' => 'นักเรียนดีเด่น', 'latin' => 'Top Scholars', 'unit' => 'XP', 'dated' => true, 'tone' => 'sapphire',
                'lead' => 'คนที่เก็บ XP จากห้องเรียนได้มากที่สุด',
                'rule' => 'นับ XP จากบทเรียน แบบฝึกหัด และข้อสอบในห้องเรียน',
                'cta' => ['เข้าห้องเรียน', 'user.classroom.index']],
            'sellers' => ['title' => 'ร้านขายดี', 'latin' => 'Best Sellers', 'unit' => 'ออเดอร์', 'dated' => true, 'tone' => 'emerald', 'shop' => true,
                'lead' => 'ร้านที่ส่งออเดอร์สำเร็จมากที่สุด ทั้งร้าน e-commerce และตลาดไทยพร้อม',
                'rule' => 'นับจำนวนออเดอร์ที่ส่งถึงลูกค้าแล้ว ไม่นับออเดอร์ที่ยกเลิก คืนเงิน ซื้อร้านตัวเอง หรือขายหน้าร้านผ่าน POS',
                'cta' => ['สมัครเปิดร้าน', 'user.seller-apply.index']],
            'loved-shops' => ['title' => 'ร้านขวัญใจลูกค้า', 'latin' => 'Most Loved Shops', 'unit' => 'ดาว', 'dated' => true, 'tone' => 'ruby', 'shop' => true,
                'lead' => 'ร้านที่ลูกค้าให้ดาวเฉลี่ยสูงที่สุด',
                'rule' => 'เฉลี่ยดาวจากลูกค้าทั้งสองตลาด ต้องมีอย่างน้อย '.self::MIN_SHOP_REVIEWS.' รีวิว ดาวเท่ากันแล้วร้านที่มีรีวิวมากกว่าอยู่เหนือกว่า',
                'cta' => ['ไปตลาดไทยพร้อม', 'taladsod.home']],
            'riders' => ['title' => 'ไรเดอร์ยอดขยัน', 'latin' => 'Star Riders', 'unit' => 'งาน', 'dated' => true, 'tone' => 'topaz',
                'lead' => 'ไรเดอร์ที่ส่งงานสำเร็จมากที่สุด',
                'rule' => 'นับงานที่ส่งถึงมือลูกค้าแล้ว ไม่นับงานที่ยกเลิก ส่งไม่สำเร็จ หรือเรียกตัวเอง',
                'cta' => ['ไปหน้าไรเดอร์', 'user.rider.dashboard']],
            'pros' => ['title' => 'มือโปรงานบริการ', 'latin' => 'Service Pros', 'unit' => 'งาน', 'dated' => true, 'tone' => 'turquoise',
                'lead' => 'ผู้ให้บริการที่ทำงานเสร็จมากที่สุด',
                'rule' => 'นับการจองบริการที่ทำเสร็จแล้ว ไม่นับการจองที่ยกเลิกหรือจองตัวเอง',
                'cta' => null],
            'givers' => ['title' => 'คนใจดี', 'latin' => 'Kind Hearts', 'unit' => 'ชิ้น', 'dated' => true, 'tone' => 'pink',
                'lead' => 'คนที่มอบของขวัญให้กำลังใจคนอื่นมากที่สุด',
                'rule' => 'นับจำนวนชิ้นของขวัญที่ส่งสำเร็จ ไม่นับมูลค่าเงิน',
                'cta' => null],
            'reviewers' => ['title' => 'นักรีวิวตัวยง', 'latin' => 'Top Reviewers', 'unit' => 'รีวิว', 'dated' => true, 'tone' => 'aqua',
                'lead' => 'คนที่ช่วยรีวิวสินค้าและร้านให้คนอื่นมากที่สุด',
                'rule' => 'นับรีวิวที่ผ่านการตรวจแล้ว ไม่นับรีวิวแบบไม่เปิดเผยชื่อ',
                'cta' => ['รีวิวของที่ซื้อ', 'orders.index']],
        ];
    }

    /**
     * ช่วงเวลาที่ใช้ได้กับด้านนี้ (ด้านที่ไม่มีวันที่รายรายการ = ตลอดกาลเสมอ)
     */
    public static function period(string $board, mixed $type, mixed $at = null): HallOfFamePeriod
    {
        return self::boards()[$board]['dated'] ? HallOfFamePeriod::make($type, $at) : HallOfFamePeriod::all();
    }

    /**
     * ไอดีผู้ใช้ที่ห้ามขึ้นทำเนียบ: CEO, superadmin และบัญชีที่เจ้าของสั่งยกเว้น
     *
     * @return array<int, int>
     */
    public static function hiddenUserIds(): array
    {
        $extra = array_map('intval', (array) Setting::get(self::KEY_HIDDEN_USER_IDS, []));

        return array_values(array_unique([...BoardVisibility::hiddenUserIds(), ...$extra]));
    }

    /**
     * 50 อันดับแรกของด้านหนึ่ง
     *
     * @return array<int, array{position: int, user_id: int, name: string, sub: ?string, avatar: ?string, score: string}>
     */
    public function top(string $board, ?HallOfFamePeriod $period = null): array
    {
        $period ??= HallOfFamePeriod::all();
        // รายชื่อบัญชีที่ซ่อนอยู่ในคีย์ → ตั้ง CEO/superadmin คนใหม่แล้วหายจากบอร์ดทันที ไม่ต้องรอแคชหมดอายุ
        $key = implode(':', ['hall-of-fame', $board, $period->type, $period->at(), md5(json_encode(self::hiddenUserIds()))]);

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->present($board, $this->ranked($board, $period)->limit(self::LIMIT)->get()->all()));
    }

    /**
     * อันดับจริงของสมาชิก แม้ไม่ติด 50 คนแรก (null = ยังไม่มีผลงานด้านนี้ หรือเป็นบัญชีที่ไม่ขึ้นบอร์ด)
     *
     * @return array{position: int, score: string}|null
     */
    public function standing(User $user, string $board, ?HallOfFamePeriod $period = null): ?array
    {
        $period ??= HallOfFamePeriod::all();
        $mine = DB::query()->fromSub($this->scores($board, $period), 't')->where('user_id', $user->id)->first();
        if ($mine === null) {
            return null;
        }

        [$score, $tie, $id] = [(int) $mine->score, (int) $mine->tie, (int) $user->id];
        $ahead = DB::query()->fromSub($this->scores($board, $period), 't')
            ->where(fn ($q) => $q->where('score', '>', $score)
                ->orWhere(fn ($w) => $w->where('score', $score)->where('tie', '<', $tie))
                ->orWhere(fn ($w) => $w->where('score', $score)->where('tie', $tie)->where('user_id', '<', $id)))
            ->count();

        return ['position' => $ahead + 1, 'score' => $this->formatScore($board, $score)];
    }

    private function ranked(string $board, HallOfFamePeriod $period): Builder
    {
        return DB::query()->fromSub($this->scores($board, $period), 't')
            ->orderByDesc('score')->orderBy('tie')->orderBy('user_id');
    }

    /**
     * คะแนนของทุกคนที่ขึ้นบอร์ดได้ — คอลัมน์ user_id, score (จำนวนเต็ม), tie (น้อยกว่า = เหนือกว่า), votes
     */
    private function scores(string $board, HallOfFamePeriod $period): Builder
    {
        $scores = match ($board) {
            'stars' => $this->starScores(),
            'connectors' => $this->connectorScores($period),
            'scholars' => $this->totals(
                DB::table('classroom_xp_events')->selectRaw('user_id, xp as amount, created_at as happened_at'), $period),
            'sellers' => $this->totals($this->shopSales(), $period),
            'loved-shops' => $this->shopStars($period),
            'riders' => $this->totals($this->riderJobs(), $period),
            'pros' => $this->totals($this->serviceJobs(), $period),
            'givers' => $this->totals(
                DB::table('gift_sends')->where('status', GiftSend::STATUS_COMPLETED)->whereColumn('sender_user_id', '<>', 'recipient_user_id')
                    ->selectRaw('sender_user_id as user_id, quantity as amount, created_at as happened_at'), $period),
            'reviewers' => $this->totals($this->reviews(), $period),
        };

        $query = DB::query()->fromSub($scores, 's')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->whereNull('u.deleted_at')
            ->whereNull('u.blocked_at')
            ->where('s.score', '>', 0)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('mlm_members as demo')
                ->whereColumn('demo.user_id', 'u.id')->where('demo.member_code', 'like', 'MLM-DEMO-%'))
            ->select('s.user_id', 's.score', 's.tie', 's.votes');

        if (! empty(self::boards()[$board]['shop'])) {
            $this->withoutSuspendedShops($query);
        }

        return $query->whereNotIn('u.id', self::hiddenUserIds());
    }

    /**
     * รวมผลงานต่อคนจากแถว (user_id, amount, happened_at)
     */
    private function totals(Builder $events, HallOfFamePeriod $period): Builder
    {
        return $period->apply(DB::query()->fromSub($events, 'e'), 'e.happened_at')
            ->whereNotNull('e.user_id')
            ->groupBy('e.user_id')
            ->selectRaw('e.user_id, CAST(SUM(e.amount) AS SIGNED) as score, COALESCE(UNIX_TIMESTAMP(MAX(e.happened_at)), 0) as tie, COUNT(*) as votes');
    }

    private function starScores(): Builder
    {
        return DB::table('users')->where('rank_points', '>', 0)
            ->selectRaw('id as user_id, CAST(rank_points AS SIGNED) as score, COALESCE(UNIX_TIMESTAMP(rank_updated_at), 4294967295) as tie, 0 as votes');
    }

    /**
     * ผู้แนะนำจริง = original_sponsor_id ถ้าว่างใช้ unilevel_sponsor_id (กติกาเดียวกับ ManagementTreeService)
     * หัวสายของระบบรับคนที่สมัครเองโดยไม่มีรหัส จึงไม่ใช่ผลงานการชวน และไม่ขึ้นบอร์ดนี้
     */
    private function connectorScores(HallOfFamePeriod $period): Builder
    {
        $events = DB::table('mlm_members as m')
            ->join('mlm_members as s', 's.id', '=', DB::raw('COALESCE(NULLIF(m.original_sponsor_id, 0), m.unilevel_sponsor_id)'))
            ->whereNull('m.deleted_at')
            ->whereNull('s.deleted_at')
            ->where('m.member_code', 'not like', 'MLM-DEMO-%')
            ->where('s.member_code', 'not like', 'ROOT-ADMIN%')
            ->whereNotIn('s.id', $this->systemSponsorIds())
            ->whereColumn('m.user_id', '<>', 's.user_id')
            ->selectRaw('s.user_id, 1 as amount, m.created_at as happened_at');

        return $this->totals($events, $period);
    }

    /**
     * @return array<int, int>
     */
    private function systemSponsorIds(): array
    {
        $ids = [(int) Setting::get(ManagementTreeService::KEY_ROOT_MEMBER_ID)];
        $code = trim((string) Setting::get('default_sponsor_member_code'));
        if ($code !== '') {
            $ids[] = (int) MlmMember::withTrashed()->where('member_code', $code)->value('id');
        }

        return array_values(array_filter($ids));
    }

    /**
     * ออเดอร์ที่ส่งสำเร็จ แถวละ 1 ออเดอร์ต่อร้าน จากทั้งสองตลาด
     */
    private function shopSales(): Builder
    {
        $store = DB::table('order_items as i')
            ->join('orders as o', 'o.id', '=', 'i.order_id')
            ->whereNull('o.deleted_at')
            // บิลหน้าร้านอยู่ใน pos_terminal_sales · ออเดอร์ที่เครื่อง POS เรียกไรเดอร์อยู่ใน orders จึงตัดด้วยคำขอของ POS
            // ⚠️ ห้ามใช้ orders.pos_terminal_id: ฐานข้อมูลจริงไม่มีคอลัมน์นี้
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('pos_delivery_requests as pos')->whereColumn('pos.order_id', 'o.id'))
            ->whereIn('o.status', self::DONE)
            ->where('o.payment_status', '<>', 'refunded')
            ->whereNotIn('i.status', ['cancelled', 'refunded'])
            ->whereNotNull('i.seller_id')
            ->whereColumn('o.user_id', '<>', 'i.seller_id')
            ->groupBy('i.seller_id', 'o.id')
            ->selectRaw('i.seller_id as user_id, 1 as amount, MAX(COALESCE(o.delivered_at, o.created_at)) as happened_at');

        $market = $this->marketOrders()
            ->whereIn('o.order_status', [FreshMarketOrder::STATUS_DELIVERED, FreshMarketOrder::STATUS_COMPLETED])
            ->selectRaw('s.user_id, 1 as amount, COALESCE(o.completed_at, o.delivered_at, o.created_at) as happened_at');

        return $store->unionAll($market);
    }

    /**
     * ดาวเฉลี่ยของร้าน (เก็บเป็นร้อยเท่าให้เทียบเป็นจำนวนเต็ม 467 = 4.67)
     */
    private function shopStars(HallOfFamePeriod $period): Builder
    {
        $store = DB::table('store_ratings as r')
            ->join('vendor_stores as v', 'v.id', '=', 'r.store_id')
            ->whereNull('r.deleted_at')
            ->where('r.is_approved', true)
            ->whereColumn('r.user_id', '<>', 'v.user_id')
            ->selectRaw('v.user_id, r.rating as amount, r.created_at as happened_at');

        $market = $this->marketOrders()
            ->whereNotNull('o.buyer_rating')
            ->selectRaw('s.user_id, o.buyer_rating as amount, COALESCE(o.completed_at, o.delivered_at, o.created_at) as happened_at');

        return $period->apply(DB::query()->fromSub($store->unionAll($market), 'e'), 'e.happened_at')
            ->groupBy('e.user_id')
            ->havingRaw('COUNT(*) >= ?', [self::MIN_SHOP_REVIEWS])
            ->selectRaw('e.user_id, CAST(ROUND(AVG(e.amount) * 100) AS SIGNED) as score, -COUNT(*) as tie, COUNT(*) as votes');
    }

    /**
     * ออเดอร์ตลาดไทยพร้อมที่ผู้ซื้อไม่ใช่เจ้าของร้านเอง
     */
    private function marketOrders(): Builder
    {
        return DB::table('fresh_market_orders as o')
            ->join('fresh_market_sellers as s', 's.id', '=', 'o.seller_id')
            ->whereNull('o.deleted_at')
            ->whereNotNull('s.user_id')
            ->where(fn ($q) => $q->whereNull('o.buyer_id')->orWhereColumn('o.buyer_id', '<>', 's.user_id'));
    }

    private function riderJobs(): Builder
    {
        return DB::table('rider_jobs as j')
            ->join('riders as r', 'r.id', '=', 'j.rider_id')
            ->whereNull('j.deleted_at')
            ->whereNull('r.deleted_at')
            ->where('r.status', 'approved')
            ->whereIn('j.status', self::DONE)
            ->where(fn ($q) => $q->whereNull('j.customer_id')->orWhereColumn('j.customer_id', '<>', 'r.user_id'))
            ->selectRaw('r.user_id, 1 as amount, COALESCE(j.delivered_at, j.completed_at, j.created_at) as happened_at');
    }

    private function serviceJobs(): Builder
    {
        return DB::table('service_bookings as b')
            ->join('service_providers as p', 'p.id', '=', 'b.provider_id')
            ->whereNull('b.deleted_at')
            ->whereNull('p.deleted_at')
            ->where('p.is_active', true)
            ->where('b.status', 'completed')
            ->where('b.payment_status', '<>', 'refunded')
            ->whereColumn('b.user_id', '<>', 'p.user_id')
            ->selectRaw('p.user_id, 1 as amount, COALESCE(b.completed_at, b.created_at) as happened_at');
    }

    private function reviews(): Builder
    {
        $store = DB::table('store_ratings')->whereNull('deleted_at')->where('is_approved', true)->where('is_anonymous', false)
            ->selectRaw('user_id, 1 as amount, created_at as happened_at');

        return DB::table('product_reviews')->whereNull('deleted_at')->where('is_approved', true)
            ->selectRaw('user_id, 1 as amount, created_at as happened_at')
            ->unionAll($store);
    }

    /**
     * ร้านที่ถูกระงับไม่ควรได้ขึ้นทำเนียบ แม้เคยขายได้มาก
     */
    private function withoutSuspendedShops(Builder $query): void
    {
        $query
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_stores as bad')
                ->whereColumn('bad.user_id', 'u.id')->whereNull('bad.deleted_at')->where('bad.status', 'suspended'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fresh_market_sellers as bad')
                ->whereColumn('bad.user_id', 'u.id')->whereNull('bad.deleted_at')->where('bad.is_suspended', true));
    }

    /**
     * แปลงแถวเป็นข้อมูลเท่าที่คนอื่นเห็นได้ (ไม่ส่งโมเดล User ออกไป)
     *
     * @param  array<int, object>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function present(string $board, array $rows): array
    {
        $ids = array_map(fn ($row) => (int) $row->user_id, $rows);
        $users = User::with('currentRank')->whereIn('id', $ids)->get()->keyBy('id');
        $isShop = ! empty(self::boards()[$board]['shop']);
        // มีทั้งสองร้าน ใช้ชื่อร้าน e-commerce ก่อน (+ ของ array เก็บค่าตัวแรก)
        $shops = $isShop
            ? VendorStore::whereIn('user_id', $ids)->pluck('store_name', 'user_id')->all()
                + FreshMarketSeller::whereIn('user_id', $ids)->pluck('shop_name', 'user_id')->all()
            : [];

        $out = [];
        foreach ($rows as $i => $row) {
            $user = $users[(int) $row->user_id] ?? null;
            if ($user === null) {
                continue;
            }
            $name = ClassroomRewardService::shortName((string) $user->name);
            $shop = trim((string) ($shops[$user->id] ?? ''));
            $sub = $isShop ? ($shop !== '' ? $name : null) : ($user->currentRank?->name_th ?: $user->currentRank?->name);
            if ($board === 'loved-shops') {
                $sub = trim(($sub ? $sub.' · ' : '').number_format((int) $row->votes).' รีวิว');
            }

            $out[] = [
                'position' => $i + 1,
                'user_id' => (int) $user->id,
                'name' => $shop !== '' ? $shop : $name,
                'sub' => $sub,
                'avatar' => $user->profile_picture || $user->line_picture_url ? $user->profile_picture_url : null,
                'score' => $this->formatScore($board, (int) $row->score),
            ];
        }

        return $out;
    }

    private function formatScore(string $board, int $score): string
    {
        return $board === 'loved-shops' ? number_format($score / 100, 2) : number_format($score);
    }
}
