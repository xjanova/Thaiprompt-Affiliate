<?php

namespace App\Services\Eve\Product;

use App\Exceptions\EveProductException;
use App\Models\EveProductDraft;
use App\Models\FreshMarketCategory;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\Seller\ProductVariantService;
use App\Services\Seller\SellerProductService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * โต๊ะทำงานของน้อง Eve: เก็บข้อมูลสินค้าที่ร้านบอก ถามเฉพาะที่ขาด และทวนทั้งหมดก่อนกด OK
 *
 * ไฟล์นี้ไม่หักเงิน ไม่เรียก AI ทำรูป และไม่สร้างสินค้า — ทั้งหมดนั้นอยู่ใน EveProductMaker หลังร้านกดปุ่ม OK เท่านั้น
 */
class EveProductDesk
{
    /** ช่องที่ร้านแก้ผ่านฟอร์มได้ */
    public const FIELDS = ['name', 'description', 'category_id', 'cost', 'profit', 'profit_unit', 'price', 'pv', 'quantity', 'made_to_order', 'unit', 'addons'];

    public const MAX_ADDONS = 12;

    private const MAX_ADDON_PRICE = 100000;

    private const FRESH_MAX_PRICE = 1000000;

    private const FRESH_MAX_QUANTITY = 100000;

    /** ให้ AI ช่วยอ่านไม่เกินกี่ครั้งต่อร่าง */
    private const MAX_AI_READS = 4;

    /** @var array<string, array<int, string>> */
    private array $categoryCache = [];

    public function __construct(
        private readonly EveProductAccess $access,
        private readonly EveProductBilling $billing,
        private readonly ProductPricing $pricing,
        private readonly ProductBriefParser $parser,
        private readonly EveProductPublisher $publisher,
        private readonly ProductPhotoStudio $studio,
    ) {}

    // ───────────────────────── ร่าง ─────────────────────────

    public function open(User $user): ?EveProductDraft
    {
        return EveProductDraft::openFor((int) $user->id)->first();
    }

    /**
     * ร่างของสมาชิกคนนี้เท่านั้น (ของคนอื่น = ไม่พบ)
     *
     * @throws EveProductException
     */
    public function find(User $user, string $uuid): EveProductDraft
    {
        return EveProductDraft::where('uuid', $uuid)->where('user_id', $user->id)->first()
            ?? throw new EveProductException('NOT_FOUND', 'ไม่พบรายการนี้ค่ะ', 404);
    }

    /**
     * เปิดร่างเดิมที่ค้างอยู่ หรือเริ่มร่างใหม่
     *
     * @throws EveProductException ไม่มีร้านที่ลงสินค้าได้
     */
    public function start(User $user, ?string $channel = null): EveProductDraft
    {
        $shops = $this->access->shopsFor($user)['shops'];
        $draft = $this->open($user);

        if ($draft === null) {
            if ($shops === []) {
                throw new EveProductException('NO_SHOP', 'บัญชีนี้ยังไม่มีร้านที่ลงสินค้าได้ค่ะ', 403);
            }
            $draft = new EveProductDraft;
            $draft->forceFill([
                'uuid' => (string) Str::uuid(),
                'user_id' => $user->id,
                'open_key' => EveProductDraft::openKey((int) $user->id),
                'status' => EveProductDraft::COLLECTING,
                'data' => [],
            ]);
            try {
                $draft->save();
            } catch (UniqueConstraintViolationException) {
                // อีกแท็บเพิ่งเปิดร่างไปก่อน → ใช้ร่างเดียวกัน
                $draft = $this->open($user) ?? throw new EveProductException('BUSY', 'ลองใหม่อีกครั้งนะคะ', 409);
            }
        }

        $want = isset($shops[$channel ?? '']) ? $channel : (count($shops) === 1 ? array_key_first($shops) : null);
        // มีร้านเดียว = ไม่ต้องถาม · เข้าจากหน้าลงสินค้าของร้านไหน = เลือกร้านนั้นให้ ถ้ายังไม่เคยเลือก
        $current = $shops[$draft->channel ?? ''] ?? null;
        $valid = $current !== null && $current['id'] === (int) $draft->shop_id;
        if ($draft->isEditable() && $want !== null && ! $valid) {
            $this->chooseShop($draft, $user, $want);
        }

        return $draft->refresh();
    }

