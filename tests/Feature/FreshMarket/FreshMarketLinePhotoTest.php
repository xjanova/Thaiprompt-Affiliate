<?php

namespace Tests\Feature\FreshMarket;

use App\Models\FreshMarketConversation;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\User;
use App\Services\FreshMarketChannelManager;
use App\Services\FreshMarketLineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesKycPhotos;
use Tests\TestCase;

/**
 * 📸 (2026-12-26) ส่งรูปเข้า LINE ตลาดไทยพร้อมต้องได้คำตอบเสมอ
 *
 * เดิมบอตเรียก ImageUploadService::uploadFromContent() ที่ไม่มีอยู่ → \Error หลุด catch (\Exception)
 * ทุกคนที่ส่งรูป (ร้านและผู้ซื้อ) เจอความเงียบ และลงขายผ่าน LINE ไม่ได้เลย เพราะต้องมีรูปอย่างน้อย 1 รูป
 */
class FreshMarketLinePhotoTest extends TestCase
{
    use MakesKycPhotos;
    use RefreshDatabase;

    private const LINE_ID = 'Ucccccccccccccccccccccccccccccccc';

    /** @var array<string, mixed> เนื้อรูปตาม message id (ไบต์ · รหัส HTTP · หรือ callable) */
    private array $photos = [];

    /** @var array<int, string> message id ที่บอตไปดาวน์โหลดจาก LINE */
    private array $downloads = [];

    /** @var array<int, string> ข้อความที่บอตตอบ เรียงตามลำดับ */
    private array $replies = [];

    private int $sent = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('public');
        URL::forceRootUrl('https://market.test');
        URL::forceScheme('https');

