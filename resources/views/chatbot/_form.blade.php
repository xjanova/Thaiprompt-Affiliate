{{-- ฟอร์มร่วมสร้าง/แก้ไขบอท · $bot = null ตอนสร้าง · ใช้ $providers, $modelOptions จาก ChatbotController::aiChoices() --}}
@php
    $line = $bot?->lineIntegration;
    $card = 'bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-100 dark:border-gray-700 p-6';
    $heading = 'text-lg font-bold text-gray-900 dark:text-white mb-4';
    $label = 'block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2';
    $input = 'w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white';
    $help = 'mt-1 text-sm text-gray-500 dark:text-gray-400';
    $error = 'mt-1 text-sm font-medium text-red-600 dark:text-red-400';
    // appearance-auto: CSS กลางของเว็บทาพื้น input เป็นสีขาวทับเครื่องหมายถูกของ @tailwindcss/forms
    $check = 'appearance-auto w-5 h-5 flex-shrink-0 accent-purple-600';
    $savedSecret = 'บันทึกไว้แล้ว เว้นว่างเพื่อใช้ค่าเดิม';
    $formState = [
        'models' => $modelOptions,
        'provider' => (string) old('provider_id', $bot?->provider_id),
        'model' => (string) old('model_id', $bot?->model_id),
        'temperature' => (string) old('temperature', $bot?->temperature ?? 0.7),
        'topP' => (string) old('top_p', $bot?->top_p ?? 1),
    ];
@endphp

