@extends('layouts.admin-v4')


@section('title', 'ระบบเสียง')

@php
    // ⚠️ ใช้ชื่อ $providerOptions (ไม่ใช่ $providers) — กันชนกับ $providers (diagnostic list)
    //    ที่ controller ส่งมาให้ section ตรวจระบบด้านล่าง
    $providerOptions = [
        'minimax' => 'MiniMax (พรีเมียม)',
        'openai_tts' => 'OpenAI TTS',
        'google_tts' => 'Google Cloud TTS (ฟรี 1M/เดือน)',
        'gtts' => 'gTTS (ฟรี ไม่ต้องตั้ง key)',
        // 🎭 (2026-11-03) ตั้ง key + เลือกเสียงที่หน้า "เสียงพากย์ตัวละคร"
        'xdreamer' => 'X-DREAMER · ElevenLabs V3',
    ];
    $openaiVoices = ['alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'];
    $fallbacks = is_array($settings->voice_summary_fallback_providers) ? $settings->voice_summary_fallback_providers : [];
@endphp

@section('content')
<div x-data="voiceManager()">

    <x-royal.page-header title="ระบบเสียง" icon="fa-headphones" sub="ตั้งค่าโมเดลเสียง · คลังเสียงระบบ (สร้างไฟล์เก็บไว้ล่วงหน้า) · เสียงทำนาย — เสียงระบบส่งเฉพาะ Facebook">
        <a href="{{ route('admin.fortune.character-voices.index') }}" class="tr-btn"><i class="fas fa-masks-theater" aria-hidden="true"></i> เสียงพากย์ตัวละคร</a>
        <a href="#diagnostic" class="tr-btn"><i class="fas fa-stethoscope" aria-hidden="true"></i> ตรวจระบบ</a>
    </x-royal.page-header>


    {{-- ════════════════ ตั้งค่าเครื่องเสียง + เสียงทำนาย ════════════════ --}}
    <form method="POST" action="{{ route('admin.fortune.voice.settings.update') }}"
          class="tp-card p-6 mb-6">
        @csrf
        @method('PUT')

        <h2 class="text-lg font-bold text-tr-ink mb-4"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าเครื่องเสียง (โมเดล/เสียง)</h2>

        {{-- master toggles --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5">
            <label class="flex items-start gap-3 p-4 rounded-lg border border-tr-border cursor-pointer">
                <input type="checkbox" name="system_voice_enabled" value="1" @checked($settings->system_voice_enabled)
                       class="mt-1 rounded text-tr-info">
                <span>
                    <span class="block font-medium text-tr-ink"><i class="fas fa-bell" aria-hidden="true"></i> เปิดเสียงระบบ (master)</span>
                    <span class="block text-xs text-tr-muted">ส่งเสียงข้อความกลาง (กล่องกระตุ้น/กติกา/วันเกิด ฯลฯ) — FB เท่านั้น</span>
                </span>
            </label>
            <label class="flex items-start gap-3 p-4 rounded-lg border border-tr-border cursor-pointer">
                <input type="checkbox" name="voice_summary_enabled" value="1" @checked($settings->voice_summary_enabled)
                       class="mt-1 rounded text-tr-info">
                <span>
                    <span class="block font-medium text-tr-ink"><i class="fas fa-hat-wizard" aria-hidden="true"></i> เปิดเสียงทำนาย/บทสรุป (master)</span>
                    <span class="block text-xs text-tr-muted">เสียงสรุปคำทำนาย (สร้างสดต่อคน) — เลือกโหมด อัตโนมัติ/เฉพาะกดอ่าน/ปิด แยกแต่ละแพคเกจด้านล่าง (ปิด master = ปิดทั้งหมด)</span>
                </span>
            </label>
        </div>

        {{-- 🎧 หน่วงเสียง "เลือกไพ่ใบต่อไป" (Celtic 99) --}}
        <div class="mb-5 max-w-md">
            <label class="block text-sm font-medium text-tr-ink mb-1"><i class="fas fa-clock" aria-hidden="true"></i> หน่วงเสียง "เลือกไพ่ใบต่อไป" (วินาที)</label>
            <input type="number" min="0" max="600" name="celtic_pick_voice_delay_sec" value="{{ $settings->celtic_pick_voice_delay_sec ?? 45 }}"
                   class="w-full rounded-lg border-tr-field text-sm">
            <p class="text-xs text-tr-muted mt-1">Celtic 99: ถ้าลูกค้าเงียบไม่กดเปิดไพ่ใบต่อไปเกินกี่วินาที ค่อยเล่นเสียงกระตุ้น (กดก่อน=ไม่เล่น) · 0 = ปิด · ใช้คลิป "card_pick_howto"</p>
        </div>

        {{-- provider chain --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">โมเดลหลัก (Primary provider)</label>
                <select name="voice_summary_primary_provider"
                        class="w-full rounded-lg border-tr-field text-sm">
                    @foreach($providerOptions as $val => $label)
                        <option value="{{ $val }}" @selected(($settings->voice_summary_primary_provider ?? 'minimax') === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">โมเดลสำรอง (Fallback — ลองตามลำดับ)</label>
                <div class="flex flex-wrap gap-3 p-2 rounded-lg border border-tr-border">
                    @foreach($providerOptions as $val => $label)
                        <label class="flex items-center gap-1.5 text-sm text-tr-ink">
                            <input type="checkbox" name="voice_summary_fallback_providers[]" value="{{ $val }}"
                                   @checked(in_array($val, $fallbacks, true)) class="rounded text-tr-info">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- voice tuning per provider --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-5">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">MiniMax — model <span class="text-xs text-tr-success">(ล่าสุด: speech-2.8-hd)</span></label>
                {{-- dropdown เลือกโมเดล (datalist เดิมกดแล้วบางเบราว์เซอร์ไม่โชว์) + ช่องพิมพ์เองได้ (bind ตัวเดียวกัน) --}}
                <select x-model="mmModel" class="w-full rounded-lg border-tr-field text-sm mb-1">
                    @foreach(\App\Models\AiApiKey::MODELS_BY_PROVIDER['minimax'] as $m)
                        <option value="{{ $m }}">{{ $m }}</option>
                    @endforeach
                </select>
                <input type="text" name="minimax_model" x-model="mmModel" placeholder="speech-2.8-hd (หรือพิมพ์ชื่อโมเดลเอง)"
                       class="w-full rounded-lg border-tr-field text-sm">
                <div class="flex items-center justify-between mb-1 mt-2">
                    <label class="block text-sm font-medium text-tr-ink">MiniMax — voice id</label>
                    {{-- 🔄 รีเฟรชรายชื่อเสียง — กดหลังไปสร้าง/โคลนเสียงใหม่ที่เว็บ MiniMax --}}
                    <button type="button" @click="refreshMmVoices()" :disabled="mmRefreshing"
                            class="text-xs text-tr-info hover:underline disabled:opacity-50 shrink-0">
                        <span x-show="!mmRefreshing"><i class="fas fa-rotate" aria-hidden="true"></i> รีเฟรชรายชื่อเสียง</span><span x-show="mmRefreshing"><i class="fas fa-hourglass-half" aria-hidden="true"></i> กำลังดึง...</span>
                    </button>
                </div>
                @php $mmHasVoices = ! empty($minimaxVoices['thai']) || ! empty($minimaxVoices['cloned']) || ! empty($minimaxVoices['system']); @endphp
                @if($mmHasVoices)
                    <select x-model="mmVoiceId"
                            class="w-full rounded-lg border-tr-field text-sm mb-1">
                        <option value="">— เลือกเสียงจากบัญชี MiniMax —</option>
                        @if(! empty($minimaxVoices['thai']))
                            <optgroup label="เสียงไทย">
                                @foreach($minimaxVoices['thai'] as $id => $nm)<option value="{{ $id }}">{{ $nm }} — {{ $id }}</option>@endforeach
                            </optgroup>
                        @endif
                        @if(! empty($minimaxVoices['cloned']))
                            <optgroup label="เสียงโคลนในบัญชี">
                                @foreach($minimaxVoices['cloned'] as $id => $nm)<option value="{{ $id }}">{{ $nm }} — {{ \Illuminate\Support\Str::limit($id, 28) }}</option>@endforeach
                            </optgroup>
                        @endif
                        @if(! empty($minimaxVoices['system']))
                            <optgroup label="อื่นๆ (system — พูดไทยได้)">
                                @foreach($minimaxVoices['system'] as $id => $nm)<option value="{{ $id }}">{{ $nm }} — {{ $id }}</option>@endforeach
                            </optgroup>
                        @endif
                    </select>
                @endif
                <div class="flex gap-1">
                    <input type="text" name="minimax_voice_id" x-model="mmVoiceId" placeholder="Thai_female_1_sample1"
                           class="flex-1 rounded-lg border-tr-field text-sm">
                    @if($mmHasVoices)
                        <button type="button" @click="previewVoiceSample(mmVoiceId)" :disabled="mmSampleLoading"
                                class="px-3 py-1 hover:bg-tr-primary-hover disabled:opacity-50 text-xs rounded-lg transition shrink-0 bg-tr-primary text-tr-on-primary">
                            <span x-show="!mmSampleLoading"><i class="fas fa-volume-high" aria-hidden="true"></i> ฟัง</span><span x-show="mmSampleLoading"><i class="fas fa-hourglass-half" aria-hidden="true"></i></span>
                        </button>
                    @endif
                </div>
                <audio x-show="mmSampleUrl" :src="mmSampleUrl" x-effect="mmSampleUrl; $nextTick(() => $el.load())" controls class="mt-1 w-full max-w-xs"></audio>
                <span x-show="mmSampleError" x-text="mmSampleError" class="text-xs text-tr-danger"></span>
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">OpenAI — model</label>
                <input type="text" name="openai_tts_model" value="{{ $settings->openai_tts_model }}" placeholder="tts-1 / tts-1-hd"
                       class="w-full rounded-lg border-tr-field text-sm">
                <label class="block text-sm font-medium text-tr-ink mb-1 mt-2">OpenAI — voice</label>
                <select name="openai_tts_voice"
                        class="w-full rounded-lg border-tr-field text-sm">
                    <option value="">— default —</option>
                    @foreach($openaiVoices as $v)
                        <option value="{{ $v }}" @selected($settings->openai_tts_voice === $v)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">Google — voice</label>
                <input type="text" name="google_tts_voice" value="{{ $settings->google_tts_voice }}" placeholder="th-TH-Neural2-C"
                       class="w-full rounded-lg border-tr-field text-sm">
                <label class="block text-sm font-medium text-tr-ink mb-1 mt-2">Google — speaking rate (0.25–4.0)</label>
                <input type="number" step="0.05" min="0.25" max="4.0" name="google_tts_speaking_rate" value="{{ $settings->google_tts_speaking_rate }}"
                       class="w-full rounded-lg border-tr-field text-sm">
            </div>
        </div>

        {{-- reading-voice scope + intro --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-5">
            @php
                $voiceModes = ['auto' => 'อัตโนมัติ (ส่งเสียงเลยหลังจบ)', 'on_demand' => 'เฉพาะกดอ่าน (ประหยัด)', 'off' => 'ปิด'];
                $celticMode = $settings->voice_summary_celtic_mode ?? 'auto';
                $deepMode = $settings->voice_summary_deep_mode ?? 'off';
            @endphp
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1"><i class="fas fa-hat-wizard" aria-hidden="true"></i> โหมดเสียงสรุป — Celtic 99฿</label>
                <select name="voice_summary_celtic_mode"
                        class="w-full rounded-lg border-tr-field text-sm">
                    @foreach($voiceModes as $val => $label)
                        <option value="{{ $val }}" @selected($celticMode === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1"><i class="fas fa-moon" aria-hidden="true"></i> โหมดเสียงสรุป — Deep 39฿</label>
                <select name="voice_summary_deep_mode"
                        class="w-full rounded-lg border-tr-field text-sm">
                    @foreach($voiceModes as $val => $label)
                        <option value="{{ $val }}" @selected($deepMode === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ความยาวสูงสุดต่อบทสรุป (ตัวอักษร)</label>
                <input type="number" min="200" max="5000" name="voice_summary_max_chars" value="{{ $settings->voice_summary_max_chars ?? 2000 }}"
                       class="w-full rounded-lg border-tr-field text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ข้อความเกริ่นก่อนส่งเสียงทำนาย</label>
                <input type="text" name="voice_summary_intro_message" value="{{ $settings->voice_summary_intro_message }}"
                       class="w-full rounded-lg border-tr-field text-sm">
            </div>
        </div>

        {{-- 🔊 ทดลองฟังเสียง "อ่านบทสรุปคำทำนาย" — ใช้โมเดล/เสียงที่เลือกด้านบน (ไม่ต้องบันทึกก่อน) --}}
        <div class="mb-5 p-4 rounded-lg border border-tr-info bg-tr-info-soft">
            <div class="text-sm font-medium text-tr-ink"><i class="fas fa-volume-high" aria-hidden="true"></i> ทดลองฟังเสียงอ่านบทสรุปคำทำนาย</div>
            <div class="text-xs text-tr-muted mb-2">ใช้โมเดลหลัก + เสียงที่เลือกด้านบน (ยังไม่ต้องกดบันทึก) — พิมพ์ข้อความที่อยากให้ระบบอ่านทดสอบได้เลย (เว้นว่าง = ใช้ข้อความตัวอย่าง)</div>
            <textarea x-model="summaryPreviewText" rows="3" placeholder="พิมพ์ข้อความบทสรุปที่อยากให้ระบบอ่านออกเสียงทดสอบ..."
                      class="w-full rounded-lg border-tr-field text-sm mb-2"></textarea>
            <button type="button" @click="previewSummary()" :disabled="summaryPreviewLoading"
                    class="px-4 py-2 hover:bg-tr-primary-hover disabled:opacity-50 text-sm rounded-lg transition bg-tr-primary text-tr-on-primary">
                <span x-show="!summaryPreviewLoading"><i class="fas fa-volume-high" aria-hidden="true"></i> ทดลองเสียงสรุป</span>
                <span x-show="summaryPreviewLoading"><i class="fas fa-hourglass-half" aria-hidden="true"></i> กำลังสร้าง...</span>
            </button>
            <div x-show="summaryPreviewUrl" class="mt-2">
                <audio :src="summaryPreviewUrl" x-effect="summaryPreviewUrl; $nextTick(() => $el.load())" controls class="w-full max-w-md"></audio>
                <a :href="summaryPreviewUrl" download="fortune-summary-test.mp3"
                   class="inline-flex items-center gap-1 mt-2 px-3 py-1.5 hover:opacity-90 text-white text-xs rounded-lg transition bg-tr-success-fill">
                    <i class="fas fa-download" aria-hidden="true"></i> ดาวน์โหลดไฟล์เสียง (.mp3)
                </a>
            </div>
            <span x-show="summaryPreviewError" x-text="summaryPreviewError" class="text-xs text-tr-danger block mt-1"></span>
        </div>

        <div class="flex items-center justify-between flex-wrap gap-2">
            <p class="text-xs text-tr-muted">
                <i class="fas fa-lightbulb" aria-hidden="true"></i> API key ตั้งที่ <a href="{{ route('admin.fortune.settings.index') }}#tts" class="underline">ตั้งค่า</a>
                หรือ <a href="{{ url('/admin/ai-api-keys') }}" class="underline">AI API Keys</a>
            </p>
            <button type="submit" class="tp-btn tp-btn-primary">
                <i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า
            </button>
        </div>
    </form>

    {{-- ════════════════ พรีวิวเสียง ════════════════ --}}
    <div class="tp-card p-6 mb-6">
        <h2 class="text-lg font-bold text-tr-ink mb-3"><i class="fas fa-play text-tr-gold-ink" aria-hidden="true"></i> ทดลองฟังเสียง (ก่อนบันทึก)</h2>
        <textarea x-model="previewTextValue" rows="2" placeholder="พิมพ์ข้อความที่อยากฟัง..."
                  class="w-full rounded-lg border-tr-field text-sm mb-2"></textarea>
        <div class="flex items-center gap-2 flex-wrap">
            <select x-model="previewProvider" class="rounded-lg border-tr-field text-sm">
                <option value="">โมเดลตามค่าตั้ง</option>
                @foreach($providerOptions as $val => $label)
                    <option value="{{ $val }}">{{ $label }}</option>
                @endforeach
            </select>
            <input type="text" x-model="previewVoice" placeholder="voice id (ถ้าต้องการ override)"
                   class="rounded-lg border-tr-field text-sm">
            <button type="button" @click="doPreview()" :disabled="previewLoading"
                    class="px-4 py-2 hover:bg-tr-primary-hover disabled:opacity-50 text-sm rounded-lg transition bg-tr-primary text-tr-on-primary">
                <span x-show="!previewLoading"><i class="fas fa-play" aria-hidden="true"></i> ฟัง</span>
                <span x-show="previewLoading"><i class="fas fa-hourglass-half" aria-hidden="true"></i> กำลังสร้าง...</span>
            </button>
            <span x-show="previewError" x-text="previewError" class="text-sm text-tr-danger"></span>
        </div>
        <div x-show="previewUrl" class="mt-3">
            <audio :src="previewUrl" x-effect="previewUrl; $nextTick(() => $el.load())" controls class="w-full max-w-md"></audio>
            <a :href="previewUrl" download="fortune-voice-test.mp3"
               class="inline-flex items-center gap-1 mt-2 px-3 py-1.5 hover:opacity-90 text-white text-xs rounded-lg transition bg-tr-success-fill">
                <i class="fas fa-download" aria-hidden="true"></i> ดาวน์โหลดไฟล์เสียง (.mp3)
            </a>
        </div>
    </div>

    {{-- ════════════════ คลังเสียงระบบ ════════════════ --}}
    <div class="tp-card p-6">
        <h2 class="text-lg font-bold text-tr-ink mb-1"><i class="fas fa-folder-tree" aria-hidden="true"></i> คลังเสียงระบบ (ข้อความกลาง)</h2>
        <p class="text-sm text-tr-muted mb-5">
            แก้ข้อความ → กด <b><i class="fas fa-microphone" aria-hidden="true"></i> สร้างเสียง</b> เพื่อสร้างไฟล์เก็บไว้ (ใช้ซ้ำทุกคน ไม่สร้างใหม่) ·
            เปิด/ปิดรายอันได้ · เก็บไฟล์ที่เซิร์ฟเวอร์เรา (ไม่ส่ง cloud)
        </p>

        @forelse($clipsByGroup as $group => $clips)
            <div class="mb-6">
                <h3 class="text-md font-semibold text-tr-ink mb-3 border-b border-tr-border pb-1">
                    <i class="fas fa-folder-open text-tr-gold-ink" aria-hidden="true"></i> {{ $groupLabels[$group] ?? $group }}
                </h3>

                <div class="space-y-4">
                    @foreach($clips as $clip)
                        <div class="rounded-lg border border-tr-border p-4"
                             x-data="{ clipState: clips[{{ $clip->id }}] }">
                            <form method="POST" action="{{ route('admin.fortune.voice.clips.update', $clip) }}">
                                @csrf
                                @method('PUT')

                                <div class="flex items-center justify-between gap-2 mb-2 flex-wrap">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-mono px-2 py-0.5 rounded text-tr-muted bg-tr-sunken">{{ $clip->clip_key }}</span>
                                        {{-- ป้ายบอกว่าตอนนี้ส่งเสียงสล็อตไหน (อัปเดตสดตาม selector) --}}
                                        <span class="text-xs px-2 py-0.5 rounded"
                                              :class="clipState.activeSource === 'upload' ? 'text-tr-gold-ink bg-tr-raised' : (clipState.ttsUrl ? 'text-tr-success bg-tr-success-soft' : 'text-tr-warning bg-tr-warning-soft')"
                                              x-text="clipState.activeSource === 'upload' ? 'ใช้: ไฟล์อัปโหลด' : (clipState.ttsUrl ? 'ใช้: เสียง AI' : 'ยังไม่มีเสียง')"></span>
                                    </div>
                                    <label class="flex items-center gap-2 text-sm text-tr-ink">
                                        <input type="checkbox" name="enabled" value="1" @checked($clip->enabled) class="rounded text-tr-success">
                                        เปิดใช้ (ส่งเสียงนี้)
                                    </label>
                                </div>

                                <input type="text" name="title" value="{{ $clip->title }}"
                                       class="w-full rounded-lg border-tr-field text-sm font-medium mb-2">
                                <input type="text" name="description" value="{{ $clip->description }}" placeholder="คำอธิบายว่าใช้ตอนไหน"
                                       class="w-full rounded-lg border-tr-field text-xs mb-2">
                                <textarea name="script_text" rows="3"
                                          class="w-full rounded-lg border-tr-field text-sm mb-2">{{ $clip->script_text }}</textarea>

                                {{-- per-clip voice override --}}
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2 mb-3">
                                    <select name="voice_provider" class="rounded-lg border-tr-field text-xs">
                                        <option value="">โมเดลตามค่ากลาง</option>
                                        @foreach($providerOptions as $val => $label)
                                            <option value="{{ $val }}" @selected(($clip->voice_config['provider'] ?? '') === $val)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="voice_id" value="{{ $clip->voice_config['voice'] ?? '' }}" placeholder="voice id (override เฉพาะคลิปนี้)"
                                           class="rounded-lg border-tr-field text-xs">
                                </div>

                                <div class="flex items-center gap-2 flex-wrap">
                                    <button type="submit" class="px-4 py-1.5 hover:bg-tr-primary-hover text-xs rounded-lg transition bg-tr-primary text-tr-on-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกข้อความ</button>
                                    <button type="button" @click="generate({{ $clip->id }})" :disabled="clipState.loading"
                                            class="px-4 py-1.5 hover:opacity-90 disabled:opacity-50 text-white text-xs rounded-lg transition bg-tr-success-fill">
                                        <span x-show="!clipState.loading"><i class="fas fa-microphone" aria-hidden="true"></i> สร้างเสียง AI (เก็บไว้)</span>
                                        <span x-show="clipState.loading"><i class="fas fa-hourglass-half" aria-hidden="true"></i> กำลังสร้าง...</span>
                                    </button>
                                    <span x-show="clipState.msg" x-text="clipState.msg" :class="clipState.ok ? 'text-tr-success' : 'text-tr-danger'" class="text-xs"></span>
                                </div>
                            </form>

                            {{-- ════ 🎚️ เลือกเสียงที่จะส่งลูกค้า — เก็บได้ทั้ง "เสียง AI" และ "ไฟล์อัปโหลด" พร้อมกัน ════ --}}
                            <div class="mt-3 border-t border-dashed border-tr-border pt-3">
                                <div class="text-xs font-medium text-tr-muted mb-2"><i class="fas fa-sliders" aria-hidden="true"></i> เลือกเสียงที่จะใช้ส่งลูกค้า (เลือกได้ว่าจะใช้เสียงที่สร้าง หรือที่อัปโหลด):</div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

                                    {{-- สล็อต A: เสียง AI (TTS) --}}
                                    <div class="rounded-lg border p-3 transition"
                                         :class="clipState.activeSource === 'tts' ? 'border-tr-success bg-tr-success-soft' : 'border-tr-border'">
                                        <label class="flex items-center gap-2 text-sm font-medium text-tr-ink cursor-pointer">
                                            <input type="radio" name="active_{{ $clip->id }}" value="tts"
                                                   :checked="clipState.activeSource === 'tts'" :disabled="!clipState.ttsUrl || clipState.settingActive"
                                                   @change="setActive({{ $clip->id }}, 'tts')" class="text-tr-success">
                                            <i class="fas fa-microphone" aria-hidden="true"></i> เสียง AI (สร้างจากระบบ)
                                        </label>
                                        <div class="text-xs text-tr-muted mt-1" x-show="clipState.ttsUrl">
                                            โมเดล: <span x-text="clipState.ttsProvider || '-'"></span>
                                        </div>
                                        <div class="text-xs text-tr-warning mt-1" x-show="!clipState.ttsUrl">ยังไม่มี — กด “<i class="fas fa-microphone" aria-hidden="true"></i> สร้างเสียง AI” ด้านบน</div>
                                        <audio x-show="clipState.ttsUrl" :src="clipState.ttsUrl" x-effect="clipState.ttsUrl; $nextTick(() => $el.load())" controls preload="none" class="w-full mt-2"></audio>
                                        <button type="button" x-show="clipState.ttsUrl" @click="deleteAudio({{ $clip->id }}, 'tts')"
                                                class="mt-2 px-2 py-1 hover:bg-tr-danger-soft text-tr-danger text-xs rounded transition bg-tr-danger-soft"><i class="fas fa-trash" aria-hidden="true"></i> ลบเสียง AI</button>
                                    </div>

                                    {{-- สล็อต B: ไฟล์อัปโหลดเอง --}}
                                    <div class="rounded-lg border p-3 transition"
                                         :class="clipState.activeSource === 'upload' ? 'border-tr-gold-line bg-tr-raised' : 'border-tr-border'">
                                        <label class="flex items-center gap-2 text-sm font-medium text-tr-ink cursor-pointer">
                                            <input type="radio" name="active_{{ $clip->id }}" value="upload"
                                                   :checked="clipState.activeSource === 'upload'" :disabled="!clipState.uploadUrl || clipState.settingActive"
                                                   @change="setActive({{ $clip->id }}, 'upload')" class="text-tr-gold-ink">
                                            <i class="fas fa-upload" aria-hidden="true"></i> ไฟล์อัปโหลดเอง
                                        </label>
                                        <div class="text-xs text-tr-muted mt-1 truncate" x-show="clipState.uploadUrl">
                                            ไฟล์: <span x-text="clipState.uploadName || 'เสียงที่อัปโหลด'"></span>
                                        </div>
                                        <div class="text-xs text-tr-warning mt-1" x-show="!clipState.uploadUrl">ยังไม่มี — อัปโหลดไฟล์ด้านล่าง</div>
                                        <audio x-show="clipState.uploadUrl" :src="clipState.uploadUrl" x-effect="clipState.uploadUrl; $nextTick(() => $el.load())" controls preload="none" class="w-full mt-2"></audio>
                                        <button type="button" x-show="clipState.uploadUrl" @click="deleteAudio({{ $clip->id }}, 'upload')"
                                                class="mt-2 px-2 py-1 hover:bg-tr-danger-soft text-tr-danger text-xs rounded transition bg-tr-danger-soft"><i class="fas fa-trash" aria-hidden="true"></i> ลบไฟล์อัปโหลด</button>

                                        {{-- ฟอร์มอัปโหลด (multipart — แยกฟอร์ม ห้าม nest) --}}
                                        <form method="POST" action="{{ route('admin.fortune.voice.clips.upload', $clip) }}"
                                              enctype="multipart/form-data" class="mt-2 flex items-center gap-2 flex-wrap">
                                            @csrf
                                            <input type="file" name="audio_file" accept="audio/*,.m4a,.mp3,.wav,.ogg,.aac,.flac,.opus"
                                                   required class="text-xs text-tr-ink file:mr-2 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:bg-tr-raised file:text-tr-gold-ink hover:file:bg-tr-raised">
                                            <button type="submit" class="px-3 py-1.5 hover:bg-tr-primary-hover text-xs rounded-lg transition bg-tr-primary text-tr-on-primary">อัปโหลด</button>
                                        </form>
                                        <div class="text-xs text-tr-muted mt-1">รองรับทุกฟอร์แมต — ระบบแปลงเป็น mp3 ให้อัตโนมัติ</div>
                                    </div>
                                </div>

                                {{-- 🔊 เสียงจริงที่จะส่งลูกค้า (สล็อตที่เลือกอยู่) --}}
                                <div class="mt-3" x-show="(clipState.activeSource === 'upload' ? clipState.uploadUrl : clipState.ttsUrl)">
                                    <div class="text-xs font-medium text-tr-success mb-1"><i class="fas fa-volume-high" aria-hidden="true"></i> เสียงจริงที่จะส่งลูกค้า (สล็อตที่เลือก — กดเล่นเพื่อฟัง):</div>
                                    <audio :src="(clipState.activeSource === 'upload' ? clipState.uploadUrl : clipState.ttsUrl)" x-effect="clipState.activeSource; clipState.ttsUrl; clipState.uploadUrl; $nextTick(() => $el.load())" controls preload="none" class="w-full max-w-md"></audio>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="text-center text-tr-muted py-8">
                ยังไม่มีคลิปเสียงระบบ — รัน <code class="px-1 rounded bg-tr-sunken">php artisan db:seed --class=FortuneSystemVoiceClipSeeder</code>
            </div>
        @endforelse
    </div>

    {{-- ════════════════ 🩺 ตรวจระบบ (รวมจาก Voice Diagnostic) ════════════════ --}}
    <div id="diagnostic" class="mt-6 tp-card p-6">
        <h2 class="text-lg font-bold text-tr-ink mb-4"><i class="fas fa-stethoscope" aria-hidden="true"></i> ตรวจระบบเสียง (Diagnostic)</h2>

        {{-- stats + storage --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm mb-5">
            <div class="p-3 rounded bg-tr-sunken">
                <div class="text-xs text-tr-muted">Celtic ทั้งหมด</div>
                <div class="text-xl font-bold text-tr-ink">{{ number_format($stats['total_celtic']) }}</div>
            </div>
            <div class="p-3 rounded bg-tr-success-soft">
                <div class="text-xs text-tr-success">มีเสียงแล้ว</div>
                <div class="text-xl font-bold text-tr-success">{{ number_format($stats['voice_generated']) }}</div>
            </div>
            <div class="p-3 rounded bg-tr-danger-soft">
                <div class="text-xs text-tr-danger">เสียง Fail</div>
                <div class="text-xl font-bold text-tr-danger">{{ number_format($stats['voice_failed_state']) }}</div>
            </div>
            <div class="p-3 rounded {{ ($storageStatus['available'] ?? false) ? 'bg-tr-success-soft' : 'bg-tr-warning-soft' }}">
                <div class="text-xs text-tr-muted">Storage (เสียงทำนาย)</div>
                <div class="text-sm font-bold {{ ($storageStatus['available'] ?? false) ? 'text-tr-success' : 'text-tr-warning' }}">
                    <i class="fas fa-hard-drive" aria-hidden="true"></i> {{ preg_replace('/^[^\p{L}\p{N}]+/u', '', $storage->driverName($storage->driver())) }} <i class="fas {{ ($storageStatus['available'] ?? false) ? 'fa-circle-check text-tr-success' : 'fa-triangle-exclamation text-tr-warning' }}" aria-hidden="true"></i>
                </div>
            </div>
        </div>

        {{-- provider status + test --}}
        <h3 class="text-md font-semibold text-tr-ink mb-2"><i class="fas fa-microphone" aria-hidden="true"></i> สถานะ Provider + ทดสอบฟัง</h3>
        <div class="overflow-x-auto mb-5">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-tr-border text-left">
                        <th class="py-2 px-2">Provider</th>
                        <th class="py-2 px-2 text-center">บทบาท</th>
                        <th class="py-2 px-2 text-center">สถานะ</th>
                        <th class="py-2 px-2 text-center">ทดสอบ</th>
                        <th class="py-2 px-2">ผล</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($providers as $p)
                        <tr class="border-b border-tr-border align-top">
                            <td class="py-3 px-2 font-medium text-tr-ink"><i class="fas fa-microphone text-tr-gold-ink" aria-hidden="true"></i> {{ $p['label'] }}</td>
                            <td class="py-3 px-2 text-center text-xs">
                                @if($p['is_primary'])
                                    <span class="px-2 py-0.5 text-tr-gold-ink rounded bg-tr-raised"><i class="fas fa-star" aria-hidden="true"></i> หลัก</span>
                                @elseif($p['in_fallback'])
                                    <span class="px-2 py-0.5 text-tr-info rounded bg-tr-info-soft"><i class="fas fa-shuffle" aria-hidden="true"></i> สำรอง</span>
                                @else
                                    <span class="text-tr-muted">—</span>
                                @endif
                            </td>
                            <td class="py-3 px-2 text-center">
                                @if($p['available'])
                                    <span class="px-2 py-1 text-xs text-tr-success rounded font-semibold bg-tr-success-soft"><i class="fas fa-circle-check" aria-hidden="true"></i> พร้อม</span>
                                @else
                                    <span class="px-2 py-1 text-xs text-tr-danger rounded font-semibold bg-tr-danger-soft"><i class="fas fa-circle-xmark" aria-hidden="true"></i> ไม่พร้อม</span>
                                @endif
                            </td>
                            <td class="py-3 px-2 text-center">
                                <button type="button" @click="testProvider('{{ $p['name'] }}')" :disabled="busy['{{ $p['name'] }}']"
                                        class="px-3 py-1 text-xs hover:opacity-90 disabled:opacity-50 text-white rounded bg-tr-warning-fill">
                                    <span x-show="!busy['{{ $p['name'] }}']"><i class="fas fa-microphone" aria-hidden="true"></i> ทดสอบ</span>
                                    <span x-show="busy['{{ $p['name'] }}']"><i class="fas fa-hourglass-half" aria-hidden="true"></i> ...</span>
                                </button>
                            </td>
                            <td class="py-3 px-2">
                                <template x-if="results['{{ $p['name'] }}']">
                                    <div class="text-xs">
                                        <div :class="results['{{ $p['name'] }}'].success ? 'text-tr-success' : 'text-tr-danger'"
                                             x-text="results['{{ $p['name'] }}'].message || results['{{ $p['name'] }}'].error"></div>
                                        <template x-if="results['{{ $p['name'] }}'].audio_url">
                                            <audio :src="results['{{ $p['name'] }}'].audio_url" controls class="mt-1 h-8"></audio>
                                        </template>
                                    </div>
                                </template>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- recent fails --}}
        @if($recentFails->count() > 0)
            <h3 class="text-md font-semibold text-tr-ink mb-2"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> เสียงทำนายล้มเหลว 20 อันล่าสุด</h3>
            <div class="overflow-x-auto mb-3">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-tr-border text-left">
                            <th class="py-2 px-2">Reading</th>
                            <th class="py-2 px-2">Platform</th>
                            <th class="py-2 px-2 max-w-md">Error</th>
                            <th class="py-2 px-2">เมื่อ</th>
                            <th class="py-2 px-2 text-center">ลองใหม่</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentFails as $r)
                            <tr class="border-b border-tr-border">
                                <td class="py-2 px-2 font-mono text-xs">#{{ $r['id'] }}</td>
                                <td class="py-2 px-2 text-xs">{{ $r['platform'] }}</td>
                                <td class="py-2 px-2 text-xs text-tr-danger max-w-md truncate" title="{{ $r['error'] }}">{{ \Illuminate\Support\Str::limit($r['error'], 80) }}</td>
                                <td class="py-2 px-2 text-xs text-tr-muted">{{ $r['created_at'] }}</td>
                                <td class="py-2 px-2 text-center">
                                    <button type="button" @click="regenerate({{ $r['id'] }})" class="px-2 py-1 text-xs hover:bg-tr-primary-hover rounded bg-tr-primary text-tr-on-primary"><i class="fas fa-rotate" aria-hidden="true"></i></button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="text-xs text-tr-muted">
            <i class="fas fa-lightbulb" aria-hidden="true"></i> Provider ไม่พร้อม: ตั้ง key ที่ <a href="{{ url('/admin/ai-api-keys') }}" class="underline">AI API Keys</a> (minimax/openai purpose=tts) ·
            Google = <code>GOOGLE_TTS_API_KEY</code> ใน .env · gtts ฟรีใช้ได้เลย ·
            storage:link หาย → <code>php artisan storage:link</code>
        </div>
    </div>
</div>

<script>
function voiceManager() {
    return {
        CSRF: '{{ csrf_token() }}',
        // per-clip state
        clips: {
            @foreach($clipsByGroup->flatten() as $clip)
                {{ $clip->id }}: {
                    loading: false, msg: '', ok: false,
                    {{-- cache-bust ตอนโหลดหน้า (?t=time) — กันเบราว์เซอร์เล่นเสียงเก่าจาก cache หลังเจน/อัปโหลดใหม่ --}}
                    ttsUrl: @json($clip->hasTtsAudio() ? $clip->audio_url . (str_contains($clip->audio_url, '?') ? '&' : '?') . 't=' . time() : ''),
                    ttsProvider: @json($clip->audio_provider ?? ''),
                    uploadUrl: @json($clip->hasUploadAudio() ? $clip->upload_audio_url . (str_contains($clip->upload_audio_url, '?') ? '&' : '?') . 't=' . time() : ''),
                    uploadName: @json($clip->upload_original_name ?? ''),
                    activeSource: @json($clip->activeSource()),
                    settingActive: false,
                },
            @endforeach
        },
        // preview
        previewTextValue: '',
        previewProvider: '',
        previewVoice: '',
        previewUrl: '',
        previewError: '',
        previewLoading: false,
        // diagnostic (provider test / regenerate)
        busy: {},
        results: {},
        // MiniMax model + voice id (dropdown + ช่องพิมพ์ bind ตัวเดียวกัน — เลือกจาก dropdown ได้จริง)
        mmModel: @json($settings->minimax_model ?: 'speech-2.8-hd'),
        mmVoiceId: @json($settings->minimax_voice_id ?? ''),
        // MiniMax voice sample (ฟังตัวอย่างเสียงที่เลือก)
        mmSampleUrl: '',
        mmSampleLoading: false,
        mmSampleError: '',
        mmRefreshing: false,
        // ทดลองเสียงอ่านบทสรุปคำทำนาย (pre-fill ตัวอย่าง — แอดมินแก้ข้อความเองได้)
        summaryPreviewText: @json('ผู้ช่วย AI ขออ่านบทสรุปคำทำนายให้ฟังนะคะ ไพ่ของเจ้าชะตาบอกว่าช่วงนี้เป็นจังหวะของการเปลี่ยนแปลง การงานมีโอกาสก้าวหน้าถ้ากล้าตัดสินใจ ในช่วงวันที่ 15 ถึง 20 ของเดือนนี้จะมีข่าวดีเข้ามา ด้านความรักให้เปิดใจสื่อสารอย่างจริงใจ ส่วนการเงินระวังรายจ่ายที่ไม่จำเป็น โดยรวมแล้วดวงกำลังไปในทางที่ดีขึ้นค่ะ ขอให้โชคดีนะคะ'),
        summaryPreviewUrl: '',
        summaryPreviewLoading: false,
        summaryPreviewError: '',

        async generate(id) {
            this.clips[id].loading = true;
            this.clips[id].msg = '';
            try {
                const res = await fetch(`{{ url('/admin/fortune/voice/clips') }}/${id}/generate`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.CSRF, 'Accept': 'application/json' },
                });
                const data = await res.json();
                if (data.success) {
                    this.clips[id].ttsUrl = (data.tts_url || data.audio_url || '') + '?t=' + Date.now();
                    this.clips[id].ttsProvider = data.provider_used || '';
                    if (data.active_source) this.clips[id].activeSource = data.active_source;
                    this.clips[id].ok = true;
                    this.clips[id].msg = 'สร้างเสียง AI สำเร็จ (' + (data.provider_used || '') + ')';
                } else {
                    this.clips[id].ok = false;
                    this.clips[id].msg = '' + (data.error || 'สร้างไม่สำเร็จ');
                }
            } catch (e) {
                this.clips[id].ok = false;
                this.clips[id].msg = '' + e.message;
            } finally {
                this.clips[id].loading = false;
            }
        },

        async deleteAudio(id, which) {
            const labels = { tts: 'เสียง AI', upload: 'ไฟล์อัปโหลด', all: 'ไฟล์เสียงทั้งหมด' };
            if (! (await trAsk('ลบ' + (labels[which] || 'ไฟล์เสียง') + 'ของคลิปนี้?', { tone: 'danger' }))) return;
            try {
                const res = await fetch(`{{ url('/admin/fortune/voice/clips') }}/${id}/audio`, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': this.CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ which: which }),
                });
                const data = await res.json();
                if (data.success) {
                    if (which === 'tts' || which === 'all') { this.clips[id].ttsUrl = ''; this.clips[id].ttsProvider = ''; }
                    if (which === 'upload' || which === 'all') { this.clips[id].uploadUrl = ''; this.clips[id].uploadName = ''; }
                    if (data.active_source) this.clips[id].activeSource = data.active_source;
                    this.clips[id].ok = true;
                    this.clips[id].msg = 'ลบแล้ว';
                } else {
                    this.clips[id].ok = false;
                    this.clips[id].msg = '' + (data.message || 'ลบไม่สำเร็จ');
                }
            } catch (e) {
                this.clips[id].msg = '' + e.message;
            }
        },

        async setActive(id, source) {
            // มีไฟล์ในสล็อตนั้นไหม (กันเลือกสล็อตว่าง)
            if (source === 'tts' && !this.clips[id].ttsUrl) { this.clips[id].ok = false; this.clips[id].msg = 'ยังไม่มีเสียง AI — กดสร้างก่อน'; return; }
            if (source === 'upload' && !this.clips[id].uploadUrl) { this.clips[id].ok = false; this.clips[id].msg = 'ยังไม่มีไฟล์อัปโหลด'; return; }
            const prev = this.clips[id].activeSource;
            this.clips[id].activeSource = source; // optimistic
            this.clips[id].settingActive = true;
            try {
                const res = await fetch(`{{ url('/admin/fortune/voice/clips') }}/${id}/active-source`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ source: source }),
                });
                const data = await res.json();
                if (data.success) {
                    this.clips[id].activeSource = data.active_source;
                    this.clips[id].ok = true;
                    this.clips[id].msg = source === 'upload' ? 'ใช้ไฟล์อัปโหลดแล้ว' : 'ใช้เสียง AI แล้ว';
                } else {
                    this.clips[id].activeSource = prev; // rollback
                    this.clips[id].ok = false;
                    this.clips[id].msg = '' + (data.error || 'เลือกไม่สำเร็จ');
                }
            } catch (e) {
                this.clips[id].activeSource = prev;
                this.clips[id].msg = '' + e.message;
            } finally {
                this.clips[id].settingActive = false;
            }
        },

        async doPreview() {
            if (!this.previewTextValue || this.previewTextValue.trim().length < 5) {
                this.previewError = 'พิมพ์ข้อความอย่างน้อย 5 ตัวอักษร';
                return;
            }
            this.previewLoading = true;
            this.previewError = '';
            this.previewUrl = '';
            try {
                const payload = { text: this.previewTextValue };
                if (this.previewProvider) payload.voice_provider = this.previewProvider;
                if (this.previewVoice) payload.voice_id = this.previewVoice;
                const res = await fetch(`{{ route('admin.fortune.voice.preview') }}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                });
                const data = await res.json();
                if (data.success) {
                    this.previewUrl = data.audio_url + '?t=' + Date.now();
                } else {
                    this.previewError = data.error || 'สร้างเสียงไม่สำเร็จ';
                }
            } catch (e) {
                this.previewError = e.message;
            } finally {
                this.previewLoading = false;
            }
        },

        // 🩺 diagnostic — ทดสอบ provider (ใช้ route voice-diagnostic เดิม)
        async testProvider(name) {
            this.busy[name] = true;
            this.results[name] = null;
            try {
                const res = await fetch(`{{ url('/admin/fortune/voice-diagnostic/test') }}/${name}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.CSRF, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ text: 'สวัสดีค่ะ ดิฉันแม่หมอจันทรา ทดสอบเสียงนะคะ' }),
                });
                const r = await res.json();
                // cache-bust เสียงทดสอบ — กดทดสอบใหม่ต้องได้เสียงสดเสมอ
                if (r && r.audio_url) r.audio_url += (r.audio_url.includes('?') ? '&' : '?') + 't=' + Date.now();
                this.results[name] = r;
            } catch (e) {
                this.results[name] = { success: false, error: 'Fetch error: ' + e.message };
            } finally {
                this.busy[name] = false;
            }
        },

        // 🎙️ ฟังตัวอย่างเสียง MiniMax ที่เลือก (ใช้ preview endpoint, provider=minimax)
        async previewVoiceSample(voiceId) {
            if (!voiceId || !voiceId.trim()) { this.mmSampleError = 'เลือกหรือใส่ voice id ก่อนนะคะ'; return; }
            this.mmSampleLoading = true; this.mmSampleError = ''; this.mmSampleUrl = '';
            try {
                const res = await fetch(`{{ route('admin.fortune.voice.preview') }}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ text: 'สวัสดีค่ะ แม่หมอจันทรา ทดสอบเสียงนะคะ วันที่ 12 เดือน 12 จำนวน 99 บาท', voice_provider: 'minimax', voice_id: voiceId.trim() }),
                });
                const data = await res.json();
                if (data.success) this.mmSampleUrl = data.audio_url + '?t=' + Date.now();
                else this.mmSampleError = data.error || 'สร้างเสียงไม่สำเร็จ';
            } catch (e) { this.mmSampleError = e.message; } finally { this.mmSampleLoading = false; }
        },

        // 🔊 ทดลองฟังเสียง "อ่านบทสรุปคำทำนาย" — อ่านค่า provider/voice ที่เลือกในฟอร์ม (ยังไม่บันทึก)
        async previewSummary() {
            const root = this.$root;
            const provider = (root.querySelector('[name="voice_summary_primary_provider"]')?.value || '').trim();
            // เลือก voice id ตาม provider ที่เลือก
            let voice = '';
            if (provider === 'minimax') voice = (root.querySelector('[name="minimax_voice_id"]')?.value || '').trim();
            else if (provider === 'openai_tts') voice = (root.querySelector('[name="openai_tts_voice"]')?.value || '').trim();
            else if (provider === 'google_tts') voice = (root.querySelector('[name="google_tts_voice"]')?.value || '').trim();
            // ใช้ข้อความที่แอดมินพิมพ์ในกล่อง ถ้าเว้นว่าง → ใช้ตัวอย่าง default (มีวันที่/ตัวเลขทดสอบ normalization)
            const sample = 'ผู้ช่วย AI ขออ่านบทสรุปคำทำนายให้ฟังนะคะ ไพ่ของเจ้าชะตาบอกว่าช่วงนี้เป็นจังหวะของการเปลี่ยนแปลง การงานมีโอกาสก้าวหน้าถ้ากล้าตัดสินใจ ในช่วงวันที่ 15 ถึง 20 ของเดือนนี้จะมีข่าวดีเข้ามา ด้านความรักให้เปิดใจสื่อสารอย่างจริงใจ ส่วนการเงินระวังรายจ่ายที่ไม่จำเป็น โดยรวมแล้วดวงกำลังไปในทางที่ดีขึ้นค่ะ ขอให้โชคดีนะคะ';
            const text = (this.summaryPreviewText || '').trim() || sample;
            if (text.length < 5) { this.summaryPreviewError = 'พิมพ์ข้อความอย่างน้อย 5 ตัวอักษร'; return; }
            this.summaryPreviewLoading = true;
            this.summaryPreviewError = '';
            this.summaryPreviewUrl = '';
            try {
                const payload = { text: text };
                if (provider) payload.voice_provider = provider;
                if (voice) payload.voice_id = voice;
                const res = await fetch(`{{ route('admin.fortune.voice.preview') }}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                });
                const data = await res.json();
                if (data.success) this.summaryPreviewUrl = data.audio_url + '?t=' + Date.now();
                else this.summaryPreviewError = data.error || 'สร้างเสียงไม่สำเร็จ';
            } catch (e) { this.summaryPreviewError = e.message; } finally { this.summaryPreviewLoading = false; }
        },

        // 🔄 รีเฟรชรายชื่อเสียง MiniMax — ล้าง cache ฝั่งเซิร์ฟเวอร์ แล้ว reload หน้าให้ dropdown ดึงใหม่
        async refreshMmVoices() {
            if (this.mmRefreshing) return;
            this.mmRefreshing = true;
            try {
                await fetch(`{{ route('admin.fortune.voice.refresh-minimax-voices') }}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.CSRF, 'Accept': 'application/json' },
                });
                window.location.reload();
            } catch (e) {
                this.mmRefreshing = false;
                this.mmSampleError = 'รีเฟรชไม่สำเร็จ: ' + e.message;
            }
        },

        async regenerate(readingId) {
            if (! (await trAsk('สร้างเสียงใหม่สำหรับ reading #' + readingId + '?'))) return;
            try {
                const res = await fetch(`{{ url('/admin/fortune/voice-diagnostic/regenerate') }}/${readingId}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.CSRF, 'Accept': 'application/json' },
                });
                const data = await res.json();
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: data.success ? 'success' : 'error', message: data.message || data.error || 'OK' } }));
            } catch (e) {
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'Error: ' + e.message } }));
            }
        },
    };
}
</script>
@endsection