        FreshMarketSetting::query()->delete();
        FreshMarketSetting::clearCache();
        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ', 'ai_provider' => 'groq', 'ai_model' => 'x', 'platform_fee_percentage' => 10,
            'fee_mode' => 'percentage', 'line_channel_id' => '1234567890',
        ])->setLineCredentials('test-secret', 'test-token');
        FreshMarketSetting::clearCache();

        Http::fake(function (Request $request) {
            if (preg_match('~api-data\.line\.me/v2/bot/message/([^/]+)/content~', $request->url(), $m)) {
                $this->downloads[] = $m[1];
                $photo = $this->photos[$m[1]] ?? $this->kycPhoto(800, 600);
                $photo = is_callable($photo) ? $photo() : $photo;

                return is_int($photo) ? Http::response('', $photo) : Http::response($photo, 200, ['Content-Type' => 'image/jpeg']);
            }
            if (str_contains($request->url(), '/message/reply')) {
                $this->replies[] = (string) data_get($request->data(), 'messages.0.text');
            }

            return Http::response([]);
        });
    }

    /** @param array<int, array<string, mixed>> $messages */
    private function send(array ...$messages): void
    {
        $events = array_map(fn (array $message): array => [
            'type' => 'message',
            'webhookEventId' => 'evt-'.(++$this->sent),
            'replyToken' => 'reply-'.$this->sent,
            'source' => ['type' => 'user', 'userId' => self::LINE_ID],
            'message' => $message + ['id' => 'm-'.$this->sent],
        ], $messages);
        $body = (string) json_encode(['destination' => 'Uxxx', 'events' => $events]);
        $headers = $this->transformHeadersToServerVars([
            'X-Line-Signature' => base64_encode(hash_hmac('sha256', $body, 'test-secret', true)),
            'Content-Type' => 'application/json',
        ]);

        $this->call('POST', route('webhook.line.taladsod'), [], [], [], $headers, $body)->assertOk();
    }

    private function photo(string $id): array
    {
        return ['type' => 'image', 'id' => $id];
    }

    private function seller(array $overrides = []): FreshMarketSeller
    {
        $seller = FreshMarketSeller::create([
            'user_id' => User::factory()->create()->id, 'shop_name' => 'ร้านป้าแดง', 'phone' => '0812345678', 'address' => 'ตลาดทดสอบ',
            'latitude' => 13.75, 'longitude' => 100.5, 'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'subscription_type' => 'free',
        ]);
        $seller->forceFill(array_merge(['line_user_id' => self::LINE_ID, 'phone_verified_at' => now()], $overrides))->save();

        return $seller;
    }

    private function talk(string $state = FreshMarketConversation::STATE_IDLE, array $context = [], ?FreshMarketSeller $seller = null): FreshMarketConversation
    {
        return FreshMarketConversation::create([
            'line_user_id' => self::LINE_ID, 'user_id' => $seller?->user_id, 'seller_id' => $seller?->id, 'role' => 'buyer',
            'conversation_state' => $state, 'state_updated_at' => now(), 'context' => $context,
        ]);
    }

    private function listingImages(FreshMarketConversation $talk): array
    {
        return $talk->fresh()->getFlowContext('listing')['images'] ?? [];
    }

    // ── ร้านส่งรูปสินค้า ──────────────────────────────────────────

    public function test_a_ready_seller_starts_a_listing_by_sending_a_photo(): void
    {
        $talk = $this->talk(seller: $this->seller());
        $this->photos['p1'] = $this->kycPhoto(3000, 2000);

        $this->send($this->photo('p1'));

        $this->assertStringContainsString('ได้รับรูปที่ 1', $this->replies[0]);
        $this->assertSame(FreshMarketConversation::STATE_LISTING_PHOTOS, $talk->fresh()->conversation_state);

        // เก็บเป็น JPG ที่ย่อแล้ว (LINE ไม่รับ WebP) และบันทึกเป็น path แบบเดียวกับรูปที่อัปโหลดจากเว็บ/แอป
        [$url] = $this->listingImages($talk);
        $this->assertMatchesRegularExpression('#^/storage/fresh-market/[A-Za-z0-9]{40}\.jpg$#', $url);
        $size = getimagesizefromstring((string) Storage::disk('public')->get(substr($url, strlen('/storage/'))));
        $this->assertSame([1600, 'image/jpeg'], [$size[0], $size['mime']]);
    }

    public function test_five_photos_sent_at_once_are_all_kept_and_a_sixth_is_refused_politely(): void
    {
        $talk = $this->talk(FreshMarketConversation::STATE_LISTING_PHOTOS, ['listing' => ['images' => [], 'image_count' => 0]], $this->seller());

        $this->send(...array_map(fn (int $i) => $this->photo("p{$i}"), range(1, 5)));

        $this->assertCount(5, $this->replies);
        $this->assertCount(5, array_unique($this->listingImages($talk)));
        $this->assertStringContainsString('5 รูปครบ', $this->replies[4]);
        $this->assertSame(FreshMarketConversation::STATE_LISTING_DETAILS, $talk->fresh()->conversation_state);

        // รูปที่ 6: ไม่ดาวน์โหลด ไม่เก็บไฟล์ และไม่บอกให้พิมพ์ "เสร็จ" (ขั้นนี้คำนั้นจะกลายเป็นชื่อสินค้า)
        $this->send($this->photo('p6'));
        $this->assertStringContainsString('สูงสุด 5 รูป', $this->replies[5]);
        $this->assertStringNotContainsString('เสร็จ', $this->replies[5]);
        $this->assertNotContains('p6', $this->downloads);
        $this->assertCount(5, Storage::disk('public')->allFiles('fresh-market'));
    }

    /** รูปที่สองเข้ามาเสร็จก่อน ระหว่างที่รูปแรกยังดาวน์โหลดอยู่ */
    public function test_photos_handled_at_the_same_time_do_not_overwrite_each_other(): void
    {
        $talk = $this->talk(seller: $this->seller());
        $this->photos['slow'] = function (): string {
            (new FreshMarketChannelManager)->processImage(self::LINE_ID, 'fast');

            return $this->kycPhoto(640, 480);
        };

        $this->send($this->photo('slow'));

        $this->assertCount(2, $this->listingImages($talk));
        $this->assertStringContainsString('ได้รับรูปที่ 2', $this->replies[0]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function badPhotos(): array
    {
        return [
            'ดาวน์โหลดจาก LINE ไม่ได้' => ['missing', 'ไม่สามารถรับรูปภาพได้'],
            'ไฟล์เสีย' => ['broken', 'เปิดรูปนี้ไม่ได้'],
            'ความละเอียดสูงเกินไป' => ['huge', 'ความละเอียดสูงเกินไป'],
        ];
    }

    #[DataProvider('badPhotos')]
    public function test_one_bad_photo_is_explained_and_the_next_one_still_works(string $kind, string $expected): void
    {
        $talk = $this->talk(FreshMarketConversation::STATE_LISTING_PHOTOS, ['listing' => ['images' => [], 'image_count' => 0]], $this->seller());
        $this->photos['bad'] = ['missing' => 404, 'broken' => 'not an image', 'huge' => $this->hugePngHeader()][$kind];

        $this->send($this->photo('bad'), $this->photo('good'));

        $this->assertStringContainsString($expected, $this->replies[0]);
        $this->assertStringContainsString('ได้รับรูปที่ 1', $this->replies[1]);
        $this->assertCount(1, $this->listingImages($talk));
    }

    public function test_the_photo_from_line_ends_up_on_the_listing(): void
    {
        $seller = $this->seller();
        $talk = $this->talk(seller: $seller);
        $this->send($this->photo('p1'));
        [$url] = $this->listingImages($talk);

        $talk->fresh()->update(['conversation_state' => FreshMarketConversation::STATE_LISTING_REVIEW, 'context' => ['listing' => [
            'images' => [$url], 'image_count' => 1, 'title' => 'ผักบุ้งจีน', 'price' => 25, 'unit' => 'กำ', 'latitude' => 13.75, 'longitude' => 100.5,
        ]]]);
        $this->send(['type' => 'text', 'text' => 'ยืนยัน']);

        $listing = FreshMarketListing::where('seller_id', $seller->id)->firstOrFail();
        $this->assertSame([$url, [$url]], [$listing->main_image_url, $listing->images]);
    }

    public function test_the_review_card_shows_the_photo_with_a_full_link(): void
    {
        $flex = (new FreshMarketLineService)->buildListingReviewFlex(['title' => 'ผักบุ้ง', 'price' => 25, 'images' => ['/storage/fresh-market/a.jpg']]);
        $this->assertSame('https://market.test/storage/fresh-market/a.jpg', $flex['hero']['url']);

        // รูปที่ LINE ไม่รับ = การ์ดไม่มีรูป ดีกว่าทั้งการ์ดโดนปฏิเสธ
        $flex = (new FreshMarketLineService)->buildListingReviewFlex(['title' => 'ผักบุ้ง', 'price' => 25, 'images' => ['/storage/fresh-market/a.webp']]);
        $this->assertArrayNotHasKey('hero', $flex);
    }

    // ── คนที่ไม่ได้กำลังลงขาย ─────────────────────────────────────

    public function test_a_buyer_photo_is_answered_without_keeping_it_or_starting_a_shop(): void
    {
        $talk = $this->talk();

        $this->send($this->photo('p1'));

        $this->assertStringContainsString('ช่วยเรื่องไหน', $this->replies[0]);
        $this->assertStringContainsString('สลิป', $this->replies[0]);
        $this->assertSame(FreshMarketConversation::STATE_IDLE, $talk->fresh()->conversation_state);
        $this->assertSame([], $this->downloads);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, FreshMarketSeller::count());
    }

    /** ส่งรูปต้องไม่เป็นทางลัดข้ามการยืนยันเบอร์ หรือให้ร้านที่ถูกระงับลงขายต่อได้ */
    public function test_a_photo_does_not_skip_the_seller_checks(): void
    {
        foreach ([['phone_verified_at' => null], ['is_suspended' => true], ['is_active' => false]] as $i => $state) {
            FreshMarketConversation::query()->delete();
            FreshMarketSeller::query()->forceDelete();
            $talk = $this->talk(seller: $this->seller($state));

            $this->send($this->photo('p1'));

            $this->assertStringContainsString('ช่วยเรื่องไหน', $this->replies[$i]);
            $this->assertSame(FreshMarketConversation::STATE_IDLE, $talk->fresh()->conversation_state);
        }
    }

    public function test_a_slip_sent_while_ordering_gets_an_answer_and_the_order_stays(): void
    {
        foreach (['order_quantity', 'order_review', 'order_tracking'] as $i => $state) {
            FreshMarketConversation::query()->delete();
            $talk = $this->talk($state, ['order' => ['listing_id' => 5, 'review_token' => 'abc']]);

            $this->send($this->photo('slip'));

            $this->assertStringContainsString('สลิปเติมเงิน แนบในแชทนี้ไม่ได้', $this->replies[$i], $state);
            $this->assertSame($state, $talk->fresh()->conversation_state);
            $this->assertSame('abc', $talk->fresh()->getFlowContext('order')['review_token']);
        }
        $this->assertSame([], $this->downloads);
    }

    // ── ไม่มีข้อความไหนเงียบ ───────────────────────────────────────

    public function test_every_kind_of_message_gets_a_reply(): void
    {
        $kinds = [
            ['type' => 'sticker', 'packageId' => '1', 'stickerId' => '1'],
            ['type' => 'video'], ['type' => 'audio'], ['type' => 'file', 'fileName' => 'a.pdf'],
            ['type' => 'location', 'latitude' => 13.75, 'longitude' => 100.5, 'address' => 'กรุงเทพ'],
        ];
        foreach ($kinds as $i => $message) {
            Cache::flush(); // คนละช่วงเวลา ไม่ใช่ส่งรัว
            $this->send($message);
            $this->assertCount($i + 1, $this->replies, $message['type']);
            $this->assertNotSame('', $this->replies[$i], $message['type']);
        }
    }

    public function test_an_unexpected_crash_is_apologised_for_and_the_next_message_still_works(): void
    {
        $this->talk();
        $crash = true;
        FreshMarketConversation::retrieved(function () use (&$crash): void {
            if ($crash) {
                $crash = false;
                throw new \Error('Call to undefined method');
            }
        });

        $this->send($this->photo('p1'), $this->photo('p2'));

        $this->assertStringContainsString('ระบบขัดข้องชั่วคราว', $this->replies[0]);
        $this->assertStringContainsString('ช่วยเรื่องไหน', $this->replies[1]);
    }
}
