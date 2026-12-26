{{--
    หน้าแอดมิน "ส่วนแบ่งรายได้ & GP" (ธีม V4 นวลทองคำ)

    ตัวแปรจาก Admin\PricingSettingsController::index():
      $settings          ค่าปัจจุบัน [field => value] (ชนิดจริง)
      $fields            PricingSettingsController::FIELDS [field => {key, type, group, label, min?, max?, unit?, help}]
      $stats             ตัวเลขประกอบ {completed_orders, shop_orders, fresh_orders, shops, fresh_sellers, gp_free_shops, riders}
      $mlmEnabled        ระบบแนะนำ (เว็บ) เปิดอยู่หรือไม่
      $advice            PlatformShareAdvisor::advise() {items[], promo_active, promo_ends_at}
      $freshGpRate       GP ตลาดไทยพร้อม 10% คงที่ (แสดงอย่างเดียว)
      $packageRates      อัตรา GP ของแต่ละแพ็กเกจร้าน [{label, gp_rate}] (แสดงอย่างเดียว)
      $history           ประวัติการแก้ [{at, at_human, user, key, label, old, new}]
      $sample            ผลจำลองเริ่มต้น (ราคา 100 บาท) รูปแบบเดียวกับ JSON ของ admin.pricing.simulate
      $formulaSteps      ขั้นตอนสูตรภาษาไทย
      $updateUrl         POST admin.pricing.settings.update ฟิลด์ settings[<field>] (boolean = hidden 0 + checkbox 1)
      $simulateUrl       POST admin.pricing.simulate (JSON)
      $riderSettingsUrl  หน้าตั้งค่าไรเดอร์ (ค่าส่งเริ่มต้น/ต่อกม./COD/การกระจายงาน)
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', $pageTitle ?? 'ส่วนแบ่งรายได้ & GP')

@push('styles')
<style>
    .ps-page {
        --ps-ok: var(--tr-success);
        --ps-bad: var(--tr-danger);
        --ps-warn: var(--tr-warning);
        --ps-info: var(--tr-info);
        --ps-on: #10223F;
    }
    .ps-label { display:block; font-size:12.5px; font-weight:700; color:var(--ink); margin-bottom:6px; }
    .ps-help { font-size:12px; color:var(--tr-muted); margin-top:6px; line-height:1.55; }
    .ps-err { font-size:12px; color:var(--ps-bad); margin-top:6px; font-weight:600; }
    .ps-switch { position:relative; display:inline-flex; align-items:center; gap:12px; cursor:pointer; min-height:44px; user-select:none; }
    .ps-switch input { position:absolute; opacity:0; width:1px; height:1px; }
    .ps-track { width:54px; height:30px; flex:none; border-radius:20px; position:relative; background:var(--tr-field); transition:background .2s ease; }
    .ps-knob { position:absolute; top:3px; left:3px; width:24px; height:24px; border-radius:50%; background:#fff; box-shadow:0 1px 3px #0005; transition:transform .2s ease; }
    .ps-switch input:checked + .ps-track { background:var(--tr-gold); }
    .ps-switch input:checked + .ps-track .ps-knob { transform:translateX(24px); }
    .ps-switch input:focus-visible + .ps-track { outline:2px solid var(--accent1); outline-offset:2px; }
    .ps-num-row { display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
    .ps-num-row .tr-input { width:120px; flex:none; text-align:right; }
    .ps-num-row .tp-range { flex:1 1 160px; min-width:140px; }
    .ps-seg { display:flex; height:22px; border-radius:12px; overflow:hidden; box-shadow:var(--inset-sm); background:var(--surf); }
    .ps-seg > i { display:block; height:100%; transition:width .35s ease; }
    .ps-dot { width:10px; height:10px; border-radius:50%; flex:none; display:inline-block; }
    .ps-line { display:flex; justify-content:space-between; align-items:baseline; gap:10px; padding:8px 0; border-bottom:1px dashed color-mix(in srgb, var(--ink2) 22%, transparent); font-size:13px; }
    .ps-line:last-child { border-bottom:0; }
    .ps-3d { background:var(--tr-surface); }
    .ps-sticky-bar { position:sticky; bottom:12px; z-index:20; }
</style>
@endpush

@section('content')
<div class="ps-page flex flex-col gap-4" x-data="pricingSettings()">

    {{-- ===== Header ===== --}}
    <x-royal.page-header title="ส่วนแบ่งรายได้ & GP" icon="fa-percent" sub="ตั้งว่าเงินทุกออเดอร์แบ่งให้ร้านค้า ไรเดอร์ และแพลตฟอร์มอย่างไร — มีผลกับออเดอร์ใหม่ทันทีหลังบันทึก ออเดอร์เก่าใช้ตัวเลข ณ ตอนสั่งซื้อ">
            <span class="tr-pill py-2 px-3 text-xs bg-tr-gold" x-cloak x-show="result.effective.promo_active"
                  style="display:none; color:var(--ps-on)">
                <i class="fas fa-gift"></i>
                <span x-text="result.effective.promo_ends_at ? ('แคมเปญฟรีค่า GP ทุกร้าน ถึง ' + result.effective.promo_ends_at) : 'แคมเปญฟรีค่า GP ทุกร้าน (ไม่มีกำหนดสิ้นสุด)'"></span>
            </span>
            <span class="tr-pill py-2 px-3 text-xs" x-cloak x-show="!result.effective.promo_active" style="display:none">
                <i class="fas fa-percent"></i> <span x-text="'ร้านใหม่ฟรีเดือนแรก · ตลาดไทยพร้อม ' + fmtRate(result.effective.fresh_gp_rate) + '%'"></span>
            </span>
            <a href="{{ $riderSettingsUrl }}" class="tr-btn"><i class="fas fa-motorcycle" aria-hidden="true"></i> ตั้งค่าไรเดอร์</a>
    </x-royal.page-header>

    {{-- ===== ข้อผิดพลาดจากการส่งฟอร์มแบบไม่มี JS ===== --}}
    @if($errors->any())
        <div class="tr-card py-3.5 px-4" style="border-left:4px solid var(--ps-bad)">
            <div class="font-bold mb-1.5" style="color:var(--ps-bad)"><i class="fas fa-circle-exclamation"></i> บันทึกไม่สำเร็จ</div>
            <ul class="m-0 pl-4 text-sm text-tr-ink">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ===== KPI ===== --}}
    <div class="tr-card tr-stats">
        <div class="tr-stat">
            <i class="fas fa-store" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">GP ร้าน e-commerce ที่ไม่มีแพ็กเกจ</span>
                <span class="tr-stat-v"><b><span x-text="fmtRate(result.effective.shop_gp_rate)">{{ rtrim(rtrim(number_format($sample['effective']['shop_gp_rate'], 2), '0'), '.') }}</span>%</b></span>
            </span>
        </div>
        <div class="tr-stat">
            <i class="fas fa-carrot" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">GP ตลาดไทยพร้อม (หลังเดือนฟรี)</span>
                <span class="tr-stat-v"><b><span x-text="fmtRate(result.effective.fresh_gp_rate)">{{ rtrim(rtrim(number_format($sample['effective']['fresh_gp_rate'], 2), '0'), '.') }}</span>%</b></span>
            </span>
        </div>
        <div class="tr-stat">
            <i class="fas fa-motorcycle" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">ไรเดอร์ได้จากค่าส่ง</span>
                <span class="tr-stat-v"><b><span x-text="fmtRate(form.rider_share_percent)">{{ rtrim(rtrim(number_format($settings['rider_share_percent'], 2), '0'), '.') }}</span>%</b></span>
            </span>
        </div>
        <div class="tr-stat">
            <i class="fas fa-gift" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">ร้านที่ยังอยู่ในเดือนฟรีค่า GP</span>
                <span class="tr-stat-v"><b>{{ number_format($stats['gp_free_shops']) }} <small>ร้าน</small></b></span>
            </span>
        </div>
    </div>

    {{-- ===== เนื้อหาหลัก: ฟอร์ม (ซ้าย) + ตัวจำลอง/คำแนะนำ (ขวา) ===== --}}
    <div class="flex flex-wrap gap-4 items-start">

        {{-- ---------- ฟอร์มค่าตั้ง ---------- --}}
        <form class="min-w-0 flex flex-col gap-4" method="POST" action="{{ $updateUrl }}" @submit.prevent="save()" novalidate
              style="flex:1 1 460px">
            @csrf

            {{-- กติกาค่า GP ปัจจุบัน (อ่านอย่างเดียว) --}}
            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-3"><i class="fas fa-list-ol text-tr-gold-ink"></i> ค่า GP คิดตามลำดับนี้</div>
                <ol class="m-0 pl-5 text-sm text-tr-ink" style="line-height:1.9">
                    <li>ร้านทางการของแพลตฟอร์ม = 0%</li>
                    <li>สินค้าที่แอดมินตั้งอัตรา GP รายสินค้า</li>
                    <li>แคมเปญพิเศษฟรีค่า GP ทุกร้าน (สวิตช์ด้านล่าง ปกติปิด)</li>
                    <li>ร้านเปิดใหม่ฟรีเดือนแรก นับแยกทีละร้านตั้งแต่วันที่ร้านพร้อมขาย (แก้วันได้ที่หน้าร้านแต่ละร้าน)</li>
                    <li>ร้าน e-commerce: ตามแพ็กเกจร้าน แล้วอัตราของร้าน แล้วอัตรามาตรฐาน (ไม่ต่ำกว่าขั้นต่ำ) · ร้านตลาดไทยพร้อม: {{ rtrim(rtrim(number_format($freshGpRate, 2), '0'), '.') }}% เท่ากันทุกร้าน</li>
                </ol>
                <div class="ps-help">{{ \App\Services\Pricing\NewShopGpFree::MARKUP_NOTE }}</div>
            </div>

            {{-- แคมเปญพิเศษทั้งระบบ --}}
            <div class="tr-card p-5" style="border-left:4px solid var(--accent1)">
                <div class="flex items-center gap-2.5 mb-3">
                    <div class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-9 h-9 text-base"><i class="fas fa-gift"></i></div>
                    <div>
                        <div class="text-base font-semibold">แคมเปญพิเศษ: ฟรีค่า GP ทุกร้านทั้งระบบ</div>
                        <div class="text-xs text-tr-muted">ใช้เฉพาะช่วงจัดแคมเปญ — ร้านเปิดใหม่ได้ฟรีเดือนแรกอยู่แล้ว ไม่ต้องเปิดสวิตช์นี้</div>
                    </div>
                </div>

                <label class="ps-switch">
                    <input type="hidden" name="settings[gp_free]" value="0">
                    <input type="checkbox" name="settings[gp_free]" value="1" x-model="form.gp_free" @checked($settings['gp_free'])>
                    <span class="ps-track"><span class="ps-knob"></span></span>
                    <span class="text-sm font-bold" x-text="form.gp_free ? 'เปิดแคมเปญอยู่ — ทุกร้านไม่มีค่า GP' : 'ปิดอยู่ (แต่ละร้านใช้อัตราของตัวเอง)'">{{ $fields['gp_free']['label'] }}</span>
                </label>
                <div class="ps-help">{{ $fields['gp_free']['help'] }}</div>

                <div class="mt-3.5" x-show="form.gp_free" x-cloak>
                    <label class="ps-label" for="ps-gp-free-until">{{ $fields['gp_free_until']['label'] }}</label>
                    <div class="flex gap-2.5 flex-wrap items-center">
                        <input id="ps-gp-free-until" type="date" name="settings[gp_free_until]" x-model="form.gp_free_until"
                               value="{{ $settings['gp_free_until'] }}" class="tr-input tr-num max-w-[220px] min-h-[44px]">
                        <button type="button" class="tr-btn tr-btn-sm min-h-[44px]" x-show="form.gp_free_until" @click="form.gp_free_until = ''">
                            <i class="fas fa-infinity"></i> ไม่มีกำหนด
                        </button>
                    </div>
                    <div class="ps-help">{{ $fields['gp_free_until']['help'] }}</div>
                    <div class="ps-err" x-show="errors.gp_free_until" x-text="errors.gp_free_until"></div>
                </div>
            </div>

            {{-- GP อีคอมเมิร์ซ --}}
            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-1"><i class="fas fa-bag-shopping text-tr-gold-ink"></i> GP อีคอมเมิร์ซ</div>
                <div class="text-xs text-tr-muted mb-3.5">
                    ร้านส่วนใหญ่ใช้อัตราตามแพ็กเกจ@if($packageRates !== []): {{ collect($packageRates)->map(fn ($p) => $p['label'].' '.rtrim(rtrim(number_format((float) $p['gp_rate'], 2), '0'), '.').'%')->implode(' · ') }}@endif — สองช่องนี้ใช้กับร้านที่ไม่มีแพ็กเกจ
                </div>

                @foreach(['default_gp_rate', 'min_gp_rate'] as $field)
                    <div class="mb-4">
                        <label class="ps-label" for="ps-{{ $field }}">{{ $fields[$field]['label'] }}</label>
                        <div class="ps-num-row">
                            <input id="ps-{{ $field }}" type="number" step="0.01" min="{{ $fields[$field]['min'] }}" max="{{ $fields[$field]['max'] }}"
                                   name="settings[{{ $field }}]" value="{{ $settings[$field] }}" x-model.number="form.{{ $field }}"
                                   class="tr-input tr-num min-h-[44px]" inputmode="decimal">
                            <span class="text-tr-muted font-bold">{{ $fields[$field]['unit'] }}</span>
                            <input type="range" class="tp-range" min="{{ $fields[$field]['min'] }}" max="{{ $fields[$field]['max'] }}" step="0.5"
                                   x-model.number="form.{{ $field }}" aria-label="{{ $fields[$field]['label'] }}">
                        </div>
                        <div class="ps-help">{{ $fields[$field]['help'] }}</div>
                        <div class="ps-err" x-show="errors.{{ $field }}" x-text="errors.{{ $field }}"></div>
                    </div>
                @endforeach
            </div>

            {{-- ตลาดไทยพร้อม + ไรเดอร์ --}}
            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-3.5"><i class="fas fa-basket-shopping text-tr-gold-ink"></i> ตลาดไทยพร้อม &amp; ไรเดอร์</div>

                {{-- ตลาดไทยพร้อมไม่ขายแพ็กเกจ → อัตราเดียวทุกร้าน เปลี่ยนจากหน้านี้ไม่ได้ --}}
                <div class="mb-4">
                    <span class="ps-label">อัตรา GP ตลาดไทยพร้อม</span>
                    <div class="tr-num text-xl font-bold">{{ rtrim(rtrim(number_format($freshGpRate, 2), '0'), '.') }}% คงที่</div>
                    <div class="ps-help">เท่ากันทุกร้านหลังหมดเดือนฟรี ตลาดไทยพร้อมไม่ขายแพ็กเกจ ไม่มี VAT และค่าแนะนำ</div>
                </div>

                @foreach(['rider_share_percent'] as $field)
                    <div class="mb-4">
                        <label class="ps-label" for="ps-{{ $field }}">{{ $fields[$field]['label'] }}</label>
                        <div class="ps-num-row">
                            <input id="ps-{{ $field }}" type="number" step="0.01" min="{{ $fields[$field]['min'] }}" max="{{ $fields[$field]['max'] }}"
                                   name="settings[{{ $field }}]" value="{{ $settings[$field] }}" x-model.number="form.{{ $field }}"
                                   class="tr-input tr-num min-h-[44px]" inputmode="decimal">
                            <span class="text-tr-muted font-bold">{{ $fields[$field]['unit'] }}</span>
                            <input type="range" class="tp-range" min="{{ $fields[$field]['min'] }}" max="{{ $fields[$field]['max'] }}" step="1"
                                   x-model.number="form.{{ $field }}" aria-label="{{ $fields[$field]['label'] }}">
                        </div>
                        <div class="ps-help">{{ $fields[$field]['help'] }}</div>
                        <div class="ps-err" x-show="errors.{{ $field }}" x-text="errors.{{ $field }}"></div>
                    </div>
                @endforeach

                {{-- ลิงก์ไปหน้าตั้งค่าไรเดอร์ --}}
                <a href="{{ $riderSettingsUrl }}" class="tr-card hover:border-tr-gold-line ps-3d flex items-center gap-3 py-3.5 px-4 no-underline text-tr-ink rounded-xl"
                  >
                    <div class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-10 h-10 text-base"><i class="fas fa-route"></i></div>
                    <div class="flex-1 min-w-0">
                        <div class="font-bold text-sm">ค่าส่งเริ่มต้น · ต่อกิโลเมตร · COD · การกระจายงาน</div>
                        <div class="text-xs text-tr-muted">ตั้งค่าส่วนอื่นของระบบไรเดอร์ที่หน้าตั้งค่าไรเดอร์</div>
                    </div>
                    <i class="fas fa-chevron-right text-tr-muted"></i>
                </a>
            </div>

            {{-- ภาษี + ค่าแนะนำ --}}
            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-3.5"><i class="fas fa-receipt text-tr-gold-ink"></i> ภาษี &amp; ค่าแนะนำ</div>

                @foreach(['vat_rate', 'referral_pool_percent'] as $field)
                    <div class="mb-4">
                        <label class="ps-label" for="ps-{{ $field }}">
                            {{ $fields[$field]['label'] }}
                            @if($field === 'referral_pool_percent')
                                <span class="tr-pill {{ $mlmEnabled ? 'is-warning' : '' }} ml-1.5">
                                    ระบบแนะนำ: {{ $mlmEnabled ? 'เปิด' : 'ปิด' }}
                                </span>
                            @endif
                        </label>
                        <div class="ps-num-row">
                            <input id="ps-{{ $field }}" type="number" step="0.01" min="{{ $fields[$field]['min'] }}" max="{{ $fields[$field]['max'] }}"
                                   name="settings[{{ $field }}]" value="{{ $settings[$field] }}" x-model.number="form.{{ $field }}"
                                   class="tr-input tr-num min-h-[44px]" inputmode="decimal">
                            <span class="text-tr-muted font-bold">{{ $fields[$field]['unit'] }}</span>
                            <input type="range" class="tp-range" min="{{ $fields[$field]['min'] }}" max="{{ $fields[$field]['max'] }}" step="0.5"
                                   x-model.number="form.{{ $field }}" aria-label="{{ $fields[$field]['label'] }}">
                        </div>
                        <div class="ps-help">{{ $fields[$field]['help'] }}</div>
                        <div class="ps-err" x-show="errors.{{ $field }}" x-text="errors.{{ $field }}"></div>
                    </div>
                @endforeach

                <label class="ps-switch">
                    <input type="hidden" name="settings[buyer_vat_enabled]" value="0">
                    <input type="checkbox" name="settings[buyer_vat_enabled]" value="1" x-model="form.buyer_vat_enabled" @checked($settings['buyer_vat_enabled'])>
                    <span class="ps-track"><span class="ps-knob"></span></span>
                    <span class="text-sm font-bold">{{ $fields['buyer_vat_enabled']['label'] }}</span>
                </label>
                <div class="ps-help mb-3.5">{{ $fields['buyer_vat_enabled']['help'] }}</div>

                <label class="ps-switch">
                    <input type="hidden" name="settings[official_shop_vat_registered]" value="0">
                    <input type="checkbox" name="settings[official_shop_vat_registered]" value="1" x-model="form.official_shop_vat_registered" @checked($settings['official_shop_vat_registered'])>
                    <span class="ps-track"><span class="ps-knob"></span></span>
                    <span class="text-sm font-bold">{{ $fields['official_shop_vat_registered']['label'] }}</span>
                </label>
                <div class="ps-help">{{ $fields['official_shop_vat_registered']['help'] }}</div>
            </div>

            {{-- การโอนเงินให้ร้าน --}}
            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-3.5"><i class="fas fa-money-bill-transfer text-tr-gold-ink"></i> การโอนรายได้ให้ร้าน</div>
                <label class="ps-label" for="ps-shipped_auto_release_days">{{ $fields['shipped_auto_release_days']['label'] }}</label>
                <div class="ps-num-row">
                    <input id="ps-shipped_auto_release_days" type="number" step="1" min="{{ $fields['shipped_auto_release_days']['min'] }}" max="{{ $fields['shipped_auto_release_days']['max'] }}"
                           name="settings[shipped_auto_release_days]" value="{{ $settings['shipped_auto_release_days'] }}" x-model.number="form.shipped_auto_release_days"
                           class="tr-input tr-num min-h-[44px]" inputmode="numeric">
                    <span class="text-tr-muted font-bold">{{ $fields['shipped_auto_release_days']['unit'] }}</span>
                </div>
                <div class="ps-help">{{ $fields['shipped_auto_release_days']['help'] }}</div>
                <div class="ps-err" x-show="errors.shipped_auto_release_days" x-text="errors.shipped_auto_release_days"></div>
            </div>

            {{-- แถบบันทึก --}}
            <div class="ps-sticky-bar">
                <div class="tr-card ps-3d py-3 px-3.5 flex flex-wrap items-center justify-between gap-2.5">
                    <div class="text-xs text-tr-muted">
                        <span x-show="dirtyCount === 0">ยังไม่มีการเปลี่ยนแปลง</span>
                        <span class="text-tr-gold-ink font-bold" x-show="dirtyCount > 0" x-cloak>
                            <i class="fas fa-pen"></i> แก้ไขแล้ว <span x-text="dirtyCount"></span> ค่า (ยังไม่บันทึก)
                        </span>
                    </div>
                    <div class="flex gap-2 flex-wrap">
                        <button type="button" class="tr-btn min-h-[44px]" @click="reset()" :disabled="dirtyCount === 0 || saving">
                            <i class="fas fa-rotate-left"></i> คืนค่าเดิม
                        </button>
                        <button type="submit" class="tr-btn tr-btn-primary min-h-[44px] py-0 px-5" :disabled="saving">
                            <i class="fas" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                            <span x-text="saving ? 'กำลังบันทึก...' : 'บันทึกการเปลี่ยนแปลง'">บันทึกการเปลี่ยนแปลง</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>

        {{-- ---------- ตัวจำลอง + คำแนะนำ ---------- --}}
        <div class="min-w-0 flex flex-col gap-4" style="flex:1 1 380px">

            {{-- ตัวจำลอง --}}
            <div class="tr-card ps-3d p-5">
                <div class="flex items-center justify-between gap-2.5 mb-3">
                    <div class="text-base font-semibold"><i class="fas fa-calculator text-tr-gold-ink"></i> ตัวจำลองการแบ่งเงิน</div>
                    <i class="fas fa-spinner fa-spin text-tr-muted" x-show="simulating" x-cloak></i>
                </div>
                <div class="text-xs text-tr-muted mb-3">คำนวณจากค่าในฟอร์ม (ยังไม่บันทึกก็เห็นผลทันที) ด้วยสูตรเดียวกับตอนตัดเงินจริง</div>

                <div class="grid grid-cols-[repeat(auto-fit,minmax(120px,1fr))] gap-2.5">
                    <div>
                        <label class="ps-label text-xs" for="ps-sim-price">ราคาขาย (บาท)</label>
                        <input id="ps-sim-price" type="number" min="0" step="1" x-model.number="sim.price" class="tr-input tr-num min-h-[44px]" inputmode="decimal">
                    </div>
                    <div>
                        <label class="ps-label text-xs" for="ps-sim-qty">จำนวน</label>
                        <input id="ps-sim-qty" type="number" min="1" max="999" step="1" x-model.number="sim.quantity" class="tr-input tr-num min-h-[44px]" inputmode="numeric">
                    </div>
                    <div>
                        <label class="ps-label text-xs" for="ps-sim-km">ระยะส่ง (กม.)</label>
                        <input id="ps-sim-km" type="number" min="0" max="100" step="0.5" x-model.number="sim.distance_km" class="tr-input tr-num min-h-[44px]" inputmode="decimal">
                    </div>
                    <div>
                        <label class="ps-label text-xs" for="ps-sim-pv">PV ต่อชิ้น (เว็บ)</label>
                        <input id="ps-sim-pv" type="number" min="0" step="1" x-model.number="sim.pv" class="tr-input tr-num min-h-[44px]" inputmode="decimal">
                    </div>
                </div>
                <div class="flex flex-wrap mt-1.5" style="gap:4px 18px">
                    <label class="ps-switch text-xs">
                        <input type="checkbox" x-model="sim.vat_registered">
                        <span class="ps-track"><span class="ps-knob"></span></span>
                        <span class="font-semibold">ร้านจด VAT</span>
                    </label>
                    <label class="ps-switch text-xs">
                        <input type="checkbox" x-model="sim.mlm_enabled">
                        <span class="ps-track"><span class="ps-knob"></span></span>
                        <span class="font-semibold">เปิดค่าแนะนำ (เว็บ)</span>
                    </label>
                </div>

                <div class="ps-err" x-show="simError" x-text="simError" x-cloak></div>

                {{-- แถบสัดส่วน --}}
                <div class="mt-4">
                    <div class="flex justify-between items-baseline mb-2">
                        <div class="text-xs font-bold">อีคอมเมิร์ซ: ยอดขาย <span class="tr-num" x-text="'฿' + fmt(result.shop.gross)"></span></div>
                        <div class="tr-num text-xs text-tr-muted" x-text="'GP ' + fmtRate(result.shop.gp_rate) + '%'"></div>
                    </div>
                    <div class="ps-seg" role="img" aria-label="สัดส่วนการแบ่งเงินต่อออเดอร์">
                        <template x-for="part in result.split" :key="part.key">
                            <i :style="'width:' + Math.max(0, part.percent) + '%; background:' + colorFor(part.key)" :title="part.label + ' ' + fmt(part.amount) + ' บาท'"></i>
                        </template>
                    </div>
                    <div class="flex flex-wrap mt-2.5" style="gap:6px 14px">
                        <template x-for="part in result.split" :key="'lg-' + part.key">
                            <div x-show="part.amount > 0 || part.key === 'seller_net'" class="flex items-center gap-1.5 text-xs">
                                <span class="ps-dot" :style="'background:' + colorFor(part.key)"></span>
                                <span x-text="part.label"></span>
                                <span class="tr-num font-bold" x-text="'฿' + fmt(part.amount)"></span>
                                <span class="tr-num text-tr-muted" x-text="'(' + fmtRate(part.percent) + '%)'"></span>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- บรรทัดรายละเอียด --}}
                <div class="border border-tr-border bg-tr-sunken mt-3.5 py-1.5 px-3.5 rounded-xl">
                    <template x-for="line in result.shop.lines" :key="line.key">
                        <div class="ps-line">
                            <span :style="line.kind === 'result' ? 'font-weight:800;' : (line.kind === 'info' ? 'color:var(--ink2);' : '')" x-text="line.label_th"></span>
                            <span class="tr-num" :style="'white-space:nowrap; font-weight:' + (line.kind === 'result' ? 800 : 600) + '; color:' + lineColor(line)" x-text="(line.amount < 0 ? '−฿' : '฿') + fmt(Math.abs(line.amount))"></span>
                        </div>
                    </template>
                </div>

                <template x-for="w in result.shop.warnings" :key="w.code">
                    <div class="tr-pill mt-2 py-1.5 px-2.5 text-xs leading-snug text-tr-ink" style="white-space:normal; background:color-mix(in srgb, var(--ps-warn) 18%, transparent)">
                        <i class="fas fa-triangle-exclamation" style="color:var(--ps-warn);"></i> <span x-text="w.message"></span>
                    </div>
                </template>
                <div x-show="result.pool_over_gp > 0" x-cloak class="tr-pill mt-2 py-1.5 px-2.5 text-xs leading-snug text-tr-ink" style="white-space:normal; background:color-mix(in srgb, var(--ps-bad) 14%, transparent)">
                    <i class="fas fa-people-arrows" style="color:var(--ps-bad);"></i>
                    <span x-text="'ค่าแนะนำเกินส่วน GP ' + fmt(result.pool_over_gp) + ' บาท — ร้านค้ารับภาระส่วนนี้ ควรจ่ายจาก GP แทน'"></span>
                </div>

                {{-- ตลาดไทยพร้อม + ไรเดอร์ --}}
                <div class="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3 mt-4">
                    <div class="tr-card p-3.5 rounded-xl">
                        <div class="text-xs text-tr-muted font-bold"><i class="fas fa-carrot"></i> ตลาดไทยพร้อม (ยอดเท่ากัน)</div>
                        <div class="tr-num text-xl font-bold mt-1.5" x-text="'฿' + fmt(result.fresh.seller_net)"></div>
                        <div class="text-xs text-tr-muted">ร้านได้รับ · GP <span class="tr-num" x-text="fmtRate(result.fresh.gp_rate) + '% = ฿' + fmt(result.fresh.gp_amount)"></span></div>
                    </div>
                    <div class="tr-card p-3.5 rounded-xl">
                        <div class="text-xs text-tr-muted font-bold"><i class="fas fa-motorcycle"></i> ค่าส่ง <span class="tr-num" x-text="fmt(result.rider.distance_km) + ' กม.'"></span></div>
                        <div class="tr-num text-xl font-bold mt-1.5" x-text="'฿' + fmt(result.rider.total_fee)"></div>
                        <div class="text-xs text-tr-muted">
                            ไรเดอร์ <span class="tr-num font-bold" style="color:var(--ps-ok)" x-text="'฿' + fmt(result.rider.rider_earnings)"></span>
                            · ระบบหัก <span class="tr-num" x-text="'฿' + fmt(result.rider.platform_fee)"></span> (ครึ่งหนึ่งแบ่งต่อตามหน้าแบ่งค่า GP)
                        </div>
                        <div class="text-xs mt-1" x-show="!result.rider.within_service_area" x-cloak style="color:var(--ps-bad)">
                            เกินระยะส่งสูงสุด <span class="tr-num" x-text="fmt(result.rider.max_distance_km)"></span> กม.
                        </div>
                    </div>
                </div>
            </div>

            {{-- คำแนะนำ --}}
            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-3"><i class="fas fa-lightbulb text-tr-gold-ink"></i> คำแนะนำสำหรับแพลตฟอร์ม</div>
                <div class="flex flex-col gap-2.5">
                    <template x-for="(item, idx) in result.advice.items" :key="idx">
                        <div class="flex gap-3 py-3 px-3.5 rounded-xl bg-tr-raised border border-tr-line" :style="{ borderLeft: '4px solid ' + levelColor(item.level) }">
                            <div class="w-[34px] h-[34px] flex-none rounded-xl grid" style="place-items:center"
                                 :style="{ background: 'color-mix(in srgb, ' + levelColor(item.level) + ' 16%, transparent)', color: levelColor(item.level) }">
                                <i class="fas" :class="item.icon"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="font-bold text-sm" x-text="item.title"></div>
                                <div class="text-xs text-tr-muted leading-normal mt-0.5" x-text="item.message"></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- สูตรคำนวณ --}}
            <div class="tr-card p-4" x-data="{ open: false }">
                <button type="button" class="flex w-full min-h-[44px] items-center justify-between gap-3 text-left text-sm font-semibold text-tr-ink" @click="open = !open" :aria-expanded="open">
                    <span><i class="fas fa-square-root-variable"></i> สูตรคำนวณที่ระบบใช้</span>
                    <i class="fas" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                </button>
                <div x-show="open" x-cloak class="flex mt-3 flex-col gap-1.5 text-xs text-tr-muted leading-relaxed">
                    @foreach($formulaSteps as $step)
                        <div>{{ $step }}</div>
                    @endforeach
                </div>
            </div>

            {{-- ประวัติการแก้ไข --}}
            <div class="tr-card p-4">
                <div class="text-base font-semibold mb-2.5"><i class="fas fa-clock-rotate-left text-tr-gold-ink"></i> ประวัติการเปลี่ยนแปลง</div>
                <div class="text-xs text-tr-muted py-2.5 px-0" x-show="history.length === 0">ยังไม่มีการเปลี่ยนแปลงจากหน้านี้</div>
                <div class="flex flex-col gap-2">
                    <template x-for="(h, idx) in history" :key="idx">
                        <div class="border border-tr-border bg-tr-sunken py-2.5 px-3 rounded-xl">
                            <div class="flex justify-between gap-2 flex-wrap text-xs text-tr-muted">
                                <span><i class="fas fa-user-shield"></i> <span x-text="h.user"></span></span>
                                <span class="tr-num" x-text="h.at"></span>
                            </div>
                            <div class="text-xs mt-1">
                                <span class="font-bold" x-text="h.label"></span>:
                                <span class="tr-num text-tr-muted line-through" x-text="h.old"></span>
                                <i class="fas fa-arrow-right text-xs text-tr-muted"></i>
                                <span class="tr-num font-bold text-tr-gold-ink" x-text="h.new"></span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function pricingSettings() {
    return {
        form: @js($settings),
        original: @js($settings),
        sim: {
            price: 100,
            quantity: 1,
            pv: 0,
            distance_km: 3,
            vat_registered: false,
            mlm_enabled: @js((bool) $mlmEnabled),
        },
        result: @js($sample),
        history: @js($history->values()),
        errors: {},
        saving: false,
        simulating: false,
        simError: '',
        timer: null,
        csrf: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',

        init() {
            this.$watch('form', () => this.queueSimulate(), { deep: true });
            this.$watch('sim', () => this.queueSimulate(), { deep: true });
        },

        get dirtyCount() {
            let n = 0;
            for (const key of Object.keys(this.original)) {
                const a = this.original[key];
                const b = this.form[key];
                if (typeof a === 'number' || typeof b === 'number') {
                    if (Math.abs(Number(a) - Number(b)) > 0.0001 || (b === '' && a !== '')) n++;
                } else if (String(a ?? '') !== String(b ?? '')) {
                    n++;
                }
            }
            return n;
        },

        fmt(n) {
            return Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        fmtRate(n) {
            return Number(n || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 });
        },

        colorFor(key) {
            return {
                seller_net: 'var(--ps-ok)',
                gp: 'var(--tr-gold)',
                vat: 'var(--ps-info)',
                referral_pool: 'var(--ps-bad)',
            }[key] || 'var(--ink2)';
        },

        lineColor(line) {
            if (line.kind === 'income') return 'var(--ink)';
            if (line.kind === 'deduction') return 'var(--ps-bad)';
            if (line.kind === 'result') return line.amount < 0 ? 'var(--ps-bad)' : 'var(--ps-ok)';
            return 'var(--ink2)';
        },

        levelColor(level) {
            return { good: 'var(--ps-ok)', warn: 'var(--ps-warn)', info: 'var(--ps-info)' }[level] || 'var(--ink2)';
        },

        queueSimulate() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.simulate(), 300);
        },

        async simulate() {
            this.simulating = true;
            this.simError = '';
            try {
                const res = await fetch(@js($simulateUrl), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    body: JSON.stringify({
                        price: this.sim.price === '' ? 0 : this.sim.price,
                        quantity: this.sim.quantity || 1,
                        pv: this.sim.pv || 0,
                        distance_km: this.sim.distance_km === '' ? 0 : this.sim.distance_km,
                        vat_registered: !!this.sim.vat_registered,
                        mlm_enabled: !!this.sim.mlm_enabled,
                        settings: this.form,
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) {
                    this.simError = data.message || 'คำนวณตัวอย่างไม่สำเร็จ';
                    return;
                }
                this.result = data.data;
            } catch (e) {
                this.simError = 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาลองใหม่';
            } finally {
                this.simulating = false;
            }
        },

        reset() {
            this.form = JSON.parse(JSON.stringify(this.original));
            this.errors = {};
        },

        notify(type, message) {
            window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
        },

        async save() {
            if (this.saving) return;
            this.saving = true;
            this.errors = {};
            try {
                const payload = {};
                for (const key of Object.keys(this.form)) {
                    const v = this.form[key];
                    payload[key] = typeof v === 'boolean' ? (v ? 1 : 0) : v;
                }
                const res = await fetch(@js($updateUrl), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    body: JSON.stringify({ settings: payload }),
                });
                const data = await res.json().catch(() => ({}));
                if (res.status === 422 && data.errors) {
                    const mapped = {};
                    for (const [k, v] of Object.entries(data.errors)) {
                        mapped[k.replace('settings.', '')] = Array.isArray(v) ? v[0] : v;
                    }
                    this.errors = mapped;
                    this.notify('error', data.message || 'กรุณาตรวจค่าที่กรอก');
                    return;
                }
                if (!res.ok || !data.success) {
                    this.notify('error', data.message || 'บันทึกไม่สำเร็จ กรุณาลองใหม่');
                    return;
                }
                this.form = data.data.settings;
                this.original = JSON.parse(JSON.stringify(data.data.settings));
                this.history = data.data.history || this.history;
                this.notify('success', data.message);
            } catch (e) {
                this.notify('error', 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาลองใหม่');
            } finally {
                this.saving = false;
            }
        },
    };
}
</script>
@endpush
