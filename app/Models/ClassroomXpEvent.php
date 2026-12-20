<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ XP ห้องเรียน 1 รายการ (unique ต่อ ผู้ใช้+แหล่ง+id → ได้ครั้งเดียว)
 *
 * ⚠️ XP ใช้จัดอันดับและเลเวลเท่านั้น ไม่ใช่เงิน ไม่แลกเหรียญหรือเข้ากระเป๋าเงิน
 *
 * @property int $id
 * @property int $user_id
 * @property string $source lesson|course|badge
 * @property int $source_id
 * @property int $xp
 * @property string|null $note
 */
class ClassroomXpEvent extends Model
{
    public const SOURCE_LESSON = 'lesson';

    public const SOURCE_COURSE = 'course';

    public const SOURCE_BADGE = 'badge';

    public const UPDATED_AT = null;

    protected $table = 'classroom_xp_events';

    protected $fillable = ['user_id', 'source', 'source_id', 'xp', 'note'];

    protected $casts = [
        'user_id' => 'integer',
        'source_id' => 'integer',
        'xp' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
