<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MeetingLimit extends Model
{
    public $timestamps = false;

    protected $fillable = ['daily_rooms', 'room_people', 'relay_devices', 'paused'];

    protected $casts = ['paused' => 'boolean'];

    public static function current(bool $lock = false): self
    {
        $limit = static::query()->when($lock, fn ($q) => $q->lockForUpdate())->find(1);
        if ($limit) {
            return $limit;
        }

        // ฐานที่สร้างจาก schema dump มีตารางแต่ไม่มีแถวตั้งค่าจาก migration
        static::query()->insertOrIgnore(['id' => 1]);

        return static::query()->lockForUpdate()->findOrFail(1);
    }

    public function people(): int
    {
        return max(1, (int) ($this->room_people ?? config('meeting.max_participants')));
    }
}
