<?php

namespace App\Services;

use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerAppointment;
use App\Models\ZoneManagerCandidate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ⏰ เตือนผู้ถือเขตก่อนระบบปล่อยเขตคืน และแจ้งแอดมินเมื่อมีคนผ่านครบ (เจ้าของสั่ง 2027-01-02)
 *
 * ส่งในเว็บ + push แอปผ่าน NotificationService เท่านั้น ไม่ใช้ LINE (โควต้า 300 ครั้ง/เดือน)
 */
class ZoneQualificationReminder
{
    /** เตือนเมื่อเหลือไม่เกินกี่วัน (น้อยไปมาก) */
    public const DAYS = [1, 3, 7, 14, 30];

    private const TABLE = 'zone_manager_reminders';

    public function __construct(
        private readonly ZoneManagerQualification $qualification,
        private readonly ZoneMapService $zones,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * ข้อความเตือนที่ถึงเวลาส่งและยังไม่เคยส่ง
     *
     * @return array<int, array{key: string, title: string, body: string, urgent: bool}> user_id => ข้อความ
     */
    public function dueReminders(): array
    {
        $claims = ZoneClaim::query()->whereNotIn('user_id', $this->zones->approvedIds())
            ->groupBy('user_id')->selectRaw('user_id, COUNT(*) as n')->pluck('n', 'user_id');
        $holders = User::query()->whereKey($claims->keys())->whereNull('blocked_at')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $out = [];
        foreach ($this->qualification->upcoming($holders) as $userId => $row) {
            $days = (int) ceil(now()->diffInSeconds($row['cutoff'], true) / 86400);
            // รอบที่ใกล้ที่สุดรอบเดียว — เปิดสวิตช์ช้าก็ไม่ส่งรอบเก่าย้อนหลัง
            $step = collect(self::DAYS)->first(fn (int $d) => $days <= $d);
            if ($step === null) {
                continue;
            }
            // เลื่อนวันกำหนด = เตือนรอบใหม่ตามวันใหม่ · ลบ 1 วินาที: เที่ยงคืนวันที่ 18 กับ 23:59:59 วันที่ 17 คือกำหนดเดียวกัน
            $out[$userId] = [
                'key' => 'd'.$step.':'.$row['cutoff']->copy()->subSecond()->format('Y-m-d'),
                'title' => $days <= 1 ? 'วันสุดท้าย ก่อนเขตของคุณถูกปล่อยคืน' : 'เหลืออีก '.$days.' วัน ก่อนเขตของคุณถูกปล่อยคืน',
                'body' => $this->body((int) $claims[$userId], $row['cutoff'], $row['check']),
                'urgent' => $days <= 3,
            ];
        }

        return $this->unsent($out);
    }

    /**
     * คนที่ผ่านครบทุกข้อ รอแอดมินอนุมัติ และยังไม่เคยแจ้งแอดมินในรอบนี้
     *
     * @return array<int, array{key: string, name: string}>
     */
    public function newlyPassed(): array
    {
        if (! ZoneManagerQualification::enabled()) {
            return [];
        }

        $candidates = ZoneManagerCandidate::query()->with('user:id,name,blocked_at')
            ->whereNotIn('user_id', $this->zones->approvedIds())->get()
            ->filter(fn (ZoneManagerCandidate $c) => $c->user !== null && $c->user->blocked_at === null)->keyBy('user_id');

        $out = [];
        foreach ($this->qualification->evaluate($candidates->keys()->all()) as $userId => $check) {
            if ($check['passed']) {
                $out[$userId] = ['key' => 'passed:r'.$check['round'], 'name' => (string) $candidates[$userId]->user->name];
            }
        }

        return $this->unsent($out);
    }

    /**
     * ส่งข้อความเตือนให้สมาชิก
     */
    public function remind(int $userId, array $message): bool
    {
        return $this->once($userId, $message['key'], function () use ($userId, $message) {
            $this->notifications->create(
                User::query()->findOrFail($userId),
                'zone_claim',
                $message['title'],
                $message['body'],
                [],
                route('user.zone-map.qualification'),
                'ดูว่าขาดอะไร',
                $message['urgent'] ? 'high' : 'normal',
                true,
                false,
                '⏰',
                'orange',
            );
        });
    }

    /**
     * แจ้งแอดมินทุกคนว่ามีคนรออนุมัติ
     */
    public function tellAdmins(int $userId, array $passed): bool
    {
        return $this->once($userId, $passed['key'], function () use ($userId, $passed) {
            $admins = User::query()->whereNull('blocked_at')
                ->where(fn ($q) => $q->whereIn('role', ['admin', 'super_admin'])->orWhere('is_super_admin', true))
                ->limit(50)->get();
            foreach ($admins as $admin) {
                $this->notifications->create(
                    $admin,
                    'zone_candidate_passed',
                    'มีผู้สมัครผู้จัดการเขตผ่านครบทุกข้อ',
                    $passed['name'].' (ไอดี '.$userId.') เรียนจบ สอบผ่าน และมีบิลครบแล้ว รออนุมัติเป็นผู้จัดการเขต',
                    ['user_id' => $userId],
                    route('admin.pricing.gp-split').'#zone-candidates',
                    'ตรวจและอนุมัติ',
                    'high',
                    true,
                    false,
                    '🗺️',
                    'purple',
                );
            }
        });
    }

    /**
     * @param  array<string, mixed>  $check
     */
    private function body(int $zones, Carbon $cutoff, array $check): string
    {
        $total = count($check['courses']);
        $todo = [];
        if ($check['status'] === ZoneManagerQualification::NOT_APPLIED) {
            $todo[] = 'กดเข้ารับการสอบเป็นผู้จัดการเขต';
        }
        $left = count(array_filter($check['courses'], fn (array $c) => ! $c['learned'] || ! $c['examined']));
        if ($left > 0) {
            $todo[] = 'เรียนและสอบให้ผ่านอีก '.$left.' จาก '.$total.' หลักสูตร';
        }
        if ($check['bills'] < $check['min_bills']) {
            $todo[] = 'บิลที่ไรเดอร์ส่งเสร็จในเขตอีก '.number_format($check['min_bills'] - $check['bills']).' บิล';
        }

        // หมดเวลาพอดีเที่ยงคืน → บอกแบบเดียวกับประกาศ ("ก่อนวันที่ 18")
        $midnight = $cutoff->copy()->addSecond()->startOfDay();
        $when = abs($midnight->diffInSeconds($cutoff)) <= 1
            ? 'ก่อนวันที่ '.ZoneManagerAppointment::thaiDate($midnight)
            : 'ภายในวันที่ '.ZoneManagerAppointment::thaiDate($cutoff).' เวลา '.$cutoff->format('H:i').' น.';

        return 'คุณถือเขตอยู่ '.number_format($zones).' อำเภอ ต้องผ่านเกณฑ์ผู้จัดการเขต'.$when
            .' ถ้าไม่ทัน ระบบจะปล่อยเขตให้คนอื่นจองได้ ตอนนี้ยังขาด: '.implode(' · ', $todo)
            // เจ้าของสั่ง 2027-01-02: ขาดบิลเมื่อไรต้องบอกด้วยว่าบิลแบบไหนนับ
            .($check['bills'] < $check['min_bills'] ? ' '.ZoneManagerQualification::billRuleText() : '')
            .' ทำต่อได้ที่เมนูผู้จัดการเขตบนเว็บไซต์ไทยพร้อม';
    }

    /**
     * @template T of array{key: string}
     *
     * @param  array<int, T>  $items
     * @return array<int, T>
     */
    private function unsent(array $items): array
    {
        $sent = DB::table(self::TABLE)->whereIn('user_id', array_keys($items))->get(['user_id', 'reminder_key'])
            ->mapWithKeys(fn ($r) => [$r->user_id.'|'.$r->reminder_key => true]);

        return array_filter($items, fn (array $item, int $id) => ! isset($sent[$id.'|'.$item['key']]), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * จองสิทธิ์ส่งก่อนแล้วค่อยส่ง — ส่งไม่สำเร็จคืนสิทธิ์ให้รอบหน้าลองใหม่
     */
    private function once(int $userId, string $key, \Closure $send): bool
    {
        if (DB::table(self::TABLE)->insertOrIgnore(['user_id' => $userId, 'reminder_key' => $key, 'created_at' => now()]) === 0) {
            return false;
        }

        try {
            $send();

            return true;
        } catch (\Throwable $e) {
            DB::table(self::TABLE)->where('user_id', $userId)->where('reminder_key', $key)->delete();
            Log::warning('ZoneReminder: send failed', ['user_id' => $userId, 'key' => $key, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
