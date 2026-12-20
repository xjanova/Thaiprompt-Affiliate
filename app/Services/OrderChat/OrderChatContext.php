<?php

namespace App\Services\OrderChat;

use App\Models\OrderConversation;
use App\Models\RiderJob;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * สภาพห้องแชทของออเดอร์หนึ่ง ณ ตอนนี้ (สร้างโดย OrderChatResolver — ห้ามสร้างเอง)
 *
 * participants = user_id => ['user_id', 'role' (buyer|store|rider), 'name']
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
    ) {}

    public function orderId(): int
    {
        return (int) $this->order->getKey();
    }

    /**
     * เลขออเดอร์สำหรับแสดง
     */
    public function orderNumber(): string
    {
        return (string) ($this->order->getAttribute('order_number') ?: '#'.$this->orderId());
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
        $closesAt = $this->closesAt();

        return $closesAt === null || $closesAt->isFuture();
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
