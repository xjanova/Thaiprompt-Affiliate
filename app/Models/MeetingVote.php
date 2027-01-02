<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * คะแนนโหวตหนึ่งคนต่อโพลหนึ่งรอบในห้องประชุม (คนในห้องเห็นเฉพาะจำนวนรวม)
 *
 * @property int $meeting_room_id
 * @property int $meeting_participant_id
 * @property int $poll เลขรอบของโพล
 * @property int $choice ลำดับตัวเลือก เริ่มจาก 0
 */
class MeetingVote extends Model
{
    protected $fillable = ['meeting_room_id', 'meeting_participant_id', 'poll', 'choice'];

    protected $casts = ['poll' => 'integer', 'choice' => 'integer'];
}
