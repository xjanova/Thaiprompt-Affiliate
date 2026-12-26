<?php

namespace App\Services\AdminApp\WorkAlerts;

use App\Models\AdminPushToken;
use App\Services\Fcm\FcmHttpV1Client;
use App\Services\Fcm\FcmSendResult;
use App\Services\FcmNotificationService;
use App\Support\SafeLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * 📣 ส่งการเตือนงานไปเครื่องของแอดมินผ่าน FCM
 *
 * - แอปที่ดังแบบนาฬิกาปลุกได้ (android + alarm_version ≥ 1) ได้ data ล้วน — โค้ดเนทีฟในแอปตัดสินว่าจะดัง/แจ้ง/เงียบ
 *   ตามที่ตั้งไว้ในเครื่อง (ใส่ notification มาด้วยไม่ได้: Android จะแสดงเองและไม่ปลุกโค้ดของเรา)
 * - แอปรุ่นเก่าได้ notification แบบเดิมทุกอย่าง เฉพาะตอนมีงานใหม่ (ไม่ดังซ้ำ ไม่มีข้อความสั่งหยุด)
 * - ห้าม log FCM token — log แค่จำนวน/เลขแถว
 */
class WorkAlertPusher
{
    /** ช่องแจ้งเตือนของแอป (รุ่นเก่าและแจ้งเตือนธรรมดา) */
    public const ANDROID_CHANNEL = 'admin_ops_alerts';

    /** รุ่นของรูปแบบ data ที่ส่งให้แอป */
    public const PAYLOAD_VERSION = '1';

    /** เครื่องออฟไลน์อยู่นานกว่านี้ → ไม่ต้องดังย้อนหลัง */
    private const ALARM_TTL = '600s';

    public function __construct(
        private readonly FcmHttpV1Client $fcm,
        private readonly FcmNotificationService $switch,
    ) {}

    /**
     * เปิด FCM ในหลังบ้าน (สวิตช์เดียวกับแอป SMS Checker) และมีไฟล์ credentials
     */
    public function enabled(): bool
    {
        return $this->switch->isEnabled() && $this->fcm->isConfigured();
    }

    /**
     * เครื่องที่ส่งได้ — เจ้าของยังเป็นแอดมินอยู่ และ Sanctum token ที่ใช้ลงทะเบียนยังใช้ได้
     *
     * @param  bool  $prune  true = ลบแถวที่หมดสิทธิ์ทิ้ง (ลดสิทธิ์/ถอน token แล้วต้องเลิกได้ยอดเงิน)
     * @return Collection<int, AdminPushToken>
     */
    public function tokens(bool $prune = false): Collection
    {
        $tokens = AdminPushToken::query()
            ->with('user')
            ->whereNotNull('access_token_id')
            // นิยามแอดมินเดียวกับ AdminApiMiddleware (is_super_admin หรือ role = admin)
            ->whereExists(function ($q) {
                $q->selectRaw('1')
                    ->from('users')
                    ->whereColumn('users.id', 'admin_push_tokens.user_id')
                    ->whereNull('users.deleted_at')
                    ->where(function ($w) {
                        $w->where('users.is_super_admin', true)->orWhere('users.role', 'admin');
                    });
            })
            ->whereExists(function ($q) {
                $q->selectRaw('1')
                    ->from('personal_access_tokens')
                    ->whereColumn('personal_access_tokens.id', 'admin_push_tokens.access_token_id')
                    ->where(function ($e) {
                        $e->whereNull('personal_access_tokens.expires_at')
                            ->orWhere('personal_access_tokens.expires_at', '>', now());
                    });
            })
            ->get(['id', 'user_id', 'access_token_id', 'token', 'platform', 'alarm_version']);

        if ($prune) {
            $stale = AdminPushToken::query()->whereNotIn('id', $tokens->pluck('id')->all())->delete();
            if ($stale > 0) {
                Log::info('admin-app:push-alerts: ลบ push token ของเครื่องที่หมดสิทธิ์แล้ว', ['removed' => $stale]);
            }
        }

        return $tokens;
    }

    /**
     * ส่งทุกเหตุการณ์ไปทุกเครื่องที่ควรได้
     *
     * @param  array<int, array<string, mixed>>  $events  จาก WorkAlertEngine
     * @param  Collection<int, AdminPushToken>|null  $tokens  null = อ่านเอง
     * @return array{sent: int, failed: int, removed: int}
     */
    public function deliver(array $events, ?Collection $tokens = null): array
    {
        $sent = 0;
        $failed = 0;
        $dead = [];

        if ($events === []) {
            return ['sent' => 0, 'failed' => 0, 'removed' => 0];
        }
        $tokens ??= $this->tokens();

        foreach ($events as $event) {
            foreach ($tokens as $row) {
                if (in_array($row->id, $dead, true) || $row->user === null
                    || ($event['except_token_id'] !== null && $row->access_token_id === $event['except_token_id'])) {
                    continue;
                }

                $level = WorkAlertCatalog::levelFor($event['type'], $row->user);
                if ($level === WorkAlertCatalog::LEVEL_NONE) {
                    continue;
                }

                $result = $this->canRing($row)
                    ? $this->sendData($row, $this->payload($event, $level))
                    : $this->sendLegacy($row, $event);

                if ($result === null) {
                    continue; // แอปรุ่นเก่าไม่รู้จักเหตุการณ์นี้
                }
                if ($result->ok) {
                    $sent++;
                } elseif ($result->invalidToken) {
                    $dead[] = $row->id;
                } else {
                    $failed++;
                }
            }
        }

        $removed = $dead === [] ? 0 : AdminPushToken::query()->whereIn('id', $dead)->delete();

        Log::info('admin-app:push-alerts: ส่งแจ้งเตือนคิวงาน', [
            'events' => array_map(fn ($e) => $e['kind'].':'.$e['type'], $events),
            'devices' => $tokens->count(), 'sent' => $sent, 'failed' => $failed, 'removed_invalid_tokens' => $removed,
        ]);

        return ['sent' => $sent, 'failed' => $failed, 'removed' => $removed];
    }

