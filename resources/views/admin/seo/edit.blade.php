@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', 'แก้ไข SEO Meta')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: แก้ไข SEO Meta (ธีม V4 "นวลทองคำ")
     ── page_type/language แก้ไม่ได้ (แสดงเป็นข้อมูล) — แก้ได้เฉพาะเนื้อหา meta
     ════════════════════════════════════════════════════════════ --}}
<div class="flex flex-col gap-4" x-data="seoForm({ title: @js(old('meta_title', $seo->meta_title)), desc: @js(old('meta_description', $seo->meta_description)) })"
    >

    <x-royal.page-header :title="'แก้ไข SEO: '.$seo->page_type.' ('.strtoupper($seo->language).')'" icon="fa-tag" :back="route('admin.seo.index')" sub="ประเภทหน้าและภาษาแก้ไม่ได้ แก้ได้เฉพาะเนื้อหา meta"></x-royal.page-header>

    @if($errors->any())
        <div class="tr-card border-l-4 border-l-tr-danger p-5">
            <div class="font-bold text-tr-danger text-sm mb-1.5"><i class="fas fa-triangle-exclamation"></i> ตรวจสอบข้อมูลอีกครั้ง</div>
            <ul class="text-tr-muted text-xs m-0 pl-4 leading-relaxed">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.seo.update', $seo) }}" method="POST" class="grid xl:grid-cols-2 gap-4 items-start">
        @csrf
        @method('PUT')

        {{-- ═══ Meta Tags พื้นฐาน ═══ --}}
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-semibold mb-4">
                <i class="fas fa-tag text-tr-gold-ink"></i> Meta Tags พื้นฐาน
            </div>
            <div class="flex flex-col gap-4">
                <div>
                    <div class="flex items-center justify-between">
                        <label class="font-bold text-sm text-tr-ink">Meta Title</label>
                        <span class="text-tr-muted text-xs" :style="titleColor"><span x-text="title.length"></span>/60</span>
                    </div>
                    <input type="text" name="meta_title" x-model="title" value="{{ old('meta_title', $seo->meta_title) }}"
                           placeholder="หัวข้อหน้า (แนะนำ 50-60 ตัวอักษร)" class="tr-input w-full mt-1.5">
                </div>
                <div>
                    <div class="flex items-center justify-between">
                        <label class="font-bold text-sm text-tr-ink">Meta Description</label>
                        <span class="text-tr-muted text-xs" :style="descColor"><span x-text="desc.length"></span>/160</span>
                    </div>
                    <textarea name="meta_description" x-model="desc" rows="3"
                              placeholder="คำอธิบายหน้า (แนะนำ 150-160 ตัวอักษร)" class="tr-textarea w-full mt-1.5 resize-y">{{ old('meta_description', $seo->meta_description) }}</textarea>
                </div>
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">Meta Keywords</label>
                    <input type="text" name="meta_keywords" value="{{ old('meta_keywords', $seo->meta_keywords) }}"
                           placeholder="คำสำคัญ คั่นด้วยจุลภาค" class="tr-input w-full">
                </div>
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">Canonical URL</label>
                    <input type="url" name="canonical_url" value="{{ old('canonical_url', $seo->canonical_url) }}"
                           placeholder="https://main.thaiprompt.online/..." class="tr-input w-full font-mono text-sm">
                </div>
            </div>
        </div>

        {{-- ═══ Open Graph ═══ --}}
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-semibold mb-4">
                <i class="fab fa-facebook text-tr-gold-ink"></i> Open Graph (Facebook / LINE)
            </div>
            <div class="flex flex-col gap-4">
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">OG Title</label>
                    <input type="text" name="og_title" value="{{ old('og_title', $seo->og_title) }}" class="tr-input w-full">
                </div>
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">OG Description</label>
                    <textarea name="og_description" rows="2" class="tr-textarea w-full resize-y">{{ old('og_description', $seo->og_description) }}</textarea>
                </div>
                <div class="grid grid-cols-[2fr_1fr] gap-4">
                    <div>
                        <label class="block font-bold text-sm mb-1.5 text-tr-ink">OG Image URL</label>
                        <input type="url" name="og_image" value="{{ old('og_image', $seo->og_image) }}" placeholder="https://.../image.jpg" class="tr-input w-full font-mono text-sm">
                    </div>
                    <div>
                        <label class="block font-bold text-sm mb-1.5 text-tr-ink">OG Type</label>
                        <input type="text" name="og_type" value="{{ old('og_type', $seo->og_type) }}" class="tr-input w-full">
                    </div>
                </div>
            </div>
        </div>

        {{-- ═══ Twitter Card ═══ --}}
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-semibold mb-4">
                <i class="fab fa-x-twitter text-tr-gold-ink"></i> Twitter Card
            </div>
            <div class="flex flex-col gap-4">
                <div class="max-w-[280px]">
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">Card Type</label>
                    <select name="twitter_card" class="tr-select w-full">
                        <option value="summary_large_image" @selected(old('twitter_card', $seo->twitter_card)=='summary_large_image')>Summary Large Image</option>
                        <option value="summary" @selected(old('twitter_card', $seo->twitter_card)=='summary')>Summary</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">Twitter Title</label>
                    <input type="text" name="twitter_title" value="{{ old('twitter_title', $seo->twitter_title) }}" class="tr-input w-full">
                </div>
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">Twitter Description</label>
                    <textarea name="twitter_description" rows="2" class="tr-textarea w-full resize-y">{{ old('twitter_description', $seo->twitter_description) }}</textarea>
                </div>
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">Twitter Image URL</label>
                    <input type="url" name="twitter_image" value="{{ old('twitter_image', $seo->twitter_image) }}" class="tr-input w-full font-mono text-sm">
                </div>
            </div>
        </div>

        {{-- ═══ Structured Data ═══ --}}
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-semibold mb-1.5">
                <i class="fas fa-diagram-project text-tr-gold-ink"></i> Structured Data (Schema.org JSON-LD)
            </div>
            <p class="text-tr-muted mb-3 text-xs leading-relaxed">
                ข้อมูลโครงสร้างเฉพาะหน้านี้ (JSON) เช่น FAQPage, Article, Product — ช่วยให้ Google AI / Gemini เข้าใจเนื้อหา (เว้นว่างได้)
            </p>
            <textarea name="structured_data" rows="8" class="tr-textarea w-full font-mono text-xs resize-y" spellcheck="false"
                     
                      placeholder="วางโค้ด JSON-LD ที่นี่ (เช่น FAQPage, Article, Product) — เว้นว่างได้">{{ old('structured_data', $seo->structured_data ? json_encode($seo->structured_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '') }}</textarea>
        </div>

        {{-- ═══ Robots ═══ --}}
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-semibold mb-4">
                <i class="fas fa-robot text-tr-gold-ink"></i> การตั้งค่า Robots
            </div>
            <div class="grid grid-cols-[repeat(auto-fit,minmax(240px,1fr))] gap-3.5">
                <label class="border border-tr-border bg-tr-sunken flex items-center gap-3 p-3.5 rounded-xl cursor-pointer">
                    <input class="w-[18px] h-[18px]" type="checkbox" name="index" value="1" @checked($errors->any() ? old('index') : $seo->index)
                           style="accent-color:var(--tr-gold-ink)">
                    <span>
                        <span class="block font-bold text-sm text-tr-ink">Index</span>
                        <span class="text-tr-muted text-xs">อนุญาตให้ search engine จัดทำดัชนี</span>
                    </span>
                </label>
                <label class="border border-tr-border bg-tr-sunken flex items-center gap-3 p-3.5 rounded-xl cursor-pointer">
                    <input class="w-[18px] h-[18px]" type="checkbox" name="follow" value="1" @checked($errors->any() ? old('follow') : $seo->follow)
                           style="accent-color:var(--tr-gold-ink)">
                    <span>
                        <span class="block font-bold text-sm text-tr-ink">Follow</span>
                        <span class="text-tr-muted text-xs">อนุญาตให้ติดตามลิงก์ในหน้า</span>
                    </span>
                </label>
            </div>
        </div>

        <x-royal.savebar label="บันทึกการแก้ไข" :cancel="route('admin.seo.index')" class="xl:col-span-2" />
    </form>
</div>
@endsection

@push('scripts')
<script>
    function seoForm(initial) {
        return {
            title: initial.title || '',
            desc: initial.desc || '',
            get titleColor() {
                const n = this.title.length;
                if (n === 0) return 'color:var(--ink2);';
                return (n >= 50 && n <= 60) ? 'color:var(--tr-success);font-weight:700;' : (n > 60 ? 'color:var(--tr-danger);font-weight:700;' : 'color:var(--tr-warning);');
            },
            get descColor() {
                const n = this.desc.length;
                if (n === 0) return 'color:var(--ink2);';
                return (n >= 150 && n <= 160) ? 'color:var(--tr-success);font-weight:700;' : (n > 160 ? 'color:var(--tr-danger);font-weight:700;' : 'color:var(--tr-warning);');
            },
        };
    }
</script>
@endpush
