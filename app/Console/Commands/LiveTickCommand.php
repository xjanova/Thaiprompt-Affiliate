<?php

namespace App\Console\Commands;

use App\Models\LiveSession;
use App\Models\LiveSessionOutput;
use App\Services\Live\CloudflareStreamService;
use App\Services\Live\LiveRestreamService;
use App\Services\Live\LiveSessionService;
use App\Services\Live\LiveSettings;
use App\Services\Live\LiveViewerService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * งานรายนาทีของไลฟ์สด
 *
 * 1) แอดมินปิดระบบไลฟ์ (live.enabled) → จบทุกไลฟ์ที่ค้างอยู่ (หยุดปลายทางส่งต่อและการคิดค่าบริการ)
 * 2) จบไลฟ์ที่เกินเวลาสูงสุด (live.max_duration_minutes)
 * 3) จบไลฟ์ที่สัญญาณหาย — "สัญญาณชีพ" ของผู้ไลฟ์ (แถว host:{user_id} ใน live_viewers) เงียบเกิน HOST_TIMEOUT_MINUTES
 *    สัญญาณชีพมาจาก:
 *      - แอปผู้ขายที่ถามสถานะซ้ำ (ทุกโหมด)
 *      - หน้าส่งภาพ ทุก 30 วิ ระหว่างส่งภาพ (โหมดกล้องในแอป/WHIP)
 *      - โหมด RTMPS: งานนี้ถาม Cloudflare ว่าช่องรับภาพยังมีภาพเข้าอยู่ไหม (connected/reconnected = ต่ออายุ)
 *        ⇒ ปิดตัวเข้ารหัส (เช่น OBS) และปิดแอปโดยไม่กดจบ ก็จบเองใน ~10 นาที ไม่ปล่อยให้ค่าส่งต่อไหลถึงเวลาสูงสุด
 *        ถาม Cloudflare ไม่ได้ (API ล้ม/ยังไม่ตั้งค่า) = ไม่จบไลฟ์ในรอบนั้น และไม่ต่ออายุ
 * 4) คิดค่าส่งต่อรายนาทีของปลายทางที่กำลังส่งอยู่ — เฉพาะตอนสัญญาณยังสด (เงินไม่พอ = หยุดเฉพาะปลายทางนั้น)
 *    ไลฟ์ที่จบเพราะสัญญาณหาย คิดค่าส่งต่อถึง "สัญญาณครั้งสุดท้าย" ไม่ใช่ถึงเวลาที่งานนี้มาตรวจเจอ
 * 5) นับคนดูใหม่ (เผื่อไม่มีใครถามสถานะในรอบนั้น)
 *
 * ไลฟ์แต่ละรายการแยก try/catch — รายการหนึ่งพังต้องไม่ลากรายการอื่น
 */
class LiveTickCommand extends Command
{
    /** สัญญาณชีพเงียบเกินกี่นาทีถือว่าหลุด (เผื่อให้ตัวเข้ารหัสที่หลุดต่อกลับมาได้) */
    public const HOST_TIMEOUT_MINUTES = 10;

    /** สัญญาณชีพใหม่กว่านี้ = ยังส่งภาพอยู่ คิดค่าส่งต่อได้ */
    public const SIGNAL_FRESH_SECONDS = 150;

    protected $signature = 'live:tick';

    protected $description = 'ดูแลไลฟ์ที่กำลังออกอากาศ: จบอัตโนมัติ คิดค่าส่งต่อ นับคนดู';

