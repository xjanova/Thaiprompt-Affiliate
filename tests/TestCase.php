<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * ค่าที่โค้ดจำไว้ในหน่วยความจำของโปรเซส (static) พร้อมค่าเริ่มต้น
     *
     * บนเว็บจริงทุก request เริ่มจากค่าว่าง แต่ PHPUnit รันทุกเทสต์ในโปรเซสเดียว
     * ⇒ ค่าจากฐานข้อมูลของเทสต์ก่อนหน้า (ที่ถูก rollback ไปแล้ว) รั่วมาถึงเทสต์ถัดไป
     * ผลเทสต์จึงเปลี่ยนตามลำดับไฟล์ — เจอจริงตอน CI แบ่งเทสต์เป็นหลายก้อน
     * (2026-12-27, FacebookOAuthPsidMatchTest)
     *
     * @var array<class-string, array<string, mixed>>
     */
    private const REMEMBERED = [
        \App\Http\Controllers\Admin\OfficialShopAdminController::class => ['officialSeller' => null],
        \App\Models\FortuneTellingSetting::class => ['cachedInstance' => null, 'cachedPageId' => null, 'cachedAt' => 0.0],
        \App\Models\FreshMarketSetting::class => ['cachedInstance' => null],
        \App\Models\MarketplaceAffiliateLink::class => ['cachedPlatformId' => false],
        \App\Services\Fortune\FortunePageContext::class => ['current' => null, 'lazilyBound' => false, 'resolved' => [], 'resolvedAt' => 0.0],
        \App\Services\Fortune\NavFloodGuard::class => ['seen' => [], 'fcs' => null],
        \App\Services\Fortune\TakeoverSendGuard::class => ['memo' => null, 'memoAppId' => null, 'replyTokenOwners' => []],
        \App\Services\FortuneConversationService::class => ['pendingPaymentWarning' => null],
        \App\Services\FortuneLocaleService::class => ['current' => \App\Services\FortuneLocaleService::LOCALE_TH],
        \App\Services\Gifts\CosmeticService::class => ['memo' => []],
        \App\Services\NotificationService::class => ['mutedUserIds' => []],
        \App\Services\OrderChat\OrderChatSettings::class => ['memo' => null, 'memoAt' => 0.0],
        \App\Support\LazadaDealSettings::class => ['cache' => null],
    ];

    protected function setUp(): void
    {
        foreach (self::REMEMBERED as $class => $properties) {
            // คลาสที่ยังไม่ถูกโหลดยังไม่ได้จำอะไรไว้
            if (! class_exists($class, false)) {
                continue;
            }

            foreach ($properties as $property => $default) {
                (new \ReflectionProperty($class, $property))->setValue(null, $default);
            }
        }

        parent::setUp();
    }
}
