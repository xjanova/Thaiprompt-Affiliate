@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าระบบดูดวง')

@section('content')
<div x-data="fortuneSettings()" x-init="initTabs()">
<x-royal.page-header title="ตั้งค่าระบบดูดวง" icon="fa-gear" sub="AI บริการทำนาย การมีส่วนร่วม เสียง แพลตฟอร์ม และการชำระเงิน">
        <a href="{{ route('admin.fortune.playground') }}" class="tr-btn"><i class="fas fa-gamepad" aria-hidden="true"></i> AI Playground</a>
        <a href="{{ route('admin.fortune.readings.index') }}" class="tr-btn"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> ประวัติการทำนาย</a>
        <a href="{{ route('admin.fortune.billing.index') }}" class="tr-btn"><i class="fas fa-credit-card" aria-hidden="true"></i> การเงิน</a>
    </x-royal.page-header>

    <div class="space-y-4 md:space-y-5">

    {{-- ===== Facebook App Review Guide ===== --}}
    <div class="tr-card p-5" x-data="{ showGuide: false }">
        <div class="flex items-center justify-between cursor-pointer" @click="showGuide = !showGuide">
            <div class="flex items-center gap-3">
                <span class="text-2xl"><i class="fas fa-clipboard-list" aria-hidden="true"></i></span>
                <div>
                    <h3 class="text-lg font-bold text-tr-ink">Facebook App Review Guide</h3>
                    <p class="text-sm text-tr-ink">สถานะ permissions ที่ต้องส่งตรวจสอบ + หน้า Demo สำหรับ reviewer</p>
                </div>
            </div>
            <svg class="w-5 h-5 text-tr-ink transition-transform" :class="showGuide && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
        </div>

        <div x-show="showGuide" x-collapse class="mt-5">
            {{-- Permission Status Cards --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
                <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                    <div class="flex items-center gap-2 mb-2">
                        <span class="text-lg"><i class="fas fa-clipboard-list" aria-hidden="true"></i></span>
                        <span class="text-xs font-mono text-tr-gold">pages_show_list</span>
                    </div>
                    <p class="text-sm text-tr-ink font-semibold">เลือก Page</p>
                    <p class="text-xs text-tr-ink mt-1">แสดงรายการ Pages ที่จัดการ</p>
                    @if($settings->facebook_page_id)
                        <span class="inline-block mt-2 text-xs text-tr-success px-2 py-0.5 rounded bg-tr-success-soft"><i class="fas fa-circle-check" aria-hidden="true"></i> เชื่อมต่อแล้ว</span>
                    @else
                        <span class="inline-block mt-2 text-xs text-tr-warning px-2 py-0.5 rounded bg-tr-warning-soft"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ยังไม่เชื่อมต่อ</span>
                    @endif
                </div>

                <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                    <div class="flex items-center gap-2 mb-2">
                        <span class="text-lg"><i class="fas fa-gear" aria-hidden="true"></i></span>
                        <span class="text-xs font-mono text-tr-gold">pages_manage_metadata</span>
                    </div>
                    <p class="text-sm text-tr-ink font-semibold">ตั้งค่า Messenger</p>
                    <p class="text-xs text-tr-ink mt-1">Get Started, เมนู, ข้อความต้อนรับ</p>
                    <span class="inline-block mt-2 text-xs text-tr-info px-2 py-0.5 rounded bg-tr-info-soft"><i class="fas fa-wrench" aria-hidden="true"></i> ตั้งค่าได้ที่หน้า Page Management</span>
                </div>

                <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                    <div class="flex items-center gap-2 mb-2">
                        <span class="text-lg"><i class="fas fa-comment-dots" aria-hidden="true"></i></span>
                        <span class="text-xs font-mono text-tr-gold">pages_messaging</span>
                    </div>
                    <p class="text-sm text-tr-ink font-semibold">ส่งข้อความดูดวง</p>
                    <p class="text-xs text-tr-ink mt-1">Bot ตอบผลดูดวงผ่าน Messenger</p>
                    @if($settings->is_enabled)
                        <span class="inline-block mt-2 text-xs text-tr-success px-2 py-0.5 rounded bg-tr-success-soft"><i class="fas fa-circle-check" aria-hidden="true"></i> เปิดใช้งาน</span>
                    @else
                        <span class="inline-block mt-2 text-xs text-tr-danger px-2 py-0.5 rounded bg-tr-danger-soft"><i class="fas fa-ban" aria-hidden="true"></i> ปิดอยู่</span>
                    @endif
                </div>

                <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                    <div class="flex items-center gap-2 mb-2">
                        <span class="text-lg"><i class="fas fa-comment-dots" aria-hidden="true"></i></span>
                        <span class="text-xs font-mono text-tr-gold">pages_read_engagement</span>
                    </div>
                    {{-- ⚠️ (2026-08-29) ป้ายเดิมเขียนว่า "ตอบคอมเม้นต์" เฉย ๆ ทำให้เข้าใจผิดว่า
                         สวิตช์นี้คุมแค่การพิมพ์ตอบใต้โพส — จริง ๆ มันคุม DM ด้วย (ดูกล่องอธิบายในแท็บ engagement) --}}
                    <p class="text-sm text-tr-ink font-semibold">ทักลูกค้าจากคอมเม้นต์/ไลก์</p>
                    <p class="text-xs text-tr-ink mt-1">สวิตช์แม่ — คุมทั้งตอบใต้โพส <strong class="text-tr-ink">และ DM</strong></p>
                    @if($settings->comment_engagement_enabled)
                        <span class="inline-block mt-2 text-xs text-tr-success px-2 py-0.5 rounded bg-tr-success-soft"><i class="fas fa-circle-check" aria-hidden="true"></i> เปิดใช้งาน</span>
                    @else
                        <span class="inline-block mt-2 text-xs text-tr-warning px-2 py-0.5 rounded bg-tr-warning-soft"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ปิดอยู่</span>
                    @endif
                </div>
            </div>

            {{-- Action Buttons --}}
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('facebook-app-review-demo') }}"
                   target="_blank"
                   class="tr-btn">
                    <i class="fas fa-globe" aria-hidden="true"></i> เปิดหน้า Demo สำหรับ Facebook Reviewer
                </a>
                <a href="https://developers.facebook.com/apps/664172615253513/app-review/submissions/"
                   target="_blank"
                   class="tr-btn">
                    <i class="fas fa-file-pen" aria-hidden="true"></i> ไปหน้า Facebook App Review
                </a>
                @if(Route::has('admin.fortune.channels.facebook-page-management'))
                <a href="{{ route('admin.fortune.channels.facebook-page-management') }}"
                   class="tr-btn">
                    <i class="fas fa-gear" aria-hidden="true"></i> จัดการ Facebook Page
                </a>
                @endif
            </div>

            {{-- Video Recording Guide --}}
            <div class="mt-5 rounded-lg p-4 border border-tr-border bg-tr-surface">
                <h4 class="text-sm font-bold text-tr-ink mb-3"><i class="fas fa-video" aria-hidden="true"></i> คู่มือบันทึกวิดีโอสำหรับ App Review</h4>
                <div class="space-y-2 text-xs text-tr-ink">
                    <p><strong class="text-tr-gold">Video 1 — pages_show_list:</strong> เปิดหน้า Settings → แสดง Page ID ที่เชื่อมต่อ → ไปหน้า Page Management → แสดงรายการ Pages</p>
                    <p><strong class="text-tr-gold">Video 2 — pages_manage_metadata:</strong> เปิดหน้า Page Management → กด Setup Messenger Profile → แสดง Get Started Button + Persistent Menu</p>
                    <p><strong class="text-tr-gold">Video 3 — pages_messaging:</strong> เปิด Messenger → ส่ง "ดูดวง" → Bot ถามวันเกิด → เลือกวัน → ได้ผลดูดวง</p>
                    <p><strong class="text-tr-gold">Video 4 — pages_read_engagement:</strong> เปิด Facebook Page → คอมเม้นต์โพสต์ → Bot ตอบคอมเม้นต์ + ส่ง DM → แสดง engagement stats</p>
                </div>
            </div>
        </div>
    </div>

    {{-- 🆕 (2026-05-13) Tab Navigation — จัดกลุ่มที่เชื่อมโยงกันให้อยู่ tab เดียวกัน --}}
    <div class="tr-card sticky top-16 z-20">
        <div class="tr-tabs px-2" role="tablist">
            <button type="button" role="tab" @click="switchTab('ai')" class="tr-tab" :class="{ 'is-active': activeTab === 'ai' }" :aria-selected="activeTab === 'ai'"><i class="fas fa-robot" aria-hidden="true"></i> <span>AI Models</span></button>
            <button type="button" role="tab" @click="switchTab('service')" class="tr-tab" :class="{ 'is-active': activeTab === 'service' }" :aria-selected="activeTab === 'service'"><i class="fas fa-hat-wizard" aria-hidden="true"></i> <span>Fortune Service</span></button>
            <button type="button" role="tab" @click="switchTab('engagement')" class="tr-tab" :class="{ 'is-active': activeTab === 'engagement' }" :aria-selected="activeTab === 'engagement'"><i class="fas fa-comment-dots" aria-hidden="true"></i> <span>Engagement</span></button>
            <button type="button" role="tab" @click="switchTab('tts')" class="tr-tab" :class="{ 'is-active': activeTab === 'tts' }" :aria-selected="activeTab === 'tts'"><i class="fas fa-microphone" aria-hidden="true"></i> <span>TTS / Voice</span></button>
            <button type="button" role="tab" @click="switchTab('platform')" class="tr-tab" :class="{ 'is-active': activeTab === 'platform' }" :aria-selected="activeTab === 'platform'"><i class="fas fa-gear" aria-hidden="true"></i> <span>Platform & Payment</span></button>
        </div>
        <div class="px-4 py-2 text-xs text-tr-muted">
            <span x-show="activeTab === 'ai'"><i class="fas fa-robot" aria-hidden="true"></i> <strong>AI Models</strong> — AI Provider · AI Chat · Sensitive AI · Bill Psychology · Celtic Premium · ตรวจเช็คระบบ AI</span>
            <span x-show="activeTab === 'service'"><i class="fas fa-hat-wizard" aria-hidden="true"></i> <strong>Fortune Service</strong> — คำทำนาย Freemium · สมัครสมาชิก · เทมเพลตคำทำนาย · Affiliate · พื้นฐาน</span>
            <span x-show="activeTab === 'engagement'"><i class="fas fa-comment-dots" aria-hidden="true"></i> <strong>Engagement</strong> — ตอบคอมเม้นต์ · Satisfaction · เชิญกลุ่ม FB · กรองสแปม</span>
            <span x-show="activeTab === 'tts'"><i class="fas fa-microphone" aria-hidden="true"></i> <strong>TTS / Voice</strong> — เสียงสรุปคำทำนาย · Voice Library</span>
            <span x-show="activeTab === 'platform'"><i class="fas fa-gear" aria-hidden="true"></i> <strong>Platform & Payment</strong> — Facebook setup · Stripe · สถานะระบบ</span>
        </div>
    </div>

    <form id="fortuneSettingsForm" action="{{ route('admin.fortune.settings.update') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        {{-- Status Card --}}
        <div class="tr-card p-5 mb-6 border-l-4 border-l-tr-gold-line" data-fortune-tab="platform">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-xl font-bold mb-2 text-tr-ink"><i class="fas fa-power-off text-tr-gold-ink" aria-hidden="true"></i> สถานะระบบ</h3>
                    <p class="text-tr-muted">
                        @if($settings->is_enabled)
                            <i class="fas fa-circle-check" aria-hidden="true"></i> เปิดใช้งาน - พร้อมรับคำขอดูดวง
                        @else
                            <i class="fas fa-ban" aria-hidden="true"></i> ปิดใช้งาน - ระบบไม่ตอบสนองคำขอ
                        @endif
                    </p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" name="is_enabled" value="1" 
                           {{ $settings->is_enabled ? 'checked' : '' }}
                           class="sr-only peer">
                    <div class="w-14 h-7 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-0.5 after:left-[4px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all peer-checked:bg-tr-success-fill bg-tr-field"></div>
                </label>
            </div>
        </div>

        {{-- 🔍 AI Diagnostic Panel --}}
        <div class="tr-card p-6 mb-6" x-data="aiDiagnostic()" data-fortune-tab="ai">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink">
                    <i class="fas fa-magnifying-glass" aria-hidden="true"></i> ตรวจเช็คระบบ AI
                </h3>
                <button type="button" @click="runDiagnose()"
                        :disabled="loading"
                        class="px-4 py-2 hover:bg-tr-primary-hover rounded-lg transition flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                    <span x-show="loading" class="animate-spin"><i class="fas fa-hourglass-half" aria-hidden="true"></i></span>
                    <span x-show="!loading"><i class="fas fa-magnifying-glass" aria-hidden="true"></i></span>
                    <span x-text="loading ? 'กำลังตรวจสอบ...' : 'ตรวจเช็คทั้งหมด'"></span>
                </button>
            </div>

            {{-- สถานะรวม --}}
            <div x-show="result" x-transition class="mb-4">
                <div class="p-4 rounded-lg border-2"
                     :class="{
                        'border-tr-success bg-tr-success-soft': result?.overall === 'ok',
                        'border-tr-warning bg-tr-warning-soft': result?.overall === 'warning',
                        'border-tr-danger bg-tr-danger-soft': result?.overall === 'error'
                     }">
                    <div class="flex items-center gap-3 mb-2">
                        <span class="text-2xl"><i class="fas" aria-hidden="true" :class="result?.overall === 'ok' ? 'fa-circle-check text-tr-success' : (result?.overall === 'warning' ? 'fa-triangle-exclamation text-tr-warning' : 'fa-circle-xmark text-tr-danger')"></i></span>
                        <span class="text-lg font-bold"
                              :class="{
                                'text-tr-success': result?.overall === 'ok',
                                'text-tr-warning': result?.overall === 'warning',
                                'text-tr-danger': result?.overall === 'error'
                              }"
                              x-text="result?.overall === 'ok' ? 'ระบบพร้อมใช้งาน' : (result?.overall === 'warning' ? 'มีคำเตือน' : 'มีปัญหา - ต้องแก้ไข')">
                        </span>
                    </div>
                    <p class="text-xs text-tr-muted" x-text="'ตรวจเมื่อ: ' + (result?.timestamp || '')"></p>
                </div>
            </div>

            {{-- รายการตรวจเช็ค --}}
            <div x-show="result?.checks" x-transition class="space-y-3">
                <template x-for="(check, key) in result?.checks" :key="key">
                    <div class="flex items-start gap-3 p-3 rounded-lg"
                         :class="{
                            'bg-tr-success-soft': check.status === 'ok',
                            'bg-tr-warning-soft': check.status === 'warning',
                            'bg-tr-danger-soft': check.status === 'error'
                         }">
                        <span class="text-lg flex-shrink-0 mt-0.5"
                              ><i class="fas" aria-hidden="true" :class="check.status === 'ok' ? 'fa-circle-check text-tr-success' : (check.status === 'warning' ? 'fa-triangle-exclamation text-tr-warning' : 'fa-circle-xmark text-tr-danger')"></i></span>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-sm text-tr-ink" x-text="check.label"></span>
                                <span class="px-2 py-0.5 rounded-full text-xs font-medium"
                                      :class="{
                                        'text-tr-success bg-tr-success-soft': check.status === 'ok',
                                        'text-tr-warning bg-tr-warning-soft': check.status === 'warning',
                                        'text-tr-danger bg-tr-danger-soft': check.status === 'error'
                                      }"
                                      x-text="check.status === 'ok' ? 'ผ่าน' : (check.status === 'warning' ? 'คำเตือน' : 'ไม่ผ่าน')">
                                </span>
                            </div>
                            <p class="text-sm text-tr-muted mt-1" x-text="check.message"></p>

                            {{-- แสดงคำแนะนำการแก้ไข --}}
                            <div x-show="check.fix" class="mt-2 p-2 border border-tr-warning rounded text-xs text-tr-warning bg-tr-warning-soft">
                                <span class="font-semibold">วิธีแก้ไข:</span>
                                <span x-text="check.fix"></span>
                            </div>

                            {{-- ปุ่มแก้ไขฐานข้อมูล --}}
                            <div x-show="check.has_pending_migrations" class="mt-2">
                                <button type="button" @click="fixDatabase()"
                                        :disabled="fixingDb"
                                        class="px-3 py-1.5 hover:opacity-90 text-white text-xs rounded-lg transition flex items-center gap-1.5 bg-tr-warning-fill">
                                    <span x-show="fixingDb" class="animate-spin"><i class="fas fa-hourglass-half" aria-hidden="true"></i></span>
                                    <span x-show="!fixingDb"><i class="fas fa-wrench" aria-hidden="true"></i></span>
                                    <span x-text="fixingDb ? 'กำลังแก้ไข...' : 'แก้ไขฐานข้อมูล (รัน Migration)'"></span>
                                </button>
                            </div>

                            {{-- แสดง preview ถ้ามี (ตัวอย่างคำตอบ AI) --}}
                            <div x-show="check.preview" class="mt-2 p-2 rounded text-xs text-tr-ink max-h-20 overflow-y-auto bg-tr-sunken">
                                <span class="font-medium">ตัวอย่างคำตอบ:</span>
                                <span x-text="check.preview"></span>
                            </div>

                            {{-- แสดง details ถ้ามี --}}
                            <div x-show="check.details && Object.keys(check.details).length > 0"
                                 class="mt-2">
                                <button type="button" @click="check._showDetails = !check._showDetails"
                                        class="text-xs text-tr-info hover:underline">
                                    <span x-text="check._showDetails ? 'ซ่อนรายละเอียด' : 'ดูรายละเอียด'"></span>
                                </button>
                                <div x-show="check._showDetails" x-transition
                                     class="mt-1 p-2 rounded text-xs font-mono text-tr-ink bg-tr-sunken">
                                    <template x-for="(val, dKey) in check.details" :key="dKey">
                                        <div class="flex gap-2">
                                            <span class="text-tr-muted" x-text="dKey + ':'"></span>
                                            <span x-text="typeof val === 'object' ? JSON.stringify(val) : String(val)"></span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            {{-- ผลลัพธ์การแก้ไข DB --}}
            <div x-show="dbFixResult" x-transition class="mt-4 p-3 rounded-lg border"
                 :class="dbFixResult?.success ? 'border-tr-success bg-tr-success-soft' : 'border-tr-danger bg-tr-danger-soft'">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fas" aria-hidden="true" :class="dbFixResult?.success ? 'fa-circle-check text-tr-success' : 'fa-circle-xmark text-tr-danger'"></i>
                    <span class="font-semibold text-sm" x-text="dbFixResult?.message"></span>
                </div>
                <div x-show="dbFixResult?.output" class="mt-1 p-2 rounded text-xs font-mono text-tr-ink max-h-32 overflow-y-auto whitespace-pre-wrap bg-tr-sunken" x-text="dbFixResult?.output"></div>
            </div>

            {{-- ข้อความเริ่มต้น --}}
            <div x-show="!result && !loading" class="text-center py-8 text-tr-muted">
                <span class="text-4xl mb-2 block"><i class="fas fa-magnifying-glass" aria-hidden="true"></i></span>
                <p>กดปุ่ม "ตรวจเช็คทั้งหมด" เพื่อตรวจสอบสถานะการเชื่อมต่อ AI, Facebook และฐานข้อมูล</p>
            </div>
        </div>

        {{-- Facebook Settings --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="platform">
            <h3 class="text-xl font-bold text-tr-ink mb-4">
                <i class="fas fa-book" aria-hidden="true"></i> การตั้งค่า Facebook
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        App ID
                    </label>
                    <input type="text" name="facebook_app_id" 
                           value="{{ old('facebook_app_id', $settings->facebook_app_id) }}"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                           placeholder="1234567890123456">
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        App Secret
                    </label>
                    <input type="password" name="facebook_app_secret" 
                           value="{{ old('facebook_app_secret', $settings->facebook_app_secret) }}"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                           placeholder="••••••••••••••••">
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        Page ID
                    </label>
                    <input type="text" name="facebook_page_id" 
                           value="{{ old('facebook_page_id', $settings->facebook_page_id) }}"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                           placeholder="1234567890">
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        Verify Token
                    </label>
                    <input type="text" name="facebook_verify_token" 
                           value="{{ old('facebook_verify_token', $settings->facebook_verify_token) }}"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                           placeholder="your_verify_token_here">
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        Page Access Token
                    </label>
                    <textarea name="facebook_page_token" rows="3"
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                              placeholder="EAAxx...">{{ old('facebook_page_token', $settings->facebook_page_token) }}</textarea>
                </div>
            </div>

            <div class="mt-4 p-4 rounded-lg bg-tr-info-soft">
                <p class="text-sm text-tr-info">
                    <i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>Webhook URL:</strong> <code class="px-2 py-1 rounded bg-tr-surface">{{ url('/webhook/facebook') }}</code>
                </p>
            </div>
        </div>

        {{-- 🎯 (2026-05-13) AI Provider Info Card — Pool-first architecture
             เดิม: section นี้มี toggle/dropdown/key field ที่ "งง" — user ตั้ง openai แต่ระบบใช้ gemini
                  เพราะ logic เก่าตรวจ use_global_ai_settings → vote จาก global key (Gemini ก่อน)
             ใหม่: ไม่ต้องตั้ง provider/model/key ในหน้านี้ — Pool เป็น single source of truth
                  จัดที่ /admin/ai-api-keys แห่งเดียว: เพิ่ม/ลบ key พร้อม purpose
                  ระบบเลือก key ตาม purpose (prediction_deep / prediction_celtic / chat / sensitive)
                  และเลือก provider เองจาก Pool — admin ไม่ต้องตั้งซ้ำ --}}
        <div class="border-2 border-tr-info rounded-xl p-6 mb-6 bg-tr-info-soft" data-fortune-tab="ai">
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div class="flex-1 min-w-0">
                    <h3 class="text-xl font-bold text-tr-ink mb-2 flex items-center gap-2">
                        <i class="fas fa-robot" aria-hidden="true"></i> AI Provider — ควบคุมจาก Pool
                    </h3>
                    <p class="text-sm text-tr-ink mb-3">
                        ระบบ Fortune ใช้ <strong>AI API Key Pool</strong> เป็นแหล่งเดียวในการเลือก provider/model/key —
                        ไม่ต้องตั้งค่าซ้ำในหน้านี้.
                        Pool เลือก key ที่ <strong>priority สูง + load น้อย</strong> โดยอัตโนมัติ
                        ตาม <strong>purpose</strong> ที่ admin มาร์คไว้:
                    </p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs mb-3">
                        <div class="rounded-lg px-3 py-2 border border-tr-border bg-tr-sunken">
                            <div class="font-semibold text-tr-info"><i class="fas fa-comment-dots" aria-hidden="true"></i> chat</div>
                            <div class="text-tr-muted">แชทกับลูกค้า (สนทนาทั่วไป)</div>
                        </div>
                        <div class="rounded-lg px-3 py-2 border border-tr-border bg-tr-sunken">
                            <div class="font-semibold text-tr-info"><i class="fas fa-star" aria-hidden="true"></i> prediction_deep</div>
                            <div class="text-tr-muted">ทำนาย Deep 39฿ (เน้น speed)</div>
                        </div>
                        <div class="rounded-lg px-3 py-2 border border-tr-border bg-tr-sunken">
                            <div class="font-semibold text-tr-gold-ink"><i class="fas fa-gem" aria-hidden="true"></i> prediction_celtic</div>
                            <div class="text-tr-muted">ทำนาย Celtic 99฿ (เน้นคุณภาพ)</div>
                        </div>
                        <div class="rounded-lg px-3 py-2 border border-tr-border bg-tr-sunken">
                            <div class="font-semibold text-tr-danger"><i class="fas fa-star" aria-hidden="true"></i> sensitive</div>
                            <div class="text-tr-muted">Pro Session (Bill + Celtic Premium)</div>
                        </div>
                        <div class="rounded-lg px-3 py-2 border border-tr-border bg-tr-sunken">
                            <div class="font-semibold text-tr-success"><i class="fas fa-gift" aria-hidden="true"></i> free_card</div>
                            <div class="text-tr-muted">ทำนายฟรี 1 ใบ (หลัง DM)</div>
                        </div>
                        <div class="rounded-lg px-3 py-2 border border-tr-border bg-tr-sunken">
                            <div class="font-semibold text-tr-ink"><i class="fas fa-gear" aria-hidden="true"></i> any</div>
                            <div class="text-tr-muted">ใช้ได้ทุก purpose (default fallback)</div>
                        </div>
                    </div>
                    <p class="text-xs text-tr-warning mb-3 leading-relaxed">
                        <i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>Fallback hierarchy</strong>: ถ้า admin มาร์ค key 'prediction_celtic' → จะใช้ก่อน,
                        ถ้าไม่มี → ใช้ 'prediction' → ใช้ 'any' → fallback ไป legacy settings
                        (เพื่อกันบิลเก่า)
                    </p>
                </div>
                <div class="flex flex-col gap-2">
                    <a href="{{ route('admin.ai-api-keys.index') }}"
                       class="inline-flex items-center gap-2 px-5 py-3 text-sm font-bold rounded-lg transition whitespace-nowrap bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-key" aria-hidden="true"></i> จัดการ Pool
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </a>
                    @if(Route::has('admin.fortune.playground'))
                    <a href="{{ route('admin.fortune.playground') }}"
                       class="inline-flex items-center gap-2 px-5 py-2 hover:bg-tr-raised text-tr-gold-ink text-xs font-semibold rounded-lg transition whitespace-nowrap bg-tr-raised">
                        <i class="fas fa-gamepad" aria-hidden="true"></i> ทดสอบ Playground
                    </a>
                    @endif
                    @if(Route::has('admin.ai-api-keys.usage-dashboard'))
                    <a href="{{ route('admin.ai-api-keys.usage-dashboard') }}"
                       class="inline-flex items-center gap-2 px-5 py-2 hover:bg-tr-warning-soft text-tr-warning text-xs font-semibold rounded-lg transition whitespace-nowrap bg-tr-warning-soft">
                        <i class="fas fa-chart-column" aria-hidden="true"></i> ดู Usage Dashboard
                    </a>
                    @endif
                </div>
            </div>

            {{-- 🎯 Strict provider mode — เก็บไว้สำหรับ admin ที่ต้องการ lock provider
                 logic: ถ้าเปิด → ระบบใช้ provider ของ Pool first key เท่านั้น ไม่ fallback ไป provider อื่น
                 (กัน Pool คนละ provider ผสม → คำทำนายต่าง provider ต่าง tone) --}}
            <div class="mt-4 pt-4 border-t border-tr-info">
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="hidden" name="prediction_strict_provider" value="0">
                    <input type="checkbox" name="prediction_strict_provider" value="1"
                           {{ old('prediction_strict_provider', $settings->prediction_strict_provider ?? false) ? 'checked' : '' }}
                           class="mt-1 w-5 h-5 rounded text-tr-gold-ink focus:ring-tr-gold-line focus:ring-2">
                    <div class="flex-1">
                        <p class="font-semibold text-tr-ink text-sm">
                            <i class="fas fa-bullseye" aria-hidden="true"></i> Lock Provider — ใช้แค่ provider ของ key แรกใน Pool (ไม่ fallback ไป provider อื่น)
                        </p>
                        <p class="text-xs text-tr-muted mt-1 leading-relaxed">
                            <b>เปิด</b> = ถ้า Pool first key เป็น OpenAI → ใช้แค่ OpenAI keys, fail แล้ว fail ไม่สลับไป Gemini/Groq.<br>
                            <b>ปิด (default)</b> = fallback ทุก provider ใน Pool — ลูกค้าได้คำทำนายแน่นอน แม้ provider แรกพัง
                        </p>
                    </div>
                </label>
            </div>

            {{-- ✅ Hidden — backward compat: เก็บค่าเดิมใน DB ไว้
                 use_global_ai_settings=false (ใช้ค่าจาก Pool, ไม่ vote global)
                 ai_provider/ai_model/ai_api_key — เก็บค่าเดิมไว้ใน DB ถ้ามี (legacy fallback) --}}
            <input type="hidden" name="use_global_ai_settings" value="0">
        </div>

        {{-- (2026-05-13) Legacy AI Settings card — ถูกแทนด้วย Pool-first info card ด้านบน --}}

        {{-- AI Chat ทั่วไป (สนทนาอัจฉริยะ) --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="ai"
             x-data="{ enableAiChat: {{ old('enable_ai_chat', $settings->enable_ai_chat ?? true) ? 'true' : 'false' }} }">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink">
                    <i class="fas fa-comment-dots" aria-hidden="true"></i> AI Chat ทั่วไป (สนทนาอัจฉริยะ)
                </h3>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="hidden" name="enable_ai_chat" value="0">
                    <input type="checkbox" name="enable_ai_chat" value="1"
                           {{ old('enable_ai_chat', $settings->enable_ai_chat ?? true) ? 'checked' : '' }}
                           class="sr-only peer"
                           x-model="enableAiChat">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-success-fill bg-tr-field"></div>
                </label>
            </div>
            <p class="text-sm text-tr-muted mb-4">
                เมื่อเปิดใช้งาน ข้อความที่ไม่ตรงกับคำสั่งดูดวงจะถูกส่งให้ AI ตอบแบบสนทนาทั่วไป แทนที่จะถามว่า "จะให้ดูดวงไหม" ทุกครั้ง
            </p>

            <div x-show="enableAiChat" x-transition class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {{-- Chat AI Provider --}}
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            Chat AI Provider
                        </label>
                        <select name="chat_ai_provider"
                                class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <option value="gemini" {{ old('chat_ai_provider', $settings->chat_ai_provider ?? 'gemini') === 'gemini' ? 'selected' : '' }}>Gemini (Google) - แนะนำ ฟรี</option>
                            <option value="typhoon" {{ old('chat_ai_provider', $settings->chat_ai_provider ?? '') === 'typhoon' ? 'selected' : '' }}>Typhoon (SCB 10X) - ภาษาไทยดีสุด</option>
                            <option value="groq" {{ old('chat_ai_provider', $settings->chat_ai_provider ?? '') === 'groq' ? 'selected' : '' }}>Groq - เร็วที่สุด ฟรี</option>
                            <option value="deepseek" {{ old('chat_ai_provider', $settings->chat_ai_provider ?? '') === 'deepseek' ? 'selected' : '' }}>DeepSeek - ราคาถูก</option>
                            <option value="grok" {{ old('chat_ai_provider', $settings->chat_ai_provider ?? '') === 'grok' ? 'selected' : '' }}>Grok (xAI)</option>
                            <option value="qwen" {{ old('chat_ai_provider', $settings->chat_ai_provider ?? '') === 'qwen' ? 'selected' : '' }}>Qwen (Alibaba)</option>
                            <option value="openrouter" {{ old('chat_ai_provider', $settings->chat_ai_provider ?? '') === 'openrouter' ? 'selected' : '' }}>OpenRouter</option>
                        </select>
                    </div>

                    {{-- Chat AI Model --}}
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            Chat AI Model
                        </label>
                        <input type="text" name="chat_ai_model"
                               value="{{ old('chat_ai_model', $settings->chat_ai_model ?? 'gemini-2.0-flash') }}"
                               placeholder="gemini-2.0-flash"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    </div>
                </div>

                {{-- Chat API Key --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        Chat API Key <span class="text-tr-muted font-normal">(ถ้าว่าง จะใช้ Key จาก Pool/ระบบหลัก)</span>
                    </label>
                    <input type="password" name="chat_ai_api_key"
                           value="{{ old('chat_ai_api_key', $settings->chat_ai_api_key) }}"
                           placeholder="ไม่จำเป็น — ใช้ Key จากระบบหลักได้"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                </div>

                {{-- Custom System Prompt --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        System Prompt สำหรับ Chat <span class="text-tr-muted font-normal">(ถ้าว่าง จะใช้ค่าเริ่มต้น)</span>
                    </label>
                    <textarea name="chat_system_prompt" rows="4"
                              placeholder="ปล่อยว่างเพื่อใช้ prompt เริ่มต้น — จันทราจะสนทนาเป็นมิตรและชวนดูดวงอย่างเป็นธรรมชาติ"
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">{{ old('chat_system_prompt', $settings->chat_system_prompt) }}</textarea>
                </div>

                {{-- 📦 (2026-05-20 Phase 4) Message Debounce — รวมข้อความที่ลูกค้าพิมพ์ติด ๆ --}}
                <div class="border border-tr-gold-line rounded-lg p-4 bg-tr-raised">
                    <label class="block text-sm font-bold text-tr-gold-ink mb-2">
                        <i class="fas fa-box" aria-hidden="true"></i> Message Debounce (วินาที)
                        <span class="text-xs font-normal text-tr-gold-ink">— รอรวมข้อความที่ลูกค้าพิมพ์ติด ๆ ก่อนตอบ</span>
                    </label>
                    <input type="number" name="message_debounce_seconds"
                           value="{{ old('message_debounce_seconds', $settings->message_debounce_seconds ?? 3) }}"
                           min="0" max="120" step="1"
                           class="w-full px-4 py-2 border border-tr-gold-line rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    <div class="text-xs text-tr-muted mt-2 space-y-1">
                        <p><i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>0 = ปิด feature</strong> (บอทตอบทันทีทุกข้อความ — behavior เดิม)</p>
                        <p><i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>3-5 วินาที</strong> — รวมข้อความที่ลูกค้าพิมพ์ติด ๆ ก่อนตอบ</p>
                        <p><i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>60 วินาที = โหมด "รอ 1 นาทีแล้วตอบทีเดียว"</strong> — เก็บข้อความ <strong>นับจากข้อความแรก</strong> จนครบเวลาที่ตั้ง แล้วตอบครั้งเดียว (ประหยัด token + เป็นธรรมชาติ)</p>
                        <p class="text-tr-success"><i class="fas fa-clock" aria-hidden="true"></i> <strong>เพดานตายตัว</strong> — นับจากข้อความแรก ไม่ reset เมื่อลูกค้าพิมพ์ใหม่ → รวมไม่เกินเวลาที่ตั้ง (+ ไม่กี่วิสำหรับ AI gen)</p>
                        <p class="text-tr-success"><i class="fas fa-bolt" aria-hidden="true"></i> ถามราคา/ค่าดูดวง (ค่าดู/ราคา/กี่บาท) + เจตนาดูดวง (ดูดวง/ทำนาย/เปิดไพ่/ไพ่/deep/ละเอียด/พร้อม) + payment/command → <strong>bypass ตอบทันที</strong> ไม่ต้องรอ buffer</p>
                        <p class="text-tr-warning"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ต้องมี queue worker (redis) ทำงาน — ถ้า worker ล่ม ข้อความจะค้างไม่ตอบ</p>
                    </div>
                </div>

                {{-- Info box --}}
                <div class="p-3 rounded-lg bg-tr-info-soft">
                    <p class="text-xs text-tr-info">
                        <i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>AI Chat</strong> จะทำงานเฉพาะเมื่อข้อความไม่ตรงกับ keywords ดูดวง และ keywords จากฐานข้อมูล — ไม่กระทบ limit ดูดวงฟรี ไม่สร้าง FortuneReading
                    </p>
                    <p class="text-xs text-tr-info mt-1">
                        <i class="fas fa-bullseye" aria-hidden="true"></i> <strong>แนะนำ:</strong> ใช้ Gemini สำหรับ Chat (เร็ว ฟรี สนทนาดี) และ Grok/อื่นๆ สำหรับทำนาย (ฟันธง แม่น)
                    </p>
                </div>
            </div>
        </div> {{-- End of AI Chat card --}}

        {{-- ===== 🌟 Sensitive AI Mode (2026-05-07) ===== --}}
        @php
            $sKeys = $sensitiveKeys ?? [];
            $hasSensitiveKey = count($sKeys) > 0;
            $lockedKeyId = old('sensitive_ai_pool_key_id', $settings->sensitive_ai_pool_key_id);
        @endphp
        <div class="tr-card p-6 mb-6" data-fortune-tab="ai"
             x-data="sensitiveAiPanel(@js($sKeys), @js($hasSensitiveKey), @js($lockedKeyId))">

            {{-- Header + ปุ่ม collapse คำอธิบาย --}}
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                    <i class="fas fa-star" aria-hidden="true"></i> Sensitive AI Mode
                    <span class="text-xs font-normal text-tr-gold-ink">(จิตวิทยาขั้นสูง — สลับ Pro model อัตโนมัติ)</span>
                </h3>
                <button type="button" @click="showHelp = !showHelp"
                        class="text-sm text-tr-info hover:underline">
                    <span x-show="!showHelp"><i class="fas fa-circle-info" aria-hidden="true"></i> ดูคำอธิบาย</span>
                    <span x-show="showHelp" x-cloak>ปิดคำอธิบาย</span>
                </button>
            </div>

            <div x-show="showHelp" x-cloak x-collapse
                 class="border border-tr-gold-line rounded-lg p-4 mb-4 bg-tr-raised">
                <p class="text-sm text-tr-gold-ink mb-2 font-semibold">
                    <i class="fas fa-brain" aria-hidden="true"></i> ระบบนี้ทำอะไร?
                </p>
                <ul class="text-xs text-tr-gold-ink space-y-1 list-disc list-inside">
                    <li>เมื่อบอทเจอลูกค้า <strong>อารมณ์รุนแรง</strong> / คำหยาบ / หัวข้อหนัก (ตาย/ป่วย/หย่า) → สลับใช้ <strong>Pro model</strong> (Gemini Pro / GPT-5+)</li>
                    <li>เมื่อบริบทเย็นลง → กลับใช้ default model อัตโนมัติ (ไม่ sticky)</li>
                    <li>ใช้ <strong>จิตวิทยาขั้นสูง</strong> — ต้อนแต่ไม่ด่า, ไม้แข็งแต่สุภาพ</li>
                    <li>ตรวจจับ <strong>off-topic</strong> (ถามนอกเรื่องดูดวง) → strike นับ → action ตามที่ตั้ง</li>
                    <li>มี <strong>budget cap</strong> — กัน abuse / กัน spend เกิน</li>
                </ul>
                <p class="text-xs text-tr-gold-ink mt-3">
                    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ก่อนเปิดใช้งาน: เพิ่ม API Key ของ Pro model
                    (เช่น Gemini Pro) ใน <a href="{{ route('admin.ai-api-keys.index') ?? '#' }}" class="underline font-semibold">AI API Keys</a>
                    แล้วตั้ง <strong>purpose = sensitive</strong>
                </p>
            </div>

            {{-- 🌟 (2026-05-08) Block toggle ถ้าไม่มี key — แสดง warning + link เพิ่ม key --}}
            @unless($hasSensitiveKey)
                <div class="mb-5 p-4 border-2 border-tr-danger rounded-lg bg-tr-danger-soft">
                    <div class="flex items-start gap-3">
                        <span class="text-2xl"><i class="fas fa-ban" aria-hidden="true"></i></span>
                        <div class="flex-1">
                            <h4 class="font-bold text-tr-danger">ยังไม่มี key purpose='sensitive' ใน Account Pool</h4>
                            <p class="text-sm text-tr-danger mt-1">
                                Sensitive AI Mode <strong>เปิดไม่ได้</strong> จนกว่าจะเพิ่ม API key ของ Pro model
                                แล้วตั้ง <code class="px-2 py-0.5 rounded bg-tr-danger-soft">purpose = sensitive</code>
                            </p>
                            <a href="{{ route('admin.ai-api-keys.index') ?? '#' }}"
                               target="_blank"
                               class="inline-block mt-2 px-4 py-2 hover:opacity-90 text-white text-sm rounded-lg bg-tr-danger-fill">
                                <i class="fas fa-key" aria-hidden="true"></i> ไปเพิ่ม key ที่ Account Pool
                            </a>
                        </div>
                    </div>
                </div>
            @endunless

            {{-- Mode toggle (off / paid_only / all) --}}
            <div class="mb-5">
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    <i class="fas fa-sliders" aria-hidden="true"></i> ขอบเขตการใช้งาน
                    @if(! $hasSensitiveKey)
                        <span class="text-xs text-tr-danger ml-2">(disabled — ไม่มี key)</span>
                    @endif
                </label>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3" :class="!hasSensitiveKey ? 'opacity-60 pointer-events-none' : ''">
                    <label class="flex items-start p-3 rounded-lg border-2 cursor-pointer transition"
                           :class="sensitiveMode === 'off' ? 'border-tr-border bg-tr-sunken' : 'border-tr-border hover:border-tr-border'">
                        <input type="radio" name="sensitive_ai_mode" value="off" x-model="sensitiveMode" class="mt-1 mr-3">
                        <div>
                            <div class="font-semibold text-tr-ink"><i class="fas fa-lock" aria-hidden="true"></i> ปิด</div>
                            <div class="text-xs text-tr-muted mt-1">ไม่ใช้ Pro model เลย</div>
                        </div>
                    </label>
                    <label class="flex items-start p-3 rounded-lg border-2 cursor-pointer transition"
                           :class="sensitiveMode === 'paid_only' ? 'border-tr-gold-line bg-tr-raised' : 'border-tr-border hover:border-tr-border'">
                        <input type="radio" name="sensitive_ai_mode" value="paid_only" x-model="sensitiveMode"
                               :disabled="!hasSensitiveKey" class="mt-1 mr-3">
                        <div>
                            <div class="font-semibold text-tr-ink"><i class="fas fa-gem" aria-hidden="true"></i> เฉพาะทำนายเสียเงิน <span class="text-xs text-tr-gold-ink">(แนะนำ)</span></div>
                            <div class="text-xs text-tr-muted mt-1">Deep 39฿ + Celtic 99฿ เท่านั้น (chat ฟรียังใช้ Groq)</div>
                        </div>
                    </label>
                    <label class="flex items-start p-3 rounded-lg border-2 cursor-pointer transition"
                           :class="sensitiveMode === 'all' ? 'border-tr-warning bg-tr-warning-soft' : 'border-tr-border hover:border-tr-border'">
                        <input type="radio" name="sensitive_ai_mode" value="all" x-model="sensitiveMode"
                               :disabled="!hasSensitiveKey" class="mt-1 mr-3">
                        <div>
                            <div class="font-semibold text-tr-ink"><i class="fas fa-globe" aria-hidden="true"></i> ทั่วทั้งบอท</div>
                            <div class="text-xs text-tr-muted mt-1">รวมแชทธรรมดาด้วย <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ระวัง budget</div>
                        </div>
                    </label>
                </div>
            </div>

            {{-- 🌟 (2026-05-08) Lock specific key dropdown + test button --}}
            @if($hasSensitiveKey)
            <div x-show="sensitiveMode !== 'off'" x-cloak class="mb-5 p-4 border border-tr-gold-line rounded-lg bg-tr-raised">
                <label class="block text-sm font-semibold text-tr-gold-ink mb-2">
                    <i class="fas fa-key" aria-hidden="true"></i> เลือก Key (จาก Account Pool)
                </label>
                <p class="text-xs text-tr-gold-ink mb-3">
                    Lock key ตัวเดียวเพื่อ predictable cost — หรือเว้นเป็น "Pool rotation (auto)" ให้ระบบสุ่มเลือก
                </p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <select name="sensitive_ai_pool_key_id" x-model="lockedKeyId"
                            class="md:col-span-2 px-4 py-2 border border-tr-gold-line rounded-lg text-tr-ink bg-tr-surface">
                        <option value="">Pool rotation (auto — ใช้ key ใดก็ได้ที่ purpose=sensitive)</option>
                        @foreach($sKeys as $k)
                            <option value="{{ $k['id'] }}" {{ $lockedKeyId == $k['id'] ? 'selected' : '' }}>
                                {{ $k['name'] }} ({{ $k['provider'] }} / {{ $k['model'] ?? '?' }})
                                @if($k['is_critical']) CRITICAL @endif
                                @if($k['is_disabled']) DISABLED @endif
                            </option>
                        @endforeach
                    </select>
                    <button type="button" @click="testKey()" :disabled="testing"
                            class="px-4 py-2 hover:bg-tr-primary-hover disabled:opacity-50 rounded-lg text-sm font-semibold bg-tr-primary text-tr-on-primary">
                        <span x-show="!testing"><i class="fas fa-flask" aria-hidden="true"></i> ทดสอบเสียงนี้</span>
                        <span x-show="testing" x-cloak><i class="fas fa-hourglass-half" aria-hidden="true"></i> กำลังทดสอบ...</span>
                    </button>
                </div>

                {{-- Selected key details --}}
                <template x-if="selectedKey()">
                    <div class="mt-3 p-3 rounded border border-tr-gold-line text-xs bg-tr-surface">
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                            <div><span class="text-tr-muted">Provider:</span> <span class="font-mono" x-text="selectedKey().provider"></span></div>
                            <div><span class="text-tr-muted">Model:</span> <span class="font-mono" x-text="selectedKey().model || '?'"></span></div>
                            <div><span class="text-tr-muted">Tokens today:</span> <span class="font-mono" x-text="selectedKey().tokens_used_today.toLocaleString()"></span></div>
                            <div><span class="text-tr-muted">Errors:</span> <span class="font-mono" x-text="selectedKey().consecutive_errors"></span></div>
                        </div>
                    </div>
                </template>

                {{-- Test result --}}
                <div x-show="testResult" x-cloak x-transition class="mt-3 p-3 rounded-lg text-sm"
                     :class="testResult && testResult.success ? 'text-tr-success bg-tr-success-soft' : 'text-tr-danger bg-tr-danger-soft'">
                    <template x-if="testResult && testResult.success">
                        <div>
                            <div class="font-semibold mb-1"><i class="fas fa-circle-check" aria-hidden="true"></i> ใช้งานได้! (latency: <span x-text="testResult.response_time_ms"></span>ms, tokens: <span x-text="testResult.tokens_used"></span>)</div>
                            <div class="text-xs mb-2 opacity-80">
                                ใช้ key: <code x-text="(testResult.key_info && testResult.key_info.key_name) || '(pool)'"></code>
                                · <span x-text="testResult.key_info?.provider || '?'"></span> / <span x-text="testResult.key_info?.model || '?'"></span>
                            </div>
                            <div class="p-2 rounded text-xs whitespace-pre-wrap bg-tr-sunken" x-text="testResult.response"></div>
                        </div>
                    </template>
                    <template x-if="testResult && !testResult.success">
                        <div>
                            <div class="font-semibold"><i class="fas fa-circle-xmark" aria-hidden="true"></i> ทดสอบไม่ผ่าน</div>
                            <div class="text-xs mt-1" x-text="testResult.error"></div>
                        </div>
                    </template>
                </div>
            </div>
            @endif

            {{-- ส่วน config (ซ่อนเมื่อ off) --}}
            <div x-show="sensitiveMode !== 'off'" x-cloak x-collapse>

                {{-- Detection mode --}}
                <div class="mb-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            <i class="fas fa-magnifying-glass" aria-hidden="true"></i> โหมดตรวจจับ
                        </label>
                        <select name="sensitive_detection_mode" x-model="detectionMode"
                                class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                            <option value="heuristic">Heuristic (regex เท่านั้น — เร็ว ฟรี)</option>
                            <option value="hybrid">Hybrid (regex + Groq classifier — แนะนำ)</option>
                            <option value="hybrid_with_brain">Hybrid + ObsidianX (Phase 3 — ยังไม่เปิดใช้)</option>
                        </select>
                        <p class="text-xs text-tr-muted mt-1" x-show="detectionMode === 'hybrid'">
                            Groq llama-8b ฟรี — เพิ่ม latency ~100ms / message
                        </p>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            <i class="fas fa-robot" aria-hidden="true"></i> Classifier Provider/Model
                        </label>
                        <div class="flex gap-2">
                            <select name="sensitive_classifier_provider"
                                    class="w-1/3 px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                                <option value="groq" {{ ($settings->sensitive_classifier_provider ?? 'groq') === 'groq' ? 'selected' : '' }}>Groq</option>
                                <option value="openai" {{ ($settings->sensitive_classifier_provider ?? '') === 'openai' ? 'selected' : '' }}>OpenAI</option>
                                <option value="gemini" {{ ($settings->sensitive_classifier_provider ?? '') === 'gemini' ? 'selected' : '' }}>Gemini</option>
                            </select>
                            <input type="text" name="sensitive_classifier_model"
                                   value="{{ old('sensitive_classifier_model', $settings->sensitive_classifier_model ?? 'llama-3.3-70b-versatile') }}"
                                   class="flex-1 px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface"
                                   placeholder="llama-3.3-70b-versatile">
                        </div>
                    </div>
                </div>

                {{-- Pro Provider/Model --}}
                <div class="mb-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            <i class="fas fa-brain" aria-hidden="true"></i> Pro Model Provider
                        </label>
                        <select name="sensitive_provider"
                                class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                            @foreach(['gemini' => 'Gemini', 'openai' => 'OpenAI (GPT-5/4o)', 'anthropic' => 'Anthropic Claude', 'openrouter' => 'OpenRouter', 'grok' => 'Grok'] as $val => $label)
                                <option value="{{ $val }}" {{ ($settings->sensitive_provider ?? 'gemini') === $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            <i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> Pro Model
                        </label>
                        <input type="text" name="sensitive_model"
                               value="{{ old('sensitive_model', $settings->sensitive_model ?? 'gemini-3.1-pro-preview') }}"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface"
                               placeholder="gemini-3.1-pro-preview">
                        <p class="text-xs text-tr-muted mt-1">
                            แนะนำ: <code class="px-1 rounded bg-tr-sunken">gemini-3.1-pro-preview</code>,
                            <code class="px-1 rounded bg-tr-sunken">gpt-4o</code>,
                            <code class="px-1 rounded bg-tr-sunken">claude-opus-4-7</code>
                        </p>
                    </div>
                </div>

                {{-- Budget Cap --}}
                <div class="mb-5 p-4 border border-tr-warning rounded-lg bg-tr-warning-soft">
                    <h4 class="text-sm font-semibold text-tr-warning mb-3">
                        <i class="fas fa-sack-dollar" aria-hidden="true"></i> Budget Cap (กัน abuse / spend bleed)
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs text-tr-warning mb-1">
                                ครั้ง/user/วัน
                            </label>
                            <input type="number" name="sensitive_max_per_user_daily" min="0" max="100"
                                   value="{{ old('sensitive_max_per_user_daily', $settings->sensitive_max_per_user_daily ?? 5) }}"
                                   class="w-full px-3 py-2 border border-tr-gold-line rounded-lg text-tr-ink bg-tr-surface">
                        </div>
                        <div>
                            <label class="block text-xs text-tr-warning mb-1">
                                THB/วัน รวมทั้งระบบ
                            </label>
                            <input type="number" name="sensitive_max_total_daily_thb" min="0" max="10000" step="0.01"
                                   value="{{ old('sensitive_max_total_daily_thb', $settings->sensitive_max_total_daily_thb ?? 200) }}"
                                   class="w-full px-3 py-2 border border-tr-gold-line rounded-lg text-tr-ink bg-tr-surface">
                        </div>
                        <div>
                            <label class="block text-xs text-tr-warning mb-1">
                                Tokens/call สูงสุด
                            </label>
                            <input type="number" name="sensitive_max_tokens_per_call" min="200" max="8000"
                                   value="{{ old('sensitive_max_tokens_per_call', $settings->sensitive_max_tokens_per_call ?? 2000) }}"
                                   class="w-full px-3 py-2 border border-tr-gold-line rounded-lg text-tr-ink bg-tr-surface">
                        </div>
                    </div>
                </div>

                {{-- Off-topic guard --}}
                <div class="mb-5 p-4 border border-tr-danger rounded-lg bg-tr-danger-soft">
                    <h4 class="text-sm font-semibold text-tr-danger mb-3">
                        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Off-topic Guard (กันถามนอกเรื่องเวิ่นเว้อ)
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-3">
                        <div>
                            <label class="block text-xs text-tr-danger mb-1">
                                จำนวน strike ก่อนตัดสินใจ
                            </label>
                            <input type="number" name="sensitive_offtopic_strikes" min="1" max="20"
                                   value="{{ old('sensitive_offtopic_strikes', $settings->sensitive_offtopic_strikes ?? 3) }}"
                                   class="w-full px-3 py-2 border border-tr-danger rounded-lg text-tr-ink bg-tr-surface">
                        </div>
                        <div>
                            <label class="block text-xs text-tr-danger mb-1">
                                Action เมื่อเกิน strike
                            </label>
                            <select name="sensitive_offtopic_action" x-model="offtopicAction"
                                    class="w-full px-3 py-2 border border-tr-danger rounded-lg text-tr-ink bg-tr-surface">
                                <option value="revert">Revert (กลับใช้ default model)</option>
                                <option value="block">Block (ตัดบทสนทนา ส่งข้อความเตือน)</option>
                                <option value="handoff">Handoff (ส่งให้แอดมินดูแล — Phase 2)</option>
                            </select>
                        </div>
                    </div>
                    <div x-show="offtopicAction === 'block'" x-cloak>
                        <label class="block text-xs text-tr-danger mb-1">
                            ข้อความเมื่อ block
                        </label>
                        <textarea name="sensitive_offtopic_block_message" rows="2"
                                  class="w-full px-3 py-2 border border-tr-danger rounded-lg text-tr-ink bg-tr-surface"
                                  placeholder="ขออภัยค่ะ 🙏 แม่หมอจันทรารับเฉพาะคำถามเรื่องดูดวงเท่านั้นนะคะ&#10;&#10;หากต้องการดูดวง พิมพ์ &quot;ดูดวง&quot; ได้เลยค่ะ ✨">{{ old('sensitive_offtopic_block_message', $settings->sensitive_offtopic_block_message) }}</textarea>
                    </div>
                </div>

                {{-- Custom keywords / topics --}}
                <div class="mb-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            <i class="fas fa-font" aria-hidden="true"></i> Sensitive Keywords (1 บรรทัด/คำ — เว้นว่าง = ใช้ default)
                        </label>
                        <textarea name="sensitive_keywords_text" rows="6"
                                  class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink font-mono text-sm bg-tr-surface"
                                  placeholder="มึง&#10;กู&#10;เหี้ย&#10;ระยำ&#10;...">{{ old('sensitive_keywords_text', is_array($settings->sensitive_keywords ?? null) ? implode("\n", $settings->sensitive_keywords) : '') }}</textarea>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            <i class="fas fa-bullseye" aria-hidden="true"></i> Sensitive Topics (1 บรรทัด/หัวข้อ — เว้นว่าง = ใช้ default)
                        </label>
                        <textarea name="sensitive_topics_text" rows="6"
                                  class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink font-mono text-sm bg-tr-surface"
                                  placeholder="ฆ่าตัวตาย&#10;มะเร็ง&#10;หย่า&#10;ป่วยหนัก&#10;...">{{ old('sensitive_topics_text', is_array($settings->sensitive_topics ?? null) ? implode("\n", $settings->sensitive_topics) : '') }}</textarea>
                    </div>
                </div>

                {{-- Logging toggle --}}
                <div class="flex items-center gap-2 mt-4">
                    <input type="hidden" name="sensitive_log_enabled" value="0">
                    <input type="checkbox" name="sensitive_log_enabled" id="sensitive_log_enabled" value="1"
                           {{ old('sensitive_log_enabled', $settings->sensitive_log_enabled ?? true) ? 'checked' : '' }}
                           class="w-4 h-4 text-tr-gold-ink rounded">
                    <label for="sensitive_log_enabled" class="text-sm text-tr-ink">
                        <i class="fas fa-chart-column" aria-hidden="true"></i> บันทึกทุก trigger ลงตาราง <code class="px-1 rounded text-xs bg-tr-sunken">fortune_sensitive_events</code>
                        (วิเคราะห์ pattern + cost tracking)
                    </label>
                </div>

            </div> {{-- End config (hidden when off) --}}
        </div> {{-- End Sensitive AI Mode card --}}

        {{-- ===== 💳 Bill Psychology (2026-05-07 Phase 2) ===== --}}
        @php
            $billHasSensitiveKey = ! empty($sensitiveKeys ?? []);
        @endphp
        <div class="tr-card p-6 mb-6" data-fortune-tab="ai"
             x-data="proFeatureTester('bill', {{ $billHasSensitiveKey ? 'true' : 'false' }}, {
                 initialEnabled: {{ old('bill_psychology_enabled', $settings->bill_psychology_enabled ?? true) ? 'true' : 'false' }},
             })">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                    <i class="fas fa-credit-card" aria-hidden="true"></i> Bill Psychology
                    <span class="text-xs font-normal text-tr-success">(แม่หมอใจดีคุยให้ลูกค้ายอมโอน)</span>
                </h3>
                <label class="relative inline-flex items-center cursor-pointer"
                       :class="!hasKey ? 'opacity-60 pointer-events-none' : ''">
                    {{-- ช่องติ๊กถูกปิดเมื่อไม่มีคีย์ → ต้องส่งค่าเดิมกลับ ไม่งั้นการบันทึกเรื่องอื่นจะปิดสวิตช์นี้ไปด้วย --}}
                    <input type="hidden" name="bill_psychology_enabled" value="{{ $billHasSensitiveKey ? 0 : (int) ($settings->bill_psychology_enabled ?? true) }}">
                    <input type="checkbox" name="bill_psychology_enabled" value="1"
                           x-model="featureEnabled" :disabled="!hasKey"
                           {{ old('bill_psychology_enabled', $settings->bill_psychology_enabled ?? true) ? 'checked' : '' }}
                           class="sr-only peer">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-success-fill bg-tr-field"></div>
                </label>
            </div>

            {{-- 🌟 (2026-05-08) Notice: ใช้ key ร่วมกับ Sensitive AI Mode --}}
            <div class="mb-4 p-3 rounded-lg border text-sm flex items-start gap-2"
                 :class="hasKey ? 'border-tr-gold-line bg-tr-raised' : 'border-tr-danger bg-tr-danger-soft'">
                <span class="text-lg"><i class="fas" aria-hidden="true" :class="hasKey ? 'fa-link text-tr-gold-ink' : 'fa-ban text-tr-danger'"></i></span>
                <div class="flex-1">
                    <div class="font-semibold" :class="hasKey ? 'text-tr-gold-ink' : 'text-tr-danger'">
                        <span x-show="hasKey" x-cloak>ใช้ key เดียวกับ Sensitive AI Mode (purpose='sensitive')</span>
                        <span x-show="!hasKey" x-cloak>เปิดไม่ได้ — ไม่มี key purpose='sensitive' ใน Account Pool</span>
                    </div>
                    <p class="text-xs mt-1" :class="hasKey ? 'text-tr-gold-ink' : 'text-tr-danger'">
                        Bill Psychology + Celtic Premium + Sensitive AI ทั้ง 3 ใช้ Pro model ร่วมกัน
                        — เปลี่ยน key ที่ <strong>Sensitive AI Mode</strong> section ด้านบน → มีผลกับทุก feature
                    </p>
                </div>
                <button type="button" @click="testFeature()" :disabled="!hasKey || testing"
                        x-show="hasKey" x-cloak
                        class="px-3 py-1.5 text-xs hover:opacity-90 disabled:opacity-50 text-white rounded font-semibold whitespace-nowrap bg-tr-success-fill">
                    <span x-show="!testing"><i class="fas fa-flask" aria-hidden="true"></i> ทดสอบ Bill</span>
                    <span x-show="testing" x-cloak><i class="fas fa-hourglass-half" aria-hidden="true"></i></span>
                </button>
            </div>

            {{-- Test result --}}
            <div x-show="testResult" x-cloak x-transition class="mb-4 p-3 rounded-lg text-sm"
                 :class="testResult && testResult.success ? 'text-tr-success bg-tr-success-soft' : 'text-tr-danger bg-tr-danger-soft'">
                <template x-if="testResult && testResult.success">
                    <div>
                        <div class="font-semibold mb-1"><i class="fas fa-circle-check" aria-hidden="true"></i> Bill Psychology ใช้งานได้! (latency: <span x-text="testResult.response_time_ms"></span>ms · tokens: <span x-text="testResult.tokens_used"></span>)</div>
                        <div class="text-xs mb-2 opacity-80">
                            ใช้ key: <code x-text="(testResult.key_info && testResult.key_info.key_name) || '(pool)'"></code>
                            · <span x-text="testResult.key_info?.provider"></span> / <span x-text="testResult.key_info?.model"></span>
                        </div>
                        <div class="p-2 rounded text-xs whitespace-pre-wrap bg-tr-sunken" x-text="testResult.response"></div>
                    </div>
                </template>
                <template x-if="testResult && !testResult.success">
                    <div>
                        <div class="font-semibold"><i class="fas fa-circle-xmark" aria-hidden="true"></i> ทดสอบไม่ผ่าน</div>
                        <div class="text-xs mt-1" x-text="testResult.error"></div>
                    </div>
                </template>
            </div>

            <div x-show="featureEnabled" x-cloak x-collapse>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">
                            <i class="fas fa-clock" aria-hidden="true"></i> Window (ชั่วโมง)
                        </label>
                        <input type="number" name="bill_psychology_window_hours" min="1" max="168"
                               value="{{ old('bill_psychology_window_hours', $settings->bill_psychology_window_hours ?? 24) }}"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">ถือว่ามีบิลค้างใน N ชั่วโมงล่าสุด</p>
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">
                            <i class="fas fa-hashtag" aria-hidden="true"></i> Mention บิลได้สูงสุด/session
                        </label>
                        <input type="number" name="bill_max_mentions_per_session" min="1" max="10"
                               value="{{ old('bill_max_mentions_per_session', $settings->bill_max_mentions_per_session ?? 2) }}"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">เกินแล้ว Bot ห้ามทวงบิลอีก (กันสแกม)</p>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        <i class="fas fa-lightbulb" aria-hidden="true"></i> ข้อความค่าครู (admin custom — ใช้ default ถ้าเว้น)
                    </label>
                    <textarea name="bill_charity_message" rows="3"
                              class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface"
                              placeholder="ค่าครู 39 บาท แม่หมอเอาไปทำบุญ + ค่าธูปเทียนบูชาพระ + เป็นพลังงานแลกเปลี่ยนตามความเชื่อ — เพื่อให้คำทำนายมีพลังจริง">{{ old('bill_charity_message', $settings->bill_charity_message) }}</textarea>
                    <p class="text-xs text-tr-muted mt-1">AI จะใช้ข้อความนี้เมื่ออธิบายว่า "ทำไมต้องจ่าย" ให้ลูกค้า</p>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        <i class="fas fa-right-left" aria-hidden="true"></i> ทางเลือกชำระเงิน (สำหรับลูกค้าต่างประเทศ — ใช้ default ถ้าเว้น)
                    </label>
                    <textarea name="bill_alternative_payment_methods" rows="4"
                              class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface"
                              placeholder="เช่น:&#10;- TrueMoney Wallet (เบอร์ XXX-XXX-XXXX)&#10;- หาก promptpay ต่างประเทศไม่ได้ ทักแอดมินช่วยเปิดบัญชี Wise/Revolut&#10;- รับโอนจากธนาคารลาว/กัมพูชา (BCEL/ABA)">{{ old('bill_alternative_payment_methods', $settings->bill_alternative_payment_methods) }}</textarea>
                    <p class="text-xs text-tr-muted mt-1">
                        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> AI จะ <strong>ใช้แค่ข้อมูลในนี้</strong> เวลาแนะนำวิธีโอนทางเลือก —
                        ถ้าเว้นว่าง AI จะบอกว่า "จะตรวจสอบกับแอดมินให้" (ปลอดภัยที่สุด)
                    </p>
                </div>
            </div>
        </div> {{-- End Bill Psychology --}}

        {{-- ===== 🌙 Celtic Premium Chat (2026-05-07 Phase 2) ===== --}}
        @php
            $celticHasSensitiveKey = ! empty($sensitiveKeys ?? []);
        @endphp
        <div class="tr-card p-6 mb-6" data-fortune-tab="ai"
             x-data="proFeatureTester('celtic', {{ $celticHasSensitiveKey ? 'true' : 'false' }}, {
                 showPromptOverride: false,
                 initialEnabled: {{ old('celtic_premium_chat_enabled', $settings->celtic_premium_chat_enabled ?? true) ? 'true' : 'false' }},
             })">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                    <i class="fas fa-moon" aria-hidden="true"></i> Celtic Premium Chat
                    <span class="text-xs font-normal text-tr-info">(หลังตอบครบ ให้คุยต่อจนหมด window)</span>
                </h3>
                <label class="relative inline-flex items-center cursor-pointer"
                       :class="!hasKey ? 'opacity-60 pointer-events-none' : ''">
                    {{-- ช่องติ๊กถูกปิดเมื่อไม่มีคีย์ → ต้องส่งค่าเดิมกลับ ไม่งั้นการบันทึกเรื่องอื่นจะปิดสวิตช์นี้ไปด้วย --}}
                    <input type="hidden" name="celtic_premium_chat_enabled" value="{{ $celticHasSensitiveKey ? 0 : (int) ($settings->celtic_premium_chat_enabled ?? true) }}">
                    <input type="checkbox" name="celtic_premium_chat_enabled" value="1"
                           x-model="featureEnabled" :disabled="!hasKey" class="sr-only peer">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-info-fill bg-tr-field"></div>
                </label>
            </div>

            {{-- 🌟 (2026-05-08) Notice: ใช้ key ร่วมกับ Sensitive AI Mode --}}
            <div class="mb-4 p-3 rounded-lg border text-sm flex items-start gap-2"
                 :class="hasKey ? 'border-tr-gold-line bg-tr-raised' : 'border-tr-danger bg-tr-danger-soft'">
                <span class="text-lg"><i class="fas" aria-hidden="true" :class="hasKey ? 'fa-link text-tr-gold-ink' : 'fa-ban text-tr-danger'"></i></span>
                <div class="flex-1">
                    <div class="font-semibold" :class="hasKey ? 'text-tr-gold-ink' : 'text-tr-danger'">
                        <span x-show="hasKey" x-cloak>ใช้ key เดียวกับ Sensitive AI Mode (purpose='sensitive')</span>
                        <span x-show="!hasKey" x-cloak>เปิดไม่ได้ — ไม่มี key purpose='sensitive' ใน Account Pool</span>
                    </div>
                    <p class="text-xs mt-1" :class="hasKey ? 'text-tr-gold-ink' : 'text-tr-danger'">
                        ลูกค้า Celtic 99฿ คุยต่อกับแม่หมอ — ใช้ context ไพ่ 10 ใบ + Q&A เดิม จนหมด QA window (~30 นาที)
                    </p>
                </div>
                <button type="button" @click="testFeature()" :disabled="!hasKey || testing"
                        x-show="hasKey" x-cloak
                        class="px-3 py-1.5 text-xs hover:bg-tr-primary-hover disabled:opacity-50 rounded font-semibold whitespace-nowrap bg-tr-primary text-tr-on-primary">
                    <span x-show="!testing"><i class="fas fa-flask" aria-hidden="true"></i> ทดสอบ Celtic</span>
                    <span x-show="testing" x-cloak><i class="fas fa-hourglass-half" aria-hidden="true"></i></span>
                </button>
            </div>

            {{-- Test result --}}
            <div x-show="testResult" x-cloak x-transition class="mb-4 p-3 rounded-lg text-sm"
                 :class="testResult && testResult.success ? 'text-tr-success bg-tr-success-soft' : 'text-tr-danger bg-tr-danger-soft'">
                <template x-if="testResult && testResult.success">
                    <div>
                        <div class="font-semibold mb-1"><i class="fas fa-circle-check" aria-hidden="true"></i> Celtic Premium ใช้งานได้! (latency: <span x-text="testResult.response_time_ms"></span>ms · tokens: <span x-text="testResult.tokens_used"></span>)</div>
                        <div class="text-xs mb-2 opacity-80">
                            ใช้ key: <code x-text="(testResult.key_info && testResult.key_info.key_name) || '(pool)'"></code>
                            · <span x-text="testResult.key_info?.provider"></span> / <span x-text="testResult.key_info?.model"></span>
                        </div>
                        <div class="p-2 rounded text-xs whitespace-pre-wrap bg-tr-sunken" x-text="testResult.response"></div>
                    </div>
                </template>
                <template x-if="testResult && !testResult.success">
                    <div>
                        <div class="font-semibold"><i class="fas fa-circle-xmark" aria-hidden="true"></i> ทดสอบไม่ผ่าน</div>
                        <div class="text-xs mt-1" x-text="testResult.error"></div>
                    </div>
                </template>
            </div>

            <div x-show="featureEnabled" x-cloak x-collapse>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">
                            <i class="fas fa-bullseye" aria-hidden="true"></i> Trigger
                        </label>
                        <select name="celtic_premium_chat_trigger"
                                class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                            <option value="after_questions_done" {{ ($settings->celtic_premium_chat_trigger ?? 'after_questions_done') === 'after_questions_done' ? 'selected' : '' }}>หลังตอบครบจำนวน max_questions</option>
                            <option value="always_after_q1" {{ ($settings->celtic_premium_chat_trigger ?? '') === 'always_after_q1' ? 'selected' : '' }}>ตลอดเวลาหลัง Q1</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">
                            <i class="fas fa-clock" aria-hidden="true"></i> เตือนเวลาเหลือ (นาที)
                        </label>
                        <input type="number" name="celtic_premium_chat_warn_minutes_left" min="1" max="30"
                               value="{{ old('celtic_premium_chat_warn_minutes_left', $settings->celtic_premium_chat_warn_minutes_left ?? 5) }}"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">
                            <i class="fas fa-hashtag" aria-hidden="true"></i> Max messages (0 = unlimited)
                        </label>
                        <input type="number" name="celtic_premium_chat_max_messages" min="0" max="200"
                               value="{{ old('celtic_premium_chat_max_messages', $settings->celtic_premium_chat_max_messages ?? 30) }}"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                    </div>
                </div>

                <button type="button" @click="showPromptOverride = !showPromptOverride"
                        class="text-sm text-tr-info hover:underline mb-2">
                    <span x-show="!showPromptOverride"><i class="fas fa-gear" aria-hidden="true"></i> Override system prompt (advanced)</span>
                    <span x-show="showPromptOverride" x-cloak>ซ่อน prompt override</span>
                </button>

                <div x-show="showPromptOverride" x-cloak x-collapse>
                    <textarea name="celtic_premium_chat_prompt_override" rows="6"
                              class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink font-mono text-sm bg-tr-surface"
                              placeholder="เว้นว่าง = ใช้ default prompt&#10;Variables ที่ใช้ได้: {minutes_remaining}, {cards_and_qa}, {msg_count}, {max_msg}">{{ old('celtic_premium_chat_prompt_override', $settings->celtic_premium_chat_prompt_override) }}</textarea>
                    <p class="text-xs text-tr-muted mt-1"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ถ้าใส่ prompt เอง ต้องระบุ context ไพ่/Q&A ผ่าน <code>{cards_and_qa}</code></p>
                </div>
            </div>
        </div> {{-- End Celtic Premium --}}

        {{-- ===== 🎙️ Voice Summary (TTS) — 2026-05-08 ===== --}}
        @php
            $voiceFallbacks = old('voice_summary_fallback_providers', $settings->voice_summary_fallback_providers ?? []);
            if (!is_array($voiceFallbacks)) { $voiceFallbacks = []; }
        @endphp
        <div class="tr-card p-6 mb-6"
             x-data="{
                 voiceEnabled: {{ old('voice_summary_enabled', $settings->voice_summary_enabled ?? false) ? 'true' : 'false' }},
                 primaryProvider: '{{ old('voice_summary_primary_provider', $settings->voice_summary_primary_provider ?? 'minimax') }}',
                 showAdvanced: false,
             }" data-fortune-tab="tts">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                    <i class="fas fa-microphone" aria-hidden="true"></i> เสียงสรุปคำทำนาย (TTS)
                    <span class="text-xs font-normal text-tr-gold-ink">(VIP perk — Celtic 99฿ เท่านั้น)</span>
                </h3>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="hidden" name="voice_summary_enabled" value="0">
                    <input type="checkbox" name="voice_summary_enabled" value="1" x-model="voiceEnabled" class="sr-only peer">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-navy bg-tr-field"></div>
                </label>
            </div>

            <p class="text-sm text-tr-muted mb-4">
                เปิดใช้ ระบบจะสังเคราะห์เสียงสรุปคำทำนายเป็นไฟล์ mp3 ส่งให้ลูกค้าฟัง (เป็นโบนัสหลัง Grand Finale)
                <br>
                <strong>Provider chain:</strong> Primary → Fallback 1 → Fallback 2... (ลำดับล้มเหลวจะข้ามไปตัวถัดไป)
            </p>

            <div x-show="voiceEnabled" x-cloak x-collapse>
                {{-- Tier scope --}}
                <div class="mb-4">
                    <label class="block text-sm text-tr-ink mb-2"><i class="fas fa-bullseye" aria-hidden="true"></i> Scope (ใช้กับใคร)</label>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                        @foreach([
                            'celtic_99_only' => ['เฉพาะ Celtic 99฿', 'แนะนำ — VIP perk'],
                            'paid_all' => ['ทุก paid reading', 'รวม Deep 39฿'],
                            'all' => ['ทุก reading', 'รวมฟรี (ไม่แนะนำ — ค่า TTS เปลือง)'],
                        ] as $val => $info)
                            <label class="flex items-start p-3 border rounded-lg cursor-pointer hover:bg-tr-raised"
                                   :class="'{{ $val }}' === '{{ old('voice_summary_tier_scope', $settings->voice_summary_tier_scope ?? 'celtic_99_only') }}' ? 'border-tr-gold-line bg-tr-raised' : 'border-tr-border'">
                                <input type="radio" name="voice_summary_tier_scope" value="{{ $val }}"
                                       {{ ($settings->voice_summary_tier_scope ?? 'celtic_99_only') === $val ? 'checked' : '' }}
                                       class="mt-1 mr-3">
                                <div>
                                    <div class="text-sm font-semibold text-tr-ink"><i class="fas {{ ['celtic_99_only' => 'fa-moon', 'paid_all' => 'fa-gem', 'all' => 'fa-globe'][$val] }} text-tr-gold-ink" aria-hidden="true"></i> {{ $info[0] }}</div>
                                    <div class="text-xs text-tr-muted">{{ $info[1] }}</div>
                                </div>
                            </label>
                        @endforeach
                    </div>
                </div>

                {{-- Primary provider --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm text-tr-ink mb-1"><i class="fas fa-star" aria-hidden="true"></i> Primary Provider</label>
                        <select name="voice_summary_primary_provider" x-model="primaryProvider"
                                class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                            <option value="minimax">MiniMax (paid, premium HD voice)</option>
                            <option value="openai_tts">OpenAI TTS (paid, ผ่าน API key pool)</option>
                            <option value="google_tts">Google Cloud TTS (free 1M chars/เดือน)</option>
                            <option value="gtts">gTTS (Google Translate, ฟรี — ไม่ต้องตั้ง key)</option>
                        </select>
                        <p class="text-xs text-tr-muted mt-1">ตัวที่ใช้ก่อน — fail แล้วค่อย fallback</p>
                    </div>

                    <div>
                        <label class="block text-sm text-tr-ink mb-1"><i class="fas fa-shuffle" aria-hidden="true"></i> Fallback Providers (ลำดับ)</label>
                        <div class="space-y-1">
                            @foreach(['google_tts' => 'Google Cloud TTS (free)', 'gtts' => 'gTTS (free)', 'openai_tts' => 'OpenAI TTS', 'minimax' => 'MiniMax'] as $val => $label)
                                <label class="flex items-center text-sm">
                                    <input type="checkbox" name="voice_summary_fallback_providers[]" value="{{ $val }}"
                                           {{ in_array($val, $voiceFallbacks) ? 'checked' : '' }}
                                           class="mr-2 rounded">
                                    <span class="text-tr-ink">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        <p class="text-xs text-tr-muted mt-1">เว้นทั้งหมด = ใช้ chain default ตาม primary</p>
                    </div>
                </div>

                {{-- MiniMax config --}}
                <div x-show="primaryProvider === 'minimax' || {{ in_array('minimax', $voiceFallbacks) ? 'true' : 'false' }}" x-cloak
                     class="mb-4 p-4 rounded-lg border border-tr-gold-line bg-tr-raised">
                    <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-microphone" aria-hidden="true"></i> MiniMax Config</h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="md:col-span-2">
                            <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-key" aria-hidden="true"></i> MiniMax API Key (JWT)</label>
                            <input type="password" name="minimax_api_key"
                                   value="{{ old('minimax_api_key', $settings->minimax_api_key) }}"
                                   placeholder="เว้นว่าง = ดึงจาก ai_api_keys pool (provider=minimax, purpose=tts)"
                                   class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm bg-tr-surface">
                        </div>
                        <div>
                            <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-box" aria-hidden="true"></i> Group ID (จำเป็น)</label>
                            <input type="text" name="minimax_group_id"
                                   value="{{ old('minimax_group_id', $settings->minimax_group_id) }}"
                                   class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm bg-tr-surface">
                        </div>
                        <div>
                            <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-bullseye" aria-hidden="true"></i> Model</label>
                            <select name="minimax_model"
                                    class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm bg-tr-surface">
                                @php $currentMm = $settings->minimax_model ?? 'speech-2.8-hd'; @endphp
                                <optgroup label="Latest (2026)">
                                    <option value="speech-2.8-hd" {{ $currentMm === 'speech-2.8-hd' ? 'selected' : '' }}>speech-2.8-hd (HD ใหม่สุด )</option>
                                    <option value="speech-2.8-turbo" {{ $currentMm === 'speech-2.8-turbo' ? 'selected' : '' }}>speech-2.8-turbo (turbo ใหม่สุด)</option>
                                </optgroup>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-microphone" aria-hidden="true"></i> Voice ID</label>
                            <input type="text" name="minimax_voice_id"
                                   value="{{ old('minimax_voice_id', $settings->minimax_voice_id ?? 'Thai_warmFemaleHost') }}"
                                   placeholder="Thai_warmFemaleHost / Thai_femaleSerene / female-tianmei"
                                   class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm bg-tr-surface">
                            <p class="text-xs text-tr-muted mt-1">
                                <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Endpoint: <code>https://api.minimax.io/v1/t2a_v2</code> — group_id ใส่ก็ได้ ไม่ใส่ก็ได้ใน v2
                                · ดูรายชื่อ voice ที่ <a href="https://platform.minimax.io/docs/faq/system-voice-id" target="_blank" class="text-tr-gold-ink hover:underline">MiniMax Voice List</a>
                            </p>
                        </div>
                    </div>
                </div>

                {{-- OpenAI TTS config --}}
                <div x-show="primaryProvider === 'openai_tts' || {{ in_array('openai_tts', $voiceFallbacks) ? 'true' : 'false' }}" x-cloak
                     class="mb-4 p-4 rounded-lg border border-tr-success bg-tr-success-soft">
                    <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-microphone" aria-hidden="true"></i> OpenAI TTS Config</h4>
                    <p class="text-xs text-tr-muted mb-3">ใช้ key จาก ai_api_keys pool (provider=openai, purpose=tts หรือ any)</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-bullseye" aria-hidden="true"></i> Model</label>
                            <select name="openai_tts_model"
                                    class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm bg-tr-surface">
                                <option value="gpt-4o-mini-tts" {{ ($settings->openai_tts_model ?? 'gpt-4o-mini-tts') === 'gpt-4o-mini-tts' ? 'selected' : '' }}>gpt-4o-mini-tts (ใหม่+ถูก)</option>
                                <option value="tts-1" {{ ($settings->openai_tts_model ?? '') === 'tts-1' ? 'selected' : '' }}>tts-1 (standard)</option>
                                <option value="tts-1-hd" {{ ($settings->openai_tts_model ?? '') === 'tts-1-hd' ? 'selected' : '' }}>tts-1-hd (HD)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-microphone" aria-hidden="true"></i> Voice</label>
                            <select name="openai_tts_voice"
                                    class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm bg-tr-surface">
                                @foreach(['shimmer', 'nova', 'alloy', 'echo', 'fable', 'onyx'] as $voice)
                                    <option value="{{ $voice }}" {{ ($settings->openai_tts_voice ?? 'shimmer') === $voice ? 'selected' : '' }}>{{ $voice }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Google TTS config --}}
                <div x-show="primaryProvider === 'google_tts' || {{ in_array('google_tts', $voiceFallbacks) ? 'true' : 'false' }}" x-cloak
                     class="mb-4 p-4 rounded-lg border border-tr-info bg-tr-info-soft">
                    <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-microphone" aria-hidden="true"></i> Google Cloud TTS Config (free tier)</h4>

                    {{-- 🆕 (2026-05-08) Credentials diagnostic — Google ใช้ key/credentials เดียวกันได้กับ Translate/Vision/Speech-to-Text --}}
                    @php
                        $gDiag = $googleTtsDiag ?? \App\Services\Tts\GoogleCloudTtsProvider::diagnoseCredentials();
                        $hasAnyKey = $gDiag['resolved_key_source'] !== null;
                        $hasServiceAccount = ! empty($gDiag['service_account_path']);
                    @endphp

                    <div class="mb-3 p-3 rounded-lg border {{ $hasAnyKey ? 'border-tr-success bg-tr-success-soft' : 'border-tr-warning bg-tr-warning-soft' }}">
                        <div class="flex items-start gap-2 mb-2">
                            <span class="text-lg"><i class="fas {{ $hasAnyKey ? 'fa-circle-check text-tr-success' : 'fa-triangle-exclamation text-tr-warning' }}" aria-hidden="true"></i></span>
                            <div class="text-sm">
                                <div class="font-semibold text-tr-ink">
                                    {{ $hasAnyKey ? "ตรวจเจอ key — ใช้ได้: <code>{$gDiag['resolved_key_source']}</code>" : 'ยังไม่พบ Google API key ใน .env' }}
                                </div>
                                <p class="text-xs text-tr-muted mt-1">
                                    <i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>Google Cloud TTS / Translate / Vision / Speech-to-Text ใช้ key/credentials เดียวกันได้</strong> —
                                    ขอเปิด <code>Cloud Text-to-Speech API</code> ใน project เดียวกัน
                                    (<a href="https://console.cloud.google.com/apis/library/texttospeech.googleapis.com" target="_blank" class="text-tr-info hover:underline">เปิด API ที่นี่</a>)
                                </p>
                            </div>
                        </div>

                        <div class="mt-2 space-y-1 text-xs">
                            <div class="font-medium text-tr-ink mb-1"><i class="fas fa-clipboard-list" aria-hidden="true"></i> รายการ key ที่ระบบตรวจเจอ:</div>
                            @foreach($gDiag['keys_found'] as $envName => $found)
                                <div class="flex items-center gap-2 pl-2">
                                    <span class="{{ $found ? 'text-tr-success' : 'text-tr-muted' }}"><i class="fas {{ $found ? 'fa-square-check' : 'fa-square' }}" aria-hidden="true"></i></span>
                                    <code class="text-tr-ink">{{ $envName }}</code>
                                    @if($found && $envName === $gDiag['resolved_key_source'])
                                        <span class="text-xs px-2 py-0.5 text-tr-success rounded font-semibold bg-tr-success-soft">USING</span>
                                    @endif
                                </div>
                            @endforeach
                            <div class="flex items-center gap-2 pl-2 pt-1 border-t border-tr-border">
                                <span class="{{ $hasServiceAccount ? 'text-tr-success' : 'text-tr-muted' }}"><i class="fas {{ $hasServiceAccount ? 'fa-square-check' : 'fa-square' }}" aria-hidden="true"></i></span>
                                <code class="text-tr-ink">GOOGLE_APPLICATION_CREDENTIALS</code>
                                <span class="text-xs text-tr-muted">(Service Account JSON — ที่ Speech-to-Text ใช้อยู่)</span>
                            </div>
                            @if($gDiag['project_id'])
                                <div class="flex items-center gap-2 pl-2 pt-1">
                                    <span class="text-tr-info"><i class="fas fa-box" aria-hidden="true"></i></span>
                                    <span class="text-tr-ink">Project ID:</span>
                                    <code class="px-2 py-0.5 rounded bg-tr-info-soft">{{ $gDiag['project_id'] }}</code>
                                </div>
                            @endif
                        </div>

                        @unless($hasAnyKey)
                            <div class="mt-3 p-2 rounded text-xs text-tr-ink bg-tr-surface">
                                <strong>วิธีตั้งค่า:</strong> เพิ่มใน <code>.env</code>:
                                <pre class="mt-1 p-2 rounded overflow-x-auto bg-tr-sunken">GOOGLE_TTS_API_KEY=YOUR_KEY_HERE
# หรือใช้ key ของ Translate ที่มีอยู่ก็ได้:
# GOOGLE_TRANSLATE_API_KEY=...</pre>
                            </div>
                        @endunless
                    </div>

                    <p class="text-xs text-tr-muted mb-3">
                        <i class="fas fa-gift" aria-hidden="true"></i> <strong>Free tier:</strong> 1M chars/เดือน (WaveNet+Neural2), 4M chars/เดือน (Standard)
                    </p>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-microphone" aria-hidden="true"></i> Voice</label>
                            <select name="google_tts_voice"
                                    class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm bg-tr-surface">
                                @foreach([
                                    'th-TH-Neural2-C' => 'th-TH-Neural2-C (female, premium)',
                                    'th-TH-Neural2-A' => 'th-TH-Neural2-A (female)',
                                    'th-TH-Standard-A' => 'th-TH-Standard-A (female, free tier)',
                                    'th-TH-Wavenet-C' => 'th-TH-Wavenet-C (female, WaveNet)',
                                ] as $val => $label)
                                    <option value="{{ $val }}" {{ ($settings->google_tts_voice ?? 'th-TH-Neural2-C') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-gauge" aria-hidden="true"></i> Speaking Rate (0.25-4.0, 1.0=ปกติ)</label>
                            <input type="number" name="google_tts_speaking_rate" step="0.05" min="0.25" max="4.0"
                                   value="{{ old('google_tts_speaking_rate', $settings->google_tts_speaking_rate ?? 0.95) }}"
                                   class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm bg-tr-surface">
                        </div>
                    </div>
                </div>

                {{-- Common settings --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-ruler" aria-hidden="true"></i> Max chars (cost cap)</label>
                        <input type="number" name="voice_summary_max_chars" min="200" max="5000"
                               value="{{ old('voice_summary_max_chars', $settings->voice_summary_max_chars ?? 2000) }}"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">2000 chars ≈ 1.5-2 นาที (แนะนำ)</p>
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-comment-dots" aria-hidden="true"></i> ข้อความก่อนส่ง audio</label>
                        <input type="text" name="voice_summary_intro_message" maxlength="500"
                               value="{{ old('voice_summary_intro_message', $settings->voice_summary_intro_message ?? '🎧 ผู้ช่วย AI อ่านบทสรุปคำทำนายให้ฟังค่ะ (เป็นเสียงระบบผู้ช่วย AI ไม่ใช่เสียงแม่หมอ) ลองฟังดูนะคะ ✨') }}"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm bg-tr-surface">
                    </div>
                </div>

                <button type="button" @click="showAdvanced = !showAdvanced"
                        class="text-sm text-tr-gold-ink hover:underline mb-2">
                    <span x-show="!showAdvanced"><i class="fas fa-gear" aria-hidden="true"></i> Override AI summary prompt (advanced)</span>
                    <span x-show="showAdvanced" x-cloak>ซ่อน prompt override</span>
                </button>

                <div x-show="showAdvanced" x-cloak x-collapse>
                    <textarea name="voice_summary_prompt" rows="6"
                              class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink font-mono text-sm bg-tr-surface"
                              placeholder="เว้นว่าง = ใช้ default prompt&#10;Variables: {name}, {source}, {max_chars}">{{ old('voice_summary_prompt', $settings->voice_summary_prompt) }}</textarea>
                    <p class="text-xs text-tr-muted mt-1"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ต้องสั่ง AI ตอบเป็น plain text ไม่มี markdown</p>
                </div>
            </div>
        </div> {{-- End Voice Summary --}}

        {{-- ===== 🎼 Voice Library (2026-05-08) — ตั้งค่า/ทดสอบ/อิมพอตเสียง ===== --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="tts"
             x-data="voiceLibrary()">
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                    <i class="fas fa-headphones" aria-hidden="true"></i> Voice Library
                    <span class="text-xs font-normal text-tr-gold-ink">(ตั้งค่า · ทดสอบ · อิมพอตโค๊ดเสียง)</span>
                </h3>
                <div class="flex gap-2">
                    <button type="button" @click="seedThai()" :disabled="busy"
                            class="px-3 py-2 text-sm hover:opacity-90 disabled:opacity-50 text-white rounded-lg transition bg-tr-success-fill">
                        <i class="fas fa-seedling" aria-hidden="true"></i> Seed Thai voices
                    </button>
                    <button type="button" @click="showImport = !showImport"
                            class="px-3 py-2 text-sm hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                        <span x-show="!showImport"><i class="fas fa-file-import" aria-hidden="true"></i> Import bulk</span>
                        <span x-show="showImport" x-cloak>ซ่อน</span>
                    </button>
                    <button type="button" @click="showAdd = !showAdd"
                            class="px-3 py-2 text-sm hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                        <span x-show="!showAdd"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเสียง</span>
                        <span x-show="showAdd" x-cloak>ซ่อน</span>
                    </button>
                </div>
            </div>

            <p class="text-sm text-tr-muted mb-4">
                บันทึก voice combinations ที่ใช้บ่อย ๆ — กด <strong>Apply</strong> เพื่อตั้งเป็นเสียงปัจจุบัน, กด <strong>Test</strong> เพื่อฟังตัวอย่าง
            </p>

            {{-- Add new preset --}}
            <div x-show="showAdd" x-cloak x-collapse
                 class="mb-4 p-4 rounded-lg border border-tr-info bg-tr-info-soft">
                <h4 class="font-semibold mb-3 text-tr-ink"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม Voice Preset</h4>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">ชื่อ</label>
                        <input type="text" x-model="newPreset.name" placeholder="เช่น แม่หมอใจดี"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">Provider</label>
                        <select x-model="newPreset.provider"
                                class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                            <option value="minimax">MiniMax</option>
                            <option value="openai_tts">OpenAI TTS</option>
                            <option value="google_tts">Google Cloud TTS</option>
                            <option value="gtts">gTTS</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">Voice ID</label>
                        <input type="text" x-model="newPreset.voice_id" placeholder="Thai_warmFemaleHost / shimmer / th-TH-Neural2-C"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">Model (optional)</label>
                        <input type="text" x-model="newPreset.model" placeholder="speech-2.8-hd / gpt-4o-mini-tts"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                    </div>
                </div>
                <button type="button" @click="addPreset()" :disabled="busy"
                        class="mt-3 px-4 py-2 hover:bg-tr-primary-hover disabled:opacity-50 rounded-lg text-sm bg-tr-primary text-tr-on-primary">
                    บันทึก
                </button>
            </div>

            {{-- Bulk import --}}
            <div x-show="showImport" x-cloak x-collapse
                 class="mb-4 p-4 rounded-lg border border-tr-gold-line bg-tr-raised">
                <h4 class="font-semibold mb-3 text-tr-ink"><i class="fas fa-file-import" aria-hidden="true"></i> Import bulk โค๊ดเสียง</h4>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">Provider ของชุดที่อิมพอต</label>
                        <select x-model="importProvider"
                                class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                            <option value="minimax">MiniMax</option>
                            <option value="openai_tts">OpenAI TTS</option>
                            <option value="google_tts">Google Cloud TTS</option>
                            <option value="gtts">gTTS</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <label class="flex items-center text-sm">
                            <input type="checkbox" x-model="importReplace" class="mr-2 rounded">
                            <span class="text-tr-ink"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ลบของเดิม provider นี้ก่อน import</span>
                        </label>
                    </div>
                </div>

                <textarea x-model="importRaw" rows="8"
                          class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink font-mono text-xs bg-tr-surface"
                          placeholder="Format 1 — pipe-delimited (1 บรรทัด/voice):
voice_id|name|model
Thai_warmFemaleHost|แม่หมอใจดี|speech-2.8-hd
Thai_femaleSerene|เสียงสงบ
female-tianmei|เสียงหวาน

Format 2 — JSON array:
[{&quot;name&quot;:&quot;แม่หมอ&quot;,&quot;voice_id&quot;:&quot;Thai_warmFemaleHost&quot;,&quot;model&quot;:&quot;speech-2.8-hd&quot;}]

# บรรทัดที่ขึ้นต้นด้วย # หรือ // จะถูกข้าม"></textarea>

                <button type="button" @click="importBulk()" :disabled="busy || !importRaw.trim()"
                        class="mt-2 px-4 py-2 hover:bg-tr-primary-hover disabled:opacity-50 rounded-lg text-sm bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-rocket" aria-hidden="true"></i> อิมพอตเลย
                </button>
                <p class="text-xs text-tr-muted mt-2">
                    <i class="fas fa-lightbulb" aria-hidden="true"></i> ดูรายชื่อ voice MiniMax ที่ <a href="https://platform.minimax.io/docs/faq/system-voice-id" target="_blank" class="text-tr-gold-ink hover:underline">platform.minimax.io/docs/faq/system-voice-id</a>
                </p>
            </div>

            {{-- Preset list --}}
            <div class="overflow-x-auto">
                <template x-if="presets.length === 0 && !loading">
                    <div class="text-center py-12 text-tr-muted">
                        <div class="text-4xl mb-2"><i class="fas fa-microphone" aria-hidden="true"></i></div>
                        <p>ยังไม่มี voice preset — กด "Seed Thai voices" เพื่อเพิ่มชุดเริ่มต้น หรือ "Import bulk"</p>
                    </div>
                </template>
                <template x-if="loading">
                    <div class="text-center py-8 text-tr-muted"><i class="fas fa-hourglass-half" aria-hidden="true"></i> กำลังโหลด...</div>
                </template>
                <table x-show="presets.length > 0" x-cloak class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-tr-border">
                            <th class="text-left py-2 px-3">ชื่อ</th>
                            <th class="text-left py-2 px-3">Provider</th>
                            <th class="text-left py-2 px-3 font-mono text-xs">Voice ID / Model</th>
                            <th class="text-center py-2 px-3">ฟัง</th>
                            <th class="text-right py-2 px-3">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="preset in presets" :key="preset.id">
                            <tr class="border-b border-tr-border hover:bg-tr-sunken">
                                <td class="py-2 px-3">
                                    <div class="flex items-center gap-2">
                                        <span x-show="preset.is_default" class="text-xs px-2 py-0.5 text-tr-success rounded font-semibold bg-tr-success-soft">USING</span>
                                        <span x-text="preset.name" class="font-medium"></span>
                                    </div>
                                </td>
                                <td class="py-2 px-3">
                                    <span class="text-xs px-2 py-0.5 rounded"
                                          :class="{
                                            'text-tr-gold-ink bg-tr-raised': preset.provider === 'minimax',
                                            'text-tr-success bg-tr-success-soft': preset.provider === 'openai_tts',
                                            'text-tr-info bg-tr-info-soft': preset.provider === 'google_tts',
                                            'text-tr-ink bg-tr-sunken': preset.provider === 'gtts',
                                          }"
                                          x-text="preset.provider"></span>
                                </td>
                                <td class="py-2 px-3 font-mono text-xs">
                                    <div x-text="preset.voice_id"></div>
                                    <div x-show="preset.model" x-text="preset.model" class="text-tr-muted"></div>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <template x-if="preset.sample_audio_url">
                                        <audio :src="preset.sample_audio_url" controls class="h-8"></audio>
                                    </template>
                                    <template x-if="!preset.sample_audio_url">
                                        <span class="text-tr-muted text-xs">—</span>
                                    </template>
                                </td>
                                <td class="py-2 px-3 text-right whitespace-nowrap">
                                    <button type="button" @click="testPreset(preset.id)" :disabled="busy"
                                            class="px-2 py-1 text-xs hover:opacity-90 disabled:opacity-50 text-white rounded bg-tr-warning-fill">
                                        <i class="fas fa-microphone" aria-hidden="true"></i> Test
                                    </button>
                                    <button type="button" @click="applyPreset(preset.id)" :disabled="busy || preset.is_default"
                                            class="px-2 py-1 text-xs hover:opacity-90 disabled:opacity-50 text-white rounded bg-tr-success-fill">
                                        <i class="fas fa-check" aria-hidden="true"></i> Apply
                                    </button>
                                    <button type="button" @click="deletePreset(preset.id, preset.name)" :disabled="busy"
                                            class="px-2 py-1 text-xs hover:opacity-90 disabled:opacity-50 text-white rounded bg-tr-danger-fill">
                                        <i class="fas fa-trash" aria-hidden="true"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div x-show="message" x-cloak x-transition class="mt-4 p-3 rounded-lg text-sm"
                 :class="messageOk ? 'text-tr-success bg-tr-success-soft' : 'text-tr-danger bg-tr-danger-soft'"
                 x-text="message"></div>
        </div> {{-- End Voice Library --}}

        {{-- ===== 🌥️ (2026-05-18) Voice File Storage — Cloud Storage Config ===== --}}
        @php
            $voiceStorageDriver = $settings->voice_storage_driver ?: 'local';
            $voiceStorageConfig = is_array($settings->voice_storage_config) ? $settings->voice_storage_config : [];
            $cfgR2 = $voiceStorageConfig['r2'] ?? [];
            $cfgS3 = $voiceStorageConfig['s3'] ?? [];
            $cfgGcs = $voiceStorageConfig['gcs'] ?? [];
            $cfgFirebase = $voiceStorageConfig['firebase'] ?? [];
        @endphp
        <div class="tr-card p-6 mb-6"
             data-fortune-tab="tts"
             x-data="voiceStorage({{ json_encode([
                'driver' => $voiceStorageDriver,
                // cast เป็น object — json_encode([]) = [] (array) จะทำให้ x-model + JSON.stringify ทิ้งค่า
                'r2' => (object) $cfgR2,
                's3' => (object) $cfgS3,
                'gcs' => (object) $cfgGcs,
                'firebase' => (object) $cfgFirebase,
             ]) }})">
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                    <i class="fas fa-cloud" aria-hidden="true"></i> Voice File Storage
                    <span class="text-xs font-normal text-tr-info">(แก้ปัญหา server เต็มเร็ว — ย้าย mp3 ไป cloud)</span>
                </h3>
                <a href="{{ route('admin.fortune.voice-diagnostic') }}"
                   class="px-3 py-2 text-sm hover:opacity-90 text-white rounded-lg transition flex items-center gap-1 bg-tr-danger-fill">
                    <i class="fas fa-stethoscope" aria-hidden="true"></i> Diagnostic
                </a>
            </div>

            <p class="text-sm text-tr-muted mb-4">
                เลือก driver ที่จะใช้เก็บไฟล์เสียง mp3 — แต่ละการทำนาย Celtic 99฿ จะสร้างไฟล์ ~500KB-2MB.
                ย้ายไป cloud เพื่อ:<br>
                <i class="fas fa-circle-check" aria-hidden="true"></i> ไม่กิน disk บนเซิร์ฟเวอร์ &nbsp; <i class="fas fa-circle-check" aria-hidden="true"></i> โหลดเร็วผ่าน CDN &nbsp; <i class="fas fa-circle-check" aria-hidden="true"></i> Backup อัตโนมัติ
            </p>

            {{-- Driver picker --}}
            <div class="mb-6">
                <label class="block text-sm font-semibold text-tr-ink mb-2"><i class="fas fa-box" aria-hidden="true"></i> เลือก Driver</label>
                <div class="grid grid-cols-2 md:grid-cols-5 gap-2">
                    @foreach([
                        'local' => ['Local', 'แนะนำสำหรับเริ่มต้น'],
                        'r2' => ['Cloudflare R2', 'ฟรี 10GB · free egress'],
                        'firebase' => ['Firebase Storage', 'ฟรี 5GB · ง่ายสุด'],
                        'gcs' => ['Google Cloud Storage', 'แม่นยำ · paid'],
                        's3' => ['AWS S3', 'มาตรฐาน · paid'],
                    ] as $val => $info)
                        <label class="flex flex-col items-start p-3 border-2 rounded-lg cursor-pointer transition"
                               :class="driver === '{{ $val }}' ? 'border-tr-info bg-tr-info-soft' : 'border-tr-border hover:border-tr-info'">
                            <input type="radio" x-model="driver" value="{{ $val }}" class="sr-only">
                            <div class="text-sm font-bold text-tr-ink"><i class="fas {{ ['local' => 'fa-hard-drive', 'r2' => 'fa-cloud', 'firebase' => 'fa-fire', 'gcs' => 'fa-cloud', 's3' => 'fa-cloud'][$val] }} text-tr-gold-ink" aria-hidden="true"></i> {{ $info[0] }}</div>
                            <div class="text-xs text-tr-muted mt-1">{{ $info[1] }}</div>
                        </label>
                    @endforeach
                </div>
            </div>

            {{-- Local config --}}
            <div x-show="driver === 'local'" x-cloak class="mb-4 p-4 rounded-lg border border-tr-border bg-tr-sunken">
                <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-folder-open" aria-hidden="true"></i> Local Disk</h4>
                <p class="text-sm text-tr-muted mb-3">
                    เก็บใน <code class="px-1 rounded bg-tr-sunken">storage/app/public/fortune-voice/</code> — ต้องรัน <code class="px-1 rounded bg-tr-sunken">php artisan storage:link</code>
                </p>
                <button type="button" @click="fixSymlink()" :disabled="busy"
                        class="px-4 py-2 text-sm hover:opacity-90 disabled:opacity-50 text-white rounded-lg bg-tr-warning-fill">
                    <i class="fas fa-link" aria-hidden="true"></i> สร้าง symlink (storage:link)
                </button>
                <details class="mt-3">
                    <summary class="cursor-pointer text-sm font-medium text-tr-info"><i class="fas fa-book" aria-hidden="true"></i> วิธีใช้งาน</summary>
                    <ol class="mt-2 ml-5 text-xs text-tr-muted list-decimal space-y-1">
                        <li>กดปุ่ม "สร้าง symlink" ด้านบน หรือ SSH เข้าไป run <code>php artisan storage:link</code></li>
                        <li>กดปุ่ม "ทดสอบการเชื่อมต่อ" ด้านล่าง เพื่อยืนยันว่า upload + delete ใช้ได้</li>
                        <li>กด "บันทึก driver" → เริ่มใช้งานได้ทันที</li>
                        <li><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ขนาดเพิ่มเร็ว ~50MB-200MB/วัน ถ้าลูกค้าจ่าย Celtic 99฿ บ่อย → แนะนำย้ายไป cloud</li>
                    </ol>
                </details>
            </div>

            {{-- R2 config --}}
            <div x-show="driver === 'r2'" x-cloak class="mb-4 p-4 rounded-lg border border-tr-warning bg-tr-warning-soft">
                <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-cloud" aria-hidden="true"></i> Cloudflare R2 (แนะนำ)</h4>
                @if(! class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class))
                    <div class="mb-3 p-3 border border-tr-danger rounded text-sm bg-tr-danger-soft">
                        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <strong>ยังไม่ได้ติดตั้ง package</strong> — รันคำสั่งนี้ที่ server ก่อน:<br>
                        <code class="block mt-1 p-2 text-tr-gold rounded font-mono text-xs bg-tr-navy">composer require league/flysystem-aws-s3-v3 "^3.0"</code>
                    </div>
                @endif
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="md:col-span-2">
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-id-card" aria-hidden="true"></i> Account ID</label>
                        <input type="text" x-model="r2.account_id" placeholder="32 chars hex"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm font-mono bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-key" aria-hidden="true"></i> Access Key ID</label>
                        <input type="text" x-model="r2.access_key_id"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm font-mono bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-lock" aria-hidden="true"></i> Secret Access Key</label>
                        <input type="password" x-model="r2.secret_access_key" placeholder="เว้นว่าง = ใช้ค่าเดิม"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm font-mono bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-bucket" aria-hidden="true"></i> Bucket Name</label>
                        <input type="text" x-model="r2.bucket" placeholder="fortune-voice"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-globe" aria-hidden="true"></i> Public URL (CDN/Public bucket URL)</label>
                        <input type="text" x-model="r2.public_url" placeholder="https://pub-xxx.r2.dev"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                    </div>
                </div>
                <details class="mt-4">
                    <summary class="cursor-pointer text-sm font-medium text-tr-warning"><i class="fas fa-book" aria-hidden="true"></i> วิธีสมัคร R2 + หา credentials (5 นาที)</summary>
                    <ol class="mt-3 ml-5 text-xs text-tr-ink list-decimal space-y-2">
                        <li>เข้า <a href="https://dash.cloudflare.com/" target="_blank" class="text-tr-warning underline">dash.cloudflare.com</a> → R2 → Subscribe (ฟรี 10GB)</li>
                        <li>สร้าง bucket ใหม่ ตั้งชื่อ เช่น <code>fortune-voice</code></li>
                        <li>เปิด bucket → Settings → Public Access → "Allow Access" → จด URL ที่ขึ้นต้น <code>pub-xxx.r2.dev</code> ใส่ในช่อง "Public URL" ด้านบน</li>
                        <li>กลับไป R2 → Manage API tokens → "Create API token" → Object Read & Write → Specify bucket → จด Access Key + Secret + Account ID</li>
                        <li>วาง credentials ในฟอร์มด้านบน → กด "ทดสอบ" → กด "บันทึก driver"</li>
                        <li><i class="fas fa-gift" aria-hidden="true"></i> R2 = <strong>free egress</strong> = ลูกค้าฟัง audio กี่ครั้งก็ไม่เสีย bandwidth (S3 คิดเงิน!)</li>
                    </ol>
                </details>
            </div>

            {{-- Firebase config --}}
            <div x-show="driver === 'firebase'" x-cloak class="mb-4 p-4 rounded-lg border border-tr-warning bg-tr-warning-soft">
                <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-cloud" aria-hidden="true"></i> Firebase Storage (ใช้ project plptdb ที่มีอยู่)</h4>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-folder-open" aria-hidden="true"></i> Credentials JSON Path</label>
                        <input type="text" x-model="firebase.credentials_path"
                               placeholder="storage/app/firebase-credentials.json"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm font-mono bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">ใช้ service account JSON เดียวกับ FCM</p>
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-bucket" aria-hidden="true"></i> Storage Bucket</label>
                        <input type="text" x-model="firebase.bucket"
                               placeholder="plptdb.firebasestorage.app"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">ดูที่ Firebase Console → Storage → Bucket</p>
                    </div>
                </div>
                <details class="mt-4">
                    <summary class="cursor-pointer text-sm font-medium text-tr-warning"><i class="fas fa-book" aria-hidden="true"></i> วิธีตั้งค่า Firebase Storage (3 นาที)</summary>
                    <ol class="mt-3 ml-5 text-xs text-tr-ink list-decimal space-y-2">
                        <li>เข้า <a href="https://console.firebase.google.com/project/plptdb/storage" target="_blank" class="text-tr-warning underline">Firebase Console → Storage</a></li>
                        <li>ถ้ายังไม่เปิด Storage → กด "Get Started" → เลือก location (asia-southeast1 = สิงคโปร์ แนะนำ)</li>
                        <li>คัดลอกชื่อ bucket (เช่น <code>plptdb.firebasestorage.app</code> หรือ <code>plptdb.appspot.com</code>) วางในช่องด้านบน</li>
                        <li>Credentials Path: ใช้ค่า default <code>storage/app/firebase-credentials.json</code> (มีอยู่แล้ว — ใช้กับ FCM)</li>
                        <li>กด "ทดสอบ" → กด "บันทึก driver"</li>
                        <li><i class="fas fa-gift" aria-hidden="true"></i> ฟรี 5GB + 1GB/วัน download — เหมาะกับเริ่มต้น (ไม่ต้องตั้ง credentials ใหม่)</li>
                    </ol>
                </details>
            </div>

            {{-- GCS config --}}
            <div x-show="driver === 'gcs'" x-cloak class="mb-4 p-4 rounded-lg border border-tr-info bg-tr-info-soft">
                <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-cloud" aria-hidden="true"></i> Google Cloud Storage</h4>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-folder-open" aria-hidden="true"></i> Service Account JSON Path</label>
                        <input type="text" x-model="gcs.credentials_path"
                               placeholder="storage/app/firebase-credentials.json"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm font-mono bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-bucket" aria-hidden="true"></i> Bucket Name</label>
                        <input type="text" x-model="gcs.bucket"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-globe" aria-hidden="true"></i> Public URL (optional — ถ้า bucket = public)</label>
                        <input type="text" x-model="gcs.public_url"
                               placeholder="https://storage.googleapis.com/your-bucket"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">เว้นว่าง = ใช้ standard storage.googleapis.com URL (bucket ต้อง public)</p>
                    </div>
                </div>
                <details class="mt-4">
                    <summary class="cursor-pointer text-sm font-medium text-tr-info"><i class="fas fa-book" aria-hidden="true"></i> วิธีตั้งค่า Google Cloud Storage (5 นาที)</summary>
                    <ol class="mt-3 ml-5 text-xs text-tr-ink list-decimal space-y-2">
                        <li>เข้า <a href="https://console.cloud.google.com/storage/browser" target="_blank" class="text-tr-info underline">GCP Console → Cloud Storage</a></li>
                        <li>กด "CREATE" → ตั้งชื่อ bucket → เลือก location (asia-southeast1) → Standard storage class → Uniform access</li>
                        <li>(ถ้าอยากใช้ public URL) Permissions → Grant access → <code>allUsers</code> = Storage Object Viewer</li>
                        <li>ใช้ service account เดียวกับ Translate/Vision/TTS — เพิ่ม role "Storage Object Admin" ที่ <a href="https://console.cloud.google.com/iam-admin/iam" target="_blank" class="text-tr-info underline">IAM</a></li>
                        <li>วางชื่อ bucket + credentials path ในฟอร์มด้านบน → กด "ทดสอบ"</li>
                        <li><i class="fas fa-lightbulb" aria-hidden="true"></i> 5GB แรกฟรี/เดือน · หลังนั้น $0.020/GB</li>
                    </ol>
                </details>
            </div>

            {{-- S3 config --}}
            <div x-show="driver === 's3'" x-cloak class="mb-4 p-4 rounded-lg border border-tr-warning bg-tr-warning-soft">
                <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-cloud" aria-hidden="true"></i> AWS S3</h4>
                @if(! class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class))
                    <div class="mb-3 p-3 border border-tr-danger rounded text-sm bg-tr-danger-soft">
                        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <strong>ยังไม่ได้ติดตั้ง package</strong> — รันคำสั่งนี้ที่ server ก่อน:<br>
                        <code class="block mt-1 p-2 text-tr-gold rounded font-mono text-xs bg-tr-navy">composer require league/flysystem-aws-s3-v3 "^3.0"</code>
                    </div>
                @endif
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-key" aria-hidden="true"></i> Access Key ID</label>
                        <input type="text" x-model="s3.access_key_id"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm font-mono bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-lock" aria-hidden="true"></i> Secret Access Key</label>
                        <input type="password" x-model="s3.secret_access_key" placeholder="เว้นว่าง = ใช้ค่าเดิม"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm font-mono bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-earth-asia" aria-hidden="true"></i> Region</label>
                        <input type="text" x-model="s3.region" placeholder="ap-southeast-1"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-bucket" aria-hidden="true"></i> Bucket Name</label>
                        <input type="text" x-model="s3.bucket"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs text-tr-ink mb-1"><i class="fas fa-globe" aria-hidden="true"></i> Public URL (CDN/Static website)</label>
                        <input type="text" x-model="s3.public_url"
                               placeholder="https://my-bucket.s3.ap-southeast-1.amazonaws.com"
                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-sm bg-tr-surface">
                    </div>
                </div>
                <details class="mt-4">
                    <summary class="cursor-pointer text-sm font-medium text-tr-warning"><i class="fas fa-book" aria-hidden="true"></i> วิธีตั้งค่า AWS S3 (10 นาที)</summary>
                    <ol class="mt-3 ml-5 text-xs text-tr-ink list-decimal space-y-2">
                        <li>เข้า <a href="https://s3.console.aws.amazon.com/" target="_blank" class="text-tr-warning underline">AWS S3 Console</a></li>
                        <li>Create bucket → ตั้งชื่อ → region: <code>ap-southeast-1</code> (Singapore)</li>
                        <li>Permissions → ปิด "Block all public access" → Bucket Policy: อนุญาต public read สำหรับ object</li>
                        <li>IAM → Users → Create user → permission: <code>AmazonS3FullAccess</code> → จด Access Key + Secret</li>
                        <li>วางใน form → กด "ทดสอบ" → "บันทึก"</li>
                        <li><i class="fas fa-lightbulb" aria-hidden="true"></i> 5GB แรกฟรี/เดือน 12 เดือน · หลังนั้น ~$0.025/GB + $0.09/GB egress</li>
                    </ol>
                </details>
            </div>

            {{-- Action buttons --}}
            <div class="flex flex-wrap gap-2 mb-3">
                <button type="button" @click="testConnection()" :disabled="busy"
                        class="px-4 py-2 text-sm hover:opacity-90 disabled:opacity-50 text-white rounded-lg flex items-center gap-1 bg-tr-warning-fill">
                    <span x-show="!busy"><i class="fas fa-flask" aria-hidden="true"></i> ทดสอบการเชื่อมต่อ</span>
                    <span x-show="busy" x-cloak><i class="fas fa-hourglass-half" aria-hidden="true"></i> กำลังทดสอบ...</span>
                </button>
                <button type="button" @click="saveDriver()" :disabled="busy"
                        class="px-4 py-2 text-sm hover:bg-tr-primary-hover disabled:opacity-50 rounded-lg flex items-center gap-1 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก driver
                </button>
                <button type="button" @click="showMigrate = !showMigrate"
                        class="px-4 py-2 text-sm hover:bg-tr-primary-hover rounded-lg flex items-center gap-1 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-truck-arrow-right" aria-hidden="true"></i> ย้ายไฟล์เก่า
                </button>
            </div>

            {{-- Result message --}}
            <div x-show="message" x-cloak x-transition
                 :class="messageOk ? 'text-tr-success border-tr-success bg-tr-success-soft' : 'text-tr-danger border-tr-danger bg-tr-danger-soft'"
                 class="p-3 rounded-lg text-sm border" x-text="message"></div>

            {{-- Migrate section --}}
            <div x-show="showMigrate" x-cloak x-collapse class="mt-4 p-4 border border-tr-gold-line rounded-lg bg-tr-raised">
                <h4 class="font-semibold text-tr-ink mb-2"><i class="fas fa-truck-arrow-right" aria-hidden="true"></i> ย้ายไฟล์เก่าระหว่าง driver</h4>
                <p class="text-sm text-tr-muted mb-3">
                    ถ้าเปลี่ยน driver แล้ว ไฟล์เก่าจะอยู่ที่ driver เก่า — กดย้ายเพื่อ migrate ไฟล์ทั้งหมดไปยัง driver ใหม่
                </p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-2 mb-3">
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">จาก</label>
                        <select x-model="migrate.from" class="w-full px-3 py-2 border border-tr-field rounded text-sm bg-tr-surface">
                            <option value="local">Local</option>
                            <option value="r2">R2</option>
                            <option value="firebase">Firebase</option>
                            <option value="gcs">GCS</option>
                            <option value="s3">S3</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-tr-ink mb-1">ไป</label>
                        <select x-model="migrate.to" class="w-full px-3 py-2 border border-tr-field rounded text-sm bg-tr-surface">
                            <option value="local">Local</option>
                            <option value="r2">R2</option>
                            <option value="firebase">Firebase</option>
                            <option value="gcs">GCS</option>
                            <option value="s3">S3</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <label class="flex items-center text-sm">
                            <input type="checkbox" x-model="migrate.dryRun" class="mr-2 rounded">
                            <span class="text-tr-ink"><i class="fas fa-flask" aria-hidden="true"></i> Dry run (ไม่ย้ายจริง)</span>
                        </label>
                    </div>
                </div>
                <button type="button" @click="runMigrate()" :disabled="busy"
                        class="px-4 py-2 text-sm hover:bg-tr-primary-hover disabled:opacity-50 rounded bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-rocket" aria-hidden="true"></i> เริ่มย้าย
                </button>
                <pre x-show="migrateOutput" x-cloak class="mt-3 p-3 text-tr-gold text-xs font-mono rounded overflow-x-auto max-h-64 bg-tr-navy" x-text="migrateOutput"></pre>
            </div>
        </div> {{-- End Voice Storage --}}

        {{-- ===== 🙏 Satisfaction Detector (2026-05-07 Phase 2) ===== --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="engagement"
             x-data="{
                 satisfactionEnabled: {{ old('satisfaction_detection_enabled', $settings->satisfaction_detection_enabled ?? true) ? 'true' : 'false' }},
             }">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                    <i class="fas fa-hands-praying" aria-hidden="true"></i> Satisfaction Detector
                    <span class="text-xs font-normal text-tr-gold-ink">(ปิด session อบอุ่นเมื่อลูกค้าพอใจ)</span>
                </h3>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="hidden" name="satisfaction_detection_enabled" value="0">
                    <input type="checkbox" name="satisfaction_detection_enabled" value="1" x-model="satisfactionEnabled" class="sr-only peer">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-navy bg-tr-field"></div>
                </label>
            </div>

            <p class="text-sm text-tr-muted mb-4">
                ตรวจ "ขอบคุณ / พอแล้ว / ดีมาก / บาย" → ปิด session แบบอบอุ่น (ไม่เสนอบริการเพิ่ม)
            </p>

            <div x-show="satisfactionEnabled" x-cloak x-collapse>
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    <i class="fas fa-envelope" aria-hidden="true"></i> ข้อความปิด session (admin custom — เว้นว่าง = ใช้ default)
                </label>
                <textarea name="satisfaction_close_message" rows="4"
                          class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface"
                          placeholder="🌙 ขอบคุณ{name}ที่ไว้วางใจแม่หมอจันทรานะคะ&#10;&#10;ขอให้ดวงดาวคุ้มครอง พบเจอแต่สิ่งดี ๆ ✨&#10;หากต้องการปรึกษาเพิ่มเติมเมื่อใด แม่หมอพร้อมเสมอค่ะ 🙏">{{ old('satisfaction_close_message', $settings->satisfaction_close_message) }}</textarea>
                <p class="text-xs text-tr-muted mt-1">Variables: <code>{name}</code> = ชื่อลูกค้า (default 'เจ้าชะตา')</p>
            </div>
        </div> {{-- End Satisfaction Detector --}}

        {{-- ===== ⭐ Review Invite (2026-06-17) — ชวนรีวิวเพจ Facebook หลังดูดวงจบ ===== --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="engagement"
             x-data="{
                 reviewInviteEnabled: {{ old('review_invite_enabled', $settings->review_invite_enabled ?? false) ? 'true' : 'false' }},
             }">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                    <i class="fas fa-star" aria-hidden="true"></i> ชวนรีวิวเพจ Facebook
                    <span class="text-xs font-normal text-tr-warning">(ส่งลิงก์รีวิวหลังดูดวงจบ — เฉพาะลูกค้าจ่ายเงิน)</span>
                </h3>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="hidden" name="review_invite_enabled" value="0">
                    <input type="checkbox" name="review_invite_enabled" value="1" x-model="reviewInviteEnabled" class="sr-only peer">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-field"></div>
                </label>
            </div>

            <p class="text-sm text-tr-muted mb-4">
                เมื่อลูกค้าที่จ่ายเงิน (Celtic 99 / Deep 39) ดูดวงจบ — ระบบส่งปุ่มชวนรีวิว/แนะนำเพจ Facebook ให้อัตโนมัติ
                ต่อจากบทสรุป VIP (ส่งครั้งเดียวต่อบิล)
            </p>

            <div x-show="reviewInviteEnabled" x-cloak x-collapse class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        <i class="fas fa-link" aria-hidden="true"></i> ลิงก์รีวิว/แนะนำเพจ Facebook
                    </label>
                    <input type="url" name="review_facebook_url"
                           value="{{ old('review_facebook_url', $settings->review_facebook_url ?? '') }}"
                           class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface"
                           placeholder="https://www.facebook.com/yourpage/reviews/">
                    <p class="text-xs text-tr-muted mt-1">
                        เว้นว่าง = ใช้ลิงก์ default จากเพจจริงอัตโนมัติ
                        (<code>https://www.facebook.com/{Page ID}/reviews/</code>)
                    </p>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        <i class="fas fa-comment-dots" aria-hidden="true"></i> ข้อความชวนรีวิว (admin custom — เว้นว่าง = ใช้ default)
                    </label>
                    <textarea name="review_invite_text" rows="4"
                              class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface"
                              placeholder="🌟 ถ้าคำทำนายวันนี้ถูกใจ — แม่หมอขอแรง{name}ช่วยรีวิว/ให้กำลังใจที่เพจหน่อยนะคะ 💜&#10;&#10;รีวิวของ{name} = พลังให้แม่หมอได้ช่วยเหลือเจ้าชะตาท่านอื่นต่อไป ✨&#10;กดปุ่มด้านล่างเพื่อเขียนรีวิวได้เลยค่ะ 🙏">{{ old('review_invite_text', $settings->review_invite_text ?? '') }}</textarea>
                    <p class="text-xs text-tr-muted mt-1">Variables: <code>{name}</code> = ชื่อลูกค้า (default 'เจ้าชะตา')</p>
                </div>
            </div>
        </div> {{-- End Review Invite --}}

        {{-- Comment Engagement Settings --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="engagement">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink">
                    <i class="fas fa-comment-dots" aria-hidden="true"></i> ระบบทักลูกค้าจากคอมเม้นต์/ไลก์
                    <span class="ml-2 align-middle text-xs font-bold px-2 py-0.5 rounded text-tr-danger bg-tr-danger-soft">
                        สวิตช์แม่
                    </span>
                </h3>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="hidden" name="comment_engagement_enabled" value="0">
                    <input type="checkbox" name="comment_engagement_enabled" value="1"
                           {{ old('comment_engagement_enabled', $settings->comment_engagement_enabled) ? 'checked' : '' }}
                           class="sr-only peer"
                           x-model="commentEngagementEnabled">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-success-fill bg-tr-field"></div>
                </label>
            </div>

            {{-- 🚨 (2026-08-29) เขียนอธิบายไว้ตรงนี้ เพราะชื่อสวิตช์เดิม ("ระบบตอบคอมเม้นต์อัตโนมัติ")
                 ทำให้เข้าใจว่าคุมแค่การตอบใต้โพส → เจ้าของกดปิดเพื่อหยุดตอบคอมเมนต์
                 แต่มันเป็นสวิตช์ครอบ 3 จุด (FacebookWebhookController:642, :1828, ProcessCommentEngagement:116)
                 ⇒ DM ตายไปด้วยทั้งหมด 15 นาที ~270 คน ก่อนจะจับได้
                 อย่าลบกล่องอธิบายนี้ทิ้ง — มันคือสิ่งเดียวที่กันพลาดซ้ำ --}}
            <div class="mb-4 p-4 rounded-lg border border-tr-border bg-tr-sunken">
                <p class="text-sm font-semibold text-tr-ink mb-2">
                    สวิตช์นี้คือ <span class="text-tr-danger">เครื่องยนต์หลัก</span> — เปิดไว้เสมอ
                </p>
                <p class="text-sm text-tr-muted mb-2">
                    ปิดตัวนี้ = ตายทั้ง 3 อย่างพร้อมกัน ไม่ใช่แค่การตอบใต้โพส:
                </p>
                <ul class="text-sm text-tr-muted space-y-1 mb-3 ml-1">
                    <li>① <i class="fas fa-comment-dots" aria-hidden="true"></i> ตอบคอมเม้นต์ใต้โพสสาธารณะ</li>
                    <li>② <i class="fas fa-envelope" aria-hidden="true"></i> ทักแชทส่วนตัว (DM) คนที่มาคอมเม้นต์</li>
                    <li>③ <i class="fas fa-envelope" aria-hidden="true"></i> ทักแชทส่วนตัว (DM) คนที่กดไลก์/หัวใจโพส</li>
                </ul>
                <p class="text-sm text-tr-ink border-l-4 border-tr-warning px-3 py-2 rounded bg-tr-warning-soft">
                    <i class="fas fa-hand-point-right" aria-hidden="true"></i> <strong>อยากปิดแค่ "ตอบใต้โพส" แต่ให้ DM ทำงานต่อ?</strong><br>
                    อย่าปิดสวิตช์นี้ — เปิดค้างไว้ แล้วไปปิดสวิตช์ลูกชื่อ
                    <strong>"ตอบคอมเม้นต์สาธารณะ"</strong> ที่อยู่ข้างล่างแทน
                </p>
            </div>

            {{-- ⛔ สวิตช์แม่ถูกปิดอยู่ — เตือนให้ชัดว่าตอนนี้อะไรหยุดไปบ้าง + ทางออกที่ถูกต้อง
                 กล่องนี้ต้องอยู่ "นอก" x-show ของสวิตช์แม่ ไม่งั้นตอนปิดจะไม่มีอะไรโผล่ให้เห็นเลย
                 (บั๊กเดิม: ปิดแม่แล้วสวิตช์ลูกหายไปจากจอ = มองไม่เห็นว่ามีตัวที่ควรกด) --}}
            <div x-show="!commentEngagementEnabled" x-transition x-cloak
                 class="mb-4 p-4 rounded-lg border-2 border-tr-danger bg-tr-danger-soft">
                <p class="text-sm font-bold text-tr-danger mb-2">
                    <i class="fas fa-ban" aria-hidden="true"></i> ตอนนี้ปิดอยู่ — บอทหยุดทักลูกค้าใหม่ทั้งหมด
                </p>
                <ul class="text-sm text-tr-danger space-y-1 mb-3 ml-1">
                    <li><i class="fas fa-xmark" aria-hidden="true"></i> ไม่ตอบคอมเม้นต์ใต้โพส</li>
                    <li><i class="fas fa-xmark" aria-hidden="true"></i> <strong>ไม่ DM คนที่มาคอมเม้นต์</strong></li>
                    <li><i class="fas fa-xmark" aria-hidden="true"></i> <strong>ไม่ DM คนที่กดไลก์โพส</strong></li>
                    <li class="text-tr-success"><i class="fas fa-check" aria-hidden="true"></i> ลูกค้าที่ทักเข้ามาเอง ยังคุยกับบอทได้ปกติ (คนละระบบ)</li>
                </ul>
                <p class="text-sm text-tr-danger">
                    ถ้าตั้งใจจะปิดแค่การตอบใต้โพส → <strong>เปิดสวิตช์นี้กลับ</strong>
                    แล้วปิดสวิตช์ลูก "ตอบคอมเม้นต์สาธารณะ" ที่จะโผล่ขึ้นมาแทน
                </p>
            </div>

            <div x-show="commentEngagementEnabled" x-transition>
                {{-- 🚫 (2026-05-24) Sub-toggle: ตอบคอมเม้นต์สาธารณะ
                     Default: false — เดิมปิดเพราะ Page Token ยังไม่มี pages_manage_engagement (403 + เผา AI quota)

                     ✅ (2026-08-22) เงื่อนไขที่ทำให้ต้องปิดหมดไปแล้ว:
                        - App Review ผ่าน · token ออกใหม่ 2026-07-28 มี pages_manage_engagement ครบ
                        - ทดสอบยิงจริงบน prod แล้ว: POST /{post}/comments + /{comment}/comments = 200,
                          is_hidden=false, เห็นในลิสต์คอมเมนต์จริง (ทั้งโพสรูปและ Reel)
                        - เรื่องเผา quota แก้แล้วด้วยคลังสำเร็จรูป 100 ชุด + จำกัด AI ที่คีย์ Gemini ฟรีเท่านั้น

                     ⚠️ เงื่อนไขหมดไป ≠ สวิตช์เปิดเอง — ต้องมีคนมากดเปิด (เคยลืมมาแล้ว 3 รอบ) --}}

                {{-- 👍 (2026-11-22) สวิตช์กดถูกใจคอมเมนต์อัตโนมัติ — เดิมกดทุกคอมเมนต์โดยไม่มีสวิตช์
                     เจ้าของสั่งปิดไว้ก่อน (เหลือแค่ DM จากคอมเมนต์) — ไม่กระทบ DM --}}
                <div class="mb-4 p-4 rounded-lg border-2 border-tr-border bg-tr-sunken">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <div class="font-semibold text-tr-ink">
                                <i class="fas fa-thumbs-up" aria-hidden="true"></i> กดถูกใจคอมเมนต์อัตโนมัติ (Auto-like)
                                <span class="ml-1 align-middle text-xs font-bold px-2 py-0.5 rounded text-tr-success bg-tr-success-soft">
                                    ปิดตัวนี้ได้ ไม่กระทบ DM
                                </span>
                            </div>
                            <p class="text-xs text-tr-muted mt-1">
                                เปิด = เพจกดถูกใจทุกคอมเมนต์ของลูกค้าทันทีที่เข้ามา · ปิด = ไม่กดถูกใจ แต่ยังทัก DM ตามปกติ
                            </p>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer shrink-0">
                            <input type="hidden" name="enable_auto_like_comments" value="0">
                            <input type="checkbox" name="enable_auto_like_comments" value="1"
                                   {{ old('enable_auto_like_comments', $settings->enable_auto_like_comments ?? false) ? 'checked' : '' }}
                                   class="sr-only peer">
                            <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-field"></div>
                        </label>
                    </div>
                </div>

                <div class="mb-4 p-4 rounded-lg border-2"
                     :class="enablePublicCommentReply
                        ? 'border-tr-warning bg-tr-warning-soft'
                        : 'border-tr-info bg-tr-info-soft'">
                    <div class="flex items-center justify-between mb-2">
                        <div class="flex items-center gap-2">
                            <span class="text-lg"><i class="fas" aria-hidden="true" :class="enablePublicCommentReply ? 'fa-triangle-exclamation text-tr-warning' : 'fa-lock text-tr-muted'"></i></span>
                            <span class="font-semibold text-tr-ink">
                                ตอบคอมเม้นต์สาธารณะ (Public Comment Reply)
                                <span class="ml-1 align-middle text-xs font-bold px-2 py-0.5 rounded text-tr-success bg-tr-success-soft">
                                    ปิดตัวนี้ได้ ไม่กระทบ DM
                                </span>
                            </span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="hidden" name="enable_public_comment_reply" value="0">
                            <input type="checkbox" name="enable_public_comment_reply" value="1"
                                   {{ old('enable_public_comment_reply', $settings->enable_public_comment_reply ?? false) ? 'checked' : '' }}
                                   class="sr-only peer"
                                   x-model="enablePublicCommentReply">
                            <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-field"></div>
                        </label>
                    </div>
                    <div x-show="!enablePublicCommentReply" class="text-xs text-tr-info space-y-1">
                        <p><i class="fas fa-lock" aria-hidden="true"></i> <strong>ปิดอยู่</strong> — บอทไม่พิมพ์ตอบใต้โพส แต่ยังทักแชทส่วนตัวตามปกติ</p>
                        <p>• คอมเมนต์ลูกค้าจะไม่มีใครตอบเลย (ใต้โพสเงียบ)</p>
                        <p>• <i class="fas fa-circle-check" aria-hidden="true"></i> <strong>DM ยังทำงานเต็มที่</strong> — ทั้งคนคอมเม้นต์และคนกดไลก์ยังได้รับข้อความชวนดูดวง</p>
                        <p class="text-tr-info">
                            (นี่คือสวิตช์ที่ถูกต้องสำหรับ "ปิดการตอบคอมเมนต์" — ไม่ใช่สวิตช์แม่ด้านบน)
                        </p>
                    </div>
                    <div x-show="enablePublicCommentReply" class="text-xs text-tr-warning space-y-1">
                        <p><i class="fas fa-circle-check" aria-hidden="true"></i> <strong>เปิดอยู่</strong> — บอทตอบในคอมเม้นต์สาธารณะ + ส่ง DM</p>
                        <p>• <strong>คอมเมนต์สั้นทั่วไป</strong> → ตอบด้วยคลังสำเร็จรูป 100 ชุด (ไม่เสียค่า AI เลย)</p>
                        <p>• <strong>คนที่ยังไม่เคยคุยกับเรา</strong> → ได้ชุดที่ชวนกดไลก์/ติดตาม รับดวงฟรีรายวัน</p>
                        <p>• <strong>คนที่โต้ตอบแล้ว</strong> → ได้ชุดอวยพร/ขอบคุณ ไม่ชวนซ้ำ</p>
                        <p>• <strong>คำถาม หรือคอมเมนต์ยาวมีบริบท</strong> → ให้ AI เจนคำตอบ (<strong>Gemini คีย์ฟรีเท่านั้น</strong> ไม่มีคีย์ฟรีว่างจะตกไปใช้ชุดสำเร็จรูปแทน)</p>
                        <p>• แก้ข้อความในคลังได้เองที่ตาราง <code>fortune_comment_replies</code> ไม่ต้อง deploy</p>
                    </div>

                    {{-- 🔢 (2026-08-27) เพดานการตอบต่อคนต่อวัน — เดิมเป็นค่าคงที่ 5 ในโค้ด
                         เจ้าของสั่งให้ตั้งค่าได้ ⇒ ย้ายมาไว้ใน DB (ค่าเริ่มต้นคง 5 เท่าเดิม) --}}
                    <div x-show="enablePublicCommentReply" x-transition
                         class="mt-3 pt-3 border-t border-tr-warning">
                        <label class="block text-sm font-semibold text-tr-ink mb-1">
                            ตอบคนเดิมได้กี่ครั้งต่อวัน
                        </label>
                        <div class="flex items-center gap-2">
                            <input type="number" name="comment_public_reply_daily_cap" min="0" max="50"
                                   value="{{ old('comment_public_reply_daily_cap', $settings->comment_public_reply_daily_cap ?? 5) }}"
                                   class="w-24 px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-center bg-tr-surface">
                            <span class="text-sm text-tr-muted">ครั้ง / คน / 24 ชม.</span>
                        </div>
                        <div class="text-xs text-tr-muted mt-2 space-y-1">
                            <p>• คนเดิมเม้นต์หลายโพสต์ต้องได้คำตอบทุกโพสต์ — แต่มีเพดานกันดูเป็นบอท</p>
                            <p>• <strong>นับแยกรายเพจ</strong> เม้นต์ที่เพจอื่นไม่กินโควตาของเพจนี้</p>
                            <p>• <strong>0 = ไม่จำกัด</strong> (ถ้าจะปิดการตอบ ให้ใช้สวิตช์ด้านบน ไม่ใช่ใส่ 0)</p>
                            <p>• คนละกระเป๋ากับโควตา DM ซึ่งคุมไว้ที่ 1 ครั้ง/คน/24 ชม.</p>
                        </div>
                    </div>
                </div>

                {{-- 🖼️ (2026-05-24) Master Toggle: Image Vision (ครอบทุก provider)
                     Default: false — ปิด vision ทุก provider (OpenAI Celtic + Gemini classifier)
                     เมื่อ OFF: chatWithImage + chatWithImageGemini return null ทันที
                                → Celtic 99 vision read ปิด + slip auto-detect ปิด
                                → ลูกค้าต้องพิมพ์เลขบิล/จำนวนเงินเอง
                     เมื่อ ON: vision ทำงานปกติ (Celtic deep + slip classify routing) --}}
                <div class="mb-4 p-4 rounded-lg border-2"
                     :class="enableImageVision
                        ? 'border-tr-warning bg-tr-warning-soft'
                        : 'border-tr-success bg-tr-success-soft'">
                    <div class="flex items-center justify-between mb-2">
                        <div class="flex items-center gap-2">
                            <span class="text-lg"><i class="fas" aria-hidden="true" :class="enableImageVision ? 'fa-triangle-exclamation text-tr-warning' : 'fa-lock text-tr-muted'"></i></span>
                            <span class="font-semibold text-tr-ink">
                                บอทดูรูปลูกค้า (Image Vision) — ครอบทุก provider
                            </span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="hidden" name="enable_image_vision" value="0">
                            <input type="checkbox" name="enable_image_vision" value="1"
                                   {{ old('enable_image_vision', $settings->enable_image_vision ?? false) ? 'checked' : '' }}
                                   class="sr-only peer"
                                   x-model="enableImageVision">
                            <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-field"></div>
                        </label>
                    </div>
                    <div x-show="!enableImageVision" class="text-xs text-tr-success space-y-1">
                        <p><i class="fas fa-lock" aria-hidden="true"></i> <strong>ปิดอยู่ (แนะนำ)</strong> — บอทไม่วิเคราะห์รูปทุกประเภท ทุก provider</p>
                        <p>• <i class="fas fa-circle-check" aria-hidden="true"></i> <strong>OpenAI Vision ปิด</strong> — Celtic 99฿ ไม่วิเคราะห์รูปลูกค้า (ใช้ไพ่ + คำถามแทน)</p>
                        <p>• <i class="fas fa-circle-check" aria-hidden="true"></i> <strong>Gemini Classifier ปิด</strong> — ไม่มี <code>image_vision</code> token bleed (saved ~50K tok/วัน)</p>
                        <p>• <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <strong>Slip auto-detect ปิดด้วย</strong> — ลูกค้าต้องพิมพ์เลขบิล/จำนวนเงินเอง</p>
                        <p>• <i class="fas fa-circle-check" aria-hidden="true"></i> <strong>SMS payment matching ยังทำงาน</strong> — แค่ไม่อ่านรูปสลิป</p>
                    </div>
                    <div x-show="enableImageVision" class="text-xs text-tr-warning space-y-1">
                        <p><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <strong>เปิดอยู่</strong> — บอทดูรูปได้ทุก context (Celtic vision + slip classify)</p>
                        <p>• ใช้ OpenAI Vision (Celtic 99 paid customer ส่งรูป → AI วิเคราะห์ในบริบทไพ่)</p>
                        <p>• ใช้ Gemini Flash Lite (classify รูปทุกใบ → route slip/celtic/general/emoji)</p>
                        <p>• Cost: OpenAI ~$0.05-0.10/call | Gemini ~$0.00005/call</p>
                        <p>• <i class="fas fa-shield-halved" aria-hidden="true"></i> Gate <code>$hasActiveFortune</code> ยังทำงาน — chat ปกติไม่เรียก vision</p>
                    </div>
                </div>

                {{-- โหมดการทำงาน --}}
                <div class="mb-4" x-show="enablePublicCommentReply" x-transition>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        โหมดสร้างข้อความตอบคอมเม้นต์
                    </label>
                    <select name="comment_engagement_mode"
                            x-model="commentEngagementMode"
                            class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <option value="ai" {{ old('comment_engagement_mode', $settings->comment_engagement_mode) === 'ai' ? 'selected' : '' }}>
                            AI สร้างข้อความ - AI อ่านคอมเม้นต์แล้วสร้างข้อความชวนที่เหมาะกับบริบท
                        </option>
                        <option value="template" {{ old('comment_engagement_mode', $settings->comment_engagement_mode) === 'template' ? 'selected' : '' }}>
                            เทมเพลตคงที่ - ส่งข้อความเดิมทุกครั้ง (เร็วกว่า)
                        </option>
                    </select>
                </div>

                {{-- AI Mode: Prompt --}}
                <div x-show="enablePublicCommentReply && commentEngagementMode === 'ai'" x-transition class="mb-4">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        AI Prompt (คำสั่งสำหรับ AI สร้างข้อความชวน)
                    </label>
                    <textarea name="comment_engagement_prompt" rows="8"
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line font-mono text-sm bg-tr-surface"
                              placeholder="ใช้ค่าเริ่มต้น (ถ้าว่าง)">{{ old('comment_engagement_prompt', $settings->comment_engagement_prompt) }}</textarea>
                    <p class="text-xs text-tr-muted mt-1">Placeholders: {comment} = ข้อความคอมเม้นต์, {name} = ชื่อผู้คอมเม้นต์, {profile_info} = ข้อมูลโปรไฟล์ (เพศ/วันเกิด) | เว้นว่างเพื่อใช้ค่าเริ่มต้น</p>
                </div>

                {{-- Template Mode: Comment Reply --}}
                <div x-show="enablePublicCommentReply && commentEngagementMode === 'template'" x-transition class="mb-4">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        เทมเพลตตอบคอมเม้นต์
                    </label>
                    <textarea name="comment_reply_template" rows="2"
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                              placeholder="สวัสดีค่ะคุณ {name} 🔮 สนใจดูดวงไหมคะ? ทักมาใน inbox ได้เลยนะคะ ✨">{{ old('comment_reply_template', $settings->comment_reply_template) }}</textarea>
                    <p class="text-xs text-tr-muted mt-1">Placeholders: {name} = ชื่อ, {comment} = ข้อความคอมเม้นต์ | เว้นว่างเพื่อใช้ค่าเริ่มต้น</p>
                </div>

                {{-- Template Mode: DM Message --}}
                <div x-show="commentEngagementMode === 'template'" x-transition class="mb-4">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        เทมเพลตข้อความ inbox
                    </label>
                    <textarea name="comment_dm_template" rows="6"
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                              placeholder="สวัสดีค่ะคุณ {name} 🔮✨ ลองพิมพ์ &quot;ดูดวง&quot; ได้เลยค่ะ!">{{ old('comment_dm_template', $settings->comment_dm_template) }}</textarea>
                    <p class="text-xs text-tr-muted mt-1">Placeholders: {name} = ชื่อ, {comment} = ข้อความคอมเม้นต์ | เว้นว่างเพื่อใช้ค่าเริ่มต้น</p>
                </div>

                {{-- Info Box --}}
                <div class="rounded-lg p-4 bg-tr-info-soft">
                    <p class="text-sm text-tr-info">
                        <i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>วิธีทำงาน:</strong> เมื่อมีคนคอมเม้นต์อะไรก็ได้ในโพสต์ของเพจ (ยกเว้นคำสั่ง "ดูดวง") ระบบจะ:
                    </p>
                    <ul class="text-sm text-tr-info mt-2 ml-4 list-disc">
                        <li>ตอบคอมเม้นต์สั้นๆ ชวนดูดวง</li>
                        <li>ส่งข้อความส่วนตัว (inbox) พร้อมปุ่ม Quick Reply "ดูดวง" / "ดูดวงละเอียด"</li>
                        <li>ดึงโปรไฟล์ผู้คอมเม้นต์ (ชื่อ/เพศ/วันเกิด) มาใช้ประกอบ</li>
                        <li>ไม่ engage ซ้ำคนเดิมในโพสต์เดิม</li>
                        <li>ไม่ตอบคอมเม้นต์ที่เพจเป็นคนโพสต์เอง</li>
                    </ul>
                </div>
            </div>
        </div>

        {{-- Usage Settings --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="service">
            <h3 class="text-xl font-bold text-tr-ink mb-4">
                <i class="fas fa-gear" aria-hidden="true"></i> การตั้งค่าการใช้งานพื้นฐาน
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                {{-- 🌐 (2026-11-03) ย้ายลูกค้า Facebook ไปเว็บจันทราทั้งหมด (FB แบนเพจที่มีสลิปในแชท) --}}
                @php
                    $fbWebOnlyOn = (bool) old('facebook_web_only', $settings->facebook_web_only ?? false);
                    $fbWebOnlySince = $settings->fb_web_only_since ?? null;
                    $fbStatus = $fbWebOnlyStatus ?? ['open_fb_bills' => null, 'web_invites' => null, 'override_pages' => null];
                    $fbNum = fn ($v) => $v === null ? '—' : number_format((int) $v);
                    $fbConfirmOn = "เปิด “ย้ายลูกค้า Facebook ไปเว็บ”?\n\n"
                        ."• ลูกค้า FB จะไม่ได้ดูดวง ไม่ได้บิล ไม่ได้ QR ในแชทอีก ทุกคนถูกพาไปห้องแม่หมอบนเว็บจันทรา\n"
                        ."• ไม่มีทางถอยให้ลูกค้าขอดูในแชท\n"
                        ."• LINE ไม่เปลี่ยน\n\n"
                        .'ควรรัน fortune:fb-web-only-preflight ให้ได้ 0 blocker และ fortune:web-only-cutover ก่อน';
                    $fbConfirmOff = "ปิด “ย้ายลูกค้า Facebook ไปเว็บ”?\n\n"
                        ."บอทจะกลับไปออกบิล ส่ง QR และรับสลิปในแชท FB ได้อีก ซึ่งเสี่ยงให้เพจโดนแบน\n"
                        .'ใช้เป็นสวิตช์ฉุกเฉินของทีมเท่านั้น';
                @endphp
                <div class="md:col-span-3 rounded-xl border-2 p-4 transition"
                     x-data="{
                         on: @js($fbWebOnlyOn),
                         async toggle(e) {
                             {{-- คืนค่าเดิมไว้ก่อน เปลี่ยนเมื่อกดยืนยันแล้วเท่านั้น --}}
                             const box = e.target, want = box.checked;
                             box.checked = ! want;
                             if (await trAsk(want ? @js($fbConfirmOn) : @js($fbConfirmOff), { tone: 'danger' })) {
                                 box.checked = want;
                             }
                             this.on = box.checked;
                         },
                     }"
                     :class="on ? 'border-tr-info bg-tr-info-soft' : 'border-tr-border bg-tr-surface'">
                    <label class="block text-sm font-bold text-tr-ink mb-1">
                        <i class="fas fa-globe" aria-hidden="true"></i> ย้ายลูกค้า Facebook ไปเว็บจันทราทั้งหมด
                    </label>
                    <p class="text-xs text-tr-muted mb-3">
                        ห้ามดูดวงและห้ามรับเงินในแชท Facebook — ทุกคนถูกชวนเข้า “ห้องแม่หมอ” บนเว็บ ล็อกอินให้อัตโนมัติด้วยตัวตน FB เดิม
                        และแม่หมอบนเว็บคุยต่อจากเรื่องในแชทได้
                        <br><i class="fas fa-circle-check" aria-hidden="true"></i> LINE ไม่เปลี่ยน · <i class="fas fa-circle-check" aria-hidden="true"></i> สายงานและค่าแนะนำเดินตามเดิม · <i class="fas fa-ban" aria-hidden="true"></i> ไม่มีทางถอยให้ลูกค้าขอดูในแชท FB
                    </p>

                    {{-- hidden 0 ต้องมาก่อน checkbox — ไม่งั้นเอาติ๊กออกแล้วค่าไม่ถูกบันทึก --}}
                    <input type="hidden" name="facebook_web_only" value="0">
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-tr-border cursor-pointer hover:border-tr-info transition bg-tr-surface">
                        <input type="checkbox" name="facebook_web_only" value="1"
                               {{ $fbWebOnlyOn ? 'checked' : '' }}
                               @change="toggle($event)"
                               class="w-5 h-5 text-tr-info rounded focus:ring-tr-gold-line">
                        <span class="text-sm text-tr-ink">เปิดโหมดย้ายลูกค้า Facebook ไปเว็บ</span>
                    </label>

                    <p x-show="on" class="mt-2 text-xs text-tr-info border border-tr-info rounded px-2 py-1 bg-tr-info-soft">
                        <i class="fas fa-globe" aria-hidden="true"></i> เปิดอยู่{{ $fbWebOnlySince ? ' ตั้งแต่ '.$fbWebOnlySince->format('d/m/Y H:i') : '' }}
                        — ของที่ลูกค้าจ่ายแล้วยังส่งต่อในแชท FB จนจบ บิลที่ค้างจ่ายหมดอายุเอง
                        <br>หลังเปิดครั้งแรก รัน <code class="font-mono">php artisan fortune:web-only-cutover --refresh-profile</code> เพื่อเปลี่ยนเมนู Messenger ทุกเพจ
                    </p>
                    <p x-show="! on" class="mt-2 text-xs text-tr-muted border border-tr-border rounded px-2 py-1 bg-tr-sunken">
                        ปิดอยู่ — แชท FB ทำงานตามโหมดบอทด้านล่าง
                        <br>ก่อนเปิด: <code class="font-mono">php artisan fortune:fb-web-only-preflight</code> (ต้องได้ 0 blocker)
                        → <code class="font-mono">php artisan fortune:web-only-cutover</code> (ดูตัวเลข แล้วค่อย --execute)
                    </p>

                    <div class="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
                        <div class="rounded-lg border border-tr-border px-3 py-2 bg-tr-surface">
                            <div class="text-tr-muted">บิล FB ที่ยังค้างจ่าย</div>
                            <div class="text-base font-bold text-tr-ink">{{ $fbNum($fbStatus['open_fb_bills']) }}</div>
                        </div>
                        <div class="rounded-lg border px-3 py-2 {{ ($fbStatus['web_invites'] ?? 0) > 0 ? 'border-tr-border bg-tr-surface' : 'border-tr-danger bg-tr-danger-soft' }}">
                            <div class="text-tr-muted">ข้อความ DM ชุดเว็บที่ใช้ได้</div>
                            <div class="text-base font-bold text-tr-ink">{{ $fbNum($fbStatus['web_invites']) }}</div>
                        </div>
                        <div class="rounded-lg border px-3 py-2 {{ ($fbStatus['override_pages'] ?? 0) > 0 ? 'border-tr-danger bg-tr-danger-soft' : 'border-tr-border bg-tr-surface' }}">
                            <div class="text-tr-muted">เพจสาขาที่เขียนทับค่าคอม/ตอบใต้คอมเมนต์</div>
                            <div class="text-base font-bold text-tr-ink">{{ $fbNum($fbStatus['override_pages']) }}</div>
                        </div>
                    </div>
                </div>

                {{-- 🎁 (2026-05-03) ระบบใหม่: ทำนายฟรี 1 ใบ ครั้งเดียว/platform --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-gift" aria-hidden="true"></i> ทำนายฟรี 1 ใบ (ครั้งแรก/ลูกค้า)
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-tr-border cursor-pointer hover:border-tr-warning transition bg-tr-surface">
                        <input type="checkbox" name="enable_free_card_reading" value="1"
                               {{ old('enable_free_card_reading', $settings->enable_free_card_reading ?? true) ? 'checked' : '' }}
                               class="w-5 h-5 text-tr-warning rounded focus:ring-tr-gold-line">
                        <span class="text-sm text-tr-ink">เปิดระบบทำนายฟรี 1 ใบ</span>
                    </label>
                    <p class="mt-2 text-xs text-tr-muted">
                        เปิด → ลูกค้าใหม่ครั้งแรก/platform เห็นปุ่ม "🎁 ทำนายฟรี (1 ใบ)" ใน DM แรก
                        <br>กดปุ่ม → จั่วไพ่ 1 ใบ + Gemini ทำนายสถานการณ์ปัจจุบัน + ชวนซื้อ 39/99 เนียน
                        <br>ปฏิเสธ → คำลา + ปรัชญาชีวิต (ไม่ฮาร์ดเซล)
                    </p>
                    @if(($settings->enable_free_card_reading ?? true))
                        <p class="mt-2 text-xs text-tr-success border border-tr-success rounded px-2 py-1 bg-tr-success-soft">
                            <i class="fas fa-circle-check" aria-hidden="true"></i> เปิดสิทธิ์ฟรี — ลูกค้าใหม่ทุกคนได้ทำนาย 1 ใบฟรี <strong>ครั้งเดียวต่อท่าน</strong>
                        </p>
                    @else
                        <p class="mt-2 text-xs font-medium text-tr-warning border border-tr-warning rounded px-2 py-1 bg-tr-warning-soft">
                            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ปิดอยู่ — ลูกค้าใหม่จะเห็นแค่ 39฿ / 99฿ (ไม่มีปุ่มฟรี)
                        </p>
                    @endif
                </div>

                {{-- 🔀 (2026-07-26) โหมดบอท — ดักหน้าแชท FB พาไปดูดวงฟรีที่เว็บ/LINE --}}
                @php
                    $tpMode = old('fortune_bot_mode', $settings->fortune_bot_mode ?? 'classic');
                    $tpIsTransfer = $tpMode === 'transfer';
                    // 🌙 (2026-07-31) โหมด DM ดูดวงรายวัน
                    $tpIsDaily = $tpMode === 'daily';
                @endphp
                <div class="md:col-span-2 rounded-xl border-2 {{ $tpIsTransfer ? 'border-tr-gold-line' : ($tpIsDaily ? 'border-tr-warning' : 'border-tr-border') }} p-4 bg-tr-surface">
                    <label class="block text-sm font-bold text-tr-ink mb-1">
                        <i class="fas fa-shuffle" aria-hidden="true"></i> โหมดบอท (ช่องทางให้บริการ)
                    </label>
                    <p class="text-xs text-tr-muted mb-3">
                        เลือกว่าลูกค้าที่ทักเข้ามาทาง Facebook จะได้รับบริการที่ไหน
                        <br><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ลูกค้าที่มีบิลค้าง / จ่ายแล้วรอคำทำนาย / กำลังเปิดไพ่ จะไม่ถูกดักทุกกรณี
                    </p>

                    <select name="fortune_bot_mode"
                            class="w-full md:w-auto px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <option value="classic" {{ $tpMode === 'classic' ? 'selected' : '' }}>
                            classic — ให้บริการในแชท FB เหมือนเดิมทุกอย่าง
                        </option>
                        <option value="transfer" {{ $tpIsTransfer ? 'selected' : '' }}>
                            transfer — พาลูกค้าไปดูดวงฟรีที่เว็บจันทรา / LINE
                        </option>
                        <option value="daily" {{ $tpIsDaily ? 'selected' : '' }}>
                            daily — DM ชวนบอกวันเกิด รับคำทำนายรายวันฟรี
                        </option>
                    </select>

                    @if($tpIsDaily)
                        <p class="mt-2 text-xs text-tr-warning border border-tr-warning rounded px-2 py-1 bg-tr-warning-soft">
                            <i class="fas fa-moon" aria-hidden="true"></i> โหมดดูดวงรายวันทำงานอยู่ — DM จะชวนลูกค้าบอกวันเกิดเพื่อรับคำทำนายวันนี้ฟรี
                            พอลูกค้าตอบกลับ ระบบจะแยกเองว่าเป็นวันในสัปดาห์หรือวันเดือนปีเต็ม แล้วส่งดวงของวันนั้นให้
                            <br>ทำงานทั้ง Facebook และ LINE — ถ้าเปิด “ย้ายลูกค้า Facebook ไปเว็บ” ฝั่ง FB จะไม่ทำนายในแชท (LINE ยังได้ดวงรายวันตามเดิม)
                        </p>
                    @elseif($tpIsTransfer)
                        <p class="mt-2 text-xs text-tr-gold-ink border border-tr-gold-line rounded px-2 py-1 bg-tr-raised">
                            <i class="fas fa-shuffle" aria-hidden="true"></i> โหมด transfer ทำงานอยู่ — ลูกค้า FB ที่ขอดูดวงจะได้กล่องพาไปเว็บ/LINE
                            แทนการทำนายในแชท (คนที่ทำไม่เป็นจริง ๆ ยังได้ดูในแชทตามจำนวนครั้งที่ตั้งไว้)
                        </p>
                    @else
                        <p class="mt-2 text-xs text-tr-muted border border-tr-border rounded px-2 py-1 bg-tr-sunken">
                            โหมดปกติ — ยังไม่มีอะไรเปลี่ยน ทุกอย่างทำงานในแชท FB เหมือนเดิม
                        </p>
                    @endif

                    @if($fbWebOnlyOn)
                        <p class="mt-2 text-xs font-medium text-tr-info border border-tr-info rounded px-2 py-1 bg-tr-info-soft">
                            <i class="fas fa-globe" aria-hidden="true"></i> เปิด “ย้ายลูกค้า Facebook ไปเว็บ” อยู่ — ลูกค้า FB ไปเว็บทั้งหมดไม่ว่าเลือกโหมดไหน
                            และช่อง “พยายามพาไปกี่ครั้ง” / “จำขอดูในแชท FB” / “เปิดกี่ %” ด้านล่าง <strong>ไม่มีผลกับลูกค้า FB</strong>
                        </p>
                    @endif

                    {{-- 🎁 (2026-08-28) สวิตช์ระบบชวนรับดวงรายวันฟรี --}}
                    @php
                        // ยังไม่ migrate = null → ต้องอ่านเป็น "เปิด" (ตรงกับ isDailyFreeHoroscopeEnabled)
                        $tpDailyFree = (bool) old('daily_free_horoscope_enabled', $settings->daily_free_horoscope_enabled ?? true);
                    @endphp
                    <div class="mt-4 rounded-xl border-2 {{ $tpDailyFree ? 'border-tr-success' : 'border-tr-danger' }} p-4 bg-tr-sunken">
                        <label class="block text-sm font-bold text-tr-ink mb-1">
                            <i class="fas fa-gift" aria-hidden="true"></i> ระบบชวนรับดวงรายวันฟรี
                        </label>
                        {{-- hidden 0 ต้องมาก่อน checkbox — ไม่งั้นเอาติ๊กออกแล้วค่าไม่ถูกบันทึก --}}
                        <input type="hidden" name="daily_free_horoscope_enabled" value="0">
                        <label class="flex items-center gap-3 p-3 rounded-lg border border-tr-border cursor-pointer hover:border-tr-warning transition bg-tr-surface">
                            <input type="checkbox" name="daily_free_horoscope_enabled" value="1"
                                   {{ $tpDailyFree ? 'checked' : '' }}
                                   class="w-5 h-5 text-tr-warning rounded focus:ring-tr-gold-line">
                            <span class="text-sm text-tr-ink">เปิดให้ DM ชวนลูกค้ารับดวงรายวันฟรี</span>
                        </label>

                        @if($tpDailyFree)
                            <p class="mt-2 text-xs text-tr-success border border-tr-success rounded px-2 py-1 bg-tr-success-soft">
                                <i class="fas fa-circle-check" aria-hidden="true"></i> เปิดอยู่ — DM ตอบคอมเมนต์/กดไลก์ จะชวนบอกวันเกิดรับดวงฟรี
                                และยื่นการ์ด <i class="fas fa-gift" aria-hidden="true"></i> รับดวงฟรีประจำวัน ตามปกติ
                            </p>
                        @else
                            <p class="mt-2 text-xs font-medium text-tr-danger border border-tr-danger rounded px-2 py-1 bg-tr-danger-soft">
                                <i class="fas fa-ban" aria-hidden="true"></i> ปิดอยู่ — DM จะใช้ <strong>ชุดข้อความชวนดูดวงชุดแรก</strong> อย่างเดียว
                                ไม่พูดถึงดวงฟรี ไม่ยื่นการ์ดฟรี ไม่ถามวันเกิด
                            </p>
                        @endif

                        <p class="mt-2 text-xs text-tr-muted">
                            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <strong>ปิดแล้วลูกค้ายังรับดวงฟรีเองได้</strong> — คนที่พิมพ์ "ดูดวงฟรี" / "ขอดวงรายวัน"
                            เข้ามาเอง ยังได้ดวงประจำวันเกิด + การ์ด 7 วันเกิด ครบเหมือนเดิม
                            <br>สวิตช์นี้ปิดแค่ <strong>"การชวน"</strong> ฝั่ง DM ที่เรายิงออกไปเท่านั้น ไม่ได้ปิดตัวบริการ
                            <br><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ปุ่มดวงฟรีที่ส่งออกไปแล้วในแชทเก่า ยังกดใช้ได้ตามปกติ (ไม่ทำปุ่มตาย)
                        </p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">
                                ส่งกล่องพาไปซ้ำได้ทุกกี่ชั่วโมง
                            </label>
                            <input type="number" name="transfer_box_cooldown_hours" min="0" max="720"
                                   value="{{ old('transfer_box_cooldown_hours', $settings->transfer_box_cooldown_hours ?? 24) }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">กันลูกค้าประจำที่ทักบ่อยรำคาญ (0 = ส่งได้ทุกครั้ง)</p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">
                                พยายามพาไปกี่ครั้ง ก่อนยอมให้ดูในแชท FB
                            </label>
                            <input type="number" name="transfer_fallback_attempts" min="0" max="20"
                                   value="{{ old('transfer_fallback_attempts', $settings->transfer_fallback_attempts ?? 3) }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">
                                ลูกค้าที่ทำเว็บ/ไลน์ไม่เป็น จะถูกถามความสมัครใจแล้วเปิดบิลให้ในแชท (0 = ไม่ยอมเลย)
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">
                                จำ "ขอดูในแชท FB" กี่วัน
                            </label>
                            <input type="number" name="transfer_fallback_days" min="1" max="365"
                                   value="{{ old('transfer_fallback_days', $settings->transfer_fallback_days ?? 30) }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">ยืนยันครั้งเดียวแล้วไม่ต้องถามซ้ำ</p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">
                                เปิดให้ลูกค้ากี่ % (ทดลองทีละกลุ่ม)
                            </label>
                            <input type="number" name="transfer_rollout_percent" min="0" max="100"
                                   value="{{ old('transfer_rollout_percent', $settings->transfer_rollout_percent ?? 100) }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">
                                100 = ทุกคน · ใส่ 10 เพื่อลองกับ 10% ก่อนแล้วเทียบยอดขาย (คนเดิมได้ผลเดิมทุกครั้ง)
                            </p>
                        </div>
                    </div>
                </div>

                {{-- 🌐 ปลายทาง: ปุ่มดูดวงฟรีบนเว็บ (magic link → จันทรา.online) --}}
                <div class="md:col-span-2 rounded-xl border border-tr-border p-4 bg-tr-surface">
                    <label class="block text-sm font-bold text-tr-ink mb-1">
                        <i class="fas fa-globe" aria-hidden="true"></i> ปุ่มดูดวงฟรีบนเว็บจันทรา
                    </label>
                    {{-- hidden 0 ต้องมาก่อน checkbox — ไม่งั้นเอาติ๊กออกแล้วค่าไม่ถูกบันทึก --}}
                    <input type="hidden" name="enable_web_fortune_button" value="0">
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-tr-border cursor-pointer hover:border-tr-warning transition bg-tr-surface">
                        <input type="checkbox" name="enable_web_fortune_button" value="1"
                               {{ old('enable_web_fortune_button', $settings->enable_web_fortune_button ?? false) ? 'checked' : '' }}
                               class="w-5 h-5 text-tr-warning rounded focus:ring-tr-gold-line">
                        <span class="text-sm text-tr-ink">เปิดปุ่ม/ลิงก์พาไปดูดวงฟรีบนเว็บ</span>
                    </label>
                    <p class="mt-2 text-xs text-tr-muted">
                        ลูกค้ากดปุ่ม → ระบบล็อกอินให้อัตโนมัติด้วยบัญชีเดิม (ไม่ต้องสมัคร ไม่ต้องกรอกอะไร)
                        → เปิดไพ่ 1 ใบ ทำนายสั้น ๆ ให้ฟรีที่เว็บ แล้วชวนเปิดไพ่ชุดเต็ม
                        <br>ปิดอยู่ = ปุ่มไม่โผล่ และลิงก์ที่ส่งไปแล้วจะพาไปหน้าเข้าสู่ระบบเฉย ๆ (ไม่ dead-end)
                    </p>

                    <div class="mt-3">
                        <label class="block text-xs font-medium text-tr-ink mb-1">
                            URL ปลายทาง (เว้นว่างไว้ = ใช้ค่าปกติของเว็บจันทรา)
                        </label>
                        <input type="url" name="web_fortune_sso_url" placeholder="https://xn--82c4af5bzdj.online/auth/thaiprompt/redirect"
                               value="{{ old('web_fortune_sso_url', $settings->web_fortune_sso_url ?? '') }}"
                               class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                    </div>
                </div>

                {{-- 🎁 คำทำนายฟรีของบอท: ความยาว + รอบแจกใหม่ --}}
                <div class="md:col-span-2 rounded-xl border border-tr-border p-4 bg-tr-surface">
                    <label class="block text-sm font-bold text-tr-ink mb-3">
                        <i class="fas fa-gift" aria-hidden="true"></i> คำทำนายฟรีของบอท (FB / LINE)
                    </label>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">
                                ความยาวคำทำนายฟรี (ตัวอักษร)
                            </label>
                            <input type="number" name="free_card_max_chars" min="0" max="2000"
                                   value="{{ old('free_card_max_chars', $settings->free_card_max_chars ?? 0) }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">
                                0 = ยาวแบบเดิม (1,500-2,000 ตัว) · ใส่ 500 = สั้นแบบเดียวกับดูดวงฟรีบนเว็บ
                                <br>สั้นกว่า = ค่า AI ถูกกว่า และลูกค้าอยากดูต่อมากกว่า
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">
                                แจกสิทธิ์ดูฟรีใหม่ทุกคน ตั้งแต่เวลา
                            </label>
                            <input type="datetime-local" name="free_card_regrant_at"
                                   value="{{ old('free_card_regrant_at', optional($settings->free_card_regrant_at)->format('Y-m-d\TH:i')) }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">
                                ตั้งเวลาปัจจุบัน = ลูกค้าที่เคยใช้สิทธิ์ฟรีไปแล้ว <strong>ได้สิทธิ์ใหม่ทุกคนทันที</strong>
                                <br>เว้นว่าง = ใช้กติกาเดิม (ฟรีครั้งเดียวตลอดชีพต่อช่องทาง)
                            </p>
                        </div>
                    </div>

                    {{-- 🔀 (2026-07-28) กันเคสเปิดโหมดแล้วลืมสวิตช์ฟรี จนขา LINE ตายเงียบ --}}
                    <div class="mt-4 rounded-lg border border-tr-warning p-3 bg-tr-warning-soft">
                        <p class="text-xs text-tr-warning">
                            <strong><i class="fas fa-circle-info" aria-hidden="true"></i> โหมด "พาไปเว็บ/LINE" เปิดคำทำนายฟรีบน LINE ให้อัตโนมัติ</strong>
                            — ไม่ต้องไปเปิดสวิตช์ "ระบบทำนายฟรี" ที่การ์ดอื่นอีก
                            (โหมดเดิมยังใช้สวิตช์นั้นตามปกติ)
                            <br>ก่อนเปิดจริง ให้รันตรวจความพร้อม:
                            <code class="px-1 py-0.5 rounded bg-tr-warning-soft">php artisan fortune:transfer-preflight</code>
                        </p>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ราคาดูดวงพื้นฐาน/ครั้ง (บาท)
                    </label>
                    <input type="number" name="reading_price" min="0" step="0.01"
                           value="{{ old('reading_price', $settings->reading_price) }}"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    <p class="mt-1 text-xs text-tr-muted">0 = ฟรี (ใช้ร่วมกับจำนวนฟรี/วัน)</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        QR Code ชำระเงิน
                    </label>
                    <input type="file" name="payment_qr_image" accept="image/*"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    @if($settings->payment_qr_image)
                        <p class="mt-1 text-xs text-tr-success">มี QR Code อยู่แล้ว</p>
                    @endif
                </div>
            </div>

            {{-- 📰 (2026-05-03) บริบทข่าวบ้านเมืองสำหรับทำนายฟรี --}}
            <div class="mt-6">
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    <i class="fas fa-newspaper" aria-hidden="true"></i> บริบทข่าว/เหตุการณ์บ้านเมืองปัจจุบัน (ใช้กับทำนายฟรี)
                </label>
                <textarea name="free_card_news_context" rows="3"
                          placeholder="เช่น: เศรษฐกิจชะลอตัว, การเลือกตั้งใกล้, น้ำมันแพง, ดอกเบี้ยขึ้น"
                          class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">{{ old('free_card_news_context', $settings->free_card_news_context ?? '') }}</textarea>
                <p class="mt-1 text-xs text-tr-muted">
                    <i class="fas fa-lightbulb" aria-hidden="true"></i> AI Gemini จะ inject บริบทนี้ลง prompt ทำนายฟรี เพื่อให้คำทำนายผูกกับยุคปัจจุบัน
                    <br>เว้นว่าง = ใช้ความรู้ทั่วไปของ AI เอง
                </p>
            </div>

            {{-- โหมดแสดงช่องทางชำระเงิน --}}
            <div class="mt-6">
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    <i class="fas fa-credit-card" aria-hidden="true"></i> โหมดแสดงช่องทางชำระเงิน
                </label>
                <p class="text-xs text-tr-muted mb-3">
                    เลือกช่องทางชำระเงินที่จะแสดงให้ลูกค้าเห็นในข้อความชำระเงิน (ช่วยหลีกเลี่ยง Facebook ตรวจจับเรื่องการเงิน)
                </p>
                <div class="space-y-2">
                    <label class="flex items-center gap-3 p-3 rounded-lg border cursor-pointer transition {{ ($settings->payment_display_mode ?? 'both') === 'both' ? 'border-tr-info bg-tr-info-soft' : 'border-tr-border hover:bg-tr-sunken' }}">
                        <input type="radio" name="payment_display_mode" value="both"
                            {{ ($settings->payment_display_mode ?? 'both') === 'both' ? 'checked' : '' }}
                            class="text-tr-info focus:ring-tr-gold-line">
                        <div>
                            <span class="text-sm font-medium text-tr-ink"><i class="fas fa-building-columns" aria-hidden="true"></i> โอนเงิน + พร้อมเพย์</span>
                            <p class="text-xs text-tr-muted">แสดงทั้งเลขบัญชีธนาคารและพร้อมเพย์</p>
                        </div>
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border cursor-pointer transition {{ ($settings->payment_display_mode ?? 'both') === 'bank_only' ? 'border-tr-info bg-tr-info-soft' : 'border-tr-border hover:bg-tr-sunken' }}">
                        <input type="radio" name="payment_display_mode" value="bank_only"
                            {{ ($settings->payment_display_mode ?? 'both') === 'bank_only' ? 'checked' : '' }}
                            class="text-tr-info focus:ring-tr-gold-line">
                        <div>
                            <span class="text-sm font-medium text-tr-ink"><i class="fas fa-building-columns" aria-hidden="true"></i> โอนเงินเท่านั้น</span>
                            <p class="text-xs text-tr-muted">แสดงเฉพาะเลขบัญชีธนาคาร (ไม่แสดงพร้อมเพย์)</p>
                        </div>
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border cursor-pointer transition {{ ($settings->payment_display_mode ?? 'both') === 'promptpay_only' ? 'border-tr-info bg-tr-info-soft' : 'border-tr-border hover:bg-tr-sunken' }}">
                        <input type="radio" name="payment_display_mode" value="promptpay_only"
                            {{ ($settings->payment_display_mode ?? 'both') === 'promptpay_only' ? 'checked' : '' }}
                            class="text-tr-info focus:ring-tr-gold-line">
                        <div>
                            <span class="text-sm font-medium text-tr-ink"><i class="fas fa-mobile-screen" aria-hidden="true"></i> พร้อมเพย์เท่านั้น</span>
                            <p class="text-xs text-tr-muted">แสดงเฉพาะพร้อมเพย์ (ไม่แสดงเลขบัญชี — เลี่ยง FB ตรวจจับ)</p>
                        </div>
                    </label>
                </div>
            </div>

            {{-- 🔍 (2026-05-16) Fuzzy Payment Match — รับโอนยอดไม่ตรง --}}
            <div class="mt-6 p-4 rounded-xl border border-tr-warning bg-tr-warning-soft"
                 x-data="{ enabled: {{ ($settings->enable_fuzzy_payment_match ?? false) ? 'true' : 'false' }} }">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <label class="block text-sm font-bold text-tr-ink">
                            <i class="fas fa-magnifying-glass" aria-hidden="true"></i> รับโอนยอดไม่ตรง (Fuzzy Payment Match)
                        </label>
                        <p class="text-xs text-tr-muted mt-1">
                            Auto-approve บิลที่ลูกค้าโอนยอดใกล้เคียง — ลูกค้าโอน 39.00 แทน 39.37 ก็ผ่านได้
                        </p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="enable_fuzzy_payment_match" value="0">
                        <input type="checkbox" name="enable_fuzzy_payment_match" value="1"
                               x-model="enabled"
                               class="sr-only peer">
                        <div class="w-11 h-6 peer-focus:ring-2 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-field"></div>
                    </label>
                </div>

                <div x-show="enabled" x-cloak x-transition class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 mt-4">
                    <div>
                        <label class="block text-xs font-medium text-tr-ink mb-1">
                            รับขาดได้ (บาท)
                        </label>
                        <input type="number" name="fuzzy_underpay_max_baht" step="0.01" min="0" max="100"
                               value="{{ $settings->fuzzy_underpay_max_baht ?? 1.00 }}"
                               class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">เช่น 1 = ลูกค้าโอนขาดได้ ≤ 1 บาท (39.37 → 39.00)</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-tr-ink mb-1">
                            รับเกินได้ (บาท)
                        </label>
                        <input type="number" name="fuzzy_overpay_max_baht" step="0.01" min="0" max="500"
                               value="{{ $settings->fuzzy_overpay_max_baht ?? 11.00 }}"
                               class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">เช่น 11 = ลูกค้าโอนเกินได้ ≤ 11 บาท (99 → 110)</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-tr-ink mb-1">
                            ช่วงเวลาตรวจ (นาที)
                        </label>
                        <input type="number" name="fuzzy_window_minutes" step="1" min="5" max="1440"
                               value="{{ $settings->fuzzy_window_minutes ?? 60 }}"
                               class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">SMS หลังบิลถูกสร้าง — default 60 นาที</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-tr-ink mb-1">
                            ชื่อผู้โอนต้องตรง (%)
                        </label>
                        <input type="number" name="fuzzy_name_auto_threshold" step="1" min="0" max="100"
                               value="{{ $settings->fuzzy_name_auto_threshold ?? 70 }}"
                               class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">% similar กับชื่อ Facebook — default 70%</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-tr-ink mb-1">
                            แจ้ง admin ถ้า delta &gt; (บาท)
                        </label>
                        <input type="number" name="fuzzy_admin_alert_above_baht" step="0.01" min="0" max="1000"
                               value="{{ $settings->fuzzy_admin_alert_above_baht ?? 5.00 }}"
                               class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <p class="text-xs text-tr-muted mt-1">ส่ง LINE OA เตือน admin ถ้าส่วนต่าง &gt; ค่านี้</p>
                    </div>
                </div>

                <div x-show="enabled" x-cloak class="mt-3 p-3 rounded-lg text-xs text-tr-info bg-tr-info-soft">
                    <i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>วิธีทำงาน:</strong> เมื่อ SMS เข้าและไม่พบ UPA ตรง ระบบจะค้นบิล pending ในช่วงเวลา {{ $settings->fuzzy_window_minutes ?? 60 }} นาที
                    → ถ้า delta อยู่ในกรอบ (-{{ $settings->fuzzy_underpay_max_baht ?? 1 }} ถึง +{{ $settings->fuzzy_overpay_max_baht ?? 11 }})
                    + ชื่อผู้โอนตรงพอ ({{ $settings->fuzzy_name_auto_threshold ?? 70 }}%) → auto-approve
                </div>
            </div>

            {{-- 🌍 (2026-06-03) เปิด/ปิดบริการลูกค้าต่างประเทศ (เช่น ลาว) --}}
            <div class="mt-6 p-4 rounded-xl border border-tr-info bg-tr-info-soft">
                <div class="flex items-center justify-between mb-2">
                    <div class="pr-3">
                        <label class="block text-sm font-bold text-tr-ink">
                            <i class="fas fa-earth-asia" aria-hidden="true"></i> เปิดบริการลูกค้าต่างประเทศ
                        </label>
                        <p class="text-xs text-tr-muted mt-1">
                            <strong>เปิด</strong> = ลูกค้าทุกประเทศสร้างบิลได้ &nbsp;•&nbsp; <strong>ปิด</strong> = ลูกค้าที่ระบบตรวจว่าเป็นต่างชาติ (พิมพ์/ชื่อเป็นภาษาลาว) จะขึ้นว่า “ยังไม่เปิดบริการในประเทศของคุณ” และไม่สร้างบิล
                        </p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer shrink-0">
                        <input type="hidden" name="enable_foreign_customer_service" value="0">
                        <input type="checkbox" name="enable_foreign_customer_service" value="1"
                               {{ ($settings->enable_foreign_customer_service ?? true) ? 'checked' : '' }}
                               class="sr-only peer">
                        <div class="w-11 h-6 peer-focus:ring-2 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-info-fill bg-tr-field"></div>
                    </label>
                </div>
                <p class="text-[11px] text-tr-muted">
                    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ตรวจจากสคริปต์ภาษาลาวในข้อความ/ชื่อโปรไฟล์ (เหตุผล: QR/พร้อมเพย์เป็นของไทย ลูกค้าต่างชาติจ่ายไม่ได้ → บิลค้างรก) — ลูกค้าไทยไม่ได้รับผลกระทบ
                </p>
            </div>

            {{-- 🧾 (2026-05-31) SlipOK ตรวจสลิป — fallback เมื่อ SMS ไม่เข้า --}}
            <div class="mt-6 p-4 rounded-xl border border-tr-success bg-tr-success-soft"
                 x-data="{
                     enabled: {{ ($settings->enable_slipok_verify ?? false) ? 'true' : 'false' }},
                     testing: false, testMsg: '', testOk: false,
                     testConn() {
                         this.testing = true; this.testMsg = '';
                         fetch('{{ route('admin.fortune.settings.test-slipok') }}', {
                             method: 'POST',
                             headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                             body: JSON.stringify({ slipok_branch_id: (this.$refs.branch?.value || ''), slipok_api_key: (this.$refs.apikey?.value || '') })
                         }).then(r => r.json()).then(d => {
                             this.testOk = !!d.success;
                             this.testMsg = d.success
                                 ? ('' + (d.message || 'เชื่อมต่อสำเร็จ') + ' • โควตาเหลือ ' + (d.quota ?? '-'))
                                 : ('' + (d.message || 'ไม่สำเร็จ'));
                         }).catch(e => { this.testOk = false; this.testMsg = '' + e.message; })
                           .finally(() => { this.testing = false; });
                     }
                 }">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <label class="block text-sm font-bold text-tr-ink">
                            <i class="fas fa-receipt" aria-hidden="true"></i> ตรวจสลิปด้วย SlipOK (สำรองเมื่อ SMS ไม่เข้า)
                        </label>
                        <p class="text-xs text-tr-muted mt-1">
                            ลูกค้าส่งสลิป → ถ้า SMS ยังไม่ตัดบิลใน 1 นาที (หรือลูกค้าทักถาม) ระบบจะเอาสลิปไปตรวจกับธนาคารผ่าน SlipOK — โอนจริงก็ตัดบิลให้เลย
                        </p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="enable_slipok_verify" value="0">
                        <input type="checkbox" name="enable_slipok_verify" value="1"
                               x-model="enabled"
                               class="sr-only peer">
                        <div class="w-11 h-6 peer-focus:ring-2 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-success-fill bg-tr-field"></div>
                    </label>
                </div>

                {{-- สถานะ key ที่ "บันทึกแล้ว" จริง (กันสับสน: ปุ่มทดสอบไม่ได้บันทึก) --}}
                @if(($settings->enable_slipok_verify ?? false) && empty($settings->slipok_api_key))
                    <div class="mb-3 p-2.5 rounded-lg text-xs text-tr-danger font-medium bg-tr-danger-soft">
                        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> เปิดใช้งานแล้ว แต่ <strong>ยังไม่ได้บันทึก API Key</strong> — กรอก API Key ด้านล่าง แล้วกดปุ่ม <strong>"<i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า"</strong> ด้านล่างสุด (การกด "ทดสอบ" อย่างเดียว <u>ไม่ได้บันทึก</u>)
                    </div>
                @elseif(! empty($settings->slipok_api_key))
                    <div class="mb-3 text-xs text-tr-success font-medium"><i class="fas fa-key" aria-hidden="true"></i> API Key: บันทึกแล้ว <i class="fas fa-check" aria-hidden="true"></i> (Branch: {{ $settings->slipok_branch_id ?: '-' }})</div>
                @endif

                <div x-show="enabled" x-cloak x-transition class="space-y-3 mt-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">Branch ID</label>
                            <input type="text" name="slipok_branch_id" x-ref="branch"
                                   value="{{ $settings->slipok_branch_id }}"
                                   placeholder="เช่น 12345"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <p class="text-xs text-tr-muted mt-1">รหัสสาขาจาก SlipOK (อยู่ใน URL)</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">API Key (x-authorization)</label>
                            <input type="password" name="slipok_api_key" x-ref="apikey" value="" autocomplete="new-password"
                                   placeholder="{{ $settings->slipok_api_key ? '•••••• (เก็บไว้แล้ว — เว้นว่างถ้าไม่เปลี่ยน)' : 'วาง API Key ที่นี่' }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <p class="text-xs text-tr-muted mt-1">เก็บแบบเข้ารหัส — ไม่แสดงกลับ</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">ยอดขั้นต่ำที่อนุมัติ (บาท)</label>
                            <input type="number" name="slipok_min_amount" step="0.01" min="0" max="100000"
                                   value="{{ $settings->slipok_min_amount ?? 99 }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <p class="text-xs text-tr-muted mt-1">ต้องโอนไม่ต่ำกว่านี้ — default 99 (ยอดเกินผ่านได้)</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">หน่วงก่อนตรวจ (วินาที)</label>
                            <input type="number" name="slipok_fallback_delay_seconds" step="1" min="10" max="600"
                                   value="{{ $settings->slipok_fallback_delay_seconds ?? 60 }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <p class="text-xs text-tr-muted mt-1">รอ SMS ตัดก่อน — default 60 วิ (ประหยัดโควตา)</p>
                        </div>
                    </div>

                    {{-- 🛡️ (2026-06-04) Flood guard — กันคนส่งสลิป/บิลปลอมรัวๆ ดูดโควต้า SlipOK ฟรี --}}
                    <div class="mt-3 p-3 rounded-lg border border-tr-warning bg-tr-warning-soft">
                        <p class="text-xs font-semibold text-tr-warning mb-2"><i class="fas fa-shield-halved" aria-hidden="true"></i> กันสลิปปลอมรัวๆ (กันดูดโควต้า)</p>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-tr-ink mb-1">เพดานตรวจต่อคน (ครั้ง)</label>
                                <input type="number" name="slipok_max_checks_per_user" step="1" min="0" max="50"
                                       value="{{ $settings->slipok_max_checks_per_user ?? 2 }}"
                                       class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                <p class="text-xs text-tr-muted mt-1">เกินแล้วหยุดยิง → ให้แอดมินตรวจ — 0 = ไม่จำกัด (default 2)</p>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-tr-ink mb-1">หน้าต่างนับเพดาน (ชม.)</label>
                                <input type="number" name="slipok_check_window_hours" step="1" min="1" max="168"
                                       value="{{ $settings->slipok_check_window_hours ?? 24 }}"
                                       class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                <p class="text-xs text-tr-muted mt-1">นับเพดานภายในกี่ ชม. (default 24)</p>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-tr-ink mb-1">ก่อกวนกี่รอบ → แบน</label>
                                <input type="number" name="slipok_ban_after_rounds" step="1" min="0" max="10"
                                       value="{{ $settings->slipok_ban_after_rounds ?? 2 }}"
                                       class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                <p class="text-xs text-tr-muted mt-1">เกินเพดานซ้ำกี่รอบแล้วแบนอัตโนมัติ — 0 = ไม่แบน (default 2)</p>
                            </div>
                        </div>
                        <p class="text-xs text-tr-warning mt-2">
                            <i class="fas fa-lightbulb" aria-hidden="true"></i> 1 คนตรวจสลิปได้ {{ $settings->slipok_max_checks_per_user ?? 2 }} ครั้ง/{{ $settings->slipok_check_window_hours ?? 24 }} ชม. — เกินแล้วส่งให้แอดมินตรวจยอดเอง (รูปเดิมส่งซ้ำไม่นับ). ก่อกวนครบ {{ $settings->slipok_ban_after_rounds ?? 2 }} รอบ → แบนอัตโนมัติ (ยกเว้นเคยจ่ายจริง)
                        </p>
                    </div>

                    <label class="flex items-center gap-2 text-sm text-tr-ink">
                        <input type="hidden" name="slipok_use_log" value="0">
                        <input type="checkbox" name="slipok_use_log" value="1"
                               {{ ($settings->slipok_use_log ?? true) ? 'checked' : '' }}
                               class="rounded border-tr-field text-tr-success focus:ring-tr-gold-line">
                        เปิด log mode — กันสลิปซ้ำ + เช็คบัญชีผู้รับอัตโนมัติ + ส่งสลิปซ้ำไม่กินโควตา <strong>(แนะนำเปิด)</strong>
                    </label>

                    {{-- 💎 (2026-06-07) Auto-provision — ลูกค้าโอนก่อนสร้างบิล/QR --}}
                    <div class="p-3 rounded-lg border border-tr-gold-line bg-tr-raised">
                        <label class="flex items-start gap-2 text-sm text-tr-ink">
                            <input type="hidden" name="slipok_auto_provision" value="0">
                            <input type="checkbox" name="slipok_auto_provision" value="1"
                                   {{ ($settings->slipok_auto_provision ?? true) ? 'checked' : '' }}
                                   class="mt-0.5 rounded border-tr-field text-tr-gold-ink focus:ring-tr-gold-line">
                            <span>
                                <i class="fas fa-gem" aria-hidden="true"></i> <strong>เปิดบิลให้อัตโนมัติเมื่อลูกค้าโอนก่อนสร้างบิล/QR</strong>
                                <span class="block text-xs text-tr-muted mt-1">
                                    ลูกค้าโอนเงิน + ส่งสลิปมาทั้งที่ยังไม่มีบิล → ถ้าสลิปจริง + เข้าบัญชีร้าน + ยอด ≥ {{ number_format($settings->slipok_min_amount ?? 99, 0) }} + ไม่ใช่สลิปซ้ำ
                                    → ระบบสร้างบิล Celtic + เปิดไพ่ให้เองทันที (โอนขาด → เครดิตไว้ + บอกยอดที่ขาด) — <strong>แอดมินไม่ต้องมานั่งจัดการเอง</strong>
                                </span>
                                <span class="block text-xs text-tr-warning mt-1">
                                    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ปิดสวิตช์นี้ = กลับไปโหมดเดิม (ตรวจสลิปแล้วส่งให้แอดมินจัดการ)
                                </span>
                            </span>
                        </label>
                    </div>

                    <div class="flex items-center gap-3 flex-wrap">
                        <button type="button" @click="testConn()" :disabled="testing"
                                class="inline-flex items-center gap-1 px-4 py-2 text-sm font-medium text-white hover:opacity-90 rounded-lg transition disabled:opacity-50 bg-tr-success-fill">
                            <span x-show="!testing"><i class="fas fa-plug" aria-hidden="true"></i> ทดสอบ + เช็คโควตา</span>
                            <span x-show="testing"><i class="fas fa-hourglass-half" aria-hidden="true"></i> กำลังเช็ค...</span>
                        </button>
                        <span x-show="testMsg" x-text="testMsg" :class="testOk ? 'text-tr-success' : 'text-tr-danger'" class="text-sm font-medium"></span>
                    </div>
                </div>

                <div x-show="enabled" x-cloak class="mt-3 p-3 rounded-lg text-xs text-tr-info bg-tr-info-soft">
                    <i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>ลำดับการตัดบิล:</strong> SMS checker ตัดก่อนเสมอ (ฟรี) → ถ้าไม่ตัดใน {{ $settings->slipok_fallback_delay_seconds ?? 60 }} วินาที หรือลูกค้าทักถาม
                    → SlipOK ตรวจสลิป → <strong>โอนจริง + เข้าบัญชีเรา + ยอด ≥ {{ number_format($settings->slipok_min_amount ?? 99, 0) }}</strong> → ตัดบิลให้ทันที
                    <br><i class="fas fa-lock" aria-hidden="true"></i> สมัคร + ดู Branch ID / API Key ที่ <a href="https://slipok.com" target="_blank" class="underline">slipok.com</a> แล้วลงทะเบียนบัญชีรับเงินในระบบ SlipOK ให้ตรงกับบัญชีร้าน
                </div>
            </div>

            {{-- 🏦 (2026-07-14) KBank ตรวจสลิป — provider ตัวที่ 2 (ยิงถาม ledger ของ KBank ตรง) --}}
            <div class="mt-6 p-4 rounded-xl border border-tr-info bg-tr-info-soft"
                 x-data="{
                     enabled: {{ ($settings->enable_kbank_verify ?? false) ? 'true' : 'false' }},
                     testing: false, testMsg: '', testOk: false,
                     testConn() {
                         this.testing = true; this.testMsg = '';
                         fetch('{{ route('admin.fortune.settings.test-kbank') }}', {
                             method: 'POST',
                             headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                             body: JSON.stringify({
                                 kbank_env: (this.$refs.env?.value || ''),
                                 kbank_base_url: (this.$refs.baseurl?.value || ''),
                                 kbank_consumer_id: (this.$refs.cid?.value || ''),
                                 kbank_consumer_secret: (this.$refs.csecret?.value || '')
                             })
                         }).then(r => r.json()).then(d => {
                             this.testOk = !!d.success;
                             this.testMsg = (d.message || (d.success ? 'สำเร็จ' : 'ไม่สำเร็จ')) + (d.env ? ' (' + d.env + ')' : '');
                         }).catch(e => { this.testOk = false; this.testMsg = '' + e.message; })
                           .finally(() => { this.testing = false; });
                     }
                 }">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <label class="block text-sm font-bold text-tr-ink">
                            <i class="fas fa-building-columns" aria-hidden="true"></i> ตรวจสลิปด้วย KBank API (provider ตัวที่ 2)
                        </label>
                        <p class="text-xs text-tr-muted mt-1">
                            ยิงถาม ledger ของ KBank โดยตรง (OAuth2 + Two-Way SSL) — เหมาะกับเงินเข้าบัญชี KBank และไม่กินโควตา SlipOK
                        </p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="enable_kbank_verify" value="0">
                        <input type="checkbox" name="enable_kbank_verify" value="1"
                               x-model="enabled"
                               class="sr-only peer">
                        <div class="w-11 h-6 peer-focus:ring-2 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-info-fill bg-tr-field"></div>
                    </label>
                </div>

                {{-- แจ้งสถานะการตั้งค่าที่ "บันทึกแล้ว" จริง --}}
                @if(($settings->enable_kbank_verify ?? false) && empty($settings->kbank_consumer_secret))
                    <div class="mb-3 p-2.5 rounded-lg text-xs text-tr-danger font-medium bg-tr-danger-soft">
                        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> เปิดใช้งานแล้ว แต่ <strong>ยังไม่ได้บันทึก Consumer Secret</strong> — กรอกด้านล่าง แล้วกด <strong>"<i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า"</strong> ด้านล่างสุด (การกด "ทดสอบ" อย่างเดียว <u>ไม่ได้บันทึก</u>)
                    </div>
                @elseif(! empty($settings->kbank_consumer_secret))
                    <div class="mb-3 text-xs text-tr-info font-medium"><i class="fas fa-key" aria-hidden="true"></i> Consumer Secret: บันทึกแล้ว <i class="fas fa-check" aria-hidden="true"></i> (Consumer ID: {{ $settings->kbank_consumer_id ?: '-' }} · env: {{ $settings->kbank_env ?? 'sandbox' }})</div>
                @endif

                {{-- 🚧 หมายเหตุ Phase 1 — พร้อมกรอก+ทดสอบ แต่ยังไม่ตัดบิลจริง --}}
                <div class="mb-3 p-2.5 rounded-lg text-xs text-tr-warning bg-tr-warning-soft">
                    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ตอนนี้เปิดให้ <strong>กรอกค่า + ทดสอบการเชื่อมต่อ (ขอ token)</strong> ได้ก่อน — <strong>ยังไม่นำไปตัดบิลจริง</strong>
                    จนกว่าจะทดสอบ sandbox ผ่าน + ยืนยัน endpoint/field แล้วเปิดใช้งานจริงในขั้นถัดไป
                </div>

                <div x-show="enabled" x-cloak x-transition class="space-y-3 mt-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">สภาพแวดล้อม (Environment)</label>
                            <select name="kbank_env" x-ref="env"
                                    class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                <option value="sandbox" {{ ($settings->kbank_env ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Sandbox (ทดสอบ)</option>
                                <option value="production" {{ ($settings->kbank_env ?? 'sandbox') === 'production' ? 'selected' : '' }}>Production (ใช้งานจริง)</option>
                            </select>
                            <p class="text-xs text-tr-muted mt-1">เริ่มที่ Sandbox ก่อนเสมอ — Production บังคับ Two-Way SSL (cert)</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">ยอดขั้นต่ำที่อนุมัติ (บาท)</label>
                            <input type="number" name="kbank_min_amount" step="0.01" min="0" max="100000"
                                   value="{{ $settings->kbank_min_amount ?? 99 }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <p class="text-xs text-tr-muted mt-1">ต้องโอนไม่ต่ำกว่านี้ — default 99</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">Consumer ID (Key)</label>
                            <input type="text" name="kbank_consumer_id" x-ref="cid"
                                   value="{{ $settings->kbank_consumer_id }}"
                                   placeholder="Consumer Key จาก KBank API Portal"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">Consumer Secret</label>
                            <input type="password" name="kbank_consumer_secret" x-ref="csecret" value="" autocomplete="new-password"
                                   placeholder="{{ $settings->kbank_consumer_secret ? '•••••• (เก็บไว้แล้ว — เว้นว่างถ้าไม่เปลี่ยน)' : 'วาง Consumer Secret ที่นี่' }}"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <p class="text-xs text-tr-muted mt-1">เก็บแบบเข้ารหัส — ไม่แสดงกลับ</p>
                        </div>
                    </div>

                    {{-- 🔐 Two-Way SSL (mTLS) — path ของ client cert / key บนเซิร์ฟเวอร์ --}}
                    <div class="mt-3 p-3 rounded-lg border border-tr-info bg-tr-info-soft">
                        <p class="text-xs font-semibold text-tr-info mb-2"><i class="fas fa-lock" aria-hidden="true"></i> Two-Way SSL (mTLS) — จำเป็นสำหรับ Production</p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-tr-ink mb-1">Client Cert Path (.pem/.crt)</label>
                                <input type="text" name="kbank_cert_path"
                                       value="{{ $settings->kbank_cert_path }}"
                                       placeholder="เช่น /home/.../storage/app/kbank/client.crt"
                                       class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-tr-ink mb-1">Private Key Path (.key)</label>
                                <input type="text" name="kbank_cert_key_path"
                                       value="{{ $settings->kbank_cert_key_path }}"
                                       placeholder="เช่น /home/.../storage/app/kbank/client.key"
                                       class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-tr-ink mb-1">Private Key Passphrase</label>
                                <input type="password" name="kbank_cert_password" value="" autocomplete="new-password"
                                       placeholder="{{ $settings->kbank_cert_password ? '•••••• (เก็บไว้แล้ว — เว้นว่างถ้าไม่เปลี่ยน)' : 'เว้นว่างถ้า key ไม่มีรหัส' }}"
                                       class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                <p class="text-xs text-tr-muted mt-1">เก็บแบบเข้ารหัส</p>
                            </div>
                        </div>
                        <p class="text-xs text-tr-warning mt-2">
                            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> อัปโหลดไฟล์ cert/key ไว้บนเซิร์ฟเวอร์ (นอก public) แล้วใส่ path เต็มที่นี่ — ไฟล์ต้องอ่านได้โดย user ที่รันเว็บ
                        </p>
                    </div>

                    {{-- ⚙️ Advanced — override endpoint (เผื่อ KBank เปลี่ยน) --}}
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">Verify Path</label>
                            <input type="text" name="kbank_verify_path"
                                   value="{{ $settings->kbank_verify_path ?? '/v1/verslip/kbank/verify' }}"
                                   placeholder="/v1/verslip/kbank/verify"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <p class="text-xs text-tr-muted mt-1">endpoint ตรวจสลิป — ยืนยันกับหน้า exercise จริง</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">Base URL (override)</label>
                            <input type="text" name="kbank_base_url" x-ref="baseurl"
                                   value="{{ $settings->kbank_base_url }}"
                                   placeholder="เว้นว่าง = เลือกอัตโนมัติจาก env"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <p class="text-xs text-tr-muted mt-1">ปกติเว้นว่าง (sandbox/prod ตั้งให้อัตโนมัติ)</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 flex-wrap">
                        <button type="button" @click="testConn()" :disabled="testing"
                                class="inline-flex items-center gap-1 px-4 py-2 text-sm font-medium hover:bg-tr-primary-hover rounded-lg transition disabled:opacity-50 bg-tr-primary text-tr-on-primary">
                            <span x-show="!testing"><i class="fas fa-plug" aria-hidden="true"></i> ทดสอบการเชื่อมต่อ (ขอ token)</span>
                            <span x-show="testing"><i class="fas fa-hourglass-half" aria-hidden="true"></i> กำลังเช็ค...</span>
                        </button>
                        <span x-show="testMsg" x-text="testMsg" :class="testOk ? 'text-tr-info' : 'text-tr-danger'" class="text-sm font-medium"></span>
                    </div>
                </div>

                <div x-show="enabled" x-cloak class="mt-3 p-3 rounded-lg text-xs text-tr-info bg-tr-info-soft">
                    <i class="fas fa-lightbulb" aria-hidden="true"></i> <strong>ขั้นตอนเปิดใช้:</strong> (1) สมัคร/ลงทะเบียนแอปที่ <a href="https://apiportal.kasikornbank.com" target="_blank" class="underline">apiportal.kasikornbank.com</a> → ได้ Consumer Key/Secret
                    (2) ขอ cert Two-Way SSL (สำหรับ production) (3) กรอกค่า + กดทดสอบใน Sandbox ให้ผ่านก่อน
                    <br><i class="fas fa-building-columns" aria-hidden="true"></i> ต่างจาก SlipOK: KBank ต้องถอด QR จากสลิปเอง (ระบบรองรับผ่าน khanamiryan/zbar) และแม่นสุดเมื่อบัญชีรับเงินเป็น <strong>KBank</strong>
                </div>
            </div>

            {{-- บัญชีธนาคารสำหรับระบบดูดวง (CRUD) --}}
            <div class="mt-6" x-data="fortuneBankAccounts()">
                <div class="flex items-center justify-between mb-3">
                    <label class="block text-sm font-medium text-tr-ink">
                        <i class="fas fa-building-columns" aria-hidden="true"></i> บัญชีธนาคารสำหรับระบบดูดวง
                    </label>
                    <button type="button" @click="showAddForm = !showAddForm"
                            class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-white hover:opacity-90 rounded-lg transition bg-tr-success-fill">
                        <span x-text="showAddForm ? 'ปิด' : '+ เพิ่มบัญชีใหม่'"></span>
                    </button>
                </div>
                <p class="text-xs text-tr-muted mb-3">
                    จัดการบัญชีธนาคารที่จะแสดงให้ลูกค้าเมื่อต้องชำระเงินดูดวง (แยกจากอีคอมเมิร์ช)
                </p>

                {{-- ข้อความแจ้งเตือน --}}
                <div x-show="alertMessage" x-cloak x-transition
                     :class="alertType === 'success' ? 'border-tr-success text-tr-success bg-tr-success-soft' : 'border-tr-danger text-tr-danger bg-tr-danger-soft'"
                     class="p-3 rounded-lg border text-sm mb-3">
                    <span x-text="alertMessage"></span>
                </div>

                {{-- ฟอร์มเพิ่มบัญชีใหม่ --}}
                <div x-show="showAddForm" x-cloak x-transition
                     class="p-4 mb-4 rounded-lg border border-tr-info bg-tr-info-soft">
                    <h4 class="text-sm font-semibold text-tr-ink mb-3">เพิ่มบัญชีธนาคารใหม่</h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">ธนาคาร</label>
                            <select x-model="newAccount.bank_code" @change="updateBankName()"
                                    class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                <option value="">-- เลือกธนาคาร --</option>
                                @foreach($supportedBanks ?? [] as $code => $name)
                                    <option value="{{ $code }}" data-name="{{ $name }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">เลขบัญชี</label>
                            <input type="text" x-model="newAccount.account_number" placeholder="เช่น 123-4-56789-0"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">ชื่อบัญชี</label>
                            <input type="text" x-model="newAccount.account_name" placeholder="เช่น นายสมชาย ใจดี"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-tr-ink mb-1">พร้อมเพย์ (ถ้ามี)</label>
                            <input type="text" x-model="newAccount.promptpay_id" placeholder="เช่น 0812345678"
                                   class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        </div>
                    </div>
                    <div class="flex items-center justify-between mt-3">
                        <label class="flex items-center gap-2">
                            <input type="checkbox" x-model="newAccount.sms_checker_enabled"
                                   class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken">
                            <span class="text-xs text-tr-ink">เปิด SMS Checker (ตรวจสอบยอดโอนอัตโนมัติ)</span>
                        </label>
                        <div class="flex gap-2">
                            <button type="button" @click="showAddForm = false"
                                    class="px-3 py-1.5 text-xs text-tr-muted hover:text-tr-ink transition">
                                ยกเลิก
                            </button>
                            <button type="button" @click="addAccount()" :disabled="saving"
                                    class="px-4 py-1.5 text-xs font-medium hover:bg-tr-primary-hover rounded-lg transition disabled:opacity-50 bg-tr-primary text-tr-on-primary">
                                <span x-show="!saving"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</span>
                                <span x-show="saving">กำลังบันทึก...</span>
                            </button>
                        </div>
                    </div>
                </div>

                {{-- รายการบัญชี --}}
                <div class="space-y-2">
                    <template x-for="account in accounts" :key="account.id">
                        <div class="p-3 rounded-lg border transition"
                             :class="account.selected
                                 ? 'border-tr-info bg-tr-info-soft'
                                 : 'border-tr-border'">

                            {{-- โหมดแสดงผล --}}
                            <div x-show="editingId !== account.id" class="flex items-start gap-3">
                                <input type="checkbox"
                                       :name="'fortune_bank_account_ids[]'"
                                       :value="account.id"
                                       x-model="account.selected"
                                       class="mt-1 w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken">
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="text-sm font-medium text-tr-ink" x-text="account.bank_name"></span>
                                        <template x-if="account.sms_checker_enabled">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium text-tr-success bg-tr-success-soft">
                                                <i class="fas fa-mobile-screen" aria-hidden="true"></i> SMS Checker
                                            </span>
                                        </template>
                                    </div>
                                    <div class="text-xs text-tr-muted mt-1">
                                        เลขบัญชี: <span x-text="account.account_number"></span> |
                                        ชื่อ: <span x-text="account.account_name"></span>
                                        <template x-if="account.promptpay_id">
                                            <span> | พร้อมเพย์: <span x-text="account.promptpay_id"></span></span>
                                        </template>
                                    </div>
                                </div>
                                <div class="flex gap-1 shrink-0">
                                    <button type="button" @click="startEdit(account)"
                                            class="p-1.5 text-tr-info hover:bg-tr-info-soft rounded transition"
                                            title="แก้ไข">
                                        <i class="fas fa-pen" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" @click="deleteAccount(account)"
                                            class="p-1.5 text-tr-danger hover:bg-tr-danger-soft rounded transition"
                                            title="ลบ">
                                        <i class="fas fa-trash" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            {{-- โหมดแก้ไข --}}
                            <div x-show="editingId === account.id" x-cloak>
                                <h4 class="text-sm font-semibold text-tr-ink mb-3">แก้ไขบัญชี</h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-medium text-tr-ink mb-1">ธนาคาร</label>
                                        <select x-model="editData.bank_code" @change="updateEditBankName()"
                                                class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                            @foreach($supportedBanks ?? [] as $code => $name)
                                                <option value="{{ $code }}">{{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-tr-ink mb-1">เลขบัญชี</label>
                                        <input type="text" x-model="editData.account_number"
                                               class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-tr-ink mb-1">ชื่อบัญชี</label>
                                        <input type="text" x-model="editData.account_name"
                                               class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-tr-ink mb-1">พร้อมเพย์</label>
                                        <input type="text" x-model="editData.promptpay_id"
                                               class="w-full px-3 py-2 text-sm border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                    </div>
                                </div>
                                <div class="flex items-center justify-between mt-3">
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" x-model="editData.sms_checker_enabled"
                                               class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken">
                                        <span class="text-xs text-tr-ink">เปิด SMS Checker</span>
                                    </label>
                                    <div class="flex gap-2">
                                        <button type="button" @click="editingId = null"
                                                class="px-3 py-1.5 text-xs text-tr-muted hover:text-tr-ink transition">
                                            ยกเลิก
                                        </button>
                                        <button type="button" @click="saveEdit(account)" :disabled="saving"
                                                class="px-4 py-1.5 text-xs font-medium hover:bg-tr-primary-hover rounded-lg transition disabled:opacity-50 bg-tr-primary text-tr-on-primary">
                                            <span x-show="!saving"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</span>
                                            <span x-show="saving">กำลังบันทึก...</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    {{-- ข้อความเมื่อไม่มีบัญชี --}}
                    <div x-show="accounts.length === 0" class="p-4 rounded-lg text-center bg-tr-sunken">
                        <p class="text-sm text-tr-muted">
                            ยังไม่มีบัญชีธนาคาร กด "+ เพิ่มบัญชีใหม่" เพื่อเพิ่ม
                        </p>
                    </div>
                </div>

                <p class="text-xs text-tr-muted mt-2">
                    <i class="fas fa-lightbulb" aria-hidden="true"></i> ติ๊กเลือกบัญชีที่ต้องการใช้กับระบบดูดวง หากไม่เลือก จะใช้บัญชีทั้งหมดที่เปิด SMS Checker
                </p>
            </div>

            <script>
                /**
                 * Alpine.js component สำหรับจัดการบัญชีธนาคารระบบดูดวง
                 */
                function fortuneBankAccounts() {
                    // รายชื่อธนาคารจาก supportedBanks
                    const bankNames = @json($supportedBanks ?? []);
                    // IDs ที่เลือกไว้
                    const selectedIds = @json($settings->fortune_bank_account_ids ?? []);

                    return {
                        showAddForm: false,
                        saving: false,
                        editingId: null,
                        alertMessage: '',
                        alertType: 'success',
                        // บัญชีทั้งหมด (เตรียมจาก controller)
                        accounts: @json($bankAccountsJson ?? []),
                        // ฟอร์มเพิ่มบัญชีใหม่
                        newAccount: {
                            bank_code: '',
                            bank_name: '',
                            account_number: '',
                            account_name: '',
                            promptpay_id: '',
                            sms_checker_enabled: true,
                        },
                        // ฟอร์มแก้ไข
                        editData: {
                            bank_code: '',
                            bank_name: '',
                            account_number: '',
                            account_name: '',
                            promptpay_id: '',
                            sms_checker_enabled: true,
                        },

                        /**
                         * อัพเดทชื่อธนาคารจาก bank_code (ฟอร์มเพิ่ม)
                         */
                        updateBankName() {
                            this.newAccount.bank_name = bankNames[this.newAccount.bank_code] || '';
                        },

                        /**
                         * อัพเดทชื่อธนาคารจาก bank_code (ฟอร์มแก้ไข)
                         */
                        updateEditBankName() {
                            this.editData.bank_name = bankNames[this.editData.bank_code] || '';
                        },

                        /**
                         * แสดงข้อความแจ้งเตือน
                         */
                        showAlert(message, type = 'success') {
                            this.alertMessage = message;
                            this.alertType = type;
                            setTimeout(() => { this.alertMessage = ''; }, 4000);
                        },

                        /**
                         * เพิ่มบัญชีใหม่ via AJAX
                         */
                        async addAccount() {
                            if (!this.newAccount.bank_code || !this.newAccount.account_number || !this.newAccount.account_name) {
                                this.showAlert('กรุณากรอกข้อมูลให้ครบ (ธนาคาร, เลขบัญชี, ชื่อบัญชี)', 'error');
                                return;
                            }
                            this.saving = true;
                            try {
                                const res = await fetch('{{ route("admin.fortune.settings.bank-accounts.store") }}', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        'Accept': 'application/json',
                                    },
                                    body: JSON.stringify(this.newAccount),
                                });
                                const data = await res.json();
                                if (data.success) {
                                    data.account.selected = true;
                                    this.accounts.push(data.account);
                                    // reset ฟอร์ม
                                    this.newAccount = { bank_code: '', bank_name: '', account_number: '', account_name: '', promptpay_id: '', sms_checker_enabled: true };
                                    this.showAddForm = false;
                                    this.showAlert(data.message);
                                } else {
                                    this.showAlert(data.message || 'เกิดข้อผิดพลาด', 'error');
                                }
                            } catch (e) {
                                this.showAlert('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
                            }
                            this.saving = false;
                        },

                        /**
                         * เริ่มแก้ไขบัญชี
                         */
                        startEdit(account) {
                            this.editingId = account.id;
                            this.editData = {
                                bank_code: account.bank_code,
                                bank_name: account.bank_name,
                                account_number: account.account_number,
                                account_name: account.account_name,
                                promptpay_id: account.promptpay_id || '',
                                sms_checker_enabled: account.sms_checker_enabled,
                            };
                        },

                        /**
                         * บันทึกการแก้ไขบัญชี via AJAX
                         */
                        async saveEdit(account) {
                            this.saving = true;
                            try {
                                const url = '{{ route("admin.fortune.settings.bank-accounts.update", ":id") }}'.replace(':id', account.id);
                                const res = await fetch(url, {
                                    method: 'PUT',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        'Accept': 'application/json',
                                    },
                                    body: JSON.stringify(this.editData),
                                });
                                const data = await res.json();
                                if (data.success) {
                                    // อัพเดทข้อมูลใน list
                                    const idx = this.accounts.findIndex(a => a.id === account.id);
                                    if (idx !== -1) {
                                        this.accounts[idx] = { ...this.accounts[idx], ...data.account };
                                    }
                                    this.editingId = null;
                                    this.showAlert(data.message);
                                } else {
                                    this.showAlert(data.message || 'เกิดข้อผิดพลาด', 'error');
                                }
                            } catch (e) {
                                this.showAlert('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
                            }
                            this.saving = false;
                        },

                        /**
                         * ลบบัญชี via AJAX
                         */
                        async deleteAccount(account) {
                            if (! (await trAsk('ต้องการลบบัญชี ' + account.bank_name + ' (' + account.account_number + ') หรือไม่?', { tone: 'danger' }))) return;
                            try {
                                const url = '{{ route("admin.fortune.settings.bank-accounts.delete", ":id") }}'.replace(':id', account.id);
                                const res = await fetch(url, {
                                    method: 'DELETE',
                                    headers: {
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        'Accept': 'application/json',
                                    },
                                });
                                const data = await res.json();
                                if (data.success) {
                                    this.accounts = this.accounts.filter(a => a.id !== account.id);
                                    this.showAlert(data.message);
                                } else {
                                    this.showAlert(data.message || 'เกิดข้อผิดพลาด', 'error');
                                }
                            } catch (e) {
                                this.showAlert('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
                            }
                        },
                    };
                }
            </script>

            <div class="mt-4 space-y-3">
                <label class="flex items-center">
                    <input type="checkbox" name="respond_in_comment" value="1"
                           {{ $settings->respond_in_comment ? 'checked' : '' }}
                           class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken">
                    <span class="ml-2 text-sm text-tr-ink">ตอบกลับในคอมเมนต์ (ไม่ใช่ส่ง private message)</span>
                </label>

                <label class="flex items-center">
                    <input type="checkbox" name="require_registration" value="1"
                           {{ $settings->require_registration ? 'checked' : '' }}
                           class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken">
                    <span class="ml-2 text-sm text-tr-ink">บังคับให้สมัครสมาชิกก่อนใช้งาน</span>
                </label>
            </div>
        </div>

        {{-- 🌟 (2026-05-04) Group Invite + Monthly Free Claim --}}
        <div class="tr-card p-6 mb-6 border-2 border-tr-gold-line" data-fortune-tab="engagement">
            <h3 class="text-xl font-bold text-tr-ink mb-2">
                <i class="fas fa-star" aria-hidden="true"></i> ระบบเชิญเข้ากลุ่ม Facebook + แคมเปญดูฟรีรายเดือน
            </h3>
            <p class="text-sm text-tr-muted mb-4">
                บอทส่งปุ่มเชิญเข้ากลุ่มอัตโนมัติให้คนทักใหม่ที่ยังไม่ดูดวง<br>
                + ลิงก์ในโพสต์กลุ่มให้สมาชิกกดรับสิทธิ์ดูไพ่ฟรี 1 ใบทุกเดือน (รีเซ็ตวันที่ 1)
            </p>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                {{-- URL กลุ่ม --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-link" aria-hidden="true"></i> URL กลุ่ม Facebook
                    </label>
                    <input type="url" name="fortune_group_url"
                           value="{{ old('fortune_group_url', $settings->fortune_group_url ?? '') }}"
                           placeholder="https://www.facebook.com/groups/1539006181120751"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    <p class="mt-1 text-xs text-tr-muted">
                        <i class="fas fa-lightbulb" aria-hidden="true"></i> ใส่ URL กลุ่มเต็มรูป facebook.com/groups/...
                    </p>
                </div>

                {{-- Toggle เชิญเข้ากลุ่ม --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-bullseye" aria-hidden="true"></i> ปุ่มเชิญเข้ากลุ่มใน Messenger
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-tr-border cursor-pointer hover:border-tr-gold-line transition bg-tr-surface">
                        <input type="checkbox" name="fortune_group_invite_enabled" value="1"
                               {{ old('fortune_group_invite_enabled', $settings->fortune_group_invite_enabled ?? false) ? 'checked' : '' }}
                               class="w-5 h-5 text-tr-gold-ink rounded focus:ring-tr-gold-line">
                        <span class="text-sm text-tr-ink">เปิดใช้งานปุ่มเชิญ</span>
                    </label>
                    <p class="mt-1 text-xs text-tr-muted">
                        บอทจะส่งปุ่มเชิญให้ลูกค้าใหม่ (ที่ยังไม่ดูดวง) ตอน GET_STARTED
                        <br>Cooldown 7 วัน/คน — ไม่สแปม
                    </p>
                </div>

                {{-- Toggle Monthly Claim --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-gift" aria-hidden="true"></i> แคมเปญดูฟรีรายเดือน
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-tr-border cursor-pointer hover:border-tr-gold-line transition bg-tr-surface">
                        <input type="checkbox" name="monthly_free_claim_enabled" value="1"
                               {{ old('monthly_free_claim_enabled', $settings->monthly_free_claim_enabled ?? false) ? 'checked' : '' }}
                               class="w-5 h-5 text-tr-gold-ink rounded focus:ring-tr-gold-line">
                        <span class="text-sm text-tr-ink">เปิดให้ claim ผ่านลิงก์</span>
                    </label>
                    <p class="mt-1 text-xs text-tr-muted">
                        Landing: <code class="text-tr-gold-ink">/fortune/monthly-claim</code>
                        <br>กดได้ครั้งเดียวต่อเดือน — รีเซ็ตวันที่ 1
                    </p>
                </div>

                {{-- ข้อความเชิญ --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-comment-dots" aria-hidden="true"></i> ข้อความเชิญเข้ากลุ่ม (เว้นว่าง = ใช้ default)
                    </label>
                    <textarea name="fortune_group_invite_message" rows="4"
                              placeholder="🌟 อยากดูดวงฟรีทุกเดือน? เข้ากลุ่มสมาชิก..."
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">{{ old('fortune_group_invite_message', $settings->fortune_group_invite_message ?? '') }}</textarea>
                </div>

                {{-- ข้อความหลัง claim สำเร็จ --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-circle-check" aria-hidden="true"></i> ข้อความหลัง claim สำเร็จ
                    </label>
                    <textarea name="monthly_free_claim_success_message" rows="3"
                              placeholder="🎁 รับสิทธิ์ดูไพ่ฟรี 1 ใบประจำเดือนเรียบร้อย..."
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">{{ old('monthly_free_claim_success_message', $settings->monthly_free_claim_success_message ?? '') }}</textarea>
                </div>

                {{-- ข้อความ claim ซ้ำ --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-ban" aria-hidden="true"></i> ข้อความเมื่อ claim ซ้ำเดือนเดียวกัน
                    </label>
                    <textarea name="monthly_free_claim_already_message" rows="3"
                              placeholder="🌙 คุณได้รับสิทธิ์ดูฟรีของเดือนนี้ไปแล้ว..."
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">{{ old('monthly_free_claim_already_message', $settings->monthly_free_claim_already_message ?? '') }}</textarea>
                </div>
            </div>

            {{-- เครื่องมือ: คัดลอก bait post + ลิงก์ --}}
            @php
                $claimSvc = app(\App\Services\FortuneMonthlyClaimService::class);
                $baitCopy = $claimSvc->generateBaitPostCopy();
                $landingUrl = $claimSvc->landingUrl();
            @endphp
            <div class="mt-6 p-4 rounded-lg border border-tr-gold-line bg-tr-raised">
                <div class="flex items-center justify-between mb-3">
                    <h4 class="font-semibold text-tr-ink">
                        <i class="fas fa-clipboard-list" aria-hidden="true"></i> คัดลอกโพสต์ "ล่อเป้า" สำหรับโพสต์ในกลุ่ม
                    </h4>
                    <button type="button"
                            onclick="navigator.clipboard.writeText(document.getElementById('bait-post-copy').value); this.textContent='คัดลอกแล้ว!'; setTimeout(()=>this.textContent='คัดลอก',2000)"
                            class="px-3 py-1 hover:bg-tr-primary-hover text-sm rounded transition bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-clipboard-list" aria-hidden="true"></i> คัดลอก
                    </button>
                </div>
                <textarea id="bait-post-copy" rows="10" readonly
                          class="w-full px-3 py-2 text-sm font-mono border border-tr-gold-line rounded text-tr-ink bg-tr-surface">{{ $baitCopy }}</textarea>
                <p class="mt-2 text-xs text-tr-muted">
                    <i class="fas fa-lightbulb" aria-hidden="true"></i> Copy-paste ไปโพสต์ในกลุ่ม เป็นโพสต์รายเดือน (ทุกวันที่ 1) — บอทจะ handle ลิงก์เอง
                    <br><i class="fas fa-thumbtack" aria-hidden="true"></i> Landing URL: <code class="text-tr-gold-ink">{{ $landingUrl }}</code>
                </p>
            </div>

            {{-- คำแนะนำ Linked Pages --}}
            <div class="mt-4 p-4 rounded-lg border border-tr-info bg-tr-info-soft">
                <h4 class="font-semibold text-tr-ink mb-2">
                    <i class="fas fa-lightbulb" aria-hidden="true"></i> อยากให้โพสต์ของเพจ auto-mirror เข้ากลุ่ม?
                </h4>
                <p class="text-sm text-tr-ink mb-2">
                    Meta บล็อก API auto-post ของ Page เข้ากลุ่มแล้ว (ตั้งแต่ April 2024) — แต่มี <strong>Linked Pages</strong> feature ใช้แทนได้:
                </p>
                <ol class="list-decimal list-inside text-sm text-tr-ink space-y-1">
                    <li>เปิดกลุ่ม → <strong>Settings</strong> (จัดการกลุ่ม)</li>
                    <li>ไปที่ <strong>Manage</strong> → <strong>Linked Pages</strong></li>
                    <li>เลือกเพจของคุณ → <strong>Link</strong></li>
                    <li>หลังจากนั้น โพสต์ของเพจจะ auto-appear ในกลุ่ม (treated as native, reach เต็ม)</li>
                </ol>
                <p class="mt-2 text-xs text-tr-muted">
                    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Auto-post ระบบ Mystic Content (08:00/20:00) จะโพสต์ในเพจ + mirror เข้ากลุ่มอัตโนมัติ
                </p>
            </div>
        </div>

        {{-- Freemium: Deep Reading Settings --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="service" x-data="{ enableDeep: {{ old('enable_deep_reading', $settings->enable_deep_reading ?? true) ? 'true' : 'false' }} }">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink">
                    <i class="fas fa-star" aria-hidden="true"></i> คำทำนายเชิงลึก (Freemium)
                </h3>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" name="enable_deep_reading" value="1"
                           x-model="enableDeep"
                           {{ old('enable_deep_reading', $settings->enable_deep_reading ?? true) ? 'checked' : '' }}
                           class="sr-only peer">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-navy bg-tr-field"></div>
                </label>
            </div>

            <p class="text-sm text-tr-muted mb-4">
                เปิดใช้งานระบบคำทำนายสองระดับ: พื้นฐาน (ฟรี/ราคาถูก) + เชิงลึก (ต้องจ่ายเงินหรือสมัครสมาชิก)
            </p>

            <div x-show="enableDeep" x-cloak>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-sack-dollar" aria-hidden="true"></i> ราคาคำทำนายเชิงลึก/ครั้ง (บาท)
                        </label>
                        <input type="number" name="deep_reading_price" min="0" step="0.01"
                               value="{{ old('deep_reading_price', $settings->deep_reading_price ?? 39) }}"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <p class="mt-1 text-xs text-tr-muted">ราคาต่อ 1 คำถาม (Bot จะแสดงราคานี้ทุกจุด — ค่าเริ่มต้น 39)</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-gift" aria-hidden="true"></i> ทดลองฟรีเชิงลึก/วัน
                        </label>
                        <input type="number" name="free_deep_per_day" min="0" max="10"
                               value="{{ old('free_deep_per_day', $settings->free_deep_per_day ?? 1) }}"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <p class="mt-1 text-xs text-tr-muted">ดูดวงเชิงลึกฟรีกี่ครั้ง/วัน (ก่อนต้องจ่ายเงิน)</p>
                    </div>

                    <div class="flex items-end">
                        <label class="flex items-center pb-2">
                            <input type="checkbox" name="allow_try_before_buy" value="1"
                                   {{ old('allow_try_before_buy', $settings->allow_try_before_buy ?? true) ? 'checked' : '' }}
                                   class="w-4 h-4 text-tr-gold-ink border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken">
                            <span class="ml-2 text-sm text-tr-ink">
                                อนุญาตให้ขอคำทำนายก่อนจ่ายทีหลัง
                            </span>
                        </label>
                    </div>
                </div>

                {{-- Tip Box --}}
                <div class="p-4 rounded-lg border border-tr-gold-line bg-tr-raised">
                    <div class="flex items-start gap-3">
                        <span class="text-2xl"><i class="fas fa-lightbulb" aria-hidden="true"></i></span>
                        <div>
                            <h4 class="text-sm font-semibold text-tr-ink mb-1">วิธีทำงาน</h4>
                            <ul class="text-xs text-tr-muted space-y-1 list-disc list-inside">
                                <li>ผู้ใช้พิมพ์ <code class="px-1 rounded bg-tr-sunken">ดูดวง [คำถาม]</code> = ได้คำทำนายพื้นฐาน (ฟรีตามจำนวนที่ตั้ง)</li>
                                <li>ผู้ใช้พิมพ์ <code class="px-1 rounded bg-tr-sunken">ดูดวงละเอียด [คำถาม]</code> = ได้คำทำนายเชิงลึก</li>
                                <li>คำทำนายเชิงลึกฟรี {{ $settings->free_deep_per_day ?? 1 }} ครั้ง/วัน จากนั้นต้องจ่ายเงินหรือสมัครสมาชิก</li>
                                <li>หลังทำนายเชิงลึกฟรี ระบบจะส่งข้อความแนะนำการจ่ายเงิน/สมัครสมาชิกอัตโนมัติ</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ⏰🛡️ (2026-06-12) Bill Timeout + Bill-Troll Guard --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="service">
            <h3 class="text-xl font-bold text-tr-ink mb-4">
                <i class="fas fa-clock" aria-hidden="true"></i> อายุบิลรอชำระ + <i class="fas fa-shield-halved" aria-hidden="true"></i> กันคนสร้างบิลเล่นๆ
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-clock" aria-hidden="true"></i> อายุบิลก่อนยกเลิกอัตโนมัติ (นาที)
                    </label>
                    <input type="number" name="bill_payment_timeout_minutes" min="10" max="1440"
                           value="{{ old('bill_payment_timeout_minutes', $settings->bill_payment_timeout_minutes ?? 180) }}"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    <p class="mt-1 text-xs text-tr-muted">
                        บิลรอชำระ (39/99) ที่ไม่จ่ายภายในเวลานี้ ระบบจะยกเลิกให้อัตโนมัติ — ค่าเริ่มต้น 180 นาที (3 ชั่วโมง)
                        ระหว่างรอ ระบบจะเตือนนุ่มๆ 3 จังหวะ และลูกค้ายังคุยกับแม่หมอได้ปกติ
                    </p>
                </div>

                <div class="p-3 rounded-lg border border-tr-danger bg-tr-danger-soft">
                    <label class="flex items-start gap-2 text-sm text-tr-ink">
                        <input type="hidden" name="enable_bill_troll_ban" value="0">
                        <input type="checkbox" name="enable_bill_troll_ban" value="1"
                               {{ old('enable_bill_troll_ban', $settings->enable_bill_troll_ban ?? true) ? 'checked' : '' }}
                               class="mt-0.5 rounded border-tr-field text-tr-danger focus:ring-tr-gold-line">
                        <span>
                            <i class="fas fa-shield-halved" aria-hidden="true"></i> <strong>แบนถาวรคนสร้างบิลเล่นๆ ไม่ยอมชำระ</strong>
                            <span class="block text-xs text-tr-muted mt-1">
                                สร้างบิลแล้วไม่จ่าย (หมดเวลา/กดยกเลิก) 2 ครั้งใน 3 วัน → บิลที่ 3 ระบบแนบคำเตือนชัดเจน
                                → ถ้าบิลที่ 3 ก็ไม่จ่ายอีก = แบนถาวร (บอทเงียบ + Facebook บล็อกจากเพจจริง ห้าม DM/คอมเมนต์)
                            </span>
                            <span class="block text-xs text-tr-success mt-1">
                                <i class="fas fa-circle-check" aria-hidden="true"></i> ปลอดภัยกับลูกค้าดี: จ่ายสำเร็จเมื่อไหร่ล้างประวัติทันที • เปลี่ยนแพคเกจไม่นับ •
                                ลูกค้าที่เคยจ่ายใน 30 วันไม่โดน auto-ban • ปลดแบนได้ที่หน้า Banned Users
                            </span>
                        </span>
                    </label>
                </div>
            </div>
        </div>

        {{-- Subscription Settings --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="service" x-data="{ enableSub: {{ old('subscription_enabled', $settings->subscription_enabled ?? true) ? 'true' : 'false' }} }">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-tr-ink">
                    <i class="fas fa-gem" aria-hidden="true"></i> ระบบสมัครสมาชิก
                </h3>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" name="subscription_enabled" value="1"
                           x-model="enableSub"
                           {{ old('subscription_enabled', $settings->subscription_enabled ?? true) ? 'checked' : '' }}
                           class="sr-only peer">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-info-fill bg-tr-field"></div>
                </label>
            </div>

            <p class="text-sm text-tr-muted mb-4">
                สมาชิกจะสามารถดูดวงเชิงลึกได้ไม่จำกัดจำนวนครั้ง โดยไม่ต้องจ่ายต่อครั้ง
            </p>

            <div x-show="enableSub" x-cloak>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-gem" aria-hidden="true"></i> ราคาสมาชิกรายเดือน (บาท)
                        </label>
                        <input type="number" name="subscription_monthly_price" min="0" step="0.01"
                               value="{{ old('subscription_monthly_price', $settings->subscription_monthly_price ?? 199) }}"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-crown" aria-hidden="true"></i> ราคาสมาชิกรายปี (บาท)
                        </label>
                        <input type="number" name="subscription_yearly_price" min="0" step="0.01"
                               value="{{ old('subscription_yearly_price', $settings->subscription_yearly_price ?? 1990) }}"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-clipboard-list" aria-hidden="true"></i> สิทธิประโยชน์ของสมาชิก
                    </label>
                    <textarea name="subscription_benefits" rows="3"
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                              placeholder="ดูดวงเชิงลึกไม่จำกัด&#10;คำทำนายพร้อมสีมงคล เลขมงคล&#10;วิเคราะห์ดวงจากดาวเคราะห์ส่งผล">{{ old('subscription_benefits', $settings->subscription_benefits ?? '') }}</textarea>
                    <p class="mt-1 text-xs text-tr-muted">แสดงให้ผู้ใช้เห็นเมื่อแนะนำสมัครสมาชิก (1 สิทธิ์/บรรทัด)</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ข้อความแนะนำสมัครสมาชิก
                    </label>
                    <textarea name="subscription_message" rows="3"
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                              placeholder="ข้อความที่ส่งให้ผู้ใช้เมื่อแนะนำสมัครสมาชิก (ว่างไว้ = ใช้ค่าเริ่มต้น)">{{ old('subscription_message', $settings->subscription_message ?? '') }}</textarea>
                </div>
            </div>
        </div>

        {{-- Prompt Templates --}}
        <div x-data="{
            basicDefault: {{ json_encode($defaultBasicPrompt) }},
            deepDefault: {{ json_encode($defaultDeepPrompt) }},
            async resetBasic() {
                if (await trAsk('รีเซ็ต Prompt พื้นฐานกลับเป็นค่าเริ่มต้น?', { tone: 'danger' })) {
                    this.$refs.basicPrompt.value = this.basicDefault;
                }
            },
            async resetDeep() {
                if (await trAsk('รีเซ็ต Prompt เชิงลึกกลับเป็นค่าเริ่มต้น?', { tone: 'danger' })) {
                    this.$refs.deepPrompt.value = this.deepDefault;
                }
            }
        }" class="tr-card p-6 mb-6" data-fortune-tab="service">
            <h3 class="text-xl font-bold text-tr-ink mb-4">
                <i class="fas fa-file-pen" aria-hidden="true"></i> เทมเพลตคำทำนาย (AI Prompt)
            </h3>
            <p class="text-sm text-tr-muted mb-4">
                แก้ไข prompt ที่ AI ใช้ทำนายได้โดยตรง — กดปุ่ม "<i class="fas fa-rotate" aria-hidden="true"></i> รีเซ็ต" เพื่อกลับค่าเริ่มต้น | ตัวแปร <code class="text-xs px-1 rounded bg-tr-sunken">{name}</code> จะถูกแทนที่ด้วยข้อมูลจริงตอนทำนาย
            </p>

            <div class="space-y-6">
                {{-- Basic Prompt --}}
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-sm font-medium text-tr-ink">
                            <i class="fas fa-hat-wizard" aria-hidden="true"></i> Prompt ดูดวงพื้นฐาน (ฟรี — สั้น กระชับ)
                        </label>
                        <button type="button" @click="resetBasic()"
                                class="text-xs px-3 py-1 text-tr-danger rounded-lg hover:bg-tr-danger-soft transition bg-tr-danger-soft">
                            <i class="fas fa-rotate" aria-hidden="true"></i> รีเซ็ตเป็นค่าเริ่มต้น
                        </button>
                    </div>

                    <textarea name="basic_prompt_template" rows="20" x-ref="basicPrompt"
                              class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line font-mono text-sm leading-relaxed bg-tr-surface"
                              placeholder="ใส่ Prompt สำหรับดูดวงพื้นฐาน...">{{ old('basic_prompt_template', $settings->basic_prompt_template ?? $defaultBasicPrompt) }}</textarea>
                    <div class="mt-2 p-3 rounded-lg bg-tr-info-soft">
                        <p class="text-xs font-semibold text-tr-info mb-1"><i class="fas fa-thumbtack" aria-hidden="true"></i> ตัวแปรที่ใช้ได้ใน Prompt พื้นฐาน:</p>
                        <div class="grid grid-cols-2 md:grid-cols-3 gap-1 text-xs text-tr-info font-mono">
                            <span>{name} — ชื่อผู้ถาม</span>
                            <span>{gender_prefix} — คำนำหน้า</span>
                            <span>{gender} — เพศ</span>
                            <span>{questions} — คำถาม</span>
                            <span>{question} — คำถาม (เหมือน questions)</span>
                            <span>{user_context} — บริบทผู้ถาม</span>
                            <span>{detected_category} — หมวดหมู่คำถาม</span>
                            <span>{user_profile} — ข้อมูลผู้ถาม (JSON)</span>
                            <span>{birth_date_section} — ส่วนวันเกิด</span>
                        </div>
                    </div>
                </div>

                {{-- Deep Prompt --}}
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-sm font-medium text-tr-ink">
                            <i class="fas fa-star" aria-hidden="true"></i> Prompt ดูดวงเชิงลึก (จ่ายเงิน — ละเอียด ลึกซึ้ง ทีละคำถาม)
                        </label>
                        <button type="button" @click="resetDeep()"
                                class="text-xs px-3 py-1 text-tr-danger rounded-lg hover:bg-tr-danger-soft transition bg-tr-danger-soft">
                            <i class="fas fa-rotate" aria-hidden="true"></i> รีเซ็ตเป็นค่าเริ่มต้น
                        </button>
                    </div>

                    {{-- 🆕 (2026-05-01) Pattern update notice --}}
                    @if(empty($settings->deep_prompt_template) && !empty($settings->deep_prompt_template_legacy ?? null))
                    <div class="mb-3 p-4 border border-tr-warning rounded-lg bg-tr-warning-soft">
                        <div class="flex items-start gap-2">
                            <span class="text-2xl"><i class="fas fa-bell" aria-hidden="true"></i></span>
                            <div class="flex-1 text-sm">
                                <p class="font-bold text-tr-warning">Prompt ถูกอัปเดตเป็นแพทเทิร์นใหม่ (2026-05-01)</p>
                                <p class="mt-1 text-tr-warning">
                                    เวอร์ชันเดิมของคุณถูก backup ใน <code class="px-1 rounded bg-tr-warning-soft">deep_prompt_template_legacy</code> ใน DB
                                    <br>เวอร์ชันใหม่ มี: Section A (ทาย persona) + closing + Thai cultural context + ความยาว 600-900 คำ
                                </p>
                            </div>
                        </div>
                    </div>
                    @endif

                    <textarea name="deep_prompt_template" rows="25" x-ref="deepPrompt"
                              class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line font-mono text-sm leading-relaxed bg-tr-surface"
                              placeholder="ใส่ Prompt สำหรับดูดวงเชิงลึก...">{{ old('deep_prompt_template', $settings->deep_prompt_template ?? $defaultDeepPrompt) }}</textarea>
                    <div class="mt-2 p-3 rounded-lg bg-tr-raised">
                        <p class="text-xs font-semibold text-tr-gold-ink mb-1"><i class="fas fa-thumbtack" aria-hidden="true"></i> ตัวแปรที่ใช้ได้ใน Prompt เชิงลึก:</p>
                        <div class="grid grid-cols-2 md:grid-cols-3 gap-1 text-xs text-tr-gold-ink font-mono">
                            <span>{name} — ชื่อผู้ถาม</span>
                            <span>{gender_prefix} — คำนำหน้า</span>
                            <span>{gender} — เพศ</span>
                            <span>{question} — คำถามปัจจุบัน</span>
                            <span>{question_number} — ลำดับคำถาม</span>
                            <span>{total_questions} — จำนวนคำถามทั้งหมด</span>
                            <span>{birth_info} — ข้อมูลวันเกิด (ภาษาไทย)</span>
                            <span>{birth_date} — วันเกิด (raw)</span>
                            <span>{zodiac_info} — ข้อมูลราศี</span>
                            <span>{planet_positions} — ตำแหน่งดาวในภพ</span>
                            <span>{transit_info} — ดาวโคจรปัจจุบัน</span>
                            <span>{tarot_card} — ไพ่ที่เปิดได้ (ถ้ามี)</span>
                            <span>{previous_context} — คำทำนายก่อนหน้า</span>
                            <span>{user_profile} — ข้อมูลผู้ถาม (JSON)</span>
                            <span class="font-bold text-tr-gold-ink">{section_a_block} — <i class="fas fa-certificate" aria-hidden="true"></i> Section A (Q1)</span>
                            <span class="font-bold text-tr-gold-ink">{closing_section} — <i class="fas fa-certificate" aria-hidden="true"></i> ปิดท้าย (Q สุดท้าย)</span>
                            <span class="font-bold text-tr-gold-ink">{thai_context} — <i class="fas fa-certificate" aria-hidden="true"></i> บริบทไทย (วันหวย ฯลฯ)</span>
                            <span class="font-bold text-tr-gold-ink">{life_stage_hint} — <i class="fas fa-certificate" aria-hidden="true"></i> ช่วงชีวิต</span>
                        </div>
                    </div>
                </div>

                {{-- ข้อความหลังทดลองดูฟรี --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-comment-dots" aria-hidden="true"></i> ข้อความหลังทดลองดูฟรี (แนะนำจ่ายเงิน)
                    </label>
                    <textarea name="try_before_buy_message" rows="4"
                              class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line text-sm bg-tr-surface"
                              placeholder="ว่างไว้ = ใช้ค่าเริ่มต้น">{{ old('try_before_buy_message', $settings->try_before_buy_message ?? '') }}</textarea>
                </div>
            </div>
        </div>

        {{-- ============================================================ --}}
        {{-- Affiliate/MLM Settings สำหรับดูดวง --}}
        {{-- ============================================================ --}}
        <div class="tr-card p-6 mb-6"
             x-data="{
                affEnabled: {{ old('fortune_affiliate_enabled', $settings->fortune_affiliate_enabled ?? false) ? 'true' : 'false' }},
                autoReg: {{ old('fortune_auto_register_enabled', $settings->fortune_auto_register_enabled ?? true) ? 'true' : 'false' }},
                useGlobal: {{ old('fortune_use_global_commission_rate', $settings->fortune_use_global_commission_rate ?? true) ? 'true' : 'false' }},
                pvValue: '{{ old('fortune_pv_value', $settings->fortune_pv_value ?? 0) }}',
                customRate: '{{ old('fortune_custom_commission_per_pv', $settings->fortune_custom_commission_per_pv ?? '') }}',
                commissionMode: '{{ old('fortune_commission_mode', $settings->fortune_commission_mode ?? 'pv') }}',
                staticAmount: '{{ old('fortune_static_commission_amount', $settings->fortune_static_commission_amount ?? 0) }}',
                level1Type: '{{ old('fortune_level1_commission_type', $settings->fortune_level1_commission_type ?? 'fixed') }}',
                level1Amount: '{{ old('fortune_level1_commission_amount', $settings->fortune_level1_commission_amount ?? 10) }}',
                level2Enabled: {{ old('fortune_level2_enabled', $settings->fortune_level2_enabled ?? true) ? 'true' : 'false' }},
                centralFallbackEnabled: {{ old('fortune_central_fallback_enabled', $settings->fortune_central_fallback_enabled ?? true) ? 'true' : 'false' }},
                centralUserId: '{{ old('fortune_central_user_id', $settings->fortune_central_user_id ?? '') }}',
                level2Type: '{{ old('fortune_level2_commission_type', $settings->fortune_level2_commission_type ?? 'fixed') }}',
                level2Amount: '{{ old('fortune_level2_commission_amount', $settings->fortune_level2_commission_amount ?? 5) }}',
                {{-- (2026-07-15) ค่าแนะนำแยกตามแพคเกจ --}}
                pkgRates: {{ old('fortune_pkg_rates_enabled', $settings->fortune_pkg_rates_enabled ?? false) ? 'true' : 'false' }},
                deepL1: '{{ old('fortune_deep_l1_amount', $settings->fortune_deep_l1_amount ?? 5) }}',
                deepL2Enabled: {{ old('fortune_deep_l2_enabled', $settings->fortune_deep_l2_enabled ?? false) ? 'true' : 'false' }},
                deepL2: '{{ old('fortune_deep_l2_amount', $settings->fortune_deep_l2_amount ?? 0) }}',
                celticL1: '{{ old('fortune_celtic_l1_amount', $settings->fortune_celtic_l1_amount ?? 10) }}',
                celticL2Enabled: {{ old('fortune_celtic_l2_enabled', $settings->fortune_celtic_l2_enabled ?? true) ? 'true' : 'false' }},
                celticL2: '{{ old('fortune_celtic_l2_amount', $settings->fortune_celtic_l2_amount ?? 2) }}',
                {{-- (2026-07-15) คลิปบรรยายแผน --}}
                planVideoEnabled: {{ old('plan_video_enabled', $settings->plan_video_enabled ?? false) ? 'true' : 'false' }},
                planVideoUrl: '{{ old('plan_video_url', $settings->plan_video_url ?? '') }}',
                planVideoWelcome: {{ old('plan_video_send_on_welcome', $settings->plan_video_send_on_welcome ?? false) ? 'true' : 'false' }},
                preview: null,
                previewLoading: false,
                previewError: null,
                async calcPreview() {
                    this.previewLoading = true;
                    this.previewError = null;
                    try {
                        const params = new URLSearchParams({
                            pv_value: this.pvValue,
                            use_global: this.useGlobal ? '1' : '0',
                            custom_rate: this.customRate || '0',
                            commission_mode: this.commissionMode,
                            static_amount: this.staticAmount || '0'
                        });
                        const res = await fetch('{{ route('admin.fortune.settings.fortune-commission-preview') }}?' + params);
                        const contentType = res.headers.get('content-type') || '';
                        if (!contentType.includes('application/json')) {
                            this.previewError = 'เซิร์ฟเวอร์ตอบกลับไม่ถูกต้อง (HTTP ' + res.status + ') กรุณาล็อกอินใหม่แล้วลองอีกครั้ง';
                            return;
                        }
                        const json = await res.json();
                        if (json.success) {
                            this.preview = json.data;
                        } else {
                            this.previewError = json.message || 'เกิดข้อผิดพลาดในการคำนวณ';
                        }
                    } catch (e) {
                        this.previewError = 'เกิดข้อผิดพลาด: ' + e.message;
                    } finally {
                        this.previewLoading = false;
                    }
                }
             }" data-fortune-tab="service">
            <h3 class="text-xl font-bold text-tr-ink mb-2">
                <i class="fas fa-sack-dollar" aria-hidden="true"></i> ตั้งค่าระบบ Affiliate สำหรับดูดวง
            </h3>
            <p class="text-sm text-tr-muted mb-6">
                ลงทะเบียนลูกค้าดูดวง LINE เป็นสมาชิก Thaiprompt อัตโนมัติ พร้อมระบบคอมมิชชั่นสายงาน
            </p>

            {{-- Toggle เปิด/ปิดระบบ --}}
            <div class="flex items-center justify-between mb-6 p-4 rounded-lg bg-tr-sunken">
                <div>
                    <label class="font-medium text-tr-ink">เปิดระบบ Affiliate อัตโนมัติ</label>
                    <p class="text-xs text-tr-muted mt-1">เมื่อเปิด ลูกค้าดูดวง LINE จะถูกสมัครสมาชิก + เข้าสายงานอัตโนมัติหลังจ่ายเงิน</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" name="fortune_affiliate_enabled" value="1"
                           x-model="affEnabled" class="sr-only peer">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-navy bg-tr-field"></div>
                </label>
            </div>

            {{-- Settings (แสดงเมื่อ enabled) --}}
            <div x-show="affEnabled" x-transition x-cloak class="space-y-5">
                {{-- Auto-register toggle --}}
                <div class="flex items-center justify-between p-3 rounded-lg bg-tr-info-soft">
                    <div>
                        <label class="text-sm font-medium text-tr-ink">สร้าง User อัตโนมัติ</label>
                        <p class="text-xs text-tr-muted">สร้างบัญชีสมาชิกจาก LINE profile อัตโนมัติหลังจ่ายค่าดูดวง</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="fortune_auto_register_enabled" value="1"
                               x-model="autoReg" class="sr-only peer">
                        <div class="w-11 h-6 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-info-fill bg-tr-field"></div>
                    </label>
                </div>

                {{-- Commission Mode Selector --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-bullseye" aria-hidden="true"></i> โหมดจ่ายคอมมิชชั่น
                    </label>
                    <p class="text-xs text-tr-muted mb-3">
                        เลือกวิธีคำนวณคอมมิชชั่นจากการดูดวง — ใช้ PV ตามระบบสายงาน หรือจ่ายตรงตามจำนวนที่กำหนด
                    </p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        {{-- PV Mode --}}
                        <label class="relative cursor-pointer">
                            <input type="radio" name="fortune_commission_mode" value="pv"
                                   x-model="commissionMode" class="sr-only peer">
                            <div class="p-4 rounded-lg border-2 transition-all peer-checked:border-tr-gold-line peer-checked:bg-tr-raised border-tr-border hover:border-tr-gold-line bg-tr-surface">
                                <div class="flex items-center gap-2 mb-1">
                                    <span class="text-lg"><i class="fas fa-chart-column" aria-hidden="true"></i></span>
                                    <span class="font-bold text-tr-ink">PV Mode</span>
                                    <span x-show="commissionMode === 'pv'" class="ml-auto text-xs text-white px-2 py-0.5 rounded-full bg-tr-navy">เลือกอยู่</span>
                                </div>
                                <p class="text-xs text-tr-muted">
                                    คำนวณผ่านระบบสายงาน: (PV × Level% / 100) × commission_per_pv
                                </p>
                            </div>
                        </label>
                        {{-- Static Mode --}}
                        <label class="relative cursor-pointer">
                            <input type="radio" name="fortune_commission_mode" value="static"
                                   x-model="commissionMode" class="sr-only peer">
                            <div class="p-4 rounded-lg border-2 transition-all peer-checked:border-tr-warning peer-checked:bg-tr-warning-soft border-tr-border hover:border-tr-warning bg-tr-surface">
                                <div class="flex items-center gap-2 mb-1">
                                    <span class="text-lg"><i class="fas fa-money-bill-wave" aria-hidden="true"></i></span>
                                    <span class="font-bold text-tr-ink">ค่าแนะนำ (Static)</span>
                                    <span x-show="commissionMode === 'static'" class="ml-auto text-xs text-white px-2 py-0.5 rounded-full bg-tr-warning-fill">เลือกอยู่</span>
                                </div>
                                <p class="text-xs text-tr-muted">
                                    จ่ายค่าแนะนำให้ผู้แนะนำตรง (Level 1) เต็มจำนวน เช่น 10 บาท
                                </p>
                            </div>
                        </label>
                    </div>
                </div>

                {{-- Static Commission Amount (เก็บไว้สำหรับ backward compatibility) --}}
                <input type="hidden" name="fortune_static_commission_amount" x-model="level1Amount">

                {{-- ===== Level 1/Level 2 Settings (แสดงเมื่อเลือก static mode) ===== --}}
                <div x-show="commissionMode === 'static'" x-transition x-cloak class="space-y-4">

                    {{-- Level 1: สายตรง --}}
                    <div class="p-4 rounded-lg border border-tr-success bg-tr-success-soft">
                        <div class="flex items-center gap-2 mb-3">
                            <span class="text-lg"><i class="fas fa-handshake" aria-hidden="true"></i></span>
                            <span class="font-bold text-tr-ink">Level 1 — ค่าแนะนำสายตรง</span>
                            <span class="text-xs text-white px-2 py-0.5 rounded-full bg-tr-success-fill">ผู้แนะนำตรง</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-tr-muted mb-1">ประเภท</label>
                                <select name="fortune_level1_commission_type" x-model="level1Type"
                                        class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                    <option value="fixed">จำนวนเงินคงที่ (บาท)</option>
                                    <option value="percent">เปอร์เซ็นต์จากราคาดูดวง (%)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-tr-muted mb-1">
                                    <span x-show="level1Type === 'fixed'">จำนวนเงิน (บาท)</span>
                                    <span x-show="level1Type === 'percent'">เปอร์เซ็นต์ (%)</span>
                                </label>
                                <input type="number" name="fortune_level1_commission_amount" step="0.01" min="0"
                                       x-model="level1Amount"
                                       class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            </div>
                        </div>
                        <p class="text-xs text-tr-muted mt-2">
                            <span x-show="level1Type === 'fixed'">เช่น ตั้ง 10 → ผู้แนะนำตรงได้ 10 บาท/ครั้ง</span>
                            <span x-show="level1Type === 'percent'">เช่น ตั้ง 10% ราคาดูดวง 99 บาท → ได้ 9.90 บาท/ครั้ง</span>
                        </p>
                    </div>

                    {{-- Level 2: ชั้นหลาน --}}
                    <div class="p-4 rounded-lg border border-tr-warning bg-tr-warning-soft">
                        <div class="flex items-center justify-between mb-3">
                            <div class="flex items-center gap-2">
                                <span class="text-lg"><i class="fas fa-user-plus" aria-hidden="true"></i></span>
                                <span class="font-bold text-tr-ink">Level 2 — ค่าแนะนำชั้นหลาน</span>
                                <span class="text-xs text-white px-2 py-0.5 rounded-full bg-tr-warning-fill">ผู้แนะนำของผู้แนะนำ</span>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="hidden" name="fortune_level2_enabled" value="0">
                                <input type="checkbox" name="fortune_level2_enabled" value="1" x-model="level2Enabled"
                                       class="sr-only peer">
                                <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-field"></div>
                                <span class="ml-2 text-sm font-medium text-tr-ink" x-text="level2Enabled ? 'เปิด' : 'ปิด'"></span>
                            </label>
                        </div>
                        <div x-show="level2Enabled" x-transition x-cloak>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-tr-muted mb-1">ประเภท</label>
                                    <select name="fortune_level2_commission_type" x-model="level2Type"
                                            class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                        <option value="fixed">จำนวนเงินคงที่ (บาท)</option>
                                        <option value="percent">เปอร์เซ็นต์จากราคาดูดวง (%)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-tr-muted mb-1">
                                        <span x-show="level2Type === 'fixed'">จำนวนเงิน (บาท)</span>
                                        <span x-show="level2Type === 'percent'">เปอร์เซ็นต์ (%)</span>
                                    </label>
                                    <input type="number" name="fortune_level2_commission_amount" step="0.01" min="0"
                                           x-model="level2Amount"
                                           class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                </div>
                            </div>
                            <p class="text-xs text-tr-muted mt-2">
                                <span x-show="level2Type === 'fixed'">เช่น ตั้ง 5 → ผู้แนะนำชั้น 2 ได้ 5 บาท/ครั้ง</span>
                                <span x-show="level2Type === 'percent'">เช่น ตั้ง 5% ราคาดูดวง 99 บาท → ได้ 4.95 บาท/ครั้ง</span>
                            </p>
                        </div>
                        <p x-show="!level2Enabled" class="text-xs text-tr-muted">
                            ปิดการจ่ายคอมมิชชั่นชั้นหลาน — จ่ายเฉพาะ Level 1 (สายตรง) เท่านั้น
                        </p>
                    </div>

                    @if($settings->isFortuneFlatPlanEnabled())
                        <p class="p-3 rounded-lg text-sm text-tr-gold-ink border border-tr-gold-line bg-tr-raised">
                            <i class="fas fa-coins" aria-hidden="true"></i> กำลังใช้แผนอัตราเดียว: {{ $settings->fortuneLevel1Text(true, '/บิล') }} — ทับอัตราทั้งหมดในหน้านี้
                            <a class="underline" href="{{ route('admin.fortune.commissions.manage') }}">แก้ที่หน้าจัดการคอมมิชชัน</a>
                        </p>
                    @endif

                    {{-- ===== 📦 (2026-07-15) ค่าแนะนำแยกตามแพคเกจ ===== --}}
                    <div class="p-4 rounded-lg border border-tr-gold-line bg-tr-raised">
                        <div class="flex items-center justify-between mb-3">
                            <div class="flex items-center gap-2">
                                <span class="text-lg"><i class="fas fa-box" aria-hidden="true"></i></span>
                                <span class="font-bold text-tr-ink">แยกอัตราตามแพคเกจ</span>
                                <span class="text-xs text-white px-2 py-0.5 rounded-full bg-tr-navy">ทับค่าด้านบน</span>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="hidden" name="fortune_pkg_rates_enabled" value="0">
                                <input type="checkbox" name="fortune_pkg_rates_enabled" value="1" x-model="pkgRates"
                                       class="sr-only peer">
                                <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-navy bg-tr-field"></div>
                                <span class="ml-2 text-sm font-medium text-tr-ink" x-text="pkgRates ? 'เปิด' : 'ปิด'"></span>
                            </label>
                        </div>

                        <p x-show="!pkgRates" class="text-xs text-tr-muted">
                            ปิดอยู่ — ใช้อัตราเดียวจาก Level 1/Level 2 ด้านบน ทุกแพคเกจได้เท่ากัน
                        </p>

                        <div x-show="pkgRates" x-transition x-cloak class="space-y-3">
                            <p class="text-xs text-tr-gold-ink rounded-lg p-2 bg-tr-raised">
                                <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> เปิดแล้วจะ<strong>ทับ</strong>อัตรา Level 1/Level 2 ด้านบนทั้งหมด และจ่ายเป็น<strong>บาทคงที่</strong>เสมอ
                                (ไม่มีโหมดเปอร์เซ็นต์ เพราะยอดโอนของลูกค้ามีเศษสตางค์สุ่มไว้แยกบิล เช่น 99.47)
                                — บิลที่ไม่ใช่ ดูพื้นดวง/Celtic จะตกไปใช้อัตราด้านบนตามเดิม
                            </p>

                            {{-- ดูพื้นดวง (deep) --}}
                            <div class="p-3 rounded-lg border border-tr-border bg-tr-surface">
                                <div class="flex items-center justify-between mb-2">
                                    <span class="text-sm font-bold text-tr-ink">
                                        <i class="fas fa-moon" aria-hidden="true"></i> ดูพื้นดวง <span class="font-normal text-tr-muted">({{ number_format($settings->deep_reading_price ?? 39, 0) }} บาท)</span>
                                    </span>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                    <div>
                                        <label class="block text-xs font-medium text-tr-muted mb-1">สายตรง (บาท)</label>
                                        <input type="number" name="fortune_deep_l1_amount" step="0.01" min="0" x-model="deepL1"
                                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                    </div>
                                    <div class="flex items-end pb-2">
                                        <label class="relative inline-flex items-center cursor-pointer">
                                            <input type="hidden" name="fortune_deep_l2_enabled" value="0">
                                            <input type="checkbox" name="fortune_deep_l2_enabled" value="1" x-model="deepL2Enabled" class="sr-only peer">
                                            <div class="w-9 h-5 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-tr-navy bg-tr-field"></div>
                                            <span class="ml-2 text-xs text-tr-ink" x-text="deepL2Enabled ? 'มีชั้นหลาน' : 'ไม่มีชั้นหลาน'"></span>
                                        </label>
                                    </div>
                                    <div x-show="deepL2Enabled">
                                        <label class="block text-xs font-medium text-tr-muted mb-1">ชั้นหลาน (บาท)</label>
                                        <input type="number" name="fortune_deep_l2_amount" step="0.01" min="0" x-model="deepL2"
                                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                    </div>
                                </div>
                            </div>

                            {{-- Celtic Cross --}}
                            <div class="p-3 rounded-lg border border-tr-border bg-tr-surface">
                                <div class="flex items-center justify-between mb-2">
                                    <span class="text-sm font-bold text-tr-ink">
                                        <i class="fas fa-hat-wizard" aria-hidden="true"></i> Celtic Cross <span class="font-normal text-tr-muted">({{ number_format($settings->celtic_cross_price ?? 99, 0) }} บาท)</span>
                                    </span>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                    <div>
                                        <label class="block text-xs font-medium text-tr-muted mb-1">สายตรง (บาท)</label>
                                        <input type="number" name="fortune_celtic_l1_amount" step="0.01" min="0" x-model="celticL1"
                                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                    </div>
                                    <div class="flex items-end pb-2">
                                        <label class="relative inline-flex items-center cursor-pointer">
                                            <input type="hidden" name="fortune_celtic_l2_enabled" value="0">
                                            <input type="checkbox" name="fortune_celtic_l2_enabled" value="1" x-model="celticL2Enabled" class="sr-only peer">
                                            <div class="w-9 h-5 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-tr-navy bg-tr-field"></div>
                                            <span class="ml-2 text-xs text-tr-ink" x-text="celticL2Enabled ? 'มีชั้นหลาน' : 'ไม่มีชั้นหลาน'"></span>
                                        </label>
                                    </div>
                                    <div x-show="celticL2Enabled">
                                        <label class="block text-xs font-medium text-tr-muted mb-1">ชั้นหลาน (บาท)</label>
                                        <input type="number" name="fortune_celtic_l2_amount" step="0.01" min="0" x-model="celticL2"
                                               class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                    </div>
                                </div>
                            </div>

                            <p class="text-xs text-tr-muted">
                                ตัวอย่างที่ตั้งไว้: ดูพื้นดวง 39฿ → สายตรง 5฿ ไม่มีชั้นหลาน · Celtic 99฿ → สายตรง 10฿ ชั้นหลาน 2฿
                            </p>
                        </div>
                    </div>

                    {{-- ===== 🎬 (2026-07-15) คลิปบรรยายแผน ===== --}}
                    <div class="p-4 rounded-lg border border-tr-info bg-tr-info-soft">
                        <div class="flex items-center justify-between mb-3">
                            <div class="flex items-center gap-2">
                                <span class="text-lg"><i class="fas fa-film" aria-hidden="true"></i></span>
                                <span class="font-bold text-tr-ink">คลิปบรรยายแผน</span>
                                <span class="text-xs text-white px-2 py-0.5 rounded-full bg-tr-info-fill">โฮสต์ที่ จันทรา.online</span>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="hidden" name="plan_video_enabled" value="0">
                                <input type="checkbox" name="plan_video_enabled" value="1" x-model="planVideoEnabled" class="sr-only peer">
                                <div class="w-11 h-6 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-info-fill bg-tr-field"></div>
                                <span class="ml-2 text-sm font-medium text-tr-ink" x-text="planVideoEnabled ? 'เปิด' : 'ปิด'"></span>
                            </label>
                        </div>

                        <p x-show="!planVideoEnabled" class="text-xs text-tr-muted">
                            ปิดอยู่ — บอทจะไม่ส่งลิงก์คลิป และไม่แสดงในข้อความ "แผนการตลาด"
                        </p>

                        <div x-show="planVideoEnabled" x-transition x-cloak class="space-y-3">
                            <div>
                                <label class="block text-xs font-medium text-tr-muted mb-1">ลิงก์คลิป (URL เต็ม)</label>
                                <input type="url" name="plan_video_url" x-model="planVideoUrl"
                                       placeholder="https://จันทรา.online/#plan"
                                       class="w-full px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                <p class="text-xs text-tr-muted mt-1">
                                    ลิงก์นี้จะถูกส่งใน LINE/Facebook — ลูกค้ากดแล้วไปที่ section คลิปบนหน้าแรกของเว็บ
                                </p>
                            </div>

                            <label class="flex items-center gap-3 p-3 rounded-lg border border-tr-border cursor-pointer bg-tr-surface">
                                <input type="hidden" name="plan_video_send_on_welcome" value="0">
                                <input type="checkbox" name="plan_video_send_on_welcome" value="1" x-model="planVideoWelcome"
                                       class="w-4 h-4 text-tr-info rounded focus:ring-tr-gold-line">
                                <span class="text-sm text-tr-ink">
                                    ส่งลิงก์คลิปให้ทุกคนที่<strong>แอดไลน์ใหม่</strong> โดยอัตโนมัติ
                                    <span class="block text-xs text-tr-muted">(ส่งพร้อมข้อความต้อนรับ — LINE เท่านั้น เพราะ Messenger ไม่มี follow event)</span>
                                </span>
                            </label>

                            <p class="text-xs text-tr-info rounded-lg p-2 bg-tr-info-soft">
                                ลูกค้าพิมพ์ <strong>"บรรยายแผน"</strong> / <strong>"แผนการตลาด"</strong> / <strong>"แผนการสร้างรายได้"</strong>
                                เมื่อไหร่ก็ได้ → บอทส่งแผน + ลิงก์คลิปให้ (ทำงานทั้ง LINE และ Facebook)
                            </p>
                        </div>
                    </div>
                </div>

                {{-- 🏛️ กระเป๋ากลาง (Central Wallet Fallback) --}}
                <div class="border-t border-tr-border pt-4 mt-4">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <label class="block text-sm font-bold text-tr-ink">
                                <i class="fas fa-landmark" aria-hidden="true"></i> กระเป๋ากลาง (Fallback)
                            </label>
                            <p class="text-xs text-tr-muted mt-1">
                                ถ้าลูกค้า<strong>ไม่มีผู้แนะนำ</strong> หรือผู้แนะนำ<strong>ไม่ active</strong> →
                                ค่าแนะนำจะเข้ากระเป๋าของ user นี้แทน (มี audit trail สมบูรณ์)
                            </p>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer ml-4">
                            <input type="hidden" name="fortune_central_fallback_enabled" value="0">
                            <input type="checkbox" name="fortune_central_fallback_enabled" value="1"
                                   x-model="centralFallbackEnabled"
                                   class="sr-only peer">
                            <div class="w-11 h-6 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-field"></div>
                        </label>
                    </div>

                    <div x-show="centralFallbackEnabled" x-transition x-cloak class="space-y-2">
                        <label class="block text-xs font-medium text-tr-muted">
                            User ID ของกระเป๋ากลาง
                        </label>
                        <input type="number" name="fortune_central_user_id" min="1"
                               x-model="centralUserId"
                               placeholder="เช่น 1 (Super Admin)"
                               class="w-full md:w-48 px-3 py-2 border border-tr-field rounded-lg text-tr-ink text-sm focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <p class="text-xs text-tr-muted">
                            ระบุ User ID จากหน้า <a href="{{ route('admin.users.index') }}" class="text-tr-warning hover:underline">จัดการผู้ใช้</a>
                            — แนะนำใช้ user "Super Admin" หรือบัญชีระบบเฉพาะ
                        </p>
                        <div class="p-3 rounded-lg border border-tr-warning bg-tr-warning-soft">
                            <p class="text-xs text-tr-warning">
                                <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> user ที่เลือกต้องเป็นสมาชิกสายงาน (มีข้อมูลสมาชิกสายงาน) — ถ้าไม่มี ระบบจะ skip fallback
                                และเงินยังคงอยู่ในบัญชีบริษัทแต่ไม่มี record (เหมือนเดิม)
                            </p>
                        </div>
                    </div>

                    <p x-show="!centralFallbackEnabled" class="text-xs text-tr-muted mt-2">
                        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ปิดอยู่ — เมื่อหา sponsor ไม่ได้ ค่าแนะนำจะ<strong class="text-tr-danger">หายโดยไม่มี record</strong>
                    </p>
                </div>

                {{-- PV Value (แสดงเมื่อเลือก pv mode) --}}
                <div x-show="commissionMode === 'pv'" x-transition x-cloak>
                    <label class="block text-sm font-medium text-tr-ink mb-1">
                        <i class="fas fa-chart-column" aria-hidden="true"></i> ค่า PV (Override)
                    </label>
                    <p class="text-xs text-tr-muted mb-2">
                        ถ้าเว้นว่าง (0) ระบบจะคำนวณ PV อัตโนมัติจาก <strong>ราคาดูดวง × global_pv_rate</strong> (ตั้งค่าในหน้าตั้งค่าสายงาน)<br>
                        ใส่ค่าที่นี่เพื่อ override PV เฉพาะระบบดูดวง
                    </p>
                    <input type="number" name="fortune_pv_value" step="0.01" min="0"
                           x-model="pvValue" placeholder="0 = ใช้ auto (ราคา × pv_rate)"
                           class="w-full md:w-48 px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                </div>

                {{-- Commission Rate (แสดงเมื่อเลือก pv mode) --}}
                <div x-show="commissionMode === 'pv'" x-transition x-cloak>
                    <div class="flex items-center justify-between mb-2">
                        <label class="text-sm font-medium text-tr-ink">
                            <i class="fas fa-right-left" aria-hidden="true"></i> อัตราคอมมิชชั่น
                        </label>
                    </div>
                    <div class="flex items-center gap-3 mb-2">
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="fortune_use_global_commission_rate" value="1"
                                   x-model="useGlobal" class="sr-only peer">
                            <div class="w-11 h-6 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-success-fill bg-tr-field"></div>
                        </label>
                        <span class="text-sm text-tr-ink">ใช้อัตราคอมมิชชั่นกลาง (จากหน้าตั้งค่าสายงาน)</span>
                    </div>
                    <div x-show="!useGlobal" x-transition class="mt-3">
                        <label class="block text-xs text-tr-muted mb-1">อัตราคอมมิชชั่นกำหนดเอง (ต่อ PV)</label>
                        <input type="number" name="fortune_custom_commission_per_pv" step="0.01" min="0"
                               x-model="customRate"
                               class="w-full md:w-48 px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    </div>
                </div>

                {{-- Commission Preview --}}
                <div class="p-4 rounded-lg border border-tr-gold-line bg-tr-raised">
                    <div class="flex items-center justify-between mb-3">
                        <h4 class="text-sm font-bold text-tr-gold-ink"><i class="fas fa-chart-line" aria-hidden="true"></i> ตัวอย่างการคำนวณคอมมิชชั่น</h4>
                        <button type="button" @click="calcPreview()"
                                :disabled="previewLoading"
                                class="px-4 py-1.5 text-xs hover:bg-tr-primary-hover rounded-lg transition disabled:opacity-50 bg-tr-primary text-tr-on-primary">
                            <span x-show="!previewLoading"><i class="fas fa-rotate" aria-hidden="true"></i> คำนวณ</span>
                            <span x-show="previewLoading"><i class="fas fa-hourglass-half" aria-hidden="true"></i> กำลังคำนวณ...</span>
                        </button>
                    </div>

                    {{-- แสดง error message ถ้าคำนวณไม่สำเร็จ --}}
                    <template x-if="previewError">
                        <div class="p-3 rounded-lg border border-tr-danger text-sm text-tr-danger bg-tr-danger-soft">
                            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <span x-text="previewError"></span>
                        </div>
                    </template>

                    <template x-if="preview">
                        <div class="space-y-2 text-sm">
                            {{-- โหมดที่ใช้ --}}
                            <div class="flex justify-between">
                                <span class="text-tr-muted"><i class="fas fa-bullseye" aria-hidden="true"></i> โหมด</span>
                                <span class="font-medium text-tr-ink"
                                      x-text="preview.mode === 'static' ? 'Static (จ่ายตรง)' : 'PV (ตามสายงาน)'"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-tr-muted"><i class="fas fa-money-bill-wave" aria-hidden="true"></i> ราคาดูดวง</span>
                                <span class="font-medium text-tr-ink" x-text="preview.price + ' บาท'"></span>
                            </div>
                            {{-- PV mode: แสดงค่า PV + global_pv_rate + commission_per_pv --}}
                            <template x-if="preview.mode === 'pv'">
                                <div class="space-y-2">
                                    <div class="flex justify-between">
                                        <span class="text-tr-muted"><i class="fas fa-chart-column" aria-hidden="true"></i> PV Rate (บาท→PV)</span>
                                        <span class="font-medium text-tr-ink" x-text="'×' + preview.global_pv_rate"></span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-tr-muted"><i class="fas fa-chart-column" aria-hidden="true"></i> ค่า PV</span>
                                        <span class="font-medium text-tr-ink">
                                            <span x-text="preview.pv_value + ' PV'"></span>
                                            <span class="text-xs text-tr-muted ml-1" x-text="preview.pv_source === 'auto' ? '(auto)' : '(override)'"></span>
                                        </span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-tr-muted"><i class="fas fa-right-left" aria-hidden="true"></i> Commission/PV</span>
                                        <span class="font-medium text-tr-ink" x-text="preview.commission_per_pv + ' บาท'"></span>
                                    </div>
                                </div>
                            </template>
                            {{-- Static mode: แสดงค่าแนะนำ --}}
                            <template x-if="preview.mode === 'static'">
                                <div class="flex justify-between">
                                    <span class="text-tr-muted"><i class="fas fa-handshake" aria-hidden="true"></i> ค่าแนะนำ (ผู้แนะนำตรง)</span>
                                    <span class="font-medium text-tr-warning" x-text="preview.static_amount + ' บาท'"></span>
                                </div>
                            </template>
                            <div class="border-t border-tr-gold-line my-2"></div>
                            {{-- PV mode: Level breakdown --}}
                            <template x-if="preview.mode === 'pv'">
                                <div class="space-y-1">
                                    <template x-for="(level, idx) in (preview.levels || []).slice(0, 5)" :key="idx">
                                        <div class="flex justify-between">
                                            <span class="text-tr-muted" x-text="'Level ' + level.level + ' (' + level.percentage + '%)'"></span>
                                            <span class="text-tr-ink" x-text="level.amount + ' บาท'"></span>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <div class="border-t border-tr-gold-line my-2"></div>
                            <div class="flex justify-between">
                                <span class="text-tr-muted"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i> รวมจ่ายคอมมิชชั่น</span>
                                <span class="font-medium text-tr-danger" x-text="preview.total_commission + ' บาท'"></span>
                            </div>
                            <div class="flex justify-between p-2 rounded-lg bg-tr-success-soft">
                                <span class="font-bold text-tr-success"><i class="fas fa-circle-check" aria-hidden="true"></i> กำไรสุทธิ</span>
                                <span class="font-bold text-tr-success" x-text="preview.net_profit + ' บาท (' + preview.profit_percentage + '%)'"></span>
                            </div>
                        </div>
                    </template>
                    <template x-if="!preview">
                        <p class="text-xs text-tr-gold-ink">กดปุ่ม "คำนวณ" เพื่อดู preview คอมมิชชั่น</p>
                    </template>
                </div>

                {{-- Custom Invite Message --}}
                @php
                    // ข้อความเชิญชวนเริ่มต้น (ใช้เมื่อแอดมินไม่ได้กำหนดเอง)
                    $defaultInviteMessage = '🌟 แชร์ลิงก์ให้เพื่อน เพื่อนมาดูดวง คุณได้คอมมิชชั่นทุกครั้งที่เพื่อนจ่ายเงิน ง่ายๆ ไม่ต้องขาย!';
                    $currentInviteMessage = old('fortune_affiliate_invite_message', $settings->fortune_affiliate_invite_message ?? '');
                @endphp
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-1">
                        <i class="fas fa-envelope" aria-hidden="true"></i> ข้อความเชิญชวน (ไม่บังคับ)
                    </label>
                    <p class="text-xs text-tr-muted mb-2">
                        ข้อความที่จะแสดงใน Flex Message เชิญชวน — เว้นว่างเพื่อใช้ข้อความเริ่มต้น
                    </p>

                    {{-- แสดง default text ให้เห็นก่อนแก้ไข --}}
                    <div class="mb-2 px-3 py-2 rounded-lg border border-tr-gold-line text-xs text-tr-gold-ink bg-tr-raised">
                        <span class="font-semibold">ข้อความเริ่มต้น:</span>
                        {{ $defaultInviteMessage }}
                    </div>

                    <textarea name="fortune_affiliate_invite_message" rows="3"
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line text-sm bg-tr-surface"
                              placeholder="{{ $defaultInviteMessage }}">{{ $currentInviteMessage }}</textarea>
                    <p class="text-xs text-tr-muted mt-1">
                        <i class="fas fa-lightbulb" aria-hidden="true"></i> พิมพ์ข้อความเพื่อแทนที่ข้อความเริ่มต้น หรือเว้นว่างเพื่อใช้ข้อความเริ่มต้นด้านบน
                    </p>
                </div>
            </div>
        </div>

        {{-- ========================================= --}}
        {{-- 🎯 Admin Takeover (เทคโอเวอร์) --}}
        {{-- ========================================= --}}
        <div id="takeover" class="tr-card p-6 mb-6 border-l-4 border-tr-gold-line" data-fortune-tab="engagement">
            <div class="flex items-center justify-between flex-wrap gap-3 mb-5">
                <div>
                    <h2 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-bullseye" aria-hidden="true"></i> ระบบเทคโอเวอร์ (Takeover Control)
                    </h2>
                    <p class="text-sm text-tr-muted mt-1">
                        ให้แม่หมอ/แอดมินคุยแทน AI ทั้ง LINE และ Facebook — ตรวจจับอัตโนมัติเมื่อแอดมินพิมพ์ หรือลูกค้าขอ
                    </p>
                </div>
                <a href="{{ route('admin.fortune.takeover.index') }}"
                   class="inline-flex items-center gap-2 px-4 py-2 hover:bg-tr-primary-hover rounded-lg transition text-sm font-medium bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-clipboard-list" aria-hidden="true"></i> ไปที่แผงเทคโอเวอร์ →
                </a>
            </div>

            {{-- เปิด/ปิดระบบ --}}
            <div class="mb-4">
                <label class="inline-flex items-center cursor-pointer">
                    <input type="checkbox"
                           name="admin_handover_enabled"
                           value="1"
                           {{ $settings->admin_handover_enabled ? 'checked' : '' }}
                           class="form-checkbox h-5 w-5 text-tr-gold-ink rounded">
                    <span class="ml-2 text-tr-ink font-medium">เปิดใช้งานระบบเทคโอเวอร์</span>
                </label>
                <p class="text-xs text-tr-muted mt-1 ml-7">
                    เมื่อปิด — บอท AI จะตอบทุกข้อความเสมอ ไม่เคารพการเทคโอเวอร์
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- ระยะเวลา default --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-1">
                        <i class="fas fa-clock" aria-hidden="true"></i> ระยะเวลา Default (นาที)
                    </label>
                    <input type="number"
                           name="admin_handover_timeout"
                           value="{{ old('admin_handover_timeout', $settings->admin_handover_timeout ?? 15) }}"
                           min="1" max="1440"
                           class="w-full rounded-lg border-tr-field">
                    <p class="text-xs text-tr-muted mt-1">
                        เมื่อแอดมินพิมพ์ตอบอัตโนมัติ — AI จะหยุดเป็นเวลานี้
                    </p>
                </div>

                {{-- คำสั่งให้ AI กลับมา --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-1">
                        <i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> คำสั่งให้ AI กลับมา
                    </label>
                    <input type="text"
                           name="ai_resume_command"
                           value="{{ old('ai_resume_command', $settings->ai_resume_command ?? '/ai') }}"
                           placeholder="/ai"
                           maxlength="50"
                           class="w-full rounded-lg border-tr-field font-mono">
                    <p class="text-xs text-tr-muted mt-1">
                        แอดมินพิมพ์คำนี้ใน LINE/Facebook เพื่อให้ AI กลับมาทำงานทันที
                    </p>
                </div>
            </div>

            {{-- คำลูกค้าที่ trigger เทคโอเวอร์ --}}
            <div class="mt-4">
                <label class="block text-sm font-medium text-tr-ink mb-1">
                    <i class="fas fa-user" aria-hidden="true"></i> คำที่ลูกค้าพิมพ์แล้วให้เทคโอเวอร์อัตโนมัติ
                </label>
                <textarea name="customer_handoff_keywords"
                          rows="4"
                          placeholder="คุยกับคน&#10;คุยกับแม่หมอ&#10;ขอแอดมิน&#10;ติดต่อแอดมิน"
                          class="w-full rounded-lg border-tr-field font-mono text-sm">{{ old('customer_handoff_keywords', is_array($settings->customer_handoff_keywords) ? implode("\n", $settings->customer_handoff_keywords) : '') }}</textarea>
                <p class="text-xs text-tr-muted mt-1">
                    ใส่ 1 คำต่อบรรทัด (หรือคั่นด้วย comma) — ถ้าลูกค้าพิมพ์คำใดคำหนึ่ง จะเทคโอเวอร์และแจ้งเตือนแอดมิน
                    <span class="text-tr-muted">(เว้นว่าง = ใช้ค่า default)</span>
                </p>
            </div>

            {{-- แจ้งลูกค้าเมื่อเทคโอเวอร์ --}}
            <div class="mt-4 p-4 rounded-lg bg-tr-raised">
                <label class="inline-flex items-center cursor-pointer">
                    <input type="checkbox"
                           name="takeover_notify_customer"
                           value="1"
                           {{ ($settings->takeover_notify_customer ?? true) ? 'checked' : '' }}
                           class="form-checkbox h-5 w-5 text-tr-gold-ink rounded">
                    <span class="ml-2 text-tr-ink font-medium">แจ้งลูกค้าเมื่อแม่หมอเข้ามาคุย</span>
                </label>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3">
                    <div>
                        <label class="block text-xs font-medium text-tr-ink mb-1">
                            ข้อความเมื่อแม่หมอเข้ามา
                        </label>
                        <textarea name="takeover_customer_message"
                                  rows="2"
                                  maxlength="500"
                                  placeholder="🙏 สวัสดีค่ะ แม่หมอเข้ามาดูแลเอง ขอสักครู่นะคะ"
                                  class="w-full rounded-lg border-tr-field text-sm">{{ old('takeover_customer_message', $settings->takeover_customer_message) }}</textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-tr-ink mb-1">
                            ข้อความเมื่อ AI กลับมาทำงาน
                        </label>
                        <textarea name="takeover_resume_message"
                                  rows="2"
                                  maxlength="500"
                                  placeholder="✨ ระบบอัจฉริยะกลับมาดูแลต่อแล้ว"
                                  class="w-full rounded-lg border-tr-field text-sm">{{ old('takeover_resume_message', $settings->takeover_resume_message) }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        {{-- 🛡️ (2026-05-10) Link Moderation — ซ่อน/ลบคอมเม้นต์ที่มีลิงค์สแปม --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="engagement"
             x-data="{ enableLinkMod: {{ old('auto_hide_link_comments', $settings->auto_hide_link_comments ?? false) ? 'true' : 'false' }} }">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-shield-halved" aria-hidden="true"></i> ระบบกรองคอมเม้นต์สแปม (บล็อกคนโพสต์ลิงก์)
                    </h3>
                    <p class="text-sm text-tr-muted mt-1">
                        เจอลิงก์ภายนอกในคอมเม้นต์ → <strong>ซ่อนคอมเม้นต์ + บล็อกคนโพสต์ทันที</strong> (ห้าม DM + ห้ามคอมเม้นต์)
                        ไม่เว้นแม้แต่คนที่เคยจ่ายเงิน · ดูรายการ + ปลดบล็อกได้ที่
                        <a href="{{ route('admin.fortune.comment-link-blocks.index') }}"
                           class="text-tr-danger hover:underline font-semibold">หน้าคอมเมนต์แปะลิงก์</a>
                        <br><span class="opacity-80">Detects external links in comments → hides the comment and blocks the poster.</span>
                    </p>
                    {{-- (2026-08-15) ได้ scope แล้ว — ซ่อนคอมเม้นต์เองได้จริง ไม่ต้องรอ App Review อีก --}}
                    <p class="text-xs text-tr-success mt-1.5">
                        <i class="fas fa-circle-check" aria-hidden="true"></i> <strong>ซ่อนคอมเม้นต์ได้แล้ว</strong> — Page Token มี
                        <code class="text-xs px-1 rounded bg-tr-sunken">pages_read_user_content</code> +
                        <code class="text-xs px-1 rounded bg-tr-sunken">pages_manage_engagement</code>
                        ครบแล้ว · การซ่อนย้อนกลับได้ (เจ้าของคอมเม้นต์ยังเห็นของตัวเอง)
                        <br><span class="opacity-80">Both permissions are active. Hiding is reversible — the author still sees their own comment.</span>
                    </p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="hidden" name="auto_hide_link_comments" value="0">
                    <input type="checkbox" name="auto_hide_link_comments" value="1"
                           x-model="enableLinkMod"
                           {{ old('auto_hide_link_comments', $settings->auto_hide_link_comments ?? false) ? 'checked' : '' }}
                           class="sr-only peer">
                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-danger-fill bg-tr-field"></div>
                </label>
            </div>

            <div x-show="enableLinkMod" x-cloak class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-gear" aria-hidden="true"></i> การกระทำ
                        </label>
                        <select name="link_comment_action"
                                class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <option value="hide" {{ old('link_comment_action', $settings->link_comment_action ?? 'hide') === 'hide' ? 'selected' : '' }}>
                                ซ่อน (แนะนำ — ผู้คอมยังเห็นเอง คนอื่นไม่เห็น)
                            </option>
                            <option value="delete" {{ old('link_comment_action', $settings->link_comment_action ?? 'hide') === 'delete' ? 'selected' : '' }}>
                                ลบถาวร (ผู้คอมเห็นว่าโดนลบ — อาจกลับมาแก้แค้น)
                            </option>
                        </select>
                    </div>

                    <div class="flex items-end">
                        <label class="flex items-center pb-2">
                            <input type="hidden" name="link_moderation_log_only" value="0">
                            <input type="checkbox" name="link_moderation_log_only" value="1"
                                   {{ old('link_moderation_log_only', $settings->link_moderation_log_only ?? false) ? 'checked' : '' }}
                                   class="w-4 h-4 text-tr-warning border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken">
                            <span class="ml-2 text-sm text-tr-ink">
                                <i class="fas fa-flask" aria-hidden="true"></i> Dry-run (log อย่างเดียว ไม่ทำจริง)
                            </span>
                        </label>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-circle-check" aria-hidden="true"></i> Whitelist Domains (ลิงค์ที่อนุญาต — บรรทัดละ 1 โดเมน)
                    </label>
                    <textarea name="link_whitelist_domains_text"
                              rows="4"
                              placeholder="thaiprompt.online&#10;main.thaiprompt.online&#10;m.me&#10;lin.ee"
                              class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink text-sm font-mono focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">{{ old('link_whitelist_domains_text', is_array($settings->link_whitelist_domains ?? null) ? implode("\n", $settings->link_whitelist_domains) : '') }}</textarea>
                    <p class="mt-1 text-xs text-tr-muted">
                        <i class="fas fa-lightbulb" aria-hidden="true"></i> โดเมนเริ่มต้น (thaiprompt.online, m.me, lin.ee, line.me, facebook.com) จะถูกเพิ่มอัตโนมัติเสมอ — ไม่ต้องใส่ซ้ำ
                    </p>
                </div>

                <div class="border border-tr-warning rounded-lg p-3 bg-tr-warning-soft">
                    <p class="text-xs text-tr-warning">
                        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <strong>คำแนะนำ:</strong> เปิด Dry-run ก่อนสัก 1-2 วัน → ดู log ว่าจับถูกไหม → ค่อยปิด Dry-run ให้ทำงานจริง
                    </p>
                </div>
            </div>
        </div>

        {{-- 💳 (2026-05-22) Payment Mode Toggle — เลือก 3 โหมด (SMS-only / Stripe-only / Both) --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="platform"
             x-data="{
                enableSms: {{ old('enable_sms_payment', $settings->enable_sms_payment ?? true) ? 'true' : 'false' }},
                enableStripe: {{ old('enable_stripe_payment', $settings->enable_stripe_payment ?? false) ? 'true' : 'false' }},
                get mode() {
                    if (this.enableSms && this.enableStripe) return 'both';
                    if (this.enableStripe) return 'stripe_only';
                    if (this.enableSms) return 'sms_only';
                    return 'none';
                },
                get modeLabel() {
                    return {
                        both: 'Both — ลูกค้าเลือก 2 ปุ่ม (QR ไทย / บัตรเครดิต +15)',
                        stripe_only: 'Stripe-only — บัตรเครดิตเท่านั้น (ข้ามเมนู ไปหน้าจ่ายเลย)',
                        sms_only: 'SMS-only — QR ไทยตรงๆ (default, backward compat)',
                        none: 'ทั้งคู่ปิด — fallback กลับ SMS อัตโนมัติ (แก้ในแอดมิน)',
                    }[this.mode];
                },
                get modeColor() {
                    return {
                        both: 'bg-tr-info-soft border-tr-info text-tr-info',
                        stripe_only: 'bg-tr-info-soft border-tr-info text-tr-info',
                        sms_only: 'bg-tr-success-soft border-tr-success text-tr-success',
                        none: 'bg-tr-danger-soft border-tr-danger text-tr-danger',
                    }[this.mode];
                }
             }">
            <h3 class="text-xl font-bold text-tr-ink mb-4 flex items-center gap-2">
                <i class="fas fa-sack-dollar" aria-hidden="true"></i> วิธีรับชำระเงิน
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                {{-- SMS / QR Thai toggle --}}
                <div class="border border-tr-border rounded-lg p-4">
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-base font-semibold text-tr-ink flex items-center gap-2">
                            <i class="fas fa-heart" aria-hidden="true"></i> QR ไทย + SMS Checker
                        </h4>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="enable_sms_payment" value="1"
                                   x-model="enableSms"
                                   {{ old('enable_sms_payment', $settings->enable_sms_payment ?? true) ? 'checked' : '' }}
                                   class="sr-only peer">
                            <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-success-fill bg-tr-field"></div>
                        </label>
                    </div>
                    <p class="text-xs text-tr-muted">
                        PromptPay + ทุกธนาคารไทย — ตรวจสลิปอัตโนมัติผ่าน SmsChecker app
                    </p>
                </div>

                {{-- Stripe toggle --}}
                <div class="border border-tr-border rounded-lg p-4">
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-base font-semibold text-tr-ink flex items-center gap-2">
                            <i class="fas fa-credit-card" aria-hidden="true"></i> บัตรเครดิต (Stripe)
                        </h4>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="enable_stripe_payment" value="1"
                                   x-model="enableStripe"
                                   {{ old('enable_stripe_payment', $settings->enable_stripe_payment ?? false) ? 'checked' : '' }}
                                   class="sr-only peer">
                            <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-navy bg-tr-field"></div>
                        </label>
                    </div>
                    <p class="text-xs text-tr-muted">
                        Visa/Mastercard/AmEx — บัตรเครดิตทุกใบ +15฿ ค่าบริการ (รับทุกประเทศ)
                    </p>
                </div>
            </div>

            {{-- 🌍 (2026-08-23) เลนบัตรเฉพาะลูกค้าต่างประเทศ — แยกจากเมนูด้านบน --}}
            <div class="border border-tr-warning rounded-lg p-4 mb-4 bg-tr-warning-soft">
                <div class="flex items-center justify-between mb-2">
                    <h4 class="text-base font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-earth-asia" aria-hidden="true"></i> เลนสำรอง — บัตรสำหรับลูกค้าต่างประเทศ
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="enable_stripe_foreign_fallback" value="1"
                               {{ old('enable_stripe_foreign_fallback', $settings->enable_stripe_foreign_fallback ?? false) ? 'checked' : '' }}
                               class="sr-only peer">
                        <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-field"></div>
                    </label>
                </div>
                <p class="text-xs text-tr-ink">
                    <strong>ไม่กระทบ funnel ไทย</strong> — ลูกค้าไทยยังเจอ QR ตรงๆ เหมือนเดิม ไม่มีเมนูเพิ่ม
                    ลิงก์บัตรจะโผล่<strong>เฉพาะตอนลูกค้าบอกเองว่าอยู่ต่างประเทศ / ไม่มีพร้อมเพย์ / พิมพ์ว่า "จ่ายบัตร"</strong>
                    ใช้ได้แม้บิลออกไปแล้ว (ยอด = ราคาแพ็กเกจ + ค่าบริการ)
                </p>
                <p class="text-xs text-tr-warning mt-2">
                    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ต้องกรอก Stripe secret key + webhook secret ด้านล่างให้ครบก่อน สวิตช์นี้ถึงจะมีผล
                </p>
            </div>

            {{-- Mode preview --}}
            <div :class="modeColor" class="border rounded-lg p-3 text-sm font-medium" x-text="modeLabel"></div>
        </div>

        {{-- 💳 (2026-05-09) Stripe Payment Settings --}}
        <div class="tr-card p-6 mb-6" data-fortune-tab="platform"
             x-data="{ enableStripe: {{ old('enable_stripe_payment', $settings->enable_stripe_payment ?? false) ? 'true' : 'false' }} }">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-key" aria-hidden="true"></i> Stripe Configuration
                    </h3>
                    <p class="text-sm text-tr-muted mt-1">
                        ตั้งค่า API keys + webhook สำหรับ Stripe Checkout (รับบัตรเครดิตทุกประเทศ +15฿ ค่าบริการ)
                    </p>
                </div>
                <div class="text-xs text-tr-muted">
                    เปิด/ปิดได้ที่ section "วิธีรับชำระเงิน" ด้านบน
                </div>
            </div>

            <div x-show="enableStripe" x-cloak class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-sack-dollar" aria-hidden="true"></i> ค่าบริการบัตรเครดิต (บาท)
                        </label>
                        <input type="number" name="stripe_service_fee" min="0" step="1"
                               value="{{ (int) old('stripe_service_fee', $settings->stripe_service_fee ?? 15) }}"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <p class="mt-1 text-xs text-tr-muted">
                            บวกเพิ่มทุกครั้งที่ลูกค้าเลือกชำระผ่านบัตร — Stripe หัก ~3.65%+11฿/transaction.<br>
                            รับบัตรทุกประเทศ (ไทย / ลาว / USA / ทั่วโลก).
                        </p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-clock" aria-hidden="true"></i> อายุลิงก์ (นาที)
                        </label>
                        <input type="number" name="stripe_session_expiry_minutes" min="30" max="1440"
                               value="{{ old('stripe_session_expiry_minutes', $settings->stripe_session_expiry_minutes ?? 30) }}"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <p class="mt-1 text-xs text-tr-muted">Stripe ขั้นต่ำ 30 นาที</p>
                    </div>

                    <div class="flex items-end">
                        <label class="flex items-center pb-2">
                            <input type="checkbox" name="stripe_test_mode" value="1"
                                   {{ old('stripe_test_mode', $settings->stripe_test_mode ?? true) ? 'checked' : '' }}
                                   class="w-4 h-4 text-tr-warning border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken">
                            <span class="ml-2 text-sm text-tr-ink">
                                <i class="fas fa-flask" aria-hidden="true"></i> Test Mode
                            </span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-key" aria-hidden="true"></i> Secret Key <span class="text-tr-danger">*</span>
                        </label>
                        <input type="password" name="stripe_secret_key"
                               value="{{ old('stripe_secret_key', $settings->stripe_secret_key ?? '') }}"
                               placeholder="sk_live_xxx หรือ sk_test_xxx"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line font-mono text-xs bg-tr-surface">
                        <p class="mt-1 text-xs text-tr-muted">เก็บ encrypted ใน DB</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-globe" aria-hidden="true"></i> Publishable Key
                        </label>
                        <input type="text" name="stripe_publishable_key"
                               value="{{ old('stripe_publishable_key', $settings->stripe_publishable_key ?? '') }}"
                               placeholder="pk_live_xxx หรือ pk_test_xxx"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line font-mono text-xs bg-tr-surface">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-lock" aria-hidden="true"></i> Webhook Secret <span class="text-tr-danger">*</span>
                    </label>
                    <input type="password" name="stripe_webhook_secret"
                           value="{{ old('stripe_webhook_secret', $settings->stripe_webhook_secret ?? '') }}"
                           placeholder="whsec_xxx"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line font-mono text-xs bg-tr-surface">
                    <p class="mt-1 text-xs text-tr-muted">
                        URL webhook: <code class="px-1 rounded bg-tr-sunken">{{ url('/webhook/fortune-stripe') }}</code>
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-building" aria-hidden="true"></i> Account ID
                        </label>
                        <input type="text" name="stripe_account_id"
                               value="{{ old('stripe_account_id', $settings->stripe_account_id ?? '') }}"
                               placeholder="acct_1K7aDRD3aYAdvmlU"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line font-mono text-xs bg-tr-surface">
                        <p class="mt-1 text-xs text-tr-muted">สำหรับสร้างลิงก์ admin</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-box" aria-hidden="true"></i> Deep Product ID (39฿)
                        </label>
                        <input type="text" name="stripe_product_deep_id"
                               value="{{ old('stripe_product_deep_id', $settings->stripe_product_deep_id ?? 'prod_UU1wXx9DI4s2gq') }}"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line font-mono text-xs bg-tr-surface">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            <i class="fas fa-hat-wizard" aria-hidden="true"></i> Celtic Product ID (99฿)
                        </label>
                        <input type="text" name="stripe_product_celtic_id"
                               value="{{ old('stripe_product_celtic_id', $settings->stripe_product_celtic_id ?? 'prod_UU1zVarkNVzkpp') }}"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line font-mono text-xs bg-tr-surface">
                    </div>
                </div>

                <div class="p-4 rounded-lg border border-tr-gold-line bg-tr-raised">
                    <h4 class="text-sm font-semibold text-tr-ink mb-2"><i class="fas fa-clipboard-list" aria-hidden="true"></i> Setup Checklist</h4>
                    <ol class="text-xs text-tr-muted space-y-1 list-decimal list-inside">
                        <li>ไป <a href="https://dashboard.stripe.com/apikeys" target="_blank" class="text-tr-gold-ink hover:underline">Stripe Dashboard → API keys</a> → คัดลอก Secret Key + Publishable Key</li>
                        <li>ไป Webhooks → Add endpoint → URL: <code class="px-1 rounded text-xs bg-tr-surface">{{ url('/webhook/fortune-stripe') }}</code></li>
                        <li>เลือก events: <code class="text-xs">checkout.session.completed</code>, <code class="text-xs">checkout.session.expired</code>, <code class="text-xs">charge.refunded</code></li>
                        <li>คัดลอก Signing Secret (whsec_xxx) มาใส่ Webhook Secret</li>
                        <li>เปิด toggle ด้านบน + บันทึก → ระบบจะถามวิธีชำระลูกค้าทุกบิลใหม่</li>
                    </ol>
                </div>
            </div>
        </div>

        <x-royal.savebar label="บันทึกการตั้งค่า" hint="บันทึกทุกแท็บในฟอร์มเดียว" />
    </form>
    </div>
</div>

@push('scripts')
<script>
// 🌟 (2026-05-08) Pro Feature Tester (Bill Psychology + Celtic Premium)
//   ทุก Phase 2 features ใช้ key ร่วมกับ Sensitive AI Mode (purpose='sensitive')
//   component นี้ shared — รับ scenario param เพื่อ test endpoint ที่ตรง
function proFeatureTester(scenario, hasKey, options) {
    const csrf = '{{ csrf_token() }}';
    const testUrl = '{{ route("admin.fortune.playground.test-sensitive") }}';

    const opts = options || {};
    const sampleMessages = {
        bill: 'ราคา 39 บาท แพงเกินไปครับ ลดได้ไหม กลัวโดนหลอกด้วย',
        celtic: 'ขอบคุณค่ะแม่หมอ คำตอบช่วยได้มาก แต่อยากถามต่ออีกนิด เรื่องไพ่ใบที่ 7 แม่หมอเห็นอะไรเพิ่ม',
        sensitive: 'ฉันเครียดมากเลยค่ะ ผัวมีกิ๊ก จะหย่าดีไหม',
    };

    const initialEnabled = opts.initialEnabled === undefined ? true : !!opts.initialEnabled;

    return {
        scenario: scenario,
        hasKey: !!hasKey,
        featureEnabled: initialEnabled,
        testing: false,
        testResult: null,
        showPromptOverride: opts.showPromptOverride || false,

        async testFeature() {
            const defaultMsg = sampleMessages[this.scenario] || sampleMessages.sensitive;
            const message = prompt(`ใส่ข้อความทดสอบ scenario "${this.scenario}":`, defaultMsg);
            if (!message || message.trim().length < 5) {
                this.testResult = { success: false, error: 'ข้อความต้องมีอย่างน้อย 5 ตัวอักษร' };
                return;
            }

            this.testing = true;
            this.testResult = null;
            try {
                const res = await fetch(testUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({
                        message,
                        scenario: this.scenario,
                    }),
                });
                this.testResult = await res.json();
            } catch (e) {
                this.testResult = { success: false, error: e.message };
            } finally {
                this.testing = false;
            }
        },
    };
}

// 🌟 (2026-05-08) Sensitive AI Panel — dropdown + test button
function sensitiveAiPanel(sensitiveKeys, hasSensitiveKey, lockedKeyId) {
    const csrf = '{{ csrf_token() }}';
    const testUrl = '{{ route("admin.fortune.playground.test-sensitive") }}';

    return {
        sensitiveMode: '{{ old('sensitive_ai_mode', $settings->sensitive_ai_mode ?? 'paid_only') }}',
        detectionMode: '{{ old('sensitive_detection_mode', $settings->sensitive_detection_mode ?? 'hybrid') }}',
        offtopicAction: '{{ old('sensitive_offtopic_action', $settings->sensitive_offtopic_action ?? 'revert') }}',
        showHelp: false,
        sensitiveKeys: sensitiveKeys || [],
        hasSensitiveKey: hasSensitiveKey || false,
        lockedKeyId: lockedKeyId ? String(lockedKeyId) : '',
        testing: false,
        testResult: null,

        selectedKey() {
            if (!this.lockedKeyId) return null;
            return this.sensitiveKeys.find(k => String(k.id) === String(this.lockedKeyId)) || null;
        },

        async testKey() {
            const message = prompt(
                'ใส่ข้อความทดสอบ (เช่น "ฉันเหนื่อยจะตายแล้ว ผัวมีกิ๊ก")',
                'ฉันเครียดมากเลยค่ะ ผัวมีกิ๊ก จะหย่าดีไหม'
            );
            if (!message || message.trim().length < 5) {
                this.testResult = { success: false, error: 'ข้อความต้องมีอย่างน้อย 5 ตัวอักษร' };
                return;
            }

            this.testing = true;
            this.testResult = null;
            try {
                const payload = { message };
                if (this.lockedKeyId) {
                    payload.pool_key_id = parseInt(this.lockedKeyId, 10);
                }
                const res = await fetch(testUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify(payload),
                });
                this.testResult = await res.json();
            } catch (e) {
                this.testResult = { success: false, error: e.message };
            } finally {
                this.testing = false;
            }
        },
    };
}

// 🎼 (2026-05-08) Voice Library Alpine component
function voiceLibrary() {
    const baseUrl = '{{ route("admin.fortune.voice-presets.index") }}';
    const csrf = '{{ csrf_token() }}';

    async function jsonFetch(url, opts = {}) {
        const res = await fetch(url, {
            ...opts,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                ...(opts.headers || {}),
            },
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            throw new Error(data.error || data.message || ('HTTP ' + res.status));
        }
        return data;
    }

    return {
        presets: [],
        loading: false,
        busy: false,
        showAdd: false,
        showImport: false,
        message: '',
        messageOk: true,
        newPreset: { name: '', provider: 'minimax', voice_id: '', model: '' },
        importProvider: 'minimax',
        importRaw: '',
        importReplace: false,

        async init() {
            await this.refresh();
        },

        flash(msg, ok = true) {
            this.message = msg;
            this.messageOk = ok;
            setTimeout(() => { this.message = ''; }, 5000);
        },

        async refresh() {
            this.loading = true;
            try {
                const data = await jsonFetch(baseUrl);
                this.presets = data.data || [];
            } catch (e) {
                this.flash('โหลดรายการเสียงล้มเหลว: ' + e.message, false);
            } finally {
                this.loading = false;
            }
        },

        async addPreset() {
            if (!this.newPreset.name || !this.newPreset.voice_id) {
                this.flash('กรอกชื่อ + voice_id ให้ครบ', false);
                return;
            }
            this.busy = true;
            try {
                await jsonFetch(baseUrl, {
                    method: 'POST',
                    body: JSON.stringify(this.newPreset),
                });
                this.flash('เพิ่มสำเร็จ');
                this.newPreset = { name: '', provider: 'minimax', voice_id: '', model: '' };
                this.showAdd = false;
                await this.refresh();
            } catch (e) {
                this.flash('เพิ่มไม่สำเร็จ: ' + e.message, false);
            } finally {
                this.busy = false;
            }
        },

        async deletePreset(id, name) {
            if (! (await trAsk('ลบ "' + name + '" ใช่ไหม?', { tone: 'danger' }))) return;
            this.busy = true;
            try {
                await jsonFetch(baseUrl + '/' + id, { method: 'DELETE' });
                this.flash('ลบแล้ว');
                await this.refresh();
            } catch (e) {
                this.flash('ลบไม่สำเร็จ: ' + e.message, false);
            } finally {
                this.busy = false;
            }
        },

        async applyPreset(id) {
            this.busy = true;
            try {
                const r = await jsonFetch(baseUrl + '/' + id + '/apply', { method: 'POST' });
                this.flash(r.message || 'ตั้งเป็นเสียงปัจจุบันแล้ว');
                await this.refresh();
            } catch (e) {
                this.flash('Apply ไม่สำเร็จ: ' + e.message, false);
            } finally {
                this.busy = false;
            }
        },

        async testPreset(id) {
            this.busy = true;
            this.flash('กำลังสร้าง sample (อาจใช้เวลา 10-30 วิ)...');
            try {
                const r = await jsonFetch(baseUrl + '/' + id + '/test', { method: 'POST' });
                this.flash('สร้าง sample สำเร็จ — กดเล่นได้เลย');
                await this.refresh();
            } catch (e) {
                this.flash('Test ไม่สำเร็จ: ' + e.message, false);
            } finally {
                this.busy = false;
            }
        },

        async importBulk() {
            if (!this.importRaw.trim()) return;
            if (this.importReplace && ! (await trAsk('จะลบเสียง provider ' + this.importProvider + ' เดิมทั้งหมดก่อน import — แน่ใจ?', { tone: 'danger' }))) {
                return;
            }
            this.busy = true;
            try {
                const r = await jsonFetch(baseUrl + '/import', {
                    method: 'POST',
                    body: JSON.stringify({
                        provider: this.importProvider,
                        raw: this.importRaw,
                        replace: this.importReplace,
                    }),
                });
                this.flash(r.message || ('สำเร็จ ' + r.created + ' รายการ'));
                this.importRaw = '';
                this.showImport = false;
                await this.refresh();
            } catch (e) {
                this.flash('Import ไม่สำเร็จ: ' + e.message, false);
            } finally {
                this.busy = false;
            }
        },

        async seedThai() {
            this.busy = true;
            try {
                const r = await jsonFetch(baseUrl + '/seed-thai', { method: 'POST' });
                this.flash(r.message || 'Seed สำเร็จ');
                await this.refresh();
            } catch (e) {
                this.flash('Seed ไม่สำเร็จ: ' + e.message, false);
            } finally {
                this.busy = false;
            }
        },
    };
}

function aiDiagnostic() {
    return {
        loading: false,
        result: null,
        fixingDb: false,
        dbFixResult: null,
        async runDiagnose() {
            this.loading = true;
            this.result = null;
            this.dbFixResult = null;

            try {
                const response = await fetch('{{ route("admin.fortune.settings.diagnose") }}', {
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });

                this.result = await response.json();
            } catch (error) {
                this.result = {
                    overall: 'error',
                    checks: {
                        connection: {
                            label: 'การเชื่อมต่อ',
                            status: 'error',
                            message: 'ไม่สามารถเรียก API ตรวจสอบได้: ' + error.message,
                        }
                    },
                    timestamp: new Date().toLocaleString('th-TH'),
                };
            } finally {
                this.loading = false;
            }
        },
        async fixDatabase() {
            if (! (await trAsk('ต้องการรัน Migration เพื่อสร้างตารางที่ขาดหายไป?'))) return;

            this.fixingDb = true;
            this.dbFixResult = null;

            try {
                const response = await fetch('{{ route("admin.fortune.settings.run-migrations") }}', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });

                this.dbFixResult = await response.json();

                // ถ้าสำเร็จ ให้ตรวจเช็คใหม่อัตโนมัติ
                if (this.dbFixResult.success) {
                    setTimeout(() => this.runDiagnose(), 1500);
                }
            } catch (error) {
                this.dbFixResult = {
                    success: false,
                    message: 'เกิดข้อผิดพลาด: ' + error.message,
                };
            } finally {
                this.fixingDb = false;
            }
        }
    };
}

function fortuneSettings() {
    return {
        // 🆕 (2026-05-13) Tab state — ใช้ filter sections ตาม group
        //   sections ที่มี data-fortune-tab attribute → show/hide ตาม activeTab
        //   default: 'ai' (กลุ่มหลัก — AI Provider/Chat/Sensitive/Bill/Celtic)
        activeTab: localStorage.getItem('fortune_settings_tab') || 'ai',
        commentEngagementEnabled: {{ $settings->comment_engagement_enabled ? 'true' : 'false' }},
        commentEngagementMode: '{{ old('comment_engagement_mode', $settings->comment_engagement_mode ?? 'ai') }}',
        // 🚫 (2026-05-24) Sub-toggle: ตอบคอมเม้นต์สาธารณะ (default false — รอ App Review)
        enablePublicCommentReply: {{ old('enable_public_comment_reply', $settings->enable_public_comment_reply ?? false) ? 'true' : 'false' }},
        // 🖼️ (2026-05-24) Master toggle: image vision ครอบทุก provider (default false)
        enableImageVision: {{ old('enable_image_vision', $settings->enable_image_vision ?? false) ? 'true' : 'false' }},
        switchTab(tab) {
            this.activeTab = tab;
            localStorage.setItem('fortune_settings_tab', tab);
            this.applyTabFilter();
            // scroll up to show tab content from top
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },
        applyTabFilter() {
            const active = this.activeTab;
            document.querySelectorAll('[data-fortune-tab]').forEach(el => {
                const tabs = (el.getAttribute('data-fortune-tab') || '').split(',').map(s => s.trim());
                el.style.display = tabs.includes(active) ? '' : 'none';
            });
        },
        initTabs() {
            // apply filter ทันทีหลัง Alpine init
            this.$nextTick(() => this.applyTabFilter());
        },
        async testAI() {
            const btn = event.target.closest('button');
            const originalText = btn.innerHTML;
            btn.innerHTML = 'กำลังทดสอบ...';
            btn.disabled = true;

            try {
                const response = await fetch('{{ route("admin.fortune.settings.test-ai") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });

                const result = await response.json();

                let debugInfo = '';
                if (result.debug) {
                    debugInfo = '\n\nDebug Info:'
                        + '\nProvider: ' + (result.debug.provider || '-')
                        + '\nModel: ' + (result.debug.model || '-')
                        + '\nHas API Key: ' + (result.debug.has_api_key !== undefined ? result.debug.has_api_key : '-')
                        + (result.debug.tokens_used ? '\nTokens Used: ' + result.debug.tokens_used : '')
                        + (result.debug.response_length ? '\nResponse Length: ' + result.debug.response_length + ' chars' : '')
                        + (result.debug.api_key_prefix ? '\nAPI Key Prefix: ' + result.debug.api_key_prefix : '')
                        + (result.debug.use_global !== undefined ? '\nUse Global: ' + result.debug.use_global : '');
                }

                if (result.success) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: result.success ? 'success' : 'error', message: result.message + debugInfo } }));
                } else {
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: result.success ? 'success' : 'error', message: result.message + debugInfo } }));
                }
            } catch (error) {
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'เกิดข้อผิดพลาด: ' + error.message } }));
            } finally {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }
    };
}

// 🌥️ (2026-05-18) Voice Storage Alpine component — multi-cloud config + test + migrate
function voiceStorage(initial) {
    const csrf = '{{ csrf_token() }}';
    const urls = {
        save: '{{ route("admin.fortune.voice-storage.save") }}',
        test: '{{ route("admin.fortune.voice-storage.test") }}',
        fixSymlink: '{{ route("admin.fortune.voice-storage.fix-symlink") }}',
        migrate: '{{ route("admin.fortune.voice-storage.migrate") }}',
    };

    // 🛠️ (2026-06-22) coerce config → object เสมอ: PHP json_encode([]) = [] (array)
    //   ถ้าปล่อยเป็น array → x-model เขียน prop ได้ แต่ JSON.stringify(array) ทิ้ง prop ทั้งหมด
    //   → config ส่งไป server ว่าง = "กรอกแล้วไม่บันทึก". merge default + ค่าที่มี
    const asCfg = (v, defaults) => (v && typeof v === 'object' && !Array.isArray(v)) ? { ...defaults, ...v } : { ...defaults };

    return {
        driver: initial.driver || 'local',
        r2: asCfg(initial.r2, { account_id: '', access_key_id: '', secret_access_key: '', bucket: '', public_url: '' }),
        s3: asCfg(initial.s3, { access_key_id: '', secret_access_key: '', region: 'ap-southeast-1', bucket: '', endpoint: '', public_url: '' }),
        gcs: asCfg(initial.gcs, { credentials_path: 'storage/app/firebase-credentials.json', bucket: '', public_url: '' }),
        firebase: asCfg(initial.firebase, { credentials_path: 'storage/app/firebase-credentials.json', bucket: '' }),
        busy: false,
        message: '',
        messageOk: false,
        showMigrate: false,
        migrate: { from: 'local', to: 'r2', dryRun: true },
        migrateOutput: '',

        currentConfig() {
            return { [this.driver]: this[this.driver] || {} };
        },

        async testConnection() {
            this.busy = true;
            this.message = '';
            try {
                const res = await fetch(urls.test, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        override_driver: this.driver,
                        override_config: this[this.driver] || {},
                    }),
                });
                const data = await res.json();
                this.messageOk = !!data.success;
                this.message = data.message || (data.success ? 'OK' : 'Failed');
            } catch (e) {
                this.messageOk = false;
                this.message = 'Fetch error: ' + e.message;
            } finally {
                this.busy = false;
            }
        },

        async saveDriver() {
            if (! (await trAsk('บันทึก driver: ' + this.driver + ' + config?\n\nหลังบันทึก voice ใหม่จะใช้ driver นี้ทันที'))) return;
            this.busy = true;
            this.message = '';
            try {
                const res = await fetch(urls.save, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        driver: this.driver,
                        config: {
                            r2: this.r2,
                            s3: this.s3,
                            gcs: this.gcs,
                            firebase: this.firebase,
                        },
                    }),
                });
                const data = await res.json();
                this.messageOk = !!data.success;
                this.message = data.message || (data.success ? 'บันทึกแล้ว' : 'Failed');
            } catch (e) {
                this.messageOk = false;
                this.message = 'Fetch error: ' + e.message;
            } finally {
                this.busy = false;
            }
        },

        async fixSymlink() {
            this.busy = true;
            try {
                const res = await fetch(urls.fixSymlink, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                });
                const data = await res.json();
                this.messageOk = !!data.success;
                this.message = data.message;
            } catch (e) {
                this.messageOk = false;
                this.message = '' + e.message;
            } finally {
                this.busy = false;
            }
        },

        async runMigrate() {
            if (this.migrate.from === this.migrate.to) {
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'from กับ to ต้องไม่เหมือนกัน' } }));
                return;
            }
            const confirmMsg = this.migrate.dryRun
                ? 'ทดลองดูว่าจะย้ายกี่ไฟล์ (dry run — ไม่ย้ายจริง)?'
                : 'ย้ายไฟล์ทั้งหมดจาก ' + this.migrate.from + ' → ' + this.migrate.to + ' จริงๆ?\n\nไฟล์ source จะถูกลบหลังย้าย';
            if (! (await trAsk(confirmMsg))) return;

            this.busy = true;
            this.migrateOutput = 'กำลังย้าย... (อาจใช้เวลาหลายนาที สำหรับไฟล์เยอะ)';
            try {
                const res = await fetch(urls.migrate, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        from: this.migrate.from,
                        to: this.migrate.to,
                        dry_run: this.migrate.dryRun,
                    }),
                });
                const data = await res.json();
                this.messageOk = !!data.success;
                this.message = data.message;
                this.migrateOutput = data.output || JSON.stringify(data, null, 2);
            } catch (e) {
                this.messageOk = false;
                this.message = '' + e.message;
                this.migrateOutput = e.message;
            } finally {
                this.busy = false;
            }
        },
    };
}
</script>
@endpush
@endsection
