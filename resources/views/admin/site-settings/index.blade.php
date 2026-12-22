@extends('layouts.admin-v3')

@section('title', 'การตั้งค่าเว็บไซต์')

@section('own-errors', '1')

@section('content')
<div class="container-fluid" x-data="siteSettingsManager()">
    {{-- Header --}}
    <div class="mb-8">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold mb-2 text-tr-ink">
                    การตั้งค่าเว็บไซต์
                </h1>
                <p class="text-tr-muted text-lg">
                    จัดการโลโก้, ชื่อเว็บไซต์, SEO, Social Media และการตั้งค่าอื่นๆ
                </p>
            </div>

            <div class="flex items-center gap-3">
                <a href="{{ route('admin.dashboard') }}" class="px-6 py-3 text-tr-ink font-semibold rounded-xl transform transition-all duration-300 border-2 border-tr-border bg-tr-surface">
                    <i class="fas fa-arrow-left mr-2"></i>กลับ
                </a>
            </div>
        </div>
    </div>

    {{-- Success/Error Messages --}}
    @if(session('success'))
        <div class="mb-6 p-4 text-white rounded-xl flex items-center gap-3 bg-tr-navy">
            <i class="fas fa-check-circle text-2xl"></i>
            <span class="font-semibold">{{ session('success') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="mb-6 p-4 text-white rounded-xl flex items-center gap-3 bg-tr-navy">
            <i class="fas fa-exclamation-circle text-2xl"></i>
            <span class="font-semibold">{{ session('error') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="mb-6 p-4 text-white rounded-xl bg-tr-navy">
            <div class="flex items-center gap-3 mb-2">
                <i class="fas fa-exclamation-triangle text-2xl"></i>
                <span class="font-bold text-lg">พบข้อผิดพลาด:</span>
            </div>
            <ul class="list-disc list-inside space-y-1 ml-8">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Tabs Navigation --}}
    <div class="p-2 mb-6 tr-card">
        <div class="flex flex-wrap gap-2">
            <button @click="activeTab = 'general'" :class="activeTab === 'general' ? 'text-white bg-tr-navy' : 'text-tr-ink hover:bg-tr-sunken bg-tr-sunken'" class="px-6 py-3 rounded-xl font-bold transition-all duration-300 flex items-center gap-2">
                <i class="fas fa-info-circle"></i>
                <span class="hidden sm:inline">ข้อมูลทั่วไป</span>
            </button>

            <button @click="activeTab = 'branding'" :class="activeTab === 'branding' ? 'text-white bg-tr-navy' : 'text-tr-ink hover:bg-tr-sunken bg-tr-sunken'" class="px-6 py-3 rounded-xl font-bold transition-all duration-300 flex items-center gap-2">
                <i class="fas fa-palette"></i>
                <span class="hidden sm:inline">โลโก้ & สี</span>
            </button>

            <button @click="activeTab = 'seo'" :class="activeTab === 'seo' ? 'text-white bg-tr-navy' : 'text-tr-ink hover:bg-tr-sunken bg-tr-sunken'" class="px-6 py-3 rounded-xl font-bold transition-all duration-300 flex items-center gap-2">
                <i class="fas fa-search"></i>
                <span class="hidden sm:inline">SEO</span>
            </button>

            <button @click="activeTab = 'contact'" :class="activeTab === 'contact' ? 'text-white bg-tr-navy' : 'text-tr-ink hover:bg-tr-sunken bg-tr-sunken'" class="px-6 py-3 rounded-xl font-bold transition-all duration-300 flex items-center gap-2">
                <i class="fas fa-address-book"></i>
                <span class="hidden sm:inline">ติดต่อ</span>
            </button>

            <button @click="activeTab = 'social'" :class="activeTab === 'social' ? 'text-white bg-tr-navy' : 'text-tr-ink hover:bg-tr-sunken bg-tr-sunken'" class="px-6 py-3 rounded-xl font-bold transition-all duration-300 flex items-center gap-2">
                <i class="fas fa-share-alt"></i>
                <span class="hidden sm:inline">Social Media</span>
            </button>

            <button @click="activeTab = 'analytics'" :class="activeTab === 'analytics' ? 'text-white bg-tr-navy' : 'text-tr-ink hover:bg-tr-sunken bg-tr-sunken'" class="px-6 py-3 rounded-xl font-bold transition-all duration-300 flex items-center gap-2">
                <i class="fas fa-chart-line"></i>
                <span class="hidden sm:inline">Analytics</span>
            </button>

            <button @click="activeTab = 'advanced'" :class="activeTab === 'advanced' ? 'text-white bg-tr-navy' : 'text-tr-ink hover:bg-tr-sunken bg-tr-sunken'" class="px-6 py-3 rounded-xl font-bold transition-all duration-300 flex items-center gap-2">
                <i class="fas fa-cog"></i>
                <span class="hidden sm:inline">ขั้นสูง</span>
            </button>

            <button @click="activeTab = 'mobile-app'" :class="activeTab === 'mobile-app' ? 'text-white bg-tr-navy' : 'text-tr-ink hover:bg-tr-sunken bg-tr-sunken'" class="px-6 py-3 rounded-xl font-bold transition-all duration-300 flex items-center gap-2">
                <i class="fas fa-mobile-alt"></i>
                <span class="hidden sm:inline">Mobile App</span>
            </button>
        </div>
    </div>

    {{-- Form --}}
    <form action="{{ route('admin.site-settings.update') }}" method="POST" enctype="multipart/form-data" @change="formChanged = true" x-ref="settingsForm">
        @csrf
        @method('PUT')

        {{-- Tab: General --}}
        <div x-show="activeTab === 'general'" x-transition class="p-6 md:p-8 tr-card">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-info-circle text-tr-gold-ink text-xl"></i>
                </div>
                ข้อมูลทั่วไป
            </h2>

            <div class="grid grid-cols-1 gap-6">
                {{-- Site Name --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        ชื่อเว็บไซต์ <span class="text-tr-danger">*</span>
                    </label>
                    <input type="text" name="site_name" value="{{ old('site_name', $settings->site_name) }}" required class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="TP-Affiliate">
                </div>

                {{-- Site Description --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        คำอธิบายเว็บไซต์
                    </label>
                    <textarea name="site_description" rows="4" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="ระบบ Affiliate Marketing ที่ทรงพลังที่สุด">{{ old('site_description', $settings->site_description) }}</textarea>
                </div>
            </div>
        </div>

        {{-- Tab: Branding --}}
        <div x-show="activeTab === 'branding'" x-transition class="p-6 md:p-8 tr-card">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-palette text-tr-gold-ink text-xl"></i>
                </div>
                โลโก้ & สีธีม
            </h2>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {{-- Logo Light --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        โลโก้ (Light Mode)
                    </label>
                    <div class="relative group">
                        <div class="w-full h-48 rounded-xl flex items-center justify-center overflow-hidden border-2 border-dashed border-tr-border group-hover:border-tr-gold-line transition-all bg-tr-raised">
                            <img :src="logoPreview || '{{ $settings->logo ? asset('storage/' . $settings->logo) : asset('images/brand/thaiprompt-logo-light.png') }}'" alt="Logo" class="max-w-full max-h-full object-contain">
                        </div>
                        <label for="logo-upload" class="mt-3 block w-full px-4 py-3 font-bold rounded-xl transform transition-all duration-300 cursor-pointer text-center bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-upload mr-2"></i>อัพโหลดโลโก้
                        </label>
                        <input type="file" id="logo-upload" name="logo" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml" class="hidden" @change="handleImageChange($event, 'logo')">

                        @if($settings->logo)
                            <button type="button" @click="deleteLogo('logo')" class="mt-2 w-full px-4 py-2 hover:opacity-90 text-white font-semibold rounded-lg transition-all bg-tr-danger-fill">
                                <i class="fas fa-trash mr-2"></i>ลบโลโก้
                            </button>
                        @endif
                    </div>
                </div>

                {{-- Logo Dark --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        โลโก้ (Dark Mode)
                    </label>
                    <div class="relative group">
                        <div class="w-full h-48 rounded-xl flex items-center justify-center overflow-hidden border-2 border-dashed border-tr-border group-hover:border-white/20 transition-all bg-tr-navy">
                            <img :src="logoDarkPreview || '{{ $settings->logo_dark ? asset('storage/' . $settings->logo_dark) : ($settings->logo ? asset('storage/' . $settings->logo) : asset('images/brand/thaiprompt-logo-dark.png')) }}'" alt="Logo Dark" class="max-w-full max-h-full object-contain">
                        </div>
                        <label for="logo-dark-upload" class="mt-3 block w-full px-4 py-3 font-bold rounded-xl transform transition-all duration-300 cursor-pointer text-center bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-upload mr-2"></i>อัพโหลดโลโก้ Dark
                        </label>
                        <input type="file" id="logo-dark-upload" name="logo_dark" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml" class="hidden" @change="handleImageChange($event, 'logoDark')">

                        @if($settings->logo_dark)
                            <button type="button" @click="deleteLogo('logo_dark')" class="mt-2 w-full px-4 py-2 hover:opacity-90 text-white font-semibold rounded-lg transition-all bg-tr-danger-fill">
                                <i class="fas fa-trash mr-2"></i>ลบโลโก้ Dark
                            </button>
                        @endif
                    </div>
                </div>

                {{-- Favicon --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        Favicon (ไอคอนเว็บไซต์)
                    </label>
                    <div class="relative group">
                        <div class="w-full h-48 rounded-xl flex items-center justify-center overflow-hidden border-2 border-dashed border-tr-border group-hover:border-tr-info transition-all bg-tr-info-soft">
                            <img :src="faviconPreview || '{{ $settings->favicon ? asset('storage/' . $settings->favicon) : asset('images/brand/favicon.ico') }}'" alt="Favicon" class="w-32 h-32 object-contain">
                        </div>
                        <label for="favicon-upload" class="mt-3 block w-full px-4 py-3 font-bold rounded-xl transform transition-all duration-300 cursor-pointer text-center bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-upload mr-2"></i>อัพโหลด Favicon
                        </label>
                        <input type="file" id="favicon-upload" name="favicon" accept="image/jpeg,image/png,image/gif,image/webp,image/x-icon" class="hidden" @change="handleImageChange($event, 'favicon')">

                        @if($settings->favicon)
                            <button type="button" @click="deleteLogo('favicon')" class="mt-2 w-full px-4 py-2 hover:opacity-90 text-white font-semibold rounded-lg transition-all bg-tr-danger-fill">
                                <i class="fas fa-trash mr-2"></i>ลบ Favicon
                            </button>
                        @endif
                    </div>
                </div>

                {{-- Logo Spin Toggle --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        การหมุนโลโก้
                    </label>
                    <div class="p-6 tr-card">
                        <div class="flex items-center justify-between">
                            <div class="flex-1">
                                <h3 class="font-bold text-tr-ink text-lg">ให้โลโก้หมุน</h3>
                                <p class="text-sm text-tr-muted mt-1">เปิดใช้งานเอฟเฟกต์การหมุนโลโก้</p>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="logo_spin" value="1" {{ old('logo_spin', $settings->logo_spin) ? 'checked' : '' }} class="sr-only peer">
                                <div class="w-14 h-8 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-6 peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-1 after:left-1 after:bg-white after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all bg-tr-border"></div>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="border-2 border-tr-info rounded-xl p-4 bg-tr-info-soft">
                    <div class="flex items-start gap-3">
                        <i class="fas fa-info-circle text-tr-info text-xl mt-1"></i>
                        <div>
                            <h4 class="font-bold text-tr-info mb-1">การตั้งค่าสี & Theme</h4>
                            <p class="text-sm text-tr-info">
                                ระบบใช้ <strong>Custom Theme (Arrow X)</strong> สำหรับจัดการสีและรูปแบบการแสดงผล
                                <br>สามารถปรับแต่งได้ที่ <strong>ตั้งค่า > Theme Settings</strong>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tab: SEO --}}
        <div x-show="activeTab === 'seo'" x-transition class="p-6 md:p-8 tr-card">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-search text-tr-gold-ink text-xl"></i>
                </div>
                การตั้งค่า SEO
            </h2>

            <div class="grid grid-cols-1 gap-6">
                {{-- Meta Keywords --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        คำค้นหา (Meta Keywords)
                    </label>
                    <textarea name="meta_keywords" rows="3" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="affiliate, marketing, สายงาน, คอมมิชชั่น">{{ old('meta_keywords', $settings->meta_keywords) }}</textarea>
                    <p class="mt-2 text-sm text-tr-muted">
                        <i class="fas fa-info-circle mr-1"></i>คำค้นหาที่เกี่ยวข้องกับเว็บไซต์ (คั่นด้วย comma)
                    </p>
                </div>

                {{-- Meta Description --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        คำอธิบาย (Meta Description)
                    </label>
                    <textarea name="meta_description" rows="4" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="ระบบ Affiliate Marketing ที่ทรงพลังที่สุด พร้อมระบบสายงานหลายชั้น">{{ old('meta_description', $settings->meta_description) }}</textarea>
                    <p class="mt-2 text-sm text-tr-muted">
                        <i class="fas fa-info-circle mr-1"></i>คำอธิบายที่จะแสดงใน Search Engine Results (แนะนำ 150-160 ตัวอักษร)
                    </p>
                </div>
            </div>
        </div>

        {{-- Tab: Contact --}}
        <div x-show="activeTab === 'contact'" x-transition class="p-6 md:p-8 tr-card">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-address-book text-tr-gold-ink text-xl"></i>
                </div>
                ข้อมูลติดต่อ
            </h2>

            <div class="grid grid-cols-1 gap-6">
                {{-- Contact Email --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        อีเมลติดต่อ
                    </label>
                    <input type="email" name="contact_email" value="{{ old('contact_email', $settings->contact_email) }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="contact@example.com">
                </div>

                {{-- Contact Phone --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        เบอร์โทรติดต่อ
                    </label>
                    <input type="text" name="contact_phone" value="{{ old('contact_phone', $settings->contact_phone) }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="02-xxx-xxxx">
                </div>

                {{-- Contact Address --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        ที่อยู่ติดต่อ
                    </label>
                    <textarea name="contact_address" rows="4" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="123 ถนน... เขต... กรุงเทพฯ">{{ old('contact_address', $settings->contact_address) }}</textarea>
                </div>
            </div>
        </div>

        {{-- Tab: Social Media --}}
        <div x-show="activeTab === 'social'" x-transition class="p-6 md:p-8 tr-card">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-share-alt text-tr-gold-ink text-xl"></i>
                </div>
                Social Media
            </h2>

            <div class="grid grid-cols-1 gap-6">
                {{-- Facebook --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2 flex items-center gap-2">
                        <i class="fab fa-facebook text-tr-info text-xl"></i>
                        Facebook URL
                    </label>
                    <input type="url" name="facebook_url" value="{{ old('facebook_url', $settings->facebook_url) }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="https://facebook.com/yourpage">
                </div>

                {{-- Twitter --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2 flex items-center gap-2">
                        <i class="fab fa-twitter text-tr-info text-xl"></i>
                        Twitter/X URL
                    </label>
                    <input type="url" name="twitter_url" value="{{ old('twitter_url', $settings->twitter_url) }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="https://twitter.com/yourhandle">
                </div>

                {{-- Instagram --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2 flex items-center gap-2">
                        <i class="fab fa-instagram text-tr-gold-ink text-xl"></i>
                        Instagram URL
                    </label>
                    <input type="url" name="instagram_url" value="{{ old('instagram_url', $settings->instagram_url) }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="https://instagram.com/yourhandle">
                </div>

                {{-- LINE --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2 flex items-center gap-2">
                        <i class="fab fa-line text-tr-success text-xl"></i>
                        LINE URL
                    </label>
                    <input type="url" name="line_url" value="{{ old('line_url', $settings->line_url) }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="https://line.me/ti/p/...">
                </div>

                {{-- YouTube --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2 flex items-center gap-2">
                        <i class="fab fa-youtube text-tr-danger text-xl"></i>
                        YouTube URL
                    </label>
                    <input type="url" name="youtube_url" value="{{ old('youtube_url', $settings->youtube_url) }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="https://youtube.com/@yourchannel">
                </div>
            </div>
        </div>

        {{-- Tab: Analytics --}}
        <div x-show="activeTab === 'analytics'" x-transition class="p-6 md:p-8 tr-card">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-chart-line text-tr-gold-ink text-xl"></i>
                </div>
                Analytics & Tracking
            </h2>

            <div class="grid grid-cols-1 gap-6">
                {{-- Google Analytics --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        Google Analytics ID
                    </label>
                    <input type="text" name="google_analytics_id" value="{{ old('google_analytics_id', $settings->google_analytics_id) }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all font-mono bg-tr-surface" placeholder="G-XXXXXXXXXX หรือ UA-XXXXXXXXX">
                    <p class="mt-2 text-sm text-tr-muted">
                        <i class="fas fa-info-circle mr-1"></i>รหัส Tracking ID จาก Google Analytics
                    </p>
                </div>

                {{-- Facebook Pixel --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        Facebook Pixel ID
                    </label>
                    <input type="text" name="facebook_pixel_id" value="{{ old('facebook_pixel_id', $settings->facebook_pixel_id) }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all font-mono bg-tr-surface" placeholder="123456789012345">
                    <p class="mt-2 text-sm text-tr-muted">
                        <i class="fas fa-info-circle mr-1"></i>รหัส Pixel ID จาก Facebook Business
                    </p>
                </div>

                {{-- Google Tag Manager --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        Google Tag Manager ID
                    </label>
                    <input type="text" name="google_tag_manager_id" value="{{ old('google_tag_manager_id', $settings->google_tag_manager_id) }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all font-mono bg-tr-surface" placeholder="GTM-XXXXXXX">
                    <p class="mt-2 text-sm text-tr-muted">
                        <i class="fas fa-info-circle mr-1"></i>รหัส Container ID จาก Google Tag Manager
                    </p>
                </div>
            </div>
        </div>

        {{-- Tab: Advanced --}}
        <div x-show="activeTab === 'advanced'" x-transition class="p-6 md:p-8 tr-card">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-cog text-tr-gold-ink text-xl"></i>
                </div>
                การตั้งค่าขั้นสูง
            </h2>

            <div class="grid grid-cols-1 gap-6">
                {{-- Maintenance Mode --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        โหมดปิดปรับปรุง
                    </label>
                    <div class="p-6 tr-card">
                        {{-- แจ้งเตือนสถานะ --}}
                        @if(isset($appMaintenance) && $appMaintenance)
                            @php
                                $siteEnabled = $settings->maintenance_mode;
                                $appEnabled = $appMaintenance->is_maintenance_mode;
                            @endphp
                            @if($siteEnabled || $appEnabled)
                                <div class="mb-4 p-3 border border-tr-danger rounded-lg bg-tr-danger-soft">
                                    <p class="text-sm text-tr-danger flex items-center gap-2">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                        </svg>
                                        <span><strong>โหมดบำรุงรักษาเปิดอยู่!</strong> (Site Settings: {{ $siteEnabled ? 'เปิด' : 'ปิด' }} | App Maintenance: {{ $appEnabled ? 'เปิด' : 'ปิด' }})</span>
                                    </p>
                                </div>
                            @endif
                        @endif

                        <div class="flex items-center justify-between mb-4">
                            <div class="flex-1">
                                <h3 class="font-bold text-tr-ink text-lg">เปิดโหมดปิดปรับปรุง</h3>
                                <p class="text-sm text-tr-muted mt-1">ผู้ใช้ทั่วไปจะไม่สามารถเข้าใช้งานได้ (Admin ยังเข้าได้)</p>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="maintenance_mode" value="1" {{ old('maintenance_mode', $settings->maintenance_mode) ? 'checked' : '' }} class="sr-only peer">
                                <div class="w-14 h-8 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-6 peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-1 after:left-1 after:bg-white after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all bg-tr-border"></div>
                            </label>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                ข้อความแจ้งเตือน
                            </label>
                            <textarea name="maintenance_message" rows="3" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="เว็บไซต์กำลังปิดปรับปรุง กรุณากลับมาใหม่อีกครั้ง">{{ old('maintenance_message', $settings->maintenance_message) }}</textarea>
                        </div>

                        {{-- หมายเหตุ --}}
                        <div class="mt-4 p-3 border border-tr-info rounded-lg bg-tr-info-soft">
                            <p class="text-sm text-tr-info">
                                <strong>หมายเหตุ:</strong> การเปลี่ยนที่นี่จะ sync กับระบบ App Maintenance อัตโนมัติ
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Header Scripts --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        Header Scripts (ใส่ใน &lt;head&gt;)
                    </label>
                    <textarea name="header_scripts" rows="6" class="w-full px-4 py-3 text-tr-success border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all font-mono text-sm bg-tr-navy" placeholder="<script>&#10;  // Your custom scripts here&#10;</script>">{{ old('header_scripts', $settings->header_scripts) }}</textarea>
                    <p class="mt-2 text-sm text-tr-muted">
                        <i class="fas fa-exclamation-triangle text-tr-warning mr-1"></i>สำหรับผู้ใช้ที่มีความรู้เกี่ยวกับ HTML/JavaScript เท่านั้น
                    </p>
                </div>

                {{-- Footer Scripts --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        Footer Scripts (ใส่ก่อน &lt;/body&gt;)
                    </label>
                    <textarea name="footer_scripts" rows="6" class="w-full px-4 py-3 text-tr-success border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all font-mono text-sm bg-tr-navy" placeholder="<script>&#10;  // Your custom scripts here&#10;</script>">{{ old('footer_scripts', $settings->footer_scripts) }}</textarea>
                    <p class="mt-2 text-sm text-tr-muted">
                        <i class="fas fa-exclamation-triangle text-tr-warning mr-1"></i>สำหรับผู้ใช้ที่มีความรู้เกี่ยวกับ HTML/JavaScript เท่านั้น
                    </p>
                </div>
            </div>
        </div>

        {{-- Tab: Mobile App --}}
        <div x-show="activeTab === 'mobile-app'" x-transition class="p-6 md:p-8 tr-card">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-mobile-alt text-tr-gold-ink text-xl"></i>
                </div>
                ดาวน์โหลด Mobile App (TP Ultra)
            </h2>

            <div class="grid grid-cols-1 gap-6">
                {{-- Enable App Download Section --}}
                <div class="p-6 border-tr-info tr-card">
                    <div class="flex items-center justify-between">
                        <div class="flex-1">
                            <h3 class="font-bold text-tr-ink text-lg">แสดง Section ดาวน์โหลดแอป</h3>
                            <p class="text-sm text-tr-muted mt-1">แสดง section สำหรับดาวน์โหลดแอปในหน้า Home</p>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="app_download_enabled" value="1" {{ old('app_download_enabled', $settings->app_download_enabled ?? true) ? 'checked' : '' }} class="sr-only peer">
                            <div class="w-14 h-8 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-6 peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-1 after:left-1 after:bg-white after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all bg-tr-border"></div>
                        </label>
                    </div>
                </div>

                {{-- App Info --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    {{-- App Name --}}
                    <div>
                        <label class="block text-sm font-bold text-tr-ink mb-2">
                            ชื่อแอป
                        </label>
                        <input type="text" name="app_name" value="{{ old('app_name', $settings->app_name ?? 'TP Ultra') }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="TP Ultra">
                    </div>

                    {{-- App Icon --}}
                    <div>
                        <label class="block text-sm font-bold text-tr-ink mb-2">
                            ไอคอนแอป
                        </label>
                        <div class="relative group">
                            <div class="w-full h-32 rounded-xl flex items-center justify-center overflow-hidden border-2 border-dashed border-tr-border group-hover:border-tr-info transition-all bg-tr-info-soft">
                                <img :src="appIconPreview || '{{ $settings->app_icon ? asset('storage/' . $settings->app_icon) : asset('images/brand/android-chrome-512.png') }}'" alt="App Icon" class="max-w-full max-h-full object-contain w-24 h-24 rounded-xl">
                            </div>
                            <label for="app-icon-upload" class="mt-3 block w-full px-4 py-2 font-bold rounded-xl transition-all duration-300 cursor-pointer text-center text-sm bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-upload mr-2"></i>อัพโหลดไอคอน
                            </label>
                            <input type="file" id="app-icon-upload" name="app_icon" accept="image/jpeg,image/png,image/gif,image/webp" class="hidden" @change="handleImageChange($event, 'appIcon')">

                            @if($settings->app_icon ?? false)
                                <button type="button" @click="deleteLogo('app_icon')" class="mt-2 w-full px-4 py-2 hover:opacity-90 text-white font-semibold rounded-lg transition-all text-sm bg-tr-danger-fill">
                                    <i class="fas fa-trash mr-2"></i>ลบไอคอน
                                </button>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- App Description --}}
                <div>
                    <label class="block text-sm font-bold text-tr-ink mb-2">
                        คำอธิบายแอป
                    </label>
                    <textarea name="app_description" rows="3" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="แอปพลิเคชั่น TP Ultra สำหรับจัดการธุรกิจ Affiliate ทุกที่ทุกเวลา">{{ old('app_description', $settings->app_description ?? '') }}</textarea>
                </div>

                {{-- Download Links Section --}}
                <div class="border-t border-tr-border pt-6">
                    <h3 class="text-xl font-bold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-download text-tr-info"></i>
                        ลิงก์ดาวน์โหลด
                    </h3>

                    <div class="space-y-6">
                        {{-- APK Direct Download --}}
                        <div class="p-6 border-tr-info tr-card">
                            <div class="flex items-center justify-between mb-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <i class="fab fa-android text-tr-gold-ink text-xl"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-tr-ink">APK โดยตรง</h4>
                                        <p class="text-sm text-tr-muted">ดาวน์โหลดไฟล์ APK ติดตั้งเอง</p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="app_apk_enabled" value="1" {{ old('app_apk_enabled', $settings->app_apk_enabled ?? true) ? 'checked' : '' }} class="sr-only peer">
                                    <div class="w-11 h-6 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-info-fill bg-tr-sunken"></div>
                                </label>
                            </div>
                            <input type="url" name="app_apk_url" value="{{ old('app_apk_url', $settings->app_apk_url ?? '') }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="https://example.com/app.apk">
                            <p class="mt-2 text-sm text-tr-muted">
                                <i class="fas fa-info-circle mr-1"></i>ใส่ลิงก์ดาวน์โหลดไฟล์ APK โดยตรง
                            </p>
                        </div>

                        {{-- Google Play Store --}}
                        <div class="p-6 border-tr-success tr-card">
                            <div class="flex items-center justify-between mb-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <i class="fab fa-google-play text-tr-gold-ink text-xl"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-tr-ink">Google Play Store</h4>
                                        <p class="text-sm text-tr-muted">ดาวน์โหลดจาก Play Store</p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="app_playstore_enabled" value="1" {{ old('app_playstore_enabled', $settings->app_playstore_enabled ?? false) ? 'checked' : '' }} class="sr-only peer">
                                    <div class="w-11 h-6 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-success-fill bg-tr-sunken"></div>
                                </label>
                            </div>
                            <input type="url" name="app_playstore_url" value="{{ old('app_playstore_url', $settings->app_playstore_url ?? '') }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line text-tr-ink transition-all bg-tr-surface" placeholder="https://play.google.com/store/apps/details?id=com.yourapp">
                            <p class="mt-2 text-sm text-tr-muted">
                                <i class="fas fa-info-circle mr-1"></i>ลิงก์แอปบน Google Play Store (ถ้ายังไม่มี ให้ปิดสวิตช์ จะแสดงเป็น "เร็วๆ นี้")
                            </p>
                        </div>

                        {{-- Apple App Store --}}
                        <div class="p-6 tr-card">
                            <div class="flex items-center justify-between mb-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <i class="fab fa-apple text-tr-gold-ink text-xl"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-tr-ink">App Store (iOS)</h4>
                                        <p class="text-sm text-tr-muted">ดาวน์โหลดจาก App Store</p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="app_appstore_enabled" value="1" {{ old('app_appstore_enabled', $settings->app_appstore_enabled ?? false) ? 'checked' : '' }} class="sr-only peer">
                                    <div class="w-11 h-6 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-field bg-tr-sunken"></div>
                                </label>
                            </div>
                            <input type="url" name="app_appstore_url" value="{{ old('app_appstore_url', $settings->app_appstore_url ?? '') }}" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:ring-4 focus:ring-tr-border focus:border-tr-field text-tr-ink transition-all bg-tr-surface" placeholder="https://apps.apple.com/app/your-app/id123456789">
                            <p class="mt-2 text-sm text-tr-muted">
                                <i class="fas fa-info-circle mr-1"></i>ลิงก์แอปบน Apple App Store (ถ้ายังไม่มี ให้ปิดสวิตช์ จะแสดงเป็น "เร็วๆ นี้")
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Preview Section --}}
                <div class="border-t border-tr-border pt-6">
                    <div class="rounded-xl p-6 border-2 border-tr-info bg-tr-info-soft">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-eye text-tr-info text-xl mt-1"></i>
                            <div>
                                <h4 class="font-bold text-tr-info mb-2">ดูตัวอย่างหน้าแรก</h4>
                                <p class="text-sm text-tr-info mb-3">
                                    หลังจากบันทึกแล้ว คุณสามารถดู Section ดาวน์โหลดแอปได้ที่หน้าแรกของเว็บไซต์
                                </p>
                                <a href="{{ url('/') }}" target="_blank" class="inline-flex items-center gap-2 px-4 py-2 hover:bg-tr-primary-hover font-semibold rounded-lg transition-all bg-tr-primary text-tr-on-primary">
                                    <i class="fas fa-external-link-alt"></i>
                                    เปิดหน้าแรก
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Static Save Button (Mobile) --}}
        <div class="mt-8 lg:hidden">
            <button type="submit" class="w-full px-8 py-4 font-bold text-lg rounded-xl hover:shadow-3xl transform transition-all duration-300 flex items-center justify-center gap-3 bg-tr-primary text-tr-on-primary">
                <i class="fas fa-save text-2xl"></i>
                <span>บันทึกการตั้งค่า</span>
            </button>
        </div>
    </form>

    {{-- Floating Save Button (Desktop) --}}
    <div x-show="formChanged" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0" class="hidden lg:block fixed bottom-6 left-1/2 transform -translate-x-1/2 z-50" style="display: none;">
        <div class="rounded-full p-2 flex items-center gap-4 border-2 border-tr-gold-line tr-card">
            <button type="button" @click="$refs.settingsForm.submit()" class="px-8 py-4 font-bold text-lg rounded-full hover:shadow-3xl transform transition-all duration-300 flex items-center gap-3 bg-tr-primary text-tr-on-primary">
                <i class="fas fa-save text-2xl"></i>
                <span>บันทึกการตั้งค่า</span>
            </button>
            <button type="button" @click="formChanged = false; window.location.reload()" class="px-6 py-4 hover:bg-tr-sunken text-tr-ink font-semibold rounded-full transition-all bg-tr-sunken">
                <i class="fas fa-times mr-2"></i>ยกเลิก
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
function siteSettingsManager() {
    return {
        activeTab: 'general',
        formChanged: false,
        logoPreview: null,
        logoDarkPreview: null,
        faviconPreview: null,
        appIconPreview: null,

        /**
         * จัดการการเปลี่ยนรูปภาพและแสดง Preview
         */
        handleImageChange(event, type) {
            const file = event.target.files[0];
            if (!file) return;

            // ตรวจสอบประเภทไฟล์
            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml', 'image/x-icon'];
            if (!allowedTypes.includes(file.type)) {
                alert('กรุณาเลือกไฟล์รูปภาพที่รองรับเท่านั้น (JPG, PNG, GIF, WebP, SVG, ICO)');
                event.target.value = '';
                return;
            }

            // ตรวจสอบขนาดไฟล์
            const maxSize = type === 'favicon' ? 1024 * 1024 : 2 * 1024 * 1024; // 1MB for favicon, 2MB for logos
            if (file.size > maxSize) {
                const maxSizeMB = maxSize / (1024 * 1024);
                alert(`ขนาดไฟล์ต้องไม่เกิน ${maxSizeMB}MB`);
                event.target.value = '';
                return;
            }

            // แสดง Preview
            const reader = new FileReader();
            reader.onload = (e) => {
                if (type === 'logo') {
                    this.logoPreview = e.target.result;
                } else if (type === 'logoDark') {
                    this.logoDarkPreview = e.target.result;
                } else if (type === 'favicon') {
                    this.faviconPreview = e.target.result;
                } else if (type === 'appIcon') {
                    this.appIconPreview = e.target.result;
                }
                this.formChanged = true;
            };
            reader.readAsDataURL(file);
        },

        /**
         * ลบโลโก้/Favicon
         */
        deleteLogo(type) {
            if (!confirm('คุณแน่ใจหรือไม่ที่จะลบรูปภาพนี้?')) {
                return;
            }

            // สร้าง form สำหรับส่งคำขอลบ
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '{{ route("admin.site-settings.logo.delete") }}';

            // CSRF Token
            const csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = '_token';
            csrfInput.value = '{{ csrf_token() }}';
            form.appendChild(csrfInput);

            // Method DELETE
            const methodInput = document.createElement('input');
            methodInput.type = 'hidden';
            methodInput.name = '_method';
            methodInput.value = 'DELETE';
            form.appendChild(methodInput);

            // Type
            const typeInput = document.createElement('input');
            typeInput.type = 'hidden';
            typeInput.name = 'type';
            typeInput.value = type;
            form.appendChild(typeInput);

            // Submit form
            document.body.appendChild(form);
            form.submit();
        }
    };
}
</script>
@endpush
@endsection
