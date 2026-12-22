{{-- หน้าจัดการช่องทางรับส่งข้อความ — ธีม V4 "นวลทองคำ" (Nuan Gold Clay) --}}
@extends('layouts.admin-v4')

@section('title', 'ช่องทาง FB / LINE / Telegram')

@section('content')
{{-- คอนเทนเนอร์หลัก: ผูก Alpine state เดิม (fortuneChannels) ทั้งหมด --}}
<div class="flex flex-col gap-4" x-data="fortuneChannels()">

    <x-royal.page-header class="mb-0" title="ช่องทาง FB / LINE / Telegram" icon="fa-inbox"
                         sub="เชื่อมต่อช่องทางต่างๆ เพื่อรับคำถามดูดวงจากผู้ใช้ — รองรับ Facebook Messenger, LINE Official Account และ Telegram">
        {{-- ลิงก์ไปหน้าตั้งค่า (ห่อ Route::has กันพัง) --}}
        @if(Route::has('admin.fortune.settings.index'))
            <a href="{{ route('admin.fortune.settings.index') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ไปหน้าตั้งค่า</a>
        @endif
    </x-royal.page-header>

    {{-- ===== KPI / สถานะช่องทาง (Facebook + LINE) ===== --}}
    <div class="grid grid-cols-[repeat(auto-fit,minmax(320px,1fr))] gap-4">

        {{-- ---------- Facebook Messenger ---------- --}}
        <div class="tr-card p-5 border-l-4 border-l-tr-info">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div class="flex items-center gap-3">
                    <div class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised w-[46px] h-[46px] text-xl text-tr-info">
                        <i class="fab fa-facebook-messenger"></i>
                    </div>
                    <div>
                        <div class="text-base font-bold text-tr-ink">Facebook Messenger</div>
                        @if($settings->hasFacebookConfigured())
                            <span class="tr-pill mt-1 text-tr-success bg-tr-success-soft">
                                <span class="inline-block w-[7px] h-[7px] rounded-full bg-tr-success-fill mr-1"></span>
                                เชื่อมต่อแล้ว
                            </span>
                        @else
                            <span class="tr-pill mt-1 text-tr-warning bg-tr-warning-soft">
                                <span class="inline-block w-[7px] h-[7px] rounded-full bg-tr-warning-fill mr-1"></span>
                                ยังไม่ได้ตั้งค่า
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- สถิติ Facebook --}}
            <div class="grid grid-cols-3 gap-2.5">
                <div class="border border-tr-border bg-tr-sunken py-3 px-2 text-center rounded-xl">
                    <div class="tr-num text-xl font-bold text-tr-ink">{{ number_format($stats['facebook']['total']) }}</div>
                    <div class="text-tr-muted text-xs mt-0.5">คำทำนาย</div>
                </div>
                <div class="border border-tr-border bg-tr-sunken py-3 px-2 text-center rounded-xl">
                    <div class="tr-num text-xl font-bold text-tr-ink">{{ number_format($stats['facebook']['unique_users']) }}</div>
                    <div class="text-tr-muted text-xs mt-0.5">ผู้ใช้</div>
                </div>
                <div class="border border-tr-border bg-tr-sunken py-3 px-2 text-center rounded-xl">
                    <div class="tr-num text-xl font-bold text-tr-success">฿{{ number_format($stats['facebook']['total_revenue'], 0) }}</div>
                    <div class="text-tr-muted text-xs mt-0.5">รายได้</div>
                </div>
            </div>

            {{-- ปุ่ม action Facebook --}}
            <div class="h-px bg-tr-line mt-4 mb-3.5"></div>
            <div class="flex flex-wrap gap-2">
                @if(Route::has('admin.fortune.settings.index'))
                <a href="{{ route('admin.fortune.settings.index') }}" class="tr-btn tr-btn-sm">
                    <i class="fas fa-cog"></i>&nbsp; ตั้งค่า Facebook
                </a>
                @endif
                {{-- ตั้งค่าปุ่มเริ่มต้น Messenger (AJAX setupFacebookMessenger เดิม) --}}
                <button type="button" @click="setupFacebookMessenger()"
                        :disabled="setupingFacebook"
                        class="tr-btn tr-btn-sm opacity-100"
                        :style="setupingFacebook ? 'opacity:.55; cursor:not-allowed;' : ''">
                    <i class="fas" :class="setupingFacebook ? 'fa-spinner fa-spin' : 'fa-play-circle'"></i>&nbsp;
                    <span x-text="setupingFacebook ? 'กำลังตั้งค่า...' : 'ตั้งค่าปุ่มเริ่มต้น'"></span>
                </button>
            </div>
        </div>

        {{-- ---------- LINE Official Account ---------- --}}
        <div class="tr-card p-5 border-l-4 border-l-tr-success">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div class="flex items-center gap-3">
                    <div class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised w-[46px] h-[46px] text-xl text-tr-success">
                        <i class="fab fa-line"></i>
                    </div>
                    <div>
                        <div class="text-base font-bold text-tr-ink">LINE Official Account</div>
                        @if($settings->line_enabled && $settings->hasLineConfigured())
                            <span class="tr-pill mt-1 text-tr-success bg-tr-success-soft">
                                <span class="inline-block w-[7px] h-[7px] rounded-full bg-tr-success-fill mr-1"></span>
                                เปิดใช้งาน
                            </span>
                        @elseif($settings->hasLineConfigured())
                            <span class="tr-pill mt-1 text-tr-warning bg-tr-warning-soft">
                                <span class="inline-block w-[7px] h-[7px] rounded-full bg-tr-warning-fill mr-1"></span>
                                ตั้งค่าแล้ว (ยังไม่เปิด)
                            </span>
                        @else
                            <span class="tr-pill mt-1 text-tr-muted bg-tr-neutral-soft">
                                <span class="inline-block w-[7px] h-[7px] rounded-full bg-tr-muted mr-1"></span>
                                ยังไม่ได้ตั้งค่า
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- สถิติ LINE --}}
            <div class="grid grid-cols-3 gap-2.5">
                <div class="border border-tr-border bg-tr-sunken py-3 px-2 text-center rounded-xl">
                    <div class="tr-num text-xl font-bold text-tr-ink">{{ number_format($stats['line']['total']) }}</div>
                    <div class="text-tr-muted text-xs mt-0.5">คำทำนาย</div>
                </div>
                <div class="border border-tr-border bg-tr-sunken py-3 px-2 text-center rounded-xl">
                    <div class="tr-num text-xl font-bold text-tr-ink">{{ number_format($stats['line']['unique_users']) }}</div>
                    <div class="text-tr-muted text-xs mt-0.5">ผู้ใช้</div>
                </div>
                <div class="border border-tr-border bg-tr-sunken py-3 px-2 text-center rounded-xl">
                    <div class="tr-num text-xl font-bold text-tr-success">฿{{ number_format($stats['line']['total_revenue'], 0) }}</div>
                    <div class="text-tr-muted text-xs mt-0.5">รายได้</div>
                </div>
            </div>

            <div class="h-px bg-tr-line mt-4 mb-3.5"></div>
            <div class="text-tr-muted text-xs">
                <i class="fas fa-wand-magic-sparkles text-tr-gold-ink mr-1"></i>
                รองรับ Flex Message สวยงาม
            </div>
        </div>

        {{-- ---------- ✈️ Telegram Bot (2026-09-13) ---------- --}}
        <div class="tr-card p-5 border-l-4 border-l-tr-info">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div class="flex items-center gap-3">
                    <div class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised w-[46px] h-[46px] text-xl text-tr-info">
                        <i class="fab fa-telegram"></i>
                    </div>
                    <div>
                        <div class="text-base font-bold text-tr-ink">Telegram Bot</div>
                        @if($telegram['enabled'] && $telegram['configured'])
                            <span class="tr-pill mt-1 text-tr-success bg-tr-success-soft">
                                <span class="inline-block w-[7px] h-[7px] rounded-full bg-tr-success-fill mr-1"></span>
                                เปิดใช้งาน
                            </span>
                        @elseif($telegram['configured'])
                            <span class="tr-pill mt-1 text-tr-warning bg-tr-warning-soft">
                                <span class="inline-block w-[7px] h-[7px] rounded-full bg-tr-warning-fill mr-1"></span>
                                ตั้งค่าแล้ว (ยังไม่เปิด)
                            </span>
                        @else
                            <span class="tr-pill mt-1 text-tr-muted bg-tr-neutral-soft">
                                <span class="inline-block w-[7px] h-[7px] rounded-full bg-tr-muted mr-1"></span>
                                ยังไม่ได้ตั้งค่า
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- สถิติ Telegram --}}
            <div class="grid grid-cols-3 gap-2.5">
                <div class="border border-tr-border bg-tr-sunken py-3 px-2 text-center rounded-xl">
                    <div class="tr-num text-xl font-bold text-tr-ink">{{ number_format($stats['telegram']['total']) }}</div>
                    <div class="text-tr-muted text-xs mt-0.5">คำทำนาย</div>
                </div>
                <div class="border border-tr-border bg-tr-sunken py-3 px-2 text-center rounded-xl">
                    <div class="tr-num text-xl font-bold text-tr-ink">{{ number_format($stats['telegram']['unique_users']) }}</div>
                    <div class="text-tr-muted text-xs mt-0.5">ผู้ใช้</div>
                </div>
                <div class="border border-tr-border bg-tr-sunken py-3 px-2 text-center rounded-xl">
                    <div class="tr-num text-xl font-bold text-tr-success">฿{{ number_format($stats['telegram']['total_revenue'], 0) }}</div>
                    <div class="text-tr-muted text-xs mt-0.5">รายได้</div>
                </div>
            </div>

            <div class="h-px bg-tr-line mt-4 mb-3.5"></div>
            <div class="text-tr-muted text-xs">
                @if($telegram['username'])
                    <i class="fas fa-link text-tr-info mr-1"></i>
                    <a class="text-tr-gold-ink underline" href="https://t.me/{{ $telegram['username'] }}" target="_blank" rel="noopener">t.me/{{ $telegram['username'] }}</a>
                @else
                    <i class="fas fa-wand-magic-sparkles text-tr-gold-ink mr-1"></i>
                    ปุ่มกดสวยงาม · ส่งหาลูกค้าได้ไม่จำกัด
                @endif
            </div>
        </div>
    </div>

    {{-- ===== ✈️ ตั้งค่า Telegram Bot (ฟอร์มแยก — ไม่ยุ่งกับฟอร์ม LINE) ===== --}}
    <div class="tr-card p-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div class="flex items-center gap-3">
                <div class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised w-[42px] h-[42px] text-lg text-tr-info">
                    <i class="fab fa-telegram"></i>
                </div>
                <div>
                    <div class="text-base font-bold text-tr-ink">Telegram Bot</div>
                    <p class="text-tr-muted text-xs mt-1">
                        แม่หมอตัวเดียวกับ Facebook / LINE — จ่ายเงินด้วย QR พร้อมเพย์ + ตัดบิลอัตโนมัติด้วย SMS Checker เหมือนเดิม
                    </p>
                </div>
            </div>
        </div>

        <form class="flex flex-col gap-4" action="{{ route('admin.fortune.channels.telegram.update') }}" method="POST">
            @csrf
            @method('PUT')

            {{-- สวิตช์เปิด/ปิด --}}
            <label class="flex items-center gap-3 cursor-pointer">
                <span class="relative inline-flex items-center">
                    <input class="tr-switch" type="checkbox" role="switch" name="telegram_enabled" value="1"
                           {{ $telegram['enabled'] ? 'checked' : '' }}
                           x-model="telegramEnabled">
                </span>
                <span class="text-sm font-bold text-tr-ink">เปิดรับข้อความจาก Telegram</span>
            </label>

            {{-- Bot Token — ไม่แสดงค่าจริงบนหน้าเว็บ (แสดงแบบปิดบัง) · เว้นว่าง = ใช้ค่าเดิม --}}
            <div>
                <label class="block text-xs font-semibold text-tr-muted mb-1.5">
                    Bot Token จาก @BotFather
                </label>
                <input class="tr-input font-mono" type="password" name="telegram_bot_token" autocomplete="new-password"
                           placeholder="{{ $telegram['configured'] ? 'บันทึกไว้แล้ว: '.$telegram['masked_token'].' (เว้นว่าง = ใช้ค่าเดิม)' : '123456789:AAxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx' }}">
                @error('telegram_bot_token')
                    <p class="mt-1.5 mr-0.5 ml-0.5 text-xs text-tr-danger">{{ $message }}</p>
                @enderror
                <p class="text-tr-muted mt-1.5 mr-0.5 ml-0.5 text-xs">
                    ระบบจะทดสอบกับ Telegram ก่อนบันทึก — กรอกผิดจะไม่ถูกบันทึก · token ถูกเข้ารหัสในฐานข้อมูล
                </p>
            </div>

            {{-- Webhook URL --}}
            <div class="border border-tr-border bg-tr-sunken p-4 rounded-xl border-l-4 border-l-tr-info">
                <div class="flex items-start gap-2.5">
                    <i class="fas fa-link text-tr-info mt-0.5"></i>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-semibold text-tr-ink mb-1.5">
                            Webhook URL (ระบบตั้งให้เองเมื่อกดปุ่ม "ตั้งค่า Webhook")
                        </p>
                        <code class="block overflow-x-auto whitespace-nowrap bg-tr-surface py-2 px-3 rounded-lg text-xs text-tr-ink">{{ $telegram['webhook_url'] }}</code>
                        <p class="text-tr-muted mt-1.5 text-xs">
                            @if($telegram['webhook_set_at'])
                                <i class="fas fa-circle-check text-tr-success"></i> ตั้งค่าล่าสุดเมื่อ {{ $telegram['webhook_set_at'] }}
                            @else
                                <i class="fas fa-circle-exclamation text-tr-warning"></i> ยังไม่ได้ตั้งค่า Webhook
                            @endif
                        </p>
                    </div>
                </div>
            </div>

            {{-- ผลทดสอบ --}}
            <template x-if="telegramResult">
                <div class="border border-tr-border bg-tr-sunken py-3.5 px-4 rounded-xl text-xs"
                     :style="telegramResult.success ? 'border-left:4px solid var(--tr-success);' : 'border-left:4px solid var(--tr-danger);'">
                    <div class="font-bold text-tr-ink" x-text="telegramResult.message"></div>
                    <template x-if="telegramResult.data">
                        <div class="text-tr-muted mt-1.5 leading-relaxed">
                            <div>Webhook ชี้มาที่ระบบเรา: <strong x-text="telegramResult.data.webhook_matches ? 'ใช่' : 'ยังไม่ใช่ — กดตั้งค่า Webhook'"></strong></div>
                            <div>ข้อความค้างรอส่ง: <strong x-text="telegramResult.data.pending_update_count"></strong></div>
                            <div x-show="telegramResult.data.last_error_message">ข้อผิดพลาดล่าสุด: <span x-text="telegramResult.data.last_error_message"></span></div>
                        </div>
                    </template>
                </div>
            </template>

            {{-- ปุ่ม --}}
            <div class="flex flex-wrap gap-2.5">
                <button type="submit" class="tr-btn tr-btn-primary">
                    <i class="fas fa-save"></i>&nbsp; บันทึก Telegram
                </button>
                <button type="button" @click="testTelegram()" :disabled="telegramBusy" class="tr-btn"
                        :style="telegramBusy ? 'opacity:.55; cursor:not-allowed;' : ''">
                    <i class="fas fa-plug"></i>&nbsp; ทดสอบการเชื่อมต่อ
                </button>
                <button type="button" @click="setupTelegramWebhook()" :disabled="telegramBusy || !{{ $telegram['configured'] ? 'true' : 'false' }}" class="tr-btn"
                        :style="(telegramBusy || !{{ $telegram['configured'] ? 'true' : 'false' }}) ? 'opacity:.55; cursor:not-allowed;' : ''">
                    <i class="fas" :class="telegramBusy ? 'fa-spinner fa-spin' : 'fa-satellite-dish'"></i>&nbsp; ตั้งค่า Webhook
                </button>
                @if($telegram['configured'])
                    {{-- ลบ token = ปิดบอททันที → ต้องยืนยันก่อน --}}
                    <button type="submit" name="telegram_clear_token" value="1" class="tr-btn text-tr-danger"
                           
                            data-confirm="ลบ Bot Token และปิด Telegram ทันที?&#10;ลูกค้าที่คุยค้างอยู่จะไม่ได้รับคำตอบจนกว่าจะกรอก token ใหม่" data-confirm-tone="danger" data-confirm-ok="ลบ Token">
                        <i class="fas fa-trash"></i>&nbsp; ลบ Token
                    </button>
                @endif
            </div>

            {{-- วิธีตั้งค่า --}}
            <div class="border border-tr-border bg-tr-sunken p-4 rounded-xl">
                <div class="text-sm font-bold text-tr-ink mb-2">
                    <i class="fas fa-book text-tr-gold-ink"></i>&nbsp; วิธีตั้งค่า (ทำครั้งเดียว)
                </div>
                <ol class="text-tr-muted m-0 pl-5 text-xs leading-loose">
                    <li>เปิด Telegram ค้นหา <strong>@BotFather</strong> → พิมพ์ <code>/newbot</code> → ตั้งชื่อบอทและ username (ต้องลงท้ายด้วย bot)</li>
                    <li>คัดลอก Token ที่ BotFather ให้มา วางในช่องด้านบน แล้วกด "บันทึก Telegram"</li>
                    <li>กด "ตั้งค่า Webhook" → เปิดสวิตช์ "เปิดรับข้อความ" แล้วกดบันทึกอีกครั้ง</li>
                    <li>ลองทักบอทจากมือถือ (กด Start) — แม่หมอจะทักกลับทันที</li>
                </ol>
            </div>
        </form>
    </div>

    {{-- ===== 🔔 บอทแจ้งเตือนแอดมิน — คนละตัวกับบอทแม่หมอ (2026-09-19) ===== --}}
    {{-- เจ้าของยืนยัน: "bot แจ้งเตือน กับบอท แม่หมอ คนละตัวกันนะ" ⇒ คนละ token คนละการ์ด --}}
    <div class="tr-card p-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div class="flex items-center gap-3">
                <div class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised w-[42px] h-[42px] text-lg text-tr-warning">
                    <i class="fas fa-bell"></i>
                </div>
                <div>
                    <div class="text-base font-bold text-tr-ink">แจ้งเตือนแอดมิน (Telegram)</div>
                    <p class="text-tr-muted text-xs mt-1">
                        <strong class="text-tr-danger">คนละบอทกับแม่หมอ</strong> — ตัวนี้ส่งหาแอดมินเท่านั้น ลูกค้าไม่เห็น
                    </p>
                </div>
            </div>
            <div>
                @if($telegramAlert['configured'])
                    <span class="tr-pill text-tr-success font-bold bg-tr-success-soft">
                        <i class="fas fa-circle-check"></i>&nbsp; เปิดใช้งานอยู่
                    </span>
                @else
                    <span class="tr-pill text-tr-warning font-bold bg-tr-warning-soft">
                        <i class="fas fa-circle-exclamation"></i>&nbsp; ยังไม่ได้ตั้งค่า — เตือนผ่าน LINE OA อยู่
                    </span>
                @endif
            </div>
        </div>

        <form class="flex flex-col gap-4" action="{{ route('admin.fortune.channels.telegram-alert.update') }}" method="POST">
            @csrf
            @method('PUT')

            <div>
                <label class="block text-sm font-bold text-tr-ink mb-1.5">
                    Bot Token ของบอทแจ้งเตือน
                </label>
                <input type="password" name="telegram_alert_bot_token" autocomplete="new-password"
                       placeholder="{{ $telegramAlert['configured'] ? 'บันทึกไว้แล้ว — เว้นว่างไว้ถ้าไม่เปลี่ยน' : '123456789:AAxxxxxxxxxxxxxxxxxxxxxxxxxxxxx' }}"
                       class="tr-input w-full">
                <p class="text-tr-muted mt-1.5 text-xs">
                    สร้างบอทใหม่ที่ @BotFather — <strong>ห้ามใช้ token เดียวกับบอทแม่หมอ</strong> · token ถูกเข้ารหัสในฐานข้อมูล
                </p>
            </div>

            <div>
                <label class="block text-sm font-bold text-tr-ink mb-1.5">
                    Chat ID ของคนที่จะรับแจ้งเตือน
                </label>
                <input type="text" name="telegram_alert_chat_id" inputmode="numeric"
                       value="{{ $telegramAlert['chat_id'] }}"
                       placeholder="123456789"
                       class="tr-input w-full">
                <p class="text-tr-muted mt-1.5 text-xs">
                    ต้อง <strong>ทักบอทตัวนี้ก่อน 1 ครั้ง</strong> แล้วเปิด
                    <code>api.telegram.org/bot&lt;TOKEN&gt;/getUpdates</code> → อ่าน <code>result[0].message.chat.id</code>
                </p>
            </div>

            <div class="border border-tr-border bg-tr-sunken p-4 rounded-xl border-l-4 border-l-tr-warning">
                <div class="text-xs font-bold text-tr-ink mb-1.5">
                    <i class="fas fa-triangle-exclamation text-tr-warning"></i>&nbsp; เรื่องที่จะถูกส่งมาที่นี่
                </div>
                <ul class="text-tr-muted m-0 pl-5 text-xs leading-loose">
                    <li>AI ค้างหลังลูกค้าจ่ายเงินแล้ว</li>
                    <li>บิลจ่ายแล้วแต่คำทำนายไม่ออก</li>
                    <li>คีย์ AI พัง / กลับมาใช้ได้</li>
                    <li>ดวงรายวันไม่ถูกสร้าง หรือสร้างรูปไม่ได้</li>
                </ul>
                <p class="text-tr-muted mt-2 text-xs">
                    ตั้งค่าแล้วจะ <strong>เลิกกินโควตา LINE push (300 ครั้ง/เดือน)</strong> ที่สงวนไว้ให้ลูกค้าที่จ่ายเงิน
                </p>
            </div>

            <div class="flex flex-wrap gap-2.5">
                <button type="submit" class="tr-btn tr-btn-primary">
                    <i class="fas fa-paper-plane"></i>&nbsp; บันทึก + ส่งข้อความทดสอบ
                </button>
                @if($telegramAlert['configured'])
                    <button type="submit" name="telegram_alert_clear" value="1" class="tr-btn text-tr-danger"
                           
                            data-confirm="ลบบอทแจ้งเตือน?&#10;ระบบจะกลับไปเตือนผ่าน LINE OA ซึ่งกินโควตา push" data-confirm-tone="danger" data-confirm-ok="ลบ">
                        <i class="fas fa-trash"></i>&nbsp; ลบ
                    </button>
                @endif
            </div>
            <p class="text-tr-muted m-0 text-xs">
                กดบันทึกแล้วระบบจะ <strong>ยิงข้อความทดสอบจริงทันที</strong> — ถ้าไม่ถึงมือ จะไม่บันทึกให้
            </p>
        </form>
    </div>


    {{-- ===== Cloudflare Workers AI (เจนภาพดวงประจำวัน) ===== --}}
    <div class="tr-card p-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div class="flex items-center gap-3">
                <div class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised w-[42px] h-[42px] text-lg text-tr-warning">
                    <i class="fas fa-cloud"></i>
                </div>
                <div>
                    <div class="text-base font-bold text-tr-ink">
                        Cloudflare Workers AI
                        <span class="text-tr-muted text-xs font-medium">(เจนภาพดวงประจำวัน)</span>
                    </div>
                    <p class="text-tr-muted text-xs mt-1">
                        ใช้ FLUX-1-schnell สร้างภาพประกอบโพสดวง — ฟรี ~40 ภาพ/วัน
                    </p>
                </div>
            </div>

            {{-- Status badge --}}
            @if(($cloudflareAi['configured'] ?? false))
                <span class="tr-pill text-tr-success bg-tr-success-soft">
                    <span class="inline-block w-[7px] h-[7px] rounded-full bg-tr-success-fill mr-1"></span>
                    @if($cloudflareAi['using_env_fallback'] ?? false)
                        ใช้คีย์จาก .env (TPIX)
                    @else
                        เชื่อมต่อแล้ว
                    @endif
                </span>
            @else
                <span class="tr-pill text-tr-warning bg-tr-warning-soft">
                    <span class="inline-block w-[7px] h-[7px] rounded-full bg-tr-warning-fill mr-1"></span>
                    ยังไม่ได้ตั้งค่า
                </span>
            @endif
        </div>

        @if(! ($cloudflareAi['available'] ?? false))
            {{-- provider ไม่พร้อม --}}
            <div class="border border-tr-border bg-tr-sunken py-3.5 px-4 rounded-xl border-l-4 border-l-tr-danger">
                <p class="m-0 text-sm text-tr-danger">
                    <i class="fas fa-triangle-exclamation"></i>
                    {{ $cloudflareAi['reason'] ?? 'Cloudflare AI provider ไม่พร้อม' }}
                </p>
            </div>
        @else
            {{-- ฟอร์มบันทึก Cloudflare AI: คง action/method/@csrf/@method('PUT') + field เดิม --}}
            <form class="flex flex-col gap-4" action="{{ route('admin.fortune.channels.cloudflare-ai.update') }}" method="POST">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-4">
                    {{-- Account ID --}}
                    <div>
                        <label class="block text-xs font-semibold text-tr-muted mb-1.5">
                            Account ID <span class="text-tr-danger">*</span>
                        </label>
                        <input class="tr-input font-mono" type="text" name="cloudflare_account_id"
                                   value="{{ old('cloudflare_account_id', $cloudflareAi['account_id'] ?? '') }}"
                                   placeholder="32-character hex ID">
                        <p class="text-tr-muted mt-1.5 mr-0.5 ml-0.5 text-xs">
                            หาได้ที่ <a class="text-tr-gold-ink underline" href="https://dash.cloudflare.com" target="_blank">dash.cloudflare.com</a> → sidebar ขวา → Account ID
                        </p>
                    </div>

                    {{-- API Token --}}
                    <div>
                        <label class="block text-xs font-semibold text-tr-muted mb-1.5">
                            API Token <span class="text-tr-danger">*</span>
                        </label>
                        <input class="tr-input font-mono" type="password" name="cloudflare_api_token"
                                   placeholder="{{ ! empty($cloudflareAi['masked_token']) ? $cloudflareAi['masked_token'] . ' (กรอกใหม่เพื่อเปลี่ยน)' : 'กรอก API Token...' }}">
                        <p class="text-tr-muted mt-1.5 mr-0.5 ml-0.5 text-xs">
                            <a class="text-tr-gold-ink underline" href="https://dash.cloudflare.com/profile/api-tokens" target="_blank">สร้าง Token ใหม่</a> →
                            permissions: <code class="text-xs py-0 px-1 rounded-md" style="background:var(--inset)">Account.Workers AI:Read</code>
                        </p>
                    </div>
                </div>

                @if($cloudflareAi['using_env_fallback'] ?? false)
                    <div class="border border-tr-border bg-tr-sunken py-3 px-3.5 rounded-xl text-xs text-tr-muted border-l-4 border-l-tr-info">
                        <i class="fas fa-circle-info text-tr-info"></i>
                        ขณะนี้ใช้คีย์จาก <code class="text-xs">.env</code> (TPIX project) — ใส่ค่าด้านบนเพื่อ override
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-2.5">
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-sm">
                        <i class="fas fa-save"></i>&nbsp; บันทึก Cloudflare AI
                    </button>

                    {{-- ทดสอบการเชื่อมต่อ (AJAX testCloudflareAi เดิม) --}}
                    <button type="button" @click="testCloudflareAi()"
                            :disabled="testingCloudflare"
                            class="tr-btn tr-btn-sm"
                            :style="testingCloudflare ? 'opacity:.55; cursor:not-allowed;' : ''">
                        <i class="fas" :class="testingCloudflare ? 'fa-spinner fa-spin' : 'fa-plug'"></i>&nbsp;
                        <span x-text="testingCloudflare ? 'กำลังทดสอบ...' : 'ทดสอบการเชื่อมต่อ'"></span>
                    </button>

                    <a class="text-xs text-tr-gold-ink underline" href="https://dash.cloudflare.com/profile/api-tokens" target="_blank"
                      >
                        <i class="fas fa-external-link-alt"></i>&nbsp; เปิด Cloudflare Dashboard
                    </a>
                </div>

                {{-- ผลทดสอบ Cloudflare --}}
                <div x-show="cloudflareTestResult" x-cloak
                     class="border border-tr-border bg-tr-sunken py-3 px-3.5 rounded-xl text-sm"
                     :style="cloudflareTestResult?.success
                        ? 'border-left:4px solid var(--tr-success); color:var(--tr-success);'
                        : 'border-left:4px solid var(--tr-danger); color:var(--tr-danger);'">
                    <i class="fas" :class="cloudflareTestResult?.success ? 'fa-check-circle' : 'fa-exclamation-circle'"></i>
                    <span x-text="cloudflareTestResult?.message"></span>
                </div>

                {{-- คู่มือย่อ --}}
                <details class="text-tr-muted text-xs">
                    <summary class="cursor-pointer font-semibold text-tr-muted">
                        <i class="fas fa-question-circle"></i>&nbsp; วิธีสร้าง API Token (3 ขั้นตอน)
                    </summary>
                    <ol class="mt-3 ml-1.5 pl-4 leading-loose">
                        <li>เข้า <a class="text-tr-gold-ink underline" href="https://dash.cloudflare.com/profile/api-tokens" target="_blank">Cloudflare API Tokens</a> → กด <strong>Create Token</strong></li>
                        <li>เลือก <strong>Custom Token</strong> → ใส่ชื่อ "Fortune AI" → Permissions: <code class="text-xs py-0 px-1 rounded-md" style="background:var(--inset)">Account › Workers AI › Read</code></li>
                        <li>กด Create → คัดลอก Token (เห็นครั้งเดียว!) → วางในช่องด้านบน + กรอก Account ID</li>
                    </ol>
                </details>
            </form>
        @endif
    </div>

    {{-- ===== ฟอร์มหลัก: ตั้งค่า LINE Official Account ===== --}}
    {{-- คง action/method/@csrf/@method('PUT') + ชื่อ field ทุกตัวตามของเดิม 100% --}}
    <form class="flex flex-col gap-4" action="{{ route('admin.fortune.channels.update') }}" method="POST">
        @csrf
        @method('PUT')

        {{-- ---------- LINE Settings card ---------- --}}
        <div class="tr-card p-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                <div class="flex items-center gap-3">
                    <div class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised w-[42px] h-[42px] text-lg text-tr-success">
                        <i class="fab fa-line"></i>
                    </div>
                    <div>
                        <div class="text-base font-bold text-tr-ink">LINE Official Account</div>
                        <p class="text-tr-muted text-xs mt-1">
                            เชื่อมต่อ LINE Official Account เพื่อรับคำถามดูดวง
                        </p>
                    </div>
                </div>
                {{-- Toggle เปิด/ปิด LINE (field name=line_enabled คงเดิม + x-model) --}}
                <label class="relative inline-flex items-center cursor-pointer">
                    <input class="tr-switch" type="checkbox" role="switch" name="line_enabled" value="1"
                           {{ $settings->line_enabled ? 'checked' : '' }}
                           x-model="lineEnabled">
                </label>
            </div>

            {{-- Webhook URL info --}}
            <div class="border border-tr-border bg-tr-sunken p-4 rounded-xl mb-5 border-l-4 border-l-tr-success">
                <div class="flex items-start gap-2.5">
                    <i class="fas fa-link text-tr-success mt-0.5"></i>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-semibold text-tr-ink mb-1.5">
                            Webhook URL สำหรับ LINE Developers Console:
                        </p>
                        <div class="flex items-center gap-2">
                            <code class="flex-1 min-w-0 overflow-x-auto whitespace-nowrap bg-tr-surface py-2 px-3 rounded-lg text-xs text-tr-ink" id="line-webhook-url"
                                 >{{ url('/webhook/line/fortune') }}</code>
                            {{-- คัดลอก URL (copyWebhookUrl เดิม) --}}
                            <button type="button" @click="copyWebhookUrl()" class="tr-btn tr-btn-sm" title="คัดลอก URL">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- LINE Channel fields --}}
            <div class="grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-4 mb-2">
                {{-- Channel ID --}}
                <div>
                    <label class="block text-xs font-semibold text-tr-muted mb-1.5">
                        Channel ID <span class="text-tr-danger">*</span>
                    </label>
                    <input class="tr-input" type="text" name="line_channel_id"
                               value="{{ old('line_channel_id', $settings->line_channel_id) }}"
                               placeholder="1234567890">
                    <p class="text-tr-muted mt-1.5 mr-0.5 ml-0.5 text-xs">
                        ดูได้ที่ LINE Developers Console → Basic settings
                    </p>
                </div>

                {{-- Bot Basic ID --}}
                <div>
                    <label class="block text-xs font-semibold text-tr-muted mb-1.5">
                        Bot Basic ID <span class="text-tr-danger">*</span>
                    </label>
                    <input class="tr-input" type="text" name="line_bot_basic_id"
                               value="{{ old('line_bot_basic_id', $settings->line_bot_basic_id) }}"
                               placeholder="@002dqcls">
                    <p class="text-tr-muted mt-1.5 mr-0.5 ml-0.5 text-xs">
                        LINE OA Basic ID (ขึ้นต้นด้วย @) → ใช้สร้างลิงก์เชิญเพื่อน https://line.me/R/ti/p/@xxx
                    </p>
                </div>

                {{-- Channel Secret --}}
                <div>
                    <label class="block text-xs font-semibold text-tr-muted mb-1.5">
                        Channel Secret <span class="text-tr-danger">*</span>
                    </label>
                    <input class="tr-input" type="password" name="line_channel_secret"
                               value="{{ old('line_channel_secret', $settings->line_channel_secret) }}"
                               placeholder="••••••••••••••••">
                    <p class="text-tr-muted mt-1.5 mr-0.5 ml-0.5 text-xs">
                        ดูได้ที่ LINE Developers Console → Basic settings
                    </p>
                </div>

                {{-- Channel Access Token (เต็มความกว้าง) --}}
                <div class="col-span-full">
                    <label class="block text-xs font-semibold text-tr-muted mb-1.5">
                        Channel Access Token (Long-lived) <span class="text-tr-danger">*</span>
                    </label>
                    <textarea class="tr-textarea font-mono" name="line_channel_access_token" rows="3"
                                  placeholder="กด Issue ที่ Messaging API settings">{{ old('line_channel_access_token', $settings->line_channel_access_token) }}</textarea>
                    <p class="text-tr-muted mt-1.5 mr-0.5 ml-0.5 text-xs">
                        กด "Issue" ที่ LINE Developers Console → Messaging API → Channel access token
                    </p>
                </div>
            </div>

            {{-- ปรับแต่ง Flex Message --}}
            <div class="h-px bg-tr-line my-5 mx-0"></div>
            <div class="text-base font-semibold mb-4">
                <i class="fas fa-palette text-tr-gold-ink"></i>&nbsp; ปรับแต่ง Flex Message
            </div>

            <div class="grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-4">
                {{-- สีหลัก (Primary Color) --}}
                <div>
                    <label class="block text-xs font-semibold text-tr-muted mb-1.5">
                        สีหลัก (Primary Color)
                    </label>
                    <div class="flex items-center gap-2.5">
                        <input class="w-12 h-12 rounded-xl cursor-pointer bg-tr-surface p-0.5 border-2 border-tr-border" type="color" name="line_flex_primary_color"
                               value="{{ old('line_flex_primary_color', $settings->line_flex_primary_color ?? '#6B46C1') }}"
                              >
                        <input class="tr-input font-mono flex-1" type="text" readonly :value="primaryColor">
                    </div>
                    <p class="text-tr-muted mt-1.5 mr-0.5 ml-0.5 text-xs">
                        ใช้สำหรับปุ่มและส่วนเน้นใน Flex Message
                    </p>
                </div>

                {{-- รูป Welcome Message URL --}}
                <div>
                    <label class="block text-xs font-semibold text-tr-muted mb-1.5">
                        รูปภาพ Welcome Message (URL)
                    </label>
                    <input class="tr-input" type="url" name="line_welcome_image_url"
                               value="{{ old('line_welcome_image_url', $settings->line_welcome_image_url) }}"
                               placeholder="https://example.com/image.jpg">
                    <p class="text-tr-muted mt-1.5 mr-0.5 ml-0.5 text-xs">
                        รูปภาพที่แสดงเมื่อผู้ใช้ Add Friend (แนะนำ: 1040x1040px)
                    </p>
                </div>
            </div>

            {{-- ทดสอบการเชื่อมต่อ LINE --}}
            <div class="h-px bg-tr-line my-5 mx-0"></div>
            <button type="button" @click="testLineConnection()"
                    :disabled="testingLine"
                    class="tr-btn tr-btn-primary"
                    :style="testingLine ? 'opacity:.55; cursor:not-allowed;' : ''">
                <i class="fas" :class="testingLine ? 'fa-spinner fa-spin' : 'fa-plug'"></i>&nbsp;
                <span x-text="testingLine ? 'กำลังทดสอบ...' : 'ทดสอบการเชื่อมต่อ LINE'"></span>
            </button>

            {{-- ผลทดสอบ LINE --}}
            <div x-show="testResult" x-cloak
                 class="border border-tr-border bg-tr-sunken mt-4 py-3.5 px-4 rounded-xl"
                 :style="testResult?.success
                    ? 'border-left:4px solid var(--tr-success);'
                    : 'border-left:4px solid var(--tr-danger);'">
                <div class="flex items-start gap-2.5">
                    <i class="fas mt-0.5"
                       :class="testResult?.success ? 'fa-check-circle' : 'fa-exclamation-circle'"
                       :style="testResult?.success ? 'color:var(--tr-success);' : 'color:var(--tr-danger);'"></i>
                    <div>
                        <p class="m-0 text-sm"
                           :style="testResult?.success ? 'color:var(--tr-success);' : 'color:var(--tr-danger);'"
                           x-text="testResult?.message"></p>
                        <div x-show="testResult?.data?.bot_info" class="text-tr-muted mt-2 text-xs leading-relaxed">
                            <p class="m-0"><strong>Bot Name:</strong> <span x-text="testResult?.data?.bot_info?.displayName"></span></p>
                            <p class="m-0"><strong>User ID:</strong> <span x-text="testResult?.data?.bot_info?.userId"></span></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ---------- วิธีตั้งค่า LINE (ขั้นตอน 1-5) ---------- --}}
        <div class="tr-card p-6">
            <div class="text-base font-semibold mb-4">
                <i class="fas fa-book text-tr-gold-ink"></i>&nbsp; วิธีตั้งค่า LINE Official Account
            </div>

            <div class="flex flex-col gap-4">
                {{-- ขั้นตอน 1 --}}
                <div class="flex items-start gap-3">
                    <span class="tr-num shrink-0 w-[26px] h-[26px] rounded-full text-tr-gold-ink flex items-center justify-center font-bold text-sm bg-tr-warning-soft">1</span>
                    <div>
                        <p class="m-0 text-sm font-bold text-tr-ink">สมัคร LINE Official Account</p>
                        <p class="text-tr-muted mt-0.5 text-xs">
                            ไปที่ <a class="text-tr-gold-ink underline" href="https://manager.line.biz/" target="_blank">LINE Official Account Manager</a> และสร้างบัญชีใหม่
                        </p>
                    </div>
                </div>

                {{-- ขั้นตอน 2 --}}
                <div class="flex items-start gap-3">
                    <span class="tr-num shrink-0 w-[26px] h-[26px] rounded-full text-tr-gold-ink flex items-center justify-center font-bold text-sm bg-tr-warning-soft">2</span>
                    <div>
                        <p class="m-0 text-sm font-bold text-tr-ink">เปิดใช้งาน Messaging API</p>
                        <p class="text-tr-muted mt-0.5 text-xs">
                            ไปที่ Settings → Messaging API → Enable Messaging API
                        </p>
                    </div>
                </div>

                {{-- ขั้นตอน 3 --}}
                <div class="flex items-start gap-3">
                    <span class="tr-num shrink-0 w-[26px] h-[26px] rounded-full text-tr-gold-ink flex items-center justify-center font-bold text-sm bg-tr-warning-soft">3</span>
                    <div>
                        <p class="m-0 text-sm font-bold text-tr-ink">ดึงข้อมูล Channel จาก LINE Developers Console</p>
                        <p class="text-tr-muted mt-0.5 text-xs">
                            ไปที่ <a class="text-tr-gold-ink underline" href="https://developers.line.biz/console/" target="_blank">LINE Developers Console</a> → เลือก Provider และ Channel
                        </p>
                    </div>
                </div>

                {{-- ขั้นตอน 4 --}}
                <div class="flex items-start gap-3">
                    <span class="tr-num shrink-0 w-[26px] h-[26px] rounded-full text-tr-gold-ink flex items-center justify-center font-bold text-sm bg-tr-warning-soft">4</span>
                    <div>
                        <p class="m-0 text-sm font-bold text-tr-ink">ตั้งค่า Webhook URL</p>
                        <p class="text-tr-muted mt-0.5 text-xs">
                            ที่ Messaging API settings → ใส่ Webhook URL: <code class="text-xs py-0 px-1.5 rounded-md" style="background:var(--inset)">{{ url('/webhook/line/fortune') }}</code>
                        </p>
                    </div>
                </div>

                {{-- ขั้นตอน 5 --}}
                <div class="flex items-start gap-3">
                    <span class="tr-num shrink-0 w-[26px] h-[26px] rounded-full text-tr-gold-ink flex items-center justify-center font-bold text-sm bg-tr-warning-soft">5</span>
                    <div>
                        <p class="m-0 text-sm font-bold text-tr-ink">เปิด Use webhook และปิด Auto-reply</p>
                        <p class="text-tr-muted mt-0.5 text-xs">
                            ที่ Messaging API settings → เปิด "Use webhook" และปิด "Auto-reply messages" ที่ LINE Official Account Manager
                        </p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ---------- ปุ่มบันทึก ---------- --}}
        <div class="flex flex-wrap justify-end gap-2.5">
            @if(Route::has('admin.fortune.settings.index'))
            <a href="{{ route('admin.fortune.settings.index') }}" class="tr-btn">
                ยกเลิก
            </a>
            @endif
            <button type="submit" class="tr-btn tr-btn-primary">
                <i class="fas fa-save"></i>&nbsp; บันทึกการตั้งค่า
            </button>
        </div>
    </form>