<form method="POST" action="{{ $action }}" x-data="botForm()" @submit="saving = true" @pageshow.window="saving = false">
    @csrf
    @if($bot)
        @method('PUT')
    @endif

    @if($errors->any())
        <div role="alert" class="mb-6 p-4 rounded-2xl bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300">
            <p class="font-bold">ยังบันทึกไม่ได้ กรุณาแก้ตามนี้</p>
            <ul class="mt-2 list-disc list-inside text-sm">
                @foreach($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6 min-w-0">
            {{-- ข้อมูลพื้นฐาน --}}
            <section class="{{ $card }}">
                <h2 class="{{ $heading }}">ข้อมูลพื้นฐาน</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="bot-display" class="{{ $label }}">ชื่อแสดง <span class="text-red-600">*</span></label>
                        <input id="bot-display" type="text" name="display_name" required maxlength="255" placeholder="เช่น ผู้ช่วยร้านกาแฟ"
                               value="{{ old('display_name', $bot?->display_name) }}" class="{{ $input }}">
                        <p class="{{ $help }}">ชื่อที่ลูกค้าเห็น</p>
                        @error('display_name')<p class="{{ $error }}">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="bot-name" class="{{ $label }}">ชื่อภายใน <span class="text-red-600">*</span></label>
                        <input id="bot-name" type="text" name="name" required maxlength="{{ $bot ? 255 : 100 }}" placeholder="my-chatbot"
                               value="{{ old('name', $bot?->name) }}" class="{{ $input }}">
                        <p class="{{ $help }}">ภาษาอังกฤษ ตัวเลข - และ _ ห้ามเว้นวรรค</p>
                        @error('name')<p class="{{ $error }}">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="mt-4">
                    <label for="bot-desc" class="{{ $label }}">คำอธิบาย</label>
                    <textarea id="bot-desc" name="description" rows="3" maxlength="1000" placeholder="บอทนี้ช่วยเรื่องอะไร" class="{{ $input }}">{{ old('description', $bot?->description) }}</textarea>
                    @error('description')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
            </section>

            {{-- การตั้งค่า AI --}}
            <section class="{{ $card }}">
                <h2 class="{{ $heading }}">การตั้งค่า AI</h2>
                @if($providers->isEmpty())
                    <p role="alert" class="mb-4 p-4 rounded-xl bg-amber-50 dark:bg-amber-900/30 text-amber-800 dark:text-amber-200 text-sm">
                        ตอนนี้ยังไม่มีผู้ให้บริการ AI ที่เปิดใช้งาน กรุณาแจ้งทีมงานก่อนสร้างบอท
                    </p>
                @endif
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="bot-provider" class="{{ $label }}">ผู้ให้บริการ AI <span class="text-red-600">*</span></label>
                        <select id="bot-provider" name="provider_id" required x-model="provider" @change="model = ''" class="{{ $input }}">
                            <option value="">เลือกผู้ให้บริการ</option>
                            @foreach($providers as $provider)
                                <option value="{{ $provider->id }}" @selected($formState['provider'] === (string) $provider->id)>{{ $provider->display_name }}{{ $provider->is_active ? '' : ' (ปิดใช้งาน)' }}</option>
                            @endforeach
                        </select>
                        @error('provider_id')<p class="{{ $error }}">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="bot-model" class="{{ $label }}">โมเดล AI <span class="text-red-600">*</span></label>
                        <select id="bot-model" name="model_id" required x-model="model" :disabled="!provider" class="{{ $input }} disabled:opacity-60">
                            <option value="" x-text="provider ? 'เลือกโมเดล' : 'เลือกผู้ให้บริการก่อน'">เลือกโมเดล</option>
                            <template x-for="item in models.filter((m) => m.provider === provider)" :key="item.id">
                                <option :value="item.id" :selected="item.id === model" x-text="item.label"></option>
                            </template>
                        </select>
                        @error('model_id')<p class="{{ $error }}">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="mt-4">
                    <label for="bot-prompt" class="{{ $label }}">คำสั่งประจำตัวบอท (System Prompt)</label>
                    <textarea id="bot-prompt" name="system_prompt" rows="8" maxlength="20000" placeholder="เช่น คุณคือผู้ช่วยของร้านกาแฟ ตอบสั้นและสุภาพ" class="{{ $input }}">{{ old('system_prompt', $bot ? $bot->system_prompt : 'You are a helpful AI assistant.') }}</textarea>
                    <p class="{{ $help }}">กำหนดบุคลิก หน้าที่ และข้อห้ามของบอท</p>
                    @error('system_prompt')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
            </section>

            {{-- LINE OA: ค่าลับไม่พิมพ์กลับลงหน้าไม่ว่ากรณีใด --}}
            <section id="line" class="{{ $card }}">
                <h2 class="{{ $heading }}">LINE Official Account <span class="text-sm font-normal text-gray-500 dark:text-gray-400">(ไม่บังคับ)</span></h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="line-id" class="{{ $label }}">LINE Channel ID</label>
                        <input id="line-id" type="text" name="line_oa_channel_id" maxlength="255" placeholder="1234567890" autocomplete="off"
                               value="{{ old('line_oa_channel_id', $line?->line_channel_id) }}" class="{{ $input }}">
                        @error('line_oa_channel_id')<p class="{{ $error }}">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="line-secret" class="{{ $label }}">LINE Channel Secret</label>
                        <input id="line-secret" type="password" name="line_oa_channel_secret" maxlength="255" autocomplete="new-password"
                               placeholder="{{ filled($line?->line_channel_secret) ? $savedSecret : '' }}" class="{{ $input }}">
                        @error('line_oa_channel_secret')<p class="{{ $error }}">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="mt-4">
                    <label for="line-token" class="{{ $label }}">LINE Channel Access Token</label>
                    <input id="line-token" type="password" name="line_oa_access_token" maxlength="1000" autocomplete="new-password"
                           placeholder="{{ filled($line?->line_channel_access_token) ? $savedSecret : '' }}" class="{{ $input }}">
                    @error('line_oa_access_token')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <p class="{{ $help }}">
                    Secret และ Token เก็บแบบเข้ารหัสและไม่แสดงกลับมาอีก
                    @if($errors->any() && filled(old('line_oa_channel_id')))
                        <strong>ถ้ากรอกไว้ในรอบที่แล้ว กรุณากรอกใหม่อีกครั้ง</strong>
                    @endif
                </p>
                @if($line)
                    <label class="mt-4 flex items-center gap-3 min-h-[44px] text-sm text-gray-700 dark:text-gray-300 cursor-pointer">
                        <input type="checkbox" name="clear_line_credentials" value="1" class="{{ $check }}">
                        <span>ลบค่าเชื่อมต่อ LINE ที่บันทึกไว้ทั้งหมด</span>
                    </label>
                @endif
            </section>
        </div>

        <div class="space-y-6 min-w-0">
            {{-- การใช้งาน: hidden 0 ทำให้ปิดสวิตช์แล้วค่าถูกส่งไปด้วย --}}
            <section class="{{ $card }}">
                <h2 class="{{ $heading }}">การใช้งาน</h2>
                <div class="space-y-3">
                    @foreach(array_filter([
                        'is_active' => $bot ? ['เปิดใช้งานบอท', 'ปิดไว้ก่อนได้ ข้อมูลบอทยังอยู่ครบ'] : null,
                        'is_public' => ['แสดงให้คนอื่นเห็น', 'สมาชิกคนอื่นเห็นและใช้งานบอทนี้ได้'],
                        'enable_knowledge_base' => ['ใช้คลังความรู้', 'ให้บอทอ้างอิงคลังความรู้ที่เพิ่มไว้'],
                    ]) as $field => [$title, $hint])
                        <label class="flex items-start gap-3 p-3 rounded-xl bg-gray-50 dark:bg-gray-700/50 cursor-pointer">
                            <input type="hidden" name="{{ $field }}" value="0">
                            <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $bot?->{$field})) class="mt-1 {{ $check }}">
                            <span>
                                <span class="block font-medium text-gray-900 dark:text-white">{{ $title }}</span>
                                <span class="block text-sm text-gray-500 dark:text-gray-400">{{ $hint }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </section>

            {{-- ปรับการตอบ: step 0.01 ตรงกับ decimal(3,2) ในตาราง ไม่อย่างนั้นค่าเดิมถูกปัดตอนบันทึก --}}
            <section class="{{ $card }}">
                <h2 class="{{ $heading }}">ปรับการตอบ</h2>
                <div class="space-y-4">
                    <div>
                        <label for="bot-temp" class="{{ $label }}">ความสร้างสรรค์ (Temperature): <span x-text="temperature">{{ $formState['temperature'] }}</span></label>
                        <input id="bot-temp" type="range" name="temperature" min="0" max="2" step="0.01" value="{{ $formState['temperature'] }}" x-model="temperature" class="w-full h-11 accent-purple-600">
                        <p class="{{ $help }}">ค่าน้อยตอบตรงและคงที่ ค่ามากตอบหลากหลาย</p>
                        @error('temperature')<p class="{{ $error }}">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="bot-max" class="{{ $label }}">ความยาวคำตอบสูงสุด (Max Tokens)</label>
                        <input id="bot-max" type="number" name="max_tokens" min="{{ min(100, $bot?->max_tokens ?? 100) }}" max="{{ max(8000, $bot?->max_tokens ?? 8000) }}" step="1"
                               value="{{ old('max_tokens', $bot?->max_tokens ?? 2000) }}" class="{{ $input }}">
                        @error('max_tokens')<p class="{{ $error }}">{{ $message }}</p>@enderror
                    </div>
                    <details class="text-gray-700 dark:text-gray-300" @if($errors->hasAny(['top_p', 'frequency_penalty', 'presence_penalty'])) open @endif>
                        <summary class="cursor-pointer min-h-[44px] flex items-center text-sm font-medium text-purple-600 dark:text-purple-400">ตัวเลือกขั้นสูง</summary>
                        <div class="space-y-4 pt-2">
                            <div>
                                <label for="bot-topp" class="{{ $label }}">Top P: <span x-text="topP">{{ $formState['topP'] }}</span></label>
                                <input id="bot-topp" type="range" name="top_p" min="0" max="1" step="0.01" value="{{ $formState['topP'] }}" x-model="topP" class="w-full h-11 accent-purple-600">
                                @error('top_p')<p class="{{ $error }}">{{ $message }}</p>@enderror
                            </div>
                            @foreach(['frequency_penalty' => ['Frequency Penalty', 'ลดการใช้คำซ้ำ (-2 ถึง 2)'], 'presence_penalty' => ['Presence Penalty', 'ชวนคุยเรื่องใหม่มากขึ้น (-2 ถึง 2)']] as $field => [$title, $hint])
                                <div>
                                    <label for="bot-{{ $field }}" class="{{ $label }}">{{ $title }}</label>
                                    <input id="bot-{{ $field }}" type="number" name="{{ $field }}" step="0.01" min="-2" max="2" value="{{ old($field, $bot?->{$field} ?? 0) }}" class="{{ $input }}">
                                    <p class="{{ $help }}">{{ $hint }}</p>
                                    @error($field)<p class="{{ $error }}">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                        </div>
                    </details>
                </div>
            </section>

            <div class="flex gap-3">
                <a href="{{ $cancelUrl }}" class="flex-1 inline-flex items-center justify-center px-6 py-3 rounded-xl border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition">ยกเลิก</a>
                <button type="submit" :disabled="saving" class="flex-1 inline-flex items-center justify-center px-6 py-3 rounded-xl bg-gradient-to-r from-blue-500 to-purple-600 text-white font-bold hover:shadow-lg transition disabled:opacity-60">
                    <span x-text="saving ? 'กำลังบันทึก...' : @js($submitLabel)">{{ $submitLabel }}</span>
                </button>
            </div>
        </div>
    </div>
</form>

@push('scripts')
<script>
function botForm() {
    return { saving: false, ...@js($formState) };
}
</script>
@endpush
