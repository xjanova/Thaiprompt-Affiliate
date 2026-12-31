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
        return static::query()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail(1);
    }

    public function people(): int
    {
        return max(1, (int) ($this->room_people ?? config('meeting.max_participants')));
    }
}