    public function chooseShop(EveProductDraft $draft, User $user, string $channel): void
    {
        $shop = $this->access->shopsFor($user)['shops'][$channel] ?? throw new EveProductException('SHOP_NOT_AVAILABLE', 'ลงสินค้าในร้านนี้ไม่ได้ค่ะ', 403);

        $this->edit($draft, function (EveProductDraft $locked, array $data) use ($shop) {
            if ($locked->channel !== $shop['channel']) {
                unset($data['category_id']); // หมวดของสองตลาดคนละชุด
            }
            $locked->forceFill(['channel' => $shop['channel'], 'shop_id' => $shop['id']]);

            return $data;
        });
    }

    public function attachPhoto(EveProductDraft $draft, UploadedFile $photo): void
    {
        $this->assertEditable($draft);
        $path = $this->studio->store($draft, $photo);
        $old = null;
        try {
            $this->edit($draft, function (EveProductDraft $locked, array $data) use ($path, &$old) {
                $old = [$locked->photo_path, $locked->studio_path];
                $locked->forceFill(['photo_path' => $path, 'studio_path' => null]);

                return $data;
            });
        } catch (\Throwable $e) {
            $this->studio->delete($path);

            throw $e;
        }
        $this->studio->delete(...($old ?? []));
    }

    public function cancel(EveProductDraft $draft): void
    {
        $paths = [];
        $this->edit($draft, function (EveProductDraft $locked, array $data) use (&$paths) {
            $paths = [$locked->photo_path, $locked->studio_path];
            $locked->forceFill(['status' => EveProductDraft::CANCELLED, 'open_key' => null, 'photo_path' => null, 'studio_path' => null, 'finished_at' => now()]);

            return $data;
        });
        $this->studio->delete(...$paths);
    }

    // ───────────────────────── รับข้อมูล ─────────────────────────

    /**
     * อ่านข้อความของร้านใส่ร่าง
     *
     * @return array{changed: array<int, string>, notes: array<int, string>} ช่องที่เพิ่งได้ และเรื่องที่ต้องบอกร้าน
     */
    public function applyMessage(EveProductDraft $draft, string $message, ?ProductBriefAi $ai = null): array
    {
        $asking = $this->missing($draft)[0] ?? null;
        // บอกว่าไม่รู้ต้นทุนไปแล้ว → คำถามตอนนี้คือราคาขาย ตัวเลขที่ตอบมาต้องไม่กลายเป็นต้นทุน
        if ($asking === 'cost' && $draft->field('skip_cost')) {
            $asking = 'price';
        }
        $facts = $this->parser->parse($message, $asking);

        if ($asking === 'cost' && ! isset($facts['cost']) && preg_match('/ไม่(?:รู้|ทราบ|แน่ใจ|บอก)|ข้าม/u', $message)) {
            $facts['skip_cost'] = true;
        }
        if ($asking === 'channel') {
            $facts['channel'] = match (true) {
                preg_match('/ตลาด|อาหาร|ของสด/u', $message) === 1 => EveProductDraft::CHANNEL_FRESH,
                preg_match('/ออนไลน์|ร้านค้า|พัสดุ/u', $message) === 1 => EveProductDraft::CHANNEL_SHOP,
                default => null,
            };
        }

        $result = $this->apply($draft, $facts, false);

        if ($ai !== null && ($result['changed'] !== [] || in_array($asking, ['name', 'photo', 'category'], true))) {
            $result['changed'] = array_values(array_unique([...$result['changed'], ...$this->askAi($draft, $message, $ai)]));
        }
        // AI ไม่ว่าง/ไม่แน่ใจ → ใช้หมวดที่ชื่อสินค้าขึ้นต้นด้วยชื่อหมวดตรง ๆ เท่านั้น
        if ($this->guessCategory($draft)) {
            $result['changed'][] = 'category_id';
        }

        return $result;
    }

    /**
     * รับค่าจากฟอร์มในการ์ด (null = ล้างช่องนั้น)
     *
     * @param  array<string, mixed>  $fields
     * @return array{changed: array<int, string>, notes: array<int, string>}
     */
    public function applyFields(EveProductDraft $draft, array $fields): array
    {
        return $this->apply($draft, $fields, true);
    }

