{{--
 | ฟอร์มสินค้า (ใช้ร่วมกันทั้งหน้าเพิ่มและแก้ไข) — ธีม V4
 | ตัวแปร: $product (null = สร้างใหม่), $categories, $gpInfo, $gpPromoActive, $gpState (สถานะค่า GP ของร้าน), $vatInPriceRate, $vatNote, $mlmEnabled, $pvValue
 |
 | ช่องที่ส่งไปคอนโทรลเลอร์: name, short_description, description, store_price (ราคาร้าน ยังไม่รวม GP), compare_at_price,
 | cost_price, pv_value (เฉพาะเมื่อเปิดระบบค่าแนะนำ), customer_cashback, cashback_percentage (ซ่อน — คงค่าเดิม),
 | sku, stock_quantity, track_inventory, shipping_method, shipping_fee, shipping_fee_additional, free_shipping_min_amount,
 | shipping_weight_kg, free_shipping_min_amount_weight, main_image, images[], deleted_images (แก้ไข),
 | original_stock_quantity (แก้ไข — สต็อกตอนเปิดฟอร์ม),
 | category_id, brand, weight, dimensions
 |
 | ตัวคำนวณรายได้ด้านขวาเรียก POST seller.pricing.quote (PricingEngine ชุดเดียวกับตอนแบ่งเงินจริง)
 |   + shipping{...} → ราคาหน้าร้าน = ราคาออนไลน์ + ค่าส่ง (ShippingService ชุดเดียวกับตะกร้า) · ร้านจด VAT รวม VAT ในทั้งสองส่วนแล้ว
 | category_id มาจากตัวเลือก 2 ขั้น (หมวดหลัก → ประเภทย่อย) ผ่าน hidden input
 | ตัวแปรเพิ่มจาก ProductController::pricingContext: $storeShipping (ค่าส่งของร้าน), $storePrice (ราคาร้านของสินค้า, null = สร้างใหม่)
 --}}
@php
    $isEdit = $product !== null;
    $mainImageUrl = $isEdit ? \App\Services\Shop\ShopPresenter::imageUrl($product->main_image_url) : null;
    $galleryImages = $isEdit
        ? $product->images->map(fn ($img) => [
            'id' => (int) $img->id,
            'url' => \App\Services\Shop\ShopPresenter::imageUrl($img->image_url),
        ])->filter(fn ($img) => ! empty($img['url']))->values()
        : collect();
    $ui = \App\Support\Seller\SellerUi::class;

    // ต้นไม้หมวดหมู่ 2 ชั้น (หมวดหลัก → ประเภทย่อย) — หมวดที่ลึกกว่านั้นนับเป็นประเภทย่อยของหมวดหลักบนสุด
    $catById = $categories->keyBy('id');
    $catRootOf = function ($cat) use ($catById) {
        $guard = 0;
        while ($cat->parent_id && $catById->has($cat->parent_id) && $guard++ < 10) {
            $cat = $catById->get($cat->parent_id);
        }

        return $cat;
    };
    $catSort = fn ($c) => sprintf('%06d-%s', (int) ($c->sort_order ?? 0), $c->name);
    $catTree = $categories
        ->filter(fn ($c) => ! $c->parent_id || ! $catById->has($c->parent_id))
        ->sortBy($catSort)
        ->map(fn ($root) => [
            'id' => (int) $root->id,
            'name' => (string) $root->name,
            'children' => $categories
                ->filter(fn ($c) => (int) $c->id !== (int) $root->id && (int) $catRootOf($c)->id === (int) $root->id)
                ->sortBy($catSort)
                ->map(fn ($c) => ['id' => (int) $c->id, 'name' => (string) $c->name])
                ->values(),
        ])
        ->values();
    $catSelected = (string) old('category_id', $isEdit ? $product->category_id : '');
    $catMain = '';
    $catSub = '';
    if ($catSelected !== '' && $catById->has((int) $catSelected)) {
        $catMain = (string) $catRootOf($catById->get((int) $catSelected))->id;
        $catSub = $catSelected !== $catMain || $catTree->firstWhere('id', (int) $catMain)['children']->isNotEmpty() ? $catSelected : '';
    }

    // 🐛 แก้ 2026-12-25: ช่องราคาขาย = ราคาร้าน (PricingEngine::storePriceOf) ห้ามใช้ $product->price (ราคาออนไลน์ที่บวก GP แล้ว)
    //   เดิมร้านตั้ง 105 แต่ช่องแสดง 115.50 และพรีวิวบวก GP ซ้ำเป็น 127.05
    //   ส่งชื่อ store_price: ถ้าส่งเป็น price แล้วร้านตั้งราคาใหม่เท่าราคาออนไลน์เดิมพอดี resolveStorePrice จะถือว่าไม่ได้แก้ราคา
    $priceValue = old('store_price', $storePrice ?? '');

    // ร้านจด VAT: ราคาที่ลูกค้าเห็นรวม VAT แล้ว · ร้านไม่จด VAT ไม่พูดถึง VAT ในราคา
    $vatInPrice = (float) ($vatInPriceRate ?? 0) > 0;

    $formConfig = [
        'quoteUrl' => route('seller.pricing.quote'),
        'productId' => $isEdit ? (int) $product->id : null,
        'price' => (float) $priceValue,
        'compare' => (string) old('compare_at_price', $isEdit ? $product->compare_at_price : ''),
        'cost' => old('cost_price', $isEdit ? $product->cost_price : '') !== null ? (string) old('cost_price', $isEdit ? $product->cost_price : '') : '',
        'pv' => (float) old('pv_value', $pvValue ?? 0),
        'mlmEnabled' => (bool) ($mlmEnabled ?? false),
        'sku' => (string) old('sku', $isEdit ? $product->sku : ''),
        'shippingMethod' => (string) old('shipping_method', $isEdit ? ($product->shipping_method ?? 'store_default') : 'store_default'),
        'shipFee' => (string) old('shipping_fee', $isEdit ? $product->shipping_fee : 50),
        'shipAdditional' => (string) old('shipping_fee_additional', $isEdit ? $product->shipping_fee_additional : ''),
        'shipFreeMin' => (string) old('free_shipping_min_amount', $isEdit ? $product->free_shipping_min_amount : ''),
        'shipFreeMinWeight' => (string) old('free_shipping_min_amount_weight', $isEdit ? $product->free_shipping_min_amount : ''),
        'shipWeightKg' => (string) old('shipping_weight_kg', $isEdit ? $product->shipping_weight_kg : ''),
        'weightGrams' => (string) old('weight', $isEdit ? $product->weight : ''),
        'catTree' => $catTree,
        'catMain' => $catMain,
        'catSub' => $catSub,
        'mainImage' => $mainImageUrl,
        'gallery' => $galleryImages,
    ];
@endphp

