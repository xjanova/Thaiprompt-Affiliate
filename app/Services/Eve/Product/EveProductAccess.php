<?php

namespace App\Services\Eve\Product;

use App\Exceptions\EveProductException;
use App\Models\EveProductDraft;
use App\Models\FreshMarketSeller;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Eve\EveConfig;
use App\Services\Seller\ProductLimitGuard;
use App\Services\Seller\SellerPanelGate;
use Illuminate\Support\Facades\Route;

/**
 * ใครให้น้อง Eve ลงสินค้าได้ และลงในร้านไหน — ดูจากบัญชีที่ล็อกอินเท่านั้น ไม่รับรหัสร้านจากหน้าเว็บ
 *
 * ใช้ด่านเดียวกับหน้าเพิ่มสินค้าจริง: ร้าน e-commerce = SellerPanelGate + เพดานแพ็กเกจ · ตลาดไทยพร้อม = canCreateListing()
 */
class EveProductAccess
{
    public function __construct(
        private readonly SellerPanelGate $gate,
        private readonly ProductLimitGuard $limits,
    ) {}

    public static function enabled(): bool
    {
        return (bool) EveConfig::get('product_helper_enabled');
    }

    /** แสดงปุ่มกล้องและการ์ดลงสินค้าในแชทไหม — เฉพาะคนที่มีร้าน (สิทธิ์จริงเช็กซ้ำที่ shopsFor ทุกครั้ง) */
    public static function offersTo(?User $user): bool
    {
        return $user !== null && self::enabled()
            && (FreshMarketSeller::where('user_id', $user->id)->exists() || VendorStore::currentFor($user) !== null);
    }

    /**
     * ความรู้ให้น้อง Eve เล่าต่อเวลามีคนถามเรื่องร้าน (ว่าง = แอดมินปิดบริการ)
     *
     * @return array<int, string>
     */
    public static function knowledgeLines(): array
    {
        if (! self::enabled()) {
            return [];
        }
        $fee = self::fee();

        return ['เจ้าของร้านให้น้อง Eve ลงสินค้าให้ได้: พิมพ์ "ช่วยลงสินค้าให้หน่อย" ในแชทนี้ แล้วส่งรูปกับบอกต้นทุนและกำไรที่อยากได้ Eve คิดราคา แต่งรูป และใส่ตัวเลือกเสริมให้ · '
            .($fee > 0 ? 'ค่าบริการครั้งละ '.EveProductBilling::baht($fee).' หักจากกระเป๋าหลังทวนข้อมูลและเจ้าของร้านกด OK เท่านั้น' : 'ใช้ฟรี')];
    }

    /** ค่าบริการต่อครั้ง (บาท) ที่แอดมินตั้ง */
    public static function fee(): float
    {
        return round(max(0, (float) EveConfig::get('product_helper_fee')), 2);
    }

    /**
     * ร้านของสมาชิกคนนี้ที่ลงสินค้าได้ตอนนี้
     *
     * @return array{shops: array<string, array{channel: string, id: int, name: string}>, blocked: array<string, array{code: string, message: string, label: ?string, url: ?string}>}
     */
    public function shopsFor(User $user): array
    {
        $shops = [];
        $blocked = [];

        $check = $this->gate->check($user, true);
        if ($check['ok']) {
            $limit = $this->limits->check($user);
            if ($limit === null) {
                $shops[EveProductDraft::CHANNEL_SHOP] = ['channel' => EveProductDraft::CHANNEL_SHOP, 'id' => (int) $check['store']->id, 'name' => (string) $check['store']->store_name];
            } else {
                $blocked[EveProductDraft::CHANNEL_SHOP] = $this->block('PRODUCT_LIMIT', $limit['message'], 'ดูสินค้าในร้าน', $this->url('seller.products.index'));
            }
        } elseif ($check['code'] !== 'NOT_A_SELLER') {
            $path = $check['data']['web_path'] ?? null;
            $blocked[EveProductDraft::CHANNEL_SHOP] = $this->block($check['code'], $check['message'], $path ? 'ไปทำขั้นตอนนี้' : null, $path ? url($path) : null);
        }

        $seller = FreshMarketSeller::where('user_id', $user->id)->first();
        if ($seller?->canCreateListing()) {
            $shops[EveProductDraft::CHANNEL_FRESH] = ['channel' => EveProductDraft::CHANNEL_FRESH, 'id' => (int) $seller->id, 'name' => (string) $seller->shop_name];
        } elseif ($seller) {
            $blocked[EveProductDraft::CHANNEL_FRESH] = $seller->canOperate()
                ? $this->block('LISTING_LIMIT', app(\App\Services\FreshMarketService::class)->listingLimitMessage(), 'ดูสินค้าในร้าน', $this->url('taladsod.seller.listings'))
                : $this->block('SELLER_SUSPENDED', FreshMarketSeller::SUSPENDED_ACTION_MESSAGE, null, null);
        }

        return ['shops' => $shops, 'blocked' => $blocked];
    }

    /**
     * ร่างนี้ยังลงในร้านที่เลือกได้อยู่ไหม (เช็กซ้ำทุกครั้งก่อนหักเงินและก่อนสร้างสินค้า)
     *
     * @throws EveProductException
     */
    public function assertCanPublish(EveProductDraft $draft, User $user): void
    {
        if ((int) $draft->user_id !== (int) $user->id) {
            throw new EveProductException('NOT_FOUND', 'ไม่พบรายการนี้ค่ะ', 404);
        }

        $access = $this->shopsFor($user);
        $shop = $access['shops'][$draft->channel] ?? null;
        if ($shop === null || $shop['id'] !== (int) $draft->shop_id) {
            $block = $access['blocked'][$draft->channel] ?? null;
            throw new EveProductException(
                $block['code'] ?? 'SHOP_NOT_AVAILABLE',
                $block['message'] ?? 'ร้านที่เลือกไว้ลงสินค้าไม่ได้แล้วค่ะ กรุณาเลือกร้านใหม่',
                403,
                array_filter(['url' => $block['url'] ?? null, 'url_label' => $block['label'] ?? null])
            );
        }
    }

    private function block(string $code, string $message, ?string $label, ?string $url): array
    {
        return compact('code', 'message', 'label', 'url');
    }

    private function url(string $route): ?string
    {
        return Route::has($route) ? route($route) : null;
    }
}