    private function apply(EveProductDraft $draft, array $facts, bool $fromForm): array
    {
        $changed = [];
        $notes = [];
        $channel = $facts['channel'] ?? null;
        unset($facts['channel']);
        if ($channel !== null && $channel !== $draft->channel) {
            $this->chooseShop($draft, $draft->user, (string) $channel);
            $changed[] = 'channel';
        }

        $this->edit($draft, function (EveProductDraft $locked, array $data) use ($facts, $fromForm, &$changed, &$notes) {
            $before = $data;
            $maxPrice = $locked->isFresh() ? self::FRESH_MAX_PRICE : SellerProductService::MAX_PRICE;

            // ชื่อที่เดาจากข้อความใช้เฉพาะตอนยังไม่มีชื่อ
            if (isset($facts['name_guess']) && blank($data['name'] ?? null)) {
                $facts['name'] ??= $facts['name_guess'];
            }

            foreach (['name' => 200, 'description' => 2000, 'unit' => 50] as $key => $max) {
                if (array_key_exists($key, $facts)) {
                    $text = $this->cleanText((string) ($facts[$key] ?? ''), $max, $key === 'description');
                    $data[$key] = $text !== '' ? $text : null;
                }
            }

            foreach (['cost' => 0, 'profit' => 0, 'price' => 1, 'pv' => 0] as $key => $min) {
                if (! array_key_exists($key, $facts)) {
                    continue;
                }
                $value = $facts[$key];
                if ($value === null || $value === '') {
                    $data[$key] = null;
                } elseif (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < $min || (float) $value > $maxPrice) {
                    $notes[] = ['cost' => 'ต้นทุน', 'profit' => 'กำไร', 'price' => 'ราคาขาย', 'pv' => 'PV'][$key].'ต้องเป็นตัวเลข '.number_format($min).' ถึง '.number_format($maxPrice).' ค่ะ';
                } else {
                    $data[$key] = round((float) $value, 2);
                }
            }
            if (isset($facts['profit_unit'])) {
                $data['profit_unit'] = $facts['profit_unit'] === 'percent' ? 'percent' : 'baht';
            }
            if (! empty($facts['skip_cost'])) {
                $data['skip_cost'] = true;
            } elseif (($data['cost'] ?? null) !== null) {
                unset($data['skip_cost']);
            }
            // ร้านเพิ่งบอกกำไรใหม่โดยไม่ได้บอกราคา = ให้คิดราคาใหม่จากกำไรนี้
            if (isset($facts['profit']) && ! isset($facts['price']) && ! $fromForm) {
                $data['price'] = null;
            }

            if (array_key_exists('made_to_order', $facts)) {
                $data['made_to_order'] = filter_var($facts['made_to_order'], FILTER_VALIDATE_BOOLEAN);
            }
            if (array_key_exists('quantity', $facts)) {
                $maxQuantity = $locked->isFresh() ? self::FRESH_MAX_QUANTITY : ProductVariantService::MAX_STOCK;
                $quantity = $facts['quantity'];
                if ($quantity === null || $quantity === '') {
                    $data['quantity'] = null;
                } elseif (! is_numeric($quantity) || (int) $quantity != $quantity || (int) $quantity < 1 || (int) $quantity > $maxQuantity) {
                    $notes[] = 'จำนวนต้องเป็นเลขเต็ม 1 ถึง '.number_format($maxQuantity).' ค่ะ';
                } else {
                    $data['quantity'] = (int) $quantity;
                }
            }

            if (array_key_exists('category_id', $facts)) {
                $id = (int) $facts['category_id'];
                $data['category_id'] = isset($this->categories($locked->channel)[$id]) ? $id : null;
            } elseif (isset($facts['category_hint'])) {
                $id = $this->matchCategory($locked->channel, $facts['category_hint']);
                if ($id !== null) {
                    $data['category_id'] = $id;
                } else {
                    $notes[] = 'ไม่พบหมวด "'.$this->cleanText($facts['category_hint'], 40).'" เลือกจากรายการในการ์ดได้เลยค่ะ';
                }
            }

            if (array_key_exists('addons', $facts)) {
                [$data['addons'], $addonNotes] = $this->mergeAddons($fromForm ? [] : (array) ($data['addons'] ?? []), (array) ($facts['addons'] ?? []));
                array_push($notes, ...$addonNotes);
            }

            foreach (self::FIELDS as $key) {
                if (($before[$key] ?? null) !== ($data[$key] ?? null)) {
                    $changed[] = $key;
                }
            }

            return $data;
        });

        return ['changed' => array_values(array_unique($changed)), 'notes' => $notes];
    }

