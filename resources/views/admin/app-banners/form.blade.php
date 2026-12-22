{{--
    ฟอร์มสร้าง/แก้ไขแบนเนอร์แคมเปญแอป (ธีม V4 นวลทองคำ) + พรีวิวสดในกรอบมือถือ

    ตัวแปรจาก Admin\AppCampaignBannerController::form():
      $banner       MobileBanner (ใหม่ = ยังไม่ save)
      $isEdit       bool
      $placements   MobileBanner::PLACEMENTS
      $audiences    MobileBanner::AUDIENCES
      $ctaTypes     MobileBanner::CTA_TYPES
      $appScreens   MobileBanner::APP_SCREENS (ค่าแนะนำสำหรับ cta_value เมื่อเป็นหน้าจอแอป)
      $formAction   POST admin.app-banners.store | PUT admin.app-banners.update
      $imageUrl     URL รูปเดิม (แก้ไข)
    ฟิลด์: title, subtitle, image (ไฟล์), image_path, placement, audience, cta_type (''|screen|url), cta_label,
           cta_value, starts_at, ends_at (datetime-local), is_active (hidden 0 + checkbox 1), sort_order
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'แบนเนอร์แคมเปญแอป')

@section('content')
<div x-data="bannerForm()">

    <x-royal.page-header :title="$isEdit ? 'แก้ไขแบนเนอร์' : 'สร้างแบนเนอร์ใหม่'" icon="fa-image"
        :sub="$isEdit ? 'แสดงผล '.number_format($banner->view_count).' ครั้ง · คลิก '.number_format($banner->click_count).' ครั้ง · สถานะ '.$banner->scheduleStateLabel() : 'กรอกข้อความ ใส่รูป แล้วดูตัวอย่างด้านข้างได้ทันที'"
        :back="route('admin.app-banners.index', ['placement' => $banner->position])" />

    <div class="grid xl:grid-cols-3 gap-4 items-start">

        {{-- ===== ฟอร์ม ===== --}}
        <form class="xl:col-span-2 min-w-0" method="POST" action="{{ $formAction }}" enctype="multipart/form-data" data-once>
            @csrf
            @if($isEdit)
                @method('PUT')
            @endif

            <section class="tr-card tp-card">
            <x-royal.section title="ข้อความบนแบนเนอร์" icon="fa-font">

                <div class="mb-3.5">
                    <label class="tr-label" for="abf-title">หัวข้อ <span class="text-tr-danger">*</span>
                        <span class="tr-hint float-right" x-text="title.length + '/100'"></span>
                    </label>
                    <input id="abf-title" type="text" name="title" maxlength="100" required x-model="title"
                           value="{{ old('title', $banner->title) }}" class="tr-input" placeholder="เช่น เปิดตัวตลาดสดไทยพร้อม">
                    @error('title') <p class="tr-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="tr-label" for="abf-subtitle">ข้อความรอง
                        <span class="tr-hint float-right" x-text="subtitle.length + '/150'"></span>
                    </label>
                    <input id="abf-subtitle" type="text" name="subtitle" maxlength="150" x-model="subtitle"
                           value="{{ old('subtitle', $banner->subtitle) }}" class="tr-input" placeholder="เช่น ผัดกะเพราร้อนๆ ส่งถึงมือ สั่งเลย">
                    @error('subtitle') <p class="tr-error">{{ $message }}</p> @enderror
                </div>
            </x-royal.section>

            <x-royal.section title="รูปแบนเนอร์" icon="fa-image">
                <p class="tr-help mt-0 mb-3">รูปไม่มีตัวหนังสือ สัดส่วน 2:1 (เช่น 1200×600) JPG/PNG/WEBP ไม่เกิน 4 MB — ข้อความไทยแอปจะวางทับให้เอง</p>

                <label class="relative flex flex-col items-center justify-center gap-1.5 min-h-[120px] p-4 rounded-xl border border-dashed border-tr-border bg-tr-sunken hover:border-tr-gold-line text-center text-tr-muted cursor-pointer">
                    <input type="file" class="sr-only" name="image" accept="image/jpeg,image/png,image/webp" @change="onFile($event)">
                    <i class="fas fa-cloud-arrow-up text-2xl text-tr-gold-ink"></i>
                    <span class="font-bold text-tr-ink" x-text="fileName || @js($isEdit ? 'แตะเพื่อเปลี่ยนรูป' : 'แตะเพื่อเลือกรูป')">{{ $isEdit ? 'แตะเพื่อเปลี่ยนรูป' : 'แตะเพื่อเลือกรูป' }}</span>
                    <span class="text-xs">หรือใส่ที่อยู่รูปด้านล่าง</span>
                </label>
                @error('image') <p class="tr-error">{{ $message }}</p> @enderror

                <div class="mt-3">
                    <label class="tr-label" for="abf-image-path">ที่อยู่รูป (ไม่บังคับ)</label>
                    <input id="abf-image-path" type="text" name="image_path" x-model="imagePath" @input="fileName = ''"
                           value="{{ old('image_path') }}" class="tr-input tr-num"
                           placeholder="{{ $isEdit ? $banner->image : '/images/taladsod/banner-market.webp' }}">
                    <div class="tr-help">ขึ้นต้นด้วย / (รูปในเว็บนี้) หรือ https:// — ว่างไว้ = ใช้รูปที่อัปโหลด{{ $isEdit ? ' หรือรูปเดิม' : '' }}</div>
                    @error('image_path') <p class="tr-error">{{ $message }}</p> @enderror
                </div>
            </x-royal.section>

            <x-royal.section title="ปุ่มกด (CTA)" icon="fa-hand-pointer">

                <div class="flex flex-wrap gap-2 mb-3.5" role="radiogroup" aria-label="ชนิดปุ่ม">
                    <label class="tr-btn cursor-pointer" :class="ctaType === '' ? 'tr-btn-primary' : ''">
                        <input type="radio" class="sr-only" name="cta_type" value="" x-model="ctaType"> <i class="fas fa-ban"></i> ไม่มีปุ่ม
                    </label>
                    @foreach($ctaTypes as $key => $label)
                        <label class="tr-btn cursor-pointer" :class="ctaType === @js($key) ? 'tr-btn-primary' : ''">
                            <input type="radio" class="sr-only" name="cta_type" value="{{ $key }}" x-model="ctaType">
                            <i class="fas {{ $key === 'screen' ? 'fa-mobile-screen' : 'fa-link' }}"></i> {{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('cta_type') <p class="tr-error">{{ $message }}</p> @enderror

                <div x-show="ctaType !== ''" x-cloak class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3.5">
                    <div>
                        <label class="tr-label" for="abf-cta-label">ข้อความบนปุ่ม <span class="tr-hint float-right" x-text="ctaLabel.length + '/40'"></span></label>
                        <input id="abf-cta-label" type="text" name="cta_label" maxlength="40" x-model="ctaLabel"
                               value="{{ old('cta_label', $banner->cta_label) }}" class="tr-input" placeholder="เช่น สั่งเลย">
                        @error('cta_label') <p class="tr-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="tr-label" for="abf-cta-value" x-text="ctaType === 'url' ? 'ลิงก์ปลายทาง' : 'หน้าจอในแอป'">ปลายทาง</label>
                        <input id="abf-cta-value" type="text" name="cta_value" maxlength="500" x-model="ctaValue" list="abf-screens"
                               value="{{ old('cta_value', $banner->cta_value) }}" class="tr-input tr-num"
                               :placeholder="ctaType === 'url' ? 'https://… หรือ /taladsod/start/seller' : 'เช่น taladsod'">
                        <datalist id="abf-screens">
                            @foreach($appScreens as $screen => $label)
                                <option value="{{ $screen }}">{{ $label }}</option>
                            @endforeach
                        </datalist>
                        @error('cta_value') <p class="tr-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div x-show="ctaType === 'screen'" x-cloak class="flex flex-wrap gap-1.5 mt-2.5">
                    @foreach($appScreens as $screen => $label)
                        <button type="button" class="tr-btn tr-btn-sm" :class="ctaValue === @js($screen) ? 'tr-btn-primary' : ''" @click="ctaValue = @js($screen)">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="tr-help" x-show="ctaType === 'url'" x-cloak>ลิงก์ในเว็บนี้ใส่แค่ path เช่น /taladsod/start/seller ระบบเติมโดเมนให้เอง</div>
            </x-royal.section>

            <x-royal.section title="แสดงที่ไหน ให้ใครเห็น" icon="fa-location-dot">

                <div class="tr-label">ตำแหน่งในแอป <span class="text-tr-danger">*</span></div>
                <div class="flex flex-wrap gap-2 mb-3.5" role="radiogroup" aria-label="ตำแหน่งในแอป">
                    @foreach($placements as $key => $label)
                        <label class="tr-btn cursor-pointer" :class="placement === @js($key) ? 'tr-btn-primary' : ''">
                            <input type="radio" class="sr-only" name="placement" value="{{ $key }}" x-model="placement" @checked(old('placement', $banner->position) === $key)> {{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('placement') <p class="tr-error">{{ $message }}</p> @enderror

                <div class="grid grid-cols-[repeat(auto-fit,minmax(180px,1fr))] gap-3.5">
                    <div>
                        <label class="tr-label" for="abf-audience">กลุ่มผู้ชม</label>
                        <select id="abf-audience" name="audience" x-model="audience" class="tr-select">
                            @foreach($audiences as $key => $label)
                                <option value="{{ $key }}" @selected(old('audience', $banner->audience ?: 'all') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('audience') <p class="tr-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="tr-label" for="abf-sort">ลำดับ (น้อย = แสดงก่อน)</label>
                        <input id="abf-sort" type="number" name="sort_order" min="0" max="9999"
                               value="{{ old('sort_order', $isEdit ? $banner->sort_order : '') }}" class="tr-input tr-num"
                               placeholder="ว่าง = ต่อท้าย" inputmode="numeric">
                        @error('sort_order') <p class="tr-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="ตารางเวลา" icon="fa-calendar-days">
                <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3.5">
                    <div>
                        <label class="tr-label" for="abf-starts">เริ่มแสดง</label>
                        <input id="abf-starts" type="datetime-local" name="starts_at"
                               value="{{ old('starts_at', $banner->start_date?->format('Y-m-d\TH:i')) }}" class="tr-input tr-num">
                        <div class="tr-help">ว่าง = แสดงทันที</div>
                        @error('starts_at') <p class="tr-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="tr-label" for="abf-ends">สิ้นสุด</label>
                        <input id="abf-ends" type="datetime-local" name="ends_at"
                               value="{{ old('ends_at', $banner->end_date?->format('Y-m-d\TH:i')) }}" class="tr-input tr-num">
                        <div class="tr-help">ว่าง = ไม่มีกำหนดสิ้นสุด</div>
                        @error('ends_at') <p class="tr-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <label class="flex items-center gap-3 mt-3 cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" class="tr-switch" name="is_active" value="1" x-model="isActive" @checked((bool) old('is_active', $banner->is_active))>
                    <span class="font-bold" x-text="isActive ? 'เปิดแสดงในแอป' : 'ปิดไว้ก่อน (บันทึกเป็นแบบร่าง)'">เปิดแสดงในแอป</span>
                </label>
            </x-royal.section>
            </section>

            <x-royal.savebar :label="$isEdit ? 'บันทึกการแก้ไข' : 'สร้างแบนเนอร์'" :cancel="route('admin.app-banners.index', ['placement' => $banner->position])" />
        </form>

        {{-- ===== พรีวิวสด ===== --}}
        <div class="min-w-0 xl:sticky xl:top-20">
            <x-royal.card title="พรีวิวในแอป" icon="fa-mobile-screen" hint="เปลี่ยนข้อความหรือรูปในฟอร์มแล้วดูผลได้ทันที">
                @include('admin.app-banners._phone')
            </x-royal.card>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function bannerForm() {
    return {
        title: @js((string) old('title', $banner->title ?? '')),
        subtitle: @js((string) old('subtitle', $banner->subtitle ?? '')),
        ctaType: @js((string) old('cta_type', $banner->cta_type ?? '')),
        ctaLabel: @js((string) old('cta_label', $banner->cta_label ?? '')),
        ctaValue: @js((string) old('cta_value', $banner->cta_value ?? '')),
        placement: @js((string) old('placement', $banner->position ?: 'home')),
        audience: @js((string) old('audience', $banner->audience ?: 'all')),
        isActive: @js((bool) old('is_active', $banner->is_active ?? true)),
        imagePath: @js((string) old('image_path', '')),
        existingImage: @js($imageUrl),
        objectUrl: '',
        fileName: '',
        labels: @js($placements),
        current: 0,

        get placementLabel() {
            return this.labels[this.placement] || '';
        },

        get previewImage() {
            if (this.objectUrl) return this.objectUrl;
            const typed = (this.imagePath || '').trim();
            if (typed.startsWith('https://') || (typed.startsWith('/') && !typed.startsWith('//'))) return typed;
            return this.existingImage || '';
        },

        get slides() {
            return [{
                title: this.title,
                subtitle: this.subtitle,
                image_url: this.previewImage,
                cta_label: this.ctaType ? this.ctaLabel : '',
            }];
        },

        go(i) {
            this.current = i;
        },

        onFile(event) {
            const file = event.target.files && event.target.files[0];
            if (this.objectUrl) URL.revokeObjectURL(this.objectUrl);
            this.objectUrl = file ? URL.createObjectURL(file) : '';
            this.fileName = file ? file.name : '';
        },
    };
}
</script>
@endpush
