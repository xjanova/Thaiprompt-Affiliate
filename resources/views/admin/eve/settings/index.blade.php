@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'ตั้งค่าน้อง Eve')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="eveSettings()">

    <x-royal.page-header :title="$pageTitle ?? 'ตั้งค่าน้อง Eve'" icon="fa-robot"
        sub="ผู้ช่วย AI หน้าเว็บ — ปรับบุคลิก โมเดล AI และขอบเขตการทำงาน การตั้งค่ามีผลภายใน ~1 นาที (ไม่ต้อง deploy ใหม่)" />

    <form method="POST" action="{{ route('admin.eve.settings.update') }}" data-once>
        @csrf

        <section class="tr-card">
            <x-royal.section title="เปิดใช้งานรายพื้นที่" icon="fa-location-dot" hint="เลือกว่าจะให้ Eve โผล่ที่ไหน">
            <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-2.5">
                @foreach ([
                    'enabled_storefront' => 'หน้าร้าน (ลูกค้า/ผู้เยี่ยมชม)',
                    'enabled_user' => 'หน้าสมาชิก',
                    'enabled_seller' => 'หน้าผู้ขาย',
                    'enabled_admin' => 'หลังบ้านแอดมิน',
                ] as $field => $label)
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" class="tr-check" name="{{ $field }}" value="1" @checked($config[$field])>
                        <span class="text-sm">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            </x-royal.section>

            <x-royal.section title="ตัวตนและบุคลิก" icon="fa-masks-theater">

            <div class="grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-3.5">
                <label class="block">
                    <span class="text-tr-muted text-sm">ชื่อผู้ช่วย</span>
                    <input type="text" name="assistant_name" x-model="form.assistant_name" maxlength="40"
                           class="tr-input w-full mt-1" required>
                </label>

                <label class="block">
                    <span class="text-tr-muted text-sm">บุคลิก</span>
                    <select name="personality" x-model="form.personality" class="tr-select w-full mt-1">
                        @foreach ($personalities as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <label class="block mt-3.5">
                <span class="text-tr-muted text-sm">ข้อความทักทายตอนเปิดแชท (เว้นว่าง = ใช้ข้อความมาตรฐาน)</span>
                <input type="text" name="greeting" value="{{ old('greeting', $config['greeting']) }}" maxlength="300"
                       class="tr-input w-full mt-1"
                       placeholder="เช่น สวัสดีค่า น้อง Eve เองน้า วันนี้อยากได้อะไรบอกได้เลยค่ะ">
            </label>

            <label class="block mt-3.5">
                <span class="text-tr-muted text-sm">
                    นโยบายเพิ่มเติม (ต่อท้าย system prompt — เช่น "ห้ามพูดถึงร้านคู่แข่ง", "เน้นเชียร์สินค้าสายมู")
                </span>
                <textarea name="extra_prompt" x-model="form.extra_prompt" rows="3" maxlength="1500"
                          class="tr-textarea w-full mt-1">{{ $config['extra_prompt'] }}</textarea>
            </label>
            </x-royal.section>

            <x-royal.section title="โมเดล AI" icon="fa-brain">

            <p class="tr-hint m-0">
                ค่าแนะนำ: Gemini + เว้นโมเดล/คีย์ว่างไว้ = ใช้คีย์ฟรีในพูลอัตโนมัติ
                (พูลตอนนี้:
                @forelse ($poolSummary as $prov => $cnt)
                    <strong>{{ $prov }}</strong> {{ $cnt }} คีย์@if(!$loop->last) · @endif
                @empty
                    ยังไม่มีคีย์ในพูล — ต้องใส่คีย์เองด้านล่าง
                @endforelse)
            </p>

            <div class="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5">
                <label class="block">
                    <span class="text-tr-muted text-sm">ผู้ให้บริการ</span>
                    <select name="ai_provider" x-model="form.ai_provider" class="tr-select w-full mt-1">
                        <option value="gemini">Gemini (แนะนำ — มีโควตาฟรี)</option>
                        <option value="openai">OpenAI</option>
                        <option value="groq">Groq</option>
                        <option value="anthropic">Anthropic</option>
                    </select>
                </label>

                <label class="block">
                    <span class="text-tr-muted text-sm">โมเดล (เว้นว่าง = พูลเลือกอัตโนมัติ)</span>
                    <input type="text" name="ai_model" x-model="form.ai_model" maxlength="80"
                           class="tr-input w-full mt-1" placeholder="เช่น gemini-3.1-flash-lite">
                </label>

                <label class="block">
                    <span class="text-tr-muted text-sm">
                        API Key ส่วนตัว
                        @if ($config['ai_api_key'] !== '')
                            (ตั้งไว้แล้ว — เว้นว่าง = คงเดิม, พิมพ์ "-" = ล้างทิ้ง)
                        @else
                            (เว้นว่าง = ใช้พูลอัตโนมัติ)
                        @endif
                    </span>
                    <input type="password" name="ai_api_key" x-model="form.ai_api_key" maxlength="200"
                           autocomplete="new-password" class="tr-input w-full mt-1">
                </label>
            </div>

            {{-- 🧪 ทดสอบคุยด้วยค่าในฟอร์ม ก่อนบันทึก --}}
            <div class="mt-4 p-3.5 rounded-xl border border-dashed border-tr-border">
                <div class="flex flex-wrap gap-2.5">
                    <input type="text" x-model="testMessage" maxlength="300" class="tr-input flex-1 min-w-[220px]"
                           placeholder="พิมพ์ข้อความทดสอบ เช่น สวัสดี วันนี้มีโปรอะไรบ้าง">
                    <button type="button" class="tr-btn" @click="runTest()" :disabled="testing">
                        <i class="fas" :class="testing ? 'fa-spinner fa-spin' : 'fa-vial'"></i>
                        <span x-text="testing ? 'กำลังทดสอบ...' : 'ทดสอบคุยจริง'"></span>
                    </button>
                </div>
                <template x-if="testResult">
                    <div class="mt-2.5 text-sm leading-relaxed">
                        <div :class="testResult.success ? 'text-tr-success' : 'text-tr-danger'" x-text="testResult.reply"></div>
                        <div class="text-tr-muted text-xs mt-1"
                             x-text="'ใช้ ' + testResult.provider + ' / ' + testResult.model + ' · ' + testResult.ms + 'ms'"></div>
                    </div>
                </template>
                <p class="text-tr-muted text-xs mt-2">
                    <i class="fas fa-triangle-exclamation"></i> ถ้าเปลี่ยนโมเดล ต้องกดทดสอบให้ผ่านก่อนบันทึกเสมอ — โมเดลผิด = Eve ตอบไม่ได้ทั้งเว็บ
                </p>
            </div>
            </x-royal.section>

            <x-royal.section title="โควตาข้อความต่อวัน" icon="fa-ticket" hint="กันคีย์ AI ถูกเผา — Eve ใช้พูลก้อนเดียวกับระบบดูดวงที่ลูกค้าจ่ายเงิน">

            <div class="grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-3.5">
                @foreach ([
                    'quota_guest' => 'ผู้เยี่ยมชม (ต่อ IP)',
                    'quota_customer' => 'สมาชิก',
                    'quota_seller' => 'ผู้ขาย',
                    'quota_admin' => 'แอดมิน',
                ] as $field => $label)
                    <label class="block">
                        <span class="text-tr-muted text-sm">{{ $label }}</span>
                        <input type="number" name="{{ $field }}" value="{{ $config[$field] }}" min="1" max="10000"
                               class="tr-input w-full mt-1" required>
                    </label>
                @endforeach
            </div>
            </x-royal.section>

            <x-royal.section title="ส่งรูปและไมค์ในแชท" icon="fa-microphone" hint="ปุ่มรูปและปุ่มไมค์ข้างช่องพิมพ์ของน้อง Eve — ไม่เก็บไฟล์รูปและเสียงไว้บนเซิร์ฟเวอร์">
            <label class="flex items-center gap-2 cursor-pointer min-h-[44px]">
                <input type="checkbox" class="tr-check" name="photo_chat_enabled" value="1" @checked($config['photo_chat_enabled'])>
                <span class="text-sm">ส่งรูปให้ Eve ดูได้</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer min-h-[44px]">
                <input type="checkbox" class="tr-check" name="voice_chat_enabled" value="1" @checked($config['voice_chat_enabled'])>
                <span class="text-sm">กดไมค์พูดกับ Eve ได้</span>
            </label>
            <p class="text-tr-muted text-xs mt-2">
                <i class="fas fa-circle-info"></i> ไมค์ใช้ตัวถอดเสียงฟรีของเบราว์เซอร์ก่อน เครื่องที่ไม่มี (เช่น เปิดในแอป LINE) จะใช้ ElevenLabs ซึ่งมีค่าใช้จ่าย จำกัดรวมไม่เกิน 1 ชั่วโมงเสียงต่อวัน
            </p>
            </x-royal.section>

            <x-royal.section title="ช่วยลงสินค้าจากรูปถ่าย" icon="fa-camera" hint="ร้านถ่ายรูป บอกข้อมูล แล้ว Eve แต่งรูปและลงสินค้าให้ — หักเงินจากกระเป๋าร้านเมื่อร้านกด OK เท่านั้น ทำไม่สำเร็จระบบคืนเงินเอง">
            <label class="flex items-center gap-2 cursor-pointer min-h-[44px]">
                <input type="checkbox" class="tr-check" name="product_helper_enabled" value="1" @checked($config['product_helper_enabled'])>
                <span class="text-sm">เปิดให้ร้านใช้งาน</span>
            </label>
            <div class="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5 mt-2">
                <label class="block">
                    <span class="text-tr-muted text-sm">ค่าบริการต่อครั้ง (บาท) · ใส่ 0 = ใช้ฟรี</span>
                    <input type="number" name="product_helper_fee" value="{{ old('product_helper_fee', $config['product_helper_fee']) }}" min="0" max="1000" step="0.01"
                           inputmode="decimal" class="tr-input w-full mt-1" required>
                </label>
                <label class="block">
                    <span class="text-tr-muted text-sm">รุ่น AI ทำรูป (OpenAI)</span>
                    <select name="product_helper_image_model" class="tr-input w-full mt-1">
                        @foreach ($imageModels as $value => $label)
                            <option value="{{ $value }}" @selected($config['product_helper_image_model'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="text-tr-muted text-sm">คุณภาพรูป (ต้นทุนที่เราจ่าย OpenAI)</span>
                    <select name="product_helper_image_quality" class="tr-input w-full mt-1">
                        @foreach ($imageQualities as $value => $label)
                            <option value="{{ $value }}" @selected($config['product_helper_image_quality'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p class="text-tr-muted text-xs mt-2">
                <i class="fas fa-circle-info"></i> ใช้คีย์ OpenAI จากพูลคีย์ AI ของระบบ ถ้าไม่มีคีย์ที่พร้อมใช้ ร้านจะกด OK ไม่ได้และไม่ถูกหักเงิน
            </p>
            </x-royal.section>
        </section>

        <x-royal.savebar hint="การตั้งค่ามีผลภายใน ~1 นาที" />
    </form>
</div>
@endsection

@push('scripts')
<script>
function eveSettings() {
    return {
        // ค่าที่ผูกกับฟอร์ม — ใช้ยิงทดสอบ "ก่อนบันทึก" ได้เลย
        form: {
            assistant_name: {{ Js::from($config['assistant_name']) }},
            personality: {{ Js::from($config['personality']) }},
            ai_provider: {{ Js::from($config['ai_provider']) }},
            ai_model: {{ Js::from($config['ai_model']) }},
            ai_api_key: '',
            extra_prompt: {{ Js::from($config['extra_prompt']) }},
        },
        testMessage: 'สวัสดีค่ะ แนะนำตัวหน่อย',
        testing: false,
        testResult: null,

        async runTest() {
            if (this.testing) return;
            this.testing = true;
            this.testResult = null;
            try {
                const res = await fetch({{ Js::from(route('admin.eve.settings.test')) }}, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ message: this.testMessage, ...this.form }),
                });
                this.testResult = await res.json();
            } catch (e) {
                this.testResult = { success: false, reply: 'เชื่อมต่อไม่ได้: ' + e.message, provider: '-', model: '-', ms: 0 };
            } finally {
                this.testing = false;
            }
        },
    };
}
</script>
@endpush
