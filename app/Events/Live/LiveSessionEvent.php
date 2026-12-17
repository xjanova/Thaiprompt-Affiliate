<?php

namespace App\Events\Live;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * เหตุการณ์ในไลฟ์ (เริ่ม/จบ/ปักหมุด/สินค้าเปลี่ยน/คอมเมนต์ใหม่) ส่งผ่านช่องสาธารณะ live.{id}
 *
 * หน้าดูใช้การถามซ้ำ (polling) เป็นหลัก — event นี้เป็นตัวเร่งให้ถามทันทีเมื่อเซิร์ฟเวอร์เปิด Reverb/Pusher
 * ห้ามใส่ข้อมูลลับ (คีย์ส่งภาพ, ข้อมูลผู้ซื้อ) ลงใน payload เพราะช่องนี้ใครก็ฟังได้
 */
class LiveSessionEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly int $sessionId,
        public readonly string $type,
        public readonly array $data = [],
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('live.'.$this->sessionId);
    }

    public function broadcastAs(): string
    {
        return 'live.event';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return ['type' => $this->type, 'data' => $this->data];
    }
}