<form action="{{ $isEdit ? route('seller.products.update', $product) : route('seller.products.store') }}"
      method="POST" enctype="multipart/form-data"
      x-data="productFormV4(@js($formConfig))" @submit="submitting = true">
    @csrf
    @if($isEdit)
        @method('PUT')
        <input type="hidden" name="deleted_images" :value="deletedIds.join(',')">
        {{-- สต็อกตอนเปิดฟอร์ม — คอนโทรลเลอร์ใช้กันเขียนทับยอดที่ขายไประหว่างแก้ไข (ไม่แก้สต็อก = ไม่เขียนสต็อก) --}}
        <input type="hidden" name="original_stock_quantity" value="{{ old('original_stock_quantity', (int) $product->stock_quantity) }}">
    @endif

    {{-- เงินคืนลูกค้าตั้งโดยแพลตฟอร์ม (CashbackSetting) — ช่องเดิมของร้านไม่มีผลกับเงินจริง จึงซ่อนไว้และคงค่าเดิม --}}
    <input type="hidden" name="customer_cashback" value="{{ old('customer_cashback', $isEdit ? ($product->customer_cashback ?? 0) : 0) }}">
    <input type="hidden" name="cashback_percentage" value="{{ old('cashback_percentage', $isEdit ? ($product->cashback_percentage ?? 0) : 0) }}">

    <div style="display:flex; flex-wrap:wrap; gap:18px; align-items:flex-start;">

        {{-- ── คอลัมน์ฟอร์ม ─────────────────────────────────── --}}
        <div style="flex:2 1 480px; min-width:0; display:flex; flex-direction:column; gap:18px;">

            {{-- 1) ข้อมูลพื้นฐาน --}}
            <div class="tp-card" style="padding:20px;">
                <div class="sv4-h2">📝 ข้อมูลพื้นฐาน</div>
                <div class="sv4-sub">ชื่อและรายละเอียดที่ลูกค้าจะเห็น</div>
                <div style="display:flex; flex-direction:column; gap:14px; margin-top:14px;">
                    <div data-tour="shop.product.name">
                        <label for="name" class="sv4-label">ชื่อสินค้า <span class="req">*</span></label>
                        <input type="text" name="name" id="name" required maxlength="255" class="tp-input"
                               value="{{ old('name', $isEdit ? $product->name : '') }}" placeholder="เช่น ผ้าไหมไทยทอมือ ลายดอกพิกุล 2 เมตร">
                        <div class="sv4-hint">ใส่ยี่ห้อ รุ่น ขนาด สี ให้ครบ ลูกค้าค้นหาเจอง่ายขึ้น</div>
                        @error('name')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div data-tour="shop.product.short-desc">
                        <label for="short_description" class="sv4-label">คำอธิบายสั้น</label>
                        <textarea name="short_description" id="short_description" rows="2" maxlength="500" class="tp-input"
                                  placeholder="สรุปจุดเด่นของสินค้าในประโยคเดียว">{{ old('short_description', $isEdit ? $product->short_description : '') }}</textarea>
                        <div class="sv4-hint">แสดงในหน้ารายการสินค้า (แนะนำไม่เกิน 150 ตัวอักษร)</div>
                        @error('short_description')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div data-tour="shop.product.description">
                        <label for="description" class="sv4-label">รายละเอียดสินค้า</label>
                        <textarea name="description" id="description" rows="6" class="tp-input"
                                  placeholder="คุณสมบัติ วัสดุ วิธีใช้ สิ่งที่ได้รับในกล่อง ฯลฯ">{{ old('description', $isEdit ? $product->description : '') }}</textarea>
                        @error('description')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            {{-- 2) ราคาและต้นทุน --}}
            <div class="tp-card" style="padding:20px;">
                <div class="sv4-row" style="flex-wrap:wrap;">
                    <div>
                        <div class="sv4-h2">💰 ราคาและต้นทุน</div>
                        <div class="sv4-sub">{{ $vatInPrice ? 'ราคาที่ลูกค้าเห็นรวม GP และ VAT แล้ว' : 'ราคาที่ลูกค้าเห็นรวม GP แล้ว' }} — ดูรายได้สุทธิแบบสดที่แผงด้านขวา</div>
                    </div>
                    <a href="{{ route('seller.pricing.planner', $isEdit ? ['product_id' => $product->id] : []) }}" class="tp-btn tp-btn-sm" data-tour="shop.product.planner">💡 วางแผนราคา & กลยุทธ์</a>
                </div>
                <div class="sv4-grid" style="margin-top:14px;">
                    <div data-tour="shop.product.price">
                        <label for="price" class="sv4-label">ราคาขาย (บาท) <span class="req">*</span></label>
                        <input type="number" name="store_price" id="price" required min="0" step="0.01" inputmode="decimal" class="tp-input tp-num"
                               x-model="price" value="{{ $priceValue }}" placeholder="0.00">
                        <div class="sv4-hint">ราคาของร้าน ยังไม่รวม {{ $vatInPrice ? 'GP และ VAT' : 'GP' }} ระบบบวกให้เองตอนแสดงให้ลูกค้าเห็น</div>
                        @error('store_price')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div data-tour="shop.product.compare-price">
                        <label for="compare_at_price" class="sv4-label">ราคาก่อนลด (บาท)</label>
                        <input type="number" name="compare_at_price" id="compare_at_price" min="0" step="0.01" inputmode="decimal" class="tp-input tp-num"
                               x-model="compare" value="{{ $formConfig['compare'] }}" placeholder="ไม่บังคับ">
                        <div class="sv4-hint">ราคาร้านก่อนลด ต้องเป็นราคาที่เคยขายจริง (ห้ามตั้งสูงเกินจริงให้ดูลดเยอะ)</div>
                        {{-- ร้านกรอกบนฐานราคาร้าน ลูกค้าเห็นราคาที่บวกแล้ว → บอกตัวเลขที่ลูกค้าเห็นจริง และเตือนเมื่อจะไม่เห็นส่วนลด --}}
                        <div class="sv4-hint" style="color:{{ $ui::OK }}; font-weight:700;" x-show="compareView" x-cloak
                             x-text="compareView ? 'ลูกค้าเห็น ' + money(compareView.before) + ' → ' + money(compareView.now) + ' (ลด ' + compareView.percent + '%)' : ''"></div>
                        <div class="sv4-err" x-show="compareTooLow" x-cloak>ต้องสูงกว่าราคาขายของร้าน ไม่อย่างนั้นลูกค้าจะไม่เห็นป้ายลดราคา</div>
                        @error('compare_at_price')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div data-tour="shop.product.cost">
                        <label for="cost_price" class="sv4-label">ต้นทุนต่อชิ้น (บาท)</label>
                        <input type="number" name="cost_price" id="cost_price" min="0" step="0.01" inputmode="decimal" class="tp-input tp-num"
                               x-model="cost" value="{{ old('cost_price', $isEdit ? $product->cost_price : '') }}" placeholder="ใช้คำนวณกำไร">
                        <div class="sv4-hint">ลูกค้าไม่เห็นตัวเลขนี้</div>
                        @error('cost_price')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                </div>

                {{-- GP / VAT อ่านอย่างเดียว (แพลตฟอร์มกำหนด) --}}
                <div class="sv4-grid" style="margin-top:14px;" data-tour="shop.product.fees">
                    <div class="sv4-well">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                            <span style="font-size:12px; font-weight:700; color:var(--ink2);">🔒 ค่า GP แพลตฟอร์ม</span>
                            @if($gpPromoActive ?? false)
                                <span class="sv4-pill" style="{{ $ui::pill($ui::OK) }}">🎉 ฟรีค่า GP</span>
                            @endif
                        </div>
                        <div class="tp-num" style="font-size:22px; font-weight:800; margin-top:4px; color:{{ ($gpInfo['rate'] ?? 0) > 0 ? 'var(--ink)' : $ui::OK }};">
                            {{ isset($gpInfo['rate']) ? rtrim(rtrim(number_format((float) $gpInfo['rate'], 2), '0'), '.') . '%' : '—' }}
                        </div>
                        <div class="sv4-hint" style="margin-top:2px;">{{ $gpInfo['label_th'] ?? '' }} · ผู้ขายเปลี่ยนเองไม่ได้</div>
                        @if(($gpState['free'] ?? false) || ($gpState['pending'] ?? false))
                            <div class="sv4-hint">{{ $gpState['note'] }} หมดช่วงฟรีแล้วราคาร้านเท่าเดิม ระบบคิดราคาที่ลูกค้าเห็นให้ใหม่เอง</div>
                        @endif
                    </div>
                    <div class="sv4-well">
                        <span style="font-size:12px; font-weight:700; color:var(--ink2);">🧾 ภาษีของร้าน</span>
                        <div style="font-size:15px; font-weight:800; margin-top:6px;">{{ $vatNote['title'] ?? '' }}</div>
                        <div class="sv4-hint" style="margin-top:2px;">
                            {{ $vatNote['note'] ?? '' }}
                            · <a href="{{ route('seller.store.settings') }}#tax" class="sv4-link">ตั้งค่า</a>
                        </div>
                    </div>
                    @if($mlmEnabled ?? false)
                        {{-- ค่าแนะนำ (PV) — ฟีเจอร์เฉพาะเว็บ แสดงเมื่อแพลตฟอร์มเปิดระบบแนะนำเท่านั้น --}}
                        <div data-tour="shop.product.pv">
                            <label for="pv_value" class="sv4-label">ค่าแนะนำ (PV ต่อชิ้น)</label>
                            <input type="number" name="pv_value" id="pv_value" min="0" step="0.01" inputmode="decimal" class="tp-input tp-num"
                                   x-model="pv" value="{{ old('pv_value', $pvValue ?? 0) }}" placeholder="0">
                            <div class="sv4-hint">คะแนนสำหรับจ่ายค่าแนะนำให้ผู้ที่ช่วยแนะนำสินค้า 0 = ไม่หักค่าแนะนำ · ตั้งได้ไม่เกิน {{ rtrim(rtrim(number_format(\App\Services\Seller\SellerProductService::MAX_SELLER_PV_PERCENT, 2), '0'), '.') }}% ของราคาสินค้า</div>
                            @error('pv_value')<div class="sv4-err">{{ $message }}</div>@enderror
                        </div>
                    @endif
                </div>
            </div>

            {{-- 3) สต็อก --}}
            <div class="tp-card" style="padding:20px;">
                <div class="sv4-h2">📊 สต็อกสินค้า</div>
                <div class="sv4-grid" style="margin-top:14px;">
                    <div data-tour="shop.product.sku">
                        <label for="sku" class="sv4-label">SKU (รหัสสินค้า)</label>
                        <div style="display:flex; gap:8px;">
                            <input type="text" name="sku" id="sku" maxlength="100" class="tp-input tp-num" x-model="sku"
                                   value="{{ old('sku', $isEdit ? $product->sku : '') }}" placeholder="ว่าง = สร้างให้อัตโนมัติ" autocomplete="off">
                            <button type="button" class="tp-btn" @click="generateSku()" title="สร้าง SKU อัตโนมัติ">🎲</button>
                        </div>
                        @error('sku')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div data-tour="shop.product.stock" x-data="{ vOn: {{ ($variantEditor['enabled'] ?? false) ? 'true' : 'false' }}, vTotal: 0 }"
                         @variants-changed.window="vOn = $event.detail.enabled; vTotal = $event.detail.total">
                        <label for="stock_quantity" class="sv4-label">จำนวนในสต็อก <span class="req">*</span></label>
                        <input type="number" name="stock_quantity" id="stock_quantity" required min="0" step="1" inputmode="numeric" class="tp-input tp-num"
                               value="{{ old('stock_quantity', $isEdit ? $product->stock_quantity : 0) }}"
                               :readonly="vOn" x-effect="if (vOn) $el.value = vTotal">
                        <div class="sv4-hint" x-show="vOn" x-cloak>สินค้านี้มีตัวเลือก สต็อกรวมคำนวณจากตารางตัวเลือกด้านล่าง</div>
                        @error('stock_quantity')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                </div>
                <label class="sv4-well" style="display:flex; align-items:center; gap:12px; margin-top:14px; cursor:pointer;" data-tour="shop.product.track">
                    <input type="hidden" name="track_inventory" value="0">
                    <span class="sv4-switch">
                        <input type="checkbox" name="track_inventory" value="1" @checked(old('track_inventory', $isEdit ? $product->track_inventory : true))>
                        <span></span>
                    </span>
                    <span style="min-width:0;">
                        <span style="font-weight:800; font-size:13px;">ติดตามสต็อก</span>
                        <span class="sv4-hint" style="display:block; margin-top:1px;">ระบบตัดสต็อกเมื่อขาย และหยุดรับออเดอร์เมื่อสินค้าหมด</span>
                    </span>
                </label>
            </div>

            {{-- 3.5) ตัวเลือกสินค้า (สี / ขนาด) — แต่ละแบบมีราคา สต็อก SKU ของตัวเอง (ProductVariantService) --}}
            <div class="tp-card" style="padding:20px;" data-tour="shop.product.variants"
                 x-data="productVariantsV4(@js(old('variants_json') ? json_decode(old('variants_json'), true) : ($variantEditor ?? ['enabled' => false, 'options' => [], 'rows' => []])))">
                <input type="hidden" name="variants_json" :value="json">
                <label class="sv4-row" style="cursor:pointer;" data-tour="shop.product.variants-toggle">
                    <span style="min-width:0;">
                        <span class="sv4-h2">🎨 ตัวเลือกสินค้า</span>
                        <span class="sv4-sub" style="display:block;">เช่น สี หรือ ขนาด ลูกค้าเลือกก่อนกดซื้อ แต่ละแบบตั้งราคาและสต็อกแยกได้</span>
                    </span>
                    <span class="sv4-switch">
                        <input type="checkbox" x-model="enabled" @change="toggle()" aria-label="ใช้ตัวเลือกสินค้า">
                        <span></span>
                    </span>
                </label>
                @error('variants')<div class="sv4-err" style="margin-top:10px;">{{ $message }}</div>@enderror

                <div x-show="enabled" x-cloak style="margin-top:14px; display:flex; flex-direction:column; gap:14px;">
                    <template x-for="(group, gi) in options" :key="gi">
                        <div class="sv4-well" data-tour="shop.product.variant-group">
                            <div class="sv4-row" style="gap:8px;">
                                <input type="text" class="tp-input" maxlength="30" x-model="group.name" @input="emit()"
                                       :placeholder="gi === 0 ? 'ชื่อกลุ่ม เช่น สี' : 'ชื่อกลุ่ม เช่น ขนาด'" aria-label="ชื่อกลุ่มตัวเลือก">
                                <button type="button" class="tp-btn tp-btn-sm" @click="removeGroup(gi)">ลบกลุ่ม</button>
                            </div>
                            <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:10px;">
                                <template x-for="(value, vi) in group.values" :key="vi">
                                    <span class="tp-pill" style="padding:6px 10px; color:var(--ink); background:var(--surf); box-shadow:var(--raise);">
                                        <span x-text="value"></span>
                                        <button type="button" @click="removeValue(gi, vi)" style="border:0; background:none; cursor:pointer; color:var(--ink2); padding:0 0 0 4px;" :aria-label="'ลบ ' + value">✕</button>
                                    </span>
                                </template>
                            </div>
                            <div style="display:flex; gap:8px; margin-top:10px;">
                                <input type="text" class="tp-input" maxlength="80" x-model="drafts[gi]" @keydown.enter.prevent="addValue(gi)"
                                       placeholder="พิมพ์ตัวเลือก แล้วกดเพิ่ม เช่น แดง" aria-label="ตัวเลือกใหม่" data-tour="shop.product.variant-value">
                                <button type="button" class="tp-btn" @click="addValue(gi)">เพิ่ม</button>
                            </div>
                        </div>
                    </template>

                    <button type="button" class="tp-btn tp-btn-sm" style="align-self:flex-start;" x-show="options.length < 2" @click="addGroup()" data-tour="shop.product.variant-add-group">+ เพิ่มกลุ่มตัวเลือก</button>

                    <div x-show="rows.length > 0" data-tour="shop.product.variant-table">
                        <div class="sv4-row" style="flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                            <span style="font-weight:800; font-size:13px;">ราคาและสต็อกของแต่ละแบบ (<span x-text="rows.length"></span> แบบ)</span>
                            <span style="display:flex; gap:6px; flex-wrap:wrap;">
                                <button type="button" class="tp-btn tp-btn-sm" @click="fillPrice()">ใช้ราคาขายกับทุกแบบ</button>
                            </span>
                        </div>
                        <div style="overflow-x:auto;">
                            <table style="width:100%; border-collapse:collapse; font-size:13px; min-width:520px;">
                                <thead>
                                    <tr style="text-align:left; color:var(--ink2);">
                                        <th style="padding:6px 8px;">ตัวเลือก</th>
                                        <th style="padding:6px 8px; width:120px;">ราคา (บาท)</th>
                                        <th style="padding:6px 8px; width:100px;">สต็อก</th>
                                        <th style="padding:6px 8px; width:150px;">SKU</th>
                                        <th style="padding:6px 8px; width:70px;">ขาย</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="row in rows" :key="row.key">
                                        <tr :style="row.active ? '' : 'opacity:.55;'">
                                            <td style="padding:6px 8px; font-weight:700;" x-text="row.values.join(' / ')"></td>
                                            <td style="padding:6px 8px;"><input type="number" step="0.01" inputmode="decimal" class="tp-input tp-num" x-model="row.price" @input="emit()" :aria-label="'ราคา ' + row.values.join(' / ')"></td>
                                            <td style="padding:6px 8px;"><input type="number" step="1" inputmode="numeric" class="tp-input tp-num" x-model="row.stock" @input="emit()" :aria-label="'สต็อก ' + row.values.join(' / ')"></td>
                                            <td style="padding:6px 8px;"><input type="text" maxlength="100" class="tp-input tp-num" x-model="row.sku" @input="emit()" placeholder="อัตโนมัติ" :aria-label="'SKU ' + row.values.join(' / ')"></td>
                                            <td style="padding:6px 8px;"><input type="checkbox" x-model="row.active" @change="emit()" :aria-label="'เปิดขาย ' + row.values.join(' / ')"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <div class="sv4-hint">ปิดช่อง "ขาย" เพื่อหยุดขายแบบนั้นชั่วคราว ราคาบนการ์ดสินค้าจะแสดงราคาต่ำสุดของแบบที่เปิดขาย</div>
                    </div>
                    <div class="sv4-err" x-show="tooMany" x-cloak>ตัวเลือกรวมกันได้ไม่เกิน 100 แบบ</div>
                </div>
            </div>

            {{-- 4) การจัดส่ง (ร้านกำหนดเอง) — ราคาหน้าร้านรวมค่าส่งดูได้สดที่แผงด้านขวา --}}
            @php($ss = $storeShipping ?? [])
            <div class="tp-card" style="padding:20px;">
                <div class="sv4-row" style="flex-wrap:wrap;">
                    <div>
                        <div class="sv4-h2">🚚 การจัดส่ง</div>
                        <div class="sv4-sub">ตั้งค่าส่งพัสดุของสินค้าชิ้นนี้เอง — ดูราคาที่ลูกค้าจ่ายรวมค่าส่งที่แผงด้านขวา</div>
                    </div>
                    <a href="{{ route('seller.store.settings') }}#sales" class="tp-btn tp-btn-sm">⚙️ ค่าส่งของร้าน</a>
                </div>
                <div style="margin-top:14px;" data-tour="shop.product.shipping-method">
                    <label for="shipping_method" class="sv4-label">วิธีคิดค่าจัดส่ง</label>
                    <select name="shipping_method" id="shipping_method" class="tp-input" x-model="shippingMethod">
                        <option value="store_default">ใช้ค่าส่งของร้าน (ต่อออเดอร์)</option>
                        <option value="free">ส่งฟรี (ร้านออกค่าส่งเอง)</option>
                        <option value="flat_rate">ตั้งค่าส่งเอง: ชิ้นแรก + ชิ้นถัดไป</option>
                        <option value="weight_based">คิดตามน้ำหนัก</option>
                    </select>
                    @error('shipping_method')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>

                <div class="sv4-grid" style="margin-top:14px;" x-show="shippingMethod === 'flat_rate'" x-cloak>
                    <div>
                        <label for="shipping_fee" class="sv4-label">ค่าส่งชิ้นแรก (บาท)</label>
                        <input type="number" name="shipping_fee" id="shipping_fee" min="0" max="{{ \App\Http\Controllers\Seller\ProductController::MAX_SHIPPING_FEE }}" step="0.01" inputmode="decimal"
                               class="tp-input tp-num" :disabled="shippingMethod !== 'flat_rate'" x-model="shipFee">
                        <div class="sv4-hint">สูงสุด ฿{{ number_format(\App\Http\Controllers\Seller\ProductController::MAX_SHIPPING_FEE) }}</div>
                        @error('shipping_fee')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="shipping_fee_additional" class="sv4-label">ชิ้นถัดไปชิ้นละ (บาท)</label>
                        <input type="number" name="shipping_fee_additional" id="shipping_fee_additional" min="0" max="{{ \App\Http\Controllers\Seller\ProductController::MAX_SHIPPING_FEE }}" step="0.01" inputmode="decimal"
                               class="tp-input tp-num" :disabled="shippingMethod !== 'flat_rate'" x-model="shipAdditional" placeholder="ว่าง = คิดครั้งเดียว">
                        <div class="sv4-hint">ว่าง/0 = ซื้อกี่ชิ้นก็จ่ายค่าส่งชิ้นแรกครั้งเดียว</div>
                        @error('shipping_fee_additional')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="free_shipping_min_amount" class="sv4-label">ส่งฟรีเมื่อซื้อครบ (บาท)</label>
                        <input type="number" name="free_shipping_min_amount" id="free_shipping_min_amount" min="0" step="0.01" inputmode="decimal"
                               class="tp-input tp-num" :disabled="shippingMethod !== 'flat_rate'" x-model="shipFreeMin" placeholder="ว่าง = ไม่มี">
                        @error('free_shipping_min_amount')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="sv4-grid" style="margin-top:14px;" x-show="shippingMethod === 'weight_based'" x-cloak>
                    <div>
                        <label for="shipping_weight_kg" class="sv4-label">น้ำหนักจัดส่งต่อชิ้น (กก.)</label>
                        <input type="number" name="shipping_weight_kg" id="shipping_weight_kg" min="0" step="0.001" inputmode="decimal"
                               class="tp-input tp-num" :disabled="shippingMethod !== 'weight_based'" x-model="shipWeightKg" placeholder="เช่น 0.5">
                        <div class="sv4-hint">รวมบรรจุภัณฑ์ · ว่าง = ใช้ช่อง "น้ำหนัก (กรัม)" ด้านล่าง</div>
                        @error('shipping_weight_kg')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="free_shipping_min_amount_weight" class="sv4-label">ส่งฟรีเมื่อซื้อครบ (บาท)</label>
                        <input type="number" name="free_shipping_min_amount_weight" id="free_shipping_min_amount_weight" min="0" step="0.01" inputmode="decimal"
                               class="tp-input tp-num" :disabled="shippingMethod !== 'weight_based'" x-model="shipFreeMinWeight" placeholder="ว่าง = ไม่มี">
                        @error('free_shipping_min_amount_weight')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="sv4-note" style="margin-top:14px; --c:var(--accent1);" data-tour="shop.product.shipping-note">
                    <span x-show="shippingMethod === 'store_default'">
                        ค่าส่งของร้าน ฿{{ number_format((float) ($ss['flat_fee'] ?? 50)) }} ต่อออเดอร์{{ ($ss['flat_fee_is_custom'] ?? false) ? '' : ' (ค่ามาตรฐานระบบ)' }}
                        · ส่งฟรีเมื่อซื้อจากร้านครบ ฿{{ number_format((float) ($ss['free_threshold'] ?? 500)) }}{{ ($ss['free_threshold_is_custom'] ?? false) ? '' : ' (ค่ามาตรฐานระบบ)' }}
                        · <a href="{{ route('seller.store.settings') }}#sales" class="sv4-link">แก้ค่าส่งของร้าน</a>
                    </span>
                    <span x-show="shippingMethod === 'free'" x-cloak>ลูกค้าไม่ต้องจ่ายค่าส่ง ร้านออกค่าขนส่งเอง — ควรรวมค่าส่งไว้ในราคาสินค้า</span>
                    <span x-show="shippingMethod === 'flat_rate'" x-cloak>ตัวอย่าง: ชิ้นแรก ฿40 ชิ้นถัดไป ฿10 → ซื้อ 3 ชิ้นจ่ายค่าส่ง ฿60</span>
                    <span x-show="shippingMethod === 'weight_based'" x-cloak>
                        @if($ss['weight_custom'] ?? false)
                            อัตราของร้าน: กิโลแรก ฿{{ number_format((float) $ss['weight_first_kg_fee'], 2) }} · กิโลถัดไปกิโลละ ฿{{ number_format((float) ($ss['weight_extra_kg_fee'] ?? 0), 2) }} (เศษกิโลปัดขึ้น)
                        @else
                            ร้านยังไม่ได้ตั้งอัตราตามน้ำหนัก ระบบใช้อัตรามาตรฐานไปก่อน
                        @endif
                        · <a href="{{ route('seller.store.settings') }}#sales" class="sv4-link">ตั้งอัตราของร้าน</a>
                    </span>
                </div>
                @if($ss['rider_enabled'] ?? false)
                    <div class="sv4-hint" style="margin-top:8px;">🛵 ถ้าลูกค้าเลือกส่งด้วยไรเดอร์ ค่าส่งคิดตามระยะทางจริง แทนค่าส่งพัสดุด้านบน</div>
                @endif
            </div>

            {{-- 5) รูปภาพ --}}
            <div class="tp-card" style="padding:20px;">
                <div class="sv4-h2">🖼️ รูปภาพสินค้า</div>
                <div class="sv4-sub">JPG, PNG, WebP ไม่เกิน 5MB ต่อรูป · แนะนำ 1200×1200 พิกเซล</div>

                <div style="display:flex; flex-wrap:wrap; gap:18px; margin-top:14px;">
                    <div style="flex:0 0 auto;" data-tour="shop.product.main-image">
                        <label for="main_image" class="sv4-label">รูปหลัก @unless($isEdit)<span class="req">*</span>@endunless</label>
                        <label for="main_image" style="display:grid; place-items:center; width:170px; height:170px; border-radius:18px; box-shadow:var(--inset); cursor:pointer; overflow:hidden; background:var(--surf);">
                            <img x-show="mainPreview" :src="mainPreview" alt="ตัวอย่างรูปหลัก" style="width:100%; height:100%; object-fit:cover;">
                            <span x-show="!mainPreview" style="text-align:center; color:var(--ink2); font-size:12px; padding:10px;">
                                <span style="font-size:30px; display:block;">📷</span>แตะเพื่อเลือกรูป
                            </span>
                        </label>
                        <input type="file" name="main_image" id="main_image" accept="image/jpeg,image/png,image/webp,image/gif"
                               @unless($isEdit) required @endunless @change="onMainChange($event)"
                               style="margin-top:8px; font-size:12px; max-width:170px; color:var(--ink2);">
                        @error('main_image')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>

                    <div style="flex:1 1 260px; min-width:0;" data-tour="shop.product.gallery">
                        <label for="images" class="sv4-label">รูปเพิ่มเติม (สูงสุด 10 รูป)</label>
                        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(84px, 1fr)); gap:10px;">
                            <template x-for="img in gallery" :key="'e' + img.id">
                                <div style="position:relative; aspect-ratio:1; border-radius:14px; overflow:hidden; box-shadow:var(--inset-sm);"
                                     :style="img.removed ? 'opacity:.35; filter:grayscale(1);' : ''">
                                    <img :src="img.url" alt="รูปสินค้าเพิ่มเติม" style="width:100%; height:100%; object-fit:cover;">
                                    <button type="button" class="tp-icon-btn" @click="toggleRemove(img)"
                                            :title="img.removed ? 'เก็บรูปนี้ไว้' : 'ลบรูปนี้'"
                                            style="position:absolute; top:5px; right:5px; width:28px; height:28px; border-radius:9px; font-size:12px;"
                                            x-text="img.removed ? '↺' : '✕'"></button>
                                </div>
                            </template>
                            <template x-for="(src, i) in newPreviews" :key="'n' + i">
                                <div style="position:relative; aspect-ratio:1; border-radius:14px; overflow:hidden; box-shadow:0 0 0 2px var(--accent1);">
                                    <img :src="src" alt="รูปใหม่" style="width:100%; height:100%; object-fit:cover;">
                                    <span class="sv4-pill tp-pill-gold" style="position:absolute; left:5px; top:5px; font-size:10px; color:var(--tp-on-accent, #fff);">ใหม่</span>
                                </div>
                            </template>
                            <label for="images" style="aspect-ratio:1; border-radius:14px; box-shadow:var(--inset); display:grid; place-items:center; cursor:pointer; color:var(--ink2); font-size:12px; text-align:center;">
                                <span><span style="font-size:22px; display:block;">➕</span>เพิ่มรูป</span>
                            </label>
                        </div>
                        <input type="file" name="images[]" id="images" multiple accept="image/jpeg,image/png,image/webp,image/gif"
                               x-ref="galleryInput" @change="onGalleryChange($event)" style="position:absolute; width:1px; height:1px; opacity:0; pointer-events:none;">
                        <div class="sv4-hint" x-show="newPreviews.length > 0">
                            เลือกรูปใหม่ <span x-text="newPreviews.length"></span> รูป · <button type="button" class="sv4-link" style="background:none; border:0; padding:0; cursor:pointer; font:inherit;" @click="clearGallery()">ล้างรูปที่เลือก</button>
                        </div>
                        <div class="sv4-hint" x-show="deletedIds.length > 0" style="color:{{ $ui::BAD }};">จะลบรูปเดิม <span x-text="deletedIds.length"></span> รูปเมื่อกดบันทึก</div>
                        <div class="sv4-err" x-show="galleryError" x-text="galleryError"></div>
                        @error('images.*')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                </div>
                <x-seller.photo-check :item="$product" />
            </div>

            {{-- 6) หมวดหมู่และรายละเอียด --}}
            <div class="tp-card" style="padding:20px;">
                <div class="sv4-h2">🏷️ หมวดหมู่และรายละเอียด</div>
                <div class="sv4-grid" style="margin-top:14px;">
                    {{-- หมวดหมู่ 2 ขั้น: เลือกว่าจะขายอะไร (หมวดหลัก) ก่อน แล้วค่อยเลือกประเภทย่อย → ตัวเลือกสั้นลง --}}
                    <div style="grid-column:1 / -1;" data-tour="shop.product.category">
                        <input type="hidden" name="category_id" :value="categoryId">
                        <div class="sv4-grid">
                            <div>
                                <label for="category_main" class="sv4-label">ขายสินค้าประเภทไหน (หมวดหลัก) <span class="req">*</span></label>
                                <select id="category_main" required class="tp-input" x-model="catMain" @change="catSub = ''">
                                    <option value="">— เลือกหมวดหลัก —</option>
                                    <template x-for="root in catTree" :key="root.id">
                                        <option :value="String(root.id)" x-text="root.name" :selected="String(root.id) === catMain"></option>
                                    </template>
                                </select>
                            </div>
                            <div x-show="subOptions.length > 0" x-cloak>
                                <label for="category_sub" class="sv4-label">ประเภทย่อย <span class="req">*</span></label>
                                <select id="category_sub" class="tp-input" x-model="catSub" :required="subOptions.length > 0">
                                    <option value="">— เลือกประเภทย่อย —</option>
                                    <template x-for="child in subOptions" :key="child.id">
                                        <option :value="String(child.id)" x-text="child.name" :selected="String(child.id) === catSub"></option>
                                    </template>
                                    <option :value="catMain" :selected="catSub === catMain">อื่นๆ ในหมวดนี้</option>
                                </select>
                            </div>
                        </div>
                        @error('category_id')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div data-tour="shop.product.brand">
                        <label for="brand" class="sv4-label">แบรนด์</label>
                        <input type="text" name="brand" id="brand" maxlength="100" class="tp-input"
                               value="{{ old('brand', $isEdit ? $product->brand : '') }}" placeholder="ชื่อแบรนด์หรือผู้ผลิต">
                        @error('brand')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div data-tour="shop.product.weight">
                        <label for="weight" class="sv4-label">น้ำหนัก (กรัม)</label>
                        <input type="number" name="weight" id="weight" min="0" step="0.01" class="tp-input tp-num"
                               x-model="weightGrams" placeholder="0">
                        @error('weight')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div data-tour="shop.product.dimensions">
                        <label for="dimensions" class="sv4-label">ขนาด</label>
                        <input type="text" name="dimensions" id="dimensions" maxlength="100" class="tp-input"
                               value="{{ old('dimensions', $isEdit ? $product->dimensions : '') }}" placeholder="เช่น 10 × 20 × 5 ซม.">
                        @error('dimensions')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div style="display:flex; flex-wrap:wrap; gap:10px; padding-bottom:8px;" data-tour="shop.product.save">
                <button type="submit" class="tp-btn tp-btn-primary" style="height:48px; padding:0 26px; font-size:14px;" :disabled="submitting">
                    <span x-show="!submitting">💾 {{ $isEdit ? 'บันทึกการแก้ไข' : 'บันทึกสินค้า' }}</span>
                    <span x-show="submitting" x-cloak>กำลังบันทึก…</span>
                </button>
                <a href="{{ route('seller.products.index') }}" class="tp-btn" style="height:48px; padding:0 22px;">ยกเลิก</a>
            </div>
        </div>

        {{-- ── แผงรายได้สด (PricingEngine) ──────────────────── --}}
        <aside style="flex:1 1 300px; min-width:0; position:sticky; top:84px; display:flex; flex-direction:column; gap:14px;">
            {{-- ราคาหน้าร้าน: สิ่งที่ลูกค้าเห็นและจ่ายจริง (ราคาสินค้า + ค่าส่งพัสดุ ตามสูตรตะกร้าจริง) --}}
            <div class="tp-card" style="padding:20px;" data-tour="shop.product.storefront-price">
                <div class="sv4-row">
                    <div class="sv4-h2">🏪 ราคาหน้าร้าน</div>
                    <span class="sv4-pill tp-pill-soft" x-show="sf" x-text="sf ? sf.label_th : ''"></span>
                </div>
                <div class="sv4-sub">ราคาที่ลูกค้าเห็นและจ่ายจริงรวมค่าส่งพัสดุ</div>

                <template x-if="!sf">
                    <div class="sv4-well" style="margin-top:14px; font-size:12.5px; color:var(--ink2); text-align:center;">กรอกราคาขายเพื่อดูราคาหน้าร้าน</div>
                </template>
                <template x-if="sf">
                    <div style="margin-top:14px;">
                        <div class="sv4-kv"><span x-text="Number(sf.vat_in_price_rate) > 0 ? 'ราคาสินค้าที่ลูกค้าเห็น (รวม GP และ VAT ' + Number(sf.vat_in_price_rate) + '% แล้ว)' : 'ราคาสินค้าที่ลูกค้าเห็น (รวม GP แล้ว)'">ราคาสินค้าที่ลูกค้าเห็น</span><span class="tp-num" style="white-space:nowrap; overflow-wrap:normal;" x-text="money(sf.price)"></span></div>
                        <div class="sv4-kv">
                            <span>ค่าส่ง (ซื้อ 1 ชิ้น)</span>
                            <span class="tp-num" :style="sf.fee_one > 0 ? '' : 'color:{{ $ui::OK }}; font-weight:800;'" x-text="sf.fee_one > 0 ? '+' + money(sf.fee_one) : 'ส่งฟรี'"></span>
                        </div>
                        <div class="sv4-well" style="margin-top:10px; text-align:center;">
                            <div style="font-size:11.5px; color:var(--ink2);">ลูกค้าจ่ายรวม (1 ชิ้น)</div>
                            <div class="tp-num" style="font-size:28px; font-weight:800;" x-text="money(sf.buyer_total_one)"></div>
                            <div style="font-size:12px; margin-top:2px;">
                                ซื้อ 2 ชิ้น: ค่าส่ง <b class="tp-num" x-text="sf.fee_two > 0 ? money(sf.fee_two) : 'ฟรี'"></b>
                                · รวม <b class="tp-num" x-text="money(sf.buyer_total_two)"></b>
                            </div>
                        </div>
                        <div class="sv4-hint" style="margin-top:8px;" x-text="sf.note_th"></div>
                        <template x-if="sf.free_min">
                            <div class="sv4-hint" style="margin-top:4px;">🎁 ส่งฟรีเมื่อซื้อครบ <b class="tp-num" x-text="money(sf.free_min)"></b></div>
                        </template>
                        <div class="sv4-note" style="margin-top:10px; --c:var(--accent1);" x-show="sf.fee_one > 0">
                            ค่าส่งที่ลูกค้าจ่ายเข้าร้านเต็มจำนวน (ไม่หัก GP) → ร้านได้รวม <b class="tp-num" x-text="money(sf.seller_receive_one)"></b> ต่อออเดอร์ 1 ชิ้น ก่อนหักค่าขนส่งที่จ่ายจริง
                        </div>
                        <template x-if="sf.rider_enabled">
                            <div class="sv4-hint" style="margin-top:6px;">🛵 ลูกค้าเลือกไรเดอร์ได้ — ค่าส่งไรเดอร์คิดตามระยะทางตอนสั่ง</div>
                        </template>
                    </div>
                </template>
            </div>

            <div class="tp-card" style="padding:20px;" data-tour="shop.product.net">
                <div class="sv4-row">
                    <div class="sv4-h2">🧮 คุณจะได้รับ</div>
                    <span class="sv4-pill tp-pill-soft" x-show="loading" x-cloak>กำลังคำนวณ…</span>
                </div>
                <div class="sv4-sub">คำนวณด้วยสูตรเดียวกับตอนแบ่งเงินจริง ต่อ 1 ชิ้น</div>

                <template x-if="!quote && !error">
                    <div class="sv4-well" style="margin-top:14px; font-size:12.5px; color:var(--ink2); text-align:center;">กรอกราคาขายเพื่อดูรายได้สุทธิ</div>
                </template>
                <div class="sv4-err" x-show="error" x-text="error" style="margin-top:12px;"></div>

                <template x-if="quote">
                    <div style="margin-top:14px;">
                        <div style="display:flex; flex-direction:column; gap:2px;">
                            <template x-for="line in quote.lines" :key="line.key">
                                <div class="sv4-kv" :style="line.kind === 'result' ? 'font-size:14px; border-top:1px dashed color-mix(in srgb, var(--ink2) 30%, transparent); padding-top:8px; margin-top:4px;' : ''">
                                    <span x-text="line.label_th" :style="line.kind === 'result' ? 'color:var(--ink); font-weight:800;' : ''"></span>
                                    <span class="tp-num" :style="lineStyle(line)" x-text="money(line.amount, line.kind === 'deduction')"></span>
                                </div>
                            </template>
                        </div>
                        <div class="sv4-well" style="margin-top:12px; text-align:center;">
                            <div style="font-size:11.5px; color:var(--ink2);">ร้านได้รับสุทธิต่อชิ้น</div>
                            <div class="tp-num" style="font-size:28px; font-weight:800;" :style="'color:' + (quote.seller_net < 0 ? '{{ $ui::BAD }}' : '{{ $ui::OK }}')" x-text="money(quote.seller_net)"></div>
                            <template x-if="quote.margin_percent !== null">
                                <div style="font-size:12px; margin-top:2px;">
                                    กำไร <b class="tp-num" x-text="money(quote.profit)"></b>
                                    (<span class="tp-num" x-text="Number(quote.margin_percent).toFixed(1) + '%'"></span> ของราคาขาย)
                                </div>
                            </template>
                            <template x-if="quote.margin_percent === null">
                                <div class="sv4-hint">กรอกต้นทุนเพื่อดูกำไร</div>
                            </template>
                        </div>
                        <template x-if="quote.gp_promo_active">
                            <div class="sv4-note" style="margin-top:10px; --c:{{ $ui::OK }};">🎉 ตอนนี้ฟรีค่า GP — ไม่มีส่วนที่บวกเพิ่มบนราคาร้าน</div>
                        </template>
                        <template x-for="w in quote.warnings" :key="w.code">
                            <div class="sv4-note" style="margin-top:10px; --c:{{ $ui::BAD }};" x-text="'⚠️ ' + w.message"></div>
                        </template>
                    </div>
                </template>
            </div>
        </aside>
    </div>
