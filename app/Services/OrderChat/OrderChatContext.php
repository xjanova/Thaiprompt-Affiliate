<?php

namespace App\Services\OrderChat;

use App\Models\OrderConversation;
use App\Models\RiderJob;
use App\Models\ServiceBooking;
use App\Services\Moderation\PartyCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * สภาพห้องแชทของออเดอร์หนึ่ง ณ ตอนนี้ (สร้างโดย OrderChatResolver — ห้ามสร้างเอง)
 *
 * participants = user_id => ['user_id', 'role' (buyer|store|rider|provider), 'name']
 * ผู้ใช้คนเดียวมีได้บทบาทเดียวในห้อง (ลำดับ: ไรเดอร์ > ร้าน > ผู้ซื้อ)
 */
final class OrderChatContext
{
    /**
     * @param  array<int, array{user_id: int, role: string, name: string}>  $participants
     */
    public function __construct(
        public readonly string $orderType,
        public readonly Model $order,
        public readonly array $participants,
        public readonly ?RiderJob $riderJob,
        public readonly ?Carbon $endedAt,
        public readonly int $readOnlyAfterHours,
        public ?OrderConversation $conversation = null,
        private readonly ?Carbon $providerSees = null,
    ) {}

    public function isService(): bool
    {
        return $this->orderType === OrderConversation::TYPE_SERVICE;
    }

    /** สายสอบถามร้านที่ยังไม่มีออเดอร์ (โทรอย่างเดียว ไม่มีห้องแชท) */
    public function isInquiry(): bool
    {
        return $this->orderType === OrderConversation::TYPE_INQUIRY;
    }

    /** คำเรียกธุรกรรมในข้อความถึงผู้ใช้ */
    public function noun(): string
    {
        return match (true) {
            $this->isInquiry() => 'สายสอบถาม',
            $this->isService() => 'งาน',
            default => 'ออเดอร์',
        };
    }

    /** ป้ายบทบาท — งานเรียกบริการใช้คำของอาชีพ (ลูกค้า ↔ หมอนวด / ครู / ช่างแอร์) */
    public function roleLabel(?string $role): string
    {
        if ($this->isInquiry()) {
            return $role === PartyCatalog::ROLE_STORE ? 'ร้าน' : 'ลูกค้า';
        }

        if ($this->order instanceof ServiceBooking) {
            if ($role === PartyCatalog::ROLE_BUYER) {
                return 'ลูกค้า';
            }
            if ($role === PartyCatalog::ROLE_PROVIDER) {
                return $this->order->provider_word;
            }
        }

        return PartyCatalog::roleLabel((string) $role);
    }

    /** ข้อความเก่าสุดที่ผู้ใช้คนนี้เห็นได้ (null = เห็นทั้งห้อง) */
    public function visibleSince(int $userId): ?Carbon
    {
        return $this->roleOf($userId) === PartyCatalog::ROLE_PROVIDER ? $this->providerSees : null;
    }

    public function orderId(): int
    {
        return (int) $this->order->getKey();
    }

    /**
     * เลขออเดอร์สำหรับแสดง (สายสอบถาม = ชื่อร้าน)
     */
    public function orderNumber(): string
    {
        if ($this->isInquiry()) {
            foreach ($this->participants as $party) {
                if ($party['role'] === PartyCatalog::ROLE_STORE) {
                    return $party['name'];
                }
            }
        }

        $number = $this->order->getAttribute($this->isService() ? 'booking_number' : 'order_number');

        return (string) ($number ?: '#'.$this->orderId());
    }

    public function isParticipant(int $userId): bool
    {
        return $userId > 0 && isset($this->participants[$userId]);
    }

    public function roleOf(int $userId): ?string
    {
        return $this->participants[$userId]['role'] ?? null;
    }

    public function nameOf(int $userId): ?string
    {
        return $this->participants[$userId]['name'] ?? null;
    }

    /**
     * เวลาที่ห้องกลายเป็นอ่านอย่างเดียว (null = ออเดอร์ยังไม่จบ)
     */
    public function closesAt(): ?Carbon
    {
        return $this->endedAt?->copy()->addHours($this->readOnlyAfterHours);
    }

    /**
     * ยังส่งข้อความ/โทรได้หรือไม่
     */
    public function writable(): bool
    {
        if ($this->isInquiry()) {
            return false; // โทรอย่างเดียว ไม่มีห้องแชท
        }

        $closesAt = $this->closesAt();

        return $closesAt === null || $closesAt->isFuture();
    }

    /**
     * ยังโทรผ่านระบบได้หรือไม่ — เฉพาะตอนออเดอร์ยังเปิดอยู่เท่านั้น
     *
     * เจ้าของ (2026-12-21): "โทรหากันได้เฉพาะตอนออเดอร์เปิดอยู่เท่านั้น โทรนอกออเดอร์ไม่ได้"
     * ส่งถึง/เสร็จ/ยกเลิก/คืนเงิน/ส่งไม่สำเร็จ = โทรไม่ได้ทันที (แชทยังพิมพ์ต่อได้ตาม read_only_after_hours)
     *
     * สายสอบถามร้าน (2026-12-30) เป็นช่องทางแยก: ตรวจเวลาเปิดร้านตอนเริ่มโทรที่ ShopInquiryCallService
     * สายที่คุยอยู่แล้วคุยต่อจนจบได้แม้ร้านถึงเวลาปิด
     */
    public function callable(): bool
    {
        return $this->endedAt === null;
    }

    /**
     * user_id ผู้ร่วมห้องคนอื่น
     *
     * @return array<int, int>
     */
    public function otherUserIds(int $userId): array
    {
        return array_values(array_filter(array_keys($this->participants), fn (int $id) => $id !== $userId));
    }
}
