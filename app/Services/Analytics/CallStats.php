<?php

namespace App\Services\Analytics;

use App\Models\OrderCall;
use App\Models\OrderConversation;
use App\Models\ShopInquiry;
use App\Services\Moderation\PartyCatalog;
use App\Services\OrderChat\OrderCallService;
use App\Support\Analytics\Period;
use App\Support\BoardVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 📞 สถิติและรายการสายโทรในระบบสำหรับหลังบ้าน
 *
 *  - นับตามเวลาที่เริ่มโทร · สายที่ยังดัง/ยังคุยอยู่ไม่เอามาคิดอัตรารับสาย เพราะยังไม่รู้ผล
 *  - ได้คุย = มีเวลารับสาย · ไม่ได้รับ = ไม่รับจนหมดเวลา ปฏิเสธ หรือผู้โทรวางก่อน · ต่อไม่ติด = failed
 *  - ใช้เฉพาะข้อมูลของสาย (ใครโทรหาใคร เมื่อไร นานเท่าไร) ไม่อ่าน SDP และไม่เกี่ยวกับเสียงสนทนา
 */
class CallStats
{
    /** สายน้อยกว่านี้ยังไม่พอสรุปเป็นคำแนะนำ */
    public const MIN_CALLS = 5;

    /** อัตรารับสายต่ำกว่านี้ถือว่าควรแก้ (%) */
    public const LOW_ANSWER = 60.0;

    /** สายต่อไม่ติดหรือหลุดเกินนี้ถือว่าเครือข่ายมีปัญหา (%) */
    public const HIGH_TROUBLE = 10.0;

    public const TYPE_LABELS = [
        OrderConversation::TYPE_SHOP => 'ออเดอร์ร้าน e-commerce',
        OrderConversation::TYPE_FRESH_MARKET => 'ออเดอร์ตลาดไทยพร้อม',
        OrderConversation::TYPE_SERVICE => 'งานเรียกช่าง',
        OrderConversation::TYPE_INQUIRY => 'โทรสอบถามร้าน',
    ];

    public const REASON_LABELS = [
        'hangup' => 'วางสายปกติ',
        'declined' => 'ผู้รับกดปฏิเสธ',
        'caller_cancelled' => 'ผู้โทรวางก่อนรับ',
        'no_answer' => 'ไม่รับจนหมดเวลา',
        'connection_failed' => 'ต่อเสียงไม่ติด',
        'connection_lost' => 'สัญญาณหลุด',
        'max_duration' => 'ครบเวลาสูงสุด',
        'order_closed' => 'ออเดอร์จบแล้ว',
        'order_gone' => 'ไม่พบออเดอร์',
        'admin_ended' => 'แอดมินวางสาย',
    ];

    /** กลุ่มผลของสาย (แท็บหน้าประวัติ) */
    public const GROUPS = ['talked', 'unanswered', 'failed', 'active'];

    private const UNANSWERED = [OrderCall::STATUS_MISSED, OrderCall::STATUS_DECLINED, OrderCall::STATUS_CANCELLED];

