<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\ZoneMessage;
use App\Support\SafeLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * เรื่องร้องเรียนจากหน้า "ผู้จัดการเขตใกล้คุณ" (เจ้าของสั่ง 2026-12-25)
 *
 * - ทุกเรื่องเปิดเป็น Ticket ถึงทีมงาน → เข้าคิวงานแอดมิน และผู้ร้องติดตามผลได้ในหน้า Ticket ของตัวเอง
 * - ผู้ร้องเลือกให้ผู้จัดการเขตช่วยดูด้วยได้ → ส่งเป็นข้อความในแชทเขต คุยต่อกันได้เลย
 * - ร้องเรียนตัวผู้จัดการเขต → ถึงทีมงานเท่านั้น ผู้จัดการเขตไม่เห็น
 */
class ZoneComplaintService
{
    public const CATEGORY = 'ร้องเรียนในพื้นที่';

    /** เรื่องที่ร้องเรียนตัวผู้จัดการเขตเอง */
    public const ABOUT_MANAGER = 'manager';

    /** หัวข้อที่เลือกได้ */
    public const TOPICS = [
        'shop' => 'ร้านค้าในพื้นที่',
        'delivery' => 'ไรเดอร์และการจัดส่ง',
        'service' => 'บริการในพื้นที่',
        self::ABOUT_MANAGER => 'ผู้จัดการเขต',
        'other' => 'เรื่องอื่น ๆ',
    ];

    /** ข้อความเดิมจากคนเดิมภายในกี่นาที = กดซ้ำ คืนเรื่องเดิม */
    private const SAME_MINUTES = 10;

    public function __construct(
        private readonly TicketService $tickets,
        private readonly ZoneMapService $zones,
        private readonly ThaiAmphoeLocator $locator,
    ) {}

    /**
     * ส่งเรื่องร้องเรียนของเขตหนึ่ง (ผู้จัดการเขตหาเองจากการจอง ไม่รับจากหน้าเว็บ)
     *
     * @return array{ticket: Ticket, manager: string|null, duplicate: bool} manager = ชื่อผู้จัดการเขตที่ได้รับเรื่องด้วย
     */
    public function submit(User $user, string $ampCode, string $topic, #[\SensitiveParameter] string $details, bool $tellManager): array
    {
        $details = trim($details);
        $place = $this->locator->label($ampCode);
        $subject = 'ร้องเรียน'.self::TOPICS[$topic].' · '.$place;

        return Cache::lock('zone_complaint:'.$user->id, 15)->block(5, function () use ($user, $ampCode, $topic, $details, $tellManager, $place, $subject) {
            $ownerId = $this->zones->visibleClaims()->firstWhere('amp_code', $ampCode)?->user_id;
            $manager = $ownerId ? User::query()->find($ownerId) : null;
            $managerName = $manager ? $this->zones->chatName($manager) : null;
            $description = $details."\n\nพื้นที่: ".$place."\nผู้จัดการเขต: ".($managerName ?? 'ยังไม่มี');

            $same = Ticket::query()->where('user_id', $user->id)->where('subject', $subject)->where('description', $description)
                ->where('created_at', '>=', now()->subMinutes(self::SAME_MINUTES))->latest('id')->first();
            if ($same) {
                return ['ticket' => $same, 'manager' => null, 'duplicate' => true];
            }

            $ticket = $this->tickets->createTicket([
                'user_id' => $user->id,
                'category_id' => TicketCategory::query()->firstOrCreate(['name' => self::CATEGORY], [
                    'icon' => 'fa-solid fa-bullhorn', 'description' => 'เรื่องร้องเรียนจากหน้าผู้จัดการเขตใกล้คุณ', 'color' => '#EF4444', 'sort_order' => 90, 'is_active' => true,
                ])->id,
                'subject' => $subject,
                'description' => $description,
                'priority' => 'medium',
                'tags' => ['zone_complaint', 'amp_'.$ampCode],
            ]);

            $told = $tellManager && $topic !== self::ABOUT_MANAGER && $manager
                && $this->tellManager($user, $manager, $ampCode, $ticket, $topic, $details);

            return ['ticket' => $ticket, 'manager' => $told ? $managerName : null, 'duplicate' => false];
        });
    }

    /**
     * ส่งเรื่องเข้าแชทของผู้จัดการเขต — ล้มแล้วเรื่องที่ส่งถึงทีมงานต้องไม่หาย
     */
    private function tellManager(User $user, User $manager, string $ampCode, Ticket $ticket, string $topic, string $details): bool
    {
        try {
            if ($this->zones->chatDeniedReason($user, (int) $manager->id) !== null) {
                return false;
            }

            $message = ZoneMessage::create([
                'sender_id' => $user->id,
                'recipient_id' => $manager->id,
                'body' => mb_substr('📣 ร้องเรียน'.self::TOPICS[$topic].' (Ticket '.$ticket->ticket_number.")\n".$details, 0, 1000),
                'amp_code' => $ampCode,
            ]);
            $this->zones->notifyNewMessage($message, $user, $manager);

            return true;
        } catch (\Throwable $e) {
            Log::warning('ZoneComplaint: tell manager failed', ['ticket_id' => $ticket->id, 'manager_id' => $manager->id, 'error' => SafeLog::withoutUserData($e)]);

            return false;
        }
    }
}
