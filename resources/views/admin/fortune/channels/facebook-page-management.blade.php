@extends('layouts.admin-v4')

@section('title', 'จัดการ Facebook Page Integration')

@section('content')
{{-- 📘 หน้าจัดการ Facebook Page Integration — ธีม V4 "นวลทองคำ"
     เชื่อมต่อ Page, ตั้งค่า Messenger Profile (Get Started/เมนู/welcome),
     ระบบ Messenger อัตโนมัติ, ตอบกลับ Comment, ข้อมูลธุรกิจ
     🔴 คง AJAX endpoint/payload/CSRF เดิม 100% — Alpine facebookPageMgmt() อยู่ใน scripts stack ตามเดิม
     ตัวแปรจาก controller: $settings, $fbStats, $commentStats --}}
<div class="flex flex-col gap-4" x-data="facebookPageMgmt()">

    <x-royal.page-header class="mb-0" title="จัดการ Facebook Page Integration" icon="fa-flag"
                         :back="Route::has('admin.fortune.channels.index') ? route('admin.fortune.channels.index') : null"
                         sub="เชื่อมต่อ Facebook Page เพื่อให้บริการดูดวงผ่าน Messenger และตอบกลับ Comment อัตโนมัติ">
        @if(Route::has('admin.fortune.settings.index'))
            <a href="{{ route('admin.fortune.settings.index') }}" class="tr-btn tr-btn-primary"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าการเชื่อมต่อ</a>
        @endif
    </x-royal.page-header>

    {{-- ===== Section 1: Pages List (pages_show_list) ===== --}}
    <div class="tr-card p-5">
        <div class="text-base font-semibold flex items-center gap-2 mb-1.5">
            <i class="fas fa-list text-tr-gold-ink"></i>
            <span>เลือก Facebook Page ที่ต้องการเชื่อมต่อ</span>
        </div>
        <p class="text-tr-muted text-xs mb-4">
            เลือก Page ที่คุณเป็นผู้จัดการเพื่อเชื่อมต่อกับระบบดูดวง
        </p>

        {{-- สถานะการเชื่อมต่อปัจจุบัน --}}
        @if($settings->facebook_page_id)
            <div class="rounded-lg border border-tr-border p-4 mb-4 border-l-4 border-l-tr-success bg-tr-success-soft">
                <div class="flex items-center gap-3">
                    <div class="w-[42px] h-[42px] rounded-full bg-tr-success-fill flex items-center justify-center text-white shrink-0">
                        <i class="fas fa-check"></i>
                    </div>
                    <div>
                        <p class="m-0 font-semibold text-tr-success">เชื่อมต่อสำเร็จแล้ว</p>
                        <p class="text-tr-muted mt-0.5 text-sm">Page ID: {{ $settings->facebook_page_id }}</p>
                    </div>
                </div>
            </div>
        @endif

        {{-- รายการ Pages --}}
        <div class="border border-tr-border bg-tr-sunken rounded-xl overflow-hidden">
            <div class="flex items-center justify-between py-3 px-4 border-b border-b-tr-border">
                <span class="text-sm font-semibold text-tr-ink">
                    <i class="fas fa-building text-tr-gold-ink mr-1"></i> Facebook Pages ของคุณ
                </span>
                <button type="button" @click="refreshPages()" class="tr-btn tr-btn-sm">
                    <i class="fas fa-sync-alt" :class="{'fa-spin': loadingPages}"></i> รีเฟรช
                </button>
            </div>

            {{-- Page List Items --}}
            <div>
                @if($settings->facebook_page_id)
                    <div class="flex items-center justify-between gap-3 p-4 flex-wrap">
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 rounded-full bg-tr-info-fill flex items-center justify-center text-white text-lg shrink-0">
                                <i class="fab fa-facebook-f"></i>
                            </div>
                            <div>
                                <p class="m-0 font-semibold text-tr-ink">
                                    {{ $settings->facebook_page_name ?? 'Facebook Page' }}
                                </p>
                                <p class="text-tr-muted mt-0.5 text-sm">
                                    ID: {{ $settings->facebook_page_id }}
                                </p>
                            </div>
                        </div>
                        <span class="tr-pill text-tr-success bg-tr-success-soft">
                            <i class="fas fa-circle-check"></i> เชื่อมต่อแล้ว
                        </span>
                    </div>
                @else
                    <div class="py-9 px-4 text-center">
                        <i class="fab fa-facebook text-4xl text-tr-muted opacity-50 block mb-3"></i>
                        <p class="m-0 text-tr-ink font-semibold">ยังไม่ได้เชื่อมต่อ Facebook Page</p>
                        <p class="text-tr-muted mt-1 text-sm">กรุณาตั้งค่า Facebook App ID และ Page Token ในหน้าตั้งค่า</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- ปุ่ม action --}}
        <div class="flex gap-2.5 flex-wrap mt-4">
            @if(Route::has('admin.fortune.settings.index'))
                <a href="{{ route('admin.fortune.settings.index') }}" class="tr-btn tr-btn-primary tr-btn-sm">
                    <i class="fas fa-gear"></i> ตั้งค่าการเชื่อมต่อ
                </a>
            @endif
            <button type="button" @click="testConnection()" :disabled="testingConnection" class="tr-btn tr-btn-sm">
                <i class="fas" :class="testingConnection ? 'fa-spinner fa-spin' : 'fa-plug'"></i>
                <span x-text="testingConnection ? 'กำลังทดสอบ...' : 'ทดสอบการเชื่อมต่อ'"></span>
            </button>
        </div>
    </div>

    {{-- ===== Section 2: Page Metadata (pages_manage_metadata) ===== --}}
    <div class="tr-card p-5">
        <div class="text-base font-semibold flex items-center gap-2 mb-1.5">
            <i class="fas fa-cogs text-tr-gold-ink"></i>
            <span>ตั้งค่า Page Metadata</span>
        </div>
        <p class="text-tr-muted text-xs mb-4">
            จัดการ Messenger Profile: ปุ่มเริ่มต้น, เมนู, ข้อความต้อนรับ
        </p>

        <div class="grid grid-cols-[repeat(auto-fit,minmax(240px,1fr))] gap-3.5">
            {{-- Get Started Button --}}
            <div class="rounded-lg border border-tr-border p-4 bg-tr-sunken">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 bg-tr-warning-soft">
                        <i class="fas fa-play-circle text-tr-gold-ink"></i>
                    </div>
                    <div>
                        <p class="m-0 font-semibold text-tr-ink">ปุ่มเริ่มต้น</p>
                        <p class="text-tr-muted m-0 text-xs">Get Started Button</p>
                    </div>
                </div>
                <p class="text-tr-muted text-sm mb-3">
                    ปุ่มเริ่มต้นใช้งานที่แสดงเมื่อผู้ใช้เปิดแชทครั้งแรก
                </p>
                <button type="button" @click="setupMessengerProfile()" :disabled="settingUpProfile"
                        class="tr-btn tr-btn-primary tr-btn-sm w-full justify-center">
                    <i class="fas" :class="settingUpProfile ? 'fa-spinner fa-spin' : 'fa-magic'"></i>
                    <span x-text="settingUpProfile ? 'กำลังตั้งค่า...' : 'ตั้งค่า Messenger Profile'"></span>
                </button>
            </div>

            {{-- Persistent Menu --}}
            <div class="rounded-lg border border-tr-border p-4 bg-tr-sunken">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 bg-tr-warning-soft">
                        <i class="fas fa-bars text-tr-violet"></i>
                    </div>
                    <div>
                        <p class="m-0 font-semibold text-tr-ink">เมนูถาวร</p>
                        <p class="text-tr-muted m-0 text-xs">Persistent Menu</p>
                    </div>
                </div>
                <p class="text-tr-muted text-sm mb-3">
                    เมนูลัดแสดงเสมอในแชท เช่น ดูดวง, ถามคำถาม
                </p>
                <div class="text-sm text-tr-success">
                    <i class="fas fa-circle-check"></i> ตั้งค่าพร้อมกับ Messenger Profile
                </div>
            </div>

            {{-- Greeting Text --}}
            <div class="rounded-lg border border-tr-border p-4 bg-tr-sunken">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 bg-tr-warning-soft">
                        <i class="fas fa-comment-dots text-tr-warning"></i>
                    </div>
                    <div>
                        <p class="m-0 font-semibold text-tr-ink">ข้อความต้อนรับ</p>
                        <p class="text-tr-muted m-0 text-xs">Greeting Text</p>
                    </div>
                </div>
                <p class="text-tr-muted text-sm mb-3">
                    ข้อความแรกที่แสดงเมื่อผู้ใช้เปิดแชท
                </p>
                <div class="border border-tr-border bg-tr-sunken rounded-lg py-2.5 px-3 text-sm text-tr-ink">
                    {{ Str::limit($settings->welcome_message ?? 'สวัสดี! ยินดีต้อนรับสู่ระบบดูดวง', 60) }}
                </div>
            </div>
        </div>

        {{-- Webhook Configuration --}}
        <div class="h-px bg-tr-line my-4 mx-0"></div>
        <div class="text-base font-semibold flex items-center gap-2 mb-3.5">
            <i class="fas fa-link text-tr-gold-ink"></i>
            <span>Webhook Configuration</span>
        </div>
        <div class="grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-3.5">
            <div>
                <label class="text-tr-muted block text-xs mb-1.5">Callback URL</label>
                <div class="flex items-center gap-2">
                    <code class="border border-tr-border bg-tr-sunken flex-1 rounded-lg py-2.5 px-3 text-sm text-tr-ink overflow-x-auto whitespace-nowrap">
                        {{ url('/webhook/facebook') }}
                    </code>
                    <button type="button" @click="copyToClipboard('{{ url('/webhook/facebook') }}')" class="tr-btn tr-btn-sm">
                        <i class="fas fa-copy"></i>
                    </button>
                </div>
            </div>
            <div>
                <label class="text-tr-muted block text-xs mb-1.5">Verify Token</label>
                <code class="border border-tr-border bg-tr-sunken block rounded-lg py-2.5 px-3 text-sm text-tr-ink overflow-x-auto whitespace-nowrap">
                    {{ $settings->facebook_verify_token ?? 'ยังไม่ได้ตั้งค่า' }}
                </code>
            </div>
        </div>
        <div class="mt-3.5">
            <label class="text-tr-muted block text-xs mb-1.5">Subscribed Events</label>
            <div class="flex flex-wrap gap-2">
                @foreach(['messages', 'messaging_postbacks', 'feed', 'message_echoes'] as $event)
                    <span class="tr-pill text-xs text-tr-info">
                        <i class="fas fa-check text-xs"></i> {{ $event }}
                    </span>
                @endforeach
            </div>
        </div>
    </div>

    {{-- ===== Section 3: Messaging (pages_messaging) ===== --}}
    <div class="tr-card p-5">
        <div class="text-base font-semibold flex items-center gap-2 mb-1.5">
            <i class="fas fa-comment-alt text-tr-gold-ink"></i>
            <span>ระบบส่งข้อความอัตโนมัติ (Messenger)</span>
        </div>
        <p class="text-tr-muted text-xs mb-4">
            ตอบกลับข้อความผ่าน Messenger โดยอัตโนมัติด้วย AI ดูดวง
        </p>

        {{-- สถิติ Messaging (KPI) --}}
        <div class="grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-3.5 mb-4">
            <div class="rounded-xl border border-tr-border bg-tr-sunken p-4 text-center">
                <div class="text-tr-muted text-xs">คำทำนายทั้งหมด</div>
                <div class="tr-num text-2xl leading-none mt-1 text-tr-info">{{ number_format($fbStats['total_readings']) }}</div>
            </div>
            <div class="rounded-xl border border-tr-border bg-tr-sunken p-4 text-center">
                <div class="text-tr-muted text-xs">คำทำนายเชิงลึก</div>
                <div class="tr-num text-2xl leading-none mt-1 text-tr-violet">{{ number_format($fbStats['total_deep']) }}</div>
            </div>
            <div class="rounded-xl border border-tr-border bg-tr-sunken p-4 text-center">
                <div class="text-tr-muted text-xs">ผู้ใช้ที่ไม่ซ้ำ</div>
                <div class="tr-num text-2xl leading-none mt-1 text-tr-success">{{ number_format($fbStats['unique_users']) }}</div>
            </div>
            <div class="rounded-xl border border-tr-border bg-tr-sunken p-4 text-center">
                <div class="text-tr-muted text-xs">รายได้</div>
                <div class="tr-num text-2xl leading-none mt-1 text-tr-warning">฿{{ number_format($fbStats['total_revenue'], 0) }}</div>
            </div>
        </div>

        {{-- Message Flow Demo --}}
        <div class="border border-tr-border bg-tr-sunken rounded-xl p-4">
            <div class="text-base font-semibold flex items-center gap-2 mb-3.5">
                <i class="fas fa-project-diagram text-tr-gold-ink"></i>
                <span>Flow การทำงานของ Messenger Bot</span>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <div class="tr-pill text-sm py-2.5 px-3.5">
                    <i class="fas fa-user text-tr-info"></i> ผู้ใช้ส่งข้อความ
                </div>
                <i class="fas fa-arrow-right text-tr-muted"></i>
                <div class="tr-pill text-sm py-2.5 px-3.5">
                    <i class="fas fa-robot text-tr-violet"></i> AI วิเคราะห์คำถาม
                </div>
                <i class="fas fa-arrow-right text-tr-muted"></i>
                <div class="tr-pill text-sm py-2.5 px-3.5">
                    <i class="fas fa-star text-tr-success"></i> ส่งคำทำนายกลับ
                </div>
                <i class="fas fa-arrow-right text-tr-muted"></i>
                <div class="tr-pill text-sm py-2.5 px-3.5">
                    <i class="fas fa-coins text-tr-warning"></i> ชำระเงิน (เชิงลึก)
                </div>
            </div>
        </div>

        {{-- Recent Readings --}}
        @if($fbStats['recent_readings']->count() > 0)
            <div class="h-px bg-tr-line my-4 mx-0"></div>
            <div class="text-base font-semibold flex items-center gap-2 mb-3.5">
                <i class="fas fa-history text-tr-gold-ink"></i>
                <span>คำทำนายล่าสุดผ่าน Messenger</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm min-w-[560px]" style="border-collapse:separate; border-spacing:0 8px">
                    <thead>
                        <tr class="text-tr-muted text-left text-xs uppercase" style="letter-spacing:.05em">
                            <th class="py-1.5 px-3">ผู้ใช้</th>
                            <th class="py-1.5 px-3">ประเภท</th>
                            <th class="py-1.5 px-3">สถานะ</th>
                            <th class="py-1.5 px-3">วันที่</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($fbStats['recent_readings'] as $reading)
                            <tr class="rounded-xl" style="box-shadow:var(--inset-sm)">
                                <td class="p-3 text-tr-ink" style="border-radius:14px 0 0 14px">
                                    {{ Str::limit($reading->platform_user_id, 15) }}
                                </td>
                                <td class="p-3">
                                    @if($reading->reading_type === 'deep')
                                        <span class="tr-pill text-tr-violet text-xs"><i class="fas fa-gem"></i> เชิงลึก</span>
                                    @else
                                        <span class="tr-pill text-tr-info text-xs"><i class="fas fa-star"></i> พื้นฐาน</span>
                                    @endif
                                </td>
                                <td class="p-3">
                                    <span class="tr-pill text-tr-success text-xs bg-tr-success-soft">
                                        <i class="fas fa-circle-check"></i> ส่งแล้ว
                                    </span>
                                </td>
                                <td class="p-3 text-tr-muted" style="border-radius:0 14px 14px 0">
                                    {{ $reading->created_at->diffForHumans() }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- ===== Section 4: Comment Engagement (pages_read_engagement) ===== --}}
    <div class="tr-card p-5">
        <div class="text-base font-semibold flex items-center gap-2 mb-1.5">
            <i class="fas fa-comments text-tr-gold-ink"></i>
            <span>ระบบตอบกลับ Comment อัตโนมัติ</span>
        </div>
        <p class="text-tr-muted text-xs mb-4">
            อ่าน Comment บน Page และทักแชทผู้ใช้ที่คอมเม้นต์โดยอัตโนมัติ
        </p>

        <div class="grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-4 mb-4">
            {{-- การตั้งค่า --}}
            <div>
                <div class="text-base font-semibold flex items-center gap-2 mb-3">
                    <i class="fas fa-sliders-h text-tr-gold-ink"></i>
                    <span>การตั้งค่า</span>
                </div>
                <div class="flex flex-col gap-2.5">
                    <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                        <span class="text-sm text-tr-ink">ตอบกลับ Comment อัตโนมัติ</span>
                        @if($settings->comment_engagement_enabled)
                            <span class="tr-pill text-tr-success text-xs bg-tr-success-soft">
                                <i class="fas fa-toggle-on"></i> เปิด
                            </span>
                        @else
                            <span class="tr-pill text-tr-muted text-xs">
                                <i class="fas fa-toggle-off"></i> ปิด
                            </span>
                        @endif
                    </div>
                    <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                        <span class="text-sm text-tr-ink">โหมดการตอบ</span>
                        <span class="text-sm text-tr-info font-semibold">
                            {{ $settings->comment_engagement_mode ?? 'reply_and_dm' }}
                        </span>
                    </div>
                    <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                        <span class="text-sm text-tr-ink">ทักแชทส่วนตัวอัตโนมัติ</span>
                        <span class="tr-pill text-tr-success text-xs bg-tr-success-soft">
                            <i class="fas fa-circle-check"></i> เปิดใช้งาน
                        </span>
                    </div>
                </div>
            </div>

            {{-- สถิติ Comment Engagement --}}
            <div>
                <div class="text-base font-semibold flex items-center gap-2 mb-3">
                    <i class="fas fa-chart-bar text-tr-gold-ink"></i>
                    <span>สถิติ Comment Engagement</span>
                </div>
                @if(!empty($commentStats))
                    <div class="flex flex-col gap-2.5">
                        <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                            <span class="text-sm text-tr-ink">Comment ที่รับมา</span>
                            <span class="tr-num font-bold text-tr-info">{{ number_format($commentStats['total'] ?? 0) }}</span>
                        </div>
                        <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                            <span class="text-sm text-tr-ink">ตอบกลับแล้ว</span>
                            <span class="tr-num font-bold text-tr-success">{{ number_format($commentStats['replied'] ?? 0) }}</span>
                        </div>
                        <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                            <span class="text-sm text-tr-ink">ทักแชทส่วนตัวแล้ว</span>
                            <span class="tr-num font-bold text-tr-violet">{{ number_format($commentStats['dm_sent'] ?? 0) }}</span>
                        </div>
                    </div>
                @else
                    <div class="border border-tr-border bg-tr-sunken rounded-xl text-center py-7 px-4">
                        <i class="fas fa-chart-line text-3xl text-tr-muted opacity-50 block mb-2"></i>
                        <p class="text-tr-muted m-0 text-sm">ยังไม่มีข้อมูลสถิติ</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- Comment Reply Templates --}}
        <div class="border border-tr-border bg-tr-sunken rounded-xl p-4">
            <div class="text-base font-semibold flex items-center gap-2 mb-3.5">
                <i class="fas fa-envelope-open-text text-tr-gold-ink"></i>
                <span>ข้อความที่ใช้ตอบกลับ</span>
            </div>
            <div class="grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-3.5">
                <div class="border border-tr-border bg-tr-sunken rounded-xl py-3 px-3.5">
                    <label class="text-tr-muted text-xs uppercase font-semibold" style="letter-spacing:.04em">ตอบกลับใต้ Comment</label>
                    <p class="mt-1.5 text-sm text-tr-ink">
                        {{ $settings->comment_reply_template ?? 'ขอบคุณที่สนใจค่ะ ทักแชทมาเพื่อดูดวงได้เลยนะคะ' }}
                    </p>
                </div>
                <div class="border border-tr-border bg-tr-sunken rounded-xl py-3 px-3.5">
                    <label class="text-tr-muted text-xs uppercase font-semibold" style="letter-spacing:.04em">ทักแชทส่วนตัว (DM)</label>
                    <p class="mt-1.5 text-sm text-tr-ink">
                        {{ $settings->comment_dm_template ?? 'สวัสดีค่ะ เห็นว่าสนใจดูดวง พิมพ์วันเกิดมาได้เลยนะคะ' }}
                    </p>
                </div>
            </div>
        </div>

        {{-- Comment Flow --}}
        <div class="border border-tr-border bg-tr-sunken rounded-xl p-4 mt-3.5">
            <div class="text-base font-semibold flex items-center gap-2 mb-3.5">
                <i class="fas fa-project-diagram text-tr-warning"></i>
                <span>Flow: Comment → Auto DM</span>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <div class="rounded-lg border border-tr-border flex items-center gap-2 py-2.5 px-3.5 text-sm text-tr-ink">
                    <i class="fas fa-comment text-tr-warning"></i> ผู้ใช้ Comment
                </div>
                <i class="fas fa-arrow-right text-tr-muted"></i>
                <div class="rounded-lg border border-tr-border flex items-center gap-2 py-2.5 px-3.5 text-sm text-tr-ink">
                    <i class="fas fa-robot text-tr-info"></i> Webhook รับ Event
                </div>
                <i class="fas fa-arrow-right text-tr-muted"></i>
                <div class="rounded-lg border border-tr-border flex items-center gap-2 py-2.5 px-3.5 text-sm text-tr-ink">
                    <i class="fas fa-reply text-tr-success"></i> ตอบ Comment
                </div>
                <i class="fas fa-arrow-right text-tr-muted"></i>
                <div class="rounded-lg border border-tr-border flex items-center gap-2 py-2.5 px-3.5 text-sm text-tr-ink">
                    <i class="fas fa-paper-plane text-tr-violet"></i> ทักแชท DM ทันที
                </div>
            </div>
        </div>
    </div>

    {{-- ===== Section 5: Business Management (business_management) ===== --}}
    <div class="tr-card p-5">
        <div class="text-base font-semibold flex items-center gap-2 mb-1.5">
            <i class="fas fa-building text-tr-gold-ink"></i>
            <span>การจัดการธุรกิจ</span>
        </div>
        <p class="text-tr-muted text-xs mb-4">
            ข้อมูลธุรกิจและการเชื่อมต่อกับ Facebook Business Manager
        </p>

        <div class="grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-4">
            {{-- ข้อมูล App --}}
            <div>
                <div class="text-base font-semibold flex items-center gap-2 mb-3">
                    <i class="fas fa-info-circle text-tr-gold-ink"></i>
                    <span>ข้อมูล App</span>
                </div>
                <div class="flex flex-col gap-2">
                    <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                        <span class="text-tr-muted text-sm">App ID</span>
                        <span class="text-sm font-mono text-tr-ink">{{ $settings->facebook_app_id ?? 'ไม่ได้ตั้งค่า' }}</span>
                    </div>
                    <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                        <span class="text-tr-muted text-sm">Page ID</span>
                        <span class="text-sm font-mono text-tr-ink">{{ $settings->facebook_page_id ?? 'ไม่ได้ตั้งค่า' }}</span>
                    </div>
                    <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                        <span class="text-tr-muted text-sm">สถานะ</span>
                        @if($settings->facebook_page_token)
                            <span class="tr-pill text-tr-success text-xs bg-tr-success-soft"><i class="fas fa-circle-check"></i> เชื่อมต่อแล้ว</span>
                        @else
                            <span class="tr-pill text-tr-warning text-xs bg-tr-warning-soft"><i class="fas fa-triangle-exclamation"></i> รอตั้งค่า</span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- ความปลอดภัย --}}
            <div>
                <div class="text-base font-semibold flex items-center gap-2 mb-3">
                    <i class="fas fa-shield-alt text-tr-gold-ink"></i>
                    <span>ความปลอดภัย</span>
                </div>
                <div class="flex flex-col gap-2">
                    <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                        <span class="text-tr-muted text-sm">Webhook Signature</span>
                        <span class="text-sm text-tr-success"><i class="fas fa-circle-check"></i> เปิดใช้งาน (SHA256)</span>
                    </div>
                    <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                        <span class="text-tr-muted text-sm">Admin Handover</span>
                        <span class="text-sm" style="color:{{ ($settings->admin_handover_enabled ?? false) ? 'var(--tr-success)' : 'var(--ink2)' }}">
                            <i class="fas {{ ($settings->admin_handover_enabled ?? false) ? 'fa-circle-check' : 'fa-circle-minus' }}" aria-hidden="true"></i> {{ ($settings->admin_handover_enabled ?? false) ? 'เปิด' : 'ปิด' }}
                        </span>
                    </div>
                    <div class="border border-tr-border bg-tr-sunken flex items-center justify-between gap-2.5 py-3 px-3.5 rounded-xl">
                        <span class="text-tr-muted text-sm">Graph API Version</span>
                        <span class="text-sm text-tr-ink">{{ \App\Support\FacebookGraphApi::VERSION }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- scripts stack: Alpine facebookPageMgmt() — คง AJAX endpoint/payload/CSRF เดิม 100%
     ไม่ใช้ alertMessage box เดิมแล้ว → เปลี่ยนเป็น toast ของ layout admin-v4 ($dispatch notify) --}}
