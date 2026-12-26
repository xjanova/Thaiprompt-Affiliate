{{--
    หน้าตั้งค่าระบบรับสมัคร LINE AI
    จัดการ AI Settings และ Provider
--}}
@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าระบบรับสมัคร - LINE AI')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="settingsManager()" @keydown.escape.window="showTestModal = false">
    <x-royal.page-header title="ตั้งค่าระบบรับสมัคร AI" icon="fa-gear" sub="ปรับ AI ที่ตอบคำถามและรับสมัครสมาชิกอัตโนมัติ">
        <a href="{{ route('admin.line-bot.ai.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม AI ใหม่</a>
    </x-royal.page-header>

    <section class="tr-card">
        @include('admin.line-recruitment._tabs', ['current' => 'settings'])
    </section>

    @forelse($aiSettings as $setting)
        @php $id = $setting->id; @endphp
        <x-royal.card :title="$setting->name" icon="fa-robot" :hint="($providers[$setting->provider] ?? $setting->provider).($setting->model ? ' · '.$setting->model : '')">
            <x-slot:actions>
                @if($setting->is_active)<x-royal.status value="active" label="เปิดใช้งาน" />@else<x-royal.status value="inactive" />@endif
                @if($setting->use_for_recruitment)<x-royal.status tone="info" icon="fa-user-plus" label="รับสมัคร" />@endif
            </x-slot:actions>

            <form action="{{ route('admin.line-recruitment.settings.update', $setting->id) }}" method="POST" data-once>
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5">
                    <div class="space-y-3">
                        <h3 class="font-bold m-0"><i class="fas fa-circle-info text-tr-gold-ink" aria-hidden="true"></i> ข้อมูลพื้นฐาน</h3>
                        <div><label class="tr-label" for="n{{ $id }}">ชื่อการตั้งค่า <span class="req">*</span></label><input id="n{{ $id }}" type="text" name="name" value="{{ $setting->name }}" required class="tr-input"></div>
                        <div>
                            <label class="tr-label" for="p{{ $id }}">AI Provider <span class="req">*</span></label>
                            <select id="p{{ $id }}" name="provider" required class="tr-select">
                                @foreach($providers as $key => $label)<option value="{{ $key }}" @selected($setting->provider === $key)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="tr-label" for="k{{ $id }}"><i class="fas fa-key text-tr-gold-ink" aria-hidden="true"></i> API Key</label>
                            <input id="k{{ $id }}" type="password" name="api_key" placeholder="ไม่เปลี่ยนให้เว้นว่าง" class="tr-input" autocomplete="new-password">
                            <p class="tr-help">ปัจจุบัน: <span class="tr-code break-all">{{ $setting->getMaskedApiKey() }}</span></p>
                        </div>
                        <div><label class="tr-label" for="m{{ $id }}">โมเดล</label><input id="m{{ $id }}" type="text" name="model" value="{{ $setting->model }}" class="tr-input"></div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="tr-label" for="t{{ $id }}">Temperature</label><input id="t{{ $id }}" type="number" name="temperature" value="{{ $setting->temperature }}" step="0.1" min="0" max="2" required class="tr-input"></div>
                            <div><label class="tr-label" for="mt{{ $id }}">Token สูงสุด</label><input id="mt{{ $id }}" type="number" name="max_tokens" value="{{ $setting->max_tokens }}" min="1" required class="tr-input"></div>
                            <div><label class="tr-label" for="tu{{ $id }}">จำนวนรอบสูงสุด</label><input id="tu{{ $id }}" type="number" name="max_conversation_turns" value="{{ $setting->max_conversation_turns ?? 50 }}" min="1" max="100" class="tr-input"></div>
                            <div><label class="tr-label" for="ml{{ $id }}">จำข้อความ</label><input id="ml{{ $id }}" type="number" name="conversation_memory_limit" value="{{ $setting->conversation_memory_limit ?? 10 }}" min="1" class="tr-input"></div>
                        </div>
                        <div>
                            <label class="tr-label" for="rs{{ $id }}">สไตล์การตอบ</label>
                            <select id="rs{{ $id }}" name="response_style" required class="tr-select">
                                @foreach($responseStyles as $key => $label)<option value="{{ $key }}" @selected($setting->response_style === $key)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <h3 class="font-bold m-0"><i class="fas fa-wand-magic-sparkles text-tr-gold-ink" aria-hidden="true"></i> คำสั่งและข้อความต้อนรับ</h3>
                        <div><label class="tr-label" for="sp{{ $id }}">System Prompt (ทั่วไป)</label><textarea id="sp{{ $id }}" name="system_prompt" rows="6" class="tr-textarea">{{ $setting->system_prompt }}</textarea></div>
                        <div><label class="tr-label" for="rp{{ $id }}">System Prompt สำหรับรับสมัคร</label><textarea id="rp{{ $id }}" name="recruitment_system_prompt" rows="6" class="tr-textarea" placeholder="คุณเป็นผู้ช่วยรับสมัครสมาชิกที่เป็นมิตร">{{ $setting->recruitment_system_prompt }}</textarea></div>
                        <div><label class="tr-label" for="gm{{ $id }}">ข้อความต้อนรับ</label><textarea id="gm{{ $id }}" name="greeting_message" rows="3" class="tr-textarea">{{ $setting->greeting_message }}</textarea></div>
                    </div>

                    <div class="space-y-3">
                        <h3 class="font-bold m-0"><i class="fas fa-comment-dots text-tr-gold-ink" aria-hidden="true"></i> ข้อความพิเศษ</h3>
                        <div><label class="tr-label" for="mx{{ $id }}">เมื่อหมดรอบ</label><textarea id="mx{{ $id }}" name="max_turns_message" rows="2" class="tr-textarea">{{ $setting->max_turns_message }}</textarea></div>
                        <div><label class="tr-label" for="ot{{ $id }}">เมื่อถามนอกขอบเขต</label><textarea id="ot{{ $id }}" name="off_topic_message" rows="2" class="tr-textarea">{{ $setting->off_topic_message }}</textarea></div>
                        <div><label class="tr-label" for="fb{{ $id }}">ข้อความสำรอง</label><textarea id="fb{{ $id }}" name="fallback_message" rows="2" class="tr-textarea">{{ $setting->fallback_message }}</textarea></div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-1 2xl:grid-cols-2 gap-3 pt-1">
                            {{-- ส่ง 0 เมื่อไม่ติ๊ก ไม่งั้นปิดสวิตช์ไม่ได้ --}}
                            @foreach(['is_active' => 'เปิดใช้งาน', 'use_for_recruitment' => 'ใช้รับสมัคร', 'enable_topic_filtering' => 'กรองหัวข้อ', 'enable_conversation_history' => 'จำประวัติ', 'enable_fallback' => 'ใช้ข้อความสำรอง', 'collect_user_info' => 'เก็บข้อมูลผู้ใช้'] as $field => $label)
                                <label class="flex items-center gap-2">
                                    <input type="hidden" name="{{ $field }}" value="0">
                                    <input type="checkbox" class="tr-switch shrink-0" name="{{ $field }}" value="1" @checked($setting->{$field})>
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2 justify-end mt-4 pt-4 border-t border-tr-border">
                    <a href="{{ route('admin.line-recruitment.topic-boundaries', $setting->id) }}" class="tr-btn"><i class="fas fa-filter" aria-hidden="true"></i> ขอบเขตหัวข้อ</a>
                    <a href="{{ route('admin.line-recruitment.knowledge-base', $setting->id) }}" class="tr-btn"><i class="fas fa-book" aria-hidden="true"></i> แหล่งข้อมูล</a>
                    <button type="button" class="tr-btn" @click="testAi({{ $setting->id }})"><i class="fas fa-vial" aria-hidden="true"></i> ทดสอบ AI</button>
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า</button>
                </div>
            </form>
        </x-royal.card>
    @empty
        <x-royal.card>
            <x-royal.empty icon="fa-robot" title="ยังไม่มีการตั้งค่า AI" text="เริ่มจากสร้าง AI ตัวแรก">
                <a href="{{ route('admin.line-bot.ai.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างการตั้งค่า AI</a>
            </x-royal.empty>
        </x-royal.card>
    @endforelse

    <div class="tr-modal" x-show="showTestModal" x-cloak x-transition.opacity @click.self="showTestModal = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="ai-test-title">
            <div class="tr-modal-h"><i class="fas fa-vial" aria-hidden="true"></i><h2 id="ai-test-title">ทดสอบ AI</h2></div>
            <form @submit.prevent="sendTest()">
                <div class="tr-modal-b space-y-3">
                    <div><label class="tr-label" for="ai-test-msg">ข้อความทดสอบ</label><input id="ai-test-msg" type="text" x-model="testMessage" required class="tr-input"></div>
                    <div class="tr-alert is-success" x-show="testResponse"><i class="fas fa-robot" aria-hidden="true"></i><div><p class="whitespace-pre-wrap m-0" x-text="testResponse"></p>
                        <p class="tr-hint m-0" x-show="testMeta" x-text="testMeta ? 'Provider: ' + testMeta.provider + ' · Token: ' + testMeta.tokens_used + ' · ' + testMeta.response_time + ' วินาที' : ''"></p></div></div>
                    <div class="tr-alert is-danger" x-show="testError" role="alert"><i class="fas fa-circle-xmark" aria-hidden="true"></i><div x-text="testError"></div></div>
                </div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn" @click="showTestModal = false">ปิด</button>
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="testLoading"><i class="fas" :class="testLoading ? 'fa-spinner fa-spin' : 'fa-paper-plane'" aria-hidden="true"></i> <span x-text="testLoading ? 'กำลังทดสอบ...' : 'ส่งทดสอบ'"></span></button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function settingsManager() {
    const url = @js(route('admin.line-recruitment.test-ai', 0));
    return {
        showTestModal: false,
        testMessage: 'สวัสดีค่ะ อยากสมัครสมาชิก',
        testLoading: false, testResponse: null, testMeta: null, testError: null, testSettingId: null,
        testAi(settingId) {
            this.testSettingId = settingId;
            this.testResponse = this.testMeta = this.testError = null;
            this.showTestModal = true;
        },
        async sendTest() {
            if (!this.testMessage || this.testLoading) return;
            this.testLoading = true;
            this.testResponse = this.testMeta = this.testError = null;
            try {
                const response = await fetch(url.replace(/0$/, this.testSettingId), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ message: this.testMessage }),
                });
                const data = await response.json();
                if (data.success) {
                    this.testResponse = data.message;
                    this.testMeta = { provider: data.provider, tokens_used: data.tokens_used || 'N/A', response_time: data.response_time || 'N/A' };
                } else {
                    this.testError = data.error || data.message || 'ทดสอบไม่สำเร็จ';
                }
            } catch (error) {
                this.testError = 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ';
            }
            this.testLoading = false;
        },
    };
}
</script>
@endpush
