<?php

namespace Tests\Unit\Services;

use App\Jobs\ProcessBufferedChatMessageJob;
use App\Services\Fortune\DurableCache;
use App\Services\Fortune\MessageBuffer;
use App\Services\Fortune\ReplyTokenVault;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * 🛟 (2026-11-15) ข้อความลูกค้าที่พักรอตอบต้องรอดจาก `cache:clear` ตอน deploy
 *
 * เคสจริง: ลูกค้า LINE พิมพ์ 20:55:38 · deploy รัน cache:clear ~20:55:46 · job 20:56:16 เจอ buffer ว่าง
 * แล้ว log ว่า "buffer ยังใหม่ → skip" — บอทไม่ตอบ และ log ไม่บอกว่าข้อความหาย
 *
 * เทสต์ไม่มี redis จริง จึงจำลอง "cache หลัก" กับ "ที่เก็บ durable" เป็น array store คนละตัว
 * (ชื่อ store ตรงกับ prod) แล้วสั่ง cache:clear ของจริง — ไม่แตะฐานข้อมูล
 */
class MessageBufferSurvivesDeployTest extends TestCase
{
    private const USER = 'Ub6363e128463d3ea8178629fff510067';

    /** จำลอง prod: cache หลักชื่อ redis + store durable แยกตัว */
    private function useProdLikeStores(): void
    {
        config([
            'cache.default' => 'redis',
            'cache.stores.redis' => ['driver' => 'array', 'serialize' => false],
            'cache.stores.durable' => ['driver' => 'array', 'serialize' => false],
        ]);
        Cache::forgetDriver('redis');
        Cache::forgetDriver('durable');
    }

    public function test_durable_store_is_not_the_cache_connection_that_deploy_flushes(): void
    {
        // ค่าใน config จริง — ถ้ามีคนย้าย durable กลับไป connection ของ cache บั๊กเดิมจะกลับมา
        $this->assertSame('redis', config('cache.stores.durable.driver'));
        $this->assertSame('default', config('cache.stores.durable.connection'));
        $this->assertNotSame(
            config('cache.stores.redis.connection'),
            config('cache.stores.durable.connection'),
        );
    }

    public function test_non_redis_default_keeps_using_the_default_store(): void
    {
        // dev/เทสต์ (array, file) — ไม่มี store แยก พฤติกรรมเดิมทุกอย่าง
        $this->assertSame(Cache::store(), DurableCache::store());
    }

    public function test_buffered_message_survives_cache_clear(): void
    {
        $this->useProdLikeStores();
        $buffer = app(MessageBuffer::class);

        $buffer->append('chat', self::USER, 'อันนี้ไม่ใช่ของวันนี้นี่ครับ');
        Cache::put('ordinary-cached-setting', 'x', 300);

        Artisan::call('cache:clear');

        // ของใน cache ปกติถูกล้างตามที่ deploy ต้องการ
        $this->assertNull(Cache::get('ordinary-cached-setting'));
        // แต่ข้อความลูกค้ายังอยู่
        $this->assertCount(1, $buffer->peek('chat', self::USER));
        $this->assertSame('อันนี้ไม่ใช่ของวันนี้นี่ครับ', $buffer->flush('chat', self::USER)['combined']);
    }

    public function test_reply_token_survives_cache_clear(): void
    {
        $this->useProdLikeStores();

        ReplyTokenVault::remember('line', self::USER, 'reply-token-abc');
        Artisan::call('cache:clear');

        // token หาย = คำตอบกลายเป็น push (โควต้า 300/เดือน) ทั้งที่ตอบฟรีได้
        $this->assertSame('reply-token-abc', ReplyTokenVault::take('line', self::USER));
    }

    public function test_flushed_marker_tells_answered_apart_from_lost(): void
    {
        $buffer = app(MessageBuffer::class);

        // ยังไม่เคยมีอะไร — ไม่ใช่ "ตอบไปแล้ว"
        $this->assertFalse($buffer->wasRecentlyFlushed('chat', self::USER));

        $buffer->append('chat', self::USER, 'ข้อความแรก');
        $this->assertFalse($buffer->wasRecentlyFlushed('chat', self::USER));

        $buffer->flush('chat', self::USER);
        $this->assertTrue($buffer->wasRecentlyFlushed('chat', self::USER));

        // ข้อความชุดใหม่เข้ามา ป้ายของชุดเก่าต้องหาย ไม่งั้นข้อความใหม่ที่หายจะถูกมองว่า "ตอบไปแล้ว"
        $buffer->append('chat', self::USER, 'ข้อความชุดใหม่');
        $this->assertFalse($buffer->wasRecentlyFlushed('chat', self::USER));

        // แอดมินล้างเอง = ตั้งใจ ไม่ใช่ข้อความหาย
        $buffer->clear('chat', self::USER);
        $this->assertTrue($buffer->wasRecentlyFlushed('chat', self::USER));
        $this->assertSame([], $buffer->peek('chat', self::USER));
    }

    public function test_flushing_an_empty_buffer_does_not_claim_it_was_answered(): void
    {
        $buffer = app(MessageBuffer::class);

        $this->assertSame(0, $buffer->flush('chat', self::USER)['count']);
        $this->assertFalse($buffer->wasRecentlyFlushed('chat', self::USER));
    }

    public function test_job_warns_when_the_buffer_vanished_before_it_ran(): void
    {
        Log::spy();

        // ไม่มี buffer และไม่มีป้าย flush = ข้อความลูกค้าหายก่อนถึงมือ AI
        (new ProcessBufferedChatMessageJob('line', self::USER, 30))->handle();

        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context = []) => str_contains($message, 'buffer หาย')
                && ($context['user_id'] ?? null) === self::USER
                && ($context['platform'] ?? null) === 'line')
            ->once();
    }

    public function test_job_stays_quiet_when_a_sibling_job_already_answered(): void
    {
        Log::spy();
        $buffer = app(MessageBuffer::class);

        $buffer->append('chat', self::USER, 'สวัสดีค่ะ');
        $buffer->flush('chat', self::USER);

        // job ตัวท้ายของชุดเดียวกัน — ว่างเพราะตอบไปแล้ว ต้องไม่ร้องเตือน
        (new ProcessBufferedChatMessageJob('line', self::USER, 30))->handle();

        Log::shouldNotHaveReceived('warning');
    }

    public function test_job_still_waits_while_the_buffer_is_inside_its_window(): void
    {
        Log::spy();
        $buffer = app(MessageBuffer::class);

        $buffer->append('chat', self::USER, 'เพิ่งพิมพ์');

        (new ProcessBufferedChatMessageJob('line', self::USER, 30))->handle();

        // ยังไม่ครบหน้าต่าง → ไม่ flush ไม่เตือน ข้อความยังรออยู่
        Log::shouldNotHaveReceived('warning');
        $this->assertCount(1, $buffer->peek('chat', self::USER));
        $this->assertFalse($buffer->wasRecentlyFlushed('chat', self::USER));
    }
}