@push('scripts')
<script>
function facebookPageMgmt() {
    return {
        loadingPages: false,
        testingConnection: false,
        settingUpProfile: false,

        // รีเฟรช Page list
        refreshPages() {
            this.loadingPages = true;
            setTimeout(() => {
                this.loadingPages = false;
                this.showAlert('รีเฟรชรายการ Pages สำเร็จ', 'success');
            }, 1500);
        },

        // ทดสอบการเชื่อมต่อ
        async testConnection() {
            this.testingConnection = true;
            try {
                const response = await fetch('{{ route("admin.fortune.channels.test-facebook") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });
                const data = await response.json();
                this.showAlert(data.message, data.success ? 'success' : 'error');
            } catch (e) {
                this.showAlert('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.testingConnection = false;
        },

        // ตั้งค่า Messenger Profile
        async setupMessengerProfile() {
            this.settingUpProfile = true;
            try {
                const response = await fetch('{{ route("admin.fortune.channels.setup-facebook-messenger") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });
                const data = await response.json();
                this.showAlert(data.message, data.success ? 'success' : 'error');
            } catch (e) {
                this.showAlert('เกิดข้อผิดพลาด', 'error');
            }
            this.settingUpProfile = false;
        },

        // คัดลอกข้อความ
        copyToClipboard(text) {
            navigator.clipboard.writeText(text);
            this.showAlert('คัดลอกแล้ว', 'success');
        },

        // แสดง Alert ผ่าน toast ของ layout admin-v4
        showAlert(message, type) {
            this.$dispatch('notify', { type: type === 'error' ? 'error' : 'success', message: message });
        }
    };
}
</script>
@endpush
@endsection