    /**
     * ยอดรวมของช่วงเวลา
     *
     * @return array<string, mixed>
     */
    public function totals(Period $period, bool $previous = false): array
    {
        $row = $this->between($period, $previous)->selectRaw("COUNT(*) as calls,
            COALESCE(SUM(status IN ('ringing', 'accepted')), 0) as active,
            COALESCE(SUM(accepted_at IS NOT NULL), 0) as talked,
            COALESCE(SUM(accepted_at IS NOT NULL AND status NOT IN ('ringing', 'accepted')), 0) as talked_settled,
            COALESCE(SUM(status IN ('missed', 'declined', 'cancelled')), 0) as unanswered,
            COALESCE(SUM(status = 'failed' OR end_reason = 'connection_lost'), 0) as trouble,
            COALESCE(SUM(duration_seconds), 0) as seconds,
            AVG(CASE WHEN accepted_at IS NOT NULL AND status NOT IN ('ringing', 'accepted') THEN duration_seconds END) as avg_seconds,
            AVG(CASE WHEN accepted_at >= created_at THEN TIMESTAMPDIFF(SECOND, created_at, accepted_at) END) as wait_seconds")->first();

        $empty = ['calls' => 0, 'talked' => 0, 'minutes' => 0.0];
        $buckets = array_map(fn () => $empty, $period->buckets($previous));
        $points = $this->between($period, $previous)
            ->selectRaw($period->bucketSql('created_at').' as bucket, COUNT(*) as calls, COALESCE(SUM(accepted_at IS NOT NULL), 0) as talked, COALESCE(SUM(duration_seconds), 0) as seconds')
            ->groupBy('bucket')->get();
        foreach ($points as $point) {
            if (isset($buckets[$point->bucket])) {
                $buckets[$point->bucket] = ['calls' => (int) $point->calls, 'talked' => (int) $point->talked, 'minutes' => round($point->seconds / 60, 1)];
            }
        }

        $settled = (int) $row->calls - (int) $row->active;

        return [
            'calls' => (int) $row->calls,
            'settled' => $settled,
            'talked' => (int) $row->talked,
            'unanswered' => (int) $row->unanswered,
            'trouble' => (int) $row->trouble,
            'answer_rate' => $settled > 0 ? round((int) $row->talked_settled / $settled * 100, 1) : null,
            'trouble_rate' => $settled > 0 ? round((int) $row->trouble / $settled * 100, 1) : null,
            'minutes' => round((int) $row->seconds / 60, 1),
            'avg_seconds' => $row->avg_seconds === null ? null : (int) round((float) $row->avg_seconds),
            'wait_seconds' => $row->wait_seconds === null ? null : (int) round((float) $row->wait_seconds),
            'buckets' => $buckets,
        ];
    }

    /**
     * จำนวนสายตามเหตุที่จบ (มากไปน้อย)
     *
     * @return array<string, int>
     */
    public function byReason(Period $period): array
    {
        return $this->between($period)->whereNotIn('status', OrderCall::ACTIVE_STATUSES)
            ->selectRaw('COALESCE(end_reason, status) as reason, COUNT(*) as calls')
            ->groupBy('reason')->orderByDesc('calls')->pluck('calls', 'reason')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * แยกตามที่มาของสาย
     *
     * @return Collection<int, object{type: string, calls: int, talked: int, seconds: int}>
     */
    public function byType(Period $period): Collection
    {
        return DB::table('order_calls as c')->join('order_conversations as r', 'r.id', '=', 'c.conversation_id')
            ->whereBetween('c.created_at', [$period->from, $period->to])
            ->selectRaw('r.order_type as type, COUNT(*) as calls, COALESCE(SUM(c.accepted_at IS NOT NULL), 0) as talked, COALESCE(SUM(c.duration_seconds), 0) as seconds')
            ->groupBy('r.order_type')->orderByDesc('calls')->get()
            ->map(fn ($row) => (object) ['type' => (string) $row->type, 'calls' => (int) $row->calls, 'talked' => (int) $row->talked, 'seconds' => (int) $row->seconds]);
    }

    /**
     * จำนวนสายรายชั่วโมงของวัน ครบ 24 ช่อง
     *
     * @return array<int, array{calls: int, unanswered: int}>
     */
    public function byHour(Period $period): array
    {
        $out = array_fill(0, 24, ['calls' => 0, 'unanswered' => 0]);
        $rows = $this->between($period)
            ->selectRaw("HOUR(created_at) as h, COUNT(*) as calls, COALESCE(SUM(status IN ('missed', 'declined', 'cancelled')), 0) as unanswered")
            ->groupBy('h')->get();
        foreach ($rows as $row) {
            $out[(int) $row->h] = ['calls' => (int) $row->calls, 'unanswered' => (int) $row->unanswered];
        }

        return $out;
    }

    /**
     * คนที่ไม่ได้รับสายบ่อยสุด (ไว้ช่วยติดตาม)
     *
     * @return Collection<int, object{user_id: int, name: string, role: string, calls: int, unanswered: int}>
     */
    public function mostUnanswered(Period $period, int $limit = 8): Collection
    {
        $query = BoardVisibility::exclude($this->between($period), 'callee_user_id')
            ->selectRaw("callee_user_id, callee_role, COUNT(*) as calls, SUM(status IN ('missed', 'declined', 'cancelled')) as unanswered")
            ->groupBy('callee_user_id', 'callee_role')->having('unanswered', '>', 0)
            ->orderByDesc('unanswered')->orderBy('calls')->limit($limit)->get();
        $names = $this->names($query->pluck('callee_user_id'));

        return $query->map(fn ($row) => (object) [
            'user_id' => (int) $row->callee_user_id,
            'name' => $names[$row->callee_user_id] ?? 'ไม่พบผู้ใช้',
            'role' => self::roleLabel($row->callee_role),
            'calls' => (int) $row->calls,
            'unanswered' => (int) $row->unanswered,
        ]);
    }

    /**
     * รายการสายตามตัวกรองของหน้าประวัติ
     *
     * @param  array{group?: string|null, type?: string|null, q?: string|null}  $filters
     */
    public function history(Period $period, array $filters = []): Builder
    {
        $query = OrderCall::query()->whereBetween('created_at', [$period->from, $period->to]);

        match ($filters['group'] ?? null) {
            'talked' => $query->whereNotNull('accepted_at')->where('status', OrderCall::STATUS_ENDED),
            'unanswered' => $query->whereIn('status', self::UNANSWERED),
            'failed' => $query->where(fn ($w) => $w->where('status', OrderCall::STATUS_FAILED)->orWhere('end_reason', 'connection_lost')),
            'active' => $query->whereIn('status', OrderCall::ACTIVE_STATUSES),
            default => null,
        };

        if (isset(self::TYPE_LABELS[$filters['type'] ?? ''])) {
            $query->whereHas('conversation', fn ($w) => $w->where('order_type', $filters['type']));
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $users = DB::table('users')->select('id')->where('name', 'like', '%'.addcslashes($q, '%_\\').'%');
            $query->where(function ($w) use ($q, $users) {
                $w->whereIn('caller_user_id', $users)->orWhereIn('callee_user_id', clone $users);
                if (ctype_digit($q) && strlen($q) < 19) {
                    $w->orWhere('id', $q)->orWhere('caller_user_id', $q)->orWhere('callee_user_id', $q)
                        ->orWhereHas('conversation', fn ($c) => $c->where('order_id', $q)->where('order_type', '!=', OrderConversation::TYPE_INQUIRY));
                }
            });
        }

        return $query;
    }

    /**
     * สายที่กำลังดังหรือกำลังคุยอยู่ตอนนี้
     *
     * @return array<int, array<string, mixed>>
     */
    public function live(int $limit = 100): array
    {
        return $this->rows(OrderCall::query()->whereIn('status', OrderCall::ACTIVE_STATUSES)->orderBy('id')->limit($limit)->get());
    }

    /**
     * แปลงสายเป็นแถวสำหรับหน้าจอ (โหลดชื่อและร้านครั้งเดียวทั้งชุด · ไม่มี SDP และไม่มีเบอร์โทร)
     *
     * @param  Collection<int, OrderCall>  $calls
     * @return array<int, array<string, mixed>>
     */
    public function rows(Collection $calls): array
    {
        if ($calls->isEmpty()) {
            return [];
        }

        $rooms = OrderConversation::query()->whereIn('id', $calls->pluck('conversation_id')->unique())->get(['id', 'order_type', 'order_id'])->keyBy('id');
        $names = $this->names($calls->pluck('caller_user_id')->merge($calls->pluck('callee_user_id')));
        $shops = $this->inquiryShops($rooms->where('order_type', OrderConversation::TYPE_INQUIRY)->pluck('order_id'));
        $now = now();
        $timeout = (int) config('order_chat.calls.heartbeat_timeout_seconds', 30);

        return $calls->map(function (OrderCall $call) use ($rooms, $names, $shops, $now, $timeout) {
            $room = $rooms->get($call->conversation_id);
            $type = (string) $room?->order_type;
            $inquiry = $type === OrderConversation::TYPE_INQUIRY;
            $talking = $call->status === OrderCall::STATUS_ACCEPTED;
            $silent = fn ($at) => $at === null || $at->diffInSeconds($now, true) > $timeout / 2;

            return [
                'id' => (int) $call->id,
                'type' => $type,
                'type_label' => self::TYPE_LABELS[$type] ?? 'ไม่ทราบที่มา',
                'subject' => $inquiry ? ($shops[(int) $room->order_id] ?? 'ร้านค้า') : ($room ? 'ออเดอร์ #'.$room->order_id : '-'),
                'url' => $room && ! $inquiry ? route('admin.order-chat.thread', ['type' => $type, 'order' => $room->order_id]) : null,
                'caller' => $names[$call->caller_user_id] ?? 'ไม่พบผู้ใช้',
                'caller_role' => self::roleLabel($call->caller_role),
                'callee' => $names[$call->callee_user_id] ?? 'ไม่พบผู้ใช้',
                'callee_role' => self::roleLabel($call->callee_role),
                'status' => $call->status,
                'status_text' => OrderCallService::STATUS_TEXT[$call->status] ?? $call->status,
                'reason' => $call->end_reason ? (self::REASON_LABELS[$call->end_reason] ?? $call->end_reason) : null,
                'started_at' => $call->created_at?->format('d/m/Y H:i:s'),
                // เวลาที่ผ่านไปคิดจากนาฬิกาเซิร์ฟเวอร์ — เครื่องแอดมินตั้งเวลาเพี้ยนก็ยังถูก
                'elapsed' => $call->isActive() ? (int) ($talking ? ($call->accepted_at ?? $call->created_at) : $call->created_at)->diffInSeconds($now, true) : 0,
                'seconds' => (int) $call->duration_seconds,
                'weak' => $talking && ($silent($call->caller_seen_at) || $silent($call->callee_seen_at)),
            ];
        })->values()->all();
    }

    /** วินาที → "3:24" หรือ "1:02:09" */
    public static function clock(int $seconds): string
    {
        return $seconds >= 3600
            ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    private static function roleLabel(?string $role): string
    {
        return $role && PartyCatalog::isRole($role) ? PartyCatalog::roleLabel($role) : 'ผู้ใช้';
    }

    private function between(Period $period, bool $previous = false)
    {
        return DB::table('order_calls')->whereBetween('created_at', $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to]);
    }

    /** @return array<int, string> */
    private function names(Collection $ids): array
    {
        return DB::table('users')->whereIn('id', $ids->unique()->values())->pluck('name', 'id')->all();
    }

    /** @return array<int, string> shop_inquiries.id => ชื่อร้าน */
    private function inquiryShops(Collection $inquiryIds): array
    {
        if ($inquiryIds->isEmpty()) {
            return [];
        }
        $inquiries = ShopInquiry::query()->whereIn('id', $inquiryIds->unique())->get();
        $fresh = DB::table('fresh_market_sellers')->whereIn('id', $inquiries->where('shop_type', ShopInquiry::SHOP_FRESH_MARKET)->pluck('shop_id'))->pluck('shop_name', 'id');
        $stores = DB::table('vendor_stores')->whereIn('id', $inquiries->where('shop_type', ShopInquiry::SHOP_STORE)->pluck('shop_id'))->pluck('store_name', 'id');

        return $inquiries->mapWithKeys(fn ($i) => [
            (int) $i->id => (string) (($i->shop_type === ShopInquiry::SHOP_FRESH_MARKET ? $fresh : $stores)->get($i->shop_id) ?: 'ร้านค้า'),
        ])->all();
    }
}
