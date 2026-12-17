<?php

namespace Tests\Feature\AuditFixes;

use App\Http\Controllers\Api\Admin\Fortune\FortuneReadingsController;
use App\Models\FortuneReading;
use App\Models\User;
use App\Services\Fortune\FortuneStripeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Fortune\BuildsFortuneCommissionChain;
use Tests\TestCase;

/**
 * audit: ดูดวง — ยกเลิกบิลที่จ่ายแล้วผ่าน API แอดมิน · Stripe refund ต้องมี Idempotency-Key
 */
class FortuneCancelStripeAuditTest extends TestCase
{
    use BuildsFortuneCommissionChain;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 're_1', 'amount' => 11400], 200)]);

        $this->setUpFortuneChain([
            'stripe_secret_key' => 'sk_test_x',
            'stripe_webhook_secret' => 'whsec_x',
            'enable_stripe_foreign_fallback' => true,
        ]);
    }

    private function cancel(FortuneReading $reading): \Illuminate\Http\JsonResponse
    {
        $request = Request::create('/api/admin/fortune/readings/'.$reading->id.'/cancel', 'POST', ['reason' => 'ทดสอบ']);

        return app(FortuneReadingsController::class)->cancel($reading, $request);
    }

    public function test_admin_api_cancel_refuses_a_paid_reading(): void
    {
        $user = User::factory()->create();
        $paid = $this->makeBill($user->id, FortuneReading::READING_TYPE_CELTIC_CROSS, 114);

        $response = $this->cancel($paid);

        $this->assertSame(422, $response->status());
        $this->assertFalse($response->getData(true)['success']);
        $this->assertNull(FortuneReading::onlyTrashed()->find($paid->id), 'บิลที่จ่ายแล้วต้องไม่ถูก soft delete');
        $this->assertNotNull(FortuneReading::find($paid->id));
    }

    public function test_admin_api_cancel_still_works_for_an_unpaid_reading(): void
    {
        $user = User::factory()->create();
        $unpaid = $this->makeBill($user->id, FortuneReading::READING_TYPE_CELTIC_CROSS, 0, [
            'is_paid' => false, 'paid_at' => null, 'conversation_status' => FortuneReading::STATUS_CELTIC_PICKING,
        ]);

        $response = $this->cancel($unpaid);

        $this->assertSame(200, $response->status());
        $this->assertNotNull(FortuneReading::onlyTrashed()->find($unpaid->id));
    }

    public function test_stripe_refund_sends_a_stable_idempotency_key(): void
    {
        $service = new FortuneStripeService($this->settings->fresh());

        $service->refundPayment('pi_test_abc', null, 'ลูกค้าขอคืน');
        $service->refundPayment('pi_test_abc', null, 'ลูกค้าขอคืน'); // กดซ้ำ

        $keys = [];
        Http::assertSentCount(2);
        Http::assertSent(function ($request) use (&$keys) {
            $keys[] = $request->header('Idempotency-Key')[0] ?? null;

            return str_contains($request->url(), '/v1/refunds');
        });

        $this->assertNotEmpty($keys[0]);
        $this->assertSame($keys[0], $keys[1], 'กดคืนเงินซ้ำต้องใช้ key เดิม Stripe จะไม่คืนซ้ำ');

        $service->refundPayment('pi_test_abc', null, 'ขอคืน', 'custom-key-1');
        Http::assertSent(fn ($r) => ($r->header('Idempotency-Key')[0] ?? null) === 'custom-key-1');
    }
}