</form>

@push('scripts')
<script>
/**
 * ฟอร์มสินค้า V4: คำนวณรายได้สดผ่าน API ของระบบ (debounce ~300ms), พรีวิวรูป, สร้าง SKU, เลือกรูปเดิมที่จะลบ
 */
/**
 * ตัวแก้ไขตัวเลือกสินค้า (ไม่เกิน 2 กลุ่ม · ไม่เกิน 100 แบบ) — ส่งทั้งหมดเป็น JSON ในช่อง variants_json
 */
function productVariantsV4(cfg) {
    cfg = cfg || {};
    const keyOf = (values) => JSON.stringify(values.map((v) => String(v).trim().toLowerCase()));
    const known = {};
    (cfg.rows || []).forEach((r) => { if (Array.isArray(r.values)) known[keyOf(r.values)] = r; });

    return {
        enabled: !!cfg.enabled,
        options: (cfg.options || []).map((g) => ({ name: g.name || '', values: Array.isArray(g.values) ? g.values.slice() : [] })),
        drafts: [],
        rows: [],
        known: known,
        tooMany: false,

        init() {
            if (this.enabled && this.options.length === 0) this.options.push({ name: '', values: [] });
            this.rebuild();
            this.$nextTick(() => this.emit());
        },

        toggle() {
            if (this.enabled && this.options.length === 0) this.options.push({ name: '', values: [] });
            this.changed();
        },

        get json() {
            if (!this.enabled) return JSON.stringify({ enabled: false });
            return JSON.stringify({
                enabled: true,
                options: this.options,
                rows: this.rows.map((r) => ({ values: r.values, price: r.price, stock: r.stock, orig_stock: r.orig_stock, sku: r.sku, active: r.active })),
            });
        },

        defaultPrice() {
            const p = parseFloat(this.price);
            return isFinite(p) && p > 0 ? String(p) : '';
        },

        addGroup() {
            if (this.options.length >= 2) return;
            this.options.push({ name: '', values: [] });
            this.changed();
        },
        removeGroup(gi) {
            this.options.splice(gi, 1);
            this.drafts.splice(gi, 1);
            this.changed();
        },
        addValue(gi) {
            const raw = String(this.drafts[gi] || '').trim();
            if (!raw) return;
            const group = this.options[gi];
            raw.split(',').map((v) => v.trim()).filter(Boolean).forEach((v) => {
                if (group.values.length >= 100) return;
                if (!group.values.some((x) => x.toLowerCase() === v.toLowerCase())) group.values.push(v.slice(0, 80));
            });
            this.drafts[gi] = '';
            this.changed();
        },
        removeValue(gi, vi) {
            this.options[gi].values.splice(vi, 1);
            this.changed();
        },
        fillPrice() {
            const p = this.defaultPrice();
            if (!p) return;
            this.rows.forEach((r) => { r.price = p; });
            this.emit();
        },

        /** สร้างตารางทุกแบบใหม่ คงค่าที่กรอกไว้ของแบบเดิม */
        rebuild() {
            this.rows.forEach((r) => { this.known[r.key] = r; });
            const groups = this.options.filter((g) => g.values.length > 0);
            let combos = groups.length ? [[]] : [];
            groups.forEach((g) => {
                const next = [];
                combos.forEach((prefix) => g.values.forEach((v) => next.push(prefix.concat([v]))));
                combos = next;
            });
            this.tooMany = combos.length > 100;
            this.rows = combos.slice(0, 100).map((values) => {
                const key = keyOf(values);
                const old = this.known[key] || {};
                return {
                    key: key,
                    values: values,
                    price: old.price !== undefined && old.price !== '' ? String(old.price) : this.defaultPrice(),
                    stock: old.stock !== undefined ? old.stock : 0,
                    orig_stock: old.orig_stock !== undefined ? old.orig_stock : null,
                    sku: old.sku || '',
                    active: old.active !== undefined ? !!old.active : true,
                };
            });
        },

        changed() {
            this.rebuild();
            this.emit();
        },

        /** แจ้งช่องสต็อกรวมของสินค้า */
        emit() {
            const total = this.rows.filter((r) => r.active).reduce((sum, r) => sum + Math.max(0, parseInt(r.stock, 10) || 0), 0);
            window.dispatchEvent(new CustomEvent('variants-changed', { detail: { enabled: this.enabled, total: total } }));
        },
    };
}