    public function handle(
        LiveSettings $settings,
        LiveSessionService $sessions,
        LiveRestreamService $restream,
        LiveViewerService $viewers,
        CloudflareStreamService $cloudflare,
    ): int {
        $maxMinutes = $settings->maxDurationMinutes();
        $enabled = $settings->enabled();
        $ended = 0;
        $charged = 0.0;

        LiveSession::where('status', LiveSession::STATUS_LIVE)->orderBy('id')->chunkById(100, function ($chunk) use ($sessions, $restream, $viewers, $cloudflare, $maxMinutes, $enabled, &$ended, &$charged) {
            foreach ($chunk as $session) {
                try {
                    $startedAt = $session->started_at ?? $session->updated_at ?? now();

                    if (! $enabled) {
                        $sessions->end($session, 'disabled');
                        $ended++;

                        continue;
                    }

                    if ($startedAt->lte(now()->subMinutes($maxMinutes))) {
                        $sessions->end($session, 'max_duration');
                        $ended++;

                        continue;
                    }

                    [$lastSeen, $apiDown] = $this->signal($session, $viewers, $cloudflare, $startedAt);

                    if (! $apiDown && $lastSeen->lte(now()->subMinutes(self::HOST_TIMEOUT_MINUTES))) {
                        // หยุดปลายทางส่งต่อ ณ เวลาสัญญาณสุดท้ายก่อน แล้วจึงจบไลฟ์ (ช่วงที่เผื่อรอไม่มีภาพส่งออก ไม่คิดเงิน)
                        $restream->stopAll($session, 'host_timeout', $lastSeen);
                        $sessions->end($session, 'host_timeout');
                        $ended++;

                        continue;
                    }

                    // คิดค่าส่งต่อเฉพาะตอนสัญญาณยังสด — เงียบอยู่ = รอดูก่อน (กลับมา = คิดต่อ · หายถาวร = คิดถึงสัญญาณสุดท้าย)
                    if ($lastSeen->gte(now()->subSeconds(self::SIGNAL_FRESH_SECONDS))) {
                        foreach (LiveSessionOutput::where('live_session_id', $session->id)->where('status', LiveSessionOutput::STATUS_ACTIVE)->get() as $output) {
                            $charged += $restream->settle($output);
                        }
                    }

                    $viewers->refreshCount($session, true);
                } catch (\Throwable $e) {
                    Log::error('live:tick failed for session', ['live_session_id' => $session->id, 'error' => $e->getMessage()]);
                }
            }
        });

        $this->info("จบไลฟ์อัตโนมัติ {$ended} รายการ · คิดค่าส่งต่อ ".number_format($charged, 2).' บาท');

        return self::SUCCESS;
    }

    /**
     * สัญญาณชีพล่าสุดของไลฟ์นี้
     *
     * @return array{0: Carbon, 1: bool} [เวลาที่เห็นสัญญาณครั้งสุดท้าย (ไม่เคยเห็น = เวลาเริ่มไลฟ์), ถาม Cloudflare ไม่ได้ในรอบนี้]
     */
    private function signal(LiveSession $session, LiveViewerService $viewers, CloudflareStreamService $cloudflare, Carbon $startedAt): array
    {
        $apiDown = false;

        // โหมด RTMPS: ตัวเข้ารหัสภายนอกส่งภาพได้โดยไม่ต้องเปิดแอป → ถาม Cloudflare ว่ายังมีภาพเข้าอยู่ไหม
        if ($session->ingest_mode !== LiveSession::INGEST_WHIP && $session->cf_input_uid) {
            $state = $cloudflare->liveInputState((string) $session->cf_input_uid);

            if ($state === null) {
                $apiDown = true; // ตัดสินไม่ได้ → ไม่จบไลฟ์รอบนี้ และไม่ต่ออายุ
            } elseif (in_array($state, CloudflareStreamService::STATES_CONNECTED, true)) {
                $viewers->touchHost($session);
            }
        }

        $lastSeen = $viewers->hostLastSeen($session);
        if ($lastSeen === null || $lastSeen->lt($startedAt)) {
            $lastSeen = $startedAt->copy();
        }

        // มีสัญญาณจากแอป/หน้าส่งภาพสดๆ อยู่แล้ว = ตัดสินได้แม้ Cloudflare ถามไม่ได้
        if ($apiDown && $lastSeen->gte(now()->subSeconds(self::SIGNAL_FRESH_SECONDS))) {
            $apiDown = false;
        }

        return [$lastSeen, $apiDown];
    }
}