    /** ชื่อซ้ำ = แก้ราคาของเดิม */
    private function mergeAddons(array $current, array $new): array
    {
        $notes = [];
        foreach ($new as $addon) {
            $name = is_array($addon) ? $this->cleanText((string) ($addon['name'] ?? ''), ProductVariantService::MAX_VALUE) : '';
            $price = is_array($addon) ? ($addon['price'] ?? null) : null;
            if ($name === '') {
                continue;
            }
            if (! is_numeric($price) || (float) $price < 0 || (float) $price > self::MAX_ADDON_PRICE) {
                $notes[] = 'ราคาเพิ่มของ "'.$name.'" ต้องเป็นตัวเลข 0 ถึง '.number_format(self::MAX_ADDON_PRICE).' ค่ะ';

                continue;
            }
            $row = ['name' => $name, 'price' => round((float) $price, 2), 'kind' => ($addon['kind'] ?? '') === 'size' ? 'size' : 'topping'];
            $at = array_search(mb_strtolower($name), array_map(fn ($a) => mb_strtolower($a['name']), $current), true);
            if ($at !== false) {
                $current[$at] = $row;
            } elseif (count($current) < self::MAX_ADDONS) {
                $current[] = $row;
            } else {
                $notes[] = 'ใส่ตัวเลือกเสริมได้ไม่เกิน '.self::MAX_ADDONS.' อย่างค่ะ ที่เหลือเพิ่มเองได้ในหน้าแก้ไขสินค้า';
                break;
            }
        }

        return [array_values($current), $notes];
    }

    /** @return array<int, string> ช่องที่ AI ช่วยเติม */
    private function askAi(EveProductDraft $draft, string $message, ProductBriefAi $ai): array
    {
        $needs = array_filter(['name', 'category_id', 'description'], fn ($key) => blank($draft->field($key)));
        $reads = (int) ($draft->field('ai_reads') ?? 0);
        if ($needs === [] || $draft->channel === null || $reads >= self::MAX_AI_READS || mb_strlen(trim($message)) < 4) {
            return [];
        }

        $addons = implode(', ', array_column((array) ($draft->field('addons') ?? []), 'name'));
        $found = $ai->read((int) $draft->user_id, $message, $draft->field('name'), $addons, $this->categories($draft->channel));

        $filled = [];
        $this->edit($draft, function (EveProductDraft $locked, array $data) use ($found, $reads, &$filled) {
            $data['ai_reads'] = $reads + 1;
            foreach ($found as $key => $value) {
                if (blank($data[$key] ?? null)) {
                    $data[$key] = $value;
                    $filled[] = $key;
                }
            }

            return $data;
        });

        return $filled;
    }

    private function guessCategory(EveProductDraft $draft): bool
    {
        if ($draft->channel === null || $draft->field('category_id') !== null || blank($draft->field('name'))) {
            return false;
        }
        $id = $this->matchCategory($draft->channel, (string) $draft->field('name'), false);
        if ($id === null) {
            return false;
        }
        $this->edit($draft, fn (EveProductDraft $locked, array $data) => ['category_id' => $data['category_id'] ?? $id] + $data);

        return true;
    }

    /** @return array<int, string> id => ชื่อหมวดที่เปิดใช้ */
    public function categories(?string $channel): array
    {
        return $this->categoryCache[$channel ?? ''] ??= match ($channel) {
            EveProductDraft::CHANNEL_FRESH => FreshMarketCategory::active()->orderBy('sort_order')->pluck('name', 'id')->all(),
            EveProductDraft::CHANNEL_SHOP => ProductCategory::forSellers()->orderBy('name')->pluck('name', 'id')->all(),
            default => [],
        };
    }

