@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', 'ตั้งค่า SEO ทั่วเว็บไซต์')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: ตั้งค่า SEO ทั่วเว็บไซต์ (ธีม V4 "นวลทองคำ")
     ── ค่า default ที่ SeoService ใช้ + ป้อน Structured Data (Organization/WebSite)
     ════════════════════════════════════════════════════════════ --}}
<div class="flex flex-col gap-4">

    <x-royal.page-header title="ตั้งค่า SEO ทั่วเว็บไซต์" icon="fa-sliders" :back="route('admin.seo.index')" sub="ค่าเริ่มต้นของทุกหน้าที่ยังไม่ได้ตั้ง Meta เอง"></x-royal.page-header>

    {{-- คำอธิบาย --}}
    <div class="tr-card flex gap-3 items-start p-5">
        <i class="fas fa-circle-info text-tr-gold-ink text-lg mt-0.5"></i>
        <p class="text-tr-muted m-0 text-xs leading-relaxed">
            ค่าเหล่านี้ใช้เป็น <strong class="text-tr-ink">ค่าเริ่มต้น</strong> เมื่อหน้าใดไม่ได้ตั้ง Meta เฉพาะ
            และถูกใช้ป้อน <strong class="text-tr-ink">Structured Data (Organization + WebSite)</strong>
            ที่ฝังในทุกหน้าสาธารณะ — เป็นสัญญาณสำคัญให้ Google AI Overviews / Gemini เข้าใจแบรนด์
        </p>
    </div>

    @if($errors->any())
        <div class="tr-card border-l-4 border-l-tr-danger p-5">
            <ul class="text-tr-muted text-xs m-0 pl-4 leading-relaxed">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.seo.settings.update') }}" method="POST" class="grid xl:grid-cols-2 gap-4 items-start">
        @csrf
        @method('PUT')

        {{-- ═══ ข้อมูลแบรนด์ (Organization schema) ═══ --}}
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-semibold mb-4">
                <i class="fas fa-building text-tr-gold-ink"></i> ข้อมูลแบรนด์ (Organization / WebSite)
            </div>
            <div class="flex flex-col gap-4">
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">ชื่อเว็บไซต์ / แบรนด์</label>
                    <input type="text" name="site_name" value="{{ old('site_name', $settings['site_name']) }}"
                           placeholder="{{ config('app.name') }}" class="tr-input w-full">
                    <p class="text-tr-muted mt-1.5 text-xs">ใช้ใน &lt;title&gt;, og:site_name และชื่อ Organization ใน JSON-LD</p>
                </div>
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">คำอธิบายเว็บไซต์ (Default Description)</label>
                    <textarea name="site_description" rows="3" class="tr-textarea w-full resize-y"
                              placeholder="ระบบ Affiliate Marketing และระบบสายงาน อันดับ 1 ของไทย...">{{ old('site_description', $settings['site_description']) }}</textarea>
                </div>
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">อีเมลติดต่อ (contactPoint)</label>
                    <input type="email" name="contact_email" value="{{ old('contact_email', $settings['contact_email']) }}"
                           placeholder="support@thaiprompt.online" class="tr-input w-full">
                    <p class="text-tr-muted mt-1.5 text-xs">แสดงใน Organization → contactPoint (customer service)</p>
                </div>
            </div>
        </div>

        {{-- ═══ รูปภาพสำหรับแชร์โซเชียล ═══ --}}
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-semibold mb-4">
                <i class="fas fa-image text-tr-gold-ink"></i> รูปภาพเริ่มต้นสำหรับแชร์
            </div>
            <div class="flex flex-col gap-4">
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">OG Image เริ่มต้น (Facebook / LINE)</label>
                    <input type="text" name="og_default_image" value="{{ old('og_default_image', $settings['og_default_image']) }}"
                           placeholder="images/og-default.jpg หรือ URL เต็ม" class="tr-input w-full font-mono text-sm">
                    <p class="text-tr-muted mt-1.5 text-xs">แนะนำ 1200×630px — ใช้เมื่อหน้าไม่ได้กำหนด og:image เอง</p>
                </div>
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">Twitter Image เริ่มต้น</label>
                    <input type="text" name="twitter_default_image" value="{{ old('twitter_default_image', $settings['twitter_default_image']) }}"
                           placeholder="images/twitter-default.jpg หรือ URL เต็ม" class="tr-input w-full font-mono text-sm">
                </div>
            </div>
        </div>

        {{-- ═══ สถานะระบบ SEO (read-only) ═══ --}}
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-semibold mb-3.5">
                <i class="fas fa-heart-pulse text-tr-gold-ink"></i> สถานะระบบ (อ่านอย่างเดียว)
            </div>
            <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3">
                <div class="border border-tr-border bg-tr-sunken py-3 px-3.5 rounded-xl">
                    <div class="text-tr-muted text-xs">robots.txt</div>
                    <div class="font-bold text-sm text-tr-ink mt-0.5">
                        <i class="fas fa-circle-check text-tr-success"></i> Dynamic (เปิด AI ทุกเจ้า)
                    </div>
                    <a href="{{ url('/robots.txt') }}" target="_blank" class="text-tr-muted text-xs underline">เปิดดู →</a>
                </div>
                <div class="border border-tr-border bg-tr-sunken py-3 px-3.5 rounded-xl">
                    <div class="text-tr-muted text-xs">sitemap.xml</div>
                    <div class="font-bold text-sm text-tr-ink mt-0.5">
                        <i class="fas fa-circle-check text-tr-success"></i> เปิดใช้งาน
                    </div>
                    <a href="{{ url('/sitemap.xml') }}" target="_blank" class="text-tr-muted text-xs underline">เปิดดู →</a>
                </div>
                <div class="border border-tr-border bg-tr-sunken py-3 px-3.5 rounded-xl">
                    <div class="text-tr-muted text-xs">Structured Data</div>
                    <div class="font-bold text-sm text-tr-ink mt-0.5">
                        <i class="fas fa-circle-check text-tr-success"></i> Organization + WebSite
                    </div>
                    <span class="text-tr-muted text-xs">ฝังทุกหน้าสาธารณะ</span>
                </div>
            </div>
        </div>

        <x-royal.savebar label="บันทึกการตั้งค่า" :cancel="route('admin.seo.index')" class="xl:col-span-2" />
    </form>
</div>
@endsection
