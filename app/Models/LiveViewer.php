<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * คนดูไลฟ์ 1 คน (นับจากสัญญาณชีพของหน้าดู)
 *
 * @property int $id
 * @property int $live_session_id
 * @property string $viewer_key user:{id} หรือ guest:{hash}
 * @property int|null $user_id
 * @property \Carbon\Carbon|null $last_seen_at
 */
class LiveViewer extends Model
{
    public $timestamps = false;

    protected $table = 'live_viewers';

    protected $fillable = [
        'live_session_id',
        'viewer_key',
        'user_id',
        'platform',
        'first_seen_at',
        'last_seen_at',
    ];

    protected $casts = [
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];
}