    /**
     * หมวดที่ตรงกับคำของร้าน — ตรงทั้งคำก่อน แล้วค่อยคำที่อยู่ในกัน (เลือกชื่อหมวดที่ยาวที่สุด)
     *
     * @param  bool  $loose  true = ร้านกำลังบอกหมวด พิมพ์แค่บางส่วนก็ได้ · false = เทียบกับชื่อสินค้า ต้องขึ้นต้นด้วยชื่อหมวด
     *                       ("ไข่เป็ด" = หมวดไข่ แต่ "ข้าวไข่เจียว" ไม่ใช่)
     */
    private function matchCategory(?string $channel, string $hint, bool $loose = true): ?int
    {
        $squash = fn (string $t) => mb_strtolower(preg_replace('/[\s\/&,()]+/u', '', $t) ?? $t);
        $hint = $squash($hint);
        $best = null;
        foreach ($this->categories($channel) as $id => $name) {
            $name = $squash((string) $name);
            if ($name === '' || $hint === '') {
                continue;
            }
            if ($name === $hint) {
                return (int) $id;
            }
            $inside = mb_strlen($name) >= 3 && ($loose ? str_contains($hint, $name) : str_starts_with($hint, $name));
            if (($inside || ($loose && mb_strlen($hint) >= 3 && str_contains($name, $hint))) && ($best === null || mb_strlen($name) > $best[1])) {
                $best = [(int) $id, mb_strlen($name)];
            }
        }

        return $best[0] ?? null;
    }

    // ───────────────────────── ถาม / ทวน ─────────────────────────

    /**
     * สิ่งที่ยังขาด ตามลำดับที่ควรถาม
     *
     * @return array<int, string>
     */
    public function missing(EveProductDraft $draft): array
    {
        $noCost = $draft->field('cost') === null;
        $noPrice = $draft->field('price') === null;

        return array_keys(array_filter([
            'channel' => $draft->channel === null,
            'photo' => $draft->photo_path === null,
            'name' => blank($draft->field('name')),
            // ไม่รู้ต้นทุนก็ลงได้ ถ้าบอกราคาขายมาเอง (Eve ไม่เดาต้นทุน)
            'cost' => $noCost && ! ($draft->field('skip_cost') && ! $noPrice),
            'profit' => $noPrice && ($draft->field('profit') === null),
            'pv' => $draft->channel !== null && $this->pricing->usesPv($draft) && $draft->field('pv') === null,
            'category' => $draft->field('category_id') === null,
            'quantity' => ! $draft->field('made_to_order') && $draft->field('quantity') === null,
        ]));
    }

    /**
     * คำถามถัดไปพร้อมปุ่มตอบด่วน — null = ข้อมูลครบแล้ว
     *
     * @return array{key: string, text: string, chips: array<int, array{label: string, say: string}>}|null
     */
    public function question(EveProductDraft $draft): ?array
    {
        $key = $this->missing($draft)[0] ?? null;
        if ($key === null) {
            return null;
        }

        $chip = fn (string $label, ?string $say = null) => ['label' => $label, 'say' => $say ?? $label];
        [$text, $chips] = match ($key) {
            'channel' => ['จะลงสินค้าในร้านไหนคะ', []],
            'photo' => ['ถ่ายรูปสินค้า หรือเลือกรูปจากเครื่องได้เลยค่ะ แล้วพิมพ์บอกชื่อ ต้นทุน กำไรที่อยากได้ และตัวเลือกเสริมมาพร้อมกันได้', []],
            'name' => ['สินค้านี้ชื่ออะไรคะ', []],
            'cost' => [
                $draft->field('skip_cost')
                    ? 'ไม่รู้ต้นทุนก็ลงได้ค่ะ แต่ต้องบอกราคาขายมาเอง ขายชิ้นละกี่บาทคะ'
                    : 'ต้นทุนต่อชิ้นกี่บาทคะ ใช้คิดราคาขายกับกำไร Eve จะไม่เดาให้ค่ะ',
                $draft->field('skip_cost') ? [] : [$chip('ไม่รู้ต้นทุน')],
            ],
            'profit' => ['อยากได้กำไรต่อชิ้นเท่าไหร่คะ บอกเป็นบาทหรือ % ของต้นทุนก็ได้ หรือจะบอกราคาขายมาเลย', [$chip('10 บาท', 'กำไร 10 บาท'), $chip('20 บาท', 'กำไร 20 บาท'), $chip('30%', 'กำไร 30%'), $chip('50%', 'กำไร 50%')]],
            'pv' => $this->pvQuestion($draft, $chip),
            'category' => ['สินค้านี้อยู่หมวดไหนคะ เลือกจากรายการด้านล่างได้เลย', []],
            'quantity' => ['มีขายกี่ชิ้นคะ บอกหน่วยด้วยได้ เช่น 20 กล่อง ถ้าทำขายได้เรื่อย ๆ ตอบว่า ทำตามสั่ง', [$chip('ทำตามสั่ง'), $chip('10 ชิ้น'), $chip('20 ชิ้น'), $chip('50 ชิ้น')]],
        };

        return compact('key', 'text', 'chips');
    }

