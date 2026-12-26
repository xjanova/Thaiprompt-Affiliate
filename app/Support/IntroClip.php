<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * คลิปแนะนำไทยพร้อม (น้องพร้อม) — ที่เดียวที่ตัดสินว่าหน้าแรกและหน้า /app/intro ของแอปเล่นไฟล์ไหน
 *
 * ลำดับ: 1) settings.intro_video_url / intro_video_poster ที่หลังบ้านตั้ง
 *        2) คลิปรุ่นใหม่ ถ้าไฟล์อยู่บนเซิร์ฟเวอร์แล้ว
 *        3) คลิปรุ่นแรก
 * ไฟล์อยู่ใน storage/app/public/videos/intro/ (deploy ไม่ลบ และไม่อยู่ใน git) จึงต้องเช็คก่อน
 * ไม่งั้นช่วงที่โค้ดขึ้นก่อนไฟล์ หน้าแรกจะเปิดคลิปไม่ได้
 */
class IntroClip
{
    private const DIR = 'videos/intro/';

    /** ใหม่ → เก่า · minutes = ความยาวโดยประมาณที่บอกคนดู */
    private const VERSIONS = [
        ['file' => 'thaiprompt-intro-v2.mp4', 'poster' => 'intro_poster_v2.jpg', 'minutes' => '1 นาที'],
        ['file' => 'thaiprompt-intro-v1.mp4', 'poster' => 'intro_poster.jpg', 'minutes' => '2 นาที'],
    ];

    /**
     * @return array{url:string,poster:string,minutes:?string} minutes = null เมื่อหลังบ้านตั้งคลิปเอง (ไม่รู้ความยาว)
     */
    public static function current(): array
    {
        $clip = self::stored();
        $url = (string) Setting::get('intro_video_url');
        $poster = (string) Setting::get('intro_video_poster');

        return [
            'url' => $url ?: asset('storage/'.self::DIR.$clip['file']),
            'poster' => $poster ?: asset('storage/'.self::DIR.$clip['poster']).'?v=2',
            'minutes' => $url === '' ? $clip['minutes'] : null,
        ];
    }

    /**
     * รุ่นใหม่สุดที่มีทั้งคลิปและภาพปกบนเซิร์ฟเวอร์
     *
     * @return array{file:string,poster:string,minutes:string}
     */
    private static function stored(): array
    {
        $disk = Storage::disk('public');
        foreach (self::VERSIONS as $clip) {
            if ($disk->exists(self::DIR.$clip['file']) && $disk->exists(self::DIR.$clip['poster'])) {
                return $clip;
            }
        }

        return self::VERSIONS[array_key_last(self::VERSIONS)];
    }
}
