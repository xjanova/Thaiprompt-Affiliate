<?php

namespace App\Jobs;

use App\Models\FortuneTellingSetting;
use App\Services\Fortune\ChatReplyRecovery;
use App\Services\Fortune\MessageBuffer;
use App\Services\Fortune\ReplyTokenVault;
use App\Services\FortuneChannelManager;
use App\Services\FortuneConversationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * 📦 (2026-05-20 Phase 4b) Process buffered chat messages — chat path
 *
 * Flow:
 *   1. tryAIChatResponse append message ลง buffer + dispatch job (delayed N+1 sec)
 *   2. ถ้าลูกค้าพิมพ์อีก → append + dispatch อีก job
 *   3. Job แรกที่ fire หลังครบ N วิ "นับจากข้อความแรก" → flush + tryAIChatResponse (bypass buffer)
 *
 * 🌙 (2026-06-22) Fixed-window: isReadyToFlush(..., fromFirstMessage=true) → เก็บครบ N วิ
 *    จากข้อความแรกแล้วตอบทีเดียว (เพดานตายตัว ไม่ reset เมื่อลูกค้าพิมพ์ใหม่) — owner spec "เก็บแค่ N วิ"
 * Idempotent: job ตัวถัด ๆ มา peek เห็น buffer ว่าง (ถูก flush ไปแล้ว) → skip
 */
class ProcessBufferedChatMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(
        public string $platform,
        public string $userId,
        public int $windowSeconds,
    ) {
        $this->onQueue('tpix-default');
    }

    public function handle(): void
    {
        $buffer = app(MessageBuffer::class);
        $scope = 'chat';

        // 🔎 (2026-11-15) buffer ว่าง ≠ buffer ยังใหม่ — เดิม log รวมกันว่า "ยังใหม่" จึงมองไม่เห็นข้อความที่หาย
        //   ว่าง + มีป้าย "เพิ่ง flush" = job ตัวก่อนตอบไปแล้ว (ปกติ)
        //   ว่าง + ไม่มีป้าย = ข้อความลูกค้าหายก่อนถึงมือ AI → ต้องเห็นใน log (warning)
        if (empty($buffer->peek($scope, $this->userId))) {
            if ($buffer->wasRecentlyFlushed($scope, $this->userId)) {
                Log::debug('ProcessBufferedChatMessageJob: buffer ว่าง (ตอบไปแล้ว) → skip', [
                    'user_id' => $this->userId,
                ]);
            } else {
                Log::warning('ProcessBufferedChatMessageJob: buffer หาย — ข้อความลูกค้ายังไม่ได้ตอบ', [
                    'platform' => $this->platform,
                    'user_id' => $this->userId,
                    'window' => $this->windowSeconds,
                ]);
            }

            return;
        }

        // 🌙 (2026-06-22) fromFirstMessage=true → fixed window จากข้อความแรก (ไม่ reset / กันเกิน N วิ)
        if (! $buffer->isReadyToFlush($scope, $this->userId, $this->windowSeconds, true)) {
            Log::debug('ProcessBufferedChatMessageJob: buffer ยังใหม่ → skip', [
                'user_id' => $this->userId,
                'window' => $this->windowSeconds,
            ]);

            return;
        }

        $flushed = $buffer->flush($scope, $this->userId);
        $combined = $flushed['combined'];

        if (trim($combined) === '') {
            return;
        }

        // 🤫 (2026-10-06) แอดมินเทคโอเวอร์อยู่ → ทิ้งแชทค้าง (flush แล้ว — ไม่ให้ไปตอบรวบตอนจบเทคโอเวอร์)
        //    ข้อความลูกค้าอยู่ในแชทล็อกของแอดมินแล้ว · ไม่เรียก AI
        if (\App\Services\Fortune\TakeoverSendGuard::userIsTakenOver($this->platform, $this->userId)) {
            Log::info('ProcessBufferedChatMessageJob: แอดมินเทคโอเวอร์อยู่ — ทิ้งแชทค้าง ไม่เรียก AI', [
                'user_id' => $this->userId,
                'message_count' => $flushed['count'] ?? null,
            ]);

            return;
        }

        Log::info('ProcessBufferedChatMessageJob: flush + tryAIChatResponse', [
            'platform' => $this->platform,
            'user_id' => $this->userId,
            'message_count' => $flushed['count'],
            'combined_preview' => mb_substr($combined, 0, 120),
        ]);

        $recovery = app(ChatReplyRecovery::class);
        $carried = null;

        try {
            $settings = FortuneTellingSetting::getSettings();
            $service = new FortuneConversationService($settings);
            // 🩹 (2026-10-30) เดิมไม่ตั้ง → ตกเป็น default 'line' ⇒ คำถามรอแอดมินของลูกค้า FB ถูกบันทึกเป็น line
            //   ตัวกรองและยอดแยกแพลตฟอร์มในหน้าแอดมินจึงเพี้ยน (prod: 29 แถวตั้งแต่ 2026-10-01)
            //   ตอนส่งคำตอบไม่ผิดช่องทาง เพราะ controller เดา platform จากรูปแบบ id ให้อีกชั้น
            $service->setPlatform($this->platform);

            // 🛡️ (2026-06-17) ระหว่างรอ buffer (สูงสุด ~1 นาที) ถ้าลูกค้าเริ่ม "ดูดวงที่จ่ายแล้ว" ไปแล้ว
            //   → ห้ามส่ง chat reply ที่ค้างมาแทรกกลางการทำนาย (reading flow เป็นเจ้าของบทสนทนาแล้ว)
            if ($service->hasPaidActiveReading($this->userId)) {
                Log::info('ProcessBufferedChatMessageJob: paid active reading — skip buffered chat reply', [
                    'user_id' => $this->userId,
                ]);

                return;
            }

            // 🌙 (2026-10-30) มีคำถามที่ค้างจากรอบ AI ตอบไม่ทัน → ตอบรวมในรอบนี้ทีเดียว
            //   claim แล้ว retry job ของก้อนนั้นจะไม่ทำงาน ลูกค้าจึงไม่ได้คำตอบซ้ำ
            //   ทางออกไหนที่คำตอบไม่ถึงลูกค้าต้อง putBack ไม่งั้นคำถามหาย
            $count = (int) ($flushed['count'] ?? 1);
            $carried = $recovery->claim($this->platform, $this->userId);
            if ($carried !== null && $recovery->adminAlreadyAnswered($carried)) {
                $carried = null;
            }
            if ($carried !== null) {
                $combined = $recovery->mergeText($carried, $combined);
                $count += (int) ($carried['count'] ?? 1);
            }

            // เรียก tryAIChatResponse ด้วย bypassBuffer=true → ไม่เข้า buffer อีก
            //   📚 (2026-06-17) ส่ง buffered_count → AI รู้ว่านี่คือ "หลายข้อความรวมเป็นก้อนเดียว"
            //   (ร่ายยาว) → วิเคราะห์รวมแล้วตอบทีเดียว ไม่ตอบทีละบรรทัด
            $result = $service->tryAIChatResponse(
                $this->userId,
                $combined,
                null,   // userProfile — chat path resolve เอง
                ['buffered_count' => $count, 'chat_budget_ms' => $this->chatBudgetMs()],   // dmContext — จำนวนข้อความที่รวม + งบเวลา AI
                true,   // bypassBuffer
            );

            // 🌙 (2026-10-30) AI ล้มหมดงบ → ห้ามจบแบบเงียบ
            if (($result['action'] ?? null) === FortuneConversationService::ACTION_AI_CHAT_FAILED) {
                $recovery->recover($service, $this->platform, $this->userId, [
                    'text' => $combined,
                    'count' => $count,
                    'saved_question_ids' => array_values(array_filter(array_merge(
                        $carried['saved_question_ids'] ?? [],
                        [$result['saved_question_id'] ?? null]
                    ))),
                ]);

                return;
            }

            if ($result === null || empty($result['message'])) {
                Log::debug('ProcessBufferedChatMessageJob: tryAIChatResponse returned null/empty', [
                    'user_id' => $this->userId,
                ]);

                // เงียบได้เฉพาะข้อความรอบนี้ — คำถามที่ค้างยังไม่มีใครตอบ
                if ($carried !== null) {
                    $recovery->putBack($this->platform, $this->userId, $carried);
                }

                return;
            }

            // ส่ง response ผ่าน channel manager
            // 🎟️ (2026-08-26) ยืม replyToken ที่เทิร์น silent_skip ฝากไว้ → ตอบฟรี ไม่กินโควต้า push
            //   เคสจริง FTU-260826-X6106: แชทหลัง pro session หมดเวลา → job นี้ตอบ
            //   แต่ไม่มี token → push → โควต้าหมด → ลูกค้าไม่ได้รับอะไรเลย
            $sent = app(FortuneChannelManager::class)->sendResponse(
                $this->platform,
                $this->userId,
                $result,
                $this->borrowedReplyExtra()
            );

            if ($sent && $carried !== null) {
                $recovery->markAnswered($carried, (string) $result['message']);
            } elseif ($carried !== null) {
                // คำตอบนี้ตอบทั้งคำถามค้างและข้อความรอบนี้ — ส่งไม่ถึงก็ต้องเก็บไว้ทั้งก้อน
                $recovery->putBack($this->platform, $this->userId, ['text' => $combined, 'count' => $count] + $carried);
            }
        } catch (\Throwable $e) {
            Log::error('ProcessBufferedChatMessageJob: exception', [
                'user_id' => $this->userId,
                'error' => $e->getMessage(),
            ]);

            if ($carried !== null) {
                $recovery->putBack($this->platform, $this->userId, $carried);
            }
        }
    }

    /**
     * ⏱️ (2026-10-30) งบเวลา AI ของเทิร์นนี้ (มิลลิวินาที)
     *
     * LINE ต้องตอบให้ทันอายุ replyToken ไม่งั้นคำตอบกลายเป็น push · เผื่อเวลาส่ง 3 วิ
     * ที่ flush ~31 วิ เหลือ token 19 วิ ⇒ งบ 16 วิ = ลองได้ 2 คีย์
     * Facebook/Telegram ไม่มีเพดานนี้ ใช้งบเต็ม
     */
    protected function chatBudgetMs(): int
    {
        if ($this->platform !== 'line') {
            return ChatReplyRecovery::FIRST_BUDGET_MS;
        }

        $left = ReplyTokenVault::secondsLeft($this->platform, $this->userId);

        if ($left === null) {
            return 15000;
        }

        return max(8000, min(ChatReplyRecovery::FIRST_BUDGET_MS, ($left - 3) * 1000));
    }

    /**
     * 🎟️ (2026-08-26) หยิบ replyToken ที่เทิร์น webhook ฝากไว้ (ถ้ายังสด)
     *
     * ⏱️ ข้อจำกัดเวลาที่ต้องรู้: replyToken อายุ 60 วินาที
     *    หน้าต่าง debounce ของแชท (`message_debounce_seconds`) เคยตั้งไว้ **60 วิ**
     *    = เท่าอายุ token พอดี ⇒ พอ job ตื่นมา token ตายไปแล้วเสมอ
     *    ลดเหลือ 30 วิบน prod (2026-08-26) → flush ที่ ~31s + AI ~2s = ตอบราว 33s
     *    ⚠️ ถ้าจะขยับ debounce ขึ้นอีก ต้องไม่เกิน ~45 วิ ไม่งั้นกลับไปเสียเงินค่า push เหมือนเดิม
     *
     * @return array<string,string> ว่าง = ไม่มี token → caller ตกไป push ตามเดิม (ไม่มี regression)
     */
    protected function borrowedReplyExtra(): array
    {
        if ($this->platform !== 'line') {
            return [];
        }

        $token = \App\Services\Fortune\ReplyTokenVault::take($this->platform, $this->userId);

        return $token ? ['reply_token' => $token] : [];
    }
}