    private function pvQuestion(EveProductDraft $draft, callable $chip): array
    {
        $max = (float) ($this->pricing->quote($draft)['max_pv'] ?? 0);
        $whole = (int) floor($max);
        $chips = [$chip('ไม่ให้ PV', 'ไม่ให้ PV')];
        foreach (array_unique(array_filter([1, (int) floor($whole / 2), $whole], fn ($v) => $v >= 1 && $v <= $whole)) as $value) {
            $chips[] = $chip($value.' PV', 'PV '.$value);
        }

        return ['จะให้ PV กี่แต้มต่อชิ้นคะ PV คือแต้มให้คนที่ช่วยแนะนำสินค้า ร้านเป็นคนออก Eve จะรวมไว้ในราคาขายให้กำไรยังได้ตามที่บอก'
            .($max > 0 ? ' ราคานี้ให้ได้ไม่เกิน '.$this->number($max).' PV' : ''), $chips];
    }

    /** เรื่องที่ต้องแก้ก่อนกด OK (นอกจากช่องที่ขาด) */
    public function problems(EveProductDraft $draft): array
    {
        $problems = [];
        $quote = $this->pricing->quote($draft);
        if ($quote === null && $this->missing($draft) === []) {
            $problems[] = 'คิดราคาขายจากต้นทุนและกำไรนี้ไม่ได้ค่ะ กรุณาใส่ราคาขายเอง';
        }
        if ($quote !== null && $quote['store_price'] > ($draft->isFresh() ? self::FRESH_MAX_PRICE : SellerProductService::MAX_PRICE)) {
            $problems[] = 'ราคาขายสูงเกินที่ระบบรับได้ค่ะ';
        }
        if ($quote !== null && $this->pricing->usesPv($draft) && (float) $draft->field('pv') > $quote['max_pv'] + 1e-9) {
            $problems[] = 'PV ให้ได้ไม่เกิน '.$this->number($quote['max_pv']).' สำหรับราคา '.EveProductBilling::baht($quote['store_price']).' ค่ะ';
        }

        return $problems;
    }

