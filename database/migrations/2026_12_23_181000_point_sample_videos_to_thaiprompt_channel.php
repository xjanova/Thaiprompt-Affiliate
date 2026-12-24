<?php

use App\Models\SiteSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** ช่องตัวอย่างเดิม (url ที่ seed ไว้) => ชื่อและคำอธิบายใหม่ */
    private const CHANNELS = [
        'https://www.youtube.com/c/education' => ['ไทยพร้อม: แนะนำและติดตั้งแอป', 'รู้จักไทยพร้อม และวิธีติดตั้งแอปทีละขั้น'],
        'https://www.youtube.com/c/entertainment' => ['ไทยพร้อม: ผู้ซื้อ', 'วิธีสั่งของ ติดตาม และรับของ'],
        'https://www.youtube.com/c/technology' => ['ไทยพร้อม: ร้านค้า', 'วิธีเปิดร้าน ลงสินค้า และรับออเดอร์'],
        'https://www.youtube.com/c/finance' => ['ไทยพร้อม: ไรเดอร์', 'วิธีสมัครและรับงานไรเดอร์'],
    ];

    /** คลิปตัวอย่างที่ไม่มีจริง => [รหัสคลิปในช่องเรา, ชื่อ, วินาที] */
    private const VIDEOS = [
        'example1' => ['OxC_1rogvHY', 'ไทยพร้อม แพลตฟอร์มของคนไทย เพื่อคนไทย', 160],
        'example2' => ['NzQJFZzP4z4', 'ใช้ไทยพร้อม ได้เงินจากตรงไหน', 132],
        'example3' => ['_udBGho-I3Y', 'ติดตั้งแอปบน Android ทีละขั้น', 97],
        'example4' => ['PJmT1gP8ul8', 'วิธีสั่งของในแอป ติดตาม และชวนเพื่อน', 186],
        'example5' => ['Wq5hO4o6jEs', 'ค่าส่งเริ่มต้น 10 บาท เปิดดูของก่อน ค่อยสแกนรับ', 58],
        'example6' => ['Lqxjv90dRQ4', 'เปิดร้านจนรับเงิน ครบทุกขั้นตอน', 210],
        'example7' => ['N1jXIKFsR-U', 'สอนเปิดร้าน ตอน 1: สมัครเปิดร้าน', 97],
        'example8' => ['YC3rj4fv9Fs', 'ไม่ติดโซน ไม่ติดกะ มาเป็นไรเดอร์ไทยพร้อม', 51],
        'example9' => ['NThWycUIcQA', 'สอนสมัครไรเดอร์ผ่านเว็บ ทีละขั้น', 172],
        'example10' => ['DJtmrs60RWo', 'รู้จักไทยพร้อม ไรเดอร์ ใน 1 นาที', 59],
    ];

    /** คลิปของคนอื่นที่ใส่เป็นตัวอย่างในภารกิจ => [รหัสคลิปในช่องเรา, วินาที] */
    private const MISSIONS = [
        'dQw4w9WgXcQ' => ['OxC_1rogvHY', 160],
        '9bZkp7q19f0' => ['NzQJFZzP4z4', 132],
        'kJQP7kiw5Fk' => ['PJmT1gP8ul8', 186],
        'RgKAFK5djSk' => ['HJnZffjgVBc', 210],
        'OPf0YbXqDm0' => ['DJtmrs60RWo', 59],
        'fRh_vgS2dFE' => ['Lqxjv90dRQ4', 210],
    ];

    /**
     * ลิงก์คลิปทุกจุดต้องไปช่อง YouTube ของไทยพร้อม
     *
     * แตะเฉพาะแถวที่ยังเป็นค่าตัวอย่าง แถวที่แอดมินใส่เองไม่ถูกแก้
     * ปิดการแจกเหรียญของแถวเหล่านี้ไว้ก่อน เพราะเหรียญแลกเป็นเงินบาทได้ และเดิมไม่มีใครดูคลิปตัวอย่างได้จริง
     */
    public function up(): void
    {
        $channelUrl = config('marketing_library.channel.url');

        if (Schema::hasTable('video_channels')) {
            foreach (self::CHANNELS as $old => [$name, $description]) {
                DB::table('video_channels')->where('channel_url', $old)->update([
                    'name' => $name, 'description' => $description, 'channel_url' => $channelUrl,
                    'reward_enabled' => false, 'updated_at' => now(),
                ]);
            }
        }

        if (Schema::hasTable('video_contents')) {
            foreach (self::VIDEOS as $old => [$id, $title, $seconds]) {
                DB::table('video_contents')->where('video_id', $old)->update([
                    'video_id' => $id, 'video_url' => 'https://www.youtube.com/watch?v='.$id,
                    'title' => $title, 'description' => null, 'duration_seconds' => $seconds,
                    'reward_enabled' => false, 'updated_at' => now(),
                ]);
            }
        }

        if (Schema::hasTable('video_missions')) {
            foreach (self::MISSIONS as $old => [$id, $seconds]) {
                // เทียบแบบ binary เพราะรหัสคลิปแยกตัวพิมพ์เล็ก/ใหญ่
                DB::table('video_missions')->whereRaw('BINARY video_id = ?', [$old])->update([
                    'video_id' => $id, 'video_url' => 'https://www.youtube.com/watch?v='.$id,
                    'video_duration_seconds' => $seconds,
                    'required_watch_seconds' => DB::raw('LEAST(COALESCE(required_watch_seconds, '.$seconds.'), '.$seconds.')'),
                    'updated_at' => now(),
                ]);
            }
        }

        if (Schema::hasTable('site_settings')) {
            $changed = DB::table('site_settings')
                ->where(fn ($q) => $q->whereNull('youtube_url')->orWhere('youtube_url', ''))
                ->update(['youtube_url' => $channelUrl]);
            if ($changed) {
                SiteSetting::clearCache();
            }
        }
    }

    /**
     * ไม่ย้อนกลับ: ค่าเดิมเป็นลิงก์ตัวอย่างที่ใช้งานไม่ได้
     */
    public function down(): void {}
};
