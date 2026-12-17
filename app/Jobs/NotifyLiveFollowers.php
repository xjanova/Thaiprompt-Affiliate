<?php

namespace App\Jobs;

use App\Models\LiveSession;
use App\Models\StoreFollower;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * แจ้งผู้ติดตามร้านที่เปิด "แจ้งเตือนเมื่อไลฟ์" ว่าร้านเริ่มไลฟ์แล้ว
 *
 * ส่งผ่าน NotificationService (กล่องแจ้งเตือน + push ของแอป) เท่านั้น
 * ⚠️ ห้ามส่งผ่าน LINE push — โควตา 300 ครั้ง/เดือน ไลฟ์ครั้งเดียวก็หมด (.claude/LINE_MESSAGING_RULES.md)
 */
class NotifyLiveFollowers implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $sessionId) {}

    public function handle(NotificationService $notifications): void
    {
        $session = LiveSession::with('store')->find($this->sessionId);
        if (! $session || ! $session->isLive() || ! $session->store) {
            return;
        }

        // จองสิทธิ์ส่ง: ไลฟ์ 1 ครั้งแจ้ง 1 รอบ แม้ job ถูกยิงซ้ำ
        $claimed = LiveSession::whereKey($session->id)
            ->whereNull('followers_notified_at')
            ->update(['followers_notified_at' => now()]);
        if ($claimed !== 1) {
            return;
        }

        $storeName = (string) $session->store->store_name;
        $title = '🔴 '.$storeName.' กำลังไลฟ์';
        $message = mb_substr((string) $session->title, 0, 120);
        $url = route('live.show', $session->id);
        $sent = 0;

        StoreFollower::where('store_id', $session->store_id)
            ->where('notify_live', true)
            ->where('user_id', '!=', $session->user_id)
            ->orderBy('id')
            ->chunkById(200, function ($followers) use ($notifications, $session, $title, $message, $url, &$sent) {
                $users = User::whereIn('id', $followers->pluck('user_id'))->get();

                foreach ($users as $user) {
                    try {
                        $notifications->create(
                            $user,
                            'live_started',
                            $title,
                            $message,
                            ['live_session_id' => (int) $session->id, 'store_id' => (int) $session->store_id, 'screen' => 'live'],
                            $url,
                            'ดูไลฟ์',
                        );
                        $sent++;
                    } catch (\Throwable $e) {
                        Log::warning('Live follower notify failed', ['session_id' => $session->id, 'user_id' => $user->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        Log::info('Live followers notified', ['session_id' => $session->id, 'sent' => $sent]);
    }
}
