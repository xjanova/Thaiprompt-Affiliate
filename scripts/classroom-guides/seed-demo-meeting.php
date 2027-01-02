<?php

/**
 * สร้างห้องประชุมตัวอย่างสำหรับถ่ายภาพคู่มือ meeting-rooms (resources/classroom-guides/meeting-rooms.json)
 *
 * ⚠️ ใช้กับฐานข้อมูลทดลองบนเครื่องเท่านั้น — ไม่ทำงานถ้า APP_ENV ไม่ใช่ local หรือชื่อฐานข้อมูลไม่มีคำว่า "demo"
 *
 *   php scripts/classroom-guides/seed-demo-meeting.php --ids=/path/meeting.json
 *   แล้วรัน node scripts/classroom-guides/capture-meeting.cjs --base=http://127.0.0.1:8790 --ids=/path/meeting.json
 *
 * สร้าง: หัวห้อง 2 บัญชี (ผู้จัดการเขต) สมาชิก 6 คน และห้องตัวอย่าง (ทั่วไป · ต้องรออนุมัติ · มีสไลด์ · ต้องยกมือขอพูด · สปอตไลต์ · บันทึก · โพล · วงล้อ · จับเวลา · นัดพรุ่งนี้)
 * ชื่อทุกคนเป็นชื่อสมมติ รหัสผ่านทุกบัญชี demo-pass-1234 — รันซ้ำได้ (ลบห้องเก่าของหัวห้องตัวอย่างก่อน)
 */

use App\Models\MeetingLimit;
use App\Models\MeetingParticipant;
use App\Models\MeetingRoom;
use App\Models\Setting;
use App\Models\User;
use App\Services\GpSplitService;
use App\Services\Meeting\MeetingActivities;
use App\Services\Meeting\MeetingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// ด่านกันพลาด: local + ฐานชื่อมี demo เท่านั้น
if (! app()->environment('local') || ! str_contains(strtolower((string) DB::getDatabaseName()), 'demo')) {
    fwrite(STDERR, "ปฏิเสธ: ใช้ได้เฉพาะ APP_ENV=local และฐานข้อมูลที่ชื่อมีคำว่า demo\n");
    exit(1);
}

$idsPath = sys_get_temp_dir().'/classroom-guide-meeting.json';
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--ids=(.*)$/', $arg, $m)) {
        $idsPath = $m[1];
    }
}

/** สร้าง/อัปเดตผู้ใช้ตัวอย่าง */
function meetingDemoUser(string $key, string $name, string $role = 'user'): User
{
    $user = User::query()->where('email', $key.'-demo@example.test')->first() ?? new User;
    $user->forceFill([
        'name' => $name, 'email' => $key.'-demo@example.test', 'password' => Hash::make('demo-pass-1234'),
        'email_verified_at' => now(), 'role' => $role, 'phone' => '0812345678',
    ])->save();

    return $user->fresh();
}

// ไม่มีซูเปอร์แอดมิน = ทุกหน้าถูกพาไปหน้าติดตั้งระบบ
meetingDemoUser('admin', 'แอดมินตัวอย่าง', 'super_admin');
$opener = meetingDemoUser('meet-opener', 'อรทัย ใจดี');   // เปิดห้องใหม่จากหน้าเว็บตอนถ่ายภาพ จึงต้องยังไม่มีห้อง
$host = meetingDemoUser('meet-host', 'อรทัย ใจดี');
$members = [];
foreach (['somchai' => 'สมชาย มั่นคง', 'mali' => 'มะลิ แสนสุข', 'thana' => 'ธนา รุ่งเรือง', 'pim' => 'พิมพ์ใจ งามดี', 'wira' => 'วีระ ขยันยิ่ง', 'nida' => 'นิดา พรดี'] as $key => $name) {
    $members[$key] = meetingDemoUser('meet-'.$key, $name);
}
Setting::set(GpSplitService::KEY_KEYMEN_USER_IDS, json_encode([$opener->id, $host->id]));
Cache::flush();

MeetingRoom::query()->whereIn('host_id', [$opener->id, $host->id])->get()->each->delete();
// ห้องตัวอย่างเปิดวันเดียวกันหลายห้อง เกินโควตาต่อวันที่ตั้งมา
MeetingLimit::current()->update(['daily_rooms' => 50]);

$ids = ['rooms' => [], 'people' => [], 'names' => ['host' => $host->name] + array_map(fn (User $u) => $u->name, $members)];
$meetings = app(MeetingService::class);
$base = ['theme' => 'royal', 'mute_on_join' => true, 'allow_unmute' => true, 'allow_camera' => true, 'allow_share' => false, 'allow_chat' => true];
foreach ([
    'gate' => ['title' => 'อบรมสมาชิกใหม่', 'waiting_room' => true],
    'door' => ['title' => 'อบรมสมาชิกใหม่', 'waiting_room' => true],
    'slides' => ['title' => 'ประชุมทีมประจำสัปดาห์'],
    'quiet' => ['title' => 'บรรยายพิเศษ', 'allow_unmute' => false, 'theme' => 'pavilion'],
    'spot' => ['title' => 'ประชุมทีมประจำสัปดาห์'],
    'record' => ['title' => 'ประชุมทีมประจำสัปดาห์'],
    'file' => ['title' => 'ประชุมทีมประจำสัปดาห์'],
    'poll' => ['title' => 'ประชุมทีมประจำสัปดาห์'],
    'wheel' => ['title' => 'ประชุมทีมประจำสัปดาห์'],
    'timer' => ['title' => 'ประชุมทีมประจำสัปดาห์'],
    'later' => ['title' => 'ประชุมทีมประจำสัปดาห์', 'starts_at' => now()->addDay()->setTime(19, 0)],
    'main' => ['title' => 'ประชุมทีมประจำสัปดาห์'],
] as $key => $over) {
    $room = $meetings->create($host, array_merge($base, $over));
    $ids['rooms'][$key] = $room->code;
    $ids['people'][$key] = ['host' => $room->participants()->where('user_id', $host->id)->value('id')];
    foreach ($members as $name => $user) {
        // ห้องที่ต้องรออนุมัติ: door = นิดายังไม่ได้ขอเข้า (ใช้ถ่ายหน้ารอ) · gate = พิมพ์ใจกับวีระรออยู่
        if (in_array($key, ['gate', 'door'], true) && $name === 'nida') {
            continue;
        }
        $waiting = $key === 'gate' && in_array($name, ['pim', 'wira'], true);
        $ids['people'][$key][$name] = $room->participants()->create([
            'user_id' => $user->id, 'state' => $waiting ? MeetingParticipant::WAITING : MeetingParticipant::ADMITTED, 'asked_at' => now(),
        ])->id;
    }
}

// โพลที่เปิดอยู่และมีคนโหวตไปบ้างแล้ว
$activities = app(MeetingActivities::class);
$pollRoom = MeetingRoom::where('code', $ids['rooms']['poll'])->firstOrFail();
$activities->startPoll($pollRoom, 'ประชุมครั้งหน้าวันไหนดี', ['วันเสาร์เช้า', 'วันเสาร์บ่าย', 'วันอาทิตย์เช้า']);
foreach (['mali' => 0, 'thana' => 0, 'pim' => 2, 'wira' => 1] as $name => $choice) {
    $activities->vote($pollRoom, MeetingParticipant::findOrFail($ids['people']['poll'][$name]), $pollRoom->activities['poll']['id'], $choice);
}

file_put_contents($idsPath, json_encode($ids, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo 'ids → '.$idsPath."\n";
