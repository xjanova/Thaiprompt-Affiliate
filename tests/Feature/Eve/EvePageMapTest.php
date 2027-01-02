<?php

namespace Tests\Feature\Eve;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * แผนที่เมนูของน้อง Eve ต้องครบทุกหน้าของสมาชิก ร้านค้า ไรเดอร์ และตลาดไทยพร้อม
 *
 * เพิ่มหน้าใหม่ในระบบแล้วเทสต์นี้แดง = เพิ่มบรรทัดใน config/eve_pages.php
 * (หรือใส่ใน NOT_PAGES ถ้าเป็นปลายทางข้อมูล ไม่ใช่หน้าที่คนเปิด)
 */
class EvePageMapTest extends TestCase
{
    /** หมวด route ที่ Eve ต้องรู้จักครบ */
    private const AREAS = ['user.', 'seller.', 'taladsod.', 'orders.', 'cart.', 'shipping-addresses.', 'gifts.', 'chatbot.', 'qr-barcode.', 'provider.'];

    /** ไม่ใช่หน้าที่คนเปิด (ข้อมูล JSON / ทางผ่าน / เฉพาะผู้ดูแล / เปิดแล้วไม่มีหน้า) */
    private const NOT_PAGES = [
        'user.', 'seller.', 'provider.', 'user.line-required', 'user.user-guide.index',
        'gifts.catalog', 'gifts.targets', 'gifts.received', 'gifts.sent', 'gifts.cosmetics',
        'user.zone-map.chat.threads', 'user.zone-map.admin.members', 'user.zone-map.suggest', 'user.zone-map.report.print', 'user.zone-map.report.csv',
        'user.mlm.settings', 'user.mlm.plan-team', 'user.mlm.management.level', 'user.mlm.management.search', 'user.mlm.consumer.children', 'user.mlm.consumer.search', 'user.ceo.org.nodes',
        'user.moderation.reports.index', 'user.moderation.blocks.index', 'user.favorite-riders.lock-options',
        'user.wallet.deposit.bank-qr', 'user.two-factor.generate-authenticator',
        'taladsod.seller.order-alerts', 'taladsod.seller.presence', 'taladsod.login-continue',
        'seller.pos.search-products', 'seller.qr-scanner',
        'seller.analytics.system-monitoring', 'seller.analytics.system-monitoring.api-metrics', 'seller.analytics.system-monitoring.api-info',
        'cart.count', 'cart.mini', 'user.zone-map.data', 'user.wallet.withdraw.preview', 'user.wallet.move.preview', 'user.wallet.balance-ajax',
        'user.crypto-wallet.prices', 'user.notifications.unread', 'user.notifications.immediate',
        'user.ranks.widget-data', 'user.ranks.id-card.photo', 'user.business-card.photo', 'user.mlm.genealogy-data',
        'user.fortune-referral.tree-data', 'user.video-coins.balance-ajax', 'user.rider.card.photo', 'user.rider.live', 'user.rider-moved', 'user.favorite-riders.data',
        'seller.marketing.cooldown-status', 'seller.wallet.withdraw.preview', 'seller.store.layout.preview',
        'seller.notifications.unread', 'seller.notifications.immediate', 'seller.pos.labels.preview',
        'provider.live', 'provider.earnings.export', 'provider.line-required',
        'taladsod.cart.data', 'taladsod.cart.quote', 'taladsod.seller.orders.poll', 'qr-barcode.products',
        // หน้าย่อยของฟีเจอร์ที่ยังไม่เปิด — บอกไว้ที่หน้าหลักของฟีเจอร์แล้ว
        'user.tpix.deposit', 'user.tpix.withdrawal', 'user.tpix.transactions', 'user.tpix.send',
        'seller.ai-assistant.settings', 'seller.ai-assistant.conversations', 'seller.ai-assistant.analytics', 'seller.pos.labels.templates.create',
    ];

    public function test_eve_knows_every_page_people_can_open(): void
    {
        $known = config('eve_pages.pages');
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! in_array('GET', $route->methods(), true)
                || ! Str::startsWith($name, self::AREAS)
                || preg_match('/\{\w+\}/', $route->uri())
                || str_contains($name, '.api.')
                || str_contains($route->getActionName(), 'RedirectController') // ลิงก์เก่าที่พาไปหน้าอื่น ไม่ใช่หน้า
                || Str::startsWith($route->uri(), 'api/')) {
                continue;
            }
            if (! isset($known[$name]) && ! in_array($name, self::NOT_PAGES, true)) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'หน้าเหล่านี้ยังไม่มีใน config/eve_pages.php');
    }

    public function test_every_entry_in_member_and_seller_menus_is_known(): void
    {
        $known = config('eve_pages.pages');
        $missing = [];
        $walk = function (array $items) use (&$walk, &$missing, $known): void {
            foreach ($items as $item) {
                $route = $item['route'] ?? null;
                if ($route && ! isset($known[$route]) && ! in_array($route, self::NOT_PAGES, true)) {
                    $missing[] = $route;
                }
                $walk($item['submenu'] ?? []);
            }
        };
        $walk(config('menus.user'));
        $walk(config('menus.seller'));

        $this->assertSame([], array_values(array_unique($missing)), 'เมนูเหล่านี้ยังไม่มีใน config/eve_pages.php');
    }

    public function test_every_mapped_page_is_real_and_written_in_plain_thai(): void
    {
        foreach (config('eve_pages.pages') as $name => $page) {
            $this->assertTrue(Route::has($name), "ไม่มี route {$name}");
            $this->assertNotSame('', trim($page['title'].$page['desc'].$page['can']), $name);
            $this->assertDoesNotMatchRegularExpression('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]/u', implode('', [$page['title'], $page['desc'], $page['can']]), "{$name}: ห้ามมีอีโมจิ");

            if (($page['link'] ?? true) !== false && empty($page['closed'])) {
                $this->assertStringStartsWith('http', route($name), "{$name}: ทำปุ่มไม่ได้ ใส่ 'link' => false");
                $this->assertNotEmpty($page['keywords'], "{$name}: ต้องมีคำที่คนใช้ถามถึงหน้านี้");
            }
        }
    }
}