function productFormV4(cfg) {
    return {
        price: cfg.price || '',
        compare: cfg.compare || '',
        cost: cfg.cost || '',
        pv: cfg.pv || 0,
        sku: cfg.sku || '',
        shippingMethod: cfg.shippingMethod || 'store_default',
        shipFee: cfg.shipFee ?? '',
        shipAdditional: cfg.shipAdditional ?? '',
        shipFreeMin: cfg.shipFreeMin ?? '',
        shipFreeMinWeight: cfg.shipFreeMinWeight ?? '',
        shipWeightKg: cfg.shipWeightKg ?? '',
        weightGrams: cfg.weightGrams ?? '',
        catTree: cfg.catTree || [],
        catMain: cfg.catMain || '',
        catSub: cfg.catSub || '',
        mainPreview: cfg.mainImage || null,
        gallery: (cfg.gallery || []).map((g) => ({ id: g.id, url: g.url, removed: false })),
        newPreviews: [],
        galleryError: '',
        quote: null,
        loading: false,
        error: '',
        submitting: false,
        _timer: null,
        _seq: 0,

        /** ราคาหน้าร้าน (มาจากเซิร์ฟเวอร์พร้อม quote) */
        get sf() {
            return this.quote && this.quote.storefront ? this.quote.storefront : null;
        },

        /** ราคาก่อนลดไม่สูงกว่าราคาร้าน = ลูกค้าไม่เห็นป้ายลดราคา */
        get compareTooLow() {
            const before = parseFloat(this.compare);
            const now = parseFloat(this.price);
            return isFinite(before) && before > 0 && isFinite(now) && now > 0 && before <= now;
        },

        /** ราคาก่อนลด/หลังลดที่ลูกค้าเห็น — สัดส่วนเดียวกับราคาออนไลน์ (Product::shown_compare_at_price) */
        get compareView() {
            const before = parseFloat(this.compare);
            const store = this.quote ? Number(this.quote.store_price) : 0;
            const now = this.quote ? Number(this.quote.online_price) : 0;
            if (!isFinite(before) || !(store > 0) || !(now > 0) || before <= store) return null;
            const shown = Math.round(before * now / store * 100) / 100;
            return { before: shown, now: now, percent: Math.round((shown - now) / shown * 100) };
        },

        /** ประเภทย่อยของหมวดหลักที่เลือก */
        get subOptions() {
            const root = this.catTree.find((r) => String(r.id) === String(this.catMain));
            return root ? (root.children || []) : [];
        },

        /** ค่า category_id ที่ส่งจริง: มีประเภทย่อย = ต้องเลือกประเภทย่อย (หรือ "อื่นๆ" = หมวดหลัก) */
        get categoryId() {
            return this.subOptions.length > 0 ? this.catSub : this.catMain;
        },

        get deletedIds() {
            return this.gallery.filter((g) => g.removed).map((g) => g.id);
        },

        init() {
            this.$watch('price', () => this.scheduleQuote());
            this.$watch('cost', () => this.scheduleQuote());
            this.$watch('pv', () => this.scheduleQuote());
            ['shippingMethod', 'shipFee', 'shipAdditional', 'shipFreeMin', 'shipFreeMinWeight', 'shipWeightKg', 'weightGrams']
                .forEach((key) => this.$watch(key, () => this.scheduleQuote()));
            this.scheduleQuote();
        },

        scheduleQuote() {
            clearTimeout(this._timer);
            this._timer = setTimeout(() => this.fetchQuote(), 300);
        },

        async fetchQuote() {
            const price = parseFloat(this.price);
            if (!isFinite(price) || price < 0) { this.quote = null; this.error = ''; return; }
            const seq = ++this._seq;
            this.loading = true;
            this.error = '';
            const body = { price: price, quantity: 1 };
            const cost = parseFloat(this.cost);
            if (isFinite(cost) && cost > 0) body.cost = cost;
            if (cfg.productId) body.product_id = cfg.productId;
            if (cfg.mlmEnabled) body.pv = parseFloat(this.pv) || 0;
            // ค่าส่งที่กำลังกรอก (ยังไม่บันทึก) → เซิร์ฟเวอร์คิดราคาหน้าร้านด้วยสูตรเดียวกับตะกร้า
            const num = (v) => { const n = parseFloat(v); return isFinite(n) && n >= 0 ? n : null; };
            const weight = this.shippingMethod === 'weight_based';
            body.shipping = {
                method: this.shippingMethod,
                fee: num(this.shipFee),
                additional: num(this.shipAdditional),
                free_min: num(weight ? this.shipFreeMinWeight : this.shipFreeMin),
                weight_kg: num(this.shipWeightKg),
                weight_g: num(this.weightGrams)
            };
            try {
                const token = document.querySelector('meta[name="csrf-token"]');
                const res = await fetch(cfg.quoteUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token ? token.getAttribute('content') : ''
                    },
                    body: JSON.stringify(body)
                });
                const json = await res.json().catch(() => null);
                if (seq !== this._seq) return;
                if (!res.ok || !json || !json.success) {
                    this.quote = null;
                    this.error = (json && json.message) ? json.message : 'คำนวณไม่สำเร็จ กรุณาลองใหม่';
                } else {
                    this.quote = json.data;
                }
            } catch (e) {
                if (seq === this._seq) { this.quote = null; this.error = 'เชื่อมต่อไม่ได้ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่'; }
            } finally {
                if (seq === this._seq) this.loading = false;
            }
        },

        money(amount, asDeduction) {
            const n = Number(amount) || 0;
            const text = '฿' + Math.abs(n).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            return (n < 0 || asDeduction && n !== 0) ? '−' + text : text;
        },

        lineStyle(line) {
            if (line.kind === 'deduction') return 'color:var(--tp-bad, #d9534f);';
            if (line.kind === 'income') return 'color:var(--tp-ok, #5aa07e);';
            if (line.kind === 'result') return 'font-weight:800; color:' + (line.amount < 0 ? 'var(--tp-bad, #d9534f)' : 'var(--ink)') + ';';
            return 'color:var(--ink2); font-weight:500;';
        },

        generateSku() {
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            let out = '';
            const rnd = (window.crypto && window.crypto.getRandomValues) ? window.crypto.getRandomValues(new Uint32Array(8)) : null;
            for (let i = 0; i < 8; i++) {
                const r = rnd ? rnd[i] : Math.floor(Math.random() * 4294967295);
                out += chars.charAt(r % chars.length);
            }
            this.sku = 'PRD-' + out;
        },

        onMainChange(e) {
            const file = e.target.files && e.target.files[0];
            if (!file) return;
            if (file.size > 5 * 1024 * 1024) {
                alert('รูปหลักต้องมีขนาดไม่เกิน 5MB');
                e.target.value = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = (ev) => { this.mainPreview = ev.target.result; };
            reader.readAsDataURL(file);
        },

        onGalleryChange(e) {
            this.galleryError = '';
            this.newPreviews.forEach((u) => URL.revokeObjectURL(u));
            this.newPreviews = [];
            const files = Array.from(e.target.files || []);
            const kept = this.gallery.filter((g) => !g.removed).length;
            if (files.length + kept > 10) {
                this.galleryError = 'รวมรูปเพิ่มเติมได้ไม่เกิน 10 รูป กรุณาเลือกใหม่';
                e.target.value = '';
                return;
            }
            if (files.some((f) => f.size > 5 * 1024 * 1024)) {
                this.galleryError = 'มีรูปที่ใหญ่เกิน 5MB กรุณาเลือกใหม่';
                e.target.value = '';
                return;
            }
            this.newPreviews = files.map((f) => URL.createObjectURL(f));
        },

        clearGallery() {
            this.newPreviews.forEach((u) => URL.revokeObjectURL(u));
            this.newPreviews = [];
            this.galleryError = '';
            if (this.$refs.galleryInput) this.$refs.galleryInput.value = '';
        },

        toggleRemove(img) {
            img.removed = !img.removed;
        }
    };
}
</script>
@endpush