    /**
     * ลายเซ็นของสิ่งที่ร้านเห็นตอนกด OK — ข้อมูล ราคา หรือค่าบริการเปลี่ยน = ต้องทวนใหม่
     */
    public function revision(EveProductDraft $draft): string
    {
        $data = array_intersect_key($draft->data ?? [], array_flip(self::FIELDS));
        ksort($data);

        return sha1(json_encode([
            $draft->uuid, $draft->channel, $draft->shop_id, $draft->photo_path, $data,
            EveProductAccess::fee(), $this->pricing->quote($draft),
        ], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * ทุกอย่างที่การ์ดในแชทต้องใช้ (ไม่มี path ไฟล์หรือข้อมูลภายใน)
     *
     * @return array<string, mixed>
     */
    public function present(EveProductDraft $draft): array
    {
        $user = $draft->user;
        $editable = $draft->isEditable();
        $access = $editable ? $this->access->shopsFor($user) : ['shops' => [], 'blocked' => []];
        $question = $editable ? $this->question($draft) : null;
        $problems = $editable && $question === null ? $this->problems($draft) : [];
        $fee = $editable ? EveProductAccess::fee() : (float) $draft->fee_amount;
        $balance = $this->billing->balance($user);
        $photo = fn (string $kind, ?string $path) => $path ? route('eve.product.photo', ['draft' => $draft->uuid, 'kind' => $kind, 'v' => substr(sha1($path), 0, 8)]) : null;

        return [
            'id' => $draft->uuid,
            'status' => $draft->status,
            'attempt' => (int) $draft->attempt,
            'channel' => $draft->channel,
            'shops' => array_values(array_map(fn ($s) => ['channel' => $s['channel'], 'name' => $s['name'], 'type' => $s['channel'] === EveProductDraft::CHANNEL_FRESH ? 'ตลาดไทยพร้อม' : 'ร้าน e-commerce'], $access['shops'])),
            'photo' => $photo('original', $draft->photo_path),
            'studio_photo' => $photo('studio', $draft->studio_path),
            'fields' => array_merge(array_fill_keys(self::FIELDS, null), ['profit_unit' => 'baht', 'addons' => []], array_intersect_key($draft->data ?? [], array_flip(self::FIELDS))),
            'uses_pv' => $draft->channel !== null && $this->pricing->usesPv($draft),
            'categories' => $editable ? array_map(fn ($id, $name) => ['id' => $id, 'name' => $name], array_keys($this->categories($draft->channel)), $this->categories($draft->channel)) : [],
            'question' => $question,
            'problems' => $problems,
            'recap' => $question === null ? $this->recap($draft) : null,
            'ready' => $editable && $question === null && $problems === [],
            'fee' => $fee,
            'fee_text' => EveProductBilling::baht($fee),
            'balance_text' => EveProductBilling::baht($balance),
            'enough' => $balance >= $fee,
            'short_text' => $balance < $fee ? EveProductBilling::baht($fee - $balance) : null,
            'topup_url' => Route::has('user.wallet.deposit') ? route('user.wallet.deposit') : null,
            'revision' => $editable && $question === null ? $this->revision($draft) : null,
            'message' => $draft->failure_message,
            'edit_url' => $draft->status === EveProductDraft::DONE ? $this->publisher->editUrl($draft) : null,
            'main_photo' => $draft->field('main_photo') ?? 'studio',
        ];
    }

    /**
     * ทวนทั้งหมดก่อนกด OK
     *
     * @return array{rows: array<int, array{label: string, value: string, note: ?string}>, notes: array<int, string>, warnings: array<int, string>}
     */
    private function recap(EveProductDraft $draft): array
    {
        $quote = $this->pricing->quote($draft);
        $unit = (string) ($draft->field('unit') ?: 'ชิ้น');
        $addons = (array) ($draft->field('addons') ?? []);
        $shop = $this->access->shopsFor($draft->user)['shops'][$draft->channel] ?? null;
        $row = fn (string $label, string $value, ?string $note = null) => compact('label', 'value', 'note');
        $baht = fn (float $v) => EveProductBilling::baht($v);

        $rows = [
            $row('ร้าน', $shop['name'] ?? '-', $draft->isFresh() ? 'ตลาดไทยพร้อม' : 'ร้าน e-commerce'),
            $row('ชื่อสินค้า', (string) $draft->field('name')),
            $row('หมวด', $this->categories($draft->channel)[(int) $draft->field('category_id')] ?? '-'),
        ];
        $notes = [];
        $warnings = [];

        if ($quote !== null) {
            $rows[] = $row('ราคาร้าน', $baht($quote['store_price']).' ต่อ'.$unit, $quote['suggested'] ? 'Eve คิดจากต้นทุนและกำไรที่บอก' : 'ราคาที่คุณตั้งเอง');
            $rows[] = $row('ลูกค้าสั่งออนไลน์จ่าย', $baht($quote['customer_pays']), 'รวม GP'.($quote['vat_included'] > 0 ? ' และ VAT' : '').' แล้ว ร้านได้รับ '.$baht($quote['seller_net']));
            $rows[] = $row('ต้นทุน', $draft->field('cost') !== null ? $baht((float) $draft->field('cost')) : 'ไม่ได้บอก');
            if ($draft->field('cost') !== null) {
                $profit = $quote['profit'] ?? round($quote['seller_net'] - (float) $draft->field('cost'), 2);
                $rows[] = $row('กำไรต่อ'.$unit, $baht($profit), 'เมื่อขายออนไลน์');
                if ($profit < 0) {
                    $warnings[] = 'ราคานี้ขายแล้วขาดทุน '.$baht(abs($profit)).' ต่อ'.$unit.' ปรับราคาหรือกำไรได้ก่อนกด OK ค่ะ';
                }
            }
        }
        if ($this->pricing->usesPv($draft)) {
            $rows[] = $row('PV', (float) $draft->field('pv') > 0 ? $this->number((float) $draft->field('pv')).' ต่อ'.$unit : 'ไม่ให้');
        } elseif ($draft->isFresh()) {
            $notes[] = 'ตลาดไทยพร้อมไม่ใช้ PV ค่ะ';
        }
        $rows[] = $row('จำนวน', $draft->field('made_to_order') ? 'ทำตามสั่ง ไม่นับสต็อก' : number_format((int) $draft->field('quantity')).' '.$unit);
        $rows[] = $row('ตัวเลือกเสริม', $addons === [] ? 'ไม่มี' : implode(' · ', array_map(fn ($a) => $a['name'].' +'.$this->number((float) $a['price']), $addons)));
        if (filled($draft->field('description'))) {
            $rows[] = $row('รายละเอียด', (string) $draft->field('description'));
        }

        $variants = ! $draft->isFresh() && $addons !== [] && $quote !== null ? $this->publisher->shopVariants($draft, $quote['store_price']) : null;
        if ($variants !== null) {
            if (! $draft->field('made_to_order')) {
                $notes[] = 'ร้าน e-commerce นับสต็อกแยกตามตัวเลือก Eve จะแบ่ง '.number_format((int) $draft->field('quantity')).' '.$unit.'ให้ '.$variants['count'].' แบบเท่า ๆ กัน'
                    .($variants['each'] < 1 ? ' บางแบบจะขึ้นว่าหมด' : '').' แก้จำนวนแต่ละแบบได้ในหน้าแก้ไขสินค้า';
            }
            if ($variants['partial']) {
                $notes[] = 'ร้าน e-commerce เลือกท็อปปิ้งได้ครั้งละ 1 อย่างค่ะ เพราะมีท็อปปิ้งหลายอย่าง';
            }
        }
        $notes[] = 'Eve จะแต่งรูปจากภาพที่คุณถ่าย และเก็บรูปเดิมไว้ในสินค้าด้วย เลือกได้ว่าจะใช้รูปไหนเป็นรูปหลัก';

        return compact('rows', 'notes', 'warnings');
    }

    // ───────────────────────── ภายใน ─────────────────────────

    /**
     * แก้ร่างภายใต้ล็อกแถว — กันสองแท็บเขียนทับกัน และกันแก้ระหว่างที่กำลังทำ
     *
     * @param  callable(EveProductDraft, array<string, mixed>): array<string, mixed>  $change
     */
    private function edit(EveProductDraft $draft, callable $change): void
    {
        DB::transaction(function () use ($draft, $change) {
            $locked = EveProductDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($locked);
            $data = $change($locked, $locked->data ?? []);
            $locked->data = array_filter($data, fn ($v) => $v !== null);
            if ($locked->isDirty() && $locked->status === EveProductDraft::FAILED) {
                $locked->forceFill(['status' => EveProductDraft::COLLECTING, 'failure_code' => null, 'failure_message' => null]);
            }
            $locked->save();
        });
        $draft->refresh();
    }

    private function assertEditable(EveProductDraft $draft): void
    {
        if (! $draft->isEditable()) {
            throw new EveProductException('NOT_EDITABLE', $draft->status === EveProductDraft::PROCESSING
                ? 'Eve กำลังทำสินค้านี้อยู่ค่ะ รอให้เสร็จก่อนนะคะ'
                : 'รายการนี้จบไปแล้วค่ะ เริ่มสินค้าใหม่ได้เลย', 409);
        }
    }

    private function cleanText(string $text, int $max, bool $lines = false): string
    {
        $text = strip_tags($text);
        $text = $lines ? preg_replace('/[^\S\n]+/u', ' ', $text) : preg_replace('/\s+/u', ' ', $text);

        return trim(mb_substr(trim((string) $text), 0, $max));
    }

    private function number(float $value): string
    {
        return str_contains($text = number_format($value, 2), '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