</div>
@endsection

{{-- scripts stack: คง Alpine state + AJAX endpoint/payload เดิมทุกตัว 100% --}}
@push('scripts')
<script>
function fortuneChannels() {
    return {
        lineEnabled: {{ $settings->line_enabled ? 'true' : 'false' }},
        primaryColor: '{{ $settings->line_flex_primary_color ?? '#6B46C1' }}',
        testingLine: false,
        testResult: null,
        setupingFacebook: false,
        facebookSetupResult: null,
        testingCloudflare: false,
        cloudflareTestResult: null,
        telegramEnabled: {{ $telegram['enabled'] ? 'true' : 'false' }},
        telegramBusy: false,
        telegramResult: null,

        async telegramPost(url) {
            this.telegramBusy = true;
            this.telegramResult = null;
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                });
                this.telegramResult = await response.json();
            } catch (error) {
                this.telegramResult = { success: false, message: 'เชื่อมต่อไม่สำเร็จ: ' + error.message };
            } finally {
                this.telegramBusy = false;
            }
        },

        testTelegram() {
            return this.telegramPost('{{ route('admin.fortune.channels.telegram.test') }}');
        },

        async setupTelegramWebhook() {
            await this.telegramPost('{{ route('admin.fortune.channels.telegram.webhook') }}');
            if (this.telegramResult && this.telegramResult.success) {
                // อัปเดตเวลาตั้งค่าล่าสุดบนหน้า
                setTimeout(() => window.location.reload(), 1500);
            }
        },

        init() {
            // เฝ้าฟัง color input เพื่ออัพเดทพรีวิวสด
            const colorInput = document.querySelector('input[name="line_flex_primary_color"]');
            if (colorInput) {
                colorInput.addEventListener('input', (e) => {
                    this.primaryColor = e.target.value;
                });
            }
        },

        copyWebhookUrl() {
            const url = document.getElementById('line-webhook-url').textContent;
            navigator.clipboard.writeText(url).then(() => {
                // แจ้งเตือนผ่าน toast ของ layout V4
                this.$dispatch('notify', { type: 'success', message: 'คัดลอก URL แล้ว!' });
            });
        },

        async testLineConnection() {
            this.testingLine = true;
            this.testResult = null;

            try {
                const response = await fetch('{{ route('admin.fortune.channels.test-line') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });

                const data = await response.json();
                this.testResult = data;

            } catch (error) {
                this.testResult = {
                    success: false,
                    message: 'เกิดข้อผิดพลาดในการเชื่อมต่อ: ' + error.message
                };
            } finally {
                this.testingLine = false;
            }
        },

        async testCloudflareAi() {
            this.testingCloudflare = true;
            this.cloudflareTestResult = null;
            try {
                const response = await fetch('{{ route('admin.fortune.channels.test-cloudflare-ai') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                });
                this.cloudflareTestResult = await response.json();
            } catch (error) {
                this.cloudflareTestResult = {
                    success: false,
                    message: 'เกิดข้อผิดพลาด: ' + error.message,
                };
            } finally {
                this.testingCloudflare = false;
            }
        },

        async setupFacebookMessenger() {
            this.setupingFacebook = true;
            this.facebookSetupResult = null;

            try {
                const response = await fetch('{{ route('admin.fortune.channels.setup-facebook-messenger') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });

                const data = await response.json();
                this.facebookSetupResult = data;

                if (data.success) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'success', message: data.message + ' — ผู้ใช้จะเห็นปุ่ม "เริ่มต้นใช้งาน" และเมนูถาวรใน Messenger แล้ว' } }));
                } else {
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: data.message } }));
                }

            } catch (error) {
                this.facebookSetupResult = {
                    success: false,
                    message: 'เกิดข้อผิดพลาดในการเชื่อมต่อ: ' + error.message
                };
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: this.facebookSetupResult.message } }));
            } finally {
                this.setupingFacebook = false;
            }
        }
    }
}
</script>
@endpush
