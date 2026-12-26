{{-- ตั้งค่าระบบดูดวงสาธารณะ — โครง "ฟอร์มและตั้งค่า" --}}
@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าดูดวงหน้าเว็บ')

@section('content')
<x-royal.page-header title="ตั้งค่าดูดวงหน้าเว็บ" icon="fa-gear" sub="เปิด/ปิด จำกัดการใช้ฟรี และข้อความ SEO ของหน้าดูดวงสาธารณะ" />

<div class="space-y-4 md:space-y-5">
    <form action="{{ route('admin.fortune.horoscope-public.settings.update') }}" method="POST" data-once>
        @csrf
        @method('PUT')

        <section class="tr-card">
            <x-royal.section title="สถานะระบบ" icon="fa-wand-magic-sparkles">
                <label class="tr-option">
                    <input type="hidden" name="horoscope_public_enabled" value="0">
                    <input type="checkbox" name="horoscope_public_enabled" value="1" class="tr-switch"
                           @checked(old('horoscope_public_enabled', $settings->horoscope_public_enabled ?? true))>
                    <span>
                        <span class="block font-semibold">เปิดใช้งานระบบดูดวงสาธารณะ</span>
                        <span class="tr-help block">เมื่อเปิด ผู้ใช้สามารถเข้าถึง <span class="tr-code">/horoscope/*</span> ได้</span>
                    </span>
                </label>
            </x-royal.section>

            <x-royal.section title="จำกัดการใช้ฟรีต่อวัน" icon="fa-gift" hint="ตั้ง 0 = ปิดการใช้ฟรี (ต้องมีเครดิตเท่านั้น) หรือตั้งค่าสูง ๆ เพื่อเปิดใช้ฟรีแบบไม่จำกัด">
                <div class="grid md:grid-cols-3 gap-4">
                    @foreach([
                        ['horoscope_free_daily_limit', 'ดูดวงรายวัน', 'fa-star', 5, 'จำนวนครั้งดูดวงรายวันฟรีต่อ IP/วัน'],
                        ['horoscope_dream_free_limit', 'ทำนายฝัน', 'fa-cloud-moon', 3, 'จำนวนครั้งทำนายฝัน AI ฟรีต่อ IP/วัน'],
                        ['horoscope_numerology_free_limit', 'เลขศาสตร์', 'fa-hashtag', 3, 'จำนวนครั้งวิเคราะห์เลขศาสตร์ฟรีต่อ IP/วัน'],
                    ] as [$name, $label, $icon, $default, $help])
                        <div>
                            <label class="tr-label" for="f-{{ $name }}"><i class="fas {{ $icon }} text-tr-gold-ink" aria-hidden="true"></i> {{ $label }} (ครั้ง/วัน)</label>
                            <input id="f-{{ $name }}" type="number" name="{{ $name }}" min="0" max="100" class="tr-input"
                                   value="{{ old($name, $settings->{$name} ?? $default) }}">
                            <p class="tr-help">{{ $help }}</p>
                        </div>
                    @endforeach
                </div>
            </x-royal.section>

            <x-royal.section title="ตั้งค่า SEO" icon="fa-globe" hint="ข้อความที่แสดงบนผลค้นหาของหน้าดูดวง">
                <div>
                    <label class="tr-label" for="f-seo-title">SEO Title ภาษาไทย</label>
                    <input id="f-seo-title" type="text" name="horoscope_seo_title_th" class="tr-input"
                           value="{{ old('horoscope_seo_title_th', $settings->horoscope_seo_title_th ?? '') }}"
                           placeholder="ดูดวงออนไลน์ฟรี — ดวงรายวัน ทำนายฝัน ไพ่ทาโรต์ เลขศาสตร์">
                    <p class="tr-help">แนะนำ 50-60 ตัวอักษร</p>
                </div>
                <div>
                    <label class="tr-label" for="f-seo-desc">SEO Description ภาษาไทย</label>
                    <textarea id="f-seo-desc" name="horoscope_seo_description_th" rows="3" class="tr-textarea"
                              placeholder="ดูดวงออนไลน์ฟรี ดวงรายวัน 12 ราศี ทำนายฝัน ไพ่ทาโรต์ เลขศาสตร์ วิเคราะห์ชื่อ เบอร์โทร ทะเบียนรถ — AI ทำนายแม่นยำ">{{ old('horoscope_seo_description_th', $settings->horoscope_seo_description_th ?? '') }}</textarea>
                    <p class="tr-help">แนะนำ 150-160 ตัวอักษร</p>
                </div>
            </x-royal.section>
        </section>

        <x-royal.savebar />
    </form>
</div>
@endsection