    /**
     * เสียงเตือนทดสอบ ส่งเข้าเครื่องที่กดเครื่องเดียว — ไม่แตะสถานะงานจริง
     */
    public function sendTest(AdminPushToken $row): bool
    {
        $result = $this->sendData($row, [
            'v' => self::PAYLOAD_VERSION,
            'kind' => 'alert',
            'type' => 'test',
            'level' => WorkAlertCatalog::LEVEL_ALARM,
            'alert_id' => 'test-'.now()->getTimestampMs(),
            'ring' => '1',
            'title' => 'ทดสอบเสียงเตือน',
            'body' => 'เครื่องนี้รับเสียงเตือนงานด่วนได้แล้ว กดหยุดเสียงได้เลย',
            'route' => '/me/alarm',
            'count' => '1',
            'sent_at' => (string) now()->getTimestampMs(),
        ]);

        return $result->ok;
    }

    /**
     * เครื่องนี้รับ data แล้วดังเองได้ไหม
     */
    public function canRing(AdminPushToken $row): bool
    {
        return $row->platform === 'android' && $row->alarm_version >= 1;
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, string>
     */
    private function payload(array $event, string $level): array
    {
        $base = [
            'v' => self::PAYLOAD_VERSION,
            'type' => $event['type'],
            'alert_id' => $event['uid'],
            'route' => $event['route'],
            'count' => (string) $event['count'],
            'sent_at' => (string) now()->getTimestampMs(),
        ];

        return match ($event['kind']) {
            'alert', 'repeat' => $base + [
                'kind' => 'alert', 'level' => $level, 'ring' => (string) $event['ring'],
                'title' => $event['title'], 'body' => $event['body'],
            ],
            'reminder' => $base + [
                'kind' => 'alert', 'level' => WorkAlertCatalog::LEVEL_NOTICE, 'ring' => 'reminder',
                'title' => 'ยังค้างอยู่: '.$event['title'],
                'body' => ($event['by'] !== null ? $event['by'].' กดรับไว้แล้ว ' : 'มีคนกดรับไว้แล้ว ')
                    .'แต่ผ่านไป '.WorkAlertEngine::REMIND_MINUTES.' นาทียังไม่เสร็จ',
            ],
            default => $base + [
                'kind' => 'stop', 'reason' => $event['kind'], 'by' => (string) $event['by'],
                'title' => $event['title'],
            ],
        };
    }

    /**
     * @param  array<string, string>  $data
     */
    private function sendData(AdminPushToken $row, array $data): FcmSendResult
    {
        $urgent = $data['kind'] === 'stop' || ($data['level'] ?? null) === WorkAlertCatalog::LEVEL_ALARM;

        return $this->guard($row, fn () => $this->fcm->send(
            $row->token, $data, null, null, $urgent ? ['android' => ['ttl' => self::ALARM_TTL]] : [],
        ));
    }

    /**
     * แอปรุ่นเก่า: ข้อความรูปเดิม (title/body + data type/route/count)
     *
     * @param  array<string, mixed>  $event
     */
    private function sendLegacy(AdminPushToken $row, array $event): ?FcmSendResult
    {
        if ($event['kind'] !== 'alert') {
            return null;
        }
        $def = WorkAlertCatalog::TYPES[$event['type']];

        return $this->guard($row, fn () => $this->fcm->send(
            $row->token,
            ['type' => $event['type'], 'route' => $def['legacy_route'], 'count' => (string) $event['count']],
            ['title' => $def['emoji'].' '.$event['title'], 'body' => $event['body']],
            ['channel_id' => self::ANDROID_CHANNEL, 'tag' => $event['type']],
            ['apns' => ['payload' => ['aps' => ['sound' => 'default', 'thread-id' => $event['type']]]]],
        ));
    }

    /**
     * เครื่องหนึ่งพังต้องไม่ทำให้เครื่องอื่นไม่ได้เสียงเตือน
     *
     * @param  callable(): FcmSendResult  $send
     */
    private function guard(AdminPushToken $row, callable $send): FcmSendResult
    {
        try {
            return $send();
        } catch (\Throwable $e) {
            Log::warning('admin-app:push-alerts: ส่งไม่สำเร็จ', ['push_token_row' => $row->id, 'error' => SafeLog::exceptionMessage($e)]);

            return new FcmSendResult(false, false, 'EXCEPTION', 0);
        }
    }
}
